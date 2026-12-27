<?php

declare(strict_types=1);

namespace App\Etablissement;

/** RG-32. */
enum StatutPosition: string
{
    case EnAttente = 'EN_ATTENTE';
    case Validee = 'VALIDEE';
    case Rejetee = 'REJETEE';
}
