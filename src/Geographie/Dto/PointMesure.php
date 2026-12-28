<?php

declare(strict_types=1);

namespace App\Geographie\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Un établissement, ou des coordonnées. */
#[Assert\Expression('this.etablissement !== null || (this.latitude !== null && this.longitude !== null)', message: 'distance.point_incomplet')]
final readonly class PointMesure
{
    public function __construct(
        #[Assert\Positive]
        public ?int $etablissement = null,
        #[Assert\Range(min: -90, max: 90)]
        public ?float $latitude = null,
        #[Assert\Range(min: -180, max: 180)]
        public ?float $longitude = null,
    ) {
    }
}
