<?php

declare(strict_types=1);

namespace App\Geographie\Proximite;

enum TypeCentre: string
{
    case Etablissement = 'ETABLISSEMENT';
    case Point = 'POINT';
    /** Position de l'appareil : jamais gardée, ni en base, ni dans le journal, ni dans un export. */
    case MaPosition = 'MA_POSITION';
}
