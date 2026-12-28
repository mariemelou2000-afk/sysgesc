<?php

declare(strict_types=1);

namespace App\Import\Traitement;

/** Fait avancer un import. Traité par « messenger:consume imports » (tâche planifiée). */
final readonly class TraiterImport
{
    public function __construct(public int $lotId)
    {
    }
}
