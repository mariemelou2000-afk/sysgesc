<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Langue\Langue;
use App\Notification\Canal;
use App\Notification\Entity\Notification;
use App\Notification\Entity\PreferenceNotification;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use App\Tests\ApiTestCase;
use App\Tests\Cibles\EssaiEtablissement;
use App\Tests\JeuDirections;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Monolog\Handler\TestHandler;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

/** US-024, avec un périmètre simulé et le type fictif NOTIFICATION_TEST (permission gps.valider). */
final class NotificationsTest extends ApiTestCase
{
    use JeuDirections;

    private const string TYPE = 'NOTIFICATION_TEST';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerDirections();
    }

    /** RG-130 : tous les agents du périmètre, et eux seuls. */
    public function testAtteintToutLePerimetreEtLuiSeul(): void
    {
        $attendus = [
            $this->compte('agent', Role::Agent, 'DESG/PRIVE'),
            $this->compte('responsable', Role::Responsable, 'DEN', 'DESG'),
            $this->compte('directeur', Role::Directeur, 'DESG'),
        ];
        $this->compte('public', Role::Agent, 'DESG/PUBLIC');
        $this->compte('destp', Role::Agent, 'DESTP');
        $this->compte('global', Role::Agent, '*');
        $this->compte('consultation', Role::Consultation, 'DESG');
        $this->compte('sans-ligne', Role::Agent);
        $this->compte('admin', Role::SuperAdmin);
        $this->compte('lycee', Role::Etablissement);
        $this->compte('suspendu', Role::Agent, 'DESG')->suspendre('Essai');
        $this->compte('inactif', Role::Agent, 'DESG')->setActif(false);
        $this->em()->flush();

        $this->notifier();
        self::assertSame(array_map(static fn (Utilisateur $u) => $u->getId(), $attendus), array_map(static fn (Notification $n) => $n->getDestinataire()->getId(), $this->notifications()));
        self::assertSame(3, $this->enFile());
        self::assertEmailCount(0); // Envoi différé : l'action métier n'attend pas.

        $this->consommer(3);
        self::assertEmailCount(3);
        self::assertSame(0, $this->enFile());
        self::assertNotNull($this->notifications()[0]->getCourrielEnvoyeLe());
    }

    /** RG-131 : le même événement, dans la langue de chacun, à l'écran et par courriel. */
    public function testDansLaLangueDuDestinataire(): void
    {
        $this->compte('un', Role::Agent, 'DESG');
        $this->compte('deux', Role::Agent, 'DESG')->setLangue(Langue::Anglais);
        $this->em()->flush();
        $this->notifier();
        $this->consommer(2);

        $attendus = [['un', 'Notification de test', 'Test pour <Lycée>.'], ['deux', 'Test notification', 'Test for <Lycée>.']];
        foreach (self::getMailerMessages() as $rang => $courriel) {
            [$nom, $objet, $texte] = $attendus[$rang];
            self::assertInstanceOf(Email::class, $courriel);
            self::assertSame("$nom@minesec.test", $courriel->getTo()[0]->getAddress());
            self::assertSame($objet, $courriel->getSubject());
            self::assertStringContainsString($texte, (string) $courriel->getTextBody());
            self::assertStringContainsString(htmlspecialchars($texte), (string) $courriel->getHtmlBody());
            self::assertStringContainsString('https://sysgesc.test/etablissements/12', (string) $courriel->getTextBody());
            self::assertStringNotContainsString('courriel.', (string) $courriel->getTextBody());
        }
        foreach ($attendus as [$nom, , $texte]) {
            $this->client->getCookieJar()->clear();
            $this->connecter("$nom@minesec.test");
            $liste = $this->centre();
            self::assertSame([$texte, '/etablissements/12', false], [$liste[0]['message'], $liste[0]['lien'], $liste[0]['lue']]);
        }
    }

    /** RG-132 : échec repris à 1, 5 et 30 minutes, puis abandonné et journalisé. */
    public function testUnCourrielQuiNePartPasEstReprisPuisJournalise(): void
    {
        $this->compte('agent', Role::Agent, 'DESG');
        $this->notifier();
        self::getContainer()->get('event_dispatcher')->addListener(MessageEvent::class, static fn () => throw new TransportException('Serveur de courriel injoignable'));

        foreach ([1, 5, 30, null] as $rang => $attente) {
            $this->consommer(1);
            self::assertSame($rang + 1, $this->notifications()[0]->getCourrielTentatives());
            self::assertSame(null === $attente ? 0 : 1, $this->enFile());
            if (null !== $attente) {
                $secondes = $this->em()->getConnection()->fetchOne('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), available_at) FROM messenger_messages WHERE delivered_at IS NULL');
                self::assertEqualsWithDelta(60 * $attente, $secondes, 10);
                $this->em()->getConnection()->executeStatement('UPDATE messenger_messages SET available_at = created_at');
            }
        }
        $notification = $this->notifications()[0];
        self::assertSame('Serveur de courriel injoignable', $notification->getCourrielErreur());
        self::assertNull($notification->getCourrielEnvoyeLe());
        self::assertTrue($this->journal('memoire')->hasErrorThatContains("Échec de l'envoi du courriel d'une notification."));

        // L'action a eu lieu et la notification reste visible dans l'application.
        $this->connecter();
        self::assertCount(1, $this->centre());
    }

    /** RG-133 : un accès coupé entre l'événement et l'envoi arrête le courriel. */
    public function testUnAccesCoupeNeRecoitPlusRien(): void
    {
        $compte = $this->compte('agent', Role::Agent, 'DESG');
        $this->notifier();
        $compte->suspendre('Essai');
        $this->em()->flush();
        $this->consommer(1);
        self::assertEmailCount(0);
        self::assertSame(0, $this->enFile());
    }

    public function testPreferencesParTypeEtParCanal(): void
    {
        $compte = $this->compte('agent', Role::Agent, 'DESG');
        $this->connecter();
        $adresse = '/api/notifications/preferences';
        $this->client->request('GET', $adresse);
        self::assertSame(['type' => self::TYPE, 'libelle' => 'Notification de test', 'application' => true, 'courriel' => true], $this->preference());

        $this->envoyer('PUT', "$adresse/".self::TYPE.'/COURRIEL', ['actif' => false]);
        self::assertResponseIsSuccessful();
        $this->notifier();
        self::assertSame([1, 0], [\count($this->notifications()), $this->enFile()]);

        // Courriel seul : suivi en base, mais absent du centre.
        $this->envoyer('PUT', "$adresse/".self::TYPE.'/COURRIEL', ['actif' => true]);
        $this->envoyer('PUT', "$adresse/".self::TYPE.'/APPLICATION', ['actif' => false]);
        self::assertSame(['type' => self::TYPE, 'libelle' => 'Notification de test', 'application' => false, 'courriel' => true], $this->preference());
        $this->notifier();
        self::assertSame([2, 1], [\count($this->notifications()), $this->enFile()]);
        self::assertCount(1, $this->centre());

        $this->envoyer('PUT', "$adresse/".self::TYPE.'/COURRIEL', ['actif' => false]);
        $this->notifier();
        self::assertCount(2, $this->notifications());

        $this->envoyer('PUT', "$adresse/".self::TYPE.'/COURRIEL', ['actif' => 'non']);
        self::assertResponseStatusCodeSame(400);
        $this->envoyer('PUT', "$adresse/INCONNU/COURRIEL", ['actif' => false]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(2, $this->em()->getRepository(PreferenceNotification::class)->count(['utilisateur' => $compte->getId()]));
        self::assertSame(Canal::Courriel, $this->em()->getRepository(PreferenceNotification::class)->findOneBy([], ['id' => 'ASC'])?->getCanal());
    }

    /** Un type que le compte ne peut pas recevoir ne lui est pas proposé ; la consultation peut exporter, et le mot de passe provisoire concerne tout compte. */
    public function testPreferencesSelonLeRole(): void
    {
        $this->compte('agent', Role::Consultation, 'DESG');
        $this->connecter();
        $this->client->request('GET', '/api/notifications/preferences');
        self::assertSame(['EXPORT_PRET', 'EXPORT_ECHEC', 'MOT_DE_PASSE_PROVISOIRE'], array_column($this->corps(), 'type'));
        $this->envoyer('PUT', '/api/notifications/preferences/'.self::TYPE.'/COURRIEL', ['actif' => false]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testChacunNeLitQueLesSiennes(): void
    {
        $this->compte('agent', Role::Agent, 'DESG');
        $this->compte('autre', Role::Agent, 'DESG');
        $this->notifier();
        $this->notifier();
        [$sienne, $autrui] = $this->notifications();
        $this->connecter();
        self::assertSame(2, $this->nonLues());
        self::assertCount(2, $this->centre());

        $this->envoyer('POST', '/api/notifications/'.$autrui->getId().'/lecture');
        self::assertResponseStatusCodeSame(404);
        $this->envoyer('POST', '/api/notifications/'.$sienne->getId().'/lecture');
        self::assertSame(1, $this->corps()['non_lues']);
        $this->envoyer('POST', '/api/notifications/lecture');
        self::assertSame(0, $this->corps()['non_lues']);
        self::assertCount(2, array_filter($this->notifications(), static fn (Notification $n) => null === $n->getLuLe()), 'celles de l’autre compte');
    }

    /** Annulée avec l'action qu'elle annonce, courriel compris. */
    public function testSuitLaTransactionDeLAction(): void
    {
        $this->compte('agent', Role::Agent, 'DESG');
        $this->em()->getConnection()->beginTransaction();
        $this->notifier();
        self::assertSame(1, $this->enFile());
        $this->em()->getConnection()->rollBack();
        self::assertSame([], $this->notifications());
        self::assertSame('0', (string) $this->enFile());
    }

    public function testRefuseUnLienExterieur(): void
    {
        foreach (['https://exemple.test', '//exemple.test', '/\\exemple.test', 'javascript:alert(1)'] as $lien) {
            try {
                new Evenement(self::TYPE, lien: $lien);
                self::fail($lien);
            } catch (\LogicException $erreur) {
                self::assertStringContainsString($lien, $erreur->getMessage());
            }
        }
    }

    /** Réglage du type de test, parmi ceux de la réponse. */
    private function preference(): mixed
    {
        return array_column($this->corps(), null, 'type')[self::TYPE] ?? null;
    }

    private function compte(string $nom, Role $role, string ...$lignes): Utilisateur
    {
        return $this->delimiter($this->creerUtilisateur("$nom@minesec.test", role: $role), ...$lignes);
    }

    /** Établissement privé de la DESG. */
    private function notifier(): void
    {
        $desg = $this->direction('DESG');
        $cible = new EssaiEtablissement(new TypeEnseignement('ESSAI', 'Essai', null, $desg), new Ordre('ESSAI', 'Essai', null, Secteur::Prive, '1'), $desg, $desg);
        self::getContainer()->get(Notifier::class)->notifierPerimetre(new Evenement(self::TYPE, ['nom' => '<Lycée>'], '/etablissements/12', 'etablissement', 12), $cible);
    }

    private function consommer(int $nombre): void
    {
        \assert(null !== self::$kernel);
        $commande = new CommandTester((new Application(self::$kernel))->find('messenger:consume'));
        $commande->execute(['receivers' => ['courriels'], '--limit' => $nombre, '--time-limit' => 30, '--no-reset' => true]);
        $commande->assertCommandIsSuccessful();
    }

    private function journal(string $nom): TestHandler
    {
        $journal = self::getContainer()->get("monolog.handler.$nom");
        self::assertInstanceOf(TestHandler::class, $journal);

        return $journal;
    }

    private function enFile(): int
    {
        return \count($this->em()->getConnection()->fetchFirstColumn('SELECT id FROM messenger_messages'));
    }

    /** @return list<Notification> */
    private function notifications(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Notification::class)->findBy([], ['id' => 'ASC']);
    }

    private function nonLues(): mixed
    {
        $this->client->request('GET', '/api/notifications/nombre');

        return $this->corps()['non_lues'];
    }

    /** @return list<array<string, mixed>> */
    private function centre(): array
    {
        $this->client->request('GET', '/api/notifications');
        self::assertResponseIsSuccessful();
        /** @var list<array<string, mixed>> $notifications */
        $notifications = $this->corps()['notifications'];

        return $notifications;
    }
}
