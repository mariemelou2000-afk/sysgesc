<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\DelegationReferentiel;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;
use App\Tests\ApiTestCase;
use App\Tests\JeuClasses;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/** US-061 : classes ouvertes (RG-42, RG-43, RG-50, RG-51). */
final class ClassesOuvertesTest extends ApiTestCase
{
    use JeuClasses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->creerNiveaux();
    }

    /**
     * RG-50 : type, familles de niveaux et sous-système ; RG-42 : natures.
     *
     * @param list<string> $niveaux
     * @param list<string> $specialites
     */
    #[DataProvider('proposees')]
    public function testClassesProposees(string $genre, ?string $sousSysteme, array $niveaux, array $specialites): void
    {
        $fiche = $this->fiche($genre, $sousSysteme);
        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', $this->adresse($fiche));
        self::assertResponseIsSuccessful();
        self::assertSame($niveaux, $this->niveaux());
        self::assertSame($specialites, $this->colonne('specialites'));
        self::assertSame(null === $sousSysteme, $this->lu('sous_systeme_requis'));
    }

    /** @return iterable<string, array{string, string|null, list<string>, list<string>}> */
    public static function proposees(): iterable
    {
        yield 'général francophone' => ['GENERAL', 'FRANCOPHONE', ['6EME', '4EME+4EME_ESP'], []];
        yield 'général anglophone' => ['GENERAL', 'ANGLOPHONE', ['FORM1'], []];
        yield 'général bilingue : les deux' => ['GENERAL', 'BILINGUE', ['6EME', '4EME+4EME_ESP', 'FORM1'], []];
        yield 'technique commercial : ses spécialités seulement' => ['TECHNIQUE', 'FRANCOPHONE', ['T_FR_AN1'], ['COMPTA', 'BUREAU']];
        yield 'polyvalent : les deux familles' => ['POLYVALENT', 'FRANCOPHONE', ['6EME', '4EME+4EME_ESP', 'T_FR_AN1'], ['COMPTA', 'BUREAU']];
        yield 'normal : années sans sous-système' => ['NORMAL/PUBLIC/NORMAL_GENERAL', 'ANGLOPHONE', ['N_AN1', 'N_AN2'], []];
        yield 'sous-système absent' => ['GENERAL', null, [], []];
    }

    /** RG-51 : un niveau seul, ou avec ses options ; ce qui n'est plus envoyé est retiré, le reste garde son identifiant. */
    public function testDeclarerPuisRetirer(): void
    {
        $fiche = $this->fiche('POLYVALENT');
        $this->agir(Role::Agent, 'DESTP');
        $this->declarer($fiche, '6EME', '4EME', '4EME/4EME_ESP', 'T_FR_AN1//COMPTA', '6EME');
        self::assertResponseIsSuccessful();
        self::assertSame(['6EME', '4EME', '4EME/4EME_ESP', 'T_FR_AN1//COMPTA'], $this->ouvertes());
        self::assertTrue($this->lu('droits.classes'));
        $ids = $this->identifiants();

        $modifiee = $this->lu('modifie_le');
        $this->declarer($fiche, '4EME', '6EME', 'T_FR_AN1//COMPTA', '4EME/4EME_ESP');
        self::assertSame($modifiee, $this->lu('modifie_le'), 'rien ne change');

        $this->declarer($fiche, '4EME/4EME_ESP', 'T_FR_AN1//BUREAU');
        self::assertSame(['4EME/4EME_ESP', 'T_FR_AN1//BUREAU'], $this->ouvertes());
        self::assertContains($this->identifiants()[0], $ids);
        self::assertCount(8, $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'classe_ouverte']));

        $this->envoyer('PUT', $this->adresse($fiche), ['classes' => []]);
        self::assertSame([], $this->lu('classes'));
    }

    #[TestWith(['GENERAL', 'FORM1', 'classe.non_proposee'])]
    #[TestWith(['GENERAL', 'T_FR_AN1//COMPTA', 'classe.non_proposee'])]
    #[TestWith(['GENERAL', '6EME/4EME_ESP', 'classe.non_proposee'])]
    #[TestWith(['GENERAL', '6EME//COMPTA', 'classe.non_proposee'])]
    #[TestWith(['TECHNIQUE', 'T_FR_AN1//MACON', 'classe.non_proposee'])]
    #[TestWith(['TECHNIQUE', 'T_FR_AN1//SANS_NATURE', 'classe.non_proposee'])]
    #[TestWith(['TECHNIQUE', 'T_FR_AN1', 'classe.non_proposee'])]
    #[TestWith(['GENERAL', '4EME', 'referentiel.valeur_inconnue', '4EME'])]
    public function testClasseRefusee(string $genre, string $classe, string $cle, ?string $desactive = null): void
    {
        $fiche = $this->fiche($genre);
        if (null !== $desactive) {
            $this->element(Niveau::class, $desactive)->setActif(false);
            $this->em()->flush();
        }
        $this->agir(Role::SuperAdmin);
        $this->declarer($fiche, $classe);
        $this->verifierRefus(['classes[0]' => $cle]);
        self::assertSame([], $this->identifiants());
    }

    /** Un élément désactivé reste sur les fiches qui l'utilisent, sans être proposé aux autres. */
    public function testElementDesactive(): void
    {
        $fiche = $this->fiche('GENERAL');
        $autre = $this->fiche('GENERAL', nom: 'Autre');
        $this->ouvrirClasses($fiche, '6EME');
        $this->element(Niveau::class, '6EME')->setActif(false);
        $this->em()->flush();
        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', $this->adresse($autre));
        self::assertSame(['4EME+4EME_ESP'], $this->niveaux());
        $this->client->request('GET', $this->adresse($fiche));
        self::assertSame(['6EME', '4EME+4EME_ESP'], $this->niveaux());
        $this->declarer($fiche, '6EME', '4EME');
        self::assertSame(['6EME', '4EME'], $this->ouvertes());
    }

    /** CA : niveau seul tant qu'aucune option n'existe ; un niveau et une option ajoutés par la DEN sont proposés aussitôt. */
    public function testNormalParametreParLaDen(): void
    {
        $fiche = $this->fiche('NORMAL/PUBLIC/NORMAL_GENERAL');
        $this->em()->persist(new DelegationReferentiel($this->direction('DEN'), $this->element(FamilleNiveau::class, 'NORMAL'), true));
        $this->em()->flush();
        $famille = $this->idDe(FamilleNiveau::class, 'NORMAL');
        $this->agir(Role::Directeur, 'DEN');
        $this->declarer($fiche, 'N_AN1');
        self::assertResponseIsSuccessful();
        self::assertSame(['N_AN1'], $this->ouvertes());

        foreach (['niveau' => 'N_AN4', 'option_niveau' => 'N_MATHS'] as $liste => $code) {
            $this->envoyer('POST', "/api/admin/referentiels/$liste/elements", ['code' => $code, 'libelle_fr' => $code, 'libelle_en' => $code, 'actif' => true, 'a_verifier' => false, 'note' => null, 'champs' => ['famille_niveau' => $famille]]);
            self::assertResponseStatusCodeSame(201);
        }
        $this->client->request('GET', $this->adresse($fiche));
        self::assertSame(['N_AN1+N_MATHS', 'N_AN2+N_MATHS', 'N_AN4+N_MATHS'], $this->niveaux());
        $this->declarer($fiche, 'N_AN1', 'N_AN4/N_MATHS');
        self::assertSame(['N_AN1', 'N_AN4/N_MATHS'], $this->ouvertes());
    }

    /** CA, RG-43 : le retrait d'une nature utilisée est refusé, ajouter une nature reste possible. */
    public function testNatureUtilisee(): void
    {
        $fiche = $this->fiche('TECHNIQUE');
        $this->ouvrirClasses($fiche, 'T_FR_AN1//COMPTA');
        $this->agir(Role::SuperAdmin);
        $this->identite($fiche, 'TECHNIQUE', 'INDUSTRIEL');
        $this->verifierRefus(['natures' => 'classe.nature_utilisee']);
        $this->identite($fiche, 'TECHNIQUE', 'COMMERCIAL', 'INDUSTRIEL');
        self::assertResponseIsSuccessful();

        // Une spécialité des deux natures n'en retient aucune en particulier.
        $this->declarer($fiche, 'T_FR_AN1//BUREAU');
        $this->identite($fiche, 'TECHNIQUE', 'INDUSTRIEL');
        self::assertResponseIsSuccessful();
        self::assertSame(['INDUSTRIEL'], $this->colonne('natures'));
    }

    /** docs/12, 28/12/2026 : rien ne rend fausse une classe déclarée. */
    public function testTypeEtSousSystemeUtilises(): void
    {
        $fiche = $this->fiche('POLYVALENT');
        $this->ouvrirClasses($fiche, '6EME');
        $this->agir(Role::SuperAdmin);
        $this->identite($fiche, 'TECHNIQUE', 'COMMERCIAL');
        $this->verifierRefus(['type_enseignement' => 'classe.type_utilise']);
        foreach (['ANGLOPHONE' => 422, 'BILINGUE' => 200] as $sousSysteme => $attendu) {
            $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/profil', ['sous_systeme' => $this->idDe(SousSysteme::class, $sousSysteme)]);
            self::assertResponseStatusCodeSame($attendu, $sousSysteme);
        }
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/profil', ['sous_systeme' => null]);
        $this->verifierRefus(['sous_systeme' => 'classe.sous_systeme_utilise']);

        $this->envoyer('PUT', $this->adresse($fiche), ['classes' => []]);
        $this->identite($fiche, 'TECHNIQUE', 'COMMERCIAL');
        self::assertResponseIsSuccessful();
    }

    /** Même règle quand c'est la liste qui change, par le classement en masse ou par sa fiche. */
    public function testListesUtilisees(): void
    {
        $this->ouvrirClasses($this->fiche('TECHNIQUE'), 'T_FR_AN1//COMPTA', 'T_FR_AN1//BUREAU');
        $ids = [$this->idDe(Specialite::class, 'COMPTA'), $this->idDe(Specialite::class, 'BUREAU')];
        $commercial = $this->idDe(NatureTechnique::class, 'COMMERCIAL');
        $industriel = $this->idDe(NatureTechnique::class, 'INDUSTRIEL');
        $general = $this->idDe(FamilleNiveau::class, 'GENERAL');
        $technique = $this->idDe(FamilleNiveau::class, 'TECHNIQUE');
        $niveau = $this->idDe(Niveau::class, 'T_FR_AN1');
        $this->agir(Role::SuperAdmin);

        $this->envoyer('POST', '/api/admin/specialites/natures', ['action' => 'retirer', 'specialites' => $ids, 'natures' => [$commercial]]);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('(2)', (string) $this->client->getResponse()->getContent());
        $this->envoyer('POST', '/api/admin/specialites/natures', ['action' => 'retirer', 'specialites' => $ids, 'natures' => [$industriel]]);
        self::assertResponseIsSuccessful();

        foreach ([$general => 409, $technique => 200] as $famille => $attendu) {
            $this->envoyer('PUT', "/api/admin/referentiels/niveau/elements/$niveau", ['code' => 'T_FR_AN1', 'libelle_fr' => 'Première', 'libelle_en' => 'First', 'actif' => true, 'a_verifier' => false, 'note' => null, 'champs' => ['famille_niveau' => $famille, 'sous_systeme' => null]]);
            self::assertResponseStatusCodeSame($attendu);
        }
        self::assertSame('TECHNIQUE', $this->element(Niveau::class, 'T_FR_AN1')->familleNiveau->getCode());
    }

    /** Cas autorisés et refusés, pour la lecture des choix comme pour la déclaration. */
    #[TestWith([Role::Agent, 'DESG', 200])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    public function testDroits(Role $role, string $perimetre, int $attendu): void
    {
        $fiche = $this->fiche('GENERAL');
        $this->client->request('GET', $this->adresse($fiche));
        self::assertResponseStatusCodeSame(401);
        $this->agir($role, $perimetre);
        $this->client->request('GET', $this->adresse($fiche));
        self::assertResponseStatusCodeSame($attendu);
        $this->declarer($fiche, '6EME');
        self::assertResponseStatusCodeSame($attendu);
    }

    /** docs/03 §3 bis : un établissement tient ses classes à jour, jamais celles d'un autre. */
    public function testCompteEtablissement(): void
    {
        $fiche = $this->fiche('GENERAL');
        $autre = $this->fiche('GENERAL', nom: 'Autre');
        $this->agirPourEtablissement($fiche);
        $this->client->request('GET', $this->adresse($fiche));
        self::assertSame(['6EME', '4EME+4EME_ESP'], $this->niveaux());
        $this->declarer($fiche, '6EME');
        self::assertSame(['6EME'], $this->ouvertes());
        $this->client->request('GET', $this->adresse($autre));
        self::assertResponseStatusCodeSame(404);
        $this->declarer($autre, '6EME');
        self::assertResponseStatusCodeSame(404);
    }

    /** Deux personnes ne s'écrasent pas. */
    public function testModifieeAilleurs(): void
    {
        $fiche = $this->fiche('GENERAL');
        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        $empreinte = $this->lu('empreintes.classes');
        self::assertIsString($empreinte);
        $this->declarer($fiche, '6EME');
        $this->client->setServerParameter('HTTP_X_EMPREINTE', $empreinte);
        $this->declarer($fiche, '4EME');
        self::assertResponseStatusCodeSame(409);
    }

    private function fiche(string $genre, ?string $sousSysteme = 'FRANCOPHONE', string $nom = 'Lycée de Test'): Etablissement
    {
        $fiche = $this->creerFiche($genre, $nom);
        $fiche->sousSysteme = null === $sousSysteme ? null : $this->element(SousSysteme::class, $sousSysteme);
        $this->em()->flush();

        return $fiche;
    }

    private function adresse(Etablissement $fiche): string
    {
        return self::ADRESSE.'/'.$fiche->getId().'/classes';
    }

    private function declarer(Etablissement $fiche, string ...$classes): void
    {
        $this->envoyer('PUT', $this->adresse($fiche), ['classes' => array_map($this->classe(...), $classes)]);
    }

    private function identite(Etablissement $fiche, string $type, string ...$natures): void
    {
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/identite', [
            'nom' => 'Lycée de Test', 'type_enseignement' => $this->idDe(TypeEnseignement::class, $type), 'ordre' => $this->idDe(Ordre::class, 'PUBLIC'),
            'natures' => array_map(fn (string $n): int => $this->idDe(NatureTechnique::class, $n), $natures),
        ]);
    }

    /** @return list<string> niveaux proposés, avec leurs options */
    private function niveaux(): array
    {
        $niveaux = [];
        foreach ((array) $this->lu('groupes') as $groupe) {
            \assert(\is_array($groupe));
            foreach ((array) $groupe['niveaux'] as $niveau) {
                \assert(\is_array($niveau) && \is_string($niveau['code']) && \is_array($niveau['options']));
                /** @var list<string> $options */
                $options = array_column($niveau['options'], 'code');
                $niveaux[] = implode('+', [$niveau['code'], ...$options]);
            }
        }

        return $niveaux;
    }

    /** @return list<string> classes de la fiche reçue */
    private function ouvertes(): array
    {
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        $code = static fn (mixed $lien): string => \is_array($lien) && \is_string($lien['code']) ? $lien['code'] : '';

        return array_values(array_map(static fn (mixed $c): string => \is_array($c) ? rtrim($code($c['niveau']).'/'.$code($c['option']).'/'.$code($c['specialite']), '/') : '', (array) $this->lu('classes')));
    }

    /** @return list<int|null> */
    private function identifiants(): array
    {
        return array_map(static fn (ClasseOuverte $c): ?int => $c->getId(), $this->em()->getRepository(ClasseOuverte::class)->findBy([], ['id' => 'ASC']));
    }
}
