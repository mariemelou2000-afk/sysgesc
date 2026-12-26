<?php

declare(strict_types=1);

namespace App\Referentiel\Dto;

final readonly class PageListe
{
    /** @param list<ElementListe> $elements */
    public function __construct(
        public DescriptionListe $liste,
        public array $elements,
        public int $total,
        public int $page,
        public int $pages,
    ) {
    }
}
