<?php

declare(strict_types=1);

namespace App\Referentiel;

/** Clés techniques : effet automatique d'un arrêté d'extension (docs/04 §2, appliqué en US-070). */
enum EffetExtension: string
{
    case Cycles = 'CYCLES';
    case PassagePolyvalent = 'PASSAGE_POLYVALENT';
    case Natures = 'NATURES';
    case SousSysteme = 'SOUS_SYSTEME';
    case Aucun = 'AUCUN';
}
