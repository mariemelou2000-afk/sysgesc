<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

/** docs/04 §3. */
enum StatutDemande: string
{
    case EnAttente = 'EN_ATTENTE';
    case Approuvee = 'APPROUVEE';
    case Rejetee = 'REJETEE';
    case Expiree = 'EXPIREE';
}
