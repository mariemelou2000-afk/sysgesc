<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Codification\ReglesCodeType;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\TypeEnseignement;
use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-015 : règles de code du type. */
final class ReglesCodeTypeTest extends ApiTestCase
{
    private const string ADRESSE = '/api/admin/codes/regles';

    private TypeEnseignement $technique;
    private TypeEnseignement $polyvalent;
    private TypeEnseignement $general;
    /** @var array<string, NatureTechnique> */
    private array $natures = [];

    #[TestWith(['GET'])]
    #[TestWith(['POST'])]
    public function testReserveAuSuperAdministrateur(string $methode): void
    {
        $this->envoyer($methode, self::ADRESSE, []);
        self::assertResponseStatusCodeSame(401);

        $this->creerUtilisateur(role: Role::Directeur);
        $this->connecter();
        $this->envoyer($methode, self::ADRESSE, []);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em()->getRepository(RegleCodeType::class)->count());
    }

    /** CA : ajouter AGRICOLE+INDUSTRIEL → TZ rend cette combinaison utilisable. */
    public function testAjouterUneCombinaisonLaRendUtilisable(): void
    {
        $this->preparer();
        self::assertNull($this->code($this->technique, 'INDUSTRIEL', 'AGRICOLE'));
        self::assertContains('Technique : Agricole + Industriel', $this->sansRegle());

        // Natures envoyées dans le désordre : la signature est triée.
        $this->ajouterRegle($this->technique, ['INDUSTRIEL', 'AGRICOLE'], 'TZ', ['commentaire' => 'Arrêté 7']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['TZ', 1], [$this->corps()['code_matricule'], $this->corps()['version']]);

        self::assertSame('TZ', $this->code($this->technique, 'INDUSTRIEL', 'AGRICOLE'));
        self::assertSame('TZ', $this->code($this->technique, 'AGRICOLE', 'INDUSTRIEL'));
        self::assertNotContains('Technique : Agricole + Industriel', $this->sansRegle());

        $version = $this->em()->getRepository(CodificationVersion::class)->findOneBy([]);
        self::assertSame("regle_code_type TECHNIQUE AGRICOLE+INDUSTRIEL : ∅ → TZ\nArrêté 7", $version?->getCommentaire());
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'regle_code_type', 'action' => ActionAudit::Creation], ['id' => 'DESC']);
        self::assertSame('TZ', $entree?->getApres()['code_matricule'] ?? null);
    }

    public function testLaCombinaisonExactePasseAvantLaRegleGenerale(): void
    {
        $this->preparer();
        self::assertSame('W', $this->code($this->polyvalent, 'AGRICOLE'));

        $this->ajouterRegle($this->polyvalent, ['AGRICOLE'], 'X');
        self::assertResponseStatusCodeSame(201);
        self::assertSame('X', $this->code($this->polyvalent, 'AGRICOLE'));
        self::assertSame('W', $this->code($this->polyvalent, 'AGRICOLE', 'COMMERCIAL'));
        self::assertNull($this->code($this->general));
    }

    /** Trois natures : sept combinaisons, dont une a sa règle ; le général n'a pas la sienne, le polyvalent couvre tout. */
    public function testCombinaisonsPossiblesSansRegle(): void
    {
        $this->preparer();
        self::assertSame([
            'Général',
            'Technique : Agricole',
            'Technique : Industriel',
            'Technique : Agricole + Commercial',
            'Technique : Agricole + Industriel',
            'Technique : Commercial + Industriel',
            'Technique : Agricole + Commercial + Industriel',
        ], $this->sansRegle());
        self::assertSame(
            ['Technique : Commercial', 'Polyvalent : toutes les autres combinaisons de natures'],
            array_column((array) $this->corps()['regles'], 'libelle'),
        );

        // Une nature désactivée n'est plus proposée aux agents : ses combinaisons disparaissent.
        $agricole = $this->em()->find(NatureTechnique::class, $this->natures['AGRICOLE']->getId());
        self::assertNotNull($agricole);
        $agricole->setActif(false);
        $this->em()->flush();
        self::assertSame(['Général', 'Technique : Industriel', 'Technique : Commercial + Industriel'], $this->sansRegle());
    }

    public function testNombreDeCombinaisonsAfficheesLimite(): void
    {
        $this->preparer();
        for ($i = 0; $i < 9; ++$i) {
            $this->em()->persist(new NatureTechnique("N$i", "Nature $i", null));
        }
        $this->em()->flush();

        $this->client->request('GET', self::ADRESSE);
        $sansRegle = $this->corps()['sans_regle'];
        self::assertIsArray($sansRegle);
        self::assertSame(1 + 2 ** 12 - 1 - 1, $sansRegle['total']);
        self::assertCount(ReglesCodeType::COMBINAISONS_AFFICHEES, (array) $sansRegle['combinaisons']);
    }

    #[TestWith(['', 'referentiel.requis'])]
    #[TestWith(['TZZ', 'code_matricule.format_variable'])]
    #[TestWith(['t', 'code_matricule.format_variable'])]
    #[TestWith(['TC', 'code_matricule.pris'])]
    public function testCodeRefuse(string $code, string $refus): void
    {
        $this->preparer();
        $this->ajouterRegle($this->technique, ['AGRICOLE'], $code);
        $this->verifierRefus(['code_matricule' => $refus]);
    }

    public function testCombinaisonRefusee(): void
    {
        $this->preparer();

        $this->ajouterRegle($this->technique, ['COMMERCIAL'], 'TZ');
        $this->verifierRefus(['natures' => 'regle_code_type.existe']);
        $this->ajouterRegle($this->polyvalent, [], 'TZ', ['generale' => true]);
        $this->verifierRefus(['natures' => 'regle_code_type.existe']);

        // Aucune nature cochée : un oubli ne doit pas créer une règle valable pour toutes les combinaisons.
        $this->ajouterRegle($this->technique, [], 'TZ');
        $this->verifierRefus(['natures' => 'regle_code_type.natures_requises']);
        $this->ajouterRegle($this->technique, ['AGRICOLE'], 'TZ', ['generale' => true]);
        $this->verifierRefus(['natures' => 'regle_code_type.natures_requises']);
        $this->ajouterRegle($this->general, ['AGRICOLE'], 'TZ');
        $this->verifierRefus(['natures' => 'regle_code_type.sans_natures']);

        $this->envoyer('POST', self::ADRESSE, ['type_enseignement' => 999999, 'code_matricule' => 'TZ']);
        $this->verifierRefus(['type_enseignement' => 'referentiel.valeur_inconnue']);
        foreach ([999999, 'x', null] as $nature) {
            $this->envoyer('POST', self::ADRESSE, ['type_enseignement' => $this->technique->getId(), 'natures' => [$nature], 'code_matricule' => 'TZ']);
            self::assertResponseStatusCodeSame(422);
        }
    }

    public function testRegleGeneraleExplicite(): void
    {
        $this->preparer();
        $this->ajouterRegle($this->general, [], 'GS');
        self::assertResponseStatusCodeSame(201);
        self::assertSame('GS', $this->code($this->general));

        $this->ajouterRegle($this->technique, [], 'T', ['generale' => true]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('T', $this->code($this->technique, 'AGRICOLE'));
        self::assertSame('TC', $this->code($this->technique, 'COMMERCIAL'));
        self::assertSame([], $this->sansRegle());
    }

    /** Sinon la règle simple du type deviendrait une règle générale, et RG-14 ne bloquerait plus rien. */
    public function testLesNaturesDUnTypeAvecReglesNeChangentPlus(): void
    {
        $this->preparer();
        $modifier = function (TypeEnseignement $type, bool $natures): void {
            $this->envoyer('PUT', '/api/admin/referentiels/type_enseignement/elements/'.$type->getId(), [
                'code' => $type->getCode(),
                'libelle_fr' => 'Nouveau libellé',
                'champs' => ['direction' => $type->direction->getId(), 'familles' => [], 'necessite_natures' => $natures, 'necessite_branche' => false],
            ]);
        };

        $modifier($this->technique, false);
        $this->verifierRefus(['champs.necessite_natures' => 'regle_code_type.type_avec_regles']);
        // Le reste de la fiche se modifie, et un type sans règle est libre.
        $modifier($this->technique, true);
        self::assertResponseIsSuccessful();
        $modifier($this->general, true);
        self::assertResponseIsSuccessful();
        self::assertContains('Nouveau libellé : Agricole', $this->sansRegle());
    }

    private function preparer(): void
    {
        $direction = new Direction('D', 'Direction');
        $this->general = new TypeEnseignement('GENERAL', 'Général', null, $direction);
        $this->technique = new TypeEnseignement('TECHNIQUE', 'Technique', null, $direction);
        $this->technique->necessiteNatures = true;
        $this->polyvalent = new TypeEnseignement('POLYVALENT', 'Polyvalent', null, $direction);
        $this->polyvalent->necessiteNatures = true;
        foreach (['AGRICOLE' => 'Agricole', 'COMMERCIAL' => 'Commercial', 'INDUSTRIEL' => 'Industriel'] as $code => $libelle) {
            $this->em()->persist($this->natures[$code] = new NatureTechnique($code, $libelle, null));
        }
        foreach ([
            $direction, $this->general, $this->technique, $this->polyvalent,
            new RegleCodeType($this->technique, 'COMMERCIAL', 'TC'), new RegleCodeType($this->polyvalent, '', 'W'),
        ] as $entite) {
            $this->em()->persist($entite);
        }
        $this->em()->flush();
        $this->creerUtilisateur(role: Role::SuperAdmin);
        $this->connecter();
    }

    /**
     * @param list<string>         $natures
     * @param array<string, mixed> $autres
     */
    private function ajouterRegle(TypeEnseignement $type, array $natures, string $code, array $autres = []): void
    {
        $this->envoyer('POST', self::ADRESSE, [
            'type_enseignement' => $type->getId(),
            'natures' => array_map(fn (string $nature): ?int => $this->natures[$nature]->getId(), $natures),
            'code_matricule' => $code,
            ...$autres,
        ]);
    }

    private function code(TypeEnseignement $type, string ...$natures): ?string
    {
        $type = $this->em()->find(TypeEnseignement::class, $type->getId());
        self::assertNotNull($type);
        $trouvees = array_map(fn (string $nature): NatureTechnique => $this->natures[$nature], array_values($natures));

        return self::getContainer()->get(ReglesCodeType::class)->trouver($type, $trouvees)?->codeMatricule;
    }

    /** @return array<mixed> */
    private function sansRegle(): array
    {
        $this->client->request('GET', self::ADRESSE);
        self::assertResponseIsSuccessful();
        $sansRegle = $this->corps()['sans_regle'];
        self::assertIsArray($sansRegle);
        $combinaisons = $sansRegle['combinaisons'];
        self::assertIsArray($combinaisons);
        self::assertCount(\is_int($sansRegle['total']) ? $sansRegle['total'] : -1, $combinaisons);

        return array_column($combinaisons, 'libelle');
    }

    /** @param array<string, string> $attendu */
    private function verifierRefus(array $attendu): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame($attendu, array_column((array) $this->corps()['violations'], 'cle', 'champ'));
        self::assertSame(2, $this->em()->getRepository(RegleCodeType::class)->count());
        self::assertSame(0, $this->em()->getRepository(CodificationVersion::class)->count());
    }
}
