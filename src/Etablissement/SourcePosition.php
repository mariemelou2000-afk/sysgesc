<?php

declare(strict_types=1);

namespace App\Etablissement;

enum SourcePosition: string
{
    case Etablissement = 'ETABLISSEMENT';
    case Agent = 'AGENT';
    case Import = 'IMPORT';
}
