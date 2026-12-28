<?php

declare(strict_types=1);

namespace App\Attestation\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Tout est facultatif (docs/09 §5). */
final readonly class Remise
{
    public function __construct(
        /** AAAA-MM-JJ. */
        public ?string $date = null,
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public ?string $personne = null,
    ) {
    }
}
