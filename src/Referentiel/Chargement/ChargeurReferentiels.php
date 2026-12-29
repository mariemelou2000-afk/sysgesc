<?php

declare(strict_types=1);

namespace App\Referentiel\Chargement;

use App\Codification\Entity\RegleCodeType;
use App\Codification\Versions;
use App\Commun\Normalisation;
use App\Import\Entity\AliasImport;
use App\Recherche\SynchronisationFiltres;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\DelegationReferentiel;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\Entity\TypePiece;
use App\Referentiel\Entity\Zone;
use App\Referentiel\Secteur;
use App\Referentiel\TypeValeur;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Charge referentiels/*.csv. Ajoute seulement les éléments manquants : relancé, il ne crée aucun
 * doublon et n'écrase aucune correction faite dans l'administration.
 */
final class ChargeurReferentiels
{
    /** Repris par l'historique des codes, qui l'affiche dans la langue de l'utilisateur. */
    public const string COMMENTAIRE_VERSION = 'app:referentiels:charger';

    /** @var array<class-string, array<array-key, object>> éléments connus, par classe et par clé */
    private array $connus = [];
    private BilanChargement $bilan;
    private bool $codesAjoutes = false;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LecteurCsv $lecteur,
        private readonly Versions $versions,
        private readonly SynchronisationFiltres $filtres,
    ) {
        $this->bilan = new BilanChargement();
    }

    /** Tout ou rien : une anomalie dans un fichier annule l'ensemble. */
    public function charger(): BilanChargement
    {
        $this->connus = [];
        $this->bilan = new BilanChargement();
        $this->codesAjoutes = false;

        $this->em->wrapInTransaction(function (): void {
            $this->versions->verrouiller();
            $this->geographie();
            $this->enseignement();
            $this->niveauxEtSpecialites();
            $this->gestion();
            $this->profil();
            $this->reglesCodeType();
            $this->delegations();
            $this->alias();
            $this->filtres->completer($this->em, $this->bilan);
            $this->versionner();
        });

        return $this->bilan;
    }

    /** Les toponymes sont identiques dans les deux langues (referentiels/README.md, point 11). */
    private function geographie(): void
    {
        $this->liste(Region::class, 'regions.csv', static function (LigneCsv $l, string $code): Region {
            $region = new Region($code, $l->texte('libelle'), $l->texte('libelle'), $code);
            $region->codeStatExcel = $l->facultatif('code_stat_excel');

            return $region;
        }, avecCode: true);
        $this->liste(Departement::class, 'departements.csv', function (LigneCsv $l, string $code): Departement {
            $departement = new Departement($code, $l->texte('libelle'), $l->texte('libelle'), $this->lien(Region::class, $l, 'region_code'));
            $departement->codeMatricule = $code;

            return $departement;
        }, avecCode: true);
        $this->liste(Arrondissement::class, 'arrondissements.csv', function (LigneCsv $l, string $code): Arrondissement {
            $arrondissement = new Arrondissement($code, $l->texte('libelle'), $l->texte('libelle'), $this->lien(Departement::class, $l, 'departement_code'));
            $arrondissement->codeMatricule = $code;

            return $arrondissement;
        }, avecCode: true);
    }

    private function enseignement(): void
    {
        $this->listeSimple(Direction::class, 'directions.csv');
        $this->listeSimple(FamilleNiveau::class, 'familles_niveaux.csv');
        $this->listeSimple(NatureTechnique::class, 'natures_techniques.csv');

        /** @var array<string, list<FamilleNiveau>> $familles */
        $familles = [];
        foreach ($this->lecteur->lire('types_enseignement_familles.csv') as $ligne) {
            $familles[$ligne->texte('type_enseignement_code')][] = $this->lien(FamilleNiveau::class, $ligne, 'famille_code');
        }
        $this->liste(TypeEnseignement::class, 'types_enseignement.csv', function (LigneCsv $l, string $code) use ($familles): TypeEnseignement {
            $type = new TypeEnseignement($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'), $this->lien(Direction::class, $l, 'direction_code'));
            $type->necessiteNatures = $l->estOui('necessite_natures_techniques');
            $type->necessiteBranche = $l->estOui('necessite_branche');
            foreach ($familles[$code] ?? [] as $famille) {
                $type->familles->add($famille);
            }

            return $type;
        });
        $this->liste(Branche::class, 'branches.csv', fn (LigneCsv $l, string $code): Branche => new Branche(
            $code,
            $l->texte('libelle_fr'),
            $l->facultatif('libelle_en'),
            $this->lien(TypeEnseignement::class, $l, 'type_enseignement_code'),
        ));

        $this->liste(Ordre::class, 'ordres.csv', static fn (LigneCsv $l, string $code): Ordre => new Ordre(
            $code,
            $l->texte('libelle_fr'),
            $l->facultatif('libelle_en'),
            Secteur::tryFrom($l->texte('secteur')) ?? throw $l->erreur('valeur_inconnue', 'secteur'),
            $l->texte('code_matricule'),
        ), avecCode: true);
        foreach ([SousSysteme::class => 'sous_systemes.csv', ModeFonctionnement::class => 'modes_fonctionnement.csv', Cycle::class => 'cycles.csv'] as $classe => $fichier) {
            $this->liste($classe, $fichier, static fn (LigneCsv $l, string $code): SousSysteme|ModeFonctionnement|Cycle => new $classe(
                $code,
                $l->texte('libelle_fr'),
                $l->facultatif('libelle_en'),
                $l->texte('code_matricule'),
            ), avecCode: true);
        }
    }

    private function niveauxEtSpecialites(): void
    {
        $this->liste(Niveau::class, 'niveaux.csv', function (LigneCsv $l, string $code): Niveau {
            $niveau = new Niveau($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'), $this->lien(FamilleNiveau::class, $l, 'famille'));
            $niveau->sousSysteme = null === $l->facultatif('sous_systeme') ? null : $this->lien(SousSysteme::class, $l, 'sous_systeme');
            $niveau->cycleNumero = null === $l->facultatif('cycle') ? null : $l->entier('cycle');

            return $niveau;
        });
        // Une même série existe à plusieurs niveaux : le niveau fait partie du code (4EME_ESP).
        $this->liste(
            OptionNiveau::class,
            'options_enseignement_general.csv',
            fn (LigneCsv $l, string $code): OptionNiveau => new OptionNiveau($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'), $this->lien(Niveau::class, $l, 'niveau_code')),
            static fn (LigneCsv $l): string => $l->texte('niveau_code').'_'.$l->texte('option_code'),
        );
        $this->liste(Specialite::class, 'specialites.csv', function (LigneCsv $l, string $code): Specialite {
            $specialite = new Specialite($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'), $l->texte('acronyme_fr'));
            $specialite->acronymeEn = $l->facultatif('acronyme_en');
            $specialite->familleExcel = $l->facultatif('famille_excel');
            if (null !== $l->facultatif('nature_proposee')) {
                $specialite->natures->add($this->lien(NatureTechnique::class, $l, 'nature_proposee'));
            }

            return $specialite;
        }, static fn (LigneCsv $l): string => self::codeDepuisAcronyme($l->texte('acronyme_fr')));
    }

    private function gestion(): void
    {
        $this->liste(Regime::class, 'regimes.csv', static function (LigneCsv $l, string $code): Regime {
            $regime = new Regime($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'));
            $regime->internat = $l->estOui('internat');

            return $regime;
        });
        foreach ([Zone::class => 'zones.csv', RaisonNonFonctionnel::class => 'raisons_non_fonctionnel.csv'] as $classe => $fichier) {
            $this->listeSimple($classe, $fichier);
        }
        $this->liste(StatutEtablissement::class, 'statuts_etablissement.csv', static function (LigneCsv $l, string $code): StatutEtablissement {
            $statut = new StatutEtablissement($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'));
            $statut->defautCreation = $l->estOui('defaut_creation');
            $statut->selectionnableCreation = $l->estOui('selectionnable_creation');
            $statut->raisonRequise = $l->estOui('raison_requise');
            $statut->excluProximite = $l->estOui('exclu_proximite');

            return $statut;
        });
        $this->liste(TypeActe::class, 'types_acte.csv', static function (LigneCsv $l, string $code): TypeActe {
            $type = new TypeActe($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'));
            $type->obligatoireImmatriculation = $l->estOui('obligatoire_immatriculation');

            return $type;
        });
        $this->liste(TypeExtension::class, 'types_extension.csv', static function (LigneCsv $l, string $code): TypeExtension {
            $type = new TypeExtension(
                $code,
                $l->texte('libelle_fr'),
                $l->facultatif('libelle_en'),
                EffetExtension::tryFrom($l->texte('effet')) ?? throw $l->erreur('valeur_inconnue', 'effet'),
            );
            $type->setNote($l->facultatif('effet_automatique'));

            return $type;
        });
        $this->liste(TypePiece::class, 'types_pieces.csv', static function (LigneCsv $l, string $code): TypePiece {
            $type = new TypePiece($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'));
            $type->obligatoireValidation = $l->estOui('obligatoire_validation');

            return $type;
        });
        $this->liste(CategorieMedia::class, 'categories_media.csv', static function (LigneCsv $l, string $code): CategorieMedia {
            $categorie = new CategorieMedia($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'));
            $categorie->unique = $l->estOui('unique');

            return $categorie;
        });
    }

    private function profil(): void
    {
        $this->liste(TypeLocal::class, 'types_locaux.csv', static function (LigneCsv $l, string $code): TypeLocal {
            $type = new TypeLocal($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'));
            $type->groupe = $l->facultatif('groupe');

            return $type;
        });
        $this->liste(Commodite::class, 'commodites_profil.csv', function (LigneCsv $l, string $code): Commodite {
            $commodite = new Commodite(
                $code,
                $l->texte('libelle_fr'),
                $l->facultatif('libelle_en'),
                TypeValeur::tryFrom($l->texte('type_valeur')) ?? throw $l->erreur('valeur_inconnue', 'type_valeur'),
            );
            $commodite->liste = $l->facultatif('liste_associee');
            $commodite->siCommodite = null === $l->facultatif('si_commodite') ? null : $this->lien(Commodite::class, $l, 'si_commodite');
            $commodite->siInternat = $l->estOui('si_internat');

            return $commodite;
        });
        $this->liste(
            ListeDiverse::class,
            'listes_diverses.csv',
            static fn (LigneCsv $l, string $code): ListeDiverse => new ListeDiverse($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en'), $l->texte('liste')),
            cle: static fn (LigneCsv $l): string => $l->texte('liste').'/'.$l->texte('code'),
        );
    }

    private function reglesCodeType(): void
    {
        $fichier = 'regles_code_type.csv';
        $connues = [];
        foreach ($this->em->getRepository(RegleCodeType::class)->findAll() as $regle) {
            $connues[$regle->getTypeEnseignement()->getCode().'/'.$regle->getSignatureNatures()] = true;
        }
        foreach ($this->lecteur->lire($fichier) as $ligne) {
            $type = $this->lien(TypeEnseignement::class, $ligne, 'type_enseignement_code');
            $signature = $ligne->facultatif('signature_natures') ?? '';
            if (isset($connues[$type->getCode().'/'.$signature])) {
                $this->bilan->present($fichier);
                continue;
            }
            $regle = new RegleCodeType($type, $signature, $ligne->texte('code_matricule'));
            $regle->note = $ligne->facultatif('note');
            $this->em->persist($regle);
            $this->codesAjoutes = true;
            $this->bilan->ajoute($fichier);
        }
    }

    private function delegations(): void
    {
        $fichier = 'delegations_referentiels.csv';
        $connues = [];
        foreach ($this->em->getRepository(DelegationReferentiel::class)->findAll() as $delegation) {
            $connues[$delegation->direction->getCode().'/'.$delegation->familleNiveau->getCode()] = true;
        }
        foreach ($this->lecteur->lire($fichier) as $ligne) {
            $direction = $this->lien(Direction::class, $ligne, 'direction_code');
            $famille = $this->lien(FamilleNiveau::class, $ligne, 'famille_code');
            if (isset($connues[$direction->getCode().'/'.$famille->getCode()])) {
                $this->bilan->present($fichier);
                continue;
            }
            $this->em->persist(new DelegationReferentiel($direction, $famille, $ligne->estOui('actif')));
            $this->bilan->ajoute($fichier);
        }
    }

    /** Graphies de la géographie rencontrées dans les fichiers (docs/08 §4) ; la cible y est donnée par son libellé. */
    private function alias(): void
    {
        $fichier = 'alias_geographiques.csv';
        $niveaux = ['DEPARTEMENT' => ['departement', Departement::class], 'ARRONDISSEMENT' => ['arrondissement', Arrondissement::class]];
        $connus = [];
        foreach ($this->em->getRepository(AliasImport::class)->findAll() as $alias) {
            $connus[$alias->getListe().'/'.$alias->getAliasNormalise()] = true;
        }
        foreach ($this->lecteur->lire($fichier) as $ligne) {
            [$liste, $classe] = $niveaux[$ligne->texte('niveau')] ?? throw $ligne->erreur('valeur_inconnue', 'niveau');
            $alias = Normalisation::cle($ligne->texte('alias_normalise'));
            if (isset($connus["$liste/$alias"])) {
                $this->bilan->present($fichier);
                continue;
            }
            $cible = Normalisation::cle($ligne->texte('cible_libelle'));
            $element = array_find($this->connus[$classe], static fn (object $e): bool => $e instanceof Referentiel && Normalisation::cle($e->getLibelleFr()) === $cible);
            if (!$element instanceof Referentiel) {
                if ([] === $connus) {
                    throw $ligne->erreur('valeur_inconnue', 'cible_libelle');
                }
                // Libellé corrigé et graphie retirée depuis le premier chargement.
                $this->bilan->present($fichier);
                continue;
            }
            $this->em->persist(new AliasImport($liste, $alias, $element->getCode(), $ligne->facultatif('note')));
            $this->bilan->ajoute($fichier);
        }
    }

    /** Tout ajout de codes du matricule crée une version de codification (docs/06 §4 bis). */
    private function versionner(): void
    {
        if (!$this->codesAjoutes) {
            return;
        }
        $this->versions->creer(self::COMMENTAIRE_VERSION);
    }

    /** @param class-string<Direction|FamilleNiveau|NatureTechnique|Zone|RaisonNonFonctionnel> $classe */
    private function listeSimple(string $classe, string $fichier): void
    {
        $this->liste($classe, $fichier, static fn (LigneCsv $l, string $code): Referentiel => new $classe($code, $l->texte('libelle_fr'), $l->facultatif('libelle_en')));
    }

    /**
     * @param class-string<Referentiel>               $classe
     * @param \Closure(LigneCsv, string): Referentiel $creer
     * @param (\Closure(LigneCsv): string)|null       $code     par défaut, la colonne « code »
     * @param (\Closure(LigneCsv): string)|null       $cle      par défaut, le code
     * @param bool                                    $avecCode la liste porte un code du matricule
     */
    private function liste(string $classe, string $fichier, \Closure $creer, ?\Closure $code = null, ?\Closure $cle = null, bool $avecCode = false): void
    {
        $this->connus[$classe] = [];
        foreach ($this->em->getRepository($classe)->findAll() as $element) {
            $this->connus[$classe][self::cle($element)] = $element;
        }

        $rang = 0;
        foreach ($this->lecteur->lire($fichier) as $ligne) {
            ++$rang;
            $valeurCode = null === $code ? $ligne->texte('code') : $code($ligne);
            $valeurCle = mb_strtoupper(null === $cle ? $valeurCode : $cle($ligne));
            if (isset($this->connus[$classe][$valeurCle])) {
                $this->bilan->present($fichier);
                continue;
            }

            $element = $creer($ligne, $valeurCode);
            $element->marquerInitial();
            $element->setRang(null === $ligne->siPresente('rang') ? $rang : $ligne->entier('rang'));
            $element->setAVerifier('OUI' === mb_strtoupper($ligne->siPresente('a_verifier') ?? ''));
            $element->setNote($ligne->siPresente('note') ?? $element->getNote());
            $this->em->persist($element);
            $this->connus[$classe][$valeurCle] = $element;
            $this->codesAjoutes = $this->codesAjoutes || $avecCode;
            $this->bilan->ajoute($fichier);
        }
    }

    /**
     * Élément désigné par son code dans une colonne.
     *
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function lien(string $classe, LigneCsv $ligne, string $colonne): Referentiel
    {
        $element = $this->connus[$classe][mb_strtoupper($ligne->texte($colonne))] ?? null;

        return $element instanceof $classe ? $element : throw $ligne->erreur('valeur_inconnue', $colonne);
    }

    /** En majuscules : la base ne distingue pas la casse des codes. */
    private static function cle(Referentiel $element): string
    {
        return mb_strtoupper($element instanceof ListeDiverse ? $element->liste.'/'.$element->getCode() : $element->getCode());
    }

    /** « ACC (MKT) » devient « ACC_MKT ». */
    private static function codeDepuisAcronyme(string $acronyme): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($acronyme)), '_');
    }
}
