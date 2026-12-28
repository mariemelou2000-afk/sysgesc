<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Etablissement\Entity\Etablissement;
use App\Import\Modele\Colonne;
use App\Import\ResultatLigne;

/** Ce qu'une ligne est devenue. */
final readonly class Issue
{
    /** @param list<Colonne> $changements */
    public function __construct(
        public ResultatLigne $resultat,
        public ?Etablissement $etablissement = null,
        public array $changements = [],
        public ?int $numeroOrdre = null,
        public ?string $homonyme = null,
        /** Fiche encore incomplète, d'après ControlesDossier : colonnes à renseigner. */
        public bool $aCompleter = false,
    ) {
    }
}
