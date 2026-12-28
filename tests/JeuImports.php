<?php

declare(strict_types=1);

namespace App\Tests;

use App\Import\Modele\VersionModele;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Fichiers d'import fabriqués, envoyés comme le fait l'interface. */
trait JeuImports
{
    use JeuMatricules;

    protected const string IMPORTS = '/api/imports';

    /** @var list<string> */
    private array $temporaires = [];

    protected function tearDown(): void
    {
        array_map(static fn (string $f): bool => !is_file($f) || unlink($f), $this->temporaires);
        parent::tearDown();
    }

    /**
     * Classeur d'une feuille de données.
     *
     * @param list<list<string|int|\DateTimeImmutable>> $lignes
     */
    protected function xlsx(array $lignes, ?int $version = VersionModele::COURANTE): string
    {
        $chemin = $this->temporaire();
        $classeur = new Writer();
        $classeur->openToFile($chemin);
        $classeur->getCurrentSheet()->setName('Données');
        foreach ($lignes as $ligne) {
            // Du texte : « =1+1 » serait sinon une formule.
            $classeur->addRow(new Row(array_map(static fn (string|int|\DateTimeImmutable $v): Cell => \is_string($v) ? new Cell\StringCell($v, null) : Cell::fromValue($v), $ligne)));
        }
        if (null !== $version) {
            $classeur->addNewSheetAndMakeItCurrent()->setName(VersionModele::FEUILLE);
            $classeur->addRow(Row::fromValues([VersionModele::SIGNATURE, $version]));
        }
        $classeur->close();

        return $chemin;
    }

    protected function csv(string $contenu): string
    {
        file_put_contents($chemin = $this->temporaire(), $contenu);

        return $chemin;
    }

    protected function envoyerFichier(?string $chemin, string $nom = 'Établissements.xlsx'): void
    {
        $jeton = $this->session()['jeton_csrf'];
        \assert(\is_string($jeton));
        $this->client->request('POST', self::IMPORTS, files: null === $chemin ? [] : ['fichier' => new UploadedFile($chemin, $nom, test: true)], server: ['HTTP_X_CSRF_TOKEN' => $jeton]);
    }

    protected function telechargerModele(string $langue = 'fr'): Spreadsheet
    {
        $this->envoyer('PUT', '/api/session/langue', ['langue' => $langue]);
        $this->client->request('GET', self::IMPORTS.'/modele');
        self::assertResponseIsSuccessful();
        file_put_contents($chemin = $this->temporaire(), $this->client->getInternalResponse()->getContent());

        return IOFactory::load($chemin, readers: [IOFactory::READER_XLSX]);
    }

    /** @param list<string> $entetes */
    protected static function lettre(array $entetes, string $entete): int
    {
        $rang = array_search($entete, $entetes, true);

        return \is_int($rang) ? $rang : self::fail("Colonne absente : $entete");
    }

    private function temporaire(): string
    {
        return $this->temporaires[] = tempnam(sys_get_temp_dir(), 'import') ?: self::fail();
    }
}
