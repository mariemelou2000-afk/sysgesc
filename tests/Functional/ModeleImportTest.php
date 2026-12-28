<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Import\Modele\Colonne;
use App\Import\Modele\VersionModele;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Regime;
use App\Tests\ApiTestCase;
use App\Tests\JeuImports;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\TestWith;

/** US-050 : modèle généré par la plateforme (RG-63, docs/08 §3 bis). */
final class ModeleImportTest extends ApiTestCase
{
    use JeuImports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
    }

    public function testFeuillesEnTetesEtExemple(): void
    {
        $this->agir(Role::SuperAdmin);
        $modele = $this->telechargerModele();
        self::assertSame(['Instructions', 'Établissements', 'Listes', 'Géographie', VersionModele::FEUILLE], $modele->getSheetNames());
        self::assertSame(Worksheet::SHEETSTATE_HIDDEN, $modele->getSheet(4)->getSheetState());
        self::assertSame(VersionModele::COURANTE, $modele->getSheet(4)->getCell('B1')->getValue());

        $saisie = $modele->getSheet(1);
        $entetes = $this->rangee($saisie, 1);
        self::assertCount(\count(Colonne::cases()), $entetes);
        self::assertSame(['Matricule / Registration number *', "Nom de l'établissement / School name *", 'Ordre / School ownership *'], \array_slice($entetes, 0, 3));
        self::assertContains('Régime / Boarding type', $entetes, 'facultative : sans astérisque');
        self::assertContains('Latitude', $entetes, 'même mot dans les deux langues');
        self::assertSame(['EXEMPLE', 'Lycée Exemple', 'Public'], \array_slice($this->rangee($saisie, 2), 0, 3));
        // En-têtes verrouillés, saisie libre, obligatoires en couleur.
        self::assertTrue($saisie->getProtection()->getSheet());
        self::assertSame(['protected', 'unprotected'], [$saisie->getStyle('A1')->getProtection()->getLocked(), $modele->getCellXfByIndex((int) $saisie->getColumnDimension('A')->getXfIndex())->getProtection()->getLocked()]);
        self::assertNotSame($saisie->getStyle('A1')->getFill()->getStartColor()->getARGB(), $saisie->getStyle('J1')->getFill()->getStartColor()->getARGB());

        // Instructions dans les deux langues, celle de l'utilisateur d'abord.
        $textes = array_column($modele->getSheet(0)->toArray(), 0);
        self::assertSame('Import des établissements existants', $textes[0]);
        self::assertContains('Import of existing schools', $textes);
        self::assertStringContainsString('JJ/MM/AAAA', implode("\n", array_filter($textes, is_string(...))));
        self::assertSame(['CENTRE', 'MFOUNDI', 'YAOUNDE_1'], $this->codesGeographiques($modele));
    }

    public function testModeleEnAnglais(): void
    {
        $this->agir(Role::SuperAdmin);
        $modele = $this->telechargerModele('en');
        self::assertSame(['Instructions', 'Schools', 'Lists', 'Geography', VersionModele::FEUILLE], $modele->getSheetNames());
        self::assertSame(['Code', 'French', 'English'], \array_slice($this->rangee($modele->getSheet(2), 2), 0, 3));
        self::assertSame('Import of existing schools', $modele->getSheet(0)->getCell('A1')->getValue());
        self::assertSame(['EXAMPLE', 'Example High School', 'Government'], \array_slice($this->rangee($modele->getSheet(1), 2), 0, 3));
        self::assertSame(['Government', 'Lay private'], $this->choix($modele, Colonne::Ordre));
    }

    /** CA : le modèle du directeur DESG privé ne propose que ses types et ordres. */
    public function testAdapteAuPerimetre(): void
    {
        $this->agir(Role::Directeur, 'DESG/PRIVE');
        $modele = $this->telechargerModele();
        self::assertSame(['Général'], $this->choix($modele, Colonne::TypeEnseignement));
        self::assertSame(['Privé laïc'], $this->choix($modele, Colonne::Ordre));
        foreach ([Colonne::Branche, Colonne::NaturesTechniques, Colonne::DirectionCreation] as $sansObjet) {
            self::assertNull($this->choix($modele, $sansObjet), $sansObjet->value);
        }

        $this->agir(Role::Responsable, 'DEN/PUBLIC/NORMAL_GENERAL');
        $modele = $this->telechargerModele();
        self::assertSame([['Normal'], ['Public'], ['NORMAL_GENERAL']], [$this->choix($modele, Colonne::TypeEnseignement), $this->choix($modele, Colonne::Ordre), $this->choix($modele, Colonne::Branche)]);

        $this->agir(Role::SuperAdmin);
        $modele = $this->telechargerModele();
        self::assertSame(['Normal', 'Général', 'Technique', 'Polyvalent'], $this->choix($modele, Colonne::TypeEnseignement));
        self::assertSame(['Public', 'Privé laïc'], $this->choix($modele, Colonne::Ordre));
        self::assertSame(['Ouvert et fonctionnel', 'Non fonctionnel'], $this->choix($modele, Colonne::Statut), 'RG-20 : pas « clandestin »');
    }

    /** CA : un élément ajouté ou désactivé apparaît, ou disparaît, dans le modèle suivant. Une formule reste du texte. */
    public function testToujoursAJour(): void
    {
        $this->agir(Role::SuperAdmin);
        self::assertSame(['Externat'], $this->choix($this->telechargerModele(), Colonne::Regime));
        $this->em()->persist(new Regime('NOUVEAU', '=1+1', 'New'));
        $this->element(Regime::class, 'EXTERNAT')->setActif(false);
        $this->em()->flush();

        $modele = $this->telechargerModele();
        self::assertSame(['=1+1'], $this->choix($modele, Colonne::Regime));
        foreach ($modele->getAllSheets() as $feuille) {
            foreach ($feuille->getCoordinates() as $adresse) {
                self::assertNotSame(DataType::TYPE_FORMULA, $feuille->getCell($adresse)->getDataType());
            }
        }
        $this->element(NatureTechnique::class, 'COMMERCIAL')->setActif(false);
        $this->em()->flush();
        self::assertSame(['Industriel'], $this->choix($this->telechargerModele(), Colonne::NaturesTechniques));
    }

    /** Le modèle rempli est reconnu tel quel, dans les deux langues. */
    #[TestWith(['fr'])]
    #[TestWith(['en'])]
    public function testToutesSesColonnesSontReconnues(string $langue): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->telechargerModele($langue);
        $this->envoyerFichier(end($this->temporaires) ?: null);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(array_column(Colonne::cases(), 'value'), $this->colonne('colonnes', 'champ'));
        self::assertSame([[], []], [$this->lu('manquantes'), $this->lu('avertissements')]);
    }

    #[TestWith([Role::Agent])]
    #[TestWith([Role::Consultation])]
    public function testRefuse(Role $role): void
    {
        $this->agir($role, 'DESG');
        $this->client->request('GET', self::IMPORTS.'/modele');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRefuseAUnEtablissementEtSansCompte(): void
    {
        $this->client->request('GET', self::IMPORTS.'/modele');
        self::assertResponseStatusCodeSame(401);
        $this->agirPourEtablissement($this->creerFiche());
        $this->client->request('GET', self::IMPORTS.'/modele');
        self::assertResponseStatusCodeSame(403);
    }

    /** @return list<string> */
    private function rangee(Worksheet $feuille, int $numero): array
    {
        return array_values(array_map(static fn (mixed $v): string => \is_scalar($v) ? (string) $v : '', $feuille->rangeToArray("A$numero:".$feuille->getHighestColumn(1).$numero)[0]));
    }

    /** @return list<string>|null valeurs de la liste déroulante d'une colonne ; null : pas de liste */
    private function choix(Spreadsheet $modele, Colonne $colonne): ?array
    {
        $saisie = $modele->getSheet(1);
        $regle = $saisie->getDataValidation(Coordinate::stringFromColumnIndex((int) array_search($colonne, Colonne::cases(), true) + 1).'50');
        if (1 !== preg_match("/^'?([^'!]+)'?!(.+)$/", $regle->getFormula1(), $plage)) {
            return null;
        }
        $valeurs = $modele->getSheetByName($plage[1])?->rangeToArray(str_replace('$', '', $plage[2])) ?? self::fail();

        return array_values(array_map(static fn (array $l): string => \is_string($l[0]) ? $l[0] : self::fail(), $valeurs));
    }

    /** @return list<string> première ligne, remise en codes */
    private function codesGeographiques(Spreadsheet $modele): array
    {
        return array_map(static fn (string $v): string => str_replace([' ', 'É'], ['_', 'E'], mb_strtoupper($v)), \array_slice($this->rangee($modele->getSheet(3), 2), 0, 3));
    }
}
