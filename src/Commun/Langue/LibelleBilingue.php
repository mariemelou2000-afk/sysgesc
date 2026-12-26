<?php

declare(strict_types=1);

namespace App\Commun\Langue;

/** Élément portant un libellé dans les deux langues (RG-94). */
interface LibelleBilingue
{
    public function getLibelleFr(): string;

    public function getLibelleEn(): ?string;
}
