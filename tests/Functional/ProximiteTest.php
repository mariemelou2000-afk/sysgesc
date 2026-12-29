<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Acces\FiltrePerimetre;
use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Geographie\Dto\DemandeProximite;
use App\Geographie\Proximite\Centre;
use App\Geographie\Proximite\RechercheVoisins;
use App\Geographie\Proximite\TypeCentre;
use App\Recherche\Champ\Valeurs;
use App\Referentiel\Entity\SousSysteme;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** US-096 et US-097 : recherche de proximité et exception au cloisonnement. */
final class ProximiteTest extends ApiTestCase
{
    use JeuEtablissements;

    private const string PROXIMITE = '/api/proximite';
    /** 0,009° de latitude : 1 001 m. */
    private const float LATITUDE = 3.848;
    private const float LONGITUDE = 11.5021;
    private const array POINT = ['centre' => 'POINT', 'latitude' => self::LATITUDE, 'longitude' => self::LONGITUDE];

    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /** CA : un agent DESG ne reçoit aucun contact, fondateur ni lien de fiche pour un établissement DESTP. */
    public function testChampsMinimauxHorsDuPerimetre(): void
    {
        $centre = $this->placer($this->creerFiche(nom: 'Centre', arrondissement: 'YAOUNDE_1'));
        $ici = $this->placer($this->creerFiche(nom: 'Ici'), 0.001);
        $ailleurs = $this->creerFicheComplete('TECHNIQUE', 'Ailleurs');
        $ailleurs->telephone = '+237600000099';
        $this->em()->flush();
        $this->immatriculer($this->placer($ailleurs, 0.002));
        // Un dossier en cours dans une autre direction n'est pas public ; un dossier rejeté n'est nulle part.
        $this->placer($this->creerFiche('TECHNIQUE', 'Dossier en cours'), 0.003);
        $this->forcer($this->placer($this->creerFiche(nom: 'Rejeté'), 0.003), "statut_dossier = 'REJETE'");

        $compte = $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::PROXIMITE, ['centre' => 'ETABLISSEMENT', 'etablissement' => $centre->getId()]);
        self::assertResponseIsSuccessful();
        self::assertSame([['Ici', 'Ailleurs'], [false, true], 2, 1000], [$this->colonne('resultats', 'nom'), $this->colonne('resultats', 'hors_perimetre'), $this->lu('total'), $this->lu('rayon_m')]);
        self::assertSame($ici->getId(), $this->lu('resultats.0.id'));
        self::assertSame([
            'nom' => 'Ailleurs', 'matricule' => $ailleurs->getMatricule(), 'type' => 'Technique', 'ordre' => 'Public', 'secteur' => 'Public', 'sous_systeme' => 'Francophone',
            'statut' => 'Ouvert et fonctionnel', 'latitude' => 3.85, 'longitude' => self::LONGITUDE, 'distance' => 222, 'hors_perimetre' => true,
        ], $this->lu('resultats.1'));
        // L'exception n'ouvre rien d'autre.
        $this->client->request('GET', self::ADRESSE.'/'.$ailleurs->getId());
        self::assertResponseStatusCodeSame(404);

        // CA : chaque requête apparaît dans le journal.
        $entree = $this->journal(ActionAudit::Proximite)[0];
        self::assertSame([$compte->getId(), (string) $centre->getId()], [$entree->getUtilisateurId(), $entree->getEntiteId()]);
        self::assertEquals(['centre' => 'ETABLISSEMENT', 'latitude' => 3.848, 'longitude' => 11.502, 'rayon_m' => 1000, 'resultats' => 2], $entree->getApres());

        // Le centre, lui, doit être dans le périmètre : sinon, on lirait le voisinage de n'importe quelle fiche.
        $this->envoyer('POST', self::PROXIMITE, ['centre' => 'ETABLISSEMENT', 'etablissement' => $ailleurs->getId()]);
        self::assertSame([422, 'distance.etablissement_inconnu'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->agir(Role::Agent, 'DESTP');
        $this->envoyer('POST', self::PROXIMITE, self::POINT);
        self::assertSame([['Ailleurs', false], ['Dossier en cours', false]], array_map(null, $this->colonne('resultats', 'nom'), $this->colonne('resultats', 'hors_perimetre')));
    }

    public function testRefuses(): void
    {
        $fiche = $this->placer($this->creerFiche());
        $this->agirPourEtablissement($fiche);
        foreach ([403, 401] as $statut) {
            foreach ([['GET', ''], ['POST', ''], ['POST', '/export.csv']] as [$methode, $suite]) {
                $this->envoyer($methode, self::PROXIMITE.$suite, 'POST' === $methode ? self::POINT : []);
                self::assertResponseStatusCodeSame($statut);
            }
            $this->client->getCookieJar()->clear();
        }
        self::assertSame([], $this->journal(ActionAudit::Proximite));
    }

    /** CA : 61 requêtes en une minute → « trop de requêtes ». La limite suit le compte, pas l'adresse. */
    public function testLimiteDeDebit(): void
    {
        $this->agir(Role::Consultation, 'DESG');
        // L'export d'un résultat affiché ne compte pas dans la journée, mais bien dans la minute.
        $this->envoyer('POST', self::PROXIMITE, self::POINT);
        $affichee = [...self::POINT, 'jeton' => $this->lu('jeton')];
        for ($i = 1; $i < 60; ++$i) {
            $this->envoyer('POST', self::PROXIMITE.'/export.csv', $affichee);
            self::assertResponseIsSuccessful();
        }
        $this->envoyer('POST', self::PROXIMITE, self::POINT);
        self::assertSame([429, 'erreur.trop_de_requetes'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->envoyer('POST', self::PROXIMITE.'/export.csv', self::POINT);
        self::assertResponseStatusCodeSame(429);
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::PROXIMITE, self::POINT);
        self::assertResponseIsSuccessful();
    }

    /** Dix recherches par jour et par compte ; exporter le résultat affiché n'en est pas une autre. */
    public function testPlafondQuotidien(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::PROXIMITE);
        self::assertSame(10, $this->lu('restantes'));
        // Refusée avant de chercher : elle ne compte pas.
        $this->envoyer('POST', self::PROXIMITE, [...self::POINT, 'rayon_m' => 1]);
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('POST', self::PROXIMITE, self::POINT);
        self::assertSame(9, $this->lu('restantes'));
        $affichee = [...self::POINT, 'jeton' => $this->lu('jeton')];
        foreach ([[$affichee, 9], [self::POINT, 8], [['jeton' => 'faux'] + $affichee, 7], [['latitude' => 3.9] + $affichee, 6]] as [$demande, $restantes]) {
            $this->envoyer('POST', self::PROXIMITE.'/export.csv', $demande);
            self::assertResponseIsSuccessful();
            $this->client->request('GET', self::PROXIMITE);
            self::assertSame($restantes, $this->lu('restantes'));
        }
        for ($i = 0; $i < 6; ++$i) {
            $this->envoyer('POST', self::PROXIMITE, self::POINT);
            self::assertResponseIsSuccessful();
        }
        foreach (['', '/export.xlsx'] as $suite) {
            $this->envoyer('POST', self::PROXIMITE.$suite, self::POINT);
            self::assertSame([429, 'proximite.plafond_quotidien'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        }
        self::assertStringContainsString('10', (string) json_encode($this->lu('message')));
        $this->envoyer('POST', self::PROXIMITE.'/export.csv', $affichee);
        self::assertResponseIsSuccessful();
        // Le jeton d'un compte ne sert pas à un autre, qui a son propre plafond.
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyer('POST', self::PROXIMITE.'/export.csv', $affichee);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', self::PROXIMITE);
        self::assertSame(9, $this->lu('restantes'));
    }

    /** CA : un point exactement sur le rayon est inclus ; sans position, un établissement est compté, pas listé. */
    public function testRayonEtSansPosition(): void
    {
        $this->placer($this->creerFiche(nom: 'Même point', arrondissement: 'YAOUNDE_1'));
        $this->placer($this->creerFiche(nom: 'Au bord', arrondissement: 'YAOUNDE_1'), 0.009);
        $this->creerFiche(nom: 'Même arrondissement', arrondissement: 'YAOUNDE_1');
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Même département', 'YAOUNDE_2');
        $this->creerFiche(nom: 'Autre région', arrondissement: 'DOUALA_1');
        $this->agir(Role::Directeur, 'DESG');
        foreach ([1001 => [0, 1001], 1000 => [0]] as $rayon => $distances) {
            $this->envoyer('POST', self::PROXIMITE, [...self::POINT, 'rayon_m' => $rayon]);
            self::assertSame($distances, $this->colonne('resultats', 'distance'));
        }
        self::assertSame(['approximatif' => true, 'arrondissement' => 'Yaoundé 1', 'nombre_arrondissement' => 1, 'departement' => 'Mfoundi', 'nombre_departement' => 2], $this->lu('sans_position'));
        $this->envoyer('POST', self::PROXIMITE, [...self::POINT, 'secteurs' => ['PRIVE']]);
        self::assertSame([[], 0, 1], [$this->lu('resultats'), $this->lu('sans_position.nombre_arrondissement'), $this->lu('sans_position.nombre_departement')]);

        foreach ([99, 50001] as $rayon) {
            $this->envoyer('POST', self::PROXIMITE, [...self::POINT, 'rayon_m' => $rayon]);
            self::assertSame([422, 'proximite.rayon'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        }
        foreach ([['centre' => 'POINT', 'latitude' => 3], ['centre' => 'ETABLISSEMENT'] + self::POINT] as $demande) {
            $this->envoyer('POST', self::PROXIMITE, $demande);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['proximite.centre_incomplet'], array_column((array) $this->corps()['violations'], 'cle'));
        }
    }

    /** RG-109, et filtres sur les seuls champs visibles partout. */
    public function testFiltres(): void
    {
        $this->forcer($this->placer($this->creerFiche(nom: 'Clandestin')), "statut_id = (SELECT id FROM statut_etablissement WHERE code = 'CLANDESTIN')");
        $anglophone = $this->placer($this->creerFiche('GENERAL/PRIVE_LAIC', 'Anglophone'), 0.001);
        $anglophone->sousSysteme = $this->element(SousSysteme::class, 'ANGLOPHONE');
        $this->em()->flush();
        $this->immatriculer($this->placer($this->creerFiche('TECHNIQUE', 'Technique'), 0.002));
        $this->agir(Role::Agent, 'DESG');
        foreach ([
            [[], ['Anglophone', 'Technique']],
            [['inactifs' => true], ['Clandestin', 'Anglophone', 'Technique']],
            [['inactifs' => true, 'statuts' => ['CLANDESTIN']], ['Clandestin']],
            [['statuts' => ['CLANDESTIN']], ['Clandestin']],
            [['secteurs' => ['PUBLIC']], ['Technique']],
            [['ordres' => ['PRIVE_LAIC'], 'types' => ['GENERAL', 'TECHNIQUE'], 'sous_systemes' => ['ANGLOPHONE']], ['Anglophone']],
        ] as [$filtres, $attendus]) {
            $this->envoyer('POST', self::PROXIMITE, [...self::POINT, ...$filtres]);
            self::assertSame($attendus, $this->colonne('resultats', 'nom'));
        }
        $this->envoyer('POST', self::PROXIMITE, [...self::POINT, 'types' => ['INCONNU']]);
        self::assertSame([422, 'recherche.valeur_inconnue'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);

        $this->client->request('GET', self::PROXIMITE);
        self::assertSame([100, 1000, 50000], [$this->lu('rayon_minimum_m'), $this->lu('rayon_defaut_m'), $this->lu('rayon_maximum_m')]);
        self::assertSame([['PUBLIC', 'PRIVE'], ['Clandestin']], [$this->colonne('filtres.secteurs'), $this->lu('statuts_ecartes')]);

        // Réglable dans l'administration des listes.
        $this->em()->getConnection()->executeStatement('UPDATE statut_etablissement SET exclu_proximite = 0');
        $this->envoyer('POST', self::PROXIMITE, self::POINT);
        self::assertSame(['Clandestin', 'Anglophone', 'Technique'], $this->colonne('resultats', 'nom'));
    }

    /** CA : la position de l'utilisateur n'est jamais stockée. */
    public function testMaPosition(): void
    {
        $this->placer($this->creerFiche(nom: 'Voisin', arrondissement: 'YAOUNDE_1'), 0.001);
        $this->agir(Role::Agent, 'DESG');
        $ici = [...self::POINT, 'centre' => 'MA_POSITION'];
        $this->envoyer('POST', self::PROXIMITE, $ici);
        self::assertSame([['Voisin'], true, null], [$this->colonne('resultats', 'nom'), $this->lu('sans_position.approximatif'), $this->lu('centre')]);
        $this->envoyer('POST', self::PROXIMITE.'/export.csv', $ici);
        $csv = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Ma position', $csv);
        self::assertStringNotContainsString('3,848', $csv);
        self::assertEquals(['centre' => 'MA_POSITION', 'arrondissement' => 'YAOUNDE_1', 'rayon_m' => 1000, 'resultats' => 1], $this->journal(ActionAudit::Proximite)[0]->getApres());
        self::assertEquals(['centre' => 'MA_POSITION', 'arrondissement' => 'YAOUNDE_1', 'rayon_m' => 1000, 'resultats' => 1, 'format' => 'csv'], $this->journal(ActionAudit::Export)[0]->getApres());
    }

    /** Export minimal, avec le centre, le rayon et la date. */
    public function testExport(): void
    {
        $this->immatriculer($this->placer($this->creerFiche('TECHNIQUE', '=Ailleurs', 'YAOUNDE_1'), 0.001));
        $this->placer($this->creerFiche(nom: 'Ici', arrondissement: 'YAOUNDE_1'), 0.002);
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::PROXIMITE.'/export.csv', [...self::POINT, 'types' => ['TECHNIQUE', 'GENERAL'], 'secteurs' => ['PUBLIC']]);
        self::assertResponseIsSuccessful();
        $lignes = array_map(static fn (string $l): array => str_getcsv($l, ';', escape: ''), explode("\r\n", trim(substr((string) $this->client->getResponse()->getContent(), 3))));
        self::assertSame(['Nom', 'Matricule', "Type d'enseignement", 'Ordre', 'Secteur', 'Sous-système', 'Statut', 'Latitude', 'Longitude', 'Distance (m)', 'Dans votre périmètre', 'Centre', 'Rayon (m)', 'Établissements trouvés', 'Lignes de ce fichier (les plus proches)', 'Filtres', 'Statuts écartés', 'Date', 'Arrondissement', "Sans position dans l'arrondissement", 'Sans position dans le département'], $lignes[0]);
        self::assertSame(["'=Ailleurs", '111', 'Non', '3.848 ; 11.5021', '1000'], [$lignes[1][0], $lignes[1][9], $lignes[1][10], $lignes[1][11], $lignes[1][12]]);
        self::assertSame(['Ici', 'Oui'], [$lignes[2][0], $lignes[2][10]]);
        self::assertSame(['2', '2', "Secteur : Public ; Type d'enseignement : Général, Technique", 'Clandestin'], \array_slice($lignes[1], 13, 4));
        self::assertSame("Yaoundé 1, estimé d'après l'établissement localisé le plus proche", $lignes[1][18]);

        $this->envoyer('POST', self::PROXIMITE.'/export.xlsx', self::POINT);
        $chemin = tempnam(sys_get_temp_dir(), 'test') ?: self::fail();
        file_put_contents($chemin, $this->client->getInternalResponse()->getContent());
        $classeur = IOFactory::load($chemin, readers: [IOFactory::READER_XLSX]);
        unlink($chemin);
        self::assertSame(['Voisins', 'Critères'], $classeur->getSheetNames());
        self::assertSame(['=Ailleurs', '3.848 ; 11.5021', 1000], [$classeur->getSheet(0)->getCell('A2')->getValueString(), $classeur->getSheet(1)->getCell('B2')->getValueString(), $classeur->getSheet(1)->getCell('B3')->getValue()]);
    }

    /** Les plus proches seulement, avec le nombre total. */
    public function testPlafond(): void
    {
        foreach ([0.002, 0.001, 0.003] as $ecart) {
            $this->placer($this->creerFiche(nom: "À $ecart"), $ecart);
        }
        $compte = $this->agir(Role::Agent, 'DESG');
        $conteneur = self::getContainer();
        $recherche = new RechercheVoisins($this->em(), $conteneur->get(FiltrePerimetre::class), $conteneur->get(Valeurs::class), 2);
        $trouves = $recherche->chercher(new Centre(TypeCentre::Point, self::LATITUDE, self::LONGITUDE), 1000, new DemandeProximite(TypeCentre::Point), $compte);
        self::assertSame([['À 0.001', 'À 0.002'], 3], [array_column($trouves->voisins, 'nom'), $trouves->total]);
    }

    private function placer(Etablissement $fiche, float $ecart = 0): Etablissement
    {
        $this->forcer($fiche, 'latitude_courante = '.(self::LATITUDE + $ecart).', longitude_courante = '.self::LONGITUDE);

        return $fiche;
    }

    private function immatriculer(Etablissement $fiche): Etablissement
    {
        $this->forcer($fiche, \sprintf("matricule = '2FA1TSFJP1%04d099', statut_dossier = 'VALIDE'", ++$this->numero));

        return $fiche;
    }

    /** @return list<JournalAudit> */
    private function journal(ActionAudit $action): array
    {
        return $this->em()->getRepository(JournalAudit::class)->findBy(['action' => $action, 'entite' => 'proximite'], ['id' => 'ASC']);
    }
}
