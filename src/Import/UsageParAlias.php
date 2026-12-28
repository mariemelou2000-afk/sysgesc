<?php

declare(strict_types=1);

namespace App\Import;

use App\Import\Entity\AliasImport;
use App\Import\Rapprochement\Listes;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Usage\SourceUsage;
use Doctrine\ORM\EntityManagerInterface;

/** Une graphie cite son élément par son code : ce code ne doit plus changer (RG-71). */
final readonly class UsageParAlias implements SourceUsage
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function compter(string $classe, array $elements): array
    {
        $liste = array_search($classe, Listes::CLASSES, true);
        if (false === $liste) {
            return [];
        }
        $ids = [];
        foreach ($elements as $element) {
            $ids[$element->getCode()] = (int) $element->getId();
        }
        $nombres = [];
        foreach ($this->em->getRepository(AliasImport::class)->findBy(['liste' => $liste, 'cibleCode' => array_map(static fn (Referentiel $e): string => $e->getCode(), $elements)]) as $alias) {
            $id = $ids[$alias->getCibleCode()] ?? null;
            if (null !== $id) {
                $nombres[$id] = ($nombres[$id] ?? 0) + 1;
            }
        }

        return $nombres;
    }
}
