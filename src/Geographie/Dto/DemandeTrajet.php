<?php

declare(strict_types=1);

namespace App\Geographie\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DemandeTrajet
{
    /** @param list<PointMesure> $points dans l'ordre du trajet */
    public function __construct(
        #[Assert\Valid]
        #[Assert\Count(min: 2, max: 50, minMessage: 'distance.deux_points', maxMessage: 'distance.trop_de_points')]
        public array $points = [],
    ) {
    }
}
