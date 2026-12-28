<?php

declare(strict_types=1);

namespace App\Recherche\Export;

enum StatutExport: string
{
    case EnCours = 'EN_COURS';
    case Pret = 'PRET';
    case Erreur = 'ERREUR';
    /** Fichier effacé. */
    case Expire = 'EXPIRE';
}
