<?php

declare(strict_types=1);

namespace App\Utilisateur\Dto;

use App\Commun\Langue\Langue;

final readonly class ChoixLangue
{
    public function __construct(public Langue $langue)
    {
    }
}
