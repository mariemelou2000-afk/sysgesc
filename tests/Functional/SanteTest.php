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
        self::assertJsonStringEqualsJsonString(
            '{"statut":"ok","base_de_donnees":"ok"}',
            (string) $client->getResponse()->getContent(),
        );
    }
}
