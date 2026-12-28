<?php

declare(strict_types=1);

namespace App\Immatriculation\Dto;

final readonly class DemandeVerification
{
    /** @param int|null $rayon_m en mètres ; absent : rayon par défaut */
    public function __construct(public ?int $rayon_m = null)
    {
    }
}
