<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\CompteEtablissement\Entity\TentativeInscription;
use App\CompteEtablissement\Message\SignalerChef;
use App\CompteEtablissement\Message\SignalerChefHandler;
use App\CompteEtablissement\ModeVerification;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuInscriptions;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** US-069 : RG-124, RG-128 et RG-129, docs/14 §7 et §8. */
final class GestionCompteTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuInscriptions;

    private const string COMPTE = 'etablissement@minesec.test';
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->em()->persist(new StatutEtablissement('FERME', 'Fermé', 'Closed'));
        $this->fiche = $this->creerEligible();
    }

    /** CA : six essais erronés bloquent le matricule une heure ; seuls les agents du périmètre sont prévenus. */
    public function testBlocageEtAlerte(): void
    {
        $horloge = self::mockTime('2026-12-28 12:00:00');
        $agent = $this->agir(Role::Agent, 'DESG');
        $ailleurs = $this->agir(Role::Agent, 'DESTP');
        $lecteur = $this->agir(Role::Consultation, 'DESG');
        $this->client->getCookieJar()->clear();

        $connu = $this->sixEchecs(self::MATRICULE);
        self::assertSame(['INSCRIPTION_SUSPECTE'], $this->avis($agent));
        self::assertSame([], [...$this->avis($ailleurs), ...$this->avis($lecteur)]);
        // Même les bonnes informations attendent, sans nouvelle alerte.
        $this->identifier(['matricule' => '2fa1gsfjp00012026']);
        self::assertSame([429, 'inscription.bloquee'], [$this->client->getResponse()->getStatusCode(), $this->corps()['cle']]);
        self::assertCount(1, $this->avis($agent));
        self::assertSame(['ECHEC_IDENTIFICATION' => 6, 'LIMITE' => 2], $this->tentatives());

        // Un matricule inconnu répond pareil, et ne prévient personne.
        self::assertSame($connu, $this->sixEchecs('2FA1GSFJP99992026'));
        self::assertCount(1, $this->avis($agent));

        $horloge->sleep(3601);
        $this->identifier();
        self::assertResponseIsSuccessful();
    }

    /** @return list<string> les réponses */
    private function sixEchecs(string $matricule): array
    {
        $reponses = [];
        for ($i = 1; $i <= 6; ++$i) {
            $this->identifier(['matricule' => $matricule, 'nom' => 'Autre nom']);
            self::assertResponseStatusCodeSame($i < 6 ? 422 : 429);
            $reponses[] = (string) $this->client->getResponse()->getContent();
        }

        return $reponses;
    }

    /** Un robot n'atteint pas le dossier : ni échec compté, ni indice. */
    public function testRobotRefuse(): void
    {
        foreach ([['site_web' => 'x'], ['preuve' => '']] as $changements) {
            $this->identifier($changements);
            self::assertSame('inscription.robot', $this->corps()['cle']);
        }
        self::assertSame([], $this->tentatives());
    }

    /** CA : réponse identique pour un compte existant, inexistant et inéligible. */
    public function testMotDePasseOublieIdentique(): void
    {
        $this->creerCompte();
        $reponses = [];
        foreach ([[self::COMPTE, 1], ['inconnu@exemple.cm', 0], ['ferme', 0]] as [$email, $courriels]) {
            if ('ferme' === $email) {
                $this->placerStatut($this->fiche, 'FERME');
                $email = self::COMPTE;
            }
            $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => $email]);
            $reponses[] = [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->getContent()];
            self::assertEmailCount($courriels);
        }
        self::assertCount(1, array_unique($reponses, \SORT_REGULAR));
    }

    #[TestWith([Role::Agent, 'DESG', true])]
    #[TestWith([Role::Agent, 'DESG/PUBLIC', true])]
    #[TestWith([Role::Directeur, 'DESG', true])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', false])]
    #[TestWith([Role::Directeur, 'DESTP', false])]
    #[TestWith([Role::Consultation, 'DESG', false])]
    public function testDroits(Role $role, string $perimetre, bool $permis): void
    {
        $this->creerCompte();
        $this->agir($role, $perimetre);
        foreach ([['GET', ''], ['POST', '/mot-de-passe-provisoire'], ['POST', '/suspension'], ['DELETE', '/suspension'], ['DELETE', '']] as [$methode, $chemin]) {
            $this->envoyer($methode, $this->adresse().$chemin, ['motif' => 'Essai']);
            $statut = $this->client->getResponse()->getStatusCode();
            self::assertTrue($permis ? 200 === $statut : \in_array($statut, [403, 404], true), "$methode $chemin : $statut");
        }
        if (404 !== $statut) {
            $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
            self::assertSame($permis, $this->lu('droits.compte'));
        }
    }

    public function testSuspendrePuisLever(): void
    {
        $this->creerCompte();
        $this->agirAuNomDe(self::COMPTE);
        $session = $this->client->getCookieJar()->all();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse().'/suspension', ['motif' => ' ']);
        $this->verifierRefus(['motif' => 'utilisateur.motif_requis']);
        $this->envoyer('POST', $this->adresse().'/suspension', ['motif' => ' Chef contesté ']);
        self::assertSame(['SUSPENDU', 'Chef contesté'], [$this->lu('compte.etat'), $this->lu('compte.motif_suspension')]);
        $this->envoyer('POST', $this->adresse().'/mot-de-passe-provisoire');
        self::assertResponseStatusCodeSame(409);

        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $session);
        self::assertNull($this->session()['utilisateur']);
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('DELETE', $this->adresse().'/suspension');
        self::assertSame('ACTIF', $this->lu('compte.etat'));
        $this->agirAuNomDe(self::COMPTE);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'utilisateur', 'entiteId' => (string) $this->relire(self::COMPTE)->getId(), 'action' => ActionAudit::Modification, 'utilisateurId' => $this->relire($this->agir(Role::Agent, 'DESG')->getEmail())->getId()]));
    }

    /** RG-128 : plus d'accès, une invitation, et la même ligne reprise à la nouvelle inscription. */
    public function testReinitialiser(): void
    {
        $id = $this->creerCompte()->getId();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('DELETE', $this->adresse());
        self::assertResponseIsSuccessful();
        self::assertNull($this->lu('compte'));
        self::assertCount(1, $this->file());
        $this->envoyer('DELETE', $this->adresse());
        self::assertResponseStatusCodeSame(409);

        $this->agirAuNomDe(self::COMPTE);
        self::assertResponseStatusCodeSame(401);
        $compte = $this->em()->find(Utilisateur::class, $id);
        self::assertNotNull($compte);
        self::assertSame([null, null, null, false], [$compte->getIdentiteVerifieeMode(), $compte->getEmailVerifieLe(), $compte->getConditionsVersion(), $compte->estActif()]);

        $this->client->getCookieJar()->clear();
        $this->atteindreLeCompte();
        $this->demanderCompte(['email' => self::COMPTE]);
        $this->envoyer('POST', self::INSCRIPTION.'/confirmation', ['jeton' => $this->jetonRecu('/inscription/confirmer')]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($id, $this->relire(self::COMPTE)->getId());
    }

    /** US-026 : remplace un courriel perdu, mais ne vérifie pas l'adresse et ne passe pas outre le statut. */
    public function testMotDePasseProvisoire(): void
    {
        $this->creerCompte();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse().'/mot-de-passe-provisoire');
        $motDePasse = $this->lu('mot_de_passe_provisoire');
        self::assertIsString($motDePasse);
        self::assertNotNull($this->lu('compte.provisoire_expire_le'));
        $this->client->request('GET', $this->adresse());
        self::assertArrayNotHasKey('mot_de_passe_provisoire', $this->corps());

        $this->client->getCookieJar()->clear();
        $this->connecter(self::COMPTE, $motDePasse);
        self::assertResponseIsSuccessful();
        $this->placerStatut($this->fiche, 'FERME');
        $this->client->getCookieJar()->clear();
        $this->connecter(self::COMPTE, $motDePasse);
        self::assertSame('connexion.statut_etablissement', $this->corps()['cle']);
    }

    public function testSansCompte(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', $this->adresse());
        self::assertSame([true, null], [$this->lu('eligible'), $this->lu('compte')]);
        foreach ([['POST', '/mot-de-passe-provisoire'], ['POST', '/suspension'], ['DELETE', '/suspension'], ['DELETE', '']] as [$methode, $chemin]) {
            $this->envoyer($methode, $this->adresse().$chemin, ['motif' => 'Essai']);
            self::assertResponseStatusCodeSame(409);
        }
    }

    /** docs/14 §7 : un nouveau chef conseille une ré-vérification, sans rien bloquer. */
    public function testNouveauChef(): void
    {
        $agent = $this->agir(Role::Agent, 'DESG');
        $autre = $this->agir(Role::Responsable, 'DESG');
        $this->enregistrerChef('Sans Compte', '2025-01-06');
        self::assertSame([], $this->file());

        $this->creerCompte();
        $this->agir(Role::Responsable, 'DESG');
        $this->enregistrerChef('Ancien Chef', '2010-09-06');
        self::assertSame([], $this->file(), 'un chef passé ne change rien');
        $this->enregistrerChef('Nouveau Chef', '2026-09-07');
        self::assertCount(1, $this->file());

        self::getContainer()->get(SignalerChefHandler::class)(new SignalerChef((int) $this->fiche->getId(), (int) $autre->getId()));
        self::assertSame(['REVERIFICATION_CONSEILLEE'], $this->avis($agent));
        self::assertSame([], $this->avis($autre), "pas à l'auteur");
        $this->agirAuNomDe(self::COMPTE);
        self::assertResponseIsSuccessful();
    }

    private function enregistrerChef(string $nom, string $date): void
    {
        $this->envoyer('PUT', self::ADRESSE.'/'.$this->fiche->getId().'/chefs', ['chefs' => [['nom' => $nom, 'date_prise_fonction' => $date]]]);
        self::assertResponseIsSuccessful();
    }

    private function creerCompte(): Utilisateur
    {
        $compte = $this->creerUtilisateur(self::COMPTE, role: Role::Etablissement);
        $compte->lierEtablissement((int) $this->fiche->getId());
        $maintenant = new \DateTimeImmutable('2026-12-01');
        $compte->attendreActivation(ModeVerification::Auto, $maintenant, 'essai');
        $compte->activer($maintenant);
        $this->em()->flush();

        return $compte;
    }

    private function agirAuNomDe(string $email): void
    {
        $this->client->getCookieJar()->clear();
        $this->connecter($email);
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/compte';
    }

    /** @return list<string> */
    private function avis(Utilisateur $compte): array
    {
        return array_map(static fn (Notification $n): string => $n->getType(), $this->em()->getRepository(Notification::class)->findBy(['destinataire' => $compte->getId()]));
    }

    /** @return list<mixed> messages de ce module en attente */
    private function file(): array
    {
        return $this->em()->getConnection()->fetchFirstColumn("SELECT body FROM messenger_messages WHERE body LIKE '%CompteEtablissement%'");
    }

    /** @return array<string, int> nombre par résultat */
    private function tentatives(): array
    {
        $resultats = array_map(static fn (TentativeInscription $t): string => $t->getResultat()->value, $this->em()->getRepository(TentativeInscription::class)->findAll());
        $nombres = array_count_values($resultats);
        ksort($nombres);

        return $nombres;
    }
}
