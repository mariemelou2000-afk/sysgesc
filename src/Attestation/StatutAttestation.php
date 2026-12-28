<?php

declare(strict_types=1);

namespace App\Attestation;

/** Cycle de vie de l'attestation (docs/09 §5). */
enum StatutAttestation: string
{
    case Generee = 'GENEREE';
    case Signee = 'SIGNEE';
    case Remise = 'REMISE';
    case Annulee = 'ANNULEE';
}
