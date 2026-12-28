<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Message;

/** Dossier validé : proposer à l'établissement de créer son compte (docs/07 §5). */
final readonly class InviterEtablissement
{
    public function __construct(public int $etablissement)
    {
    }
}
