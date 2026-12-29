<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\NatureTechnique;
use App\Tests\ApiTestCase;
use App\Tests\JeuExtensions;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-073 : recherche ciblée de la DESTP, exception B (docs/03 §4). */
final class RechercheCibleeTest extends ApiTestCase
{
    use JeuExtensions;

    private const string MATRICULE = '2FA1GSFJP14526126';
    private const string RECHERCHE = '/api/extensions-techniques/recherche';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerExtensions();
    }

    /** CA : les huit champs, et aucun autre. */
    public function testParMatricule(): void
    {
        $this->immatriculer();
        $agent = $this->agir(Role::Agent, 'DESTP/PUBLIC');
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => ' 2fa1 GSFJP14526126 ']);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['resultats' => [[
            'nom' => 'Lycée Complet', 'matricule' => self::MATRICULE, 'type' => 'Général', 'ordre' => 'Public', 'secteur' => 'Public',
            'sous_systeme' => 'Francophone', 'arrondissement' => 'Yaoundé 1', 'statut' => 'Ouvert et fonctionnel',
        ]], 'restantes' => 99], $this->corps());
        // Exact : ni début, ni faute de frappe.
        foreach (['2FA1GSFJP1452612', '2FA1GSFJP14526127'] as $matricule) {
            $this->envoyer('POST', self::RECHERCHE, ['matricule' => $matricule]);
            self::assertSame([], $this->lu('resultats'));
        }
        $notes = $this->em()->getRepository(JournalAudit::class)->findBy(['action' => ActionAudit::RechercheCiblee], ['id' => 'ASC']);
        self::assertSame([3, $agent->getId(), self::MATRICULE], [\count($notes), $notes[0]->getUtilisateurId(), $notes[0]->getApres()['matricule'] ?? null]);
    }

    /** CA : ni la fiche, ni aucune modification. */
    public function testAucunAutreDroit(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => self::MATRICULE]);
        self::assertCount(1, $this->colonne('resultats', 'nom'));
        foreach ([['GET', ''], ['PUT', '/identite'], ['PUT', '/actes'], ['GET', '/attestation']] as [$methode, $suite]) {
            $this->envoyer($methode, self::ADRESSE.'/'.$fiche->getId().$suite, ['nom' => 'Autre']);
            self::assertResponseStatusCodeSame(404, "$methode $suite");
        }
        $this->envoyer('POST', self::ADRESSE.'/recherche', ['recherche' => 'Complet']);
        self::assertSame(0, $this->lu('total'), 'la recherche ordinaire ne le trouve pas');
    }

    #[TestWith(['Lycée Complet', true])]
    #[TestWith(['LYCEE COMPLET', true])]
    #[TestWith(['Lycée Complte', true])]
    #[TestWith(['Lycée', false])]
    #[TestWith(['Lycée Compl', false])]
    public function testParNom(string $nom, bool $trouve): void
    {
        $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $this->envoyer('POST', self::RECHERCHE, ['nom' => $nom, 'arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_1')]);
        self::assertSame($trouve ? [self::MATRICULE] : [], $this->colonne('resultats', 'matricule'));
        $this->envoyer('POST', self::RECHERCHE, ['nom' => $nom, 'arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_2')]);
        self::assertSame([], $this->lu('resultats'), 'autre arrondissement');
    }

    public function testCriteresIncomplets(): void
    {
        $this->agir(Role::Agent, 'DESTP');
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => ' ']);
        $this->verifierRefus(['matricule' => 'referentiel.requis']);
        $this->envoyer('POST', self::RECHERCHE, ['nom' => 'Lycée']);
        $this->verifierRefus(['arrondissement' => 'referentiel.requis']);
        $this->envoyer('POST', self::RECHERCHE, ['arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_1')]);
        $this->verifierRefus(['nom' => 'referentiel.requis']);
    }

    /** CA : seulement général, à la DESG, du bon secteur ; et déjà immatriculé. */
    public function testEtablissementsJamaisTrouves(): void
    {
        $genres = ['TECHNIQUE/PUBLIC' => 'T1', 'POLYVALENT/PUBLIC' => 'V1', 'NORMAL/PUBLIC/NORMAL_GENERAL' => 'N1', 'GENERAL/PRIVE_LAIC' => 'P1', 'GENERAL/PUBLIC' => 'B1'];
        foreach ($genres as $genre => $matricule) {
            $fiche = $this->creerFicheComplete($genre, 'Même Nom');
            $this->forcer($fiche, "matricule = '$matricule', matricule_importe = 1, matricule_conforme = 0".('B1' === $matricule ? '' : ", statut_dossier = 'VALIDE'"));
        }
        $yaounde = $this->idDe(Arrondissement::class, 'YAOUNDE_1');
        $this->agir(Role::Directeur, 'DESTP/PUBLIC');
        foreach ([...array_map(static fn (string $m): array => ['matricule' => $m], array_values($genres)), ['nom' => 'Même Nom', 'arrondissement' => $yaounde]] as $criteres) {
            $this->envoyer('POST', self::RECHERCHE, $criteres);
            self::assertSame([], $this->lu('resultats'), (string) json_encode($criteres));
        }
        $this->agir(Role::Agent, 'DESTP/PRIVE');
        $this->envoyer('POST', self::RECHERCHE, ['nom' => 'Même Nom', 'arrondissement' => $yaounde]);
        self::assertSame(['P1'], $this->colonne('resultats', 'matricule'));
    }

    #[TestWith([Role::SuperAdmin, '', 200])]
    #[TestWith([Role::Directeur, 'DESTP', 200])]
    #[TestWith([Role::Responsable, 'DESTP', 200])]
    #[TestWith([Role::Agent, 'DESTP', 200])]
    #[TestWith([Role::Consultation, 'DESTP', 403])]
    #[TestWith([Role::Directeur, 'DESG', 403])]
    #[TestWith([Role::Agent, 'DEN', 403])]
    public function testAcces(Role $role, string $perimetre, int $statut): void
    {
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => 'X']);
        self::assertResponseStatusCodeSame($statut);
    }

    /** Une demande incomplète ne compte pas ; un matricule refusé dans la saisie compte comme une recherche. */
    public function testLimiteParMinute(): void
    {
        $this->agir(Role::Agent, 'DESTP');
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => '']);
        for ($i = 0; $i < 19; ++$i) {
            $this->envoyer('POST', self::RECHERCHE, ['matricule' => 'X']);
            self::assertResponseIsSuccessful();
        }
        $this->televerserPiece('/api/extensions-techniques', ['matricule' => 'X']);
        $this->verifierRefus(['reference' => 'referentiel.requis', 'date' => 'referentiel.requis', 'natures' => 'etablissement.natures_requises']);
        $this->saisir('X');
        $this->verifierRefus(['matricule' => 'extension.etablissement_inconnu']);
        $this->saisir('X');
        self::assertResponseStatusCodeSame(429);
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => 'X']);
        self::assertSame([429, 'erreur.trop_de_requetes'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->agir(Role::Directeur, 'DESTP');
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => 'X']);
        self::assertResponseIsSuccessful();
    }

    public function testPlafondQuotidien(): void
    {
        $compte = $this->agir(Role::Agent, 'DESTP');
        $jour = $compte->getId().'-'.(new \DateTimeImmutable('now', new \DateTimeZone('Africa/Douala')))->format('Y-m-d');
        self::getContainer()->get('limiter.extension_jour')->create($jour)->consume(99);
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => 'X']);
        self::assertSame(0, $this->lu('restantes'));
        $this->envoyer('POST', self::RECHERCHE, ['matricule' => 'X']);
        self::assertSame([429, 'extension.plafond_quotidien'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        self::assertStringContainsString('100', (string) json_encode($this->lu('message')));
    }

    /** L'établissement trouvé s'enregistre encore une fois le plafond atteint ; un matricule refusé, lui, n'apprend plus rien. */
    public function testSaisieApresLePlafond(): void
    {
        $this->immatriculer();
        $compte = $this->agir(Role::Agent, 'DESTP');
        $jour = $compte->getId().'-'.(new \DateTimeImmutable('now', new \DateTimeZone('Africa/Douala')))->format('Y-m-d');
        self::getContainer()->get('limiter.extension_jour')->create($jour)->consume(100);
        $this->saisir('X');
        self::assertSame([429, 'extension.plafond_quotidien'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->saisir(self::MATRICULE);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        // Déjà en attente : ce refus-là renseignerait aussi.
        $this->saisir(self::MATRICULE);
        self::assertResponseStatusCodeSame(429);
    }

    private function saisir(string $matricule): void
    {
        $this->televerserPiece('/api/extensions-techniques', [
            'matricule' => $matricule, 'reference' => 'P-1', 'date' => '2026-12-01', 'natures' => [(string) $this->idDe(NatureTechnique::class, 'INDUSTRIEL')],
        ]);
    }
}
