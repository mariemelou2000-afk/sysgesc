<?php

declare(strict_types=1);

namespace App\Etablissement\Base;

use App\Etablissement\Entity\Etablissement;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Écarte les fiches supprimées de toute lecture par Doctrine : fiche, listes, exports, homonymes, et les écrans à venir.
 * Une requête SQL directe sur « etablissement » doit le faire elle-même.
 */
final class SansFichesSupprimees extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return Etablissement::class === $targetEntity->getName() ? "$targetTableAlias.supprime_le IS NULL" : '';
    }
}
