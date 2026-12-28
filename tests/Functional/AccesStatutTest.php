<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\CompteEtablissement\CoupureSessions;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Entity\Notification;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use Doctrine\ORM\Event\OnFlushEventArgs;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mime\Email;

/** US-068 : RG-125 à RG-127, docs/14 §5 et §6. */
final class AccesStatutTest extends ApiTestCase
{
    use JeuEtablissements;

    private const string COMPTE = 'etablissement@minesec.test';
    private const string DEMANDE = '/api/mot-de-passe/demande';

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->em()->persist(new StatutEtablissement('FERME', 'Fermé', 'Closed'));
        $this->fiche = $this->creerFiche();
    }

    /** CA : les quatre statuts, à la connexion, pendant la session et pour la réinitialisation. */
    #[TestWith(['OUVERT_FONCTIONNEL', true])]
    #[TestWith(['NON_FONCTIONNEL', false])]
    #[TestWith(['FERME', false])]
    #[TestWith(['CLANDESTIN', false])]
    public function testLesQuatreStatuts(string $statut, bool $permis): void
    {
        $this->agirPourEtablissement($this->fiche);
        $this->verifierAdresse();
        self::assertNotNull($this->session()['utilisateur']);
        // Écrit en base sans passer par l'application : le contrôle se fait bien à chaque requête.
        $this->placerStatut($statut);

        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertResponseStatusCodeSame($permis ? 200 : 401);
        self::assertSame($permis, null !== $this->session()['utilisateur']);

        $this->client->getCookieJar()->clear();
        $this->connecter(self::COMPTE, 'mauvais');
        self::assertSame('connexion.refusee', $this->corps()['cle']);
        $this->connecter(self::COMPTE);
        self::assertResponseStatusCodeSame($permis ? 200 : 401);
        if (!$permis) {
            self::assertSame('connexion.statut_etablissement', $this->corps()['cle']);
        }

        $this->envoyer('POST', self::DEMANDE, ['email' => self::COMPTE]);
        self::assertResponseStatusCodeSame(202);
        self::assertSame('{"statut":"ok"}', $this->client->getResponse()->getContent());
        self::assertEmailCount($permis ? 1 : 0);
    }

    /** CA : coupure immédiate par un agent, compte conservé, accès rétabli au retour du statut ; l'ancienne session ne renaît pas. */
    public function testFermetureEtRetour(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $this->verifierAdresse();
        $session = $this->client->getCookieJar()->all();

        $this->agir(Role::Agent, 'DESG');
        $this->changer('FERME', '2024-01-01');
        // Les agents accèdent toujours à la fiche.
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertResponseIsSuccessful();
        $this->changer('OUVERT_FONCTIONNEL', '2024-02-01');

        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $session);
        self::assertNull($this->session()['utilisateur']);
        $this->connecter(self::COMPTE);
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->session()['utilisateur']);
    }

    /** Un changement qui n'exclut pas l'établissement ne coupe rien. */
    public function testUneAutreModificationLaisseLaSession(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $fiche = $this->em()->find(Etablissement::class, $this->fiche->getId()) ?? self::fail();
        $fiche->ville = 'Yaoundé';
        $this->em()->flush();
        self::assertNotNull($this->session()['utilisateur']);
    }

    /** RG-127 : un lien déjà reçu ne sert plus ; une adresse non vérifiée n'en reçoit pas. */
    public function testLiensDeReinitialisation(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $this->client->getCookieJar()->clear();
        $this->envoyer('POST', self::DEMANDE, ['email' => self::COMPTE]);
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(0);

        $this->verifierAdresse();
        $this->envoyer('POST', self::DEMANDE, ['email' => self::COMPTE]);
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertSame(1, preg_match('~/mot-de-passe/reinitialiser#(\w+)~', (string) $courriel->getTextBody(), $trouve));
        $nouveau = ['jeton' => $trouve[1], 'mot_de_passe' => 'Nouveau-Secret-Mbam-77'];
        $this->placerStatut('FERME');
        $this->envoyer('POST', '/api/mot-de-passe/reinitialisation', $nouveau);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
        $this->placerStatut('OUVERT_FONCTIONNEL');
        $this->envoyer('POST', '/api/mot-de-passe/reinitialisation', $nouveau);
        self::assertResponseStatusCodeSame(204);
    }

    /** RG-133. */
    public function testAucuneNotificationSiLAccesEstCoupe(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $compte = $this->relire(self::COMPTE);
        $notifier = self::getContainer()->get(Notifier::class);
        foreach (['FERME' => 0, 'OUVERT_FONCTIONNEL' => 1] as $statut => $nombre) {
            $this->placerStatut($statut);
            $notifier->notifierComptes(new Evenement('MOT_DE_PASSE_PROVISOIRE', ['heures' => 72]), $compte);
            self::assertSame($nombre, $this->em()->getRepository(Notification::class)->count());
        }
    }

    /** RG-126, paramètre à « non » : un agent doit lever la suspension. */
    public function testSansReactivationAutomatique(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $compte = $this->relire(self::COMPTE);
        $fiche = $this->em()->find(Etablissement::class, $this->fiche->getId()) ?? self::fail();
        $fiche->changerStatut($this->element(StatutEtablissement::class, 'FERME'), new \DateTimeImmutable('2024-01-01'));
        $this->em()->getUnitOfWork()->computeChangeSets();
        (new CoupureSessions(false))->onFlush(new OnFlushEventArgs($this->em()));
        self::assertSame([true, 'Fermé / Closed'], [$compte->estSuspendu(), $compte->getMotifSuspension()]);
    }

    private function verifierAdresse(): void
    {
        $this->relire(self::COMPTE)->verifierEmail(new \DateTimeImmutable());
        $this->em()->flush();
    }

    private function placerStatut(string $code): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET statut_id = (SELECT id FROM statut_etablissement WHERE code = ?) WHERE id = ?', [$code, $this->fiche->getId()]);
    }

    private function changer(string $statut, string $depuis): void
    {
        $this->envoyer('PUT', self::ADRESSE.'/'.$this->fiche->getId().'/statut', ['statut' => $this->idDe(StatutEtablissement::class, $statut), 'depuis' => $depuis]);
        self::assertResponseIsSuccessful();
    }
}
