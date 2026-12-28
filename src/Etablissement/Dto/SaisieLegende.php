<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieLegende
{
    public function __construct(
        #[Assert\Length(max: 200, maxMessage: 'referentiel.trop_long')]
        public ?string $legende = null,
    ) {
    }
}
