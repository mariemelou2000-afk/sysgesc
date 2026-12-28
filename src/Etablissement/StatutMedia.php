<?php

declare(strict_types=1);

namespace App\Etablissement;

/** Clés techniques (docs/04 §4). */
enum StatutMedia: string
{
    case EnAttente = 'EN_ATTENTE';
    case Valide = 'VALIDE';
    case Rejete = 'REJETE';
}
