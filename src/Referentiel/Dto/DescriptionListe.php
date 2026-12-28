<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

/** Ce que l'interface doit savoir d'une liste pour l'afficher et la modifier. */
final readonly class DescriptionListe
{
    /** @param list<array<string, mixed>> $champs */
    public function __construct(
        public string $nom,
        public string $libelle,
        public string $groupe,
        public string $libelleGroupe,
        public int $nombre,
        public int $aVerifier,
        public int $traductionsManquantes,
        public array $champs,
        /** Un élément peut-il y être ajouté ? */
        public bool $ajout = true,
    ) {
    }
}
