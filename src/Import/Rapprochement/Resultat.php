<?php

declare(strict_types=1);

namespace App\Import\Rapprochement;

/** Élément reconnu, ou les valeurs à proposer à la place. */
final readonly class Resultat
{
    /** @param list<Element> $propositions les plus proches, ou toute la liste si elle est courte */
    public function __construct(
        public ?Element $element,
        public array $propositions = [],
        /** Plusieurs éléments portent ce nom : les propositions sont ceux-là. */
        public bool $ambigu = false,
        /** Les propositions sont toute la liste. */
        public bool $complet = false,
    ) {
    }

    /** @return array{fr: string, en: string} */
    public function enTexte(): array
    {
        return [
            'fr' => implode(' ; ', array_map(static fn (Element $e): string => $e->libelleFr, $this->propositions)),
            'en' => implode(' ; ', array_map(static fn (Element $e): string => $e->libelleEn, $this->propositions)),
        ];
    }
}
