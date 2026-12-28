<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

final readonly class SaisieClasse
{
    public function __construct(
        public int $niveau,
        public ?int $option = null,
        public ?int $specialite = null,
    ) {
    }
}
