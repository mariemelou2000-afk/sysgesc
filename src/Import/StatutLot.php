<?php

declare(strict_types=1);

namespace App\Import;

/** Où en est un fichier d'import (docs/04 §5). */
enum StatutLot: string
{
    /** Reçu ; les colonnes restent modifiables. */
    case Depose = 'DEPOSE';
    /** Simulation ou exécution, selon ImportLot::estSimulation(). */
    case EnCours = 'EN_COURS';
    case Termine = 'TERMINE';
    /** Arrêté par une erreur : peut être relancé. */
    case Echec = 'ECHEC';
}
