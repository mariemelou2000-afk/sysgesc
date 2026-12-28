<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Recherche\Entity\ChampFiltrable;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;

/** US-090 : catalogue des filtres (RG-100). */
final class CatalogueFiltresTest extends ApiTestCase
{
    use JeuEtablissements;

    private const string CATALOGUE = '/api/filtres/catalogue';
    private const string COMMODITES = '/api/admin/referentiels/commodite/elements';
    private const string FILTRES = '/api/admin/referentiels/champ_filtrable';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /** CA : ajouter une commodité dans l'administration crée son filtre sans déploiement. */
    public function testUneCommoditeCreeSonFiltre(): void
    {
        $this->agir(Role::SuperAdmin);
        $saisie = ['code' => 'PISCINE', 'libelle_fr' => 'Piscine', 'libelle_en' => 'Swimming pool', 'champs' => ['type_valeur' => 'BOOLEEN']];
        $this->envoyer('POST', self::COMMODITES, $saisie);
        self::assertResponseStatusCodeSame(201);
        $id = $this->idRecu();

        $this->agir(Role::Agent, 'DESG');
        self::assertSame(['Piscine', 'BOOLEEN', ['oui', 'non', 'vide']], $this->filtre('COMMODITE_PISCINE'));
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        self::assertSame('Swimming pool', $this->filtre('COMMODITE_PISCINE')[0] ?? null);

        // Renommée, puis d'un autre type, puis désactivée, puis supprimée : le filtre suit.
        $this->agir(Role::SuperAdmin);
        $this->envoyer('PUT', self::COMMODITES."/$id", ['code' => 'BASSIN', 'libelle_fr' => 'Bassin', 'champs' => ['type_valeur' => 'NOMBRE']] + $saisie);
        self::assertResponseIsSuccessful();
        self::assertNull($this->filtre('COMMODITE_PISCINE'));
        self::assertSame(['Bassin', 'NOMBRE'], \array_slice($this->filtre('COMMODITE_BASSIN') ?? [], 0, 2));
        $this->envoyer('PUT', self::COMMODITES."/$id", ['code' => 'BASSIN', 'libelle_fr' => 'Bassin', 'actif' => false, 'champs' => ['type_valeur' => 'NOMBRE']]);
        self::assertNull($this->filtre('COMMODITE_BASSIN'));
        self::assertSame(1, $this->em()->getRepository(ChampFiltrable::class)->count());
        $this->envoyer('DELETE', self::COMMODITES."/$id");
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->em()->getRepository(ChampFiltrable::class)->count());
        // Créé, renommé, désactivé, supprimé.
        self::assertCount(4, $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'champ_filtrable']));
    }

    public function testLocauxEtValeursSuiventLesListes(): void
    {
        $this->em()->persist(new TypeLocal('INFIRMERIE', 'Infirmerie', 'Sick bay'));
        $long = new Commodite(str_repeat('A', 64), 'Longue', null, TypeValeur::Booleen);
        $this->em()->persist($long);
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESG');
        self::assertSame('Infirmerie', $this->filtre('LOCAL_INFIRMERIE')[0] ?? null);
        self::assertContains('CLANDESTIN', $this->colonne('listes.statut_etablissement'));
        self::assertSame(['PUBLIC', 'PRIVE'], $this->colonne('listes.secteur'));
        self::assertContains('Mfoundi', $this->colonne('listes.arrondissement', 'groupe'));
        self::assertSame(64, \strlen($this->em()->getRepository(ChampFiltrable::class)->findOneBy(['source' => 'commodite:'.$long->getCode()])?->getCode() ?? ''));

        $this->em()->persist(new Specialite('COME', 'Couture sur mesure', 'Bespoke tailoring', 'COME'));
        $this->em()->flush();
        $this->filtre('SPECIALITE');
        self::assertSame(['COME : Couture sur mesure'], $this->colonne('listes.specialite', 'libelle'));
    }

    /** CA : un filtre sur donnée personnelle n'est proposé qu'aux rôles autorisés. */
    public function testDonneesPersonnelles(): void
    {
        $this->agir(Role::Agent, 'DESG');
        self::assertNotNull($this->filtre('FONDATEUR_NOM'));
        $this->agir(Role::Consultation, '*');
        foreach (['FONDATEUR_NOM', 'CHEF_NOM', 'SANS_CHEF', 'TELEPHONE', 'COMPLETUDE', 'CREE_PAR'] as $code) {
            self::assertNull($this->filtre($code), $code);
        }
        self::assertNotNull($this->filtre('NOM'));
        self::assertNotContains('personnes', $this->colonne('groupes'));
    }

    public function testRefus(): void
    {
        $this->agirPourEtablissement($this->creerFiche());
        $this->client->request('GET', self::CATALOGUE);
        self::assertResponseStatusCodeSame(403);
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', self::CATALOGUE);
        self::assertResponseStatusCodeSame(401);
    }

    /** Le super-administrateur renomme ou désactive un filtre ; il n'en crée ni n'en supprime. */
    public function testAdministration(): void
    {
        $this->em()->persist(new TypeLocal('GYMNASE', 'Gymnase', 'Gymnasium'));
        $this->em()->flush();
        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', self::FILTRES);
        self::assertFalse($this->lu('liste.ajout'));
        $id = $this->colonne('elements', 'id')[0];
        \assert(\is_int($id));
        $this->envoyer('POST', self::FILTRES.'/elements', ['code' => 'NOUVEAU', 'libelle_fr' => 'Nouveau']);
        self::assertResponseStatusCodeSame(409);
        $this->envoyer('DELETE', self::FILTRES."/elements/$id");
        self::assertResponseStatusCodeSame(409);
        $this->envoyer('PUT', self::FILTRES."/elements/$id", ['code' => 'LOCAL_GYMNASE', 'libelle_fr' => 'Salle de sport', 'actif' => true]);
        self::assertResponseIsSuccessful();
        self::assertSame('Salle de sport', $this->filtre('LOCAL_GYMNASE')[0] ?? null);
        $this->envoyer('PUT', self::FILTRES."/elements/$id", ['code' => 'LOCAL_GYMNASE', 'libelle_fr' => 'Salle de sport', 'actif' => false]);
        self::assertNull($this->filtre('LOCAL_GYMNASE'));
    }

    /** @return array{mixed, mixed, mixed}|null libellé, type et comparaisons */
    private function filtre(string $code): ?array
    {
        $this->client->request('GET', self::CATALOGUE);
        self::assertResponseIsSuccessful();
        foreach ((array) $this->lu('groupes') as $groupe) {
            \assert(\is_array($groupe) && \is_array($groupe['champs']));
            foreach ($groupe['champs'] as $champ) {
                \assert(\is_array($champ));
                if ($code === $champ['code']) {
                    return [$champ['libelle'], $champ['type'], $champ['operateurs']];
                }
            }
        }

        return null;
    }
}
