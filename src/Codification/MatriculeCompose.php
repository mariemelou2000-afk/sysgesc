<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\CodificationVersion;

/** Matricule calculé à partir des codes en vigueur, avec de quoi l'expliquer plus tard (docs/06 §4). */
final readonly class MatriculeCompose
{
    /** @param array<string, mixed> $instantane codes et libellés de chaque bloc */
    public function __construct(
        public string $matricule,
        public int $numero,
        public int $annee,
        public array $instantane,
        public ?CodificationVersion $version,
    ) {
    }
}
