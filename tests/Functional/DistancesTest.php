<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** US-095 : distances à vol d'oiseau. */
final class DistancesTest extends ApiTestCase
{
    use JeuEtablissements;

    private const string DISTANCES = '/api/distances';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /** CA : les cinq cas de référence, à 10 m près. */
    public function testCasDeReference(): void
    {
        $this->agir(Role::Consultation, 'DESG');
        $flux = fopen(\dirname(__DIR__, 2).'/referentiels/tests/distances_cases.csv', 'r') ?: self::fail();
        $entetes = array_map(strval(...), fgetcsv($flux, escape: '') ?: []);
        $cas = 0;
        while (false !== $ligne = fgetcsv($flux, escape: '')) {
            $l = array_combine($entetes, array_map(strval(...), $ligne));
            $this->envoyer('POST', self::DISTANCES, ['points' => [
                ['latitude' => (float) $l['lat_a'], 'longitude' => (float) $l['lon_a']], ['latitude' => (float) $l['lat_b'], 'longitude' => (float) $l['lon_b']],
            ]]);
            self::assertResponseIsSuccessful();
            $total = $this->lu('total');
            self::assertIsInt($total);
            self::assertEqualsWithDelta((float) $l['distance_km_attendue'] * 1000, $total, 10, $l['id']);
            ++$cas;
        }
        self::assertSame(5, $cas);
    }

    public function testTrajetEntreEtablissementsEtPoints(): void
    {
        $a = $this->placer($this->creerFiche(nom: 'A'), 3.848, 11.5021);
        $b = $this->placer($this->creerFiche(nom: 'B'), 3.857, 11.5021);
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::DISTANCES, ['points' => [['etablissement' => $a->getId()], ['etablissement' => $b->getId()], ['latitude' => 3.848, 'longitude' => 11.5021]]]);
        self::assertSame([['A', 'B', null], [1001, 1001], 2002], [$this->colonne('points', 'nom'), $this->lu('segments'), $this->lu('total')]);
        self::assertSame([['Général', null], ['Public', null], ['Ouvert et fonctionnel', null]], array_map(fn (string $c): array => [$this->lu("points.0.$c"), $this->lu("points.2.$c")], ['type', 'ordre', 'statut']));

        $this->envoyer('POST', self::DISTANCES, ['points' => [['etablissement' => 0], ['etablissement' => $a->getId()]]]);
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('POST', self::DISTANCES, ['points' => [['etablissement' => $a->getId()]]]);
        $this->verifierRefus(['points' => 'distance.deux_points']);
        $this->envoyer('POST', self::DISTANCES, ['points' => [['etablissement' => $a->getId()], ['latitude' => 3]]]);
        $this->verifierRefus(['points[1]' => 'distance.point_incomplet']);
    }

    public function testMatriceEtExport(): void
    {
        $ids = [];
        foreach (['A' => 3.848, '=B' => 3.857, 'C' => 3.866] as $nom => $latitude) {
            $ids[] = $this->placer($this->creerFiche(nom: $nom), $latitude, 11.5021)->getId();
        }
        $compte = $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::DISTANCES.'/matrice', ['etablissements' => $ids]);
        self::assertSame(['A', '=B', 'C'], $this->colonne('etablissements', 'nom'));
        self::assertSame([[0, 1001, 2002], [1001, 0, 1001], [2002, 1001, 0]], $this->lu('distances'));

        $this->envoyer('POST', self::DISTANCES.'/matrice.csv', ['etablissements' => $ids]);
        self::assertResponseIsSuccessful();
        self::assertSame("\u{FEFF}Établissement;Matricule;A;=B;C\r\nA;;0;1,001;2,002\r\n'=B;;1,001;0;1,001\r\nC;;2,002;1,001;0\r\n", str_replace(['"', "'=B;C"], ['', '=B;C'], (string) $this->client->getResponse()->getContent()));
        $this->envoyer('POST', self::DISTANCES.'/matrice.xlsx', ['etablissements' => $ids]);
        $chemin = tempnam(sys_get_temp_dir(), 'test') ?: self::fail();
        file_put_contents($chemin, $this->client->getInternalResponse()->getContent());
        $feuille = IOFactory::load($chemin, readers: [IOFactory::READER_XLSX])->getActiveSheet();
        unlink($chemin);
        self::assertSame(['=B', 2.002], [$feuille->getCell('A3')->getValueString(), $feuille->getCell('E2')->getValue()]);
        $entrees = $this->em()->getRepository(JournalAudit::class)->findBy(['action' => ActionAudit::Export, 'entite' => 'distances']);
        self::assertSame([$compte->getId(), $compte->getId()], array_map(static fn (JournalAudit $j): ?int => $j->getUtilisateurId(), $entrees));

        foreach ([[$ids[0]], range(1, 21)] as $taille) {
            $this->envoyer('POST', self::DISTANCES.'/matrice', ['etablissements' => $taille]);
            $this->verifierRefus(['etablissements' => 'distance.matrice_taille']);
        }
    }

    /** L'exception de la proximité ne vaut pas ici : hors du périmètre, rien. */
    public function testPerimetreEtRefus(): void
    {
        $ici = $this->placer($this->creerFiche(nom: 'Ici'), 3.848, 11.5021);
        $ailleurs = $this->placer($this->creerFiche('TECHNIQUE', 'Ailleurs'), 3.857, 11.5021);
        $sans = $this->creerFiche(nom: 'Sans position');
        $this->agir(Role::Agent, 'DESG');
        foreach (['distance.etablissement_inconnu' => $ailleurs, 'distance.sans_position' => $sans] as $cle => $autre) {
            foreach (['' => ['points' => [['etablissement' => $ici->getId()], ['etablissement' => $autre->getId()]]], '/matrice' => ['etablissements' => [$ici->getId(), $autre->getId()]], '/matrice.csv' => ['etablissements' => [$ici->getId(), $autre->getId()]]] as $suite => $demande) {
                $this->envoyer('POST', self::DISTANCES.$suite, $demande);
                self::assertResponseStatusCodeSame(422);
                self::assertSame($cle, $this->lu('cle'));
            }
        }
        $this->agirPourEtablissement($ici);
        foreach ([403, 401] as $statut) {
            foreach (['', '/matrice', '/matrice.csv'] as $suite) {
                $this->envoyer('POST', self::DISTANCES.$suite, ['points' => [['latitude' => 1, 'longitude' => 1], ['latitude' => 2, 'longitude' => 2]], 'etablissements' => [1, 2]]);
                self::assertResponseStatusCodeSame($statut);
            }
            $this->client->getCookieJar()->clear();
        }
    }

    private function placer(Etablissement $fiche, float $latitude, float $longitude): Etablissement
    {
        $this->forcer($fiche, "latitude_courante = $latitude, longitude_courante = $longitude");

        return $fiche;
    }
}
