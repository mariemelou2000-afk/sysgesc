<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\StatutPosition;
use App\Geographie\Proximite\Centre;
use App\Geographie\Proximite\TypeCentre;
use App\Immatriculation\Entity\VerificationProximite;
use Doctrine\ORM\EntityManagerInterface;

/** Dernière vérification de proximité d'un dossier, et si elle vaut encore pour la position actuelle (RG-108). */
final readonly class EtatProximite
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** La position proposée d'abord : c'est elle que le validateur examine. */
    public function centre(Etablissement $e): ?Centre
    {
        $attente = $this->em->getRepository(PositionGps::class)->findOneBy(['etablissement' => $e, 'statut' => StatutPosition::EnAttente]);
        $position = null === $attente ? $e->getPosition() : ['latitude' => (float) $attente->getLatitude(), 'longitude' => (float) $attente->getLongitude()];

        return null === $position ? null : new Centre(TypeCentre::Etablissement, $position['latitude'], $position['longitude'], $e);
    }

    public function derniere(Etablissement $e): ?VerificationProximite
    {
        return $this->em->getRepository(VerificationProximite::class)->findOneBy(['dossier' => $e->getDossier()], ['id' => 'DESC']);
    }

    public function aJour(Etablissement $e): bool
    {
        $centre = $this->centre($e);

        return null !== $centre && $this->derniere($e)?->getCentre() === ['latitude' => $centre->latitude, 'longitude' => $centre->longitude];
    }
}
