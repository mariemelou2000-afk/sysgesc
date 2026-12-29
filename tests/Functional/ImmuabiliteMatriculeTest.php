<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\SousSysteme;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;

/** US-042 : le matricule ne change plus, sauf correction exceptionnelle (docs/06 §5, docs/12 du 27/12/2026). */
final class ImmuabiliteMatriculeTest extends ApiTestCase
{
    use JeuMatricules;

    private const string MATRICULE = '2FA1GSFJP14526126';

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
        $this->fiche = $this->immatriculer();
    }

    /** CA : un UPDATE direct échoue, y compris sur une seule lettre, un espace ou une composante. */
    #[TestWith(["UPDATE etablissement SET matricule = 'AUTRE'", 'immuable'])]
    #[TestWith(['UPDATE etablissement SET matricule = LOWER(matricule)', 'immuable'])]
    #[TestWith(["UPDATE etablissement SET matricule = CONCAT(matricule, ' ')", 'immuable'])]
    #[TestWith(['UPDATE etablissement SET matricule = NULL', 'immuable'])]
    #[TestWith(['UPDATE etablissement SET numero_ordre = 1', 'immuable'])]
    #[TestWith(['UPDATE etablissement SET annee_ouverture_matricule = 1999', 'immuable'])]
    #[TestWith(["UPDATE etablissement SET matricule_instantane = '{}'", 'immuable'])]
    #[TestWith(['UPDATE etablissement SET codification_version_id = NULL', 'immuable'])]
    #[TestWith(['DELETE FROM etablissement', 'ne peut pas être supprimé'])]
    public function testLaBaseRefuse(string $sql, string $message): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage($message);
        $this->em()->getConnection()->executeStatement($sql.' WHERE matricule IS NOT NULL');
    }

    /** CA : aucun champ lié n'est modifiable par l'API ; la fiche, elle, change sans toucher au matricule. */
    public function testLApiNEcritAucunChampLie(): void
    {
        $avant = $this->composantes();
        $this->agir(Role::SuperAdmin);
        $lies = ['matricule' => 'AUTRE', 'numero_ordre' => 1, 'annee_ouverture_matricule' => 1999, 'matricule_instantane' => [], 'codification_version_id' => null, 'numero_rn' => '1', 'date_rn' => '2020-01-01'];
        $this->client->request('GET', $this->adresse());
        $profil = ['sous_systeme' => $this->lu('profil.sous_systeme.id'), 'cycle' => $this->lu('profil.cycle.id'), 'mode_fonctionnement' => $this->lu('profil.mode_fonctionnement.id'), 'regime' => $this->lu('profil.regime.id'), 'superficie_m2' => 500];
        $identite = ['nom' => 'Lycée Renommé', 'type_enseignement' => $this->lu('type_enseignement.id'), 'ordre' => $this->lu('ordre.id'), 'natures' => []];
        foreach (['profil' => $profil, 'identite' => $identite, 'contacts' => ['telephone' => '600000001'], 'localisation' => ['arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_2')]] as $rubrique => $saisie) {
            $this->envoyer('PUT', $this->adresse("/$rubrique"), [...$saisie, ...$lies]);
            self::assertResponseIsSuccessful($rubrique.$this->client->getResponse()->getContent());
        }
        self::assertSame(['Lycée Renommé', self::MATRICULE], [$this->lu('nom'), $this->lu('matricule')]);
        self::assertSame($avant, $this->composantes());
    }

    /** US-060, CA : après validation, un changement de mode, de cycles, de régime ou de sous-système n'altère pas le matricule. */
    public function testLeProfilChangeSansLeMatricule(): void
    {
        $avant = $this->composantes();
        foreach ([new ModeFonctionnement('SOIR', 'Cours du soir', 'Evening school', 'N'), new Cycle('DEUX_CYCLES', 'Deux cycles', 'Both cycles', '11'), new Regime('INTERNAT', 'Internat', 'Boarding')] as $element) {
            $this->em()->persist($element);
        }
        $this->em()->flush();
        $profil = ['sous_systeme' => $this->idDe(SousSysteme::class, 'ANGLOPHONE'), 'cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES'), 'mode_fonctionnement' => $this->idDe(ModeFonctionnement::class, 'SOIR'), 'regime' => $this->idDe(Regime::class, 'INTERNAT')];

        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', $this->adresse('/profil'), $profil);
        self::assertResponseStatusCodeSame(403);

        $this->agir(Role::Responsable, 'DESG/PUBLIC');
        $this->envoyer('PUT', $this->adresse('/profil'), $profil);
        self::assertResponseIsSuccessful();
        self::assertSame(['ANGLOPHONE', 'DEUX_CYCLES', 'SOIR', 'INTERNAT', self::MATRICULE], [
            $this->lu('profil.sous_systeme.code'), $this->lu('profil.cycle.code'), $this->lu('profil.mode_fonctionnement.code'), $this->lu('profil.regime.code'), $this->lu('matricule'),
        ]);
        self::assertSame($avant, $this->composantes());
    }

    /** CA : la correction exige la permission… */
    #[TestWith(['GET'])]
    #[TestWith(['POST'])]
    public function testCorrectionReserveeAuSuperAdministrateur(string $methode): void
    {
        $saisie = ['matricule' => 'X', 'motif' => 'Essai'];
        $this->envoyer($methode, $this->adresse('/matricule'), $saisie);
        self::assertResponseStatusCodeSame(401);
        foreach ([Role::Directeur, Role::Agent] as $role) {
            $this->agir($role, 'DESG');
            $this->client->request('GET', $this->adresse());
            self::assertFalse($this->lu('droits.matricule_corriger'));
            $this->envoyer($methode, $this->adresse('/matricule'), $saisie);
            self::assertResponseStatusCodeSame(403);
        }
        $this->agir(Role::Directeur, 'DESTP');
        $this->envoyer($methode, $this->adresse('/matricule'), $saisie);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(self::MATRICULE, $this->composantes()['matricule']);
    }

    /** … et un motif, et conserve l'historique. Le numéro d'ordre reste le même. */
    public function testCorrectionApresCorrectionDeLaFiche(): void
    {
        $admin = $this->agir(Role::SuperAdmin);
        $this->deplacer();
        $this->client->request('GET', $this->adresse());
        self::assertTrue($this->lu('droits.matricule_corriger'));

        $this->client->request('GET', $this->adresse('/matricule'));
        self::assertSame(self::MATRICULE, $this->lu('propose'), 'rien ne change sans être désigné');
        self::assertSame(['bloc' => 'localisation', 'actuel' => '2FA', 'fiche' => '2FB', 'corrige' => false, 'etendu' => false], $this->lu('blocs.0'));
        $this->client->request('GET', $this->adresse('/matricule?blocs[]=localisation'));
        self::assertSame([self::MATRICULE, '2FB1GSFJP14526126', 2026, []], [$this->lu('matricule'), $this->lu('propose'), $this->lu('annee'), $this->lu('historique')]);

        $this->client->request('GET', $this->adresse('/matricule?annee=1999&blocs[]=localisation'));
        $propose = $this->lu('propose');
        self::assertSame('2FB1GSFJP14526099', $propose);

        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => $propose, 'annee' => 1999, 'motif' => '  ']);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        self::assertSame(self::MATRICULE, $this->composantes()['matricule']);

        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => $propose, 'annee' => 1999, 'motif' => ' Mauvais arrondissement ', 'blocs' => ['localisation']]);
        self::assertResponseIsSuccessful();
        self::assertSame($propose, $this->lu('matricule'));
        $apres = $this->composantes();
        self::assertSame([$propose, '4526', '1999'], [$apres['matricule'], $apres['numero_ordre'], $apres['annee_ouverture_matricule']]);
        self::assertStringContainsString('YAOUNDE_2', (string) $apres['matricule_instantane']);
        self::assertSame('4526', $this->em()->getConnection()->fetchOne('SELECT CAST(derniere_valeur AS CHAR) FROM sequence_matricule'));

        $this->client->request('GET', $this->adresse('/matricule'));
        self::assertSame([[self::MATRICULE], [$propose], ['Mauvais arrondissement'], [$admin->getEmail()]], array_map(fn (string $cle): array => $this->colonne('historique', $cle), ['ancien', 'nouveau', 'motif', 'auteur']));
        $audit = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'etablissement', 'action' => ActionAudit::Modification], ['id' => 'DESC']);
        self::assertSame([self::MATRICULE, $propose, $admin->getId()], [$audit?->getAvant()['matricule'] ?? null, $audit?->getApres()['matricule'] ?? null, $audit?->getUtilisateurId()]);
    }

    /** RG-10 : une évolution normale (cycles) n'entre pas dans le matricule parce qu'on corrige autre chose. */
    public function testSeulLeBlocFauxEstRecalcule(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->deplacer();
        $base = $this->em()->getConnection();
        $this->em()->persist(new Cycle('DEUX_CYCLES', 'Deux cycles', 'Both cycles', '11'));
        $this->em()->flush();
        $base->executeStatement("UPDATE etablissement SET cycle_id = (SELECT id FROM cycle WHERE code = 'DEUX_CYCLES')");
        // Le code de l'ordre change aussi : les matricules attribués gardent l'ancien (RG-11).
        $base->executeStatement("UPDATE ordre SET code_matricule = '9' WHERE code = 'PUBLIC'");

        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => '2FB1GSFJP14526126', 'motif' => 'Erreur', 'blocs' => ['localisation']]);
        self::assertResponseIsSuccessful();
        $instantane = json_decode((string) $this->composantes()['matricule_instantane'], true);
        self::assertIsArray($instantane);
        self::assertSame(['YAOUNDE_2', 'PREMIER_CYCLE', 'PUBLIC'], array_map(static fn (string $cle): mixed => \is_array($instantane[$cle]) ? $instantane[$cle]['code'] : null, ['arrondissement', 'cycles', 'ordre']));
    }

    /** Établissement importé sans arrêtés ni fondateur : seul le bloc corrigé doit être renseigné. */
    public function testCorrectionDUnDossierIncomplet(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->deplacer();
        $base = $this->em()->getConnection();
        $base->executeStatement('DELETE FROM acte');
        $base->executeStatement('DELETE FROM fondateur');
        $base->executeStatement('UPDATE etablissement SET cycle_id = NULL');

        $this->client->request('GET', $this->adresse('/matricule?blocs[]=localisation&blocs[]=cycles'));
        self::assertSame([409, 'matricule.bloc_sans_code'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        self::assertStringContainsString('« Cycles »', (string) json_encode($this->lu('message'), \JSON_UNESCAPED_UNICODE));
        $this->client->request('GET', $this->adresse('/matricule?blocs[]=numero_ordre'));
        self::assertResponseStatusCodeSame(404, 'le numéro d’ordre ne se corrige pas');
        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => 'X', 'motif' => 'Essai', 'blocs' => ['numero_ordre']]);
        self::assertResponseStatusCodeSame(422);

        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => '2FB1GSFJP14526126', 'motif' => 'Erreur', 'blocs' => ['localisation']]);
        self::assertResponseIsSuccessful();
        self::assertSame('2FB1GSFJP14526126', $this->lu('matricule'));
    }

    /** Une correction inscrite ne sert qu'une fois : revenir en arrière en demande une autre. */
    public function testUneCorrectionNOuvrePasLaPorteAuxSuivantes(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->deplacer();
        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => '2FB1GSFJP14526126', 'motif' => 'Erreur', 'blocs' => ['localisation']]);
        self::assertResponseIsSuccessful();
        $base = $this->em()->getConnection();
        foreach ([
            "UPDATE etablissement SET matricule = '".self::MATRICULE."' WHERE matricule IS NOT NULL",
            "UPDATE etablissement SET matricule_instantane = '{}' WHERE matricule IS NOT NULL",
            "UPDATE matricule_historique SET motif = ''", 'DELETE FROM matricule_historique',
        ] as $sql) {
            try {
                $base->executeStatement($sql);
                self::fail("Accepté : $sql");
            } catch (DriverException $refus) {
                self::assertStringContainsString('45000', $refus->getMessage());
            }
        }
    }

    public function testCorrectionRefuseeSansChangementOuApresUnAutreCalcul(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => self::MATRICULE, 'motif' => 'Essai']);
        self::assertSame([409, 'matricule.inchange'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => 'SAISIE LIBRE', 'motif' => 'Essai']);
        self::assertSame([409, 'matricule.apercu_depasse'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->envoyer('POST', $this->adresse('/matricule'), ['matricule' => self::MATRICULE, 'annee' => 1899, 'motif' => 'Essai']);
        $this->verifierRefus(['annee' => 'dossier.annee']);

        $sans = $this->creerFicheComplete(nom: 'Sans matricule');
        $this->client->request('GET', self::ADRESSE.'/'.$sans->getId().'/matricule');
        self::assertSame([409, 'matricule.absent'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** L'arrondissement était faux : la fiche est corrigée d'abord. */
    private function deplacer(): void
    {
        $this->em()->getConnection()->executeStatement("UPDATE arrondissement SET code_matricule = '2FB' WHERE code = 'YAOUNDE_2'");
        $this->envoyer('PUT', $this->adresse('/localisation'), ['arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_2')]);
        self::assertResponseIsSuccessful();
    }

    private function adresse(string $suite = ''): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().$suite;
    }

    /** @return array<string, string|null> */
    private function composantes(): array
    {
        /** @var array<string, string|null> $ligne */
        $ligne = $this->em()->getConnection()->fetchAssociative('SELECT matricule, CAST(numero_ordre AS CHAR) numero_ordre, CAST(annee_ouverture_matricule AS CHAR) annee_ouverture_matricule, matricule_instantane, CAST(codification_version_id AS CHAR) codification_version_id, numero_rn, CAST(date_rn AS CHAR) date_rn FROM etablissement WHERE id = ?', [$this->fiche->getId()]) ?: self::fail();

        return $ligne;
    }
}
