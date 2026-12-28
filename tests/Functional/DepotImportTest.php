<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Import\Entity\ImportLot;
use App\Import\Modele\VersionModele;
use App\Tests\ApiTestCase;
use App\Tests\JeuImports;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-050 : envoi du fichier et correspondance des colonnes. */
final class DepotImportTest extends ApiTestCase
{
    use JeuImports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
    }

    /** CA : en-têtes FR et EN reconnus, colonnes inconnues signalées ; un titre peut précéder le tableau. */
    public function testEnTetesReconnus(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyerFichier($this->xlsx([
            ['Liste des établissements 2026'], [],
            ['MATRICULE*', 'School name', "Type d'enseignement", 'ordre', 'Observations', 'Region', 'TÃ©lÃ©phone de l’Ã©tablissement'],
            ['7IH2GSFD104526126', 'Lycée', 'Général', 'Public', 'RAS', 'Centre', 677001122],
        ]));
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['matricule', 'nom', 'type_enseignement', 'ordre', null, 'region', 'telephone'], $this->colonne('colonnes', 'champ'));
        self::assertSame(['Observations', 'RAS'], [$this->colonne('colonnes', 'entete')[4], $this->colonne('colonnes', 'exemple')[4]]);
        self::assertSame('677001122', $this->colonne('colonnes', 'exemple')[6]);
        self::assertSame([[], 'DEPOSE', 'Établissements.xlsx'], [$this->lu('manquantes'), $this->lu('statut'), $this->lu('nom')]);
    }

    /** CA : un modèle trop ancien est refusé avec le message attendu ; un ancien encore reconnu est accepté avec avertissement. */
    public function testVersionDuModele(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $entetes = [['matricule', 'nom', 'ordre', 'type_enseignement']];
        $this->envoyerFichier($this->xlsx($entetes, 0));
        $this->verifierRefus(['fichier' => 'import.modele_ancien']);
        self::assertStringContainsString('Téléchargez le nouveau modèle', (string) json_encode($this->corps(), \JSON_UNESCAPED_UNICODE));
        self::assertSame(0, $this->em()->getRepository(ImportLot::class)->count());

        $this->envoyerFichier($this->xlsx($entetes, VersionModele::COURANTE + 1));
        self::assertResponseStatusCodeSame(201);
        self::assertStringContainsString('autre version du modèle', implode('', $this->messages()));
        $this->envoyerFichier($this->xlsx([['matricule', 'nom']], VersionModele::COURANTE + 1));
        $this->verifierRefus(['fichier' => 'import.modele_ancien']);

        $this->envoyerFichier($this->xlsx($entetes, null));
        self::assertStringContainsString('ne vient pas du modèle', implode('', $this->messages()));
    }

    #[TestWith(["matricule;nom;ordre\r\nA;École;Public\r\n"])]
    #[TestWith(["\u{FEFF}matricule,nom,ordre\nA,École,Public\n"])]
    #[TestWith(["matricule\tnom\tordre\nA\tÉcole\tPublic\n"])]
    #[TestWith(["matricule;nom;ordre\nA;\xC9cole;Public\n"])]
    public function testCsv(string $contenu): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyerFichier($this->csv($contenu), 'liste.csv');
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        self::assertSame([['matricule', 'nom', 'ordre'], ['A', 'École', 'Public']], [$this->colonne('colonnes', 'champ'), $this->colonne('colonnes', 'exemple')]);
        self::assertSame(["Type d'enseignement"], $this->lu('manquantes'));
    }

    public function testFichiersRefuses(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyerFichier(null);
        $this->verifierRefus(['fichier' => 'fichier.requis']);
        $this->envoyerFichier($this->csv('%PDF-1.4'), 'liste.pdf');
        $this->verifierRefus(['fichier' => 'import.format']);
        $this->envoyerFichier(\dirname(__DIR__, 2).'/ressources/attestation/gabarit-provisoire.docx', 'liste.xlsx');
        $this->verifierRefus(['fichier' => 'import.format']);
        $this->envoyerFichier($this->xlsx([[]], null));
        $this->verifierRefus(['fichier' => 'import.vide']);
        // Archive dont une feuille est abîmée.
        $source = new \ZipArchive();
        $source->open($this->xlsx([['matricule']]));
        $archive = new \ZipArchive();
        $archive->open($abime = $this->csv(''), \ZipArchive::OVERWRITE);
        for ($i = 0; $i < $source->numFiles; ++$i) {
            $nom = (string) $source->getNameIndex($i);
            $archive->addFromString($nom, 'xl/worksheets/sheet1.xml' === $nom ? '<worksheet><sheetData><row>' : (string) $source->getFromIndex($i));
        }
        self::assertTrue($archive->close());
        $source->close();
        $this->envoyerFichier($abime);
        $this->verifierRefus(['fichier' => 'import.illisible']);
        self::assertSame(0, $this->em()->getRepository(ImportLot::class)->count());
    }

    public function testCorrespondanceChoisieParLUtilisateur(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyerFichier($this->xlsx([['N°', 'Dénomination', 'ordre', 'type_enseignement', 'Ville']]));
        $adresse = self::IMPORTS.'/'.$this->idRecu().'/correspondance';
        self::assertSame(['Matricule', "Nom de l'établissement"], $this->lu('manquantes'));

        $this->envoyer('PUT', $adresse, ['colonnes' => [0 => 'matricule', 1 => 'nom', 2 => 'ordre', 3 => 'type_enseignement']]);
        self::assertResponseIsSuccessful();
        self::assertSame([['matricule', 'nom', 'ordre', 'type_enseignement', null], []], [$this->colonne('colonnes', 'champ'), $this->lu('manquantes')]);

        $this->envoyer('PUT', $adresse, ['colonnes' => [0 => 'nom', 1 => 'nom', 2 => 'inconnu', 9 => 'ville']]);
        $this->verifierRefus(['colonnes[1]' => 'import.colonne_en_double', 'colonnes[2]' => 'referentiel.valeur_inconnue', 'colonnes[9]' => 'referentiel.valeur_inconnue']);
        $this->envoyer('PUT', $adresse, ['colonnes' => 'x']);
        self::assertResponseStatusCodeSame(400);
    }

    /** Le fichier contient des données personnelles : seuls son auteur et le super-administrateur le voient. */
    public function testChacunSesImports(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyerFichier($this->xlsx([['matricule']]));
        $adresse = self::IMPORTS.'/'.$this->idRecu();
        $this->client->request('GET', self::IMPORTS);
        self::assertCount(1, $this->corps());

        $this->agir(Role::Directeur, 'DESG/PRIVE');
        $this->client->request('GET', self::IMPORTS);
        self::assertSame([], $this->corps());
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(404);
        $this->envoyer('PUT', "$adresse/correspondance", ['colonnes' => []]);
        self::assertResponseStatusCodeSame(404);

        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        $this->agir(Role::Agent, 'DESG');
        foreach ([self::IMPORTS, $adresse] as $refusee) {
            $this->client->request('GET', $refusee);
            self::assertResponseStatusCodeSame(403);
        }
        $this->envoyerFichier($this->xlsx([['matricule']]));
        self::assertResponseStatusCodeSame(403);
    }

    /** @return list<string> */
    private function messages(): array
    {
        $messages = $this->lu('avertissements');

        return \is_array($messages) ? array_values(array_filter($messages, is_string(...))) : [];
    }
}
