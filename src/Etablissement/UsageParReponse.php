<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Etablissement\Entity\EtablissementCommodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Usage\SourceUsage;
use Doctrine\ORM\EntityManagerInterface;

/** Les réponses citent le choix par son code, dans la liste de la commodité (docs/04 §4). */
final readonly class UsageParReponse implements SourceUsage
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function compter(string $classe, array $elements): array
    {
        if (ListeDiverse::class !== $classe) {
            return [];
        }
        /** @var list<array{id: int, nombre: int}> $lignes */
        $lignes = $this->em->createQuery(
            'SELECT l.id AS id, COUNT(r.id) AS nombre FROM '.EtablissementCommodite::class.' r JOIN r.commodite c
             JOIN '.ListeDiverse::class.' l WITH l.liste = c.liste AND l.code = r.valeurChoix WHERE l IN (:elements) GROUP BY l.id',
        )->setParameter('elements', $elements)->getArrayResult();

        return array_column($lignes, 'nombre', 'id');
    }
}
