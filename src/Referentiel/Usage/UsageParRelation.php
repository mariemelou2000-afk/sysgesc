<?php

declare(strict_types=1);

namespace App\Referentiel\Usage;

use Doctrine\ORM\EntityManagerInterface;

/** Toute entité liée à l'élément par une relation Doctrine, y compris celles des jalons suivants. */
final readonly class UsageParRelation implements SourceUsage
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function compter(string $classe, array $elements): array
    {
        $nombres = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if ($meta->isMappedSuperclass) {
                continue;
            }
            foreach ($meta->getAssociationMappings() as $propriete => $association) {
                if ($classe !== $association->targetEntity || !$association->isOwningSide()) {
                    continue;
                }
                /** @var list<array{id: int, nombre: int}> $lignes */
                $lignes = $this->em->createQuery(
                    "SELECT cible.id AS id, COUNT(source) AS nombre FROM {$meta->getName()} source JOIN source.$propriete cible WHERE cible IN (:elements) GROUP BY cible.id",
                )->setParameter('elements', $elements)->getArrayResult();
                foreach ($lignes as ['id' => $id, 'nombre' => $nombre]) {
                    $nombres[$id] = ($nombres[$id] ?? 0) + $nombre;
                }
            }
        }

        return $nombres;
    }
}
