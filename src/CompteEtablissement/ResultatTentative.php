<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

/** Issue d'une tentative d'inscription (docs/04 §3) : pour le journal, jamais montrée. */
enum ResultatTentative: string
{
    case Ok = 'OK';
    case EchecIdentification = 'ECHEC_IDENTIFICATION';
    case EchecCode = 'ECHEC_CODE';
    case Ineligible = 'INELIGIBLE';
    case Limite = 'LIMITE';
    case DemandeManuelle = 'DEMANDE_MANUELLE';
}
