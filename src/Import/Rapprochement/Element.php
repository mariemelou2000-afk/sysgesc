<?php

declare(strict_types=1);

namespace App\Import\Rapprochement;

/** Élément de liste, réduit à ce qui sert à le reconnaître. Sans lien avec Doctrine : il survit à la fin d'un paquet. */
final readonly class Element
{
    public function __construct(
        public int $id,
        public string $code,
        public string $libelleFr,
        public string $libelleEn,
        /** Géographie seulement : codes des éléments qui le contiennent. */
        public ?string $departement = null,
        public ?string $region = null,
    ) {
    }
}
