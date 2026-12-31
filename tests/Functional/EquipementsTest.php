<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-062 : équipements et locaux (RG-52, RG-110). */
final class EquipementsTest extends ApiTestCase
{
    use JeuEtablissements;

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $source = new Commodite('SOURCE_ELECTRICITE', "Type d'alimentation", 'Supply', TypeValeur::Multiple);
        $source->liste = 'SOURCE_ELECTRICITE';
        $source->siCommodite = $electricite = new Commodite('ELECTRICITE', 'Électricité', 'Electricity', TypeValeur::Booleen);
        $voie = new Commodite('VOIE', "Voie d'accès", 'Access road', TypeValeur::Choix);
        $voie->liste = 'VOIE';
        $places = new Commodite('PLACES', 'Places', 'Places', TypeValeur::Nombre);
        $places->siInternat = true;
        $internat = new Regime('INTERNAT', 'Internat', 'Boarding');
        $internat->internat = true;
        foreach ([
            $electricite, $source, $places, $internat, new Commodite('SUPERFICIE', 'Superficie', 'Area', TypeValeur::Nombre), $voie,
            new ListeDiverse('BITUMEE', 'Bitumée', 'Tarred', 'VOIE'), new ListeDiverse('EN_TERRE', 'En terre', 'Unpaved', 'VOIE'), new ListeDiverse('SOLAIRE', 'Solaire', 'Solar', 'SOURCE_ELECTRICITE'),
            new ListeDiverse('ENEO', 'ENEO', 'ENEO', 'SOURCE_ELECTRICITE'), new ListeDiverse('AUTRE', 'Autres', 'Others', 'SOURCE_ELECTRICITE'), new ListeDiverse('PUITS', 'Puits', 'Well', 'SOURCE_EAU'),
            new TypeLocal('SALLE_CLASSE', 'Salles de classe', 'Classrooms'), new TypeLocal('ATELIER', 'Atelier', 'Workshop'), new Specialite('COUTURE', 'Couture', 'Sewing', 'CO'),
        ] as $rang => $element) {
            $element->setRang($rang);
            $this->em()->persist($element);
        }
        $this->fiche = $this->creerFiche();
        $this->fiche->regime = $this->element(Regime::class, 'EXTERNAT');
        $this->em()->flush();
    }

    /** CA : « non renseigné » n'est pas « non », et zéro n'est pas vide. */
    public function testNonRenseigneNEstPasNon(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', $this->adresse());
        self::assertSame(['ELECTRICITE', 'SOURCE_ELECTRICITE', 'SUPERFICIE', 'VOIE'], $this->colonne('commodites'), 'sans internat, les places ne sont pas demandées');
        self::assertSame($this->idDe(Commodite::class, 'ELECTRICITE'), $this->lu('commodites.1.si_commodite'));
        self::assertSame(['SOLAIRE', 'ENEO', 'AUTRE'], $this->colonne('commodites.1.choix'));
        self::assertSame('MULTIPLE', $this->lu('commodites.1.type_valeur'));

        $this->repondre(['ELECTRICITE' => false, 'SUPERFICIE' => 0], ['SALLE_CLASSE' => 0]);
        self::assertSame([false, null], $this->colonne('equipements.commodites', 'bool'));
        self::assertSame([null, 0], $this->colonne('equipements.commodites', 'nombre'));
        self::assertSame([0], $this->colonne('equipements.locaux', 'nombre'));

        // Redevenu vide : la réponse disparaît, elle ne devient pas « non ».
        $this->repondre(['ELECTRICITE' => null, 'SUPERFICIE' => 0], []);
        self::assertSame(['SUPERFICIE'], $this->codes());
        self::assertSame([], $this->lu('equipements.locaux'));
        self::assertCount(5, $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => ['etablissement_commodite', 'etablissement_local']]));
        $modifiee = $this->lu('modifie_le');
        $this->repondre(['SUPERFICIE' => 0], []);
        self::assertSame($modifiee, $this->lu('modifie_le'));
    }

    /** CA : le type d'électricité seulement si l'électricité est « oui » ; « Autres » se précise. */
    public function testQuestionConditionnelle(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $eneo = $this->idDe(ListeDiverse::class, 'ENEO');
        $autre = $this->idDe(ListeDiverse::class, 'AUTRE');
        foreach ([null, false] as $electricite) {
            $this->repondre(['ELECTRICITE' => $electricite, 'SOURCE_ELECTRICITE' => $eneo], []);
            $this->verifierRefus(['commodites[1]' => 'commodite.condition']);
        }
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => $eneo], []);
        self::assertSame(['ENEO'], $this->colonne('equipements.commodites.1.choix'));
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => $autre], []);
        $this->verifierRefus(['commodites[1].precision' => 'commodite.precision_requise']);
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => $autre], [], ' Éolienne ');
        self::assertSame(['Éolienne'], $this->colonne('equipements.commodites.1.choix', 'precision'));
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => $eneo], [], 'Éolienne');
        self::assertSame([null], $this->colonne('equipements.commodites.1.choix', 'precision'));

        $this->repondre(['ELECTRICITE' => false], []);
        self::assertSame(['ELECTRICITE'], $this->codes());
    }

    /** Un établissement peut avoir ENEO, un panneau solaire et une autre source ; une question ordinaire garde une seule réponse. */
    public function testPlusieursReponses(): void
    {
        $this->agir(Role::Agent, 'DESG');
        [$eneo, $solaire, $autre, $bitumee, $terre] = array_map(fn (string $code): int => $this->idDe(ListeDiverse::class, $code), ['ENEO', 'SOLAIRE', 'AUTRE', 'BITUMEE', 'EN_TERRE']);
        // Cochées dans un autre ordre, l'une deux fois : la fiche suit l'ordre de la liste.
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => [$autre, $eneo, $solaire, $eneo]], [], 'Éolienne');
        self::assertSame(['ELECTRICITE', 'SOURCE_ELECTRICITE'], $this->codes());
        self::assertSame(['SOLAIRE', 'ENEO', 'AUTRE'], $this->colonne('equipements.commodites.1.choix'));
        self::assertSame([null, null, 'Éolienne'], $this->colonne('equipements.commodites.1.choix', 'precision'));

        // Une case décochée : les autres réponses ne sont pas réécrites.
        $journal = fn (): int => \count($this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'etablissement_commodite']));
        $avant = $journal();
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => [$eneo, $solaire]], []);
        self::assertSame(['SOLAIRE', 'ENEO'], $this->colonne('equipements.commodites.1.choix'));
        self::assertSame($avant + 1, $journal());
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => []], []);
        self::assertSame(['ELECTRICITE'], $this->codes(), 'aucune case : non renseigné');

        $this->repondre(['VOIE' => [$bitumee, $terre]], []);
        $this->verifierRefus(['commodites[0]' => 'referentiel.valeur_inconnue']);
        $this->repondre(['VOIE' => $bitumee], []);
        $this->repondre(['VOIE' => $terre], []);
        self::assertSame(['EN_TERRE'], $this->colonne('equipements.commodites.0.choix'));
    }

    /** Les places d'internat suivent le régime. */
    public function testInternat(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->repondre(['PLACES' => 40], []);
        $this->verifierRefus(['commodites[0]' => 'commodite.condition']);
        $this->regime('INTERNAT');
        $this->repondre(['PLACES' => 40], []);
        self::assertSame([40], $this->colonne('equipements.commodites', 'nombre'));
        $this->regime('EXTERNAT');
        self::assertSame([], $this->lu('equipements.commodites'));
        self::assertSame(0, (int) $this->em()->getConnection()->executeQuery('SELECT id FROM etablissement_commodite')->rowCount());
    }

    /** RG-110 : une ligne par spécialité servie, facultative, pour un atelier seulement. */
    public function testAteliers(): void
    {
        $this->fiche = $this->creerFiche('TECHNIQUE');
        $this->agir(Role::Agent, 'DESTP');
        $this->client->request('GET', $this->adresse());
        self::assertSame([false, true], $this->colonne('locaux', 'par_specialite'));
        self::assertSame(['COUTURE'], $this->colonne('specialites'));
        $couture = $this->idDe(Specialite::class, 'COUTURE');
        $atelier = $this->idDe(TypeLocal::class, 'ATELIER');
        $locaux = [['type_local' => $atelier, 'nombre' => 2], ['type_local' => $atelier, 'nombre' => 1, 'specialite' => $couture]];
        $this->envoyer('PUT', $this->adresse(), ['commodites' => [], 'locaux' => $locaux]);
        self::assertResponseIsSuccessful();
        self::assertSame([2, 1], $this->colonne('equipements.locaux', 'nombre'));
        self::assertSame('COUTURE', $this->lu('equipements.locaux.1.specialite.code'));

        $this->envoyer('PUT', $this->adresse(), ['commodites' => [], 'locaux' => [$locaux[1], $locaux[1]]]);
        $this->verifierRefus(['locaux[1].specialite' => 'local.en_double']);
        $this->envoyer('PUT', $this->adresse(), ['commodites' => [], 'locaux' => [['type_local' => $this->idDe(TypeLocal::class, 'SALLE_CLASSE'), 'nombre' => 1, 'specialite' => $couture], ['type_local' => $atelier, 'specialite' => $couture]]]);
        $this->verifierRefus(['locaux[0].specialite' => 'local.specialite', 'locaux[1].nombre' => 'referentiel.requis']);
    }

    /** Un atelier : enseignement technique ou polyvalent seulement. */
    #[TestWith(['GENERAL', false])]
    #[TestWith(['NORMAL/PUBLIC/NORMAL_GENERAL', false])]
    #[TestWith(['TECHNIQUE', true])]
    #[TestWith(['POLYVALENT', true])]
    public function testAtelierSelonLeType(string $genre, bool $admis): void
    {
        $this->fiche = $this->creerFiche($genre);
        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', $this->adresse());
        self::assertSame($admis ? ['SALLE_CLASSE', 'ATELIER'] : ['SALLE_CLASSE'], $this->colonne('locaux'));
        self::assertSame($admis ? ['COUTURE'] : [], $this->colonne('specialites'));
        $this->repondre([], ['ATELIER' => 2]);
        if ($admis) {
            self::assertSame([2], $this->colonne('equipements.locaux', 'nombre'));

            return;
        }
        $this->verifierRefus(['locaux[0]' => 'local.type_enseignement']);
    }

    /** Devenu général : ses ateliers sont retirés, ses autres locaux restent. */
    public function testAtelierEtChangementDeType(): void
    {
        $this->element(TypeEnseignement::class, 'GENERAL')->direction = $this->directions['DESTP'];
        $this->em()->flush();
        $this->fiche = $this->creerFiche('TECHNIQUE');
        $this->agir(Role::SuperAdmin);
        $this->repondre([], ['SALLE_CLASSE' => 5, 'ATELIER' => 2]);
        self::assertSame([5, 2], $this->colonne('equipements.locaux', 'nombre'));
        $identite = ['nom' => 'Lycée de Test', 'type_enseignement' => $this->idDe(TypeEnseignement::class, 'POLYVALENT'), 'ordre' => $this->idDe(Ordre::class, 'PUBLIC'), 'branche' => null, 'natures' => [$this->idDe(NatureTechnique::class, 'COMMERCIAL')]];
        $this->envoyer('PUT', self::ADRESSE.'/'.$this->fiche->getId().'/identite', $identite);
        self::assertSame([5, 2], $this->colonne('equipements.locaux', 'nombre'));
        $this->envoyer('PUT', self::ADRESSE.'/'.$this->fiche->getId().'/identite', ['type_enseignement' => $this->idDe(TypeEnseignement::class, 'GENERAL'), 'natures' => []] + $identite);
        self::assertSame([5], $this->colonne('equipements.locaux', 'nombre'));
        self::assertSame(1, (int) $this->em()->getConnection()->executeQuery('SELECT id FROM etablissement_local')->rowCount());
    }

    /** @param array<string, mixed> $reponse */
    #[TestWith([['bool' => true], 'commodites[0]', 'referentiel.valeur_inconnue'])]
    #[TestWith([['nombre' => -1], 'commodites[0].nombre', 'nombre.limites'])]
    #[TestWith([['nombre' => 100000000], 'commodites[0].nombre', 'nombre.limites'])]
    public function testReponseRefusee(array $reponse, string $champ, string $cle): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', $this->adresse(), ['commodites' => [['commodite' => $this->idDe(Commodite::class, 'SUPERFICIE')] + $reponse], 'locaux' => []]);
        $this->verifierRefus([$champ => $cle]);
    }

    /** Le choix d'une autre liste, ou désactivé, est refusé ; désactivé après coup, il reste sur la fiche. */
    public function testChoixInconnu(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->repondre(['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => $this->idDe(ListeDiverse::class, 'PUITS')], []);
        $this->verifierRefus(['commodites[1]' => 'referentiel.valeur_inconnue']);
        $eneo = $this->idDe(ListeDiverse::class, 'ENEO');
        $reponses = ['ELECTRICITE' => true, 'SOURCE_ELECTRICITE' => $eneo];
        $this->repondre($reponses, []);
        self::assertResponseIsSuccessful();

        // RG-71 : cité par son code, il est pourtant reconnu comme utilisé.
        $this->envoyer('DELETE', "/api/admin/referentiels/liste_diverse/elements/$eneo");
        self::assertResponseStatusCodeSame(409);
        $this->element(ListeDiverse::class, 'ENEO')->setActif(false);
        $this->em()->flush();
        $this->repondre($reponses, []);
        self::assertResponseIsSuccessful();
        $this->repondre([], []);
        $this->repondre($reponses, []);
        $this->verifierRefus(['commodites[1]' => 'referentiel.valeur_inconnue']);
    }

    /** L'administration garde les réponses vraies et les conditions simples. */
    public function testAdministrationDesQuestions(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->repondre(['SUPERFICIE' => 5], []);
        $modifier = function (string $code, array $champs): void {
            $this->envoyer('PUT', '/api/admin/referentiels/commodite/elements/'.$this->idDe(Commodite::class, $code), ['code' => $code, 'libelle_fr' => $code, 'libelle_en' => $code, 'actif' => true, 'a_verifier' => false, 'note' => null, 'champs' => $champs + ['liste' => null, 'si_commodite' => null, 'si_internat' => false]]);
        };
        $electricite = $this->idDe(Commodite::class, 'ELECTRICITE');
        $modifier('SUPERFICIE', ['type_valeur' => 'BOOLEEN']);
        $this->verifierRefus(['champs.type_valeur' => 'referentiel.commodite_utilisee']);
        $modifier('SUPERFICIE', ['type_valeur' => 'NOMBRE', 'si_commodite' => $this->idDe(Commodite::class, 'PLACES')]);
        $this->verifierRefus(['champs.si_commodite' => 'referentiel.commodite_condition']);
        $modifier('ELECTRICITE', ['type_valeur' => 'BOOLEEN', 'si_commodite' => $electricite]);
        $this->verifierRefus(['champs.si_commodite' => 'referentiel.commodite_condition']);

        // D'un choix à plusieurs, les réponses restent vraies ; l'inverse en perdrait.
        $this->repondre(['VOIE' => $this->idDe(ListeDiverse::class, 'BITUMEE'), 'SUPERFICIE' => 5], []);
        $modifier('VOIE', ['type_valeur' => 'MULTIPLE', 'liste' => 'VOIE']);
        self::assertResponseIsSuccessful();
        $modifier('VOIE', ['type_valeur' => 'CHOIX', 'liste' => 'VOIE']);
        $this->verifierRefus(['champs.type_valeur' => 'referentiel.commodite_utilisee']);
        $this->repondre(['SUPERFICIE' => 5], []);

        // La réponse n'est plus demandée : cachée, pas effacée.
        $modifier('SUPERFICIE', ['type_valeur' => 'NOMBRE', 'si_commodite' => $electricite]);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertSame([], $this->lu('equipements.commodites'));
    }

    #[TestWith([Role::Agent, 'DESG', 200])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    public function testDroits(Role $role, string $perimetre, int $attendu): void
    {
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(401);
        $this->agir($role, $perimetre);
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame($attendu);
        $this->repondre(['SUPERFICIE' => 5], []);
        self::assertResponseStatusCodeSame($attendu);
    }

    /** docs/03 §3 bis : l'établissement tient ses équipements à jour, jamais ceux d'un autre. */
    public function testCompteEtablissement(): void
    {
        $autre = $this->creerFiche(nom: 'Autre');
        $this->agirPourEtablissement($this->fiche);
        $this->client->request('GET', $this->adresse());
        self::assertResponseIsSuccessful();
        $this->repondre(['ELECTRICITE' => true], ['SALLE_CLASSE' => 12]);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->lu('droits.equipements'));
        foreach (['GET', 'PUT'] as $methode) {
            $this->envoyer($methode, self::ADRESSE.'/'.$autre->getId().'/equipements', ['commodites' => [], 'locaux' => []]);
            self::assertResponseStatusCodeSame(404);
        }
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/equipements';
    }

    /**
     * @param array<string, bool|int|list<int>|null> $reponses un choix est donné par son identifiant
     * @param array<string, int>                     $locaux
     */
    private function repondre(array $reponses, array $locaux, ?string $precision = null): void
    {
        $commodites = [];
        foreach ($reponses as $code => $valeur) {
            $champ = \is_bool($valeur) ? 'bool' : (\in_array($code, ['SOURCE_ELECTRICITE', 'VOIE'], true) ? 'choix' : 'nombre');
            $commodites[] = ['commodite' => $this->idDe(Commodite::class, $code), $champ => 'choix' === $champ ? (array) $valeur : $valeur, 'precision' => 'choix' === $champ ? $precision : null];
        }
        $this->envoyer('PUT', $this->adresse(), ['commodites' => $commodites, 'locaux' => array_map(fn (string $code, int $nombre): array => ['type_local' => $this->idDe(TypeLocal::class, $code), 'nombre' => $nombre], array_keys($locaux), $locaux)]);
    }

    private function regime(string $code): void
    {
        $this->envoyer('PUT', self::ADRESSE.'/'.$this->fiche->getId().'/profil', ['regime' => $this->idDe(Regime::class, $code)]);
        self::assertResponseIsSuccessful();
    }

    /** @return list<mixed> */
    private function codes(): array
    {
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());

        return array_map(static fn (mixed $c): mixed => \is_array($c) ? $c['code'] : null, $this->colonne('equipements.commodites', 'commodite'));
    }
}
