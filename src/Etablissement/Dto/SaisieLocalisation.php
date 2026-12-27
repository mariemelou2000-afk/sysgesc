<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Étape « Localisation » (RG-30, RG-31) : l'arrondissement suffit, région et département s'en déduisent. */
final readonly class SaisieLocalisation
{
    public function __construct(
        public ?int $arrondissement = null,
        public ?int $zone = null,
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public ?string $ville = null,
        #[Assert\Length(max: 150, maxMessage: 'referentiel.trop_long')]
        public ?string $chefferie = null,
    ) {
    }
}
