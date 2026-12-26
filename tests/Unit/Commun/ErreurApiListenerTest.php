<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commun;

use App\Commun\Erreur\ErreurApiListener;
use App\Commun\Erreur\ErreurMetier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ErreurApiListenerTest extends TestCase
{
    public function testUneErreurInterneNeReveleRien(): void
    {
        $reponse = $this->traiter(new \RuntimeException('SQLSTATE : mot de passe'));

        self::assertSame(500, $reponse?->getStatusCode());
        self::assertStringNotContainsString('SQLSTATE', (string) $reponse->getContent());
        self::assertSame('erreur.interne', self::corps($reponse)['cle']);
    }

    public function testErreurMetierTraduiteAvecSesParametres(): void
    {
        $reponse = $this->traiter(new ErreurMetier('test.absent', ['nom' => 'Okola'], 409));

        self::assertSame(409, $reponse?->getStatusCode());
        self::assertSame(
            ['statut' => 409, 'cle' => 'test.absent', 'parametres' => ['nom' => 'Okola'], 'message' => 'No code for Okola'],
            self::corps($reponse),
        );
    }

    public function testViolationsParChamp(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation('Nom requis', 'fiche.nom.requis', [], null, 'nom', ''),
            new ConstraintViolation('Trop court', 'This value is too short.', [], null, 'ville', 'a'),
        ]);
        $reponse = $this->traiter(new UnprocessableEntityHttpException('interne', new ValidationFailedException(null, $violations)));

        self::assertSame(422, $reponse?->getStatusCode());
        self::assertSame([
            ['champ' => 'nom', 'cle' => 'fiche.nom.requis', 'message' => 'Nom requis'],
            ['champ' => 'ville', 'cle' => 'erreur.valeur_invalide', 'message' => 'Trop court'],
        ], self::corps($reponse)['violations']);
    }

    public function testLesEntetesSontConserves(): void
    {
        self::assertSame('60', $this->traiter(new TooManyRequestsHttpException(60))?->headers->get('Retry-After'));
    }

    public function testHorsApiLErreurNEstPasModifiee(): void
    {
        self::assertNull($this->traiter(new \RuntimeException(), '/apiculture'));
    }

    private function traiter(\Throwable $erreur, string $adresse = '/api/essai'): ?Response
    {
        $traducteur = new Translator('fr');
        $traducteur->addLoader('array', new ArrayLoader());
        $traducteur->addResource('array', ['test.absent' => 'No code for %nom%'], 'en');

        $requete = Request::create($adresse);
        $requete->setLocale('en');
        $evenement = new ExceptionEvent(self::createStub(HttpKernelInterface::class), $requete, HttpKernelInterface::MAIN_REQUEST, $erreur);
        (new ErreurApiListener($traducteur))($evenement);

        return $evenement->getResponse();
    }

    /** @return array<mixed> */
    private static function corps(Response $reponse): array
    {
        $corps = json_decode((string) $reponse->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($corps);

        return $corps;
    }
}
