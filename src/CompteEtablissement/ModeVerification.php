<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

/** Comment l'identité du représentant a été vérifiée (docs/14 §3 et §4). */
enum ModeVerification: string
{
    /** Quatre informations du dossier, puis un code envoyé au contact enregistré. */
    case Auto = 'AUTO';
    /** Demande approuvée par un agent. */
    case Manuel = 'MANUEL';
}
