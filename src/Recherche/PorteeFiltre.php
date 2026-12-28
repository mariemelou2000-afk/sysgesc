<?php

declare(strict_types=1);

namespace App\Recherche;

/** À qui un filtre enregistré est proposé (US-093). Il ne change jamais ce que chacun a le droit de voir. */
enum PorteeFiltre: string
{
    case Prive = 'PRIVE';
    /** Comptes dont le périmètre est inclus dans celui de l'auteur. */
    case Perimetre = 'PERIMETRE';
    /** Tous les comptes d'une direction de l'auteur. */
    case Direction = 'DIRECTION';
}
