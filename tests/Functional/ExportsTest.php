<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Notification\Entity\Notification;
use App\Recherche\Entity\ExportDemande;
use App\Recherche\Export\Exports;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecherche;
use App\Tests\JeuTraitements;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** US-098 : exports CSV et Excel du répertoire. */
final class ExportsTest extends ApiTestCase
{
    use JeuRecherche;
    use JeuTraitements;

    private const string EXPORTS = '/api/exports';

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
    #[TestWith([['DESTP'], ['Lycée Technique']])]
    #[TestWith([['DEN//NORMAL_TECHNIQUE'], ['ENIET']])]
    #[TestWith([['*'], ['Collège Laïc', 'ENIEG', 'ENIET', 'Lycée Général', 'Lycée Technique']])]
    #[TestWith([[], []])]
    public function testLimiteAuPerimetre(array $lignes, array $attendus): void
    {
        $this->creerFiche('GENERAL/PUBLIC', 'Lycée Général');
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Collège Laïc');
        $this->creerFiche('NORMAL/PUBLIC/NORMAL_GENERAL', 'ENIEG');
        $this->creerFiche('NORMAL/PUBLIC/NORMAL_TECHNIQUE', 'ENIET');
        $ailleurs = $this->creerFiche('TECHNIQUE', 'Lycée Technique');

        $this->agir(Role::Directeur, ...$lignes);
        if ([] === $attendus) {
            $this->envoyer('POST', self::EXPORTS, ['format' => 'csv']);
            self::assertResponseStatusCodeSame(422);
            self::assertSame('export.vide', $this->lu('cle'));

            return;
        }
        self::assertSame($attendus, array_column($this->csv(['colonnes' => ['NOM']]), 0));
        // Une sélection n'ouvre rien de plus.
        $this->envoyer('POST', self::EXPORTS, ['format' => 'csv', 'recherche' => ['selection' => [$ailleurs->getId()]]]);
        self::assertResponseStatusCodeSame(\in_array('Lycée Technique', $attendus, true) ? 201 : 422);
    }

    public function testCsvFiltresLangueEtJournal(): void
    {
        $fiche = $this->creerFiche('GENERAL/PRIVE_LAIC', '=1+1', 'YAOUNDE_1');
        $fiche->ville = 'Yaoundé, centre';
        $autre = $this->creerFiche('GENERAL/PUBLIC', 'Lycée é');
        $compte = $this->agir(Role::Directeur, 'DESG');

        $filtre = self::filtre('ORDRE', 'parmi', ['PRIVE_LAIC']);
        $colonnes = ['NOM', 'ORDRE', 'VILLE', 'STATUT_DEPUIS', 'MATRICULE'];
        self::assertSame([["'=1+1", 'Privé laïc', 'Yaoundé, centre', '2020-09-01', '']], $this->csv(['filtre' => $filtre, 'colonnes' => $colonnes]));
        self::assertStringStartsWith("\u{FEFF}", $this->contenu());
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Export]) ?? self::fail('Export absent du journal.');
        self::assertSame([$compte->getId(), 'etablissement'], [$entree->getUtilisateurId(), $entree->getEntite()]);
        self::assertEquals(['format' => 'csv', 'lignes' => 1, 'colonnes' => $colonnes, 'filtres' => ['filtre' => $filtre, 'tri' => 'NOM']], $entree->getApres());

        self::assertSame([['Lycée é']], $this->csv(['selection' => [$autre->getId()], 'colonnes' => ['NOM']]));
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        self::assertSame(["'=1+1", 'Lay private'], \array_slice($this->csv(['filtre' => $filtre, 'colonnes' => $colonnes], ',')[0], 0, 2));
        self::assertStringContainsString('attachment; filename=schools-'.date('Y-m-d').'.csv', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('Ownership', $this->contenu());
    }

    public function testExcelAvecFeuilleDesCriteres(): void
    {
        $this->creerFiche('GENERAL', '=1+1');
        $this->agir(Role::Directeur, 'DESG');
        $filtre = self::groupe('ET', self::filtre('ORDRE', 'parmi', ['PUBLIC']), self::groupe('NON', self::filtre('ANNEE_OUVERTURE', 'entre', ['de' => 1990, 'a' => 2000]), self::filtre('VILLE', 'rempli')));
        $this->exporter('xlsx', ['recherche' => '1', 'filtre' => $filtre, 'colonnes' => ['NOM', 'STATUT_DEPUIS', 'NOMBRE_CLASSES']]);
        $classeur = $this->classeur();
        self::assertSame(['Établissements', 'Critères'], $classeur->getSheetNames());
        $feuille = $classeur->getSheet(0);
        self::assertSame(['=1+1', DataType::TYPE_INLINE], [self::cellule($feuille, 'A2'), $feuille->getCell('A2')->getDataType()]);
        self::assertSame(['01/09/2020', DataType::TYPE_NUMERIC], [$feuille->getCell('B2')->getFormattedValue(), $feuille->getCell('C2')->getDataType()]);
        $criteres = array_map(static fn (array $l): array => \array_slice($l, 0, 2), $classeur->getSheet(1)->toArray());
        self::assertSame(['Établissements', 1], [$criteres[3][0], (int) (is_numeric($criteres[3][1]) ? $criteres[3][1] : 0)]);
        self::assertSame([
            'Mots cherchés : 1',
            'Ordre : est l\'un de Public',
            'Aucune de ces conditions : Année d\'ouverture : entre de 1990, à 2000 ; Ville : renseigné',
        ], array_column(\array_slice($criteres, 4), 1));
    }

    /** CA : export respectant les données personnelles. */
    public function testDonneesPersonnelles(): void
    {
        $this->creerFiche();
        $demande = ['format' => 'csv', 'recherche' => ['colonnes' => ['NOM', 'FONDATEUR_NOM']]];
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::EXPORTS, $demande);
        self::assertResponseStatusCodeSame(201);
        $this->agir(Role::Consultation, 'DESG');
        $this->envoyer('POST', self::EXPORTS, $demande);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('recherche.colonne_inconnue', $this->lu('cle'));
        $this->envoyer('POST', self::EXPORTS, ['format' => 'csv', 'recherche' => ['filtre' => self::filtre('FONDATEUR_NOM', 'rempli')]]);
        self::assertSame('recherche.filtre_inconnu', $this->lu('cle'));
    }

    /** CA : lien valable 48 h, pour son auteur seulement, tant que ses droits ne changent pas. */
    public function testLien(): void
    {
        $this->creerFiche();
        $compte = $this->agir(Role::Agent, 'DESG');
        $adresse = $this->exporter('csv');
        $this->client->request('GET', self::EXPORTS);
        self::assertSame(['PRET'], array_column($this->corps(), 'statut'));

        $this->agir(Role::Directeur, 'DESG');
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::EXPORTS);
        self::assertSame([], $this->corps());

        $this->delimiter($this->em()->find(Utilisateur::class, $compte->getId()) ?? self::fail(), 'DESTP');
        $this->client->getCookieJar()->clear();
        $this->connecter($compte->getEmail());
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(403);
        $this->delimiter($this->em()->find(Utilisateur::class, $compte->getId()) ?? self::fail(), 'DESG');
        $this->client->getCookieJar()->clear();
        $this->connecter($compte->getEmail());
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();
        $fichier = $this->fichier();

        $this->em()->getConnection()->executeStatement('UPDATE export_demande SET expire_le = ?', [gmdate('Y-m-d H:i:s', time() - 1)]);
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(410);
        $this->client->request('GET', self::EXPORTS);
        self::assertSame([], $this->corps());
        self::assertFileExists($fichier);
        self::assertSame(1, self::getContainer()->get(Exports::class)->purger());
        self::assertFileDoesNotExist($fichier);
        self::assertSame(0, self::getContainer()->get(Exports::class)->purger());
    }

    /** Au-delà de la limite, le fichier est préparé par la tâche planifiée, et l'auteur prévenu. */
    public function testExportDiffere(): void
    {
        $modele = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Modèle', 'YAOUNDE_1');
        $base = $this->em()->getConnection();
        $colonnes = $base->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'etablissement' AND COLUMN_NAME NOT IN ('id', 'nom', 'matricule', 'numero_ordre') AND EXTRA NOT LIKE '%GENERATED%'");
        $liste = implode(', ', array_map(strval(...), array_filter($colonnes, is_string(...))));
        $base->executeStatement("INSERT INTO etablissement (nom, matricule, $liste) SELECT CONCAT('Collège numéro ', n.seq), CONCAT('2FA1PJ126', n.seq), $liste FROM etablissement JOIN seq_1_to_5000 n WHERE id = ".$modele->getId());

        $compte = $this->agir(Role::Directeur, 'DESG');
        foreach (['csv', 'xlsx'] as $format) {
            $this->envoyer('POST', self::EXPORTS, ['format' => $format]);
            self::assertResponseStatusCodeSame(201);
            self::assertSame('EN_COURS', $this->lu('statut'));
            $adresse = self::EXPORTS.'/'.$this->idRecu().'/fichier';
            $this->client->request('GET', $adresse);
            self::assertResponseStatusCodeSame(410);
            $this->consommer(file: 'exports');
            $this->client->request('GET', self::EXPORTS);
            self::assertSame(['PRET', 5001], [$this->lu('0.statut'), $this->lu('0.nombre_lignes')]);
            $this->client->request('GET', $adresse);
            self::assertResponseIsSuccessful();
        }
        self::assertSame(['EXPORT_PRET', 'EXPORT_PRET'], $this->avis());
        self::assertSame($compte->getId(), $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Export])?->getUtilisateurId());

        // Droits retirés entre la demande et la préparation : aucun fichier.
        $this->envoyer('POST', self::EXPORTS, ['format' => 'csv']);
        $id = $this->idRecu();
        $this->delimiter($this->em()->find(Utilisateur::class, $compte->getId()) ?? self::fail(), 'DESG/PRIVE');
        $this->consommer(file: 'exports');
        self::assertNull($this->em()->find(ExportDemande::class, $id)?->getFichier());
        self::assertSame(['EXPORT_PRET', 'EXPORT_PRET', 'EXPORT_ECHEC'], $this->avis());
    }

    /** Tâche planifiée arrêtée : l'export devient un échec visible, dont l'auteur est prévenu à la purge. */
    public function testJamaisPrepare(): void
    {
        $this->creerFiche();
        $this->agir(Role::Agent, 'DESG');
        $this->exporter('csv');
        $this->em()->getConnection()->executeStatement("UPDATE export_demande SET statut = 'EN_COURS', fichier = NULL, expire_le = ?", [gmdate('Y-m-d H:i:s', time() - 1)]);
        foreach ([0, 1, 1] as $avis) {
            $this->client->request('GET', self::EXPORTS);
            self::assertSame([['ERREUR'], $avis], [array_column($this->corps(), 'statut'), \count($this->avis())]);
            $this->em()->clear();
            self::assertSame(0, self::getContainer()->get(Exports::class)->purger());
        }
        self::assertSame(['EXPORT_ECHEC'], $this->avis());
    }

    public function testRefus(): void
    {
        $this->agirPourEtablissement($this->creerFiche());
        foreach ([403, 401] as $statut) {
            foreach ([['POST', ''], ['GET', ''], ['GET', '/1/fichier']] as [$methode, $suite]) {
                $this->envoyer($methode, self::EXPORTS.$suite, ['format' => 'csv']);
                self::assertResponseStatusCodeSame($statut, "$methode $suite");
            }
            $this->client->getCookieJar()->clear();
        }
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::EXPORTS, ['format' => 'pdf']);
        self::assertResponseStatusCodeSame(422);
    }

    /** @return list<string> */
    private function avis(): array
    {
        return array_map(static fn (Notification $n): string => $n->getType(), $this->em()->getRepository(Notification::class)->findBy([], ['id' => 'ASC']));
    }

    /**
     * @param array<string, mixed> $recherche
     *
     * @return string adresse du fichier, téléchargé
     */
    private function exporter(string $format, array $recherche = []): string
    {
        $this->envoyer('POST', self::EXPORTS, ['format' => $format] + ([] === $recherche ? [] : ['recherche' => $recherche]));
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        self::assertSame('PRET', $this->lu('statut'));
        $adresse = self::EXPORTS.'/'.$this->idRecu().'/fichier';
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        return $adresse;
    }

    /**
     * @param array<string, mixed> $recherche
     * @param non-empty-string     $separateur
     *
     * @return list<list<string|null>> sans les en-têtes
     */
    private function csv(array $recherche, string $separateur = ';'): array
    {
        $this->exporter('csv', $recherche);
        $lignes = explode("\r\n", trim($this->contenu()));

        return array_map(static fn (string $l): array => str_getcsv($l, $separateur, escape: ''), \array_slice($lignes, 1));
    }

    private function fichier(): string
    {
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $reponse);

        return $reponse->getFile()->getPathname();
    }

    private function contenu(): string
    {
        return (string) file_get_contents($this->fichier());
    }

    private function classeur(): Spreadsheet
    {
        return IOFactory::load($this->fichier(), readers: [IOFactory::READER_XLSX]);
    }

    private static function cellule(Worksheet $feuille, string $adresse): string
    {
        return $feuille->getCell($adresse)->getValueString();
    }
}
