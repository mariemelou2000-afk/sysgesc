<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Langue\Langue;
use App\Tests\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class ConnexionTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    /** Nom du cookie de session pendant les tests. */
    private const string COOKIE = 'MOCKSESSID';

    public function testConnexionPuisDeconnexion(): void
    {
        $this->creerUtilisateur(langue: Langue::Anglais);
        self::assertNull($this->session()['utilisateur']);
        $avant = $this->client->getCookieJar()->get(self::COOKIE)?->getValue();

        $this->connecter(' Agent@MINESEC.test ');
        self::assertResponseIsSuccessful();
        $compte = $this->corps()['utilisateur'];
        self::assertIsArray($compte);
        self::assertSame(['agent@minesec.test', 'AGENT', 'en'], [$compte['email'], $compte['role'], $compte['langue']]);
        self::assertNotSame($avant, $this->client->getCookieJar()->get(self::COOKIE)?->getValue(), 'La session doit changer.');
        self::assertNotNull($this->relire()->getDerniereConnexionLe());
        self::assertNotNull($this->session()['utilisateur']);

        $this->envoyer('POST', '/api/deconnexion');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->session()['utilisateur']);
    }

    public function testCookieDeSessionProtege(): void
    {
        // Le stockage de session des tests ignore ces options : vérifier la configuration elle-même.
        $options = self::getContainer()->getParameter('session.storage.options');

        self::assertTrue($options['cookie_httponly']);
        self::assertSame('auto', $options['cookie_secure'], 'Secure dès que le site est en HTTPS.');
        self::assertSame('lax', $options['cookie_samesite']);
    }

    public function testMemeReponsePourToutEchec(): void
    {
        $this->creerUtilisateur();
        $this->creerUtilisateur('inactif@minesec.test', actif: false);

        $reponses = [];
        foreach ([
            ['agent@minesec.test', 'mauvais'],
            ['inconnu@minesec.test', self::MOT_DE_PASSE],
            ['inactif@minesec.test', self::MOT_DE_PASSE],
        ] as [$email, $motDePasse]) {
            $this->connecter($email, $motDePasse);
            self::assertResponseStatusCodeSame(401);
            $reponses[] = $this->client->getResponse()->getContent();
        }

        self::assertCount(1, array_unique($reponses));
        self::assertSame('connexion.refusee', $this->corps()['cle']);
    }

    public function testVerrouillageProgressif(): void
    {
        $horloge = self::mockTime();
        $this->creerUtilisateur();

        for ($i = 1; $i <= 4; ++$i) {
            $this->connecter(motDePasse: 'mauvais');
        }
        self::assertNull($this->relire()->getVerrouilleJusquA());
        $this->connecter(motDePasse: 'mauvais');
        self::assertNotNull($this->relire()->getVerrouilleJusquA());

        // Verrouillé : même le bon mot de passe est refusé, sans prolonger le délai.
        $this->connecter();
        self::assertResponseStatusCodeSame(401);
        self::assertSame(5, $this->relire()->getEchecsConnexion());

        // 5 minutes, puis 15, puis 60, puis toujours 60.
        foreach ([[5, 15], [15, 60], [60, 60]] as [$ecoulees, $suivante]) {
            $horloge->sleep($ecoulees * 60);
            $this->connecter(motDePasse: 'mauvais');
            self::assertSame(
                $horloge->now()->getTimestamp() + $suivante * 60,
                $this->relire()->getVerrouilleJusquA()?->getTimestamp(),
            );
        }

        $horloge->sleep(60 * 60 - 1);
        $this->connecter();
        self::assertResponseStatusCodeSame(401);
        $horloge->sleep(1);
        $this->connecter();
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->relire()->getEchecsConnexion());
    }

    public function testUneConnexionReussieRemetLeCompteurAZero(): void
    {
        $this->creerUtilisateur();
        for ($i = 1; $i <= 4; ++$i) {
            $this->connecter(motDePasse: 'mauvais');
        }
        $this->connecter();
        $this->connecter(motDePasse: 'mauvais');

        self::assertSame(1, $this->relire()->getEchecsConnexion());
        self::assertNull($this->relire()->getVerrouilleJusquA());
    }

    public function testLimiteParAdresseIp(): void
    {
        for ($i = 1; $i <= 15; ++$i) {
            $this->connecter("inconnu$i@minesec.test", 'mauvais');
            self::assertResponseStatusCodeSame(401);
        }
        $this->connecter('inconnu@minesec.test', 'mauvais');

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    public function testJetonCsrfObligatoire(): void
    {
        $this->creerUtilisateur();
        $identifiants = ['email' => 'agent@minesec.test', 'mot_de_passe' => self::MOT_DE_PASSE];

        $this->client->jsonRequest('POST', '/api/connexion', $identifiants);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('erreur.csrf', $this->corps()['cle']);

        $this->client->jsonRequest('POST', '/api/connexion', $identifiants, ['HTTP_X_CSRF_TOKEN' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        $this->connecter();
        $this->client->jsonRequest('POST', '/api/deconnexion');
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->session()['utilisateur']);
    }

    public function testUneAdresseEncodeeNeContournePasLeJeton(): void
    {
        $this->creerUtilisateur();
        $this->connecter();
        $this->client->jsonRequest('PUT', '/%61pi/session/langue', ['langue' => 'en']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('erreur.csrf', $this->corps()['cle']);
        self::assertSame(Langue::Francais, $this->relire()->getLangue());
    }

    public function testLesConnexionsSontJournalisees(): void
    {
        $agent = $this->creerUtilisateur()->getId();
        $inactif = $this->creerUtilisateur('inactif@minesec.test', actif: false)->getId();

        $this->connecter('inconnu@minesec.test');
        $this->connecter('inactif@minesec.test');
        $this->connecter();
        $this->envoyer('POST', '/api/deconnexion');
        for ($essai = 1; $essai <= 6; ++$essai) {
            $this->connecter(motDePasse: 'mauvais');
        }

        $lignes = $this->em()->getConnection()->fetchAllNumeric("SELECT action, entite_id, utilisateur_id, JSON_VALUE(apres, '$.motif'), ip FROM journal_audit WHERE action LIKE '%CONNEXION%' ORDER BY id");
        $faux = ['CONNEXION_REFUSEE', (string) $agent, null, 'MOT_DE_PASSE_FAUX', '127.0.0.1'];
        self::assertSame([
            ['CONNEXION_REFUSEE', '-', null, 'COMPTE_INCONNU', '127.0.0.1'],
            ['CONNEXION_REFUSEE', (string) $inactif, null, 'COMPTE_DESACTIVE', '127.0.0.1'],
            ['CONNEXION', (string) $agent, $agent, null, '127.0.0.1'],
            ['DECONNEXION', (string) $agent, $agent, null, '127.0.0.1'],
            $faux, $faux, $faux, $faux, $faux,
            ['CONNEXION_REFUSEE', (string) $agent, null, 'COMPTE_VERROUILLE', '127.0.0.1'],
        ], $lignes);
    }

    public function testRequeteMalFormee(): void
    {
        $this->envoyer('POST', '/api/connexion', ['email' => ['tableau'], 'mot_de_passe' => 'x']);

        self::assertResponseStatusCodeSame(400);
    }

    public function testUneDesactivationCoupeLaSession(): void
    {
        $this->creerUtilisateur();
        $this->connecter();
        $this->relire()->setActif(false);
        $this->em()->flush();

        self::assertNull($this->session()['utilisateur']);
    }

    public function testUneSessionInactiveExpire(): void
    {
        $this->creerUtilisateur();
        $this->connecter();
        self::assertNotNull($this->session()['utilisateur']);

        self::mockTime('+7199 seconds');
        self::assertNotNull($this->session()['utilisateur']);
        self::mockTime('+14450 seconds');
        self::assertNull($this->session()['utilisateur']);
    }

    public function testLaLangueDuCompteEstRetrouveeApresReconnexion(): void
    {
        $this->creerUtilisateur();
        $this->connecter();
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertSame(Langue::Anglais, $this->relire()->getLangue());

        $this->envoyer('POST', '/api/deconnexion');
        $this->client->getCookieJar()->clear();
        $this->connecter();

        self::assertSame('en', $this->client->getCookieJar()->get('langue')?->getValue());
    }

    public function testChangerLaLangueExigeUneConnexionEtUneLangueConnue(): void
    {
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('erreur.non_authentifie', $this->corps()['cle']);

        $this->creerUtilisateur();
        $this->connecter();
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'de']);
        self::assertResponseStatusCodeSame(422);
    }
}
