<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commun;

use App\Commun\Calendrier;
use App\Commun\Controller\SanteController;
use App\Exploitation\PassageTaches;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class SanteControllerTest extends TestCase
{
    public function testBaseIndisponibleSansDetailTechnique(): void
    {
        $connexion = self::createStub(Connection::class);
        $connexion->method('executeQuery')->willThrowException(new \RuntimeException('mot de passe refusé'));

        $reponse = (new SanteController($connexion, new NullLogger(), new PassageTaches(new Calendrier(new MockClock()), sys_get_temp_dir().'/dossier-absent', [])))();

        self::assertSame(503, $reponse->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"statut":"erreur","base_de_donnees":"indisponible","taches":"en_retard"}',
            (string) $reponse->getContent(),
        );
    }
}
