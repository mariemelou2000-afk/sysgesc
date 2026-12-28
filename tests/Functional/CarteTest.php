<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Etablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecherche;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-094 : carte du répertoire. */
final class CarteTest extends ApiTestCase
{
    use JeuRecherche;

    private const string CARTE = '/api/etablissements/carte';
    private const array PAYS = ['sud' => 1.6, 'nord' => 13.1, 'ouest' => 8.4, 'est' => 16.3, 'zoom' => 6];

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /**
     * CA : seuls les établissements du périmètre apparaissent.
     *
     * @param list<string> $lignes
     * @param list<string> $attendus
     */
    #[TestWith([['DESG'], ['Privé', 'Public'], 1])]
    #[TestWith([['DESG/PRIVE'], ['Privé'], 0])]
    #[TestWith([['DESTP'], ['Technique'], 0])]
    #[TestWith([['DEN'], [], 0])]
    #[TestWith([[], [], 0])]
    public function testLimiteeAuPerimetre(array $lignes, array $attendus, int $sansPosition): void
    {
        $this->placer($this->creerFiche('GENERAL/PUBLIC', 'Public'), 3.8, 11.5);
        $this->placer($this->creerFiche('GENERAL/PRIVE_LAIC', 'Privé'), 9.3, 13.4);
        $this->placer($this->creerFiche('TECHNIQUE', 'Technique'), 4.05, 9.7);
        $this->creerFiche('GENERAL/PUBLIC', 'Sans position');
        $this->agir(Role::Agent, ...$lignes);
        $this->carte();
        self::assertSame($attendus, $this->colonne('points', 'nom'));
        self::assertSame([[], \count($attendus), $sansPosition], [$this->lu('groupes'), $this->lu('localises'), $this->lu('sans_position')]);
    }

    public function testPointFiltresEtCouleur(): void
    {
        $fiche = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Privé');
        $this->placer($fiche, 3.871234, 11.52);
        $this->placer($this->creerFiche('GENERAL/PUBLIC', 'Public'), 9.3, 13.4);
        $this->agir(Role::Agent, 'DESG');
        $this->carte(recherche: ['filtre' => self::filtre('ORDRE', 'parmi', ['PRIVE_LAIC'])]);
        self::assertSame([[
            'id' => $fiche->getId(), 'nom' => 'Privé', 'matricule' => null, 'latitude' => 3.871234, 'longitude' => 11.52,
            'type' => 'Général', 'ordre' => 'Privé laïc', 'statut' => 'Ouvert et fonctionnel', 'categorie' => 'PRIVE',
        ]], $this->lu('points'));
        self::assertSame(['PUBLIC', 'PRIVE'], $this->colonne('legende'));
        self::assertEquals(['sud' => 3.871234, 'nord' => 3.871234, 'ouest' => 11.52, 'est' => 11.52], $this->lu('emprise'));
        foreach (['TYPE_ENSEIGNEMENT' => 'GENERAL', 'STATUT' => 'OUVERT_FONCTIONNEL'] as $couleur => $code) {
            $this->carte(['couleur' => $couleur], ['selection' => [$fiche->getId()]]);
            self::assertSame([$code], $this->colonne('points', 'categorie'));
            self::assertContains($code, $this->colonne('legende'));
        }
    }

    /** Hors de la vue : absent, mais compté. Trop proches : réunis, puis séparés en approchant. */
    public function testEmpriseEtRegroupement(): void
    {
        foreach ([[3.8701, 11.5201], [3.8702, 11.5202], [3.8703, 11.5203], [9.3, 13.4]] as $rang => [$latitude, $longitude]) {
            $this->placer($this->creerFiche(nom: "École $rang"), $latitude, $longitude);
        }
        $this->agir(Role::Agent, 'DESG');
        $this->carte();
        self::assertSame(['École 3'], $this->colonne('points', 'nom'));
        self::assertEquals([['nombre' => 3, 'latitude' => 3.8702, 'longitude' => 11.5202, 'emprise' => ['sud' => 3.8701, 'nord' => 3.8703, 'ouest' => 11.5201, 'est' => 11.5203]]], $this->lu('groupes'));
        $this->carte(['sud' => 3.87, 'nord' => 3.871, 'ouest' => 11.52, 'est' => 11.521, 'zoom' => 20]);
        self::assertSame(['École 0', 'École 1', 'École 2'], $this->colonne('points', 'nom'));
        self::assertSame([[], 4], [$this->lu('groupes'), $this->lu('localises')]);
    }

    public function testRefus(): void
    {
        $this->agir(Role::Agent, 'DESG');
        foreach ([['couleur' => 'NOM'], ['zoom' => 40], ['sud' => -100]] as $incorrecte) {
            $this->envoyer('POST', self::CARTE, $incorrecte + self::PAYS);
            self::assertResponseStatusCodeSame(422);
        }
        $this->agirPourEtablissement($this->creerFiche());
        $this->envoyer('POST', self::CARTE, self::PAYS);
        self::assertResponseStatusCodeSame(403);
        $this->client->getCookieJar()->clear();
        $this->envoyer('POST', self::CARTE, self::PAYS);
        self::assertResponseStatusCodeSame(401);
    }

    private function placer(Etablissement $fiche, float $latitude, float $longitude): void
    {
        $this->forcer($fiche, "latitude_courante = $latitude, longitude_courante = $longitude");
    }

    /**
     * @param array<string, mixed> $vue
     * @param array<string, mixed> $recherche
     */
    private function carte(array $vue = [], array $recherche = []): void
    {
        $this->envoyer('POST', self::CARTE, $vue + self::PAYS + ([] === $recherche ? [] : ['recherche' => $recherche]));
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }
}
