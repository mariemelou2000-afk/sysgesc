<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SanteTest extends WebTestCase
{
    public function testApplicationEtBaseDisponibles(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        // Les tâches planifiées ont leur propre test (ExploitationTest).
        self::assertMatchesRegularExpression('/^{"statut":"ok","base_de_donnees":"ok","taches":"(ok|en_retard)"}$/', (string) $client->getResponse()->getContent());
    }
}
