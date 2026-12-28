<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Langue\Langue;
use App\CompteEtablissement\AccesCompte;
use App\Tests\ApiTestCase;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Securite\CourrielLien;
use App\Utilisateur\Securite\EnvoiLienReinitialisation;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

final class MotDePasseTest extends ApiTestCase
{
    private const string NOUVEAU = 'Nouveau-Secret-Mbam-77';

    public function testReinitialisationComplete(): void
    {
        $this->creerUtilisateur();
        for ($i = 1; $i <= 5; ++$i) {
            $this->connecter(motDePasse: 'mauvais');
        }
        $jeton = $this->demanderLien();
        $this->reinitialiser($jeton);
        self::assertResponseStatusCodeSame(204);

        // Le nouveau mot de passe lève le verrouillage ; l'ancien ne marche plus.
        $this->connecter();
        self::assertResponseStatusCodeSame(401);
        $this->connecter(motDePasse: self::NOUVEAU);
        self::assertResponseIsSuccessful();
    }

    public function testLeLienNeSertQuUneFois(): void
    {
        $this->creerUtilisateur();
        $jeton = $this->demanderLien();
        $this->reinitialiser($jeton);
        $this->reinitialiser($jeton, 'Autre-Secret-Sanaga-88');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
    }

    public function testLeLienExpire(): void
    {
        $this->creerUtilisateur();
        $jeton = $this->demanderLien();
        $this->em()->getConnection()->executeStatement('UPDATE demande_reinitialisation SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND');
        $this->reinitialiser($jeton);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
    }

    public function testUnMotDePasseRefuseNeConsommePasLeLien(): void
    {
        $this->creerUtilisateur();
        $jeton = $this->demanderLien();
        foreach (['' => 'mot_de_passe.requis', 'court' => 'mot_de_passe.trop_court', 'aaaaaaaaaaaaaa' => 'mot_de_passe.trop_faible'] as $motDePasse => $cle) {
            $this->reinitialiser($jeton, $motDePasse);
            self::assertResponseStatusCodeSame(422);
            $violations = $this->corps()['violations'];
            self::assertIsArray($violations);
            self::assertIsArray($violations[0]);
            self::assertSame(['mot_de_passe', $cle], [$violations[0]['champ'], $violations[0]['cle']]);
        }

        $this->reinitialiser($jeton);
        self::assertResponseStatusCodeSame(204);
    }

    public function testUnChangementCoupeLesSessionsOuvertes(): void
    {
        $this->creerUtilisateur();
        $jeton = $this->demanderLien();
        $this->connecter();
        self::assertNotNull($this->session()['utilisateur']);
        $this->reinitialiser($jeton);

        self::assertNull($this->session()['utilisateur']);
    }

    public function testMemeReponseSansCourrielPourUnCompteInconnuOuInactif(): void
    {
        $this->creerUtilisateur();
        $this->creerUtilisateur('inactif@minesec.test', actif: false);
        $this->demanderLien();
        $attendue = $this->client->getResponse()->getContent();

        foreach (['inconnu@minesec.test', 'inactif@minesec.test'] as $email) {
            $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => $email]);
            self::assertResponseStatusCodeSame(202);
            self::assertSame($attendue, $this->client->getResponse()->getContent());
            self::assertEmailCount(0);
        }
    }

    public function testUnSeulCourrielParPeriode(): void
    {
        $this->creerUtilisateur();
        $this->demanderLien();
        $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => 'agent@minesec.test']);

        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(0);
    }

    #[TestWith([Langue::Francais, 'Réinitialisation de votre mot de passe', '60 minutes et ne sert'])]
    #[TestWith([Langue::Anglais, 'Reset your password', '60 minutes and can only'])]
    public function testCourrielDansLaLangueDuDestinataire(Langue $langue, string $objet, string $extrait): void
    {
        $this->creerUtilisateur(langue: $langue);
        // La langue du visiteur est différente : elle ne doit pas compter.
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', Langue::Francais === $langue ? 'en' : 'fr');
        $this->client->setServerParameter('HTTP_HOST', 'pirate.example');
        $this->demanderLien();

        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertSame($objet, $courriel->getSubject());
        self::assertStringContainsString($extrait, (string) $courriel->getTextBody());
        self::assertStringContainsString($extrait, (string) $courriel->getHtmlBody());
        self::assertStringContainsString('<html lang="'.$langue->value.'">', (string) $courriel->getHtmlBody());
        self::assertStringContainsString('https://sysgesc.test/mot-de-passe/reinitialiser#', (string) $courriel->getTextBody());
        self::assertStringNotContainsString('pirate.example', (string) $courriel->getHtmlBody());
    }

    public function testUnEnvoiEchouePeutEtreRedemandeAussitot(): void
    {
        $this->creerUtilisateur();
        $panne = self::createStub(MailerInterface::class);
        $panne->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $envoi = new EnvoiLienReinitialisation(
            self::getContainer()->get(UtilisateurRepository::class),
            self::getContainer()->get(ResetPasswordHelperInterface::class),
            new CourrielLien($panne, self::getContainer()->get(TranslatorInterface::class), 'https://sysgesc.test'),
            self::getContainer()->get(AccesCompte::class),
        );

        try {
            $envoi->envoyer('agent@minesec.test');
            self::fail("L'échec doit être signalé, pour être inscrit au journal technique.");
        } catch (TransportException) {
        }

        $this->demanderLien();
    }

    public function testAdresseInvalide(): void
    {
        $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => 'pas-une-adresse']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('email.invalide', (string) $this->client->getResponse()->getContent());
    }

    private function demanderLien(): string
    {
        $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => 'agent@minesec.test']);
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(1);
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertSame(1, preg_match('~/mot-de-passe/reinitialiser#(\w+)~', (string) $courriel->getTextBody(), $trouve));

        return $trouve[1];
    }

    private function reinitialiser(string $jeton, string $motDePasse = self::NOUVEAU): void
    {
        $this->envoyer('POST', '/api/mot-de-passe/reinitialisation', ['jeton' => $jeton, 'mot_de_passe' => $motDePasse]);
    }
}
