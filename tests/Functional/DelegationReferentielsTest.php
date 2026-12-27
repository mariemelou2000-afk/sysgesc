<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Referentiel\Entity\DelegationReferentiel;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Specialite;
use App\Tests\ApiTestCase;
use App\Tests\JeuDirections;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;

/** US-025, RG-111 : une direction gère les listes de sa famille, et rien d'autre. */
final class DelegationReferentielsTest extends ApiTestCase
{
    use JeuDirections;

    private const string API = '/api/admin/referentiels';

    /** @var array<string, FamilleNiveau> */
    private array $familles = [];
    /** @var array<string, int> identifiants des niveaux, options et spécialités, par code */
    private array $ids = [];
    /** @var array<string, int> identifiants des délégations, par direction */
    private array $delegations = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerDirections();
        $delegations = $elements = [];
        foreach (['DESG' => 'GENERAL', 'DESTP' => 'TECHNIQUE', 'DEN' => 'NORMAL'] as $direction => $famille) {
            $this->em()->persist($this->familles[$famille] = new FamilleNiveau($famille, $famille, $famille));
            $this->em()->persist($delegations[$direction] = new DelegationReferentiel($this->directions[$direction], $this->familles[$famille], 'DEN' === $direction));
            $elements[] = $niveau = new Niveau("NIVEAU_$famille", 'Niveau', null, $this->familles[$famille]);
            $elements[] = new Niveau("AUTRE_$famille", 'Autre niveau', null, $this->familles[$famille]);
            $elements[] = new OptionNiveau("OPTION_$famille", 'Option', null, $niveau);
            $elements[] = new OptionNiveau("COMMUNE_$famille", 'Option commune', null, $this->familles[$famille]);
        }
        $elements[] = new Specialite('COUTURE', 'Couture', null, 'CO');
        array_map($this->em()->persist(...), $elements);
        $this->em()->flush();
        foreach ($elements as $element) {
            $this->ids[$element->getCode()] = (int) $element->getId();
        }
        $this->delegations = array_map(static fn (DelegationReferentiel $d) => (int) $d->getId(), $delegations);
    }

    public function testUnDirecteurDeLaDenAjouteUnNiveauEtUneOption(): void
    {
        $directeur = $this->connecterAvec(Role::Directeur, ['DEN']);
        self::assertContains('referentiel.gerer_famille', $this->permissions());

        $this->envoyer('POST', self::API.'/niveau/elements', $this->saisie('QUATRIEME_ANNEE', ['famille_niveau' => $this->famille('NORMAL')]));
        self::assertResponseStatusCodeSame(201);
        $niveau = $this->corps()['id'];
        self::assertIsInt($niveau);
        foreach (['MATHS' => ['famille_niveau' => $this->famille('NORMAL')], 'LETTRES' => ['niveau' => $niveau]] as $code => $portee) {
            $this->envoyer('POST', self::API.'/option_niveau/elements', $this->saisie($code, $portee));
            self::assertResponseStatusCodeSame(201);
        }
        self::assertCount(3, $this->em()->getRepository(JournalAudit::class)->findBy(['utilisateurId' => $directeur->getId(), 'entite' => ['niveau', 'option_niveau']]));
    }

    /** Lecture et écriture : la liste, les choix, la fiche et chaque action. */
    public function testUneAutreFamilleEstInaccessible(): void
    {
        $this->connecterAvec(Role::Directeur, ['DEN']);
        self::assertEqualsCanonicalizing(['NIVEAU_NORMAL', 'AUTRE_NORMAL'], $this->codes('/niveau'));
        self::assertEqualsCanonicalizing(['OPTION_NORMAL', 'COMMUNE_NORMAL'], $this->codes('/option_niveau'));
        // Un filtre ajouté à l'adresse n'élargit rien.
        self::assertSame([], $this->codes('/niveau?famille_niveau='.$this->famille('GENERAL')));
        self::assertSame(['NIVEAU_NORMAL'], $this->codes('/niveau?recherche=NIVEAU_'));
        foreach (['famille_niveau' => ['NORMAL'], 'niveau' => ['AUTRE_NORMAL', 'NIVEAU_NORMAL']] as $liste => $attendus) {
            $this->client->request('GET', self::API."/$liste/choix");
            self::assertEqualsCanonicalizing($attendus, array_column($this->corps(), 'code'));
        }
        $this->client->request('GET', self::API);
        self::assertSame(['niveau' => 2, 'option_niveau' => 2], array_column($this->corps(), 'nombre', 'nom'));

        foreach (['niveau' => 'NIVEAU_GENERAL', 'option_niveau' => 'OPTION_TECHNIQUE'] as $liste => $code) {
            $adresse = self::API."/$liste/elements/".$this->ids[$code];
            foreach ([['GET', $adresse], ['PUT', $adresse], ['DELETE', $adresse], ['POST', "$adresse/deplacement"]] as [$methode, $chemin]) {
                $this->envoyer($methode, $chemin, [...$this->saisie($code, ['famille_niveau' => $this->famille('NORMAL')]), 'sens' => 'bas']);
                self::assertResponseStatusCodeSame(404, "$methode $chemin");
            }
        }
    }

    /**
     * @param array<string, string> $portee
     */
    #[DataProvider('envoisAilleurs')]
    public function testNEnvoieRienDansUneAutreFamille(string $liste, string $code, array $portee): void
    {
        $this->connecterAvec(Role::Directeur, ['DEN']);
        $champs = array_map(fn (string $cible) => $this->ids[$cible] ?? $this->famille($cible), $portee);
        foreach ([['POST', '', 'NOUVEAU'], ['PUT', '/'.$this->ids[$code], $code]] as [$methode, $suite, $saisi]) {
            $this->envoyer($methode, self::API."/$liste/elements$suite", $this->saisie($saisi, $champs));
            self::assertResponseStatusCodeSame(422);
            $violations = $this->corps()['violations'];
            self::assertIsArray($violations);
            self::assertSame([['champs.'.array_key_first($portee), 'referentiel.famille_non_deleguee']], array_map(static fn (mixed $v) => \is_array($v) ? [$v['champ'], $v['cle']] : [], $violations));
        }
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function envoisAilleurs(): iterable
    {
        yield 'niveau' => ['niveau', 'NIVEAU_NORMAL', ['famille_niveau' => 'GENERAL']];
        yield 'option par la famille' => ['option_niveau', 'OPTION_NORMAL', ['famille_niveau' => 'TECHNIQUE']];
        yield 'option par le niveau' => ['option_niveau', 'OPTION_NORMAL', ['niveau' => 'NIVEAU_GENERAL']];
    }

    /** Ni codes du matricule, ni autres listes, ni comptes, ni délégations. */
    public function testLeResteDeLAdministrationResteFerme(): void
    {
        $responsable = $this->connecterAvec(Role::Responsable, ['DEN']);
        self::assertFalse($responsable->peutDeleguer());
        foreach ([
            ['GET', '/codes'], ['GET', '/codes/regles'], ['GET', '/codes/type_enseignement/1'], ['PUT', '/codes/type_enseignement/1'], ['GET', '/sequence'], ['PUT', '/sequence'],
            ['GET', '/specialites'], ['POST', '/specialites/natures'], ['GET', '/specialites/export'], ['GET', '/utilisateurs'],
            ['GET', '/delegations'], ['PUT', '/delegations/'.$this->delegations['DESG']],
            ['GET', '/referentiels/region'], ['GET', '/referentiels/region/choix'], ['GET', '/referentiels/type_enseignement'], ['POST', '/referentiels/famille_niveau/elements'],
            ['GET', '/referentiels/famille_niveau'], ['GET', '/referentiels/specialite'], ['GET', '/referentiels/specialite/choix'], ['GET', '/referentiels/nature_technique/choix'],
            ['PUT', '/referentiels/sous_systeme/elements/1'], ['GET', '/referentiels/inconnue'],
        ] as [$methode, $adresse]) {
            $this->envoyer($methode, "/api/admin$adresse", ['actif' => true]);
            self::assertResponseStatusCodeSame(403, "$methode $adresse");
        }
    }

    public function testUnElementUtiliseSeDesactiveMaisNeSeSupprimePas(): void
    {
        $this->connecterAvec(Role::Directeur, ['DEN']);
        $adresse = self::API.'/niveau/elements/'.$this->ids['NIVEAU_NORMAL'];
        $this->envoyer('DELETE', $adresse);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('referentiel.element.utilise', $this->corps()['cle']);
        $this->envoyer('PUT', $adresse, [...$this->saisie('NIVEAU_NORMAL', ['famille_niveau' => $this->famille('NORMAL')]), 'actif' => false]);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->corps()['actif']);
        $this->envoyer('DELETE', self::API.'/niveau/elements/'.$this->ids['AUTRE_NORMAL']);
        self::assertResponseStatusCodeSame(204);
    }

    /** @param list<string> $lignes */
    #[DataProvider('comptesSansDroit')]
    public function testSansDelegationNiHabilitation(Role $role, bool $habilite, array $lignes): void
    {
        $this->connecterAvec($role, $lignes, $habilite);
        self::assertNotContains('referentiel.gerer_famille', $this->permissions());
        foreach (['', '/niveau', '/niveau/choix', '/niveau/elements/'.$this->ids['NIVEAU_NORMAL']] as $adresse) {
            $this->client->request('GET', self::API.$adresse);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
    }

    /** @return iterable<string, array{Role, bool, list<string>}> */
    public static function comptesSansDroit(): iterable
    {
        yield 'responsable non habilité' => [Role::Responsable, false, ['DEN']];
        yield 'délégation désactivée par défaut' => [Role::Directeur, false, ['DESG', 'DESTP']];
        yield 'global lecture' => [Role::Directeur, false, ['*']];
        yield 'agent' => [Role::Agent, false, ['DEN']];
    }

    /** Activation réservée au super-administrateur, puis effet immédiat, spécialités comprises. */
    public function testActiverLaDelegationDeLaDestp(): void
    {
        $this->connecterAvec(Role::Directeur, ['DESTP']);
        $this->envoyer('PUT', '/api/admin/delegations/'.$this->delegations['DESTP'], ['actif' => true]);
        self::assertResponseStatusCodeSame(403);

        $admin = $this->creerUtilisateur('admin@minesec.test', role: Role::SuperAdmin);
        $this->client->getCookieJar()->clear();
        $this->connecter('admin@minesec.test');
        $this->client->request('GET', '/api/admin/delegations');
        self::assertSame([false, false, true], array_column($this->corps(), 'actif'));
        $this->envoyer('PUT', '/api/admin/delegations/'.$this->delegations['DESTP'], ['actif' => 'oui']);
        self::assertResponseStatusCodeSame(400);
        $this->envoyer('PUT', '/api/admin/delegations/'.$this->delegations['DESTP'], ['actif' => true]);
        self::assertSame([false, true, true], array_column($this->corps(), 'actif'));
        self::assertCount(1, $this->em()->getRepository(JournalAudit::class)->findBy(['utilisateurId' => $admin->getId(), 'entite' => 'delegation_referentiel']));

        $this->client->getCookieJar()->clear();
        $this->connecter();
        $this->client->request('GET', self::API);
        self::assertSame(['niveau', 'option_niveau', 'specialite'], array_column($this->corps(), 'nom'));
        self::assertSame(['COUTURE'], $this->codes('/specialite'));
        self::assertEqualsCanonicalizing(['NIVEAU_TECHNIQUE', 'AUTRE_TECHNIQUE'], $this->codes('/niveau'));
        $this->client->request('GET', self::API.'/nature_technique/choix');
        self::assertResponseIsSuccessful();
    }

    /** Un directeur n'habilite un responsable que si sa direction a une délégation active. */
    public function testHabiliterUnResponsable(): void
    {
        $this->connecterAvec(Role::Directeur, ['DEN', 'DESG']);
        $saisie = ['email' => 'chef@minesec.test', 'nom' => 'Chef', 'role' => 'RESPONSABLE', 'peut_gerer_referentiels' => true, 'perimetres' => [['direction' => $this->directions['DEN']->getId()]]];
        $this->envoyer('POST', '/api/admin/utilisateurs', $saisie);
        self::assertResponseStatusCodeSame(201);
        $id = $this->corps()['id'];
        self::assertIsInt($id);

        $delegation = $this->em()->find(DelegationReferentiel::class, $this->delegations['DEN']);
        self::assertNotNull($delegation);
        $delegation->actif = false;
        $this->em()->flush();
        $this->envoyer('POST', '/api/admin/utilisateurs', [...$saisie, 'email' => 'autre@minesec.test']);
        self::assertResponseStatusCodeSame(422);
        // L'habilitation déjà donnée, sans effet pour l'instant, n'empêche pas de corriger le compte.
        $this->envoyer('PUT', "/api/admin/utilisateurs/$id", [...$saisie, 'nom' => 'Corrigé']);
        self::assertResponseIsSuccessful();
    }

    /** @param list<string> $lignes */
    private function connecterAvec(Role $role, array $lignes, bool $habilite = true): Utilisateur
    {
        $compte = $this->creerUtilisateur(role: $role);
        $compte->definirRole($role, peutGererReferentiels: $habilite);
        $this->delimiter($compte, ...$lignes);
        $this->connecter();

        return $compte;
    }

    private function famille(string $code): int
    {
        return (int) $this->familles[$code]->getId();
    }

    /** @return array<mixed> */
    private function codes(string $adresse): array
    {
        $this->client->request('GET', self::API.$adresse);
        self::assertResponseIsSuccessful();
        $elements = $this->corps()['elements'];
        self::assertIsArray($elements);

        return array_column($elements, 'code');
    }

    /** @return array<mixed> */
    private function permissions(): array
    {
        $compte = $this->session()['utilisateur'];
        self::assertIsArray($compte);
        self::assertIsArray($compte['permissions']);

        return $compte['permissions'];
    }

    /**
     * @param array<string, mixed> $champs
     *
     * @return array<string, mixed>
     */
    private function saisie(string $code, array $champs): array
    {
        return ['code' => $code, 'libelle_fr' => $code, 'libelle_en' => $code, 'champs' => $champs];
    }
}
