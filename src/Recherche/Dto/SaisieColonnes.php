<?php

declare(strict_types=1);

namespace App\Recherche\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieColonnes
{
    /** @param list<string> $colonnes codes */
    public function __construct(
        #[Assert\All([new Assert\Type('string')])]
        public array $colonnes = [],
    ) {
    }
}
