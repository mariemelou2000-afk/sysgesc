<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Notification\Entity\Notification;
use App\Tests\ApiTestCase;
use App\Tests\JeuDirections;
use App\Utilisateur\Entity\DemandeReinitialisation;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Message\EnvoyerInvitation;
use App\Utilisateur\Message\EnvoyerInvitationHandler;
use App\Utilisateur\Role;
use App\Utilisateur\Securite\Invitation;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/** US-026 : mot de passe donné de vive voix, à changer à la première connexion. */
final class MotDePasseProvisoireTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuDirections;

    private const string ADRESSE = '/api/admin/utilisateurs';
    private const string TITULAIRE = 'titulaire@minesec.test';
    private const string NOUVEAU = 'Ma-Nouvelle-Phrase-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerDirections();
    }

    public function testLeTitulaireDoitLeChangerAvantTouteAutreAction(): void
    {
        $titulaire = $this->titulaire();
        $motDePasse = $this->donner($titulaire);
        self::assertMatchesRegularExpression('/^([a-hjkmnp-z2-9]{4}-){2}[a-hjkmnp-z2-9]{4}$/D', $motDePasse);

        $this->arriver($motDePasse);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->compteConnecte()['mot_de_passe_a_changer']);
        foreach ([['GET', '/api/etablissements/colonnes'], ['GET', '/api/notifications'], ['GET', '/api/admin/utilisateurs']] as [$methode, $adresse]) {
            $this->client->request($methode, $adresse);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
        $this->client->request('GET', '/api/etablissements/colonnes');
        self::assertSame('mot_de_passe.a_changer', $this->corps()['cle']);
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        self::assertResponseIsSuccessful();

        // Selon le tirage, le mot de passe provisoire est parfois déjà refusé comme trop faible.
        foreach ([[$motDePasse, ['mot_de_passe.identique', 'mot_de_passe.trop_faible']], ['court', ['mot_de_passe.trop_court']]] as [$essai, $cles]) {
            $this->envoyer('PUT', '/api/session/mot-de-passe', ['mot_de_passe' => $essai]);
            self::assertResponseStatusCodeSame(422);
            self::assertContains(array_column((array) $this->corps()['violations'], 'cle')[0] ?? null, $cles);
        }

        $this->envoyer('PUT', '/api/session/mot-de-passe', ['mot_de_passe' => self::NOUVEAU]);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->compteConnecte()['mot_de_passe_a_changer'], 'La session continue.');
        $this->client->request('GET', '/api/etablissements/colonnes');
        self::assertResponseIsSuccessful();
        // Un mot de passe choisi ne se remplace pas par cette adresse.
        $this->envoyer('PUT', '/api/session/mot-de-passe', ['mot_de_passe' => self::MOT_DE_PASSE]);
        self::assertResponseStatusCodeSame(409);

        $this->arriver($motDePasse);
        self::assertResponseStatusCodeSame(401);
        $this->arriver(self::NOUVEAU);
        self::assertResponseIsSuccessful();
    }

    public function testIlExpire(): void
    {
        $horloge = self::mockTime();
        $motDePasse = $this->donner($this->titulaire());
        $horloge->sleep(72 * 3600);
        $this->arriver('mauvais');
        self::assertSame('connexion.refusee', $this->corps()['cle']);
        $this->arriver($motDePasse);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('connexion.provisoire_expire', $this->corps()['cle']);
    }

    public function testSessionsEtLiensAnnulesTitulairePrevenuEtMotDePasseJamaisEcrit(): void
    {
        $titulaire = $this->titulaire();
        $this->arriver(self::MOT_DE_PASSE);
        self::assertResponseIsSuccessful();
        $sessionOuverte = $this->client->getCookieJar()->all();

        $admin = $this->agent(Role::SuperAdmin);
        $this->envoyer('POST', self::ADRESSE.'/'.$titulaire->getId().'/reinitialisation');
        self::assertSame(1, $this->em()->getRepository(DemandeReinitialisation::class)->count());
        $motDePasse = $this->demander($titulaire);
        self::assertSame(0, $this->em()->getRepository(DemandeReinitialisation::class)->count());

        $avis = $this->em()->getRepository(Notification::class)->findOneBy(['type' => 'MOT_DE_PASSE_PROVISOIRE']);
        self::assertSame($titulaire->getId(), $avis?->getDestinataire()->getId());
        $journal = $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'utilisateur', 'entiteId' => (string) $titulaire->getId()], ['id' => 'DESC'], 1)[0];
        self::assertSame($admin->getId(), $journal->getUtilisateurId());
        self::assertArrayHasKey('mot_de_passe_provisoire_expire_le', (array) $journal->getApres());
        $traces = json_encode([$this->em()->getConnection()->fetchAllAssociative('SELECT * FROM journal_audit'), $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM notification'), $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM messenger_messages')], \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($motDePasse, $traces);

        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $sessionOuverte);
        self::assertNull($this->session()['utilisateur']);
    }

    /** @param array{Role, string}|null $auteur */
    #[DataProvider('droits')]
    public function testQuiPeutLeDonner(?array $auteur, Role $role, bool $dejaUtilise, int $statut): void
    {
        $titulaire = $this->titulaire($role, $dejaUtilise);
        null === $auteur ? $this->agent(Role::SuperAdmin) : $this->agent(...$auteur);
        $this->client->request('GET', self::ADRESSE.'/'.$titulaire->getId());
        $permis = 200 === $this->client->getResponse()->getStatusCode() ? ((array) $this->corps()['droits'])['provisoire'] : false;
        self::assertSame(200 === $statut, $permis);
        $this->envoyer('POST', self::ADRESSE.'/'.$titulaire->getId().'/mot-de-passe-provisoire');
        self::assertResponseStatusCodeSame($statut);
        self::assertSame(200 === $statut, $this->relire(self::TITULAIRE)->doitChangerMotDePasse());
    }

    /** @return iterable<string, array{array{Role, string}|null, Role, bool, int}> */
    public static function droits(): iterable
    {
        yield 'directeur, compte jamais connecté' => [[Role::Directeur, 'DESG'], Role::Agent, false, 200];
        yield 'directeur, compte déjà utilisé' => [[Role::Directeur, 'DESG'], Role::Agent, true, 403];
        yield 'directeur d’une autre direction' => [[Role::Directeur, 'DEN'], Role::Agent, false, 404];
        yield 'agent' => [[Role::Agent, 'DESG'], Role::Consultation, false, 403];
        yield 'super-administrateur, compte déjà utilisé' => [null, Role::Directeur, true, 200];
        yield 'un super-administrateur, jamais à l’écran' => [null, Role::SuperAdmin, false, 403];
        yield 'compte établissement, jamais par cet écran' => [null, Role::Etablissement, false, 403];
    }

    public function testPersonneNEnDonneAUnCompteSuspenduNiASoiMeme(): void
    {
        $titulaire = $this->titulaire();
        $titulaire->suspendre('Essai');
        $admin = $this->agent(Role::SuperAdmin);
        foreach ([$titulaire, $admin] as $compte) {
            $this->envoyer('POST', self::ADRESSE.'/'.$compte->getId().'/mot-de-passe-provisoire');
            self::assertResponseStatusCodeSame(409);
        }
    }

    public function testCommandePourUnSuperAdministrateur(): void
    {
        $this->titulaire(Role::SuperAdmin, true);
        $commande = new CommandTester((new Application($this->client->getKernel()))->find('app:utilisateur:mot-de-passe-provisoire'));
        self::assertSame(1, $commande->execute(['email' => 'inconnu@minesec.test']));
        self::assertSame(0, $commande->execute(['email' => self::TITULAIRE]));
        self::assertSame(1, preg_match('/[a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4}/', $commande->getDisplay(), $trouve));
        $this->arriver($trouve[0]);
        self::assertResponseIsSuccessful();
    }

    /** Un mot de passe donné entre-temps rend l'invitation sans objet : son lien ne doit pas partir. */
    public function testUneInvitationEstReprise(): void
    {
        $titulaire = $this->titulaire();
        $message = new EnvoyerInvitation((int) $titulaire->getId(), Invitation::empreinte($titulaire));
        $reprise = self::getContainer()->get(EnvoyerInvitationHandler::class);
        $reprise($message);
        self::assertEmailCount(1);

        $titulaire->definirMotDePasse('autre');
        $this->em()->flush();
        $reprise($message);
        self::assertEmailCount(1);
    }

    private function titulaire(Role $role = Role::Agent, bool $dejaUtilise = false): Utilisateur
    {
        $titulaire = $this->creerUtilisateur(self::TITULAIRE, role: $role);
        if ($dejaUtilise) {
            $titulaire->enregistrerConnexion(new \DateTimeImmutable());
        }

        return \in_array($role, [Role::SuperAdmin, Role::Etablissement], true) ? $titulaire : $this->delimiter($titulaire, 'DESG/PRIVE');
    }

    private function agent(Role $role, string ...$lignes): Utilisateur
    {
        $auteur = $this->delimiter($this->creerUtilisateur(role: $role), ...$lignes);
        $this->client->getCookieJar()->clear();
        $this->connecter();
        self::assertResponseIsSuccessful();

        return $auteur;
    }

    private function donner(Utilisateur $titulaire): string
    {
        $this->agent(Role::SuperAdmin);

        return $this->demander($titulaire);
    }

    private function demander(Utilisateur $titulaire): string
    {
        $this->envoyer('POST', self::ADRESSE.'/'.$titulaire->getId().'/mot-de-passe-provisoire');
        self::assertResponseIsSuccessful();
        $motDePasse = $this->corps()['mot_de_passe_provisoire'];
        \assert(\is_string($motDePasse));

        return $motDePasse;
    }

    private function arriver(string $motDePasse): void
    {
        $this->client->getCookieJar()->clear();
        $this->connecter(self::TITULAIRE, $motDePasse);
    }

    /** @return array<mixed> */
    private function compteConnecte(): array
    {
        return (array) $this->session()['utilisateur'];
    }
}
