<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\Referentiel;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Aucun établissement n'existe avant le jalon 3, ni aucun matricule avant le jalon 4.
 * US-041 remplace cette classe par un décompte sur l'instantané du matricule (docs/11, dépendances).
 */
#[AsAlias(CompteurEtablissements::class)]
final readonly class AucunEtablissement implements CompteurEtablissements
{
    public function compter(Referentiel|RegleCodeType $element): int
    {
        return 0;
    }
}
