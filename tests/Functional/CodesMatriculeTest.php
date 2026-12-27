<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Codification\CompteurEtablissements;
use App\Codification\Dto\ChangementCode;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Codification\GestionCodes;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\Zone;
use App\Referentiel\Secteur;
use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-013 : codes du matricule et versions de codification. */
final class CodesMatriculeTest extends ApiTestCase
{
    private const string ADRESSE = '/api/admin/codes';

    #[TestWith(['GET', ''])]
    #[TestWith(['GET', '/region/1'])]
    #[TestWith(['PUT', '/region/1'])]
    public function testReserveAuSuperAdministrateur(string $methode, string $adresse): void
    {
        $this->envoyer($methode, self::ADRESSE.$adresse, ['code_matricule' => 'A']);
        self::assertResponseStatusCodeSame(401);

        $this->creerUtilisateur(role: Role::Directeur);
        $this->connecter();
        $this->envoyer($methode, self::ADRESSE.$adresse, ['code_matricule' => 'A']);
        self::assertResponseStatusCodeSame(403);
    }

    /** Chaque sorte de code se modifie, crée une version et se retrouve au journal. */
    public function testChaqueCodeSeModifieEtCreeUneVersion(): void
    {
        $administrateur = $this->administrer();
        $region = new Region('R', 'Région', null, 'X');
        $departement = new Departement('D', 'Département', null, $region);
        $departement->codeMatricule = 'XC';
        $arrondissement = new Arrondissement('A', 'Arrondissement', null, $departement); // Sans code au départ.
        $type = new TypeEnseignement('T', 'Type', null, $direction = new Direction('D', 'Direction'));
        $elements = [
            'region' => [$region, 'X', 'Y'],
            'departement' => [$departement, 'XC', 'YC'],
            'arrondissement' => [$arrondissement, null, 'YCC'],
            'ordre' => [new Ordre('O', 'Ordre', null, Secteur::Prive, '8'), '8', '9'],
            'sous_systeme' => [new SousSysteme('S', 'Sous-système', null, 'S'), 'S', 'Z'],
            'mode_fonctionnement' => [new ModeFonctionnement('M', 'Mode', null, 'M'), 'M', 'N'],
            'cycle' => [new Cycle('C', 'Cycle', null, '55'), '55', '56'],
            'regle_code_type' => [new RegleCodeType($type, 'A+B', 'T1'), 'T1', 'Q'],
        ];
        $this->ajouter($direction, $type, ...array_column($elements, 0));

        $version = 0;
        foreach ($elements as $liste => [$element, $ancien, $nouveau]) {
            $this->envoyer('PUT', self::ADRESSE."/$liste/{$element->getId()}", ['code_matricule' => $nouveau, 'commentaire' => ' Arrêté 12 ']);
            self::assertResponseIsSuccessful($liste);
            self::assertSame([$nouveau, ++$version], [$this->corps()['code_matricule'], $this->corps()['version']], $liste);

            $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => $liste, 'action' => ActionAudit::Modification]);
            self::assertNotNull($entree);
            self::assertSame(['code_matricule' => $ancien], $entree->getAvant());
            self::assertSame(['code_matricule' => $nouveau], $entree->getApres());
            self::assertSame($administrateur, $entree->getUtilisateurId());
        }

        $versions = $this->em()->getRepository(CodificationVersion::class)->findBy([], ['numero' => 'ASC']);
        self::assertCount(8, $versions);
        self::assertSame("region R : X → Y\nArrêté 12", $versions[0]->getCommentaire());
        self::assertSame("arrondissement A : ∅ → YCC\nArrêté 12", $versions[2]->getCommentaire());
        self::assertSame("regle_code_type T A+B : T1 → Q\nArrêté 12", $versions[7]->getCommentaire());
        self::assertSame($administrateur, $versions[0]->getCreePar()?->getId());
    }

    #[TestWith(['', 'referentiel.requis'])]
    #[TestWith(['y', 'code_matricule.format'])]
    #[TestWith(['É', 'code_matricule.format'])]
    #[TestWith(['-', 'code_matricule.format'])]
    #[TestWith(['YY', 'code_matricule.format'])]
    #[TestWith(['Z', 'code_matricule.pris'])]
    #[TestWith(['X', 'code_matricule.inchange'])]
    public function testUnCodeInvalideEstRefuseAvecUnMessage(string $code, string $refus): void
    {
        $this->administrer();
        $this->ajouter($region = new Region('R', 'Région', null, 'X'), new Region('AUTRE', 'Autre', null, 'Z'));

        $this->envoyer('PUT', self::ADRESSE.'/region/'.$region->getId(), ['code_matricule' => $code]);

        self::assertSame(['code_matricule' => $refus], $this->refus());
        // Rien n'est consommé : ni version, ni changement.
        $this->em()->clear();
        self::assertSame(0, $this->em()->getRepository(CodificationVersion::class)->count());
        self::assertSame('X', $this->em()->find(Region::class, $region->getId())?->codeMatricule);
    }

    #[TestWith(['Q', null])]
    #[TestWith(['QQ', null])]
    #[TestWith(['QQQ', 'code_matricule.format_variable'])]
    #[TestWith(['T2', 'code_matricule.pris'])]
    public function testUnCodeDeTypeAUnOuDeuxCaracteres(string $code, ?string $refus): void
    {
        $this->administrer();
        $type = new TypeEnseignement('T', 'Type', null, $direction = new Direction('D', 'Direction'));
        $this->ajouter($direction, $type, $regle = new RegleCodeType($type, 'A', 'T1'), new RegleCodeType($type, 'B', 'T2'));

        $this->envoyer('PUT', self::ADRESSE.'/regle_code_type/'.$regle->getId(), ['code_matricule' => $code]);

        null === $refus ? self::assertResponseIsSuccessful() : self::assertSame(['code_matricule' => $refus], $this->refus());
    }

    public function testUnCodeDOrdreSePartageDansSonSecteurSeulement(): void
    {
        $this->administrer();
        $this->ajouter(
            $public = new Ordre('P', 'Public', null, Secteur::Public, '1'),
            new Ordre('L', 'Laïc', null, Secteur::Prive, '2'),
            $catholique = new Ordre('C', 'Catholique', null, Secteur::Prive, '3'),
        );

        $this->envoyer('PUT', self::ADRESSE.'/ordre/'.$catholique->getId(), ['code_matricule' => '2']);
        self::assertResponseIsSuccessful();
        $this->envoyer('PUT', self::ADRESSE.'/ordre/'.$public->getId(), ['code_matricule' => '2']);
        self::assertSame(['code_matricule' => 'code_matricule.autre_secteur'], $this->refus());
    }

    /** RG-72, avec un décompte simulé : les établissements arrivent au jalon 3 (docs/11, dépendances). */
    public function testNombreDEtablissementsConcernes(): void
    {
        $this->client->disableReboot();
        self::getContainer()->set(CompteurEtablissements::class, new class implements CompteurEtablissements {
            public function compter(Referentiel|RegleCodeType $element): int
            {
                return $element instanceof Region && 'X' === $element->codeMatricule ? 42 : 0;
            }
        });
        $this->administrer();
        $this->ajouter($region = new Region('R', 'Région', null, 'X'));

        $this->client->request('GET', self::ADRESSE.'/region/'.$region->getId());
        self::assertSame(42, $this->corps()['etablissements']);
        $this->envoyer('PUT', self::ADRESSE.'/region/'.$region->getId(), ['code_matricule' => 'Y']);
        self::assertSame(0, $this->corps()['etablissements']);
    }

    public function testEcartsGeographiquesSignalesSansBloquer(): void
    {
        $this->administrer();
        $region = new Region('R', 'Région', null, '1');
        $departement = new Departement('D', 'Mayo-Rey', null, $region);
        $departement->codeMatricule = '1I';
        $arrondissement = new Arrondissement('A', 'Touboro', null, $departement);
        $arrondissement->codeMatricule = '1IC';
        $this->ajouter($region, $departement, $arrondissement, new Arrondissement('SANS', 'Sans code', null, $departement));

        $this->client->request('GET', self::ADRESSE.'/departement/'.$departement->getId());
        self::assertSame([], $this->corps()['avertissements']);

        $this->envoyer('PUT', self::ADRESSE.'/departement/'.$departement->getId(), ['code_matricule' => '2D']);
        self::assertResponseIsSuccessful();
        $avertissements = $this->corps()['avertissements'];
        self::assertIsArray($avertissements);
        self::assertCount(2, $avertissements);
        $texte = json_encode($avertissements, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('région (« 1 »)', $texte);
        self::assertStringContainsString('1 arrondissement(s)', $texte);

        foreach (['arrondissement' => $arrondissement, 'region' => $region] as $liste => $element) {
            $this->client->request('GET', self::ADRESSE."/$liste/{$element->getId()}");
            self::assertCount(1, (array) $this->corps()['avertissements'], $liste);
        }
    }

    public function testApercu(): void
    {
        $this->administrer();
        $region = new Region('R', 'Région', null, '1');
        $departement = new Departement('D', 'Département', null, $region);
        $this->ajouter($region, $departement);
        $this->envoyer('PUT', self::ADRESSE.'/region/'.$region->getId(), ['code_matricule' => '2']);

        $this->client->request('GET', self::ADRESSE);
        self::assertResponseIsSuccessful();
        ['listes' => $listes, 'versions' => $versions] = $this->corps();
        self::assertIsArray($listes);
        self::assertSame(
            ['region' => 0, 'departement' => 1, 'arrondissement' => 0, 'sous_systeme' => 0, 'cycle' => 0, 'ordre' => 0, 'mode_fonctionnement' => 0],
            array_column($listes, 'sans_code', 'nom'),
        );
        self::assertIsArray($versions);
        self::assertSame(['agent@minesec.test'], array_column($versions, 'auteur'));
    }

    /** RG-93 : l'historique ne montre pas les noms techniques ; le motif saisi reste tel quel (RG-95). */
    #[TestWith(['fr', 'Régions R : X → Y', "Code du type d'enseignement T", 'Chargement des listes de référence', 'Zones : Z'])]
    #[TestWith(['en', 'Regions R : X → Y', 'Education type code T', 'Loading of the reference lists', 'Areas : Z'])]
    public function testHistoriqueDansLaLangue(string $langue, string $region, string $regle, string $chargement, string $ajout): void
    {
        $this->administrer();
        $this->envoyer('PUT', '/api/session/langue', ['langue' => $langue]);
        foreach (["region R : X → Y\nregion mal saisie", 'regle_code_type T : T1 → Q', 'app:referentiels:charger', 'zone : Z', 'inconnu : Z', null] as $i => $commentaire) {
            $this->em()->persist(new CodificationVersion($i + 1, $commentaire, null, new \DateTimeImmutable()));
        }
        $this->em()->flush();

        $this->client->request('GET', self::ADRESSE);
        self::assertSame(
            [null, 'inconnu : Z', $ajout, $chargement, $regle.' : T1 → Q', "$region\nregion mal saisie"],
            array_column((array) $this->corps()['versions'], 'commentaire'),
        );
    }

    /** Deux administrateurs en même temps : le journal reçoit la vraie ancienne valeur. */
    public function testAncienneValeurRelueAvantLEcriture(): void
    {
        $this->ajouter($region = new Region('R', 'Région', null, 'X'));
        $this->em()->getConnection()->executeStatement("UPDATE region SET code_matricule = 'Y' WHERE id = ?", [$region->getId()]);
        self::assertSame('X', $region->codeMatricule);

        self::getContainer()->get(GestionCodes::class)->changer($region, new ChangementCode('Z'));

        self::assertSame('region R : Y → Z', $this->em()->getRepository(CodificationVersion::class)->findOneBy([])?->getCommentaire());
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'region', 'action' => ActionAudit::Modification]);
        self::assertSame(['code_matricule' => 'Y'], $entree?->getAvant());
    }

    public function testListeSansCodeOuElementInconnu(): void
    {
        $this->administrer();
        $this->ajouter($zone = new Zone('Z', 'Zone'));

        foreach (["/zone/{$zone->getId()}", '/region/999999', '/region/99999999999999999999', '/regle_code_type/999999', '/utilisateur/1'] as $adresse) {
            $this->client->request('GET', self::ADRESSE.$adresse);
            self::assertResponseStatusCodeSame(404, $adresse);
        }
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

    /** @return array<mixed> clé du refus par champ */
    private function refus(): array
    {
        self::assertResponseStatusCodeSame(422);
        $violations = $this->corps()['violations'];
        self::assertIsArray($violations);

        return array_column($violations, 'cle', 'champ');
    }
}
