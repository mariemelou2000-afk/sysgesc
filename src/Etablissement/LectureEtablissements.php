<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\ChampsEtablissement;
use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Etablissement\Entity\Etablissement;
use App\Extension\Applications;
use App\Immatriculation\Dossiers;
use App\Referentiel\Entity\NatureTechnique;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Accès à une fiche et sa présentation, selon les droits du compte. */
final readonly class LectureEtablissements
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Liens $liens,
        private FiltrePerimetre $perimetre,
        private PiecesJointes $pieces,
        private Actes $actes,
        private Fondateurs $fondateurs,
        private Chefs $chefs,
        private Statuts $statuts,
        private Positions $positions,
        private ChampsEtablissement $champs,
        private Dossiers $dossiers,
        private DonneesValidees $donneesValidees,
        private ClassesOuvertes $classes,
        private Equipements $equipements,
        private Medias $medias,
        private Completude $completude,
        private Applications $applications,
    ) {
    }

    /** Hors du périmètre de lecture, la fiche est introuvable ; sans la permission demandée, elle est refusée. */
    public function trouver(int $id, Utilisateur $compte, Permission $permission = Permission::EtablissementVoir): Etablissement
    {
        $etablissement = $this->em->find(Etablissement::class, $id);
        if (null === $etablissement || !$this->droits->permet($compte, Permission::EtablissementVoir, $etablissement)) {
            throw new NotFoundHttpException();
        }
        if (!$this->droits->permet($compte, $permission, $etablissement)) {
            throw new AccessDeniedException();
        }

        return $etablissement;
    }

    /** @return array<string, mixed> */
    public function presenter(Etablissement $e, Utilisateur $compte): array
    {
        $libre = !$e->estVerrouille();
        $modifiable = $libre && $this->droits->permet($compte, Permission::EtablissementModifier, $e);

        $personnelles = $this->droits->permet($compte, Permission::DonneesPersonnellesVoir, $e);
        $proposeur = $this->droits->permet($compte, Permission::GpsProposer, $e);

        $fiche = [
            'id' => $e->getId(),
            'nom' => $e->getNom(),
            'matricule' => $e->getMatricule(),
            'matricule_importe' => $e->estMatriculeImporte(),
            // Vide sans matricule ; faux : hérité, avec des blocs non reconnus (RG-12).
            'matricule_conforme' => $e->estMatriculeConforme(),
            'statut_dossier' => $e->getStatutDossier()->value,
            // Vide : le compte ne traite pas les dossiers.
            'dossier' => $this->dossiers->presenter($e, $compte),
            'direction' => $this->liens->lien($e->getDirectionCourante()),
            'type_enseignement' => $this->liens->lien($e->getTypeEnseignement()),
            'ordre' => $this->liens->lien($e->getOrdre()),
            'branche' => $this->liens->lien($e->getBranche()),
            'natures' => array_map(fn (NatureTechnique $n): array => $this->liens->lien($n), $e->getNatures()),
            'devise' => $e->devise,
            'statut' => [
                'statut' => $this->liens->lien($e->getStatut()),
                'depuis' => $e->getStatutDepuis()->format('Y-m-d'),
                'raison' => $this->liens->lien($e->getRaisonNonFonctionnel()),
                'raison_autre' => $e->getRaisonAutre(),
            ],
            'statuts' => $this->statuts->lister($e),
            'localisation' => [
                'region' => $this->liens->lien($e->arrondissement?->departement->region),
                'departement' => $this->liens->lien($e->arrondissement?->departement),
                'arrondissement' => $this->liens->lien($e->arrondissement),
                'zone' => $this->liens->lien($e->zone),
                'ville' => $e->ville,
                'chefferie' => $e->chefferie,
            ],
            'position' => $e->getPosition(),
            // L'historique, propositions et rejets compris, est réservé à ceux qui y prennent part.
            'positions' => $proposeur ? $this->positions->lister($e) : null,
            'actes' => $this->actes->lister($e),
            // Extensions que ce compte peut appliquer, et ce qui l'en empêche encore.
            'applications' => $this->applications->lister($e, $compte),
            'homonymes' => $this->homonymes($e, $compte),
            // Vide : le compte n'a pas accès aux données personnelles.
            'contacts' => $this->voitContacts($compte, $e) ? [
                'adresse' => $e->adresse, 'telephone' => $e->telephone, 'email' => $e->email, 'site_web' => $e->siteWeb,
            ] : null,
            'profil' => [
                'sous_systeme' => $this->liens->lien($e->sousSysteme),
                'cycle' => $this->liens->lien($e->cycle),
                'mode_fonctionnement' => $this->liens->lien($e->modeFonctionnement),
                'regime' => $this->liens->lien($e->regime),
                'titre_propriete' => $e->titrePropriete,
                'superficie_m2' => $e->superficieM2,
            ],
            'classes' => $this->classes->lister($e),
            'equipements' => $this->equipements->lister($e),
            // Photos validées seulement, sauf pour ceux qui les envoient ou les valident (RG-34).
            'medias' => $this->medias->lister($e, $compte),
            // Avant le matricule, c'est l'avancement du dossier qui compte. Même accès que les contacts :
            // elle dit s'il y a un chef, et si le fondateur est une personne physique.
            'completude' => null !== $e->getMatricule() && $this->voitContacts($compte, $e) ? $this->completude->calculer($e) : null,
            // Même accès que les contacts.
            'chefs' => $this->voitContacts($compte, $e) ? $this->chefs->lister($e) : null,
            // Vides aussi quand « droits.personnelles » est faux.
            // Faux : établissement public, rien à demander sur un fondateur.
            'fondateur_attendu' => $e->aUnFondateur(),
            'fondateur' => $personnelles ? $this->fondateurs->presenter($e) : null,
            'pieces' => $personnelles ? $this->pieces->lister($e) : null,
            'modifie_le' => $e->getModifieLe()->format(\DATE_ATOM),
            // Pour l'affichage des boutons ; chaque adresse vérifie le droit de nouveau.
            'droits' => [
                'modifier' => $modifiable && Role::Etablissement !== $compte->getRole(),
                // Identité, localisation, profil, fondateur, arrêtés de création et d'ouverture.
                'immatriculation' => $modifiable && Role::Etablissement !== $compte->getRole() && $this->donneesValidees->modifiables($e, $compte),
                'supprimer' => $e->estSupprimable() && $this->droits->permet($compte, Permission::EtablissementSupprimer, $e),
                'contacts' => $modifiable,
                'devise' => $modifiable,
                'chefs' => $modifiable && $this->champs->permet($compte, 'chef_etablissement'),
                'classes' => $modifiable && $this->champs->permet($compte, 'classes_ouvertes'),
                'equipements' => $modifiable && $this->champs->permet($compte, 'commodites') && $this->champs->permet($compte, 'locaux'),
                'medias' => $libre && $this->droits->permet($compte, Permission::MediaTeleverser, $e),
                'medias_valider' => $this->droits->permet($compte, Permission::MediaValider, $e),
                'position' => $libre && $proposeur,
                'position_valider' => $this->droits->permet($compte, Permission::GpsValider, $e),
                'matricule_corriger' => null !== $e->getMatricule() && $this->droits->permet($compte, Permission::MatriculeCorrectionExceptionnelle, $e),
                'attestation' => Attestations::estImmatricule($e) && $this->droits->permet($compte, Permission::AttestationSuivre, $e),
                'compte' => Attestations::estImmatricule($e) && $this->droits->permet($compte, Permission::CompteEtablissementGerer, $e),
                'personnelles' => $personnelles,
                // Les actes et leurs pièces ont le même droit (docs/03 §3).
                'actes' => $libre && $this->droits->permet($compte, Permission::ActeSaisir, $e),
            ],
        ];

        return [...$fiche, 'empreintes' => Rubriques::empreintes($fiche)];
    }

    /**
     * Même nom, aux accents et majuscules près, dans le même arrondissement : simple avertissement (docs/04 §4),
     * limité à ce que le compte peut lire pour ne rien révéler au-delà.
     *
     * @return list<array{id: int|null, nom: string}>
     */
    private function homonymes(Etablissement $e, Utilisateur $compte): array
    {
        if (null === $e->arrondissement) {
            return [];
        }
        $requete = $this->em->createQueryBuilder()->select('h')->from(Etablissement::class, 'h')
            ->where('h.nom = :nom AND h.arrondissement = :arrondissement AND h <> :fiche')
            ->setParameter('nom', $e->getNom())->setParameter('arrondissement', $e->arrondissement)->setParameter('fiche', $e)
            ->orderBy('h.id')->setMaxResults(5);
        $this->perimetre->appliquer($requete, 'h', $compte, Permission::EtablissementVoir);
        /** @var list<Etablissement> $homonymes */
        $homonymes = $requete->getQuery()->getResult();

        return array_map(static fn (Etablissement $h): array => ['id' => $h->getId(), 'nom' => $h->getNom()], $homonymes);
    }

    /** Un établissement voit les contacts et les chefs qu'il tient à jour lui-même (docs/12, 27/12/2026). */
    private function voitContacts(Utilisateur $compte, Etablissement $e): bool
    {
        return $this->droits->permet($compte, Permission::DonneesPersonnellesVoir, $e)
            || (Role::Etablissement === $compte->getRole() && $this->droits->permet($compte, Permission::EtablissementModifier, $e));
    }
}
