<?php

declare(strict_types=1);

namespace App\Immatriculation\Dto;

final readonly class DemandeValidation
{
    public function __construct(
        /** Année d'ouverture codée dans le matricule ; vide : celle de l'arrêté d'ouverture (docs/06 §2). */
        public ?int $annee = null,
    ) {
    }
}
