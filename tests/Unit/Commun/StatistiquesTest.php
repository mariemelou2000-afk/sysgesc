<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commun;

use App\Commun\Base\Statistiques;
use App\Etablissement\Entity\Etablissement;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Hors base : cette commande validerait la transaction qui entoure chaque test. */
final class StatistiquesTest extends TestCase
{
    #[TestWith([true, 1])]
    #[TestWith([false, 0])]
    public function testActualiser(bool $actif, int $fois): void
    {
        $base = $this->createMock(Connection::class);
        $base->method('quoteSingleIdentifier')->willReturnCallback(static fn (string $nom): string => "`$nom`");
        $base->expects(self::exactly($fois))->method('fetchAllAssociative')->with('ANALYZE TABLE `etablissement`')->willReturn([]);
        $table = new ClassMetadata(Etablissement::class);
        $table->setPrimaryTable(['name' => 'etablissement']);
        $em = self::createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($base);
        $em->method('getClassMetadata')->willReturn($table);

        (new Statistiques($em, $actif))->actualiser([Etablissement::class]);
    }
}
