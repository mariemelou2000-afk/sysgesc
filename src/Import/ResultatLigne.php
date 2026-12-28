<?php

declare(strict_types=1);

namespace App\Import;

/** RG-62. En simulation : ce qui se passerait. */
enum ResultatLigne: string
{
    case Creee = 'CREEE';
    case MiseAJour = 'MISE_A_JOUR';
    /** Rien à changer, ou décision à prendre (voir les avertissements). */
    case Ignoree = 'IGNOREE';
    case Erreur = 'ERREUR';
}
