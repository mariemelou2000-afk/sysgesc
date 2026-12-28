<?php

declare(strict_types=1);

namespace App\Commun\Base;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * MariaDB choisit ses index d'après des statistiques qu'elle ne refait pas toujours après un ajout massif : une
 * recherche peut alors prendre vingt secondes au lieu d'une (US-091).
 */
final readonly class Statistiques
{
    public function __construct(
        private EntityManagerInterface $em,
        #[Autowire(param: 'app.base.actualiser_statistiques')]
        private bool $actif,
    ) {
    }

    /**
     * À appeler hors d'une transaction : MariaDB validerait celle en cours.
     *
     * @param list<class-string> $entites
     */
    public function actualiser(array $entites): void
    {
        if (!$this->actif) {
            return;
        }
        $base = $this->em->getConnection();
        $tables = array_map(fn (string $entite): string => $base->quoteSingleIdentifier($this->em->getClassMetadata($entite)->getTableName()), $entites);
        $base->fetchAllAssociative('ANALYZE TABLE '.implode(', ', $tables));
    }
}
