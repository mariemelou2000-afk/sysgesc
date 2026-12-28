<?php

declare(strict_types=1);

namespace App\Recherche\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Partie de la carte affichée, avec la même recherche que la liste. */
final readonly class DemandeCarte
{
    public function __construct(
        #[Assert\Range(min: -90, max: 90)]
        public float $sud,
        #[Assert\Range(min: -90, max: 90)]
        public float $nord,
        // Une carte très éloignée fait plusieurs fois le tour de la Terre.
        #[Assert\Range(min: -1080, max: 1080)]
        public float $ouest,
        #[Assert\Range(min: -1080, max: 1080)]
        public float $est,
        #[Assert\Range(min: 0, max: 22)]
        public int $zoom,
        #[Assert\Choice(['SECTEUR', 'TYPE_ENSEIGNEMENT', 'STATUT'])]
        public string $couleur = 'SECTEUR',
        #[Assert\Valid]
        public DemandeRecherche $recherche = new DemandeRecherche(),
    ) {
    }
}
