<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commun;

use App\Commun\Controller\SanteController;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class SanteControllerTest extends TestCase
{
    public function testBaseIndisponibleSansDetailTechnique(): void
    {
        $connexion = self::createStub(Connection::class);
        $connexion->method('executeQuery')->willThrowException(new \RuntimeException('mot de passe refusé'));

        $reponse = (new SanteController($connexion, new NullLogger()))();

        self::assertSame(503, $reponse->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"statut":"erreur","base_de_donnees":"indisponible"}',
            (string) $reponse->getContent(),
        );
    }
}
