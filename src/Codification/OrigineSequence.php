<?php

declare(strict_types=1);

namespace App\Codification;

/** Clés techniques : origine de la valeur de la séquence (docs/04 §2). */
enum OrigineSequence: string
{
    case Import = 'IMPORT';
    case Manuelle = 'MANUELLE';
}
