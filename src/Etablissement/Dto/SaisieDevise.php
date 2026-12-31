<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Facultative ; remplie par le compte établissement (docs/03 §3 bis). */
final readonly class SaisieDevise
{
    public function __construct(
        #[Assert\Length(max: 255, maxMessage: 'referentiel.trop_long')]
        public ?string $devise = null,
    ) {
    }
}
