<?php

declare(strict_types=1);

namespace App\Geographie\Proximite;

use App\Etablissement\Entity\Etablissement;

final readonly class Centre
{
    public function __construct(
        public TypeCentre $type,
        public float $latitude,
        public float $longitude,
        public ?Etablissement $etablissement = null,
    ) {
    }
}
