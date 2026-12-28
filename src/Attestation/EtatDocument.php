<?php

declare(strict_types=1);

namespace App\Attestation;

/** Ce que la page publique dit du document présenté (docs/09 §4). */
enum EtatDocument: string
{
    case Annulee = 'ANNULEE';
    /** Tant que le scan signé manque, même si l'attestation est remise (docs/12, 28/12/2026). */
    case NonSignee = 'NON_SIGNEE';
    case MatriculeCorrige = 'MATRICULE_CORRIGE';
    /** Le répertoire a changé depuis l'impression. */
    case DonneesModifiees = 'DONNEES_MODIFIEES';
    case Conforme = 'CONFORME';
}
