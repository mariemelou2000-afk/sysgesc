<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Dto;

final readonly class Jeton
{
    public function __construct(
        #[\SensitiveParameter]
        public string $jeton = '',
    ) {
    }
}
