<?php

declare(strict_types=1);

namespace App\Tests\Recette;

use App\Import\Modele\Colonne;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecette;
use App\Tests\JeuRecherche;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** US-084, scénarios 5 à 7, 9 et 10 de docs/11. */
final class ConsultationTest extends ApiTestCase
{
    use JeuRecette;
    use JeuRecherche;
    use JeuTraitements;

    private const array YAOUNDE = ['latitude' => 3.8667, 'longitude' => 11.5167];

    /** Le « sous-directeur » est un responsable limité à un secteur (docs/03). */
    public function testScenario5Cloisonnement(): void
    {
        $prive = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Collège Privé');
        $public = $this->creerFiche('GENERAL/PUBLIC', 'Lycée Public');
        $technique = $this->creerFiche('TECHNIQUE/PRIVE_LAIC', 'Collège Technique');
        $this->agir(Role::Responsable, 'DESG/PRIVE');
        self::assertSame(['Collège Privé'], $this->rechercher());
        $this->lire(self::ADRESSE.'/'.$prive->getId());
        foreach ([$public, $technique] as $cachee) {
            $this->client->request('GET', self::ADRESSE.'/'.$cachee->getId());
            self::assertResponseStatusCodeSame(404);
            $this->envoyer('PUT', self::ADRESSE.'/'.$cachee->getId().'/contacts', ['telephone' => '600000001']);
            self::assertResponseStatusCodeSame(404);
        }
        $this->envoyer('POST', '/api/exports', ['format' => 'csv', 'recherche' => ['selection' => [$public->getId(), $technique->getId()]]]);
        self::assertResponseStatusCodeSame(422, 'l’export suit le même périmètre');
    }

    /** 500 lignes : 475 bonnes, 20 anomalies, 5 hors périmètre. */
    public function testScenario6Import(): void
    {
        $this->agir(Role::Directeur, 'DESG/PRIVE');
        $modele = $this->telechargerModele();
        $feuille = array_find($modele->getAllSheets(), static fn (Worksheet $f): bool => str_starts_with($f->getCell('A1')->getValueString(), 'Matricule')) ?? self::fail('Feuille absente.');
        $rangs = array_flip(array_column(Colonne::cases(), 'value'));
        for ($i = 1; $i <= 500; ++$i) {
            $numero = str_pad((string) (3000 + $i), 4, '0', \STR_PAD_LEFT);
            $ligne = self::ligne(['matricule' => "5EM2GSFD10{$numero}099", 'nom' => "Collège $i", 'ordre' => 'Privé laïc', 'arrondissement' => 'Okola', 'departement' => 'Lekie']);
            if ($i > 495) { // Hors périmètre : public.
                $ligne = [...$ligne, 'ordre' => 'Public', 'matricule' => "5EM1GSFD10{$numero}099"];
            } elseif ($i > 475) { // Anomalies : arrondissement ou type inconnu, nom absent, matricule absent.
                $ligne = [...$ligne, ...[['arrondissement' => 'Nulle part'], ['sous_systeme' => 'Martien'], ['nom' => ''], ['ordre' => 'Inconnu']][$i % 4]];
            }
            foreach ($ligne as $colonne => $valeur) {
                $feuille->setCellValueExplicit([$rangs[$colonne] + 1, $i + 1], $valeur, DataType::TYPE_STRING);
            }
        }
        $chemin = tempnam(sys_get_temp_dir(), 'recette') ?: self::fail();
        IOFactory::createWriter($modele, 'Xlsx')->save($chemin);

        for ($passage = 1; $passage <= 2; ++$passage) {
            $this->agir(Role::Directeur, 'DESG/PRIVE');
            $this->envoyerFichier($chemin, "Répertoire $passage.xlsx");
            $this->reussir('dépôt');
            $adresse = self::IMPORTS.'/'.$this->idRecu();
            $this->lancer($adresse, 'simulation');
            $this->lancer($adresse, 'execution');
            self::assertSame(475, $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM etablissement'), 'aucun doublon');
            self::assertSame(1 === $passage ? 475 : 0, $this->compteurs()['CREEE'] ?? 0);
            self::assertSame(25, $this->compteurs()['ERREUR'] ?? 0, '20 anomalies et 5 lignes hors périmètre');
            self::assertCount(5, array_filter($this->lignes($adresse, 'ERREUR'), static fn (array $l): bool => str_contains(self::textes($l['erreurs'] ?? []), 'périmètre')));
            $this->client->request('GET', "$adresse/rapport.xlsx");
            self::assertResponseIsSuccessful();
        }
        unlink($chemin);

        $this->agir(Role::SuperAdmin);
        $this->lire('/api/admin/sequence');
        self::assertSame(3475, $this->lu('proposition.valeur'));
        $this->envoyer('PUT', '/api/admin/sequence/import', ['valeur' => 3475, 'confirmation' => true]);
        $this->reussir('séquence');
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $id = $this->saisirDossier('Collège Nouveau', 'PRIVE_LAIC', '5EM');
        $this->agir(Role::Responsable, 'DESG/PRIVE');
        self::assertSame('5EM2GSFD103476126', $this->validerDossier($id));
    }

    public function testScenario7PositionEtPhotos(): void
    {
        $fiche = $this->creerFiche('GENERAL/PUBLIC', 'Lycée Illustré');
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $auteur = $this->agirPourEtablissement($fiche);
        $this->envoyer('PUT', "$adresse/position", self::YAOUNDE);
        $this->reussir('position');
        foreach (['Cour', 'Floue'] as $legende) {
            $this->photographier($adresse, $legende);
        }

        $this->agir(Role::Agent, 'DESG');
        $this->lire($adresse);
        self::assertNull($this->lu('position'), 'en attente');
        $position = $this->lu('positions.0.id');
        self::assertIsInt($position);
        [$cour, $floue] = $this->colonne('medias', 'id');
        self::assertTrue(\is_int($cour) && \is_int($floue));
        $this->envoyer('POST', "$adresse/positions/$position/validation");
        $this->reussir('validation');
        self::assertSame(self::YAOUNDE, $this->lu('position'));
        $this->envoyer('POST', "$adresse/medias/$cour/validation");
        $this->reussir('photo');
        $this->envoyer('POST', "$adresse/medias/$floue/rejet", ['motif' => '']);
        self::assertResponseStatusCodeSame(422, 'motif obligatoire');
        $this->envoyer('POST', "$adresse/medias/$floue/rejet", ['motif' => 'Photo floue']);
        $this->reussir('rejet');
        $types = array_map(static fn (Notification $n): string => $n->getType(), $this->em()->getRepository(Notification::class)->findBy(['destinataire' => $auteur->getId()]));
        foreach (['GPS_VALIDEE', 'MEDIA_REJETE'] as $attendu) {
            self::assertContains($attendu, $types);
        }
        $this->agir(Role::Consultation, 'DESG');
        $this->lire($adresse);
        self::assertSame([$cour], $this->colonne('medias', 'id'), 'seule la photo validée est visible');
    }

    public function testScenario9ConsultationEtProximite(): void
    {
        foreach (['Complet' => 3, 'Sans infirmerie' => 2, 'Sans aire' => 1] as $nom => $equipements) {
            $fiche = $this->creerFiche('GENERAL/PRIVE_LAIC', $nom, '5EM');
            $this->placer((int) $fiche->getId(), 4.15 + $equipements / 10, 11.35);
            $this->installer($fiche, 'BIBLIOTHEQUE');
            if ($equipements >= 2) {
                $this->repondre($fiche, 'AIRES_JEU', true);
            }
            if (3 === $equipements) {
                $this->installer($fiche, 'INFIRMERIE');
            }
        }
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $filtre = self::groupe('ET', self::filtre('COMMODITE_AIRES_JEU', 'oui'), self::filtre('LOCAL_INFIRMERIE', 'oui'), self::filtre('LOCAL_BIBLIOTHEQUE', 'oui'), self::filtre('DEPARTEMENT', 'parmi', ['5E']));
        self::assertSame(['Complet'], $this->rechercher($filtre));
        $this->envoyer('POST', self::ADRESSE.'/carte', ['filtre' => $filtre, 'sud' => 1.6, 'nord' => 13.1, 'ouest' => 8.4, 'est' => 16.3, 'zoom' => 9]);
        $this->reussir('carte');
        self::assertStringContainsString('Complet', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('Sans aire', (string) $this->client->getResponse()->getContent());
        $this->envoyer('POST', '/api/exports', ['format' => 'xlsx', 'recherche' => ['filtre' => $filtre, 'colonnes' => ['NOM']]]);
        $this->reussir('export');
        $this->client->request('GET', '/api/exports/'.$this->idRecu().'/fichier');
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $reponse);
        self::assertSame('Complet', $this->texteCellule($reponse->getFile()->getPathname()));

        // Autour de soi, à 1 km, puis à la saisie d'une position : une autre direction apparaît, avec les champs minimaux.
        $this->initialiserSequence(10);
        $this->agir(Role::Agent, 'DESTP');
        $technique = $this->saisirDossier('Lycée Technique', 'PUBLIC', '5LC', type: 'TECHNIQUE', natures: ['INDUSTRIEL']);
        $this->agir(Role::Responsable, 'DESTP');
        $this->validerDossier($technique);
        $this->placer($technique, 3.8667, 11.5167);
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->envoyer('POST', '/api/proximite', ['centre' => 'MA_POSITION', 'rayon_m' => 1000, ...self::YAOUNDE]);
        $this->reussir('proximité');
        self::assertSame([['Lycée Technique'], [true]], [$this->colonne('resultats', 'nom'), $this->colonne('resultats', 'hors_perimetre')]);

        $adresse = self::ADRESSE.'/'.$this->saisirDossier('Collège Nouveau', 'PRIVE_LAIC', '5LC', soumettre: false);
        $this->envoyer('PUT', "$adresse/position", ['latitude' => 3.868] + self::YAOUNDE);
        $this->reussir('position');
        $this->envoyer('POST', "$adresse/dossier/soumission");
        $this->reussir('soumission');
        $this->agir(Role::Responsable, 'DESG/PRIVE');
        $this->lire("$adresse/proximite");
        self::assertSame(['Lycée Technique'], $this->colonne('verification.resultats', 'nom'), 'le validateur voit le résultat');
        $voisin = (array) $this->lu('verification.resultats.0');
        foreach (['telephone', 'email', 'fondateur'] as $prive) {
            self::assertArrayNotHasKey($prive, $voisin);
        }
    }

    public function testScenario10EnseignementNormal(): void
    {
        $listes = '/api/admin/referentiels';
        $famille = $this->idDe(FamilleNiveau::class, 'NORMAL');
        $this->agir(Role::Directeur, 'DEN');
        $this->envoyer('POST', "$listes/niveau/elements", ['code' => 'N_AN4', 'libelle_fr' => '4ème année', 'libelle_en' => '4th year', 'champs' => ['famille_niveau' => $famille]]);
        $this->reussir('niveau');
        $this->envoyer('POST', "$listes/option_niveau/elements", ['code' => 'MATERNELLE', 'libelle_fr' => 'Maternelle', 'libelle_en' => 'Nursery', 'champs' => ['famille_niveau' => $famille]]);
        $this->reussir('option');
        $this->envoyer('POST', "$listes/niveau/elements", ['code' => 'T_X', 'libelle_fr' => 'X', 'libelle_en' => 'X', 'champs' => ['famille_niveau' => $this->idDe(FamilleNiveau::class, 'TECHNIQUE')]]);
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 422], 'pas le technique');
        $this->envoyer('POST', "$listes/specialite/elements", ['code' => 'X', 'libelle_fr' => 'X', 'libelle_en' => 'X', 'champs' => ['acronyme_fr' => 'X']]);
        self::assertResponseStatusCodeSame(403);

        $fiche = $this->creerFiche('NORMAL/PUBLIC/NORMAL_GENERAL', 'ENIEG de Yaoundé');
        $this->agirPourEtablissement($fiche);
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/classes', ['classes' => [['niveau' => $this->idDe(Niveau::class, 'N_AN4'), 'option' => $this->idDe(OptionNiveau::class, 'MATERNELLE')]]]);
        $this->reussir('classe');
        self::assertStringContainsString('Maternelle', (string) $this->client->getResponse()->getContent());
    }

    private function placer(int $id, float $latitude, float $longitude): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET latitude_courante = ?, longitude_courante = ?, arrondissement_id = COALESCE(arrondissement_id, ?) WHERE id = ?', [$latitude, $longitude, $this->idDe(Arrondissement::class, '5LC'), $id]);
    }

    private function photographier(string $adresse, string $legende): void
    {
        $image = imagecreatetruecolor(640, 480) ?: self::fail();
        imagefill($image, 0, 0, (int) imagecolorallocate($image, \strlen($legende) * 20 % 256, 90, 60));
        $chemin = tempnam(sys_get_temp_dir(), 'photo') ?: self::fail();
        imagejpeg($image, $chemin);
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', "$adresse/medias", ['categorie_media' => (string) $this->idDe(CategorieMedia::class, 'GALERIE'), 'legende' => $legende], ['fichier' => new UploadedFile($chemin, 'photo.jpg', 'image/jpeg', test: true)], ['HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json']);
        $this->reussir('photo');
    }

    private function texteCellule(string $chemin): string
    {
        return IOFactory::load($chemin, readers: [IOFactory::READER_XLSX])->getSheet(0)->getCell('A2')->getValueString();
    }
}
