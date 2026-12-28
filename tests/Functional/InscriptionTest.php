<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Commun\Langue\Langue;
use App\CompteEtablissement\Dto\SaisieIdentification;
use App\CompteEtablissement\Entity\CodeVerification;
use App\CompteEtablissement\Entity\TentativeInscription;
use App\CompteEtablissement\Identification;
use App\CompteEtablissement\Message\InviterEtablissement;
use App\CompteEtablissement\Message\InviterEtablissementHandler;
use App\CompteEtablissement\ModeVerification;
use App\CompteEtablissement\ResultatTentative;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuInscriptions;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/** US-066 : RG-120 à RG-124, docs/14 §2, §3 et §11. */
final class InscriptionTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuInscriptions;

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->em()->persist(new StatutEtablissement('FERME', 'Fermé', 'Closed'));
        $this->fiche = $this->creerEligible();
    }

    /** CA : public et privé suivent le même parcours, sans rien demander du fondateur. */
    #[TestWith(['GENERAL/PUBLIC'])]
    #[TestWith(['GENERAL/PRIVE_LAIC'])]
    public function testParcoursComplet(string $genre): void
    {
        $fiche = 'GENERAL/PUBLIC' === $genre ? $this->fiche : $this->creerEligible($genre, '2FA2GSFJP00022026', 'Collège La Réussite');
        $this->client->request('GET', self::INSCRIPTION);
        self::assertSame(['etape' => 'identification', 'contact' => null, 'reference_requise' => true, 'code_requis' => true, 'demande_manuelle' => true], array_diff_key($this->corps(), ['defi' => null]));

        $this->identifier('GENERAL/PUBLIC' === $genre ? [] : ['matricule' => ' 2fa2 gsfjp00022026', 'nom' => 'COLLEGE LA REUSITE']);
        self::assertResponseIsSuccessful();
        self::assertSame(['code', 'm***@exemple.cm'], [$this->lu('etape'), $this->lu('contact')]);
        self::assertStringNotContainsString(self::CONTACT, (string) $this->client->getResponse()->getContent());
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail(), 'To', self::CONTACT);
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => implode(' ', str_split($this->codeRecu(), 3))]);
        self::assertSame(['compte', null], [$this->lu('etape'), $this->lu('contact')]);

        $this->demanderCompte(['langue' => 'en']);
        self::assertResponseStatusCodeSame(202);
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail(), 'To', self::TITULAIRE);
        self::assertStringContainsString('72 hours', (string) (self::getMailerMessage() instanceof Email ? self::getMailerMessage()->getTextBody() : ''));
        $jeton = $this->jetonRecu('/inscription/confirmer');
        $this->connecter(self::TITULAIRE);
        self::assertSame('connexion.refusee', $this->corps()['cle']);

        $this->envoyer('POST', self::INSCRIPTION.'/confirmation', ['jeton' => $jeton]);
        self::assertResponseStatusCodeSame(204);
        $this->envoyer('POST', self::INSCRIPTION.'/confirmation', ['jeton' => $jeton]);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);
        $this->connecter(self::TITULAIRE);
        self::assertResponseIsSuccessful();
        self::assertSame($fiche->getId(), $this->lu('utilisateur.etablissement'));
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertResponseIsSuccessful();

        $compte = $this->relire(self::TITULAIRE);
        self::assertSame([Role::Etablissement, ModeVerification::Auto, 'Essai', 'Jeanne', '699 00 11 22', Langue::Anglais, '2026-12-provisoire'],
            [$compte->getRole(), $compte->getIdentiteVerifieeMode(), $compte->getNom(), $compte->getPrenom(), $compte->getTelephone(), $compte->getLangue(), $compte->getConditionsVersion()]);
        self::assertNotNull($compte->getIdentiteVerifieeLe());
        self::assertNotNull($compte->getConditionsAccepteesLe());
        self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'utilisateur', 'entiteId' => (string) $compte->getId(), 'action' => ActionAudit::Creation]));
    }

    /** CA : chaque erreur donne exactement la même réponse, et aucun courriel. */
    public function testMemeMessagePourTouteErreur(): void
    {
        $essais = [];
        foreach ([['matricule' => '2FA1GSFJP99992026'], ['nom' => 'Lycée de Bafia'], ['chef' => 'Paul Autre'], ['reference' => 'N° 3'], ['reference' => '']] as $changements) {
            $essais[] = $this->echouer($changements);
        }
        foreach (['NON_FONCTIONNEL', 'FERME', 'CLANDESTIN'] as $statut) {
            $this->placerStatut($this->fiche, $statut);
            $essais[] = $this->echouer([]);
        }
        $this->placerStatut($this->fiche, 'OUVERT_FONCTIONNEL');
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET statut_dossier = 'A_VALIDER'");
        $essais[] = $this->echouer([]);
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET statut_dossier = 'VALIDE'");
        $this->em()->getConnection()->executeStatement('DELETE FROM chef_etablissement');
        $essais[] = $this->echouer([]);

        self::assertCount(1, array_unique(array_column($essais, 0)));
        self::assertStringContainsString('inscription.refusee', $essais[0][0]);
        self::assertSame([
            'ECHEC_IDENTIFICATION matricule,nom,chef,reference', 'ECHEC_IDENTIFICATION nom', 'ECHEC_IDENTIFICATION chef', 'ECHEC_IDENTIFICATION reference', 'ECHEC_IDENTIFICATION reference',
            'INELIGIBLE ineligible', 'INELIGIBLE ineligible', 'INELIGIBLE ineligible', 'INELIGIBLE ineligible', 'ECHEC_IDENTIFICATION chef',
        ], array_column($essais, 1));
    }

    /** RG-124 : un matricule inconnu coûte autant de requêtes qu'un matricule connu. */
    public function testMemesRequetesPourUnMatriculeInconnu(): void
    {
        $nombres = [];
        foreach (['2FA1GSFJP00012026', '2FA1GSFJP99992026', ''] as $matricule) {
            $this->em()->clear();
            $saisie = new SaisieIdentification($matricule);
            $avant = $this->lectures();
            $concordance = self::getContainer()->get(Identification::class)->comparer($saisie);
            $nombres[] = $this->lectures() - $avant;
            self::assertSame('2FA1GSFJP00012026' === $matricule, null !== $concordance->etablissement);
        }
        self::assertGreaterThan(0, $nombres[0]);
        self::assertSame([$nombres[0], $nombres[0]], [$nombres[1], $nombres[2]]);
    }

    private function lectures(): int
    {
        $ligne = $this->em()->getConnection()->fetchNumeric("SHOW SESSION STATUS LIKE 'Com_select'") ?: self::fail('Compteur absent.');

        return is_numeric($ligne[1]) ? (int) $ligne[1] : self::fail('Compteur illisible.');
    }

    /** Conservation : journal 5 ans, codes 30 jours après leur expiration. */
    public function testPurgeDuJournalEtDesCodes(): void
    {
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach (['-5 years -1 day', '-5 years +1 day', 'now'] as $rang => $date) {
            $this->em()->persist(new TentativeInscription("M$rang", '192.0.2.1', ResultatTentative::Ok, null, $maintenant->modify($date)));
        }
        foreach (['-31 days', '-29 days', '+15 minutes'] as $rang => $date) {
            $this->em()->persist(new CodeVerification($this->fiche, "c$rang", str_repeat('0', 64), $maintenant->modify($date), $maintenant));
        }
        $this->em()->flush();
        \assert(null !== self::$kernel);
        $commande = new CommandTester((new Application(self::$kernel))->find('app:donnees:purger'));
        $commande->execute([]);
        $commande->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression('/rejetées : 0.*inscriptions : 1.*codes : 1/s', $commande->getDisplay());
        $connexion = $this->em()->getConnection();
        self::assertSame(['M1', 'M2'], $connexion->fetchFirstColumn('SELECT matricule_saisi FROM tentative_inscription ORDER BY id'));
        self::assertSame(['c1', 'c2'], $connexion->fetchFirstColumn('SELECT destinataire_masque FROM code_verification_inscription ORDER BY id'));
    }

    /**
     * @param array<string, string> $changements
     *
     * @return array{string, string} réponse, et cause au journal
     */
    private function echouer(array $changements): array
    {
        $this->identifier($changements);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        $tentative = $this->em()->getRepository(TentativeInscription::class)->findBy([], ['id' => 'DESC'], 1)[0];
        // Un seul échec à la fois : le blocage a ses propres essais (GestionCompteTest).
        $this->em()->getConnection()->executeStatement('DELETE FROM tentative_inscription');

        return [(string) $this->client->getResponse()->getContent(), $tentative->getResultat()->value.' '.$tentative->getCause()];
    }

    /** RG-120 : un seul compte par établissement, avec la même réponse que pour une erreur. */
    public function testUnSeulCompte(): void
    {
        $this->atteindreLeCompte();
        $this->agirPourEtablissement($this->fiche);
        $this->client->getCookieJar()->clear();
        $this->identifier();
        self::assertSame('inscription.refusee', $this->corps()['cle']);
    }

    /** Le compte créé entre l'étape 2 et l'étape 3 par quelqu'un d'autre l'emporte. */
    public function testCompteCreePendantLeParcours(): void
    {
        $this->atteindreLeCompte();
        $compte = $this->creerUtilisateur('autre@exemple.cm', role: Role::Etablissement);
        $compte->lierEtablissement((int) $this->fiche->getId());
        $this->em()->flush();
        $this->demanderCompte();
        self::assertSame('inscription.refusee', $this->corps()['cle']);
        self::assertSame(1, $this->em()->getRepository(Utilisateur::class)->count(['etablissementId' => $this->fiche->getId()]));
    }

    /** Le serveur garde l'avancement : aucune étape ne se saute. */
    public function testEtapesDansLOrdre(): void
    {
        $this->demanderCompte();
        self::assertSame('inscription.expiree', $this->corps()['cle']);
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => '123456']);
        self::assertSame('inscription.expiree', $this->corps()['cle']);
        $this->identifier();
        $this->demanderCompte();
        self::assertResponseStatusCodeSame(409);
        self::assertNull($this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => self::TITULAIRE]));
    }

    public function testCodeEssaisEtRenvoi(): void
    {
        $this->identifier();
        $premier = $this->codeRecu();
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => 'abc']);
        $this->verifierRefus(['code' => 'inscription.code_format']);
        $faux = '000000' === $premier ? '000001' : '000000';
        for ($i = 1; $i <= 5; ++$i) {
            $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $faux]);
            self::assertSame('inscription.code_refuse', $this->corps()['cle']);
        }
        // Cinq essais : même le bon code ne sert plus.
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $premier]);
        self::assertSame('inscription.code_refuse', $this->corps()['cle']);
        self::assertSame(6, $this->em()->getRepository(TentativeInscription::class)->count(['resultat' => 'ECHEC_CODE']));

        $this->envoyer('POST', self::INSCRIPTION.'/code/envoi');
        $second = $this->codeRecu();
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $second]);
        self::assertSame('compte', $this->lu('etape'));
        self::assertNotContains($second, $this->em()->getConnection()->fetchFirstColumn('SELECT code_hash FROM code_verification_inscription'));

        // Six envois par heure, puis plus rien.
        for ($i = 3; $i <= 6; ++$i) {
            $this->identifier();
            self::assertResponseIsSuccessful();
        }
        $this->identifier();
        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
    }

    public function testCodeExpire(): void
    {
        $horloge = self::mockTime();
        $this->identifier();
        $code = $this->codeRecu();
        $horloge->sleep(15 * 60);
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $code]);
        self::assertSame('inscription.code_refuse', $this->corps()['cle']);
        $horloge->sleep(46 * 60);
        $this->client->request('GET', self::INSCRIPTION);
        self::assertSame('identification', $this->lu('etape'));
    }

    public function testSansContact(): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET email = NULL');
        $this->identifier();
        self::assertSame('inscription.sans_contact', $this->corps()['cle']);
        // À défaut de l'établissement, l'adresse du chef.
        $this->em()->getConnection()->executeStatement("UPDATE chef_etablissement SET email = 'chef@exemple.cm'");
        $this->identifier();
        self::assertSame('c***@exemple.cm', $this->lu('contact'));
    }

    /** L'adresse d'un autre compte : même réponse, et un courriel qui l'explique à son titulaire. */
    public function testAdresseDejaUtilisee(): void
    {
        $this->creerUtilisateur(self::TITULAIRE);
        $this->atteindreLeCompte();
        $this->demanderCompte();
        self::assertResponseStatusCodeSame(202);
        self::assertSame(['etape' => 'confirmation'], $this->corps());
        self::assertEmailSubjectContains(self::getMailerMessage() ?? self::fail(), 'Cette adresse a déjà un compte');
        self::assertSame(Role::Agent, $this->relire(self::TITULAIRE)->getRole());
        // La personne corrige son adresse sans tout recommencer.
        $this->demanderCompte(['email' => 'autre@exemple.cm']);
        self::assertResponseStatusCodeSame(202);
        self::assertSame(Role::Etablissement, $this->relire('autre@exemple.cm')->getRole());
    }

    /** Une inscription jamais confirmée ne bloque ni l'établissement ni l'adresse. */
    public function testInscriptionNonConfirmee(): void
    {
        $this->atteindreLeCompte();
        $this->demanderCompte();
        $premier = $this->jetonRecu('/inscription/confirmer');
        $id = $this->relire(self::TITULAIRE)->getId();
        $this->demanderCompte(['email' => 'nouvelle@exemple.cm']);
        self::assertSame($id, $this->relire('nouvelle@exemple.cm')->getId());
        $this->envoyer('POST', self::INSCRIPTION.'/confirmation', ['jeton' => $premier]);
        self::assertSame('mot_de_passe.lien_invalide', $this->corps()['cle']);

        $this->creerEligible('GENERAL/PRIVE_LAIC', '2FA2GSFJP00022026', 'Collège La Réussite');
        $this->identifier(['matricule' => '2FA2GSFJP00022026', 'nom' => 'Collège La Réussite']);
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $this->codeRecu()]);
        $this->demanderCompte(['email' => 'nouvelle@exemple.cm']);
        self::assertResponseStatusCodeSame(202);
        self::assertNotSame($id, $this->relire('nouvelle@exemple.cm')->getId());
    }

    /** L'éligibilité est revérifiée au dernier moment, comme à la création. */
    public function testStatutPerduAvantLaFin(): void
    {
        $this->atteindreLeCompte();
        $this->demanderCompte();
        $jeton = $this->jetonRecu('/inscription/confirmer');
        $this->placerStatut($this->fiche, 'FERME');
        $this->envoyer('POST', self::INSCRIPTION.'/confirmation', ['jeton' => $jeton]);
        self::assertSame('connexion.statut_etablissement', $this->corps()['cle']);
        $this->demanderCompte();
        self::assertSame('inscription.refusee', $this->corps()['cle']);
    }

    public function testSaisieDuCompte(): void
    {
        $this->atteindreLeCompte();
        $this->demanderCompte(['nom' => ' ', 'email' => 'x', 'telephone' => 'abc', 'mot_de_passe' => 'court', 'conditions' => false]);
        $this->verifierRefus(['nom' => 'referentiel.requis', 'email' => 'email.invalide', 'telephone' => 'utilisateur.telephone', 'mot_de_passe' => 'mot_de_passe.trop_court', 'conditions' => 'inscription.conditions_requises']);
    }

    /** docs/07 §5 : invitation au contact du dossier, dans la langue de l'enseignement ; rien si le compte existe. */
    public function testInvitationACreerLeCompte(): void
    {
        $inviter = self::getContainer()->get(InviterEtablissementHandler::class);
        $message = new InviterEtablissement((int) $this->fiche->getId());
        $inviter($message);
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertEmailAddressContains($courriel, 'To', self::CONTACT);
        self::assertStringContainsString(self::MATRICULE, (string) $courriel->getTextBody());
        self::assertStringContainsString('https://sysgesc.test/inscription', (string) $courriel->getTextBody());

        $this->fiche->sousSysteme = $this->element(SousSysteme::class, 'ANGLOPHONE');
        $this->em()->flush();
        $inviter($message);
        self::assertEmailCount(2);
        self::assertEmailSubjectContains(self::getMailerMessages()[1], 'Your school is registered');

        $compte = $this->creerUtilisateur('autre@exemple.cm', role: Role::Etablissement);
        $compte->lierEtablissement((int) $this->fiche->getId());
        $this->em()->flush();
        $inviter($message);
        self::assertEmailCount(2);
    }
}
