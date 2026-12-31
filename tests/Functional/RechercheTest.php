<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Acces\Permission;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\SourcePosition;
use App\Recherche\CatalogueFiltres;
use App\Recherche\Champ\Champ;
use App\Recherche\Champ\ChampsFixes;
use App\Recherche\Champ\Valeurs;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\Entity\ChampFiltrable;
use App\Recherche\Operateur;
use App\Recherche\RechercheEtablissements;
use App\Recherche\Requete\Colonnes;
use App\Recherche\TypeFiltre;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecherche;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-091 : moteur de recherche à filtres (RG-101, RG-102). */
final class RechercheTest extends ApiTestCase
{
    use JeuRecherche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->creerNiveaux();
        $eau = new Commodite('SOURCE_EAU', "Source d'eau", 'Water supply', TypeValeur::Multiple);
        $eau->liste = 'EAU';
        $gestion = new Commodite('GESTION_CANTINE', 'Gestion de la cantine', 'Canteen management', TypeValeur::Choix);
        $gestion->liste = 'GESTION';
        foreach ([
            new Commodite('AIRE_JEU', 'Aire de jeu', 'Playground', TypeValeur::Booleen), new Commodite('CANTINE_FONCTIONNELLE', 'Cantine fonctionnelle', 'Working canteen', TypeValeur::Booleen),
            new Commodite('PLACES', 'Places', 'Places', TypeValeur::Nombre), $eau, new ListeDiverse('PUITS', 'Puits', 'Well', 'EAU'), new ListeDiverse('CAMWATER', 'Camwater', 'Camwater', 'EAU'), $gestion, new ListeDiverse('INTERNE', 'Interne', 'In-house', 'GESTION'), new ListeDiverse('EXTERNE', 'Externe', 'External', 'GESTION'),
            new TypeLocal('INFIRMERIE', 'Infirmerie', 'Sick bay'), new TypeLocal('BIBLIOTHEQUE', 'Bibliothèque', 'Library'), new TypeLocal('ATELIER', 'Atelier', 'Workshop'),
            new Specialite('COME', 'Couture sur mesure', 'Tailoring', 'COME'),
        ] as $element) {
            $this->em()->persist($element);
        }
        $this->em()->flush();
    }

    /** CA : aire de jeu, infirmerie, bibliothèque, cantine ; « non renseigné » n'est pas « non ». */
    public function testCommoditesEtLocaux(): void
    {
        [$a, $b, $c] = $this->creerTrois();
        $this->repondre($a, 'AIRE_JEU', true);
        $this->repondre($b, 'AIRE_JEU', false);
        $this->repondre($c, 'CANTINE_FONCTIONNELLE', true);
        $this->repondre($a, 'PLACES', 40);
        $this->repondre($b, 'PLACES', 0);
        $this->repondre($a, 'GESTION_CANTINE', 'INTERNE');
        $this->repondre($a, 'SOURCE_EAU', 'PUITS');
        $this->repondre($a, 'SOURCE_EAU', 'CAMWATER');
        $this->repondre($b, 'SOURCE_EAU', 'PUITS');
        $this->installer($a, 'INFIRMERIE', 2);
        $this->installer($a, 'BIBLIOTHEQUE');
        $this->installer($b, 'INFIRMERIE', 0);
        $this->agir(Role::SuperAdmin);

        $f = self::filtre(...);
        foreach ([
            [$f('COMMODITE_AIRE_JEU', 'oui'), ['A']], [$f('COMMODITE_AIRE_JEU', 'non'), ['B']], [$f('COMMODITE_AIRE_JEU', 'vide'), ['C']],
            [$f('LOCAL_INFIRMERIE', 'oui'), ['A']], [$f('LOCAL_INFIRMERIE', 'non'), ['B']], [$f('LOCAL_INFIRMERIE', 'vide'), ['C']],
            [$f('LOCAL_INFIRMERIE', 'minimum', 2), ['A']], [$f('LOCAL_INFIRMERIE', 'maximum', 1), ['B']], [$f('LOCAL_INFIRMERIE', 'entre', ['de' => 0, 'a' => 2]), ['A', 'B']],
            [$f('LOCAL_BIBLIOTHEQUE', 'oui'), ['A']], [$f('COMMODITE_CANTINE_FONCTIONNELLE', 'oui'), ['C']],
            [$f('COMMODITE_PLACES', 'egal', 0), ['B']], [$f('COMMODITE_PLACES', 'vide'), ['C']], [$f('COMMODITE_PLACES', 'different', 0), ['A', 'C']],
            [$f('COMMODITE_GESTION_CANTINE', 'parmi', ['INTERNE', 'EXTERNE']), ['A']], [$f('COMMODITE_GESTION_CANTINE', 'hors', ['INTERNE']), ['B', 'C']], [$f('COMMODITE_GESTION_CANTINE', 'vide'), ['B', 'C']],
            [$f('COMMODITE_SOURCE_EAU', 'un', ['PUITS', 'CAMWATER']), ['A', 'B']], [$f('COMMODITE_SOURCE_EAU', 'tous', ['PUITS', 'CAMWATER']), ['A']],
            [$f('COMMODITE_SOURCE_EAU', 'aucun', ['CAMWATER']), ['B', 'C']], [$f('COMMODITE_SOURCE_EAU', 'vide'), ['C']], [$f('COMMODITE_SOURCE_EAU', 'rempli'), ['A', 'B']],
            // Mode avancé (docs/13 §3.3).
            [self::groupe('OU', self::groupe('ET', $f('LOCAL_INFIRMERIE', 'oui'), $f('LOCAL_BIBLIOTHEQUE', 'oui')), $f('COMMODITE_CANTINE_FONCTIONNELLE', 'oui')), ['A', 'C']],
            [self::groupe('ET', $f('LOCAL_INFIRMERIE', 'oui'), $f('COMMODITE_CANTINE_FONCTIONNELLE', 'oui')), []],
            [self::groupe('NON', $f('COMMODITE_AIRE_JEU', 'oui'), $f('COMMODITE_CANTINE_FONCTIONNELLE', 'oui')), ['B']],
            [self::groupe('NON', self::groupe('NON', $f('COMMODITE_PLACES', 'minimum', 1))), ['A']],
            // Sauf 10 places et plus : ceux qui n'ont pas répondu restent.
            [self::groupe('NON', $f('COMMODITE_PLACES', 'minimum', 10)), ['B', 'C']],
        ] as [$filtre, $attendus]) {
            self::assertSame($attendus, $this->rechercher($filtre), (string) json_encode($filtre));
        }
    }

    /** CA : atelier de couture (spécialité COME ou atelier rattaché), natures « au moins une de / toutes ». */
    public function testSpecialitesEtNatures(): void
    {
        [$a, $b, $c] = $this->creerTrois('TECHNIQUE');
        $b->definirIdentite($b->getNom(), $b->getTypeEnseignement(), $b->getOrdre(), null, [$this->element(NatureTechnique::class, 'COMMERCIAL'), $this->element(NatureTechnique::class, 'INDUSTRIEL')]);
        $this->ouvrirClasses($a, 'T_FR_AN1//COME', 'T_FR_AN1//COMPTA');
        $this->ouvrirClasses($c, 'T_FR_AN1//COMPTA');
        $this->installer($b, 'ATELIER', 1, 'COME');
        $this->installer($c, 'ATELIER', 3);
        $this->agir(Role::SuperAdmin);

        $f = self::filtre(...);
        foreach ([
            [self::groupe('OU', $f('SPECIALITE', 'un', ['COME']), $f('ATELIER_SPECIALITE', 'un', ['COME'])), ['A', 'B']],
            [$f('SPECIALITE', 'un', ['COME', 'COMPTA']), ['A', 'C']], [$f('SPECIALITE', 'tous', ['COME', 'COMPTA']), ['A']], [$f('SPECIALITE', 'aucun', ['COME']), ['B', 'C']],
            [$f('NATURES', 'un', ['COMMERCIAL', 'INDUSTRIEL']), ['A', 'B', 'C']], [$f('NATURES', 'tous', ['COMMERCIAL', 'INDUSTRIEL']), ['B']], [$f('NATURES', 'aucun', ['INDUSTRIEL']), ['A', 'C']],
            [$f('NOMBRE_CLASSES', 'egal', 2), ['A']], [$f('NOMBRE_CLASSES', 'maximum', 0), ['B']], [$f('NATURE_SPECIALITE', 'un', ['COMMERCIAL']), ['A', 'C']],
        ] as [$filtre, $attendus]) {
            self::assertSame($attendus, $this->rechercher($filtre), (string) json_encode($filtre));
        }
    }

    /** CA : plage de dates, composantes du matricule. */
    public function testDatesEtMatricule(): void
    {
        $a = $this->creerFicheComplete('GENERAL/PUBLIC', 'A', '2024-09-01');
        $b = $this->creerFicheComplete('GENERAL/PRIVE_LAIC', 'B', '2025-09-01');
        $this->creerFiche('GENERAL/PUBLIC', 'C');
        // 23 h 30 à Yaoundé le 14, puis minuit et demi le 15.
        $this->forcer($a, "matricule = '2FA1GJP1240001', annee_ouverture_matricule = 2024, numero_ordre = 1, matricule_instantane = '{\"region\":{\"code\":\"CENTRE\"},\"ordre\":{\"code\":\"PUBLIC\"}}', cree_le = '2026-03-14 22:30:00'");
        $this->forcer($b, "matricule = '2FA2GJP1250002', annee_ouverture_matricule = 2025, numero_ordre = 2, matricule_instantane = '{\"region\":{\"code\":\"CENTRE\"},\"ordre\":{\"code\":\"PRIVE_LAIC\"}}', cree_le = '2026-03-14 23:30:00'");
        $this->agir(Role::SuperAdmin);

        $f = self::filtre(...);
        foreach ([
            [$f('DATE_OUVERTURE', 'entre', ['de' => '2024-09-01', 'a' => '2025-08-31']), ['A']], [$f('DATE_OUVERTURE', 'entre', ['de' => '2024-09-02', 'a' => '2025-09-01']), ['B']],
            [$f('DATE_OUVERTURE', 'avant', '2025-09-01'), ['A']], [$f('DATE_OUVERTURE', 'apres', '2024-09-01'), ['B']], [$f('DATE_OUVERTURE', 'vide'), ['C']],
            [$f('ANCIENNETE', 'maximum', 1000), ['A', 'B']], [$f('ANCIENNETE', 'minimum', 1000), []],
            [$f('CREE_LE', 'entre', ['de' => '2026-03-14', 'a' => '2026-03-14']), ['A']], [$f('CREE_LE', 'entre', ['de' => '2026-03-15', 'a' => '2026-03-15']), ['B']],
            [$f('CREE_LE', 'derniers_jours', 1), ['C']],
            [$f('MATRICULE', 'commence_par', '2fa1'), ['A']], [$f('MATRICULE', 'contient', '0002'), ['B']], [$f('IMMATRICULE', 'non'), ['C']],
            [$f('MATRICULE_REGION', 'parmi', ['CENTRE']), ['A', 'B']], [$f('MATRICULE_ORDRE', 'parmi', ['PRIVE_LAIC']), ['B']], [$f('MATRICULE_ORDRE', 'vide'), ['C']],
            [$f('ANNEE_OUVERTURE', 'entre', ['de' => 2024, 'a' => 2024]), ['A']], [$f('NUMERO_ORDRE', 'minimum', 2), ['B']],
        ] as [$filtre, $attendus]) {
            self::assertSame($attendus, $this->rechercher($filtre), (string) json_encode($filtre));
        }
    }

    public function testPersonnesEtPosition(): void
    {
        [$a, $b, $c] = $this->creerTrois();
        $auteur = $this->creerUtilisateur('auteur@minesec.test');
        $fondateur = new Fondateur($a);
        $fondateur->definirPersonneMorale('Diocèse de Yaoundé', null);
        foreach ([
            $fondateur, new ChefEtablissement($a, 'Ancien', new \DateTimeImmutable('2010-01-01')), new ChefEtablissement($a, 'Actuel', new \DateTimeImmutable('2020-01-01')),
            new ChefEtablissement($b, 'Futur', new \DateTimeImmutable('+10 days')), new PositionGps($c, '3.900000', '11.500000', SourcePosition::Agent, $auteur, new \DateTimeImmutable()),
        ] as $element) {
            $this->em()->persist($element);
        }
        $this->em()->flush();
        $this->forcer($a, 'latitude_courante = 3.848000, longitude_courante = 11.502100');
        $this->agir(Role::SuperAdmin);

        $f = self::filtre(...);
        $autour = static fn (int $rayon): array => $f('LIEU', 'rayon', ['latitude' => 3.848, 'longitude' => 11.5021, 'rayon_m' => $rayon]);
        foreach ([
            [$f('FONDATEUR_NOM', 'contient', 'diocese'), ['A']], [$f('CHEF_NOM', 'contient', 'a'), ['A']], [$f('CHEF_NOM', 'egal', 'Ancien'), []], [$f('SANS_CHEF', 'oui'), ['B', 'C']],
            [$f('POSITION', 'un', ['VALIDEE']), ['A']], [$f('POSITION', 'un', ['EN_ATTENTE']), ['C']], [$f('POSITION', 'un', ['AUCUNE', 'EN_ATTENTE']), ['B', 'C']], [$f('POSITION', 'aucun', ['AUCUNE']), ['A', 'C']],
            [$autour(100), ['A']], [self::groupe('NON', $autour(100)), ['B', 'C']],
            [$f('LIEU', 'rectangle', ['sud' => 3.8, 'nord' => 3.9, 'ouest' => 11.5, 'est' => 11.6]), ['A']], [$f('LIEU', 'rectangle', ['sud' => 3.9, 'nord' => 4, 'ouest' => 11.5, 'est' => 11.6]), []],
        ] as [$filtre, $attendus]) {
            self::assertSame($attendus, $this->rechercher($filtre), (string) json_encode($filtre));
        }
    }

    /** Chaque filtre du catalogue, avec chacune de ses comparaisons, donne une requête valable ; son contraire la complète. */
    public function testToutLeCatalogue(): void
    {
        $this->creerTrois();
        $compte = $this->creerUtilisateur('super@minesec.test', role: Role::SuperAdmin);
        $recherche = self::getContainer()->get(RechercheEtablissements::class);
        $champs = self::getContainer()->get(CatalogueFiltres::class)->champs($compte);
        self::assertGreaterThan(80, \count($champs));
        foreach ($champs as $champ) {
            foreach ($champ->operateurs as $operateur) {
                $valeur = $this->exemple($champ, $operateur);
                if ([] === $valeur) {
                    continue;
                }
                $filtre = self::filtre($champ->code, $operateur->value, $valeur);
                [$total, $reste] = array_map(static fn (array $f): int => $recherche->compter($recherche->requete(new DemandeRecherche(filtre: $f), $compte, Permission::EtablissementVoir)), [$filtre, self::groupe('NON', $filtre)]);
                self::assertSame(3, $total + $reste, "$champ->code $operateur->value");
            }
        }
    }

    /** RG-102 : le périmètre s'ajoute toujours, même à un groupe OU ou NON. */
    public function testPerimetre(): void
    {
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Même nom', 'YAOUNDE_1');
        $public = $this->creerFiche('GENERAL/PUBLIC', 'Même nom', 'YAOUNDE_1');
        $this->creerFiche('TECHNIQUE', 'Technique');
        $doublon = self::filtre('DOUBLON_SUSPECTE', 'oui');
        $partout = self::groupe('NON', self::filtre('NOM', 'egal', 'introuvable'));

        $this->agir(Role::Agent, 'DESG');
        self::assertSame(['Même nom', 'Même nom'], $this->rechercher($partout));
        self::assertCount(2, $this->rechercher($doublon));
        $this->agir(Role::Agent, 'DESG/PRIVE');
        self::assertSame(['Même nom'], $this->rechercher($partout));
        self::assertSame([], $this->rechercher($doublon), 'un doublon hors périmètre ne se révèle pas');
        self::assertSame(['Même nom'], $this->rechercher(self::groupe('OU', self::filtre('SECTEUR', 'parmi', ['PUBLIC']), self::filtre('SECTEUR', 'parmi', ['PRIVE']))));
        // Transféré à la DESTP : la DESG le lit encore, sans plus le valider.
        $public = $this->em()->find(Etablissement::class, $public->getId()) ?? self::fail();
        $this->forcer($public, "statut_dossier = 'A_VALIDER', direction_courante_id = ".$this->directions['DESTP']->getId());
        $this->agir(Role::Directeur, 'DESG');
        self::assertSame(['Même nom', 'Même nom'], $this->rechercher());
        self::assertSame([], $this->rechercher(autres: ['a_valider' => true]));
        $this->agir(Role::Directeur, 'DESTP');
        self::assertSame(['Même nom'], $this->rechercher(autres: ['a_valider' => true]));
    }

    public function testMotsTriEtPages(): void
    {
        $a = $this->creerFiche('GENERAL/PUBLIC', 'Lycée 100% Réussite', 'DOUALA_1');
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Collège Laïc');
        $a->ville = 'Douala';
        $this->em()->flush();
        $this->agir(Role::SuperAdmin);
        foreach ([['laic COLLEGE', ['Collège Laïc']], ['douala', ['Lycée 100% Réussite']], ['%', ['Lycée 100% Réussite']], ["' OR 1=1 --", []]] as [$mots, $attendus]) {
            self::assertSame($attendus, $this->rechercher(autres: ['recherche' => $mots]), $mots);
        }
        self::assertSame(['Collège Laïc', 'Lycée 100% Réussite'], $this->rechercher(autres: ['tri' => 'ORDRE']), 'Privé laïc avant Public');
        foreach ([false, true] as $sens) {
            self::assertSame(['Lycée 100% Réussite', 'Collège Laïc'], $this->rechercher(autres: ['tri' => 'ARRONDISSEMENT', 'decroissant' => $sens]), 'sans arrondissement : à la fin');
        }
        self::assertSame(['Collège Laïc', 'Lycée 100% Réussite'], $this->rechercher(autres: ['page' => 9, 'par_page' => 7]));
        $this->rechercher(autres: ['page' => 9, 'par_page' => 7, 'tri' => 'COMPLETUDE']);
        self::assertSame([1, 1, 25], [$this->lu('page'), $this->lu('pages'), $this->lu('par_page')]);

        foreach ([0, \PHP_INT_MAX] as $page) {
            $this->envoyer('POST', self::RECHERCHE, ['page' => $page]);
            self::assertResponseStatusCodeSame(422);
        }

        $codes = ['REGION', 'ORDRE', 'SECTEUR', 'STATUT_DEPUIS', 'COMPLETUDE', 'CHEF_NOM', 'NOMBRE_CLASSES'];
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        $this->rechercher(autres: ['colonnes' => $codes, 'tri' => 'ORDRE']);
        $valeurs = (array) $this->lu('lignes.1.valeurs');
        self::assertSame($codes, array_keys($valeurs));
        self::assertSame([null, 'Lay private', 'Private', '2020-09-01'], \array_slice(array_values($valeurs), 0, 4));
        self::assertSame(0, $valeurs['NOMBRE_CLASSES']);
        foreach (array_keys(self::getContainer()->get(Colonnes::class)->permises($this->agir(Role::SuperAdmin))) as $code) {
            self::assertCount(2, $this->rechercher(autres: ['tri' => $code, 'colonnes' => [$code]]), (string) $code);
        }
    }

    /** CA : un arbre invalide ou un champ inconnu est refusé. */
    public function testArbresRefuses(): void
    {
        $this->agir(Role::SuperAdmin);
        $f = self::filtre(...);
        $profond = $f('NOM', 'rempli');
        for ($i = 0; $i < 6; ++$i) {
            $profond = self::groupe('ET', $profond);
        }
        foreach ([
            'illisible' => [[], ['champ' => 'NOM'], ['groupe' => 'ET'], ['groupe' => 'ET', 'elements' => []], ['groupe' => 'ET', 'elements' => ['x']], ['groupe' => 'XOR', 'elements' => [$f('NOM', 'rempli')]], $f('NOM', 'rempli') + ['sql' => '1=1']],
            'filtre_inconnu' => [$f('e.nom', 'rempli'), $f('INCONNU', 'oui')],
            'comparaison_inconnue' => [$f('NOM', 'minimum', 1), $f('NOM', '= 1 OR', 'x'), $f('SUPERFICIE_M2', 'oui')],
            'valeur_incorrecte' => [
                $f('NOM', 'contient'), $f('NOM', 'contient', ['a']), $f('NOM', 'contient', str_repeat('a', 201)), $f('ORDRE', 'parmi', []), $f('ORDRE', 'parmi', 'PUBLIC'), $f('ORDRE', 'parmi', [['x']]),
                $f('SUPERFICIE_M2', 'minimum', '1 OR 1=1'), $f('SUPERFICIE_M2', 'entre', 5), $f('CREE_LE', 'avant', '2026-02-30'), $f('CREE_LE', 'derniers_jours', 0),
                $f('LIEU', 'rayon', ['latitude' => 95, 'longitude' => 1, 'rayon_m' => 10]), $f('LIEU', 'rayon', ['latitude' => 5, 'longitude' => 1]),
            ],
            'valeur_inconnue' => [$f('ORDRE', 'parmi', ['PUBLIC', 'X']), $f('SECTEUR', 'parmi', ['X'])],
            'trop_profond' => [$profond],
            'trop_de_filtres' => [self::groupe('OU', ...array_fill(0, 51, $f('NOM', 'rempli')))],
        ] as $cle => $filtres) {
            foreach ($filtres as $filtre) {
                $this->envoyer('POST', self::RECHERCHE, ['filtre' => $filtre]);
                self::assertResponseStatusCodeSame(422, "$cle ".json_encode($filtre));
                self::assertSame("recherche.$cle", $this->lu('cle'), (string) json_encode($filtre));
            }
        }
    }

    /** Un filtre, une colonne ou un tri sur une donnée personnelle est refusé à qui ne peut pas la lire. */
    public function testDonneesPersonnelles(): void
    {
        $fiche = $this->creerFiche();
        $this->em()->persist(new ChefEtablissement($fiche, 'Chef', new \DateTimeImmutable('2020-01-01')));
        $this->em()->flush();
        $demandes = ['filtre_inconnu' => ['filtre' => self::filtre('CHEF_NOM', 'contient', 'chef')], 'colonne_inconnue' => ['colonnes' => ['CHEF_NOM']], 'colonne_inconnue ' => ['tri' => 'CHEF_NOM']];
        $this->agir(Role::Consultation, '*');
        foreach ($demandes as $cle => $demande) {
            $this->envoyer('POST', self::RECHERCHE, $demande);
            self::assertResponseStatusCodeSame(422);
            self::assertSame('recherche.'.trim($cle), $this->lu('cle'));
        }
        $this->agir(Role::Agent, 'DESG');
        foreach ($demandes as $demande) {
            $this->envoyer('POST', self::RECHERCHE, $demande);
            self::assertSame(1, $this->lu('total'));
        }
    }

    /**
     * @param list<string> $lignes
     * @param list<string> $attendus
     */
    #[TestWith([['DESG'], ['Collège Laïc', 'Lycée Général']])]
    #[TestWith([['DESG/PRIVE'], ['Collège Laïc']])]
    #[TestWith([['DEN//NORMAL_TECHNIQUE'], ['ENIET']])]
    #[TestWith([['DESG/PUBLIC', 'DESTP'], ['Lycée Général', 'Lycée Technique']])]
    #[TestWith([['*'], ['Collège Laïc', 'ENIET', 'Lycée Général', 'Lycée Technique']])]
    #[TestWith([[], []])]
    public function testListeLimiteeAuPerimetre(array $lignes, array $attendus): void
    {
        $this->creerFiche('GENERAL/PUBLIC', 'Lycée Général');
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Collège Laïc');
        $this->creerFiche('TECHNIQUE', 'Lycée Technique');
        $this->creerFiche('NORMAL/PUBLIC/NORMAL_TECHNIQUE', 'ENIET');
        $this->agir(Role::Directeur, ...$lignes);
        self::assertSame($attendus, $this->rechercher());
        self::assertSame(\count($attendus), $this->lu('total'));
    }

    /** US-092 : colonnes gardées avec le compte ; une colonne qu'il ne peut plus lire disparaît. */
    public function testColonnesChoisies(): void
    {
        $this->creerFiche();
        $compte = $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/colonnes');
        self::assertSame($this->lu('par_defaut'), $this->lu('choisies'));
        self::assertContains('CHEF_NOM', $this->colonne('colonnes'));
        $this->envoyer('PUT', self::ADRESSE.'/colonnes', ['colonnes' => ['CHEF_NOM', 'VILLE']]);
        self::assertResponseIsSuccessful();
        self::assertSame(['VILLE', 'CHEF_NOM'], $this->lu('choisies'));
        // Un filtre renommé renomme sa colonne.
        $this->em()->persist(new ChampFiltrable(array_column(ChampsFixes::tous(), null, 'code')['CHEF_NOM'], 'Responsable', 'Head'));
        $this->em()->flush();
        $this->rechercher();
        self::assertSame('Responsable', $this->lu('colonnes.1.libelle'));
        self::assertSame(['VILLE', 'CHEF_NOM'], $this->colonne('colonnes'));
        self::assertSame(['Ville', 'TEXTE'], [$this->lu('colonnes.0.libelle'), $this->lu('colonnes.0.type')]);
        foreach (['e.nom', ['VILLE']] as $colonne) {
            $this->envoyer('PUT', self::ADRESSE.'/colonnes', ['colonnes' => ['VILLE', $colonne]]);
            self::assertResponseStatusCodeSame(422);
        }

        $this->em()->getConnection()->executeStatement("UPDATE utilisateur SET role = 'CONSULTATION' WHERE id = ".$compte->getId());
        $this->client->getCookieJar()->clear();
        $this->connecter($compte->getEmail());
        $this->client->request('GET', self::ADRESSE.'/colonnes');
        self::assertSame(['VILLE'], $this->lu('choisies'));
        self::assertNotContains('CHEF_NOM', $this->colonne('colonnes'));
        $this->envoyer('PUT', self::ADRESSE.'/colonnes', ['colonnes' => ['CHEF_NOM']]);
        self::assertResponseStatusCodeSame(422);
    }

    #[TestWith([true, 403])]
    #[TestWith([false, 401])]
    public function testRefus(bool $connecte, int $statut): void
    {
        $fiche = $this->creerFiche();
        if ($connecte) {
            $this->agirPourEtablissement($fiche);
        }
        foreach ([['POST', self::RECHERCHE], ['GET', self::ADRESSE.'/colonnes'], ['PUT', self::ADRESSE.'/colonnes']] as [$methode, $adresse]) {
            $this->envoyer($methode, $adresse, []);
            self::assertResponseStatusCodeSame($statut, $adresse);
        }
    }

    /** @return array{Etablissement, Etablissement, Etablissement} */
    private function creerTrois(string $genre = 'GENERAL/PUBLIC'): array
    {
        return [$this->creerFiche($genre, 'A'), $this->creerFiche($genre, 'B'), $this->creerFiche($genre, 'C')];
    }

    /** @return mixed valeur acceptée ; liste vide : rien à choisir */
    private function exemple(Champ $champ, Operateur $operateur): mixed
    {
        if ($operateur->sansValeur()) {
            return null;
        }
        if (null !== $champ->liste) {
            return \array_slice(array_column(self::getContainer()->get(Valeurs::class)->proposer($champ->liste), 'code'), 0, 2);
        }

        return match ($operateur) {
            Operateur::Rayon => ['latitude' => 3.8, 'longitude' => 11.5, 'rayon_m' => 1000],
            Operateur::Rectangle => ['sud' => 3, 'nord' => 4, 'ouest' => 11, 'est' => 12],
            Operateur::Entre => TypeFiltre::Date === $champ->type ? ['de' => '2020-01-01', 'a' => '2021-01-01'] : ['de' => 1, 'a' => 2],
            Operateur::Avant, Operateur::Apres => '2020-01-01',
            Operateur::DerniersJours, Operateur::DerniersMois => 3,
            default => TypeFiltre::Texte === $champ->type ? 'a' : 1,
        };
    }
}
