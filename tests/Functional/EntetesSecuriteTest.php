<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Http\EntetesSecurite;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** US-080 : en-têtes de sécurité (docs/10 §2). */
final class EntetesSecuriteTest extends WebTestCase
{
    /** Pages, API, refus et adresses absentes. */
    #[TestWith(['/', 200])]
    #[TestWith(['/verifier/0123456789abcdef0123456789abcdef', 200])]
    #[TestWith(['/api/health', 200])]
    #[TestWith(['/api/etablissements/1', 401])]
    #[TestWith(['/assets/absent.js', 404])]
    public function testToutesLesReponses(string $adresse, int $statut): void
    {
        $client = self::createClient();
        $client->request('GET', $adresse);
        self::assertResponseStatusCodeSame($statut);
        $entetes = $client->getResponse()->headers;
        $politique = (string) $entetes->get('Content-Security-Policy');
        // En mode débogage seulement, Symfony retire la politique de sa page d'erreur détaillée.
        if (404 !== $statut) {
            self::assertStringContainsString("default-src 'self'", $politique);
            self::assertStringContainsString("frame-ancestors 'none'", $politique);
        }
        self::assertStringNotContainsString('unsafe', $politique);
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        // L'adresse d'une vérification garde sa règle, plus stricte (US-046).
        self::assertResponseHeaderSame('Referrer-Policy', str_starts_with($adresse, '/verifier/') ? 'no-referrer' : 'strict-origin-when-cross-origin');
        self::assertFalse($entetes->has('Strict-Transport-Security'));
    }

    /** Les fonds de carte suivent la configuration ; HTTPS n'est imposé que réglé, et jamais en HTTP. */
    public function testSelonLaConfiguration(): void
    {
        $entetes = $this->repondre(new EntetesSecurite('https://{s}.tuiles.test/{z}/{x}/{y}.png', ['tuiles' => 'https://satellite.test:8443/{z}'], 86_400), 'https://sysgesc.test/');
        self::assertStringContainsString("img-src 'self' blob: data: https://*.tuiles.test https://satellite.test:8443;", (string) $entetes->headers->get('Content-Security-Policy'));
        self::assertSame('max-age=86400', $entetes->headers->get('Strict-Transport-Security'));

        $entetes = $this->repondre(new EntetesSecurite('/tuiles/{z}', ['tuiles' => ''], 86_400), 'http://sysgesc.test/');
        self::assertStringContainsString("img-src 'self' blob: data:;", (string) $entetes->headers->get('Content-Security-Policy'));
        self::assertFalse($entetes->headers->has('Strict-Transport-Security'));
    }

    /** Réglés dans .env.local, qu'une mise à jour ne remplace pas ; éteints sans réglage. */
    public function testReglagesDeLEnvironnement(): void
    {
        self::assertSame([0, ''], $this->reglages());
        $_ENV['HSTS_SECONDES'] = '86400';
        $_ENV['ANTIVIRUS_ADRESSE'] = 'tcp://127.0.0.1:3310';
        try {
            self::assertSame([86_400, 'tcp://127.0.0.1:3310'], $this->reglages());
        } finally {
            unset($_ENV['HSTS_SECONDES'], $_ENV['ANTIVIRUS_ADRESSE']);
        }
    }

    /** @return list<mixed> */
    private function reglages(): array
    {
        self::ensureKernelShutdown();
        self::bootKernel();

        return array_map(self::getContainer()->getParameter(...), ['app.securite.hsts_secondes', 'app.fichiers.antivirus']);
    }

    private function repondre(EntetesSecurite $ecouteur, string $adresse): Response
    {
        $reponse = new Response();
        $ecouteur(new ResponseEvent($this->createStub(HttpKernelInterface::class), Request::create($adresse), HttpKernelInterface::MAIN_REQUEST, $reponse));

        return $reponse;
    }
}
