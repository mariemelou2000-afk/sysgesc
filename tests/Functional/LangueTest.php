<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class LangueTest extends WebTestCase
{
    #[DataProvider('preferences')]
    public function testLangueDesErreurs(?string $cookie, string $navigateur, string $langue, string $message): void
    {
        $client = self::createClient();
        if (null !== $cookie) {
            $client->getCookieJar()->set(new Cookie('langue', $cookie));
        }
        $client->request('GET', '/api/inconnu', server: ['HTTP_ACCEPT_LANGUAGE' => $navigateur]);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertResponseHeaderSame('Content-Language', $langue);
        self::assertJsonStringEqualsJsonString(
            json_encode(['statut' => 404, 'cle' => 'erreur.introuvable', 'parametres' => new \stdClass(), 'message' => $message], \JSON_THROW_ON_ERROR),
            (string) $client->getResponse()->getContent(),
        );
    }

    /** @return iterable<string, array{?string, string, string, string}> */
    public static function preferences(): iterable
    {
        $fr = "L'élément demandé est introuvable.";
        $en = 'The requested item could not be found.';

        yield 'navigateur français' => [null, 'fr-CM,fr;q=0.9,en;q=0.5', 'fr', $fr];
        yield 'navigateur anglais' => [null, 'en-GB,en;q=0.9', 'en', $en];
        yield 'langue du navigateur inconnue' => [null, 'de', 'fr', $fr];
        yield 'navigateur muet' => [null, '', 'fr', $fr];
        yield 'le choix prime sur le navigateur' => ['en', 'fr', 'en', $en];
        yield 'choix invalide ignoré' => ['xx', 'en', 'en', $en];
    }

    public function testMethodeNonAutoriseeTraduite(): void
    {
        $client = self::createClient();
        $client->request('POST', '/api/health', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        self::assertResponseStatusCodeSame(405);
        self::assertResponseHeaderSame('Allow', 'GET');
        self::assertStringContainsString('not allowed', (string) $client->getResponse()->getContent());
    }
}
