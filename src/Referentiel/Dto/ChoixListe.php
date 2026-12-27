<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

/** Élément proposé dans un champ de choix. */
final readonly class ChoixListe
{
    public function __construct(
        public int $id,
        public string $code,
        public string $libelle,
        public bool $actif,
    ) {
    }
}
