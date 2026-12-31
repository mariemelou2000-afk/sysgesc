<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Commun\Erreur\ErreurMetier;
use App\Referentiel\Catalogue\Catalogue;
use App\Referentiel\Dto\SaisieElement;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\Zone;
use App\Referentiel\GestionReferentiels;
use App\Referentiel\Secteur;
use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/** US-012 : administration des listes. */
final class AdministrationReferentielsTest extends ApiTestCase
{
    private const string ADRESSE = '/api/admin/referentiels';

    /** @return iterable<string, array{string, string}> */
    public static function operations(): iterable
    {
        yield 'listes' => ['GET', ''];
        yield 'page' => ['GET', '/zone'];
        yield 'choix' => ['GET', '/zone/choix'];
        yield 'élément' => ['GET', '/zone/elements/1'];
        yield 'ajout' => ['POST', '/zone/elements'];
        yield 'modification' => ['PUT', '/zone/elements/1'];
        yield 'suppression' => ['DELETE', '/zone/elements/1'];
        yield 'déplacement' => ['POST', '/zone/elements/1/deplacement'];
    }

    #[DataProvider('operations')]
    public function testReserveAuSuperAdministrateur(string $methode, string $adresse): void
    {
        $this->envoyer($methode, self::ADRESSE.$adresse);
        self::assertResponseStatusCodeSame(401);

        $this->creerUtilisateur(role: Role::Directeur);
        $this->connecter();
        $this->envoyer($methode, self::ADRESSE.$adresse);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em()->getRepository(Zone::class)->count());
    }

    public function testLeCatalogueDecritToutesLesListesDansLaLangue(): void
    {
        $this->administrer();
        $this->ajouter(new Zone('A', 'Zone A'));

        foreach (['fr' => 'Régions', 'en' => 'Regions'] as $langue => $libelle) {
            $this->envoyer('PUT', '/api/session/langue', ['langue' => $langue]);
            $this->client->request('GET', self::ADRESSE);
            self::assertResponseIsSuccessful();
            $listes = array_column($this->corps(), null, 'nom');

            $tables = [];
            foreach ($this->em()->getMetadataFactory()->getAllMetadata() as $meta) {
                if (is_subclass_of($meta->getName(), Referentiel::class)) {
                    $tables[] = $meta->getTableName();
                }
            }
            self::assertEqualsCanonicalizing($tables, array_keys($listes));
            self::assertIsArray($listes['region']);
            self::assertSame($libelle, $listes['region']['libelle']);
            self::assertIsArray($listes['zone']);
            self::assertSame([1, 1], [$listes['zone']['nombre'], $listes['zone']['traductions_manquantes']]);
            // Aucune clé de traduction oubliée : liste, colonne ou valeur technique.
            self::assertStringNotContainsString('referentiel.', (string) $this->client->getResponse()->getContent());
        }
    }

    /** Chaque liste s'affiche et chaque lien mène à une liste connue. */
    public function testToutesLesListesSontConsultables(): void
    {
        $this->administrer();
        foreach (self::getContainer()->get(Catalogue::class)->toutes() as $liste) {
            foreach (["/$liste->nom", "/$liste->nom?recherche=x&actif=oui&a_verifier=oui&traduction_manquante=oui", "/$liste->nom/choix"] as $adresse) {
                $this->client->request('GET', self::ADRESSE.$adresse);
                self::assertResponseIsSuccessful($adresse);
            }
        }

        $this->client->request('GET', self::ADRESSE.'/utilisateur');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::ADRESSE.'/zone/elements/999999');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAjouterModifierDesactiverEtJournaliser(): void
    {
        $administrateur = $this->administrer();
        $this->envoyer('POST', self::ADRESSE.'/zone/elements', self::saisie('PERIURBAINE', ['libelle_en' => 'Suburban']));
        self::assertResponseStatusCodeSame(201);
        $cree = $this->corps();
        self::assertSame(
            ['PERIURBAINE', 'Essai', 'Suburban', true, false, 0, true, true],
            [$cree['code'], $cree['libelle_fr'], $cree['libelle_en'], $cree['actif'], $cree['initial'], $cree['utilisations'], $cree['code_modifiable'], $cree['supprimable']],
        );
        self::assertArrayHasKey('note', $cree);

        $id = $cree['id'];
        self::assertIsInt($id);
        $this->envoyer('PUT', self::ADRESSE."/zone/elements/$id", self::saisie('PERI', ['libelle_fr' => 'Corrigé', 'actif' => false]));
        self::assertResponseIsSuccessful();
        self::assertSame(['PERI', false, true], [$this->corps()['code'], $this->corps()['actif'], $this->corps()['traduction_manquante']]);

        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'zone', 'action' => ActionAudit::Modification]);
        self::assertSame($administrateur, $entree?->getUtilisateurId());
        self::assertEquals(['code' => 'PERIURBAINE', 'libelle_fr' => 'Essai', 'libelle_en' => 'Suburban', 'actif' => true], $entree?->getAvant());
        self::assertEquals(['code' => 'PERI', 'libelle_fr' => 'Corrigé', 'libelle_en' => null, 'actif' => false], $entree?->getApres());
    }

    public function testUnElementUtiliseNiSupprimeNiRecode(): void
    {
        $this->administrer();
        $region = new Region('ESSAI', 'Région', 'Region', 'Z');
        $this->ajouter($region, new Departement('D', 'Département', null, $region));

        $this->envoyer('DELETE', self::ADRESSE.'/region/elements/'.$region->getId());
        self::assertResponseStatusCodeSame(409);
        self::assertSame('referentiel.element.utilise', $this->corps()['cle']);

        $this->envoyer('PUT', self::ADRESSE.'/region/elements/'.$region->getId(), self::saisie('AUTRE'));
        self::assertSame(['code' => 'referentiel.code_verrouille'], $this->refus());

        // Il reste possible de le désactiver.
        $this->envoyer('PUT', self::ADRESSE.'/region/elements/'.$region->getId(), self::saisie('ESSAI', ['actif' => false]));
        self::assertResponseIsSuccessful();
        self::assertSame([false, 1, false], [$this->corps()['actif'], $this->corps()['utilisations'], $this->corps()['supprimable']]);
    }

    public function testUnElementLivreNeSeSupprimePas(): void
    {
        $this->administrer();
        $zone = new Zone('LIVREE', 'Zone', 'Area');
        $zone->marquerInitial();
        $this->ajouter($zone);

        $this->envoyer('DELETE', self::ADRESSE.'/zone/elements/'.$zone->getId());
        self::assertResponseStatusCodeSame(409);
        self::assertSame('referentiel.element.initial', $this->corps()['cle']);
        $this->envoyer('PUT', self::ADRESSE.'/zone/elements/'.$zone->getId(), self::saisie('AUTRE'));
        self::assertSame(['code' => 'referentiel.code_verrouille'], $this->refus());
    }

    public function testUnElementLibreSeSupprime(): void
    {
        $this->administrer();
        $zone = new Zone('LIBRE', 'Zone');
        $this->ajouter($zone);

        $this->envoyer('DELETE', self::ADRESSE.'/zone/elements/'.$zone->getId());
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->em()->getRepository(Zone::class)->count());
        self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'zone', 'action' => ActionAudit::Suppression]));
    }

    /** Une nature citée par une spécialité ou, par son code, dans une règle est utilisée. */
    public function testUneNatureUtiliseeParUneSpecialiteOuUneRegle(): void
    {
        $this->administrer();
        [$parSpecialite, $parRegle, $libre] = $natures = [new NatureTechnique('N1', 'Un'), new NatureTechnique('N2', 'Deux'), new NatureTechnique('N3', 'Trois')];
        $specialite = new Specialite('S', 'Spécialité', null, 'S');
        $specialite->natures->add($parSpecialite);
        $direction = new Direction('D', 'Direction');
        $type = new TypeEnseignement('T', 'Type', null, $direction);
        $this->ajouter($direction, $type, $specialite, new RegleCodeType($type, 'N2+X', 'Z9'), ...$natures);

        foreach ([[$parSpecialite, 409], [$parRegle, 409], [$libre, 204]] as [$nature, $statut]) {
            $this->envoyer('DELETE', self::ADRESSE.'/nature_technique/elements/'.$nature->getId());
            self::assertResponseStatusCodeSame($statut);
        }
    }

    public function testLiensMultiples(): void
    {
        $this->administrer();
        $this->ajouter($a = new NatureTechnique('N1', 'Un'), $b = new NatureTechnique('N2', 'Deux'));

        $champs = ['acronyme_fr' => 'S', 'natures' => [$a->getId()]];
        $this->envoyer('POST', self::ADRESSE.'/specialite/elements', self::saisie('S', ['champs' => $champs]));
        self::assertResponseStatusCodeSame(201);
        $id = $this->corps()['id'];
        self::assertIsInt($id);

        $champs['natures'] = [$b->getId()];
        $this->envoyer('PUT', self::ADRESSE."/specialite/elements/$id", self::saisie('S', ['champs' => $champs]));
        self::assertSame([['id' => $b->getId(), 'code' => 'N2', 'libelle' => 'Deux']], $this->champs()['natures']);
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'specialite', 'action' => ActionAudit::Modification]);
        self::assertSame(['natures' => [(string) $b->getId()]], $entree?->getApres());
    }

    /**
     * @param array<string, mixed>  $saisie
     * @param array<string, string> $refus
     */
    #[TestWith(['zone', ['code' => ''], ['code' => 'referentiel.requis']])]
    #[TestWith(['zone', ['code' => 'à b'], ['code' => 'referentiel.code_format']])]
    #[TestWith(['zone', ['code' => 'PRIS'], ['code' => 'referentiel.code_pris']])]
    #[TestWith(['zone', ['code' => 'A', 'libelle_fr' => ' '], ['libelle_fr' => 'referentiel.requis']])]
    #[TestWith(['region', ['code' => 'A'], ['champs.code_matricule' => 'referentiel.requis']])]
    #[TestWith(['region', ['code' => 'A', 'champs' => ['code_matricule' => 'é']], ['champs.code_matricule' => 'code_matricule.format']])]
    #[TestWith(['region', ['code' => 'A', 'champs' => ['code_matricule' => 'AB']], ['champs.code_matricule' => 'referentiel.trop_long']])]
    #[TestWith(['departement', ['code' => 'A', 'champs' => ['region' => 999999]], ['champs.region' => 'referentiel.valeur_inconnue']])]
    #[TestWith(['ordre', ['code' => 'A', 'champs' => ['secteur' => 'MIXTE', 'code_matricule' => '1']], ['champs.secteur' => 'referentiel.valeur_inconnue']])]
    #[TestWith(['option_niveau', ['code' => 'A'], ['champs.niveau' => 'referentiel.option_portee']])]
    #[TestWith(['commodite', ['code' => 'A', 'champs' => ['type_valeur' => 'CHOIX']], ['champs.liste' => 'referentiel.commodite_liste']])]
    #[TestWith(['commodite', ['code' => 'A', 'champs' => ['type_valeur' => 'MULTIPLE']], ['champs.liste' => 'referentiel.commodite_liste']])]
    #[TestWith(['commodite', ['code' => 'A', 'champs' => ['type_valeur' => 'NOMBRE', 'liste' => 'X']], ['champs.liste' => 'referentiel.commodite_liste']])]
    public function testSaisiesRefusees(string $liste, array $saisie, array $refus): void
    {
        $this->administrer();
        $this->ajouter(new Zone('PRIS', 'Zone'));

        $this->envoyer('POST', self::ADRESSE."/$liste/elements", $saisie + self::saisie('A'));

        self::assertSame($refus, $this->refus());
    }

    public function testUnElementAvecCodeDuMatriculeCreeUneVersion(): void
    {
        $administrateur = $this->administrer();
        $saisie = self::saisie('NEUVE', ['champs' => ['code_matricule' => 'Z']]);
        $this->envoyer('POST', self::ADRESSE.'/region/elements', $saisie);
        self::assertResponseStatusCodeSame(201);
        $region = $this->corps()['id'];
        self::assertIsInt($region);

        $versions = $this->em()->getRepository(CodificationVersion::class)->findAll();
        self::assertCount(1, $versions);
        self::assertSame([1, $administrateur], [$versions[0]->getNumero(), $versions[0]->getCreePar()?->getId()]);

        // Le code ne se change pas dans cet écran (US-013) ; le renvoyer tel quel est accepté.
        $this->envoyer('PUT', self::ADRESSE."/region/elements/$region", $saisie);
        self::assertResponseIsSuccessful();
        $this->envoyer('PUT', self::ADRESSE."/region/elements/$region", self::saisie('NEUVE', ['champs' => ['code_matricule' => 'Y']]));
        self::assertSame(['champs.code_matricule' => 'referentiel.code_matricule_verrouille'], $this->refus());

        // Un arrondissement peut attendre son code (E02).
        $this->ajouter($departement = new Departement('D', 'Département', null, $this->em()->getReference(Region::class, $region) ?? self::fail()));
        $this->envoyer('POST', self::ADRESSE.'/arrondissement/elements', self::saisie('SANS_CODE', ['champs' => ['departement' => $departement->getId()]]));
        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->champs()['code_matricule']);
        self::assertSame(1, $this->em()->getRepository(CodificationVersion::class)->count());
    }

    /** @param array<string, mixed> $saisie */
    #[TestWith([['code' => 'A', 'libelle_fr' => 'A', 'champs' => null]])]
    #[TestWith([['code' => ['A'], 'libelle_fr' => 'A']])]
    #[TestWith([['code' => 'A', 'libelle_fr' => 12]])]
    public function testUnContenuIllisibleEstUneDemandeInvalide(array $saisie): void
    {
        $this->administrer();
        $this->envoyer('POST', self::ADRESSE.'/zone/elements', $saisie);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('erreur.requete_invalide', $this->corps()['cle']);
    }

    /** Un autre administrateur vient de donner ce code à un ordre du secteur opposé. */
    public function testLeSecteurDUnOrdreEstRecontroleAvantLEcriture(): void
    {
        $prive = new Ordre('PRIVE', 'Privé', null, Secteur::Prive, '2');
        $public = new Ordre('PUBLIC', 'Public', null, Secteur::Public, '1');
        $this->ajouter($prive, $public);
        $this->em()->getConnection()->executeStatement("UPDATE ordre SET code_matricule = '1' WHERE code = 'PRIVE'");
        $liste = self::getContainer()->get(Catalogue::class)->liste('ordre');

        $this->expectExceptionObject(new ErreurMetier('erreur.conflit', statut: 409));
        self::getContainer()->get(GestionReferentiels::class)->modifier($liste, $prive, new SaisieElement('PRIVE', 'Privé', champs: ['secteur' => 'PRIVE']));
    }

    public function testUnCodeDOrdreNeSePartagePasEntreSecteurs(): void
    {
        $this->administrer();
        $this->ajouter(new Ordre('PRIVE_A', 'Privé', null, Secteur::Prive, '2'));

        $this->envoyer('POST', self::ADRESSE.'/ordre/elements', self::saisie('PRIVE_B', ['champs' => ['secteur' => 'PRIVE', 'code_matricule' => '2']]));
        self::assertResponseStatusCodeSame(201);
        $id = $this->corps()['id'];
        self::assertIsInt($id);
        $this->envoyer('POST', self::ADRESSE.'/ordre/elements', self::saisie('PUBLIC_B', ['champs' => ['secteur' => 'PUBLIC', 'code_matricule' => '2']]));
        self::assertSame(['champs.code_matricule' => 'code_matricule.autre_secteur'], $this->refus());
        // Ni en changeant le secteur d'un ordre existant.
        $this->envoyer('PUT', self::ADRESSE."/ordre/elements/$id", self::saisie('PRIVE_B', ['champs' => ['secteur' => 'PUBLIC']]));
        self::assertSame(['champs.secteur' => 'code_matricule.autre_secteur'], $this->refus());
    }

    public function testUnSeulStatutParDefaut(): void
    {
        $this->administrer();
        $ancien = new StatutEtablissement('OUVERT', 'Ouvert', 'Open');
        $ancien->defautCreation = true;
        $this->ajouter($ancien, $autre = new StatutEtablissement('FERME', 'Fermé', 'Closed'));
        $adresse = self::ADRESSE.'/statut_etablissement/elements/';

        // Ni démarqué, ni désactivé, ni supprimé tant qu'il est le statut par défaut.
        $this->envoyer('PUT', $adresse.$ancien->getId(), self::saisie('OUVERT'));
        self::assertSame(['champs.defaut_creation' => 'referentiel.statut_defaut_requis'], $this->refus());
        $defaut = ['champs' => ['defaut_creation' => true]];
        $this->envoyer('PUT', $adresse.$ancien->getId(), self::saisie('OUVERT', $defaut + ['actif' => false]));
        self::assertSame(['champs.defaut_creation' => 'referentiel.statut_defaut_actif'], $this->refus());
        $this->envoyer('DELETE', $adresse.$ancien->getId());
        self::assertSame('referentiel.element.statut_defaut', $this->corps()['cle']);

        $this->envoyer('PUT', $adresse.$autre->getId(), self::saisie('FERME', $defaut));
        self::assertResponseIsSuccessful();
        $this->em()->clear();
        $defauts = $this->em()->getRepository(StatutEtablissement::class)->findBy(['defautCreation' => true]);
        self::assertSame(['FERME'], array_map(static fn (StatutEtablissement $s): string => $s->getCode(), $defauts));
        // Le retrait à l'ancien statut est journalisé comme la modification du nouveau.
        self::assertSame(2, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'statut_etablissement', 'action' => ActionAudit::Modification]));

        $this->envoyer('DELETE', $adresse.$ancien->getId());
        self::assertResponseStatusCodeSame(204);
    }

    public function testRechercheEtFiltres(): void
    {
        $this->administrer();
        $a = new Region('RA', 'Région A', 'Region A', 'Y');
        $b = new Region('RB', 'Région B', 'Region B', 'Z');
        $un = new Departement('D1', 'Bénoué 100%', 'Benue', $a);
        $un->setAVerifier(true);
        $deux = new Departement('D2', 'Faro', null, $a);
        $deux->setActif(false);
        $this->ajouter($a, $b, $un, $deux, new Departement('D3', 'Mfoundi', 'Mfoundi', $b));

        $attendus = [
            '' => ['D1', 'D2', 'D3'],
            'recherche=benoue' => ['D1'],
            'recherche='.urlencode('0%') => ['D1'],
            'recherche=_' => [],
            'actif=non' => ['D2'],
            'actif=oui' => ['D1', 'D3'],
            'a_verifier=oui' => ['D1'],
            'traduction_manquante=oui' => ['D2'],
            'region='.$a->getId() => ['D1', 'D2'],
            'region='.$a->getId().'&actif=oui&recherche=D' => ['D1'],
        ];
        foreach ($attendus as $filtres => $codes) {
            $this->client->request('GET', self::ADRESSE."/departement?$filtres");
            self::assertResponseIsSuccessful();
            self::assertSame($codes, array_column($this->elements(), 'code'), $filtres);
            self::assertSame(\count($codes), $this->corps()['total']);
        }
    }

    public function testPagination(): void
    {
        $this->administrer();
        $zones = [];
        for ($i = 1; $i <= 30; ++$i) {
            $zones[$i] = new Zone("Z$i", "Zone $i");
            $zones[$i]->setRang($i);
        }
        $this->ajouter(...$zones);

        foreach (['1' => 25, '2' => 5, '99' => 5, 'x' => 25] as $page => $nombre) {
            $this->client->request('GET', self::ADRESSE."/zone?page=$page");
            self::assertCount($nombre, $this->elements());
        }
        self::assertSame([30, 2], [$this->corps()['total'], $this->corps()['pages']]);
    }

    public function testReordonnerDansSaPortee(): void
    {
        $this->administrer();
        $region = new Region('R', 'Région', null, 'Z');
        $d1 = new Departement('D1', 'Un', null, $region);
        $d2 = new Departement('D2', 'Deux', null, $region);
        $d2->setRang(1);
        $elements = [$region, $d1, $d2];
        foreach (['A' => $d1, 'B' => $d1, 'C' => $d1, 'X' => $d2] as $code => $departement) {
            $elements[] = $arrondissements[$code] = new Arrondissement($code, $code, null, $departement);
        }
        $this->ajouter(...$elements);
        $lire = function (): array {
            $this->client->request('GET', self::ADRESSE.'/arrondissement');

            return array_column($this->elements(), 'code');
        };
        self::assertSame(['A', 'B', 'C', 'X'], $lire()); // Tous de même rang : ordre de création.

        foreach ([['C', 'haut', ['A', 'C', 'B', 'X']], ['A', 'bas', ['C', 'A', 'B', 'X']], ['B', 'bas', ['C', 'A', 'B', 'X']], ['X', 'haut', ['C', 'A', 'B', 'X']]] as [$code, $sens, $attendu]) {
            $this->envoyer('POST', self::ADRESSE."/arrondissement/elements/{$arrondissements[$code]->getId()}/deplacement", ['sens' => $sens]);
            self::assertResponseStatusCodeSame(204);
            self::assertSame($attendu, $lire());
        }

        // Rattaché ailleurs, il se place à la fin ; un nouvel élément aussi.
        $this->envoyer('PUT', self::ADRESSE.'/arrondissement/elements/'.$arrondissements['C']->getId(), self::saisie('C', ['champs' => ['departement' => $d2->getId()]]));
        $this->envoyer('POST', self::ADRESSE.'/arrondissement/elements', self::saisie('N', ['champs' => ['departement' => $d1->getId()]]));
        self::assertSame(['A', 'B', 'N', 'X', 'C'], $lire());

        $this->envoyer('POST', self::ADRESSE."/arrondissement/elements/{$arrondissements['A']->getId()}/deplacement", ['sens' => 'gauche']);
        self::assertResponseStatusCodeSame(422);
    }

    private function administrer(): ?int
    {
        $utilisateur = $this->creerUtilisateur(role: Role::SuperAdmin);
        $this->connecter();
        self::assertResponseIsSuccessful();

        return $utilisateur->getId();
    }

    private function ajouter(object ...$entites): void
    {
        foreach ($entites as $entite) {
            $this->em()->persist($entite);
        }
        $this->em()->flush();
    }

    /**
     * @param array<string, mixed> $autres
     *
     * @return array<string, mixed>
     */
    private static function saisie(string $code, array $autres = []): array
    {
        return $autres + ['code' => $code, 'libelle_fr' => 'Essai', 'libelle_en' => null, 'actif' => true, 'a_verifier' => false, 'note' => null, 'champs' => []];
    }

    /** @return array<mixed> */
    private function champs(): array
    {
        $champs = $this->corps()['champs'];
        self::assertIsArray($champs);

        return $champs;
    }

    /** @return array<mixed> */
    private function elements(): array
    {
        $elements = $this->corps()['elements'];
        self::assertIsArray($elements);

        return $elements;
    }

    /** @return array<mixed> clé du refus par champ */
    private function refus(): array
    {
        self::assertResponseStatusCodeSame(422);
        $violations = $this->corps()['violations'];
        self::assertIsArray($violations);

        return array_column($violations, 'cle', 'champ');
    }
}
