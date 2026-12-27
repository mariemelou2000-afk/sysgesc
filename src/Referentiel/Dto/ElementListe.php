<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

/** Élément tel qu'affiché dans l'administration. */
final readonly class ElementListe
{
    /** @param array<string, mixed> $champs un lien est rendu par {id, code, libelle} */
    public function __construct(
        public int $id,
        public string $code,
        /** Dans la langue de la requête. */
        public string $libelle,
        public string $libelleFr,
        public ?string $libelleEn,
        public bool $traductionManquante,
        public bool $actif,
        public bool $aVerifier,
        public ?string $note,
        public bool $initial,
        public int $utilisations,
        public bool $codeModifiable,
        public bool $supprimable,
        public array $champs,
    ) {
    }
}
