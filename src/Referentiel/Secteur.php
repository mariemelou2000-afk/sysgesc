<?php

declare(strict_types=1);

namespace App\Referentiel;

/** Clés techniques du cloisonnement par secteur (docs/04 §2). */
enum Secteur: string
{
    case Public = 'PUBLIC';
    case Prive = 'PRIVE';
}
