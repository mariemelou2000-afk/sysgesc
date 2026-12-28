<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class InterfaceTest extends WebTestCase
{
    #[DataProvider('adressesDeLInterface')]
    public function testLInterfaceEstServie(string $adresse): void
    {
        $client = self::createClient();
        $client->request('GET', $adresse);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#racine');
    }

    /** Une page de vérification ne doit se trouver que par le QR code (US-046). */
    public function testLaVerificationEchappeAuxMoteursDeRecherche(): void
    {
        $client = self::createClient();
        $client->request('GET', '/verifier/0123456789abcdef0123456789abcdef');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
    }

    /** @return iterable<string, array{string}> */
    public static function adressesDeLInterface(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'écran' => ['/connexion'];
        yield 'écran imbriqué' => ['/etablissements/12/profil'];
        yield 'écran commençant par « api »' => ['/apiculture'];
    }

    #[DataProvider('adressesAbsentes')]
    public function testUneAdresseAbsenteNeRenvoiePasLInterface(string $adresse): void
    {
        $client = self::createClient();
        $client->request('GET', $adresse);

        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string}> */
    public static function adressesAbsentes(): iterable
    {
        yield 'API' => ['/api/inconnu'];
        yield 'fichier' => ['/assets/absent.js'];
        yield 'fichier caché' => ['/.env.local'];
    }
}
