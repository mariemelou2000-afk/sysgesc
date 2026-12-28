<?php

declare(strict_types=1);

namespace App\Recherche\Export;

/** Prépare un grand export. Traité par « messenger:consume exports » (tâche planifiée). */
final readonly class PreparerExport
{
    public function __construct(public int $exportId)
    {
    }
}
