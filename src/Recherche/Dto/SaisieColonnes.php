<?php

declare(strict_types=1);

namespace App\Recherche\Dto;

final readonly class SaisieColonnes
{
    /** @param list<string> $colonnes codes */
    public function __construct(public array $colonnes = [])
    {
    }
}
