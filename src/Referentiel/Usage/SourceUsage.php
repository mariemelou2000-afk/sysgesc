<?php

declare(strict_types=1);

namespace App\Referentiel\Usage;

use App\Referentiel\Entity\Referentiel;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Endroit où des éléments de liste sont utilisés (RG-71). Les clés étrangères sont déjà couvertes par
 * UsageParRelation ; une donnée qui cite un élément par son code doit fournir sa propre source.
 */
#[AutoconfigureTag]
interface SourceUsage
{
    /**
     * @param class-string<Referentiel> $classe
     * @param list<Referentiel>         $elements
     *
     * @return array<int, int> nombre d'utilisations par identifiant
     */
    public function compter(string $classe, array $elements): array;
}
