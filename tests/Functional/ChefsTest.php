<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** US-034 : RG-36. */
final class ChefsTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuEtablissements;

    private const array ANCIEN = ['nom' => ' Paul  Ancien ', 'date_prise_fonction' => '2018-09-03', 'telephone' => '+237 600 00 00 02', 'email' => 'Paul@Test.cm'];
    private const array ACTUEL = ['nom' => 'Marthe Actuelle', 'date_prise_fonction' => '2023-09-04'];
    private const array FUTUR = ['nom' => 'Jean Futur', 'date_prise_fonction' => '2027-01-04'];
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-27 12:00:00 UTC');
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PUBLIC');
    }

    /** CA : le chef en cours est calculé, l'ancien reste dans l'historique. */
    public function testChefEnCoursEtHistorique(): void
    {
        $compte = $this->agir(Role::Agent, 'DESG');
        $this->ecrire([]);
        $this->ecrire([['nom' => '']]);
        self::assertSame([], $this->lu('chefs'));

        $this->ecrire([self::ACTUEL]);
        $this->ecrire([self::ANCIEN, self::FUTUR]);
        self::assertSame(['Jean Futur', 'Marthe Actuelle', 'Paul Ancien'], $this->colonne('chefs', 'nom'));
        self::assertSame([false, true, false], $this->colonne('chefs', 'en_cours'));
        self::assertSame([null, null, 'paul@test.cm'], $this->colonne('chefs', 'email'));

        // Le jour venu, sans rien enregistrer, le suivant est en cours.
        self::mockTime('2027-01-03 23:30:00 UTC');
        $this->connecter($compte->getEmail());
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertSame([true, false, false], $this->colonne('chefs', 'en_cours'));
    }

    public function testCorriger(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire([self::ACTUEL, self::ANCIEN]);
        [$actuel, $ancien] = $this->colonne('chefs', 'id');
        $this->ecrire([['id' => $actuel, 'nom' => 'Marthe Corrigée', 'date_prise_fonction' => '2023-09-04']]);
        self::assertSame([$actuel, $ancien], $this->colonne('chefs', 'id'));
        self::assertSame(['Marthe Corrigée', 'Paul Ancien'], $this->colonne('chefs', 'nom'));

        $this->envoyer('PUT', $this->adresse(), ['chefs' => [['id' => $actuel, 'nom' => 'X', 'date_prise_fonction' => '2018-09-03']]]);
        $this->verifierRefus(['chefs[0].date_prise_fonction' => 'chef.date_deja_prise']);
    }

    /**
     * @param list<array<string, mixed>> $chefs
     * @param array<string, string>      $refus
     */
    #[TestWith([[['nom' => 'X']], ['chefs[0].date_prise_fonction' => 'referentiel.requis']])]
    #[TestWith([[['date_prise_fonction' => '2023-09-04']], ['chefs[0].nom' => 'referentiel.requis']])]
    #[TestWith([[self::ACTUEL, ['nom' => 'X', 'date_prise_fonction' => '2023-09-04']], ['chefs[1].date_prise_fonction' => 'chef.date_deja_prise']])]
    #[TestWith([[['id' => 999999, 'nom' => 'X', 'date_prise_fonction' => '2023-09-04']], ['chefs[0]' => 'referentiel.valeur_inconnue']])]
    #[TestWith([[[...self::ACTUEL, 'telephone' => 'abc']], ['chefs[0].telephone' => 'utilisateur.telephone']])]
    public function testRefusDeSaisie(array $chefs, array $refus): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', $this->adresse(), ['chefs' => $chefs]);
        $this->verifierRefus($refus);
        self::assertSame(0, $this->em()->getRepository(ChefEtablissement::class)->count());
    }

    /** docs/03 §3 bis : l'établissement ajoute un nouveau chef, il ne corrige pas les précédents. */
    public function testCompteEtablissement(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire([self::ANCIEN]);
        $ancien = $this->colonne('chefs', 'id')[0];

        $this->agirPourEtablissement($this->fiche);
        $this->ecrire([self::ACTUEL]);
        self::assertSame(['Marthe Actuelle', 'Paul Ancien'], $this->colonne('chefs', 'nom'));
        self::assertTrue($this->lu('droits.chefs'));
        $this->envoyer('PUT', $this->adresse(), ['chefs' => [['id' => $ancien, 'nom' => 'X', 'date_prise_fonction' => '2018-09-03']]]);
        self::assertResponseStatusCodeSame(403);

        $autre = $this->creerFiche('GENERAL/PUBLIC', 'Autre');
        $this->envoyer('PUT', self::ADRESSE.'/'.$autre->getId().'/chefs', ['chefs' => [self::ACTUEL]]);
        self::assertResponseStatusCodeSame(404);
    }

    #[TestWith([Role::Agent, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Directeur, '*', 403])]
    #[TestWith([Role::Agent, 'DESTP', 404])]
    public function testEcriture(Role $role, string $perimetre, int $statut): void
    {
        $this->agir($role, $perimetre);
        $this->envoyer('PUT', $this->adresse(), ['chefs' => [self::ACTUEL]]);
        self::assertResponseStatusCodeSame($statut);
    }

    public function testCachesSansAccesAuxDonneesPersonnelles(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire([self::ACTUEL]);
        $this->agir(Role::Consultation, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertNull($this->lu('chefs'));
        self::assertStringNotContainsString('Marthe', (string) $this->client->getResponse()->getContent());
    }

    /** @param list<array<string, mixed>> $chefs */
    private function ecrire(array $chefs): void
    {
        $this->envoyer('PUT', $this->adresse(), ['chefs' => $chefs]);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/chefs';
    }
}
