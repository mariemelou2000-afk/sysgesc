<?php

declare(strict_types=1);

namespace App\Etablissement\Dto;

/** Degrés décimaux ; l'emprise est contrôlée par Positions (RG-33). */
final readonly class SaisiePosition
{
    public function __construct(
        public ?float $latitude = null,
        public ?float $longitude = null,
        /** Vrai : validée tout de suite, par un agent qui en a le droit. */
        public bool $valider = false,
    ) {
    }
}
