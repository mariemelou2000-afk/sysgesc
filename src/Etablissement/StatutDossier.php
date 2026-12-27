<?php

declare(strict_types=1);

namespace App\Etablissement;

/** États du dossier (docs/07 §2). Les transitions arrivent avec US-040. */
enum StatutDossier: string
{
    case Brouillon = 'BROUILLON';
    case Incomplet = 'INCOMPLET';
    case AValider = 'A_VALIDER';
    case Valide = 'VALIDE';
    case Rejete = 'REJETE';
}
