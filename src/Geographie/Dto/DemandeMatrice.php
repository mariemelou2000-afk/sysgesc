<?php

declare(strict_types=1);

namespace App\Geographie\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DemandeMatrice
{
    /** @param list<int> $etablissements */
    public function __construct(
        #[Assert\All([new Assert\Type('int')])]
        #[Assert\Unique]
        #[Assert\Count(min: 2, max: 20, minMessage: 'distance.matrice_taille', maxMessage: 'distance.matrice_taille')]
        public array $etablissements = [],
    ) {
    }
}
