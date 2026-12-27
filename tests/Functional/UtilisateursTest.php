<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Commun\Langue\Langue;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Tests\ApiTestCase;
use App\Tests\JeuDirections;
use App\Utilisateur\Entity\DemandeReinitialisation;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

/** US-020 : comptes et périmètres. */
final class UtilisateursTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuDirections;

    private const string ADRESSE = '/api/admin/utilisateurs';

    /** @return iterable<string, array{string, string}> */
    public static function operations(): iterable
    {
        yield 'liste' => ['GET', ''];
        yield 'choix' => ['GET', '/options'];
        yield 'fiche' => ['GET', '/1'];
        yield 'création' => ['POST', ''];
        yield 'modification' => ['PUT', '/1'];
        yield 'désactivation' => ['DELETE', '/1'];
        yield 'réactivation' => ['POST', '/1/reactivation'];
        yield 'suspension' => ['POST', '/1/suspension'];
        yield 'levée' => ['DELETE', '/1/suspension'];
        yield 'réinitialisation' => ['POST', '/1/reinitialisation'];
    }

    #[DataProvider('operations')]
    public function testRefuseSansDroit(string $methode, string $adresse): void
    {
        $this->envoyer($methode, self::ADRESSE.$adresse);
        self::assertResponseStatusCodeSame(401);

        $this->creerUtilisateur(role: Role::Agent);
        $this->connecter();
        $this->envoyer($methode, self::ADRESSE.$adresse);
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreerUnCompteAPlusieursPerimetres(): void
    {
        $admin = $this->administrer();
        $unite = new UniteOrganisationnelle('SERVICE', 'Service', 'Unit', $this->direction('DEN'));
        $this->em()->persist($unite);
        $this->em()->flush();

        $this->envoyer('POST', self::ADRESSE, $this->saisie([
            'prenom' => 'Marthe', 'telephone' => '+237 699 00 00 00', 'langue' => 'en', 'role' => 'RESPONSABLE', 'peut_deleguer' => true, 'unite' => $unite->getId(),
            'perimetres' => [$this->ligne('DESG', 'PRIVE'), $this->ligne('DEN', 'PUBLIC', 'NORMAL_TECHNIQUE'), ['global_lecture' => true]],
        ]));
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($this->corps()['courriel_envoye']);

        $compte = $this->relire('nouveau@minesec.test');
        self::assertSame(
            [['DESG', 'PRIVE', null, false], ['DEN', 'PUBLIC', 'NORMAL_TECHNIQUE', false], [null, null, null, true]],
            array_map(static fn ($p) => [$p->getDirection()?->getCode(), $p->getSecteur()?->value, $p->getBranche()?->getCode(), $p->estGlobalLecture()], $compte->getPerimetres()),
        );
        self::assertSame(['Mbarga', 'Marthe', Role::Responsable, Langue::Anglais, true, false], [$compte->getNom(), $compte->getPrenom(), $compte->getRole(), $compte->getLangue(), $compte->peutDeleguer(), $compte->peutGererReferentiels()]);
        self::assertSame('SERVICE', $compte->getUnite()?->getCode());
        self::assertSame($admin->getId(), $compte->getCreePar()?->getId());

        // Création du compte et de chaque ligne journalisées, sans le mot de passe.
        $journal = $this->em()->getRepository(JournalAudit::class)->findBy(['utilisateurId' => $admin->getId(), 'action' => ActionAudit::Creation]);
        self::assertCount(4, array_filter($journal, static fn (JournalAudit $e) => \in_array($e->getEntite(), ['utilisateur', 'perimetre_utilisateur'], true)));
        self::assertStringNotContainsString($compte->getPassword(), json_encode(array_map(static fn (JournalAudit $e) => $e->getApres(), $journal), \JSON_THROW_ON_ERROR));
    }

    public function testLInvitationSertAChoisirLePremierMotDePasse(): void
    {
        $horloge = self::mockTime();
        $this->administrer();
        $this->envoyer('POST', self::ADRESSE, $this->saisie(['langue' => 'en']));
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertSame('Your account on the MINESEC platform', $courriel->getSubject());
        self::assertSame('nouveau@minesec.test', $courriel->getTo()[0]->getAddress());
        $texte = (string) $courriel->getTextBody();
        self::assertStringContainsString('7 days', $texte);
        self::assertStringNotContainsString('courriel.', $texte);
        self::assertSame(1, preg_match('/#(\S+)/', $texte, $jeton));

        // Encore valable au bout de six jours, contrairement à un lien de réinitialisation.
        $horloge->sleep(6 * 86400);
        $this->client->getCookieJar()->clear();
        $this->envoyer('POST', '/api/mot-de-passe/reinitialisation', ['jeton' => $jeton[1], 'mot_de_passe' => self::MOT_DE_PASSE]);
        self::assertResponseStatusCodeSame(204);
        $this->connecter('nouveau@minesec.test');
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, mixed> $champs
     */
    #[DataProvider('saisiesRefusees')]
    public function testSaisieRefusee(array $champs, string $champ, string $cle): void
    {
        $this->administrer();
        $perimetres = $champs['perimetres'] ?? null;
        if (\is_array($perimetres)) {
            $champs['perimetres'] = array_map(fn (mixed $l) => \is_string($l) ? $this->ligne(...explode('/', $l)) : $l, $perimetres);
        }
        $this->envoyer('POST', self::ADRESSE, $this->saisie($champs));

        self::assertResponseStatusCodeSame(422);
        $violations = $this->corps()['violations'];
        self::assertIsArray($violations);
        self::assertContains([$champ, $cle], array_map(static fn (mixed $v) => \is_array($v) ? [$v['champ'], $v['cle']] : [], $violations));
        self::assertSame(1, $this->em()->getRepository(Utilisateur::class)->count());
        self::assertEmailCount(0);
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function saisiesRefusees(): iterable
    {
        yield 'super-administrateur' => [['role' => 'SUPER_ADMIN'], 'role', 'utilisateur.role_refuse'];
        yield 'compte établissement' => [['role' => 'ETABLISSEMENT'], 'role', 'utilisateur.role_refuse'];
        yield 'rôle inconnu' => [['role' => 'CHEF'], 'role', 'utilisateur.role_refuse'];
        yield 'adresse prise' => [['email' => 'AGENT@minesec.test'], 'email', 'utilisateur.email_refuse'];
        yield 'adresse invalide' => [['email' => 'nouveau'], 'email', 'email.invalide'];
        yield 'nom vide' => [['nom' => ' '], 'nom', 'referentiel.requis'];
        yield 'téléphone' => [['telephone' => 'abc'], 'telephone', 'utilisateur.telephone'];
        yield 'unité inconnue' => [['unite' => 999999], 'unite', 'referentiel.valeur_inconnue'];
        yield 'délégation par un agent' => [['peut_deleguer' => true], 'peut_deleguer', 'utilisateur.autorisation_responsable'];
        yield 'sans périmètre' => [['perimetres' => []], 'perimetres', 'utilisateur.perimetre_requis'];
        yield 'ligne vide' => [['perimetres' => [[]]], 'perimetres.0.direction', 'utilisateur.perimetre_direction'];
        yield 'ligne illisible' => [['perimetres' => [3]], 'perimetres.0.direction', 'utilisateur.perimetre_direction'];
        yield 'ligne en double' => [['perimetres' => ['DESG/PRIVE', 'DESG/PRIVE']], 'perimetres.1.direction', 'utilisateur.perimetre_double'];
        yield 'secteur inconnu' => [['perimetres' => ['DESG/MIXTE']], 'perimetres.0.secteur', 'referentiel.valeur_inconnue'];
        yield 'branche hors direction' => [['perimetres' => ['DESG//NORMAL_GENERAL']], 'perimetres.0.branche', 'utilisateur.branche_autre_direction'];
        yield 'global et secteur' => [['perimetres' => [['global_lecture' => true, 'secteur' => 'PUBLIC']]], 'perimetres.0.global_lecture', 'utilisateur.global_seul'];
    }

    public function testModifierGardeLesLignesInchangees(): void
    {
        $this->administrer();
        $compte = $this->delimiter($this->creerUtilisateur('cadre@minesec.test'), 'DESG/PRIVE', 'DEN');
        $gardee = $compte->getPerimetres()[0]->getId();

        $this->envoyer('PUT', self::ADRESSE.'/'.$compte->getId(), $this->saisie(['email' => 'cadre@minesec.test', 'role' => 'CONSULTATION', 'perimetres' => [$this->ligne('DESG', 'PRIVE'), ['global_lecture' => true]]]));
        self::assertResponseIsSuccessful();

        $compte = $this->relire('cadre@minesec.test');
        self::assertSame(Role::Consultation, $compte->getRole());
        self::assertCount(2, $compte->getPerimetres());
        self::assertSame($gardee, $compte->getPerimetres()[0]->getId());
        self::assertCount(1, $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'perimetre_utilisateur', 'action' => ActionAudit::Suppression]));
    }

    public function testChangerDAdresseAnnuleLesLiensEnvoyes(): void
    {
        $this->administrer();
        $this->envoyer('POST', self::ADRESSE, $this->saisie());
        $id = $this->corps()['id'];
        self::assertIsInt($id);
        self::assertSame(1, $this->em()->getRepository(DemandeReinitialisation::class)->count());

        $this->envoyer('PUT', self::ADRESSE."/$id", $this->saisie(['email' => 'autre@minesec.test']));
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->em()->getRepository(DemandeReinitialisation::class)->count());
    }

    public function testLAncienneAdresseEstPrevenue(): void
    {
        $this->administrer();
        $compte = $this->delimiter($this->creerUtilisateur('cadre@minesec.test'), 'DESG');
        $compte->enregistrerConnexion(new \DateTimeImmutable());
        $this->em()->flush();
        $adresse = self::ADRESSE.'/'.$compte->getId();

        $this->envoyer('PUT', $adresse, $this->saisie(['email' => 'CADRE@minesec.test', 'langue' => 'en']));
        self::assertResponseIsSuccessful();
        self::assertEmailCount(0);

        $this->envoyer('PUT', $adresse, $this->saisie(['email' => 'autre@minesec.test', 'langue' => 'en']));
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertEmailAddressContains($courriel, 'To', 'cadre@minesec.test');
        self::assertEmailSubjectContains($courriel, 'The address of your account has been changed');
        self::assertEmailTextBodyContains($courriel, 'can no longer be used to sign in');
        self::assertEmailTextBodyNotContains($courriel, 'autre@minesec.test');
        self::assertEmailHtmlBodyNotContains($courriel, 'autre@minesec.test');
    }

    public function testUnSuperAdministrateurNEstNiRetrogradeNiDelimite(): void
    {
        $admin = $this->administrer();
        $this->envoyer('PUT', self::ADRESSE.'/'.$admin->getId(), $this->saisie(['email' => $admin->getEmail(), 'role' => 'AGENT', 'perimetres' => []]));
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('PUT', self::ADRESSE.'/'.$admin->getId(), $this->saisie(['email' => $admin->getEmail(), 'role' => 'SUPER_ADMIN']));
        self::assertResponseStatusCodeSame(422);

        $this->envoyer('PUT', self::ADRESSE.'/'.$admin->getId(), $this->saisie(['email' => $admin->getEmail(), 'role' => 'SUPER_ADMIN', 'perimetres' => []]));
        self::assertResponseIsSuccessful();
        self::assertSame('Mbarga', $this->relire($admin->getEmail())->getNom());
    }

    public function testSuspendreCoupeLaSessionPuisRetablir(): void
    {
        $this->administrer();
        $id = $this->creerUtilisateur('cadre@minesec.test')->getId();
        $cookiesAdmin = $this->client->getCookieJar()->all();
        $this->client->getCookieJar()->clear();
        $this->connecter('cadre@minesec.test');
        $cookiesCadre = $this->client->getCookieJar()->all();

        $this->reprendre($cookiesAdmin);
        $this->envoyer('POST', self::ADRESSE."/$id/suspension", ['motif' => ' ']);
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('POST', self::ADRESSE."/$id/suspension", ['motif' => 'Congé']);
        self::assertResponseIsSuccessful();
        self::assertSame(['SUSPENDU', 'Congé'], [$this->corps()['etat'], $this->corps()['motif_suspension']]);
        $this->envoyer('POST', self::ADRESSE."/$id/reinitialisation");
        self::assertResponseStatusCodeSame(409);

        $this->reprendre($cookiesCadre);
        self::assertNull($this->session()['utilisateur']);
        $this->connecter('cadre@minesec.test');
        self::assertResponseStatusCodeSame(401);
        $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => 'cadre@minesec.test']);
        self::assertEmailCount(0);

        $this->reprendre($cookiesAdmin);
        $this->envoyer('DELETE', self::ADRESSE."/$id/suspension");
        self::assertSame(['ACTIF', null], [$this->corps()['etat'], $this->corps()['motif_suspension']]);
        $this->connecter('cadre@minesec.test');
        self::assertResponseIsSuccessful();
    }

    public function testDesactiverNEffacePasLeCompte(): void
    {
        $this->administrer();
        $id = $this->creerUtilisateur('cadre@minesec.test')->getId();
        $this->envoyer('DELETE', self::ADRESSE."/$id");
        self::assertSame('DESACTIVE', $this->corps()['etat']);
        $this->envoyer('DELETE', self::ADRESSE."/$id");
        self::assertResponseStatusCodeSame(409);
        $this->envoyer('POST', self::ADRESSE."/$id/reactivation");
        self::assertSame('ACTIF', $this->corps()['etat']);
    }

    public function testReinitialiserRemplaceLeMotDePasseEtEnvoieUnLien(): void
    {
        $this->administrer();
        $compte = $this->creerUtilisateur('cadre@minesec.test');
        $ancien = $compte->getPassword();
        // Deux demandes rapprochées partent toutes les deux : le délai ne vaut que pour l'utilisateur.
        foreach ([1, 2] as $essai) {
            $this->envoyer('POST', self::ADRESSE.'/'.$compte->getId().'/reinitialisation');
            self::assertTrue($this->corps()['courriel_envoye'], "Essai $essai");
        }
        self::assertNotSame($ancien, $this->relire('cadre@minesec.test')->getPassword());
        self::assertSame(1, $this->em()->getRepository(DemandeReinitialisation::class)->count());
    }

    #[TestWith(['POST', '/suspension'])]
    #[TestWith(['DELETE', ''])]
    #[TestWith(['POST', '/reinitialisation'])]
    public function testPersonneNAgitSurSonPropreCompte(string $methode, string $action): void
    {
        $admin = $this->administrer();
        $this->envoyer($methode, self::ADRESSE.'/'.$admin->getId().$action, ['motif' => 'Essai']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('utilisateur.soi_meme', $this->corps()['cle']);
    }

    public function testRechercheEtFiltres(): void
    {
        $this->administrer();
        $this->delimiter($this->creerUtilisateur('a@minesec.test', role: Role::Directeur), 'DESG');
        $b = $this->delimiter($this->creerUtilisateur('b@minesec.test'), 'DEN', 'DESG/PRIVE');
        $b->definirIdentite('Mbarga', 'Marthe', null);
        $b->suspendre('Essai');
        $this->em()->flush();

        foreach ([
            'recherche=marthe%20mbar' => ['b@minesec.test'],
            'recherche=%25' => [],
            'role=DIRECTEUR' => ['a@minesec.test'],
            'direction='.$this->directions['DEN']->getId() => ['b@minesec.test'],
            'direction='.$this->directions['DESG']->getId() => ['a@minesec.test', 'b@minesec.test'],
            'etat=SUSPENDU' => ['b@minesec.test'],
            'etat=DESACTIVE' => [],
        ] as $filtre => $attendus) {
            $this->client->request('GET', self::ADRESSE."?$filtre");
            self::assertResponseIsSuccessful();
            $comptes = $this->corps()['utilisateurs'];
            self::assertIsArray($comptes);
            self::assertSame($attendus, array_column($comptes, 'email'), $filtre);
        }

        $this->client->request('GET', self::ADRESSE.'/options');
        $options = $this->corps();
        self::assertSame(['DIRECTEUR', 'RESPONSABLE', 'AGENT', 'CONSULTATION'], $options['roles']);
        self::assertIsArray($options['branches']);
        self::assertSame(array_fill(0, 2, $this->directions['DEN']->getId()), array_column($options['branches'], 'direction'));
    }

    /** Ni périmètres, ni comptes liés, ni mot de passe haché dans la session. */
    public function testLaSessionNeRetientQueLIdentifiant(): void
    {
        $this->creerDirections();
        $compte = $this->creerUtilisateur('auteur@minesec.test');
        $cree = $this->delimiter($this->creerUtilisateur(), 'DESG');
        $cree->setCreePar($compte);

        $contenu = serialize($cree);
        self::assertStringNotContainsString('auteur@', $contenu);
        self::assertStringNotContainsString('Perimetre', $contenu);
        self::assertStringNotContainsString($cree->getPassword(), $contenu);
        $relu = unserialize($contenu);
        self::assertInstanceOf(Utilisateur::class, $relu);
        self::assertTrue($relu->isEqualTo($cree));
        $cree->suspendre('Essai');
        self::assertFalse($relu->isEqualTo($cree));
    }

    #[TestWith(["role = 'ETABLISSEMENT'", 'chk_utilisateur_etablissement'])]
    #[TestWith(['etablissement_id = 4', 'chk_utilisateur_etablissement'])]
    public function testLaBaseLieLeRoleEtablissementAUnEtablissement(string $changement, string $contrainte): void
    {
        $this->creerUtilisateur();
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage($contrainte);
        $this->em()->getConnection()->executeStatement("UPDATE utilisateur SET $changement");
    }

    public function testUnSeulCompteParEtablissement(): void
    {
        $premier = $this->creerUtilisateur('un@minesec.test', role: Role::Etablissement);
        $second = $this->creerUtilisateur('deux@minesec.test', role: Role::Etablissement);
        $this->expectException(DriverException::class);
        $second->lierEtablissement((int) $premier->getEtablissementId());
        $this->em()->flush();
    }

    public function testUniteOrganisationnelleCoherente(): void
    {
        $this->administrer();
        $creer = fn (string $code, string $direction, ?int $parent): array => [
            'code' => $code, 'libelle_fr' => $code, 'libelle_en' => $code, 'champs' => ['direction' => $this->directions[$direction]->getId(), 'parent' => $parent, 'sigle' => $code, 'secteur' => null],
        ];
        $adresse = '/api/admin/referentiels/unite_organisationnelle/elements';
        $this->envoyer('POST', $adresse, $creer('A', 'DESG', null));
        self::assertResponseStatusCodeSame(201);
        $a = $this->corps()['id'];
        self::assertIsInt($a);
        $this->envoyer('POST', $adresse, $creer('B', 'DESG', $a));
        $b = $this->corps()['id'];
        self::assertIsInt($b);

        $this->envoyer('POST', $adresse, $creer('C', 'DEN', $a));
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('PUT', "$adresse/$a", $creer('A', 'DESG', $b));
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('PUT', "$adresse/$a", $creer('A', 'DEN', null));
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('PUT', "$adresse/$a", $creer('A', 'DESG', null));
        self::assertResponseIsSuccessful();
    }

    private function administrer(): Utilisateur
    {
        $this->creerDirections();
        $admin = $this->creerUtilisateur(role: Role::SuperAdmin);
        $this->connecter();
        self::assertResponseIsSuccessful();

        return $admin;
    }

    /** @param array<\Symfony\Component\BrowserKit\Cookie> $cookies */
    private function reprendre(array $cookies): void
    {
        $this->client->getCookieJar()->clear();
        foreach ($cookies as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
    }

    /**
     * @param array<string, mixed> $champs
     *
     * @return array<string, mixed>
     */
    private function saisie(array $champs = []): array
    {
        return [...['email' => 'nouveau@minesec.test', 'nom' => 'Mbarga', 'role' => 'AGENT', 'perimetres' => [$this->ligne('DESG')]], ...$champs];
    }

    /** @return array<string, mixed> */
    private function ligne(string $direction, string $secteur = '', string $branche = ''): array
    {
        return [
            'direction' => $this->directions[$direction]->getId(),
            'secteur' => '' === $secteur ? null : $secteur,
            'branche' => '' === $branche ? null : $this->branches[$branche]->getId(),
        ];
    }
}
