<?php

declare(strict_types=1);

namespace App\Etablissement;

/** États du dossier (docs/07 §2). Transitions : config/packages/workflow.yaml. */
enum StatutDossier: string
{
    case Brouillon = 'BROUILLON';
    case Incomplet = 'INCOMPLET';
    case AValider = 'A_VALIDER';
    case Valide = 'VALIDE';
    case Rejete = 'REJETE';
}
