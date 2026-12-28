<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\CompteEtablissement\Entity\DemandeCompte;
use App\CompteEtablissement\Entity\TentativeInscription;
use App\CompteEtablissement\Message\AviserDemandeur;
use App\CompteEtablissement\Message\AviserDemandeurHandler;
use App\CompteEtablissement\ModeVerification;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuInscriptions;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\Email;

/** US-067 : RG-123, docs/14 §4 et §11. */
final class DemandesCompteTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuInscriptions;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    private const string DEMANDES = '/api/demandes-compte';
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        (new Filesystem())->remove($this->dossier());
        $this->creerListes();
        $this->em()->persist(new StatutEtablissement('FERME', 'Fermé', 'Closed'));
        $this->fiche = $this->creerEligible();
    }

    /** CA : approuvée puis activée ; l'identité est marquée MANUEL ; tout est journalisé. */
    public function testApprouveePuisActivee(): void
    {
        // Ni chef ni contact au dossier : c'est le cas prévu.
        $this->em()->getConnection()->executeStatement('DELETE FROM chef_etablissement');
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET email = NULL');
        $agent = $this->agir(Role::Agent, 'DESG');
        $ailleurs = $this->agir(Role::Agent, 'DESTP');
        $this->client->getCookieJar()->clear();
        $this->demander();
        self::assertResponseStatusCodeSame(202);
        self::assertSame(['etape' => 'demande'], $this->corps());
        self::assertSame(['DEMANDE_COMPTE'], $this->avis($agent));
        self::assertSame([], $this->avis($ailleurs));

        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::DEMANDES);
        self::assertSame([1, self::MATRICULE], [$this->lu('total'), $this->lu('demandes.0.etablissement.matricule')]);
        $id = $this->lu('demandes.0.id');
        \assert(\is_int($id));
        $this->client->request('GET', self::DEMANDES."/$id");
        self::assertSame([true, true, false, true], $this->colonne('saisie', 'concorde'));
        self::assertSame([['nom' => 'Essai', 'prenom' => 'Jeanne', 'telephone' => '699 00 11 22', 'email' => self::TITULAIRE], false, true], [$this->lu('demandeur'), $this->lu('deja_un_compte'), $this->lu('eligible')]);
        $this->client->request('GET', self::DEMANDES."/$id/justificatif");
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=nomination.pdf');
        self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'demande_compte_etablissement', 'action' => ActionAudit::Telechargement]));

        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertResponseIsSuccessful();
        self::assertSame(['APPROUVEE', true], [$this->lu('statut'), $this->lu('courriel_envoye')]);
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail(), 'To', self::TITULAIRE);
        $jeton = $this->jetonRecu('/inscription/activer');
        self::assertStringContainsString('72 heures', $this->texteRecu());
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertResponseStatusCodeSame(409);

        $this->client->getCookieJar()->clear();
        // Ce lien ne sert qu'ici : ni pour un mot de passe oublié, ni pour une inscription en ligne.
        foreach (['/api/mot-de-passe/reinitialisation' => ['jeton' => $jeton, 'mot_de_passe' => self::MOT_DE_PASSE], self::INSCRIPTION.'/confirmation' => ['jeton' => $jeton]] as $adresse => $donnees) {
            $this->envoyer('POST', $adresse, $donnees);
            self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
        }
        $this->activer($jeton, 'court');
        $this->verifierRefus(['mot_de_passe' => 'mot_de_passe.trop_court']);
        $this->activer($jeton);
        self::assertResponseStatusCodeSame(204);
        $this->activer($jeton);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
        $this->connecter(self::TITULAIRE);
        self::assertResponseIsSuccessful();

        $compte = $this->relire(self::TITULAIRE);
        self::assertSame([ModeVerification::Manuel, $this->fiche->getId()], [$compte->getIdentiteVerifieeMode(), $compte->getEtablissementId()]);
        self::assertNotNull($compte->getEmailVerifieLe());
        foreach ([ActionAudit::Creation, ActionAudit::Modification] as $action) {
            self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'demande_compte_etablissement', 'entiteId' => (string) $id, 'action' => $action]));
        }
    }

    /** CA : un agent d'une autre direction ne voit pas la demande. */
    #[TestWith([Role::Agent, 'DESG', 200])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Agent, 'DESTP', 404])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    #[TestWith([Role::Consultation, 'DESG', 404])]
    public function testPerimetre(Role $role, string $perimetre, int $attendu): void
    {
        $id = $this->deposer();
        $this->agir($role, $perimetre);
        $this->client->request('GET', self::DEMANDES);
        self::assertSame(200 === $attendu ? 1 : 0, $this->lu('total'));
        foreach ([['GET', ''], ['GET', '/justificatif'], ['POST', '/rejet']] as [$methode, $chemin]) {
            $this->envoyer($methode, self::DEMANDES."/$id$chemin", ['motif' => 'Essai']);
            self::assertResponseStatusCodeSame($attendu, "$methode $chemin");
        }
        if (404 === $attendu) {
            $this->envoyer('POST', self::DEMANDES."/$id/approbation");
            self::assertResponseStatusCodeSame(404);
            self::assertSame('EN_ATTENTE', $this->demande($id)->getStatut()->value);
        }
    }

    public function testRejetee(): void
    {
        $id = $this->deposer(['langue' => 'en']);
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::DEMANDES."/$id/rejet", ['motif' => '  ']);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->envoyer('POST', self::DEMANDES."/$id/rejet", ['motif' => ' Document illisible ']);
        self::assertSame(['REJETEE', 'Document illisible'], [$this->lu('statut'), $this->lu('motif')]);
        self::assertSame(1, $this->enFile());
        self::getContainer()->get(AviserDemandeurHandler::class)(new AviserDemandeur($id));
        self::assertEmailSubjectContains(self::getMailerMessage() ?? self::fail(), 'not approved');
        self::assertStringContainsString('Document illisible', $this->texteRecu());

        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertSame('demande_compte.deja_traitee', $this->corps()['cle']);
        $this->client->request('GET', self::DEMANDES);
        self::assertSame(0, $this->lu('total'));
        $this->client->request('GET', self::DEMANDES.'?traitees=1');
        self::assertSame(['REJETEE'], $this->colonne('demandes', 'statut'));
    }

    /** Trente jours : refusée à l'agent aussitôt, close par la tâche planifiée. */
    public function testExpiree(): void
    {
        $horloge = self::mockTime('2026-12-28 12:00:00');
        $id = $this->deposer();
        $horloge->sleep(29 * 86400);
        self::assertStringContainsString('expirées : 0', $this->expirer());
        $horloge->sleep(86400);
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertSame('demande_compte.deja_traitee', $this->corps()['cle']);
        self::assertStringContainsString('expirées : 1', $this->expirer());
        self::assertSame(['EXPIREE', 1], [$this->demande($id)->getStatut()->value, $this->enFile()]);
        self::assertStringContainsString('expirées : 0', $this->expirer());
    }

    /** Éligibilité revérifiée à l'approbation, puis à l'activation. */
    public function testStatutPerdu(): void
    {
        $id = $this->deposer();
        $this->agir(Role::Agent, 'DESG');
        $this->placerStatut($this->fiche, 'FERME');
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertSame('demande_compte.ineligible', $this->corps()['cle']);
        $this->placerStatut($this->fiche, 'OUVERT_FONCTIONNEL');
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertResponseIsSuccessful();
        $jeton = $this->jetonRecu('/inscription/activer');
        $this->placerStatut($this->fiche, 'FERME');
        $this->activer($jeton);
        self::assertSame('connexion.statut_etablissement', $this->corps()['cle']);
        $this->envoyer('POST', self::ADRESSE.'/'.$this->fiche->getId().'/compte/mot-de-passe-provisoire');
        self::assertResponseIsSuccessful();
        $motDePasse = $this->lu('mot_de_passe_provisoire');
        \assert(\is_string($motDePasse));
        $this->client->getCookieJar()->clear();
        $this->connecter(self::TITULAIRE, $motDePasse);
        self::assertSame('connexion.statut_etablissement', $this->corps()['cle']);
    }

    /** docs/14 §4, point 5 : le lien n'arrive pas. L'adresse reste non vérifiée, donc aucun lien n'y part. */
    public function testMotDePasseProvisoireAuLieuDuLien(): void
    {
        $id = $this->deposer();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        $jeton = $this->jetonRecu('/inscription/activer');
        $this->envoyer('POST', self::ADRESSE.'/'.$this->fiche->getId().'/compte/mot-de-passe-provisoire');
        self::assertSame(['ACTIF', false], [$this->lu('compte.etat'), $this->lu('compte.email_verifie')]);
        $motDePasse = $this->lu('mot_de_passe_provisoire');
        \assert(\is_string($motDePasse));
        $this->client->getCookieJar()->clear();
        $this->activer($jeton);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
        $this->connecter(self::TITULAIRE, $motDePasse);
        self::assertResponseIsSuccessful();
        $this->client->getCookieJar()->clear();
        $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => self::TITULAIRE]);
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(0);
    }

    /** Une inscription en ligne non confirmée ne se débloque pas ainsi : personne n'a vérifié la demande. */
    public function testPasDeProvisoirePourUneInscriptionEnLigne(): void
    {
        $this->atteindreLeCompte();
        $this->demanderCompte();
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId().'/compte');
        self::assertSame(['EN_ATTENTE', false], [$this->lu('compte.etat'), $this->lu('compte.provisoire_possible')]);
        $this->envoyer('POST', self::ADRESSE.'/'.$this->fiche->getId().'/compte/mot-de-passe-provisoire');
        self::assertResponseStatusCodeSame(409);
    }

    public function testCompteOuAdresseDejaPris(): void
    {
        $this->creerUtilisateur(self::TITULAIRE);
        $id = $this->deposer();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertSame('demande_compte.adresse_prise', $this->corps()['cle']);
        $this->client->request('GET', self::DEMANDES);
        $compte = $this->creerUtilisateur('autre@exemple.cm', role: Role::Etablissement);
        $compte->lierEtablissement((int) $this->fiche->getId());
        $this->em()->flush();
        $this->client->request('GET', self::DEMANDES."/$id");
        self::assertTrue($this->lu('deja_un_compte'));
        $this->envoyer('POST', self::DEMANDES."/$id/approbation");
        self::assertSame('demande_compte.deja_un_compte', $this->corps()['cle']);
    }

    /** RG-124 : même réponse, mais rien n'est gardé ni transmis, sauf la tentative. */
    #[TestWith(['2FA1GSFJP99992026', 'OUVERT_FONCTIONNEL'])]
    #[TestWith([self::MATRICULE, 'FERME'])]
    public function testNonTransmise(string $matricule, string $statut): void
    {
        $agent = $this->agir(Role::Agent, 'DESG');
        $this->client->getCookieJar()->clear();
        $this->placerStatut($this->fiche, $statut);
        $this->demander(['matricule' => $matricule]);
        self::assertResponseStatusCodeSame(202);
        self::assertSame(['etape' => 'demande'], $this->corps());
        self::assertSame(0, $this->em()->getRepository(DemandeCompte::class)->count());
        self::assertSame([], $this->avis($agent));
        self::assertSame([], glob($this->dossier().'/demandes/*'));
        self::assertSame(1, $this->em()->getRepository(TentativeInscription::class)->count(['resultat' => 'DEMANDE_MANUELLE', 'cause' => 'non_transmise']));
    }

    /** Même refus pour un matricule connu ou non (RG-124) ; un autre établissement n'est pas gêné. */
    public function testLimiteParMatricule(): void
    {
        $refus = [];
        foreach ([self::MATRICULE, '2FA1GSFJP99992026'] as $matricule) {
            $this->demander(['matricule' => $matricule], 'illisible');
            self::assertResponseStatusCodeSame(422, 'un fichier refusé ne compte pas');
            for ($i = 1; $i <= 5; ++$i) {
                $this->demander(['matricule' => $matricule]);
                self::assertResponseStatusCodeSame(202);
            }
            $this->demander(['matricule' => strtolower($matricule).' ']);
            self::assertResponseStatusCodeSame(429);
            $refus[] = $this->corps();
        }
        self::assertSame($refus[0], $refus[1]);
        self::assertSame('inscription.trop_de_demandes', $refus[0]['cle']);
        self::assertSame(5, $this->em()->getRepository(DemandeCompte::class)->count());
        self::assertCount(5, glob($this->dossier().'/demandes/*') ?: []);
    }

    public function testSaisieRefusee(): void
    {
        $this->demander(['matricule' => '', 'demandeur_nom' => '', 'email' => 'x', 'telephone' => 'abc', 'conditions' => '0']);
        $this->verifierRefus(['matricule' => 'referentiel.requis', 'demandeur_nom' => 'referentiel.requis', 'email' => 'email.invalide', 'telephone' => 'utilisateur.telephone', 'conditions' => 'inscription.conditions_requises']);
        $this->demander(contenu: null);
        $this->verifierRefus(['fichier' => 'fichier.requis']);
        $this->demander(contenu: 'MZ programme');
        $this->verifierRefus(['fichier' => 'fichier.type']);
        $this->demander(['preuve' => '']);
        self::assertSame('inscription.robot', $this->corps()['cle']);
        self::assertSame(0, $this->em()->getRepository(DemandeCompte::class)->count());
    }

    /** @param array<string, string> $changements */
    private function deposer(array $changements = []): int
    {
        $this->demander($changements);
        self::assertResponseStatusCodeSame(202);

        return (int) $this->em()->getRepository(DemandeCompte::class)->findOneBy([], ['id' => 'DESC'])?->getId();
    }

    /** @param array<string, string> $changements */
    private function demander(array $changements = [], ?string $contenu = self::PDF): void
    {
        $preuve = $this->preuve();
        $fichiers = [];
        if (null !== $contenu) {
            $chemin = tempnam(sys_get_temp_dir(), 'justificatif') ?: self::fail('Fichier temporaire indisponible.');
            file_put_contents($chemin, $contenu);
            $fichiers = ['fichier' => new UploadedFile($chemin, 'nomination.pdf', 'application/pdf', test: true)];
        }
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', self::INSCRIPTION.'/demande', [
            ...['matricule' => self::MATRICULE, 'nom' => 'Lycée de Mbalmayo', 'chef' => 'Nouveau Chef', 'reference' => 'N° 2', 'demandeur_nom' => 'Essai', 'demandeur_prenom' => 'Jeanne', 'email' => self::TITULAIRE, 'telephone' => '699 00 11 22', 'langue' => 'fr', 'conditions' => '1', 'preuve' => $preuve],
            ...$changements,
        ], $fichiers, ['HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json']);
    }

    private function activer(string $jeton, string $motDePasse = self::MOT_DE_PASSE): void
    {
        $this->envoyer('POST', self::INSCRIPTION.'/activation', ['jeton' => $jeton, 'mot_de_passe' => $motDePasse]);
    }

    private function demande(int $id): DemandeCompte
    {
        $this->em()->clear();

        return $this->em()->find(DemandeCompte::class, $id) ?? self::fail('Demande absente.');
    }

    private function expirer(): string
    {
        \assert(null !== self::$kernel);
        $commande = new CommandTester((new Application(self::$kernel))->find('app:compte-etablissement:expirer-demandes'));
        $commande->execute([]);
        $commande->assertCommandIsSuccessful();

        return $commande->getDisplay();
    }

    private function texteRecu(): string
    {
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);

        return (string) $courriel->getTextBody();
    }

    /** @return list<string> */
    private function avis(Utilisateur $compte): array
    {
        return array_map(static fn (Notification $n): string => $n->getType(), $this->em()->getRepository(Notification::class)->findBy(['destinataire' => $compte->getId()]));
    }

    private function enFile(): int
    {
        return \count($this->em()->getConnection()->fetchFirstColumn("SELECT id FROM messenger_messages WHERE body LIKE '%AviserDemandeur%'"));
    }

    private function dossier(): string
    {
        return self::getContainer()->getParameter('app.fichiers.dossier');
    }
}
