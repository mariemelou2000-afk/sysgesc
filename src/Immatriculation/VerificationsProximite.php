<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\StatutPosition;
use App\Geographie\Dto\DemandeProximite;
use App\Geographie\Proximite\Centre;
use App\Geographie\Proximite\PresentationVoisins;
use App\Geographie\Proximite\Proximite;
use App\Geographie\Proximite\RechercheVoisins;
use App\Geographie\Proximite\TypeCentre;
use App\Geographie\Proximite\Voisinage;
use App\Immatriculation\Entity\VerificationProximite;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Voisins d'un établissement à immatriculer (US-099, RG-108) : l'outil informe, le validateur décide. */
final readonly class VerificationsProximite
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Proximite $proximite,
        private RechercheVoisins $recherche,
        private PresentationVoisins $presentation,
        private Calendrier $calendrier,
    ) {
    }

    /** À la saisie d'une position ; sans effet une fois l'établissement immatriculé. */
    public function lancerPourDossier(Etablissement $e, Utilisateur $auteur): void
    {
        if (null !== $e->getMatricule() || !$this->droits->possede($auteur, Permission::ProximiteVerifier)) {
            return;
        }
        $centre = $this->centre($e);
        // Position renvoyée sans changement : la vérification faite vaut toujours.
        $derniere = $this->derniere($e);
        if (null !== $centre && !$this->vautEncore($derniere, $centre)) {
            try {
                // La première de chaque dossier est toujours faite (RG-108) ; déplacer ensuite le point est une recherche comme une autre.
                $this->proximite->compter($auteur, duJour: null !== $derniere);
            } catch (HttpExceptionInterface) {
                // La position est gardée ; l'écran dit que la vérification reste à faire.
                return;
            }
            $this->enregistrer($e, $centre, $this->proximite->rayonDefaut(), $auteur);
        }
    }

    public function relancer(Etablissement $e, ?int $rayonM, Utilisateur $auteur): void
    {
        $this->droits->exiger($auteur, Permission::ProximiteVerifier);
        if (null !== $e->getMatricule()) {
            throw new ErreurMetier('dossier.etat_incompatible', statut: 409);
        }
        $rayon = $this->proximite->rayon($rayonM);
        $centre = $this->centre($e) ?? throw new ErreurMetier('proximite.sans_position');
        $this->proximite->compter($auteur);
        $this->enregistrer($e, $centre, $rayon, $auteur);
    }

    /** L'appelant vérifie le droit de valider. */
    public function commenter(Etablissement $e, ?string $commentaire): void
    {
        $verification = $this->derniere($e) ?? throw new ErreurMetier('proximite.non_effectuee');
        if (null !== $e->getMatricule()) {
            throw new ErreurMetier('dossier.etat_incompatible', statut: 409);
        }
        $verification->commentaire = Controle::texte($commentaire);
        $this->em->flush();
    }

    /** @return array<string, mixed> */
    public function presenter(Etablissement $e, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::ProximiteVerifier);
        $centre = $this->centre($e);
        $verification = $this->derniere($e);
        $ouvert = null === $e->getMatricule();

        return [
            'verification' => null === $verification ? null : $this->decrire($verification, $e, $compte),
            // La position a changé depuis, par exemple à sa validation.
            'a_refaire' => $ouvert && null !== $centre && null !== $verification && !$this->vautEncore($verification, $centre),
            'position' => null !== $centre,
            'droits' => [
                'relancer' => $ouvert && null !== $centre && $this->peutRelancer($compte, $e),
                'commenter' => $ouvert && null !== $verification && $this->droits->permet($compte, Permission::ImmatriculationValider, $e),
            ],
        ];
    }

    public function peutRelancer(Utilisateur $compte, Etablissement $e): bool
    {
        return $this->droits->permet($compte, Permission::ImmatriculationSoumettre, $e) || $this->droits->permet($compte, Permission::ImmatriculationValider, $e);
    }

    /** @return array<string, mixed> */
    private function decrire(VerificationProximite $verification, Etablissement $e, Utilisateur $compte): array
    {
        $voisinage = $verification->getVoisinage();
        $auteur = $verification->getUtilisateur();

        return [
            'date' => $verification->getCreeLe()->format(\DATE_ATOM),
            'auteur' => trim($auteur->getPrenom().' '.$auteur->getNom()),
            'centre' => $verification->getCentre(),
            'commentaire' => $verification->commentaire,
            ...$this->presentation->presenter($voisinage, $compte, $this->concurrents($voisinage, $e)),
        ];
    }

    /**
     * Voisins privés de même type et de même sous-système, pour un établissement privé.
     *
     * @return list<int>
     */
    private function concurrents(Voisinage $voisinage, Etablissement $e): array
    {
        if (Secteur::Prive !== $e->getSecteur()) {
            return [];
        }

        return array_column(array_filter($voisinage->voisins, static fn (array $v): bool => Secteur::Prive->value === $v['secteur']
            && $v['type'] === $e->getTypeEnseignement()->getCode() && null !== $v['sous_systeme'] && $v['sous_systeme'] === $e->sousSysteme?->getCode()), 'id');
    }

    private function enregistrer(Etablissement $e, Centre $centre, int $rayonM, Utilisateur $auteur): void
    {
        $voisinage = $this->recherche->chercher($centre, $rayonM, new DemandeProximite(TypeCentre::Etablissement), $auteur);
        $this->em->persist(new VerificationProximite($e->getDossier(), $auteur, $centre, $voisinage, $this->calendrier->maintenant()));
        $this->proximite->noter(ActionAudit::Proximite, $centre, $voisinage, ['dossier' => $e->getDossier()->getId()]);
    }

    /** La position proposée d'abord : c'est elle que le validateur examine. */
    private function centre(Etablissement $e): ?Centre
    {
        $attente = $this->em->getRepository(PositionGps::class)->findOneBy(['etablissement' => $e, 'statut' => StatutPosition::EnAttente]);
        $position = null === $attente ? $e->getPosition() : ['latitude' => (float) $attente->getLatitude(), 'longitude' => (float) $attente->getLongitude()];

        return null === $position ? null : new Centre(TypeCentre::Etablissement, $position['latitude'], $position['longitude'], $e);
    }

    private function vautEncore(?VerificationProximite $verification, Centre $centre): bool
    {
        return null !== $verification && $verification->getCentre() === ['latitude' => $centre->latitude, 'longitude' => $centre->longitude];
    }

    private function derniere(Etablissement $e): ?VerificationProximite
    {
        return $this->em->getRepository(VerificationProximite::class)->findOneBy(['dossier' => $e->getDossier()], ['id' => 'DESC']);
    }
}
