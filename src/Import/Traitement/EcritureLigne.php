<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Audit\ContexteAudit;
use App\Codification\BlocMatricule;
use App\Codification\MatriculeDecode;
use App\Codification\ReglesCodeType;
use App\Commun\Langue\Langue;
use App\Commun\Normalisation;
use App\CompteEtablissement\ChangementChef;
use App\Etablissement\ClassesOuvertes;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\Entity\StatutHistorique;
use App\Etablissement\Equipements;
use App\Etablissement\RegleClasses;
use App\Etablissement\SourcePosition;
use App\Etablissement\TypePersonne;
use App\Import\Message;
use App\Import\Modele\Colonne;
use App\Import\Rapprochement\Element;
use App\Import\ResultatLigne;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\Zone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Crée ou met à jour l'établissement d'une ligne (docs/08 §4, étapes 4 à 6). Sert à l'exécution et à la simulation :
 * l'appelant enregistre le tout, ou l'annule. Aucun matricule n'est généré ni changé (RG-61).
 */
final readonly class EcritureLigne
{
    /** Extension sans effet, pour une transformation dont le type est inconnu (docs/12, 28/12/2026). */
    private const string EXTENSION = 'AUTRE';

    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private ReglesCodeType $regles,
        private ContexteAudit $audit,
        private TranslatorInterface $traducteur,
        private ChangementChef $changement,
        private Equipements $equipements,
        #[Autowire(param: 'app.import.position_validee')]
        private bool $positionValidee,
    ) {
    }

    public function traiter(DonneesLigne $d, Paquet $paquet, int $numeroLigne, bool $creerQuandMeme): Issue
    {
        $type = $this->entite(TypeEnseignement::class, $d->element(Colonne::TypeEnseignement));
        $ordre = $this->entite(Ordre::class, $d->element(Colonne::Ordre));
        $branche = $this->entite(Branche::class, $d->element(Colonne::Branche));
        $lu = $d->matricule;
        if (null !== $lu && isset($paquet->doublons[Paquet::cle($lu->matricule)])) {
            $d->refuser('matricule_en_double', Colonne::Matricule);
        }
        if (null !== $type && $type->necessiteBranche && null === $branche && !self::refuse($d, Colonne::Branche)) {
            $d->refuser('requis', Colonne::Branche);
        } elseif (null !== $type && null !== $branche && $branche->typeEnseignement !== $type) {
            $d->refuser('branche_autre_type', Colonne::Branche);
        }
        $statut = $this->statut($d);
        if (null !== $lu) {
            $this->comparer($d, $lu, $type);
        }
        if ([] !== $d->erreurs || null === $type || null === $ordre || null === $lu || null === $d->nom) {
            return new Issue(ResultatLigne::Erreur);
        }

        $existant = $paquet->existants[Paquet::cle($lu->matricule)] ?? null;
        $corrige = null === $existant ? $paquet->corriges[Paquet::cle($lu->matricule)] ?? null : null;
        if (null !== $corrige && !$creerQuandMeme) {
            return $this->signalerCorrige($corrige, $d, $paquet, $lu);
        }

        return null === $existant
            ? $this->creer($d, $paquet, $numeroLigne, $creerQuandMeme, $type, $ordre, $branche, $statut, $lu)
            : $this->mettreAJour($existant, $d, $paquet, $numeroLigne, $type, $ordre, $branche, $statut, $lu);
    }

    /** L'ancien matricule d'une fiche corrigée : la recréer ferait un doublon définitif. Un autre établissement peut pourtant le porter : l'utilisateur décide. */
    private function signalerCorrige(Etablissement $e, DonneesLigne $d, Paquet $paquet, MatriculeDecode $lu): Issue
    {
        if (!$this->droits->permet($paquet->auteur, Permission::EtablissementVoir, $e)) {
            $d->refuser('hors_perimetre');

            return new Issue(ResultatLigne::Erreur);
        }
        $d->avertir('matricule_corrige', Colonne::Matricule, ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()]);

        return new Issue(ResultatLigne::Ignoree, homonyme: hash('xxh128', 'corrige|'.Paquet::cle($lu->matricule)));
    }

    private function creer(DonneesLigne $d, Paquet $paquet, int $ligne, bool $creerQuandMeme, TypeEnseignement $type, Ordre $ordre, ?Branche $branche, ?StatutEtablissement $statut, MatriculeDecode $lu): Issue
    {
        $statut ??= $this->em->getRepository(StatutEtablissement::class)->findOneBy(['defautCreation' => true]) ?? throw new \LogicException('Aucun statut par défaut.');
        $depuis = $d->dateStatut ?? $d->actes['ouverture']['date'] ?? $paquet->aujourdhui;
        $origine = $this->entite(Direction::class, $d->element(Colonne::DirectionCreation));
        if (null !== $origine && TypeEnseignement::POLYVALENT !== $type->getCode() && $origine !== $type->direction) {
            $d->avertir('direction_ignoree', Colonne::DirectionCreation);
            $origine = null;
        }
        $numero = null;
        if ($lu->estConforme()) {
            $numero = $lu->numero;
            if (isset($paquet->numeros[(int) $numero])) {
                $d->avertir('numero_deja_pris', Colonne::Matricule, ['numero' => \sprintf('%04d', $numero)]);
                $numero = null;
            }
        }
        $e = Etablissement::importer(
            (string) $d->nom, $type, $ordre, $branche, $this->natures($d, $type), $statut, $depuis, $origine, $lu,
            $lu->instantane($this->codes($d), $paquet->maintenant), $numero, $paquet->auteur, $paquet->maintenant,
        );
        if (!$this->droits->permet($paquet->auteur, Permission::EtablissementCreer, $e)) {
            $d->refuser('hors_perimetre');

            return new Issue(ResultatLigne::Erreur);
        }
        $homonyme = self::empreinte((string) $d->nom, $d->element(Colonne::Arrondissement)?->id);
        if (null !== $homonyme && isset($paquet->homonymes[$homonyme]) && !$creerQuandMeme) {
            $d->avertir('homonyme', Colonne::Nom, $paquet->homonymes[$homonyme]);

            return new Issue(ResultatLigne::Ignoree, homonyme: $homonyme);
        }

        $e->changerStatut($statut, $depuis, ...$this->raison($d, $statut));
        $this->em->persist($e);
        $this->suivre($e, $paquet, $ligne);
        // Le dossier et l'historique accompagnent toujours une fiche.
        $this->suivre($e->getDossier(), $paquet, $ligne);
        $this->ajouter(new StatutHistorique($e, $paquet->auteur, $paquet->maintenant), $paquet, $ligne);
        $this->completer($e, $d, $paquet, $ligne);
        if (null !== $homonyme) {
            $paquet->homonymes[$homonyme] ??= ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()];
        }
        if (null !== $numero) {
            $paquet->numeros[$numero] = true;
        }

        return new Issue(ResultatLigne::Creee, $e, [], $numero, $homonyme, $this->signalerManques($e, $d, [], false));
    }

    private function mettreAJour(Etablissement $e, DonneesLigne $d, Paquet $paquet, int $ligne, TypeEnseignement $type, Ordre $ordre, ?Branche $branche, ?StatutEtablissement $statut, MatriculeDecode $lu): Issue
    {
        // Données relues par un validateur, ou réputées telles : même droit qu'à l'écran (docs/12, 28/12/2026).
        if (!$this->droits->permet($paquet->auteur, Permission::ImmatriculationValider, $e)) {
            $d->refuser('hors_perimetre');

            return new Issue(ResultatLigne::Erreur);
        }
        if (!$e->estMatriculeImporte()) {
            $d->avertir('immatricule_ici', Colonne::Matricule);

            return new Issue(ResultatLigne::Ignoree, $e);
        }
        if ($type->direction !== $e->getDirectionCourante()) {
            $d->refuser('autre_direction', Colonne::TypeEnseignement);

            return new Issue(ResultatLigne::Erreur);
        }
        $id = (int) $e->getId();
        $type = $this->garderExtensions($e, $d, $type, $paquet->actes[$id] ?? []);
        $natures = [] === $d->natures && $type === $e->getTypeEnseignement() ? $e->getNatures() : $this->natures($d, $type);
        $avant = [$e->getNom(), $e->getTypeEnseignement(), $e->getOrdre(), $e->getBranche(), $e->getNatures()];
        $apres = [(string) $d->nom, $type, $ordre, $branche, $natures];
        $changements = [];
        foreach ([Colonne::Nom, Colonne::TypeEnseignement, Colonne::Ordre, Colonne::Branche] as $i => $colonne) {
            if ($avant[$i] !== $apres[$i]) {
                $changements[] = $colonne;
            }
        }
        if (self::codesDe($avant[4]) !== self::codesDe($natures)) {
            $changements[] = Colonne::NaturesTechniques;
        }
        $e->definirIdentite(...$apres);
        if (!$this->droits->permet($paquet->auteur, Permission::ImmatriculationValider, $e)) {
            // Une ligne ne fait pas sortir une fiche du périmètre : rien de cette ligne ne doit être écrit.
            $e->definirIdentite(...$avant);
            $d->refuser('hors_perimetre');

            return new Issue(ResultatLigne::Erreur);
        }
        if (isset($paquet->classes[$id])) {
            $sousSysteme = $this->entite(SousSysteme::class, $d->element(Colonne::SousSysteme)) ?? $e->sousSysteme;
            if (!ClassesOuvertes::admises(new RegleClasses($type, $sousSysteme, $natures), $paquet->classes[$id])) {
                // Comme à l'écran : la fiche garde ses classes ouvertes, et donc ce qui les permet (RG-43).
                $e->definirIdentite(...$avant);
                $d->refuser('classes_ouvertes');

                return new Issue(ResultatLigne::Erreur);
            }
        }
        $this->suivre($e, $paquet, $ligne);
        if (\in_array(Colonne::TypeEnseignement, $changements, true)) {
            $this->equipements->typeChange($e);
        }

        $numero = null;
        if (false === $e->estMatriculeConforme() && $lu->estConforme() && $e->getMatricule() === $lu->matricule) {
            // Lisible depuis la correction d'un code : il reçoit enfin son numéro.
            $numero = isset($paquet->numeros[(int) $lu->numero]) ? null : $lu->numero;
            if (null === $numero) {
                $d->avertir('numero_deja_pris', Colonne::Matricule, ['numero' => \sprintf('%04d', $lu->numero)]);
            } else {
                $paquet->numeros[$numero] = true;
            }
            $e->reprendreMatricule($lu, $lu->instantane($this->codes($d), $paquet->maintenant), $numero);
            $changements[] = Colonne::Matricule;
        }
        array_push($changements, ...$this->changerStatut($e, $d, $statut, $paquet, $ligne), ...$this->completer($e, $d, $paquet, $ligne));
        if ([] !== $changements) {
            $e->marquerModifie($paquet->auteur, $paquet->maintenant);
        }

        return new Issue([] === $changements ? ResultatLigne::Ignoree : ResultatLigne::MiseAJour, $e, $changements, $numero ?? $e->getNumeroOrdre(), null,
            $this->signalerManques($e, $d, $paquet->actes[$id] ?? [], isset($paquet->fondateurs[$id])));
    }

    /**
     * Un fichier antérieur à une extension appliquée ne l'annule pas : la valeur de la fiche reste, avec un avertissement.
     *
     * @param list<Acte> $actes
     *
     * @return TypeEnseignement type à garder ; il ne diffère ici qu'au sein de la même direction
     */
    private function garderExtensions(Etablissement $e, DonneesLigne $d, TypeEnseignement $type, array $actes): TypeEnseignement
    {
        $changes = array_unique(array_merge(...array_map(static fn (Acte $a): array => $a->champsChanges(), $actes)));
        foreach (['cycle' => [Colonne::Cycles, $e->cycle], 'sous_systeme' => [Colonne::SousSysteme, $e->sousSysteme]] as $champ => [$colonne, $actuel]) {
            $lu = $d->element($colonne);
            if (null !== $lu && \in_array($champ, $changes, true) && $lu->id !== $actuel?->getId()) {
                unset($d->elements[$colonne->value]);
                $d->avertir('extension_appliquee', $colonne);
            }
        }
        $lues = array_map(static fn (Element $n): int => $n->id, $d->natures);
        $actuelles = array_map(static fn (NatureTechnique $n): int => (int) $n->getId(), $e->getNatures());
        sort($lues);
        sort($actuelles);
        if ([] !== $lues && $lues !== $actuelles && \in_array('natures', $changes, true)) {
            $d->natures = [];
            $d->avertir('extension_appliquee', Colonne::NaturesTechniques);
        }
        if ($type !== $e->getTypeEnseignement() && \in_array('type_enseignement', $changes, true)) {
            $type = $e->getTypeEnseignement();
            $d->avertir('extension_appliquee', Colonne::TypeEnseignement);
        }

        return $type;
    }

    /**
     * Rubriques communes à la création et à la mise à jour ; une cellule vide n'efface rien.
     *
     * @return list<Colonne> colonnes changées
     */
    private function completer(Etablissement $e, DonneesLigne $d, Paquet $paquet, int $ligne): array
    {
        $changements = [];
        $poser = static function (mixed $actuelle, mixed $nouvelle, Colonne $colonne) use (&$changements): bool {
            if (null === $nouvelle || $actuelle === $nouvelle) {
                return false;
            }
            $changements[] = $colonne;

            return true;
        };
        $e->sousSysteme = $this->choisir($e->sousSysteme, SousSysteme::class, $d, Colonne::SousSysteme, $changements);
        $e->cycle = $this->choisir($e->cycle, Cycle::class, $d, Colonne::Cycles, $changements);
        $e->modeFonctionnement = $this->choisir($e->modeFonctionnement, ModeFonctionnement::class, $d, Colonne::ModeFonctionnement, $changements);
        $e->regime = $this->choisir($e->regime, Regime::class, $d, Colonne::Regime, $changements);
        if (\in_array(Colonne::Regime, $changements, true)) {
            $this->equipements->regimeChange($e);
        }
        $e->zone = $this->choisir($e->zone, Zone::class, $d, Colonne::Zone, $changements);
        $e->arrondissement = $this->choisir($e->arrondissement, Arrondissement::class, $d, Colonne::Arrondissement, $changements);
        foreach (['ville' => Colonne::Ville, 'chefferie' => Colonne::Chefferie, 'adresse' => Colonne::Adresse, 'telephone' => Colonne::Telephone, 'email' => Colonne::Email, 'siteWeb' => Colonne::SiteWeb] as $champ => $colonne) {
            if ($poser($e->{$champ}, $d->texte($colonne), $colonne)) {
                $e->{$champ} = $d->texte($colonne);
            }
        }
        $rnFige = isset($paquet->attestes[(int) $e->getId()]);
        if ($rnFige && ((null !== $d->texte(Colonne::NumeroRn) && $d->texte(Colonne::NumeroRn) !== $e->getNumeroRn())
            || (null !== $d->dateRn && $d->dateRn->format('Y-m-d') !== $e->getDateRn()?->format('Y-m-d')))) {
            $d->avertir('rn_definitif', Colonne::NumeroRn); // RG-15, comme à l'écran.
        }
        $numeroRn = !$rnFige && $poser($e->getNumeroRn(), $d->texte(Colonne::NumeroRn), Colonne::NumeroRn);
        $dateRn = !$rnFige && $poser($e->getDateRn()?->format('Y-m-d'), $d->dateRn?->format('Y-m-d'), Colonne::DateRn);
        if ($numeroRn || $dateRn) {
            $e->corrigerRn($numeroRn ? $d->texte(Colonne::NumeroRn) : $e->getNumeroRn(), $dateRn ? $d->dateRn : $e->getDateRn());
        }
        if (null !== $d->position && !$e->estPlaceEn(...$d->position)) {
            // Une seule position attend à la fois, comme à l'écran (docs/12, 27/12/2026).
            $attente = $paquet->positions[(int) $e->getId()] ?? null;
            $identique = true === $attente?->estEn(...$d->position);
            if (!$identique || $this->positionValidee) {
                $position = $identique ? $attente : new PositionGps($e, $d->position[0], $d->position[1], SourcePosition::Import, $paquet->auteur, $paquet->maintenant);
                if ($this->positionValidee) {
                    $position->valider($paquet->auteur, $paquet->maintenant);
                } elseif (null !== $attente) {
                    $this->em->remove($attente);
                }
                $this->ajouter($position, $paquet, $ligne);
                $changements[] = Colonne::Latitude;
            }
        }

        return [...$changements, ...$this->actes($e, $d, $paquet, $ligne), ...$this->fondateur($e, $d, $paquet, $ligne), ...$this->chef($e, $d, $paquet, $ligne)];
    }

    /** @return list<Colonne> */
    private function actes(Etablissement $e, DonneesLigne $d, Paquet $paquet, int $ligne): array
    {
        $connus = $paquet->actes[(int) $e->getId()] ?? [];
        $changements = [];
        foreach (['creation' => [Acte::CREATION, Colonne::RefCreation], 'ouverture' => [Acte::OUVERTURE, Colonne::RefOuverture], 'transformation' => [Acte::EXTENSION, Colonne::RefTransformation]] as $nom => [$code, $colonne]) {
            $lu = $d->actes[$nom] ?? null;
            if (null === $lu) {
                continue;
            }
            $jour = $lu['date']->format('Y-m-d');
            $identique = array_any($connus, static fn (Acte $a): bool => $a->getTypeActe()->getCode() === $code && $a->getReference() === $lu['reference'] && $a->getDateActe()->format('Y-m-d') === $jour);
            if ($identique) {
                continue;
            }
            $changements[] = $colonne;
            $acte = Acte::EXTENSION === $code ? null : array_find($connus, static fn (Acte $a): bool => $a->getTypeActe()->getCode() === $code);
            if (null !== $acte) {
                $acte->modifier(null, $lu['reference'], $lu['date'], $acte->getObjet(), $acte->getPieceJointe());
                $this->suivre($acte, $paquet, $ligne);
                continue;
            }
            $extension = Acte::EXTENSION === $code ? $this->parCode($paquet, TypeExtension::class, self::EXTENSION) : null;
            $this->ajouter(new Acte($e, $this->parCode($paquet, TypeActe::class, $code), $extension, $e->getDirectionCourante(), $lu['reference'], $lu['date'], null, null), $paquet, $ligne);
        }

        return $changements;
    }

    /** @return list<Colonne> */
    private function fondateur(Etablissement $e, DonneesLigne $d, Paquet $paquet, int $ligne): array
    {
        $actuel = $paquet->fondateurs[(int) $e->getId()] ?? null;
        $type = $d->fondateurType ?? $actuel?->getTypePersonne();
        $nom = $d->texte(Colonne::FondateurNom) ?? (null !== $type && $type === $actuel?->getTypePersonne() ? $actuel->getNom() ?? $actuel->getRaisonSociale() : null);
        $renseigne = null !== ($d->fondateurType ?? $d->fondateurSexe ?? $d->texte(Colonne::FondateurNom) ?? $d->texte(Colonne::FondateurTelephone) ?? $d->texte(Colonne::FondateurEmail) ?? $d->texte(Colonne::FondateurProfession));
        if (!$renseigne) {
            return [];
        }
        if (null === $type || null === $nom) {
            $d->avertir('fondateur_incomplet', null === $type ? Colonne::FondateurType : Colonne::FondateurNom);

            return [];
        }
        $fondateur = $actuel ?? new Fondateur($e);
        $etat = static fn (?Fondateur $f): array => null === $f ? [] : [$f->getTypePersonne(), $f->getNom(), $f->getSexe(), $f->getProfession(), $f->getRaisonSociale(), $f->telephone, $f->email];
        $avant = $etat($actuel);
        if (TypePersonne::Morale === $type) {
            if (null !== $d->fondateurSexe || null !== $d->texte(Colonne::FondateurProfession)) {
                $d->avertir('fondateur_morale', null === $d->fondateurSexe ? Colonne::FondateurProfession : Colonne::FondateurSexe);
            }
            $fondateur->definirPersonneMorale($nom, $actuel?->getRepresentantLegal());
        } else {
            $fondateur->definirPersonnePhysique($nom, $d->fondateurSexe ?? $actuel?->getSexe(), $d->texte(Colonne::FondateurProfession) ?? $actuel?->getProfession());
        }
        $fondateur->telephone = $d->texte(Colonne::FondateurTelephone) ?? $fondateur->telephone;
        $fondateur->email = $d->texte(Colonne::FondateurEmail) ?? $fondateur->email;
        $this->ajouter($fondateur, $paquet, $ligne);

        return $avant === $etat($fondateur) ? [] : [Colonne::FondateurNom];
    }

    /** @return list<Colonne> */
    private function chef(Etablissement $e, DonneesLigne $d, Paquet $paquet, int $ligne): array
    {
        $nom = $d->texte(Colonne::ChefNom);
        if (null === $nom && null === $d->chefPriseFonction) {
            return [];
        }
        if (null === $nom || null === $d->chefPriseFonction) {
            $d->avertir('chef_incomplet', null === $nom ? Colonne::ChefNom : Colonne::ChefPriseFonction);

            return [];
        }
        // Un chef est reconnu à sa date de prise de fonction (RG-36).
        $jour = $d->chefPriseFonction->format('Y-m-d');
        $connus = $paquet->chefs[(int) $e->getId()] ?? [];
        $chef = array_find($connus, static fn (ChefEtablissement $c): bool => $c->datePriseFonction->format('Y-m-d') === $jour);
        $dernier = !array_any($connus, static fn (ChefEtablissement $c): bool => $c->datePriseFonction->format('Y-m-d') > $jour);
        if ($dernier && $chef?->nom !== $nom) {
            $this->changement->signaler($e, $paquet->auteur);
        }
        $telephone = $d->texte(Colonne::ChefTelephone) ?? $chef?->telephone;
        $email = $d->texte(Colonne::ChefEmail) ?? $chef?->email;
        if (null === $chef) {
            $this->ajouter(new ChefEtablissement($e, $nom, $d->chefPriseFonction, $telephone, $email), $paquet, $ligne);

            return [Colonne::ChefNom];
        }
        if ([$chef->nom, $chef->telephone, $chef->email] === [$nom, $telephone, $email]) {
            return [];
        }
        [$chef->nom, $chef->telephone, $chef->email] = [$nom, $telephone, $email];
        $this->suivre($chef, $paquet, $ligne);

        return [Colonne::ChefNom];
    }

    /** RG-20 et RG-21 : « clandestin » n'est pas repris, « non fonctionnel » exige une raison. */
    private function statut(DonneesLigne $d): ?StatutEtablissement
    {
        $statut = $this->entite(StatutEtablissement::class, $d->element(Colonne::Statut));
        if (null !== $statut && !$statut->selectionnableCreation) {
            $d->refuser('statut_impossible', Colonne::Statut);
        } elseif (true === $statut?->raisonRequise && null === $d->element(Colonne::RaisonNonFonctionnel) && !self::refuse($d, Colonne::RaisonNonFonctionnel)) {
            $d->refuser('requis', Colonne::RaisonNonFonctionnel);
        }
        $raison = $d->element(Colonne::RaisonNonFonctionnel);
        if (null !== $raison && true !== $statut?->raisonRequise) {
            $d->avertir('raison_ignoree', Colonne::RaisonNonFonctionnel);
        } elseif (null !== $raison && null !== $d->raisonLibre) {
            $d->avertir('raison_libre', Colonne::RaisonNonFonctionnel, ['valeur' => mb_substr($d->raisonLibre, 0, 100), 'raison' => ['fr' => $raison->libelleFr, 'en' => $raison->libelleEn]]);
        }

        return $statut;
    }

    /** @return array{RaisonNonFonctionnel|null, string|null} */
    private function raison(DonneesLigne $d, StatutEtablissement $statut): array
    {
        return $statut->raisonRequise ? [$this->entite(RaisonNonFonctionnel::class, $d->element(Colonne::RaisonNonFonctionnel)), $d->raisonAutre] : [null, null];
    }

    /**
     * RG-22 : un changement est daté et ne remonte pas avant le précédent.
     *
     * @return list<Colonne>
     */
    private function changerStatut(Etablissement $e, DonneesLigne $d, ?StatutEtablissement $statut, Paquet $paquet, int $ligne): array
    {
        $raison = null === $statut ? [null, null] : $this->raison($d, $statut);
        if (null === $statut || ($statut === $e->getStatut() && $raison === [$e->getRaisonNonFonctionnel(), $e->getRaisonAutre()])) {
            // Une date seule n'est pas un changement de statut (RG-22).
            if (null !== $d->dateStatut && $d->dateStatut->format('Y-m-d') !== $e->getStatutDepuis()->format('Y-m-d')) {
                $d->avertir('date_statut_ignoree', Colonne::DateStatut);
            }

            return [];
        }
        $depuis = $d->dateStatut ?? $paquet->aujourdhui;
        if ($depuis->format('Y-m-d') < $e->getStatutDepuis()->format('Y-m-d')) {
            $d->avertir('statut_anterieur', Colonne::DateStatut);

            return [];
        }
        $e->changerStatut($statut, $depuis, ...$raison);
        $this->ajouter(new StatutHistorique($e, $paquet->auteur, $paquet->maintenant), $paquet, $ligne);

        return [Colonne::Statut];
    }

    /** Matricule comparé aux autres colonnes (docs/08 §4, étape 4) : jamais bloquant. */
    private function comparer(DonneesLigne $d, MatriculeDecode $lu, ?TypeEnseignement $type): void
    {
        if (!$lu->estConforme()) {
            $blocs = [];
            foreach (Langue::cases() as $langue) {
                $blocs[$langue->value] = implode(', ', array_map(fn (string $b): string => $this->traducteur->trans("bloc.$b", domain: 'import', locale: $langue->value), $lu->inconnus));
            }
            $d->avertir('matricule_non_conforme', Colonne::Matricule, ['blocs' => ['fr' => $blocs['fr'], 'en' => $blocs['en']]]);
            if (null !== $lu->suggestion) {
                $d->avertir('matricule_suggestion', Colonne::Matricule, ['suggestion' => $lu->suggestion]);
            }
        }
        $natures = array_filter(array_map(fn (Element $n): ?NatureTechnique => $this->entite(NatureTechnique::class, $n), $d->natures));
        $attendus = [
            BlocMatricule::Localisation->value => $this->entite(Arrondissement::class, $d->element(Colonne::Arrondissement))?->codeMatricule,
            BlocMatricule::Ordre->value => $this->entite(Ordre::class, $d->element(Colonne::Ordre))?->codeMatricule,
            BlocMatricule::Type->value => null === $type || ($type->necessiteNatures && [] === $natures) ? null : $this->regles->trouver($type, $natures)?->codeMatricule,
            BlocMatricule::SousSysteme->value => $this->entite(SousSysteme::class, $d->element(Colonne::SousSysteme))?->codeMatricule,
            BlocMatricule::Mode->value => $this->entite(ModeFonctionnement::class, $d->element(Colonne::ModeFonctionnement))?->codeMatricule,
            BlocMatricule::Cycles->value => $this->entite(Cycle::class, $d->element(Colonne::Cycles))?->codeMatricule,
        ];
        $ouverture = $d->actes['ouverture']['date'] ?? null;
        foreach ($lu->ecarts($attendus, null === $ouverture ? null : (int) $ouverture->format('Y')) as ['bloc' => $bloc, 'lu' => $code, 'attendu' => $attendu]) {
            $nom = [];
            foreach (Langue::cases() as $langue) {
                $nom[$langue->value] = $this->traducteur->trans("bloc.$bloc", domain: 'import', locale: $langue->value);
            }
            $d->avertir('matricule_ecart', Colonne::Matricule, ['bloc' => ['fr' => $nom['fr'], 'en' => $nom['en']], 'lu' => $code, 'attendu' => $attendu]);
        }
    }

    /**
     * Fiche « à compléter » (docs/08 §3).
     *
     * @param list<Acte> $actes déjà enregistrés
     */
    private function signalerManques(Etablissement $e, DonneesLigne $d, array $actes, bool $fondateur): bool
    {
        $a = static fn (string $nom, string $code): bool => isset($d->actes[$nom]) || array_any($actes, static fn (Acte $x): bool => $x->getTypeActe()->getCode() === $code);
        $manques = array_keys(array_filter([
            Colonne::NaturesTechniques->value => $e->getTypeEnseignement()->necessiteNatures && [] === $e->getNatures(),
            Colonne::SousSysteme->value => null === $e->sousSysteme, Colonne::Cycles->value => null === $e->cycle,
            Colonne::ModeFonctionnement->value => null === $e->modeFonctionnement, Colonne::Regime->value => null === $e->regime,
            Colonne::Arrondissement->value => null === $e->arrondissement,
            Colonne::RefCreation->value => !$a('creation', Acte::CREATION), Colonne::RefOuverture->value => !$a('ouverture', Acte::OUVERTURE),
            Colonne::FondateurNom->value => $e->aUnFondateur() && !$fondateur && (null === $d->fondateurType || null === $d->texte(Colonne::FondateurNom)),
        ]));
        if ([] === $manques) {
            return false;
        }
        $noms = [];
        foreach (Langue::cases() as $langue) {
            $noms[$langue->value] = implode(', ', array_map(fn (string $c): string => $this->traducteur->trans("colonne.$c", domain: 'import', locale: $langue->value), $manques));
        }
        $d->avertir('a_completer', null, ['champs' => ['fr' => $noms['fr'], 'en' => $noms['en']]]);

        return true;
    }

    /** @return list<NatureTechnique> */
    private function natures(DonneesLigne $d, TypeEnseignement $type): array
    {
        if (!$type->necessiteNatures) {
            if ([] !== $d->natures) {
                $d->avertir('natures_inutiles', Colonne::NaturesTechniques);
            }

            return [];
        }

        return array_values(array_filter(array_map(fn (Element $n): ?NatureTechnique => $this->entite(NatureTechnique::class, $n), $d->natures)));
    }

    /**
     * @param array<Referentiel> $elements
     *
     * @return list<string>
     */
    private static function codesDe(array $elements): array
    {
        $codes = array_map(static fn (Referentiel $e): string => $e->getCode(), array_values($elements));
        sort($codes);

        return $codes;
    }

    /** @return array<string, string|null> élément du fichier, par bloc du matricule */
    private function codes(DonneesLigne $d): array
    {
        return [
            BlocMatricule::Localisation->value => $d->element(Colonne::Arrondissement)?->code, BlocMatricule::Ordre->value => $d->element(Colonne::Ordre)?->code,
            BlocMatricule::Type->value => $d->element(Colonne::TypeEnseignement)?->code, BlocMatricule::SousSysteme->value => $d->element(Colonne::SousSysteme)?->code,
            BlocMatricule::Mode->value => $d->element(Colonne::ModeFonctionnement)?->code, BlocMatricule::Cycles->value => $d->element(Colonne::Cycles)?->code,
        ];
    }

    /** Vide sans arrondissement : le nom seul ne prouve rien. */
    public static function empreinte(string $nom, ?int $arrondissement): ?string
    {
        return null === $arrondissement ? null : hash('xxh128', $arrondissement.'|'.Normalisation::cle($nom));
    }

    private static function refuse(DonneesLigne $d, Colonne $colonne): bool
    {
        return array_any($d->erreurs, static fn (Message $m): bool => $m->champ === $colonne->value);
    }

    private function ajouter(object $entite, Paquet $paquet, int $ligne): void
    {
        $this->em->persist($entite);
        $this->suivre($entite, $paquet, $ligne);
    }

    /** L'audit cite le lot et la ligne (docs/08 §4, étape 6). */
    private function suivre(object $entite, Paquet $paquet, int $ligne): void
    {
        $this->audit->rattacher($entite, "import:$paquet->lot:$ligne");
    }

    /**
     * Élément du fichier, ou l'actuel si la cellule est vide.
     *
     * @template T of Referentiel
     *
     * @param T|null          $actuel
     * @param class-string<T> $classe
     * @param list<Colonne>   $changements complétée si la valeur change
     *
     * @return T|null
     */
    private function choisir(?Referentiel $actuel, string $classe, DonneesLigne $d, Colonne $colonne, array &$changements): ?Referentiel
    {
        $valeur = $this->entite($classe, $d->element($colonne));
        if (null === $valeur || $valeur === $actuel) {
            return $actuel;
        }
        $changements[] = $colonne;

        return $valeur;
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return T|null
     */
    private function entite(string $classe, ?Element $element): ?Referentiel
    {
        return null === $element ? null : $this->em->find($classe, $element->id);
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function parCode(Paquet $paquet, string $classe, string $code): Referentiel
    {
        $paquet->ids[$classe][$code] ??= $this->em->getRepository($classe)->findOneBy(['code' => $code])?->getId() ?? throw new \LogicException("Élément absent : $classe $code.");

        return $this->em->find($classe, $paquet->ids[$classe][$code]) ?? throw new \LogicException("Élément absent : $classe $code.");
    }
}
