<?php

declare(strict_types=1);

namespace App\Immatriculation;

/** Origine du dossier (docs/04 §5). L'import arrive avec US-053. */
enum SourceDossier: string
{
    case Saisie = 'SAISIE';
    case Import = 'IMPORT';
}
