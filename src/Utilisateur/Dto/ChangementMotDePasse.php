<?php

declare(strict_types=1);

namespace App\Utilisateur\Dto;

use App\Utilisateur\Securite\MotDePasseFort;

final readonly class ChangementMotDePasse
{
    public function __construct(
        #[\SensitiveParameter]
        #[MotDePasseFort]
        public string $motDePasse = '',
    ) {
    }
}
