<?php

declare(strict_types=1);

namespace App\Immatriculation;

/** Un élément absent du dossier : où le saisir et quoi dire. */
final readonly class Manque
{
    /** @param array<string, string> $parametres du message, écrits « {{ nom }} » */
    public function __construct(
        public string $rubrique,
        public string $champ,
        public string $cle,
        public array $parametres = [],
    ) {
    }
}
