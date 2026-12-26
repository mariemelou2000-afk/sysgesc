<?php

declare(strict_types=1);

namespace App\Referentiel;

/** Clés techniques : nature de la réponse à une commodité (docs/04 §2). */
enum TypeValeur: string
{
    case Booleen = 'BOOLEEN';
    case Nombre = 'NOMBRE';
    case Choix = 'CHOIX';
}
