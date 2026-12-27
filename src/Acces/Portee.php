<?php

declare(strict_types=1);

namespace App\Acces;

/** Règle qui relie une permission à un établissement (docs/03 §4). */
enum Portee
{
    /** Direction courante ou direction de création, ou lecture globale. */
    case Lecture;
    /** Direction courante seulement. */
    case Ecriture;
    /** Exception B : établissement général de la DESG, pour la DESTP seulement. */
    case ExtensionTechnique;
    /** Ne porte pas sur un établissement ; le service concerné applique ses propres limites. */
    case SansCible;
}
