<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** US-038 : liste, filtres et export, avec le filtrage en base différé de US-021. */
final class ListeEtablissementsTest extends ApiTestCase
{
    use JeuEtablissements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /**
     * @param list<string> $lignes
     * @param list<string> $attendus
     */
    #[TestWith([['DESG'], ['Collège Laïc', 'Lycée Général']])]
    #[TestWith([['DESG/PRIVE'], ['Collège Laïc']])]
    #[TestWith([['DESTP'], ['Lycée Polyvalent', 'Lycée Technique']])]
    #[TestWith([['DEN//NORMAL_TECHNIQUE'], ['ENIET']])]
    #[TestWith([['DESG/PUBLIC', 'DEN//NORMAL_GENERAL'], ['ENIEG', 'Lycée Général']])]
    #[TestWith([['*'], ['Collège Laïc', 'ENIEG', 'ENIET', 'Lycée Général', 'Lycée Polyvalent', 'Lycée Technique']])]
    #[TestWith([[], []])]
    public function testListeEtExportLimitesAuPerimetre(array $lignes, array $attendus): void
    {
        $this->creerFiche('GENERAL/PUBLIC', 'Lycée Général');
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Collège Laïc');
        $this->creerFiche('TECHNIQUE', 'Lycée Technique');
        $this->creerFiche('NORMAL/PUBLIC/NORMAL_GENERAL', 'ENIEG');
        $this->creerFiche('NORMAL/PUBLIC/NORMAL_TECHNIQUE', 'ENIET');
        $this->creerFiche('POLYVALENT', 'Lycée Polyvalent');

        $this->agir(Role::Directeur, ...$lignes);
        self::assertSame($attendus, $this->chercher());
        self::assertSame(\count($attendus), $this->lu('total'));
        self::assertSame($attendus, array_column($this->csv(), 1));
    }

    /** Établissement transféré (docs/03 §4). */
    public function testLaDirectionDOrigineGardeLaLecture(): void
    {
        $fiche = $this->creerFiche('GENERAL', 'Transféré');
        $this->forcer($fiche, 'direction_courante_id = '.$this->directions['DESTP']->getId());
        foreach (['DESG', 'DESTP'] as $direction) {
            $this->agir(Role::Agent, $direction);
            self::assertSame(['Transféré'], $this->chercher(), $direction);
        }
        $this->agir(Role::Agent, 'DEN');
        self::assertSame([], $this->chercher());
    }

    public function testRechercheEtFiltres(): void
    {
        $a = $this->creerFiche('GENERAL/PUBLIC', 'Lycée Bilingue de Yaoundé', 'YAOUNDE_1');
        $a->sousSysteme = $this->element(SousSysteme::class, 'FRANCOPHONE');
        $this->em()->flush();
        $this->forcer($a, "matricule = '2FA1PJ1260042'");
        $b = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Collège 100% Réussite', 'DOUALA_1');
        $this->forcer($b, 'statut_id = '.$this->idDe(StatutEtablissement::class, 'CLANDESTIN'));
        $this->creerFiche('TECHNIQUE', 'Lycée Technique');
        $this->agir(Role::SuperAdmin);

        $yaounde = ['Lycée Bilingue de Yaoundé'];
        $collegue = ['Collège 100% Réussite'];
        foreach ([
            [['recherche' => 'yaounde LYCEE'], $yaounde], [['recherche' => '0042'], $yaounde], [['recherche' => '2fa1pj1260042'], $yaounde],
            // Les jokers de la base sont de simples caractères.
            [['recherche' => '%'], $collegue], [['recherche' => '_'], []], [['recherche' => "' OR 1=1 --"], []],
            [['region' => $this->idDe(Region::class, 'CENTRE')], $yaounde],
            [['departement' => $this->idDe(Departement::class, 'WOURI')], $collegue],
            [['arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_1')], $yaounde],
            [['arrondissement' => $this->idDe(Arrondissement::class, 'YAOUNDE_2')], []],
            [['ordre' => $this->idDe(Ordre::class, 'PRIVE_LAIC')], $collegue],
            [['type_enseignement' => $this->idDe(TypeEnseignement::class, 'TECHNIQUE')], ['Lycée Technique']],
            [['sous_systeme' => $this->idDe(SousSysteme::class, 'FRANCOPHONE')], $yaounde],
            [['statut' => $this->idDe(StatutEtablissement::class, 'CLANDESTIN')], $collegue],
            [['ordre' => $this->idDe(Ordre::class, 'PUBLIC'), 'recherche' => 'technique'], ['Lycée Technique']],
            [['ordre' => 'x'], []], [['inconnu' => '1', 'page' => '99'], [...$collegue, ...$yaounde, 'Lycée Technique']],
        ] as [$filtres, $attendus]) {
            self::assertSame($attendus, $this->chercher($filtres), json_encode($filtres, \JSON_THROW_ON_ERROR));
            self::assertSame($attendus, array_column($this->csv($filtres), 1));
        }

        $this->client->request('GET', self::ADRESSE.'/filtres');
        self::assertResponseIsSuccessful();
        self::assertContains('CLANDESTIN', $this->colonne('statuts'));
        self::assertSame(['PUBLIC', 'PRIVE_LAIC'], $this->colonne('ordres'));
    }

    public function testExportCsvEtJournal(): void
    {
        $fiche = $this->creerFiche('GENERAL/PRIVE_LAIC', '=1+1', 'YAOUNDE_1');
        $fiche->telephone = '+237 600 00 00 00';
        $fiche->ville = 'Yaoundé';
        $this->em()->flush();
        $compte = $this->agir(Role::Directeur, 'DESG');
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);

        $lignes = $this->csv(['recherche' => '1'], entetes: true);
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=schools.csv');
        self::assertSame(['Registration number', 'Name of the school', 'Directorate'], \array_slice($lignes[0], 0, 3));
        self::assertSame(['', "'=1+1", $this->directions['DESG']->getLibelleEn() ?? $this->directions['DESG']->getLibelleFr(), 'General', '', 'Lay private', '', '', '', '', 'Centre', 'Mfoundi', 'Yaoundé 1', '', 'Yaoundé', 'Open', '2020-09-01'], $lignes[1]);
        self::assertStringNotContainsString('600 00', (string) $this->client->getResponse()->getContent());

        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Export]) ?? self::fail('Export absent du journal.');
        self::assertSame([$compte->getId(), 'etablissement'], [$entree->getUtilisateurId(), $entree->getEntite()]);
        self::assertEquals(['format' => 'csv', 'lignes' => 1, 'filtres' => ['recherche' => '1']], $entree->getApres());
    }

    public function testExportExcel(): void
    {
        $this->creerFiche('GENERAL', '=1+1');
        $this->creerFiche('TECHNIQUE', 'Hors périmètre');
        $this->agir(Role::Directeur, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/export.xlsx');
        self::assertResponseIsSuccessful();
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $reponse);

        $chemin = tempnam(sys_get_temp_dir(), 'test') ?: self::fail('Fichier temporaire indisponible.');
        file_put_contents($chemin, $this->client->getInternalResponse()->getContent());
        $feuille = IOFactory::load($chemin, readers: [IOFactory::READER_XLSX])->getActiveSheet();
        unlink($chemin);
        self::assertSame([2, 'Matricule'], [$feuille->getHighestRow(), $this->cellule($feuille, 'A1')]);
        self::assertSame(['=1+1', DataType::TYPE_STRING], [$this->cellule($feuille, 'B2'), $feuille->getCell('B2')->getDataType()]);
        self::assertFileDoesNotExist($reponse->getFile()->getPathname());
    }

    /** Un compte ETABLISSEMENT n'a que sa propre fiche ; sans compte, rien n'est lisible. */
    public function testRefus(): void
    {
        $this->agirPourEtablissement($this->creerFiche());
        $adresses = ['', '/filtres', '/export.csv', '/export.xlsx'];
        foreach ($adresses as $adresse) {
            $this->client->request('GET', self::ADRESSE.$adresse);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
        $this->client->getCookieJar()->clear();
        foreach ($adresses as $adresse) {
            $this->client->request('GET', self::ADRESSE.$adresse);
            self::assertResponseStatusCodeSame(401, $adresse);
        }
    }

    /** CA : recherche < 1 s sur 10 000 lignes ; l'export Excel refuse au-delà de sa limite. */
    public function testDixMilleEtablissements(): void
    {
        $modele = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Modèle', 'YAOUNDE_1');
        $base = $this->em()->getConnection();
        $colonnes = $base->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'etablissement' AND COLUMN_NAME NOT IN ('id', 'nom', 'matricule', 'numero_ordre') AND EXTRA NOT LIKE '%GENERATED%'");
        $liste = implode(', ', array_map(strval(...), array_filter($colonnes, is_string(...))));
        $base->executeStatement("INSERT INTO etablissement (nom, matricule, $liste) SELECT CONCAT('Collège numéro ', n.seq), CONCAT('2FA1PJ126', n.seq), $liste FROM etablissement JOIN seq_1_to_10000 n WHERE id = ".$modele->getId());

        $this->agir(Role::Agent, 'DESG/PRIVE', 'DEN//NORMAL_GENERAL');
        foreach ([[], ['recherche' => 'numéro 9999'], ['recherche' => 'introuvable'], ['region' => $this->idDe(Region::class, 'CENTRE'), 'page' => '400']] as $filtres) {
            $debut = hrtime(true);
            $this->chercher($filtres);
            self::assertLessThan(1.0, (hrtime(true) - $debut) / 1e9, json_encode($filtres, \JSON_THROW_ON_ERROR));
        }
        self::assertSame(10001, $this->lu('total'));

        $this->agir(Role::Directeur, 'DESG');
        self::assertCount(10001, $this->csv());
        $this->client->request('GET', self::ADRESSE.'/export.xlsx');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('5000', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, int|string> $filtres
     *
     * @return list<mixed> noms trouvés
     */
    private function chercher(array $filtres = []): array
    {
        $this->client->request('GET', self::ADRESSE, $filtres);
        self::assertResponseIsSuccessful();

        return $this->colonne('etablissements', 'nom');
    }

    /**
     * @param array<string, int|string> $filtres
     *
     * @return list<array<int, string|null>>
     */
    private function csv(array $filtres = [], bool $entetes = false): array
    {
        $this->client->request('GET', self::ADRESSE.'/export.csv', $filtres);
        self::assertResponseIsSuccessful();
        $contenu = trim(substr((string) $this->client->getResponse()->getContent(), 3));
        $lignes = array_map(static fn (string $l): array => str_getcsv($l, ';', escape: ''), explode("\r\n", $contenu));

        return $entetes ? $lignes : \array_slice($lignes, 1);
    }

    private function cellule(Worksheet $feuille, string $adresse): string
    {
        return $feuille->getCell($adresse)->getValueString();
    }
}
