<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;

/** Modifications simultanées d'une fiche, et trace de chaque rubrique dans l'audit. */
final class RubriquesTest extends ApiTestCase
{
    use JeuEtablissements;

    private const array ACTE = ['creation' => ['reference' => 'N° 1', 'date' => '2001-09-03']];
    private const array CHEF = ['chefs' => [['nom' => 'Marthe Test', 'date_prise_fonction' => '2023-09-04']]];

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PUBLIC');
        $this->agir(Role::Agent, 'DESG');
    }

    public function testUneRubriqueChangeeEntreTempsNEstPasEcrasee(): void
    {
        $lues = $this->empreintes();
        $this->ecrire('contacts', ['telephone' => '600000001'], $lues['contacts']);
        self::assertResponseIsSuccessful();

        // Un second écran, ouvert avant cette modification.
        $this->ecrire('contacts', ['telephone' => '600000002'], $lues['contacts']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('etablissement.modifie_ailleurs', $this->lu('cle'));
        $actuelles = $this->empreintes();
        self::assertSame('600000001', $this->lu('contacts.telephone'));

        // Une autre rubrique n'est pas gênée ; la même passe une fois relue.
        $this->ecrire('localisation', ['ville' => 'Mbalmayo'], $lues['localisation']);
        self::assertResponseIsSuccessful();
        $this->ecrire('contacts', ['telephone' => '600000002'], $actuelles['contacts']);
        self::assertResponseIsSuccessful();
        self::assertSame('600000002', $this->lu('contacts.telephone'));
    }

    /** Une création faite en double, depuis deux écrans, est refusée aussi. */
    public function testChaqueRubriqueEstProtegee(): void
    {
        $statut = ['statut' => $this->idDe(StatutEtablissement::class, 'CLANDESTIN'), 'depuis' => '2024-05-01'];
        $lues = $this->empreintes();
        $saisies = ['actes' => self::ACTE, 'chefs' => self::CHEF, 'statut' => $statut, 'fondateur' => ['type_personne' => 'PHYSIQUE', 'nom' => 'Paul Test'], 'profil' => ['superficie_m2' => 100]];
        foreach ($saisies as $rubrique => $saisie) {
            $this->ecrire($rubrique, $saisie, $lues[$rubrique]);
            self::assertResponseIsSuccessful($rubrique);
            $this->ecrire($rubrique, $saisie, $lues[$rubrique]);
            self::assertResponseStatusCodeSame(409, $rubrique);
        }
    }

    /** RG-90, sur les écritures réelles du jalon 3. */
    public function testActesChefsEtStatutSontJournalises(): void
    {
        $agent = $this->relire('agent'.crc32('DESG').'@minesec.test');
        $statut = fn (string $code, string $depuis): array => ['statut' => $this->idDe(StatutEtablissement::class, $code), 'depuis' => $depuis];
        $this->ecrire('actes', self::ACTE);
        $this->ecrire('actes', ['creation' => ['reference' => 'N° 2', 'date' => '2001-09-03']]);
        $this->ecrire('chefs', self::CHEF);
        $this->ecrire('chefs', ['chefs' => [['id' => $this->colonne('chefs', 'id')[0], 'nom' => 'Marthe Corrigée', 'date_prise_fonction' => '2023-09-04']]]);
        $this->ecrire('statut', $statut('CLANDESTIN', '2024-05-01'));
        self::assertResponseIsSuccessful();

        $base = $this->em()->getConnection();
        $lignes = $base->fetchAllNumeric("SELECT entite, action, JSON_VALUE(avant, '$.reference'), JSON_VALUE(apres, '$.reference'), JSON_VALUE(avant, '$.nom'), JSON_VALUE(apres, '$.nom') FROM journal_audit WHERE entite IN ('acte', 'chef_etablissement', 'statut_historique') AND utilisateur_id = ? ORDER BY id", [$agent->getId()]);
        self::assertSame([
            ['acte', 'CREATION', null, 'N° 1', null, null],
            ['acte', 'MODIFICATION', 'N° 1', 'N° 2', null, null],
            ['chef_etablissement', 'CREATION', null, null, null, 'Marthe Test'],
            ['chef_etablissement', 'MODIFICATION', null, null, 'Marthe Test', 'Marthe Corrigée'],
            ['statut_historique', 'CREATION', null, null, null, null],
        ], $lignes);
        self::assertSame('2024-05-01', $base->fetchOne("SELECT LEFT(JSON_VALUE(apres, '$.statut_depuis'), 10) FROM journal_audit WHERE entite = 'etablissement' AND entite_id = ? AND action = 'MODIFICATION' ORDER BY id DESC LIMIT 1", [$this->fiche->getId()]));
    }

    /** @return array<mixed> */
    private function empreintes(): array
    {
        $this->client->request('GET', $this->adresse());
        $empreintes = $this->lu('empreintes');

        return \is_array($empreintes) ? $empreintes : self::fail('Empreintes absentes.');
    }

    /** @param array<string, mixed> $saisie */
    private function ecrire(string $rubrique, array $saisie, mixed $empreinte = null): void
    {
        $this->client->setServerParameters(null === $empreinte ? [] : ['HTTP_X_EMPREINTE' => $empreinte]);
        $this->envoyer('PUT', $this->adresse()."/$rubrique", $saisie);
        $this->client->setServerParameters([]);
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId();
    }
}
