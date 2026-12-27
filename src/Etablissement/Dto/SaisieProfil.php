<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Étape « Profil d'immatriculation » (docs/07 §3). Tout peut rester vide jusqu'à la soumission. */
final readonly class SaisieProfil
{
    public function __construct(
        public ?int $sousSysteme = null,
        public ?int $cycle = null,
        public ?int $modeFonctionnement = null,
        public ?int $regime = null,
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $titrePropriete = null,
        #[Assert\Range(notInRangeMessage: 'etablissement.superficie', min: 1, max: 100_000_000)]
        public ?int $superficieM2 = null,
    ) {
    }
}
