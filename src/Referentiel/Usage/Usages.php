<?php

declare(strict_types=1);

namespace App\Referentiel\Usage;

use App\Referentiel\Entity\Referentiel;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Nombre total d'utilisations d'un élément, toutes sources confondues. */
final readonly class Usages
{
    /** @param iterable<SourceUsage> $sources */
    public function __construct(
        #[AutowireIterator(SourceUsage::class)]
        private iterable $sources,
    ) {
    }

    /**
     * @param class-string<Referentiel> $classe
     * @param list<Referentiel>         $elements
     *
     * @return array<int, int> par identifiant ; absent : aucune utilisation
     */
    public function compter(string $classe, array $elements): array
    {
        $total = [];
        if ([] === $elements) {
            return $total;
        }
        foreach ($this->sources as $source) {
            foreach ($source->compter($classe, $elements) as $id => $nombre) {
                $total[$id] = ($total[$id] ?? 0) + $nombre;
            }
        }

        return $total;
    }
}
