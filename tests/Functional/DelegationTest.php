<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Acces\Matrice;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Tests\ApiTestCase;
use App\Tests\JeuDirections;
use App\Utilisateur\Delegation;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;

/** US-022 : un compte n'accorde que ce qu'il détient, et n'agit que sur les comptes qu'il gère. */
final class DelegationTest extends ApiTestCase
{
    use JeuDirections;

    private const string ADRESSE = '/api/admin/utilisateurs';
    private const string AUTEUR = 'auteur@minesec.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerDirections();
    }

    /** @param list<string> $siennes */
    #[DataProvider('octroisPermis')]
    public function testAccorde(Role $role, array $siennes, string $accorde, string $perimetre): void
    {
        $auteur = $this->auteur($role, ...$siennes);
        $this->envoyer('POST', self::ADRESSE, $this->saisie(['role' => $accorde, 'perimetres' => [$this->ligne($perimetre)]]));
        self::assertResponseStatusCodeSame(201);
        self::assertSame($auteur->getId(), $this->relire('nouveau@minesec.test')->getCreePar()?->getId());
        self::assertSame(['modifier' => true, 'changer_adresse' => true, 'suspendre' => true, 'provisoire' => true, 'retablir' => true], $this->corps()['droits']);
    }

    /** @return iterable<string, array{Role, list<string>, string, string}> */
    public static function octroisPermis(): iterable
    {
        yield 'directeur, même rang et même périmètre' => [Role::Directeur, ['DESG'], 'DIRECTEUR', 'DESG'];
        yield 'directeur, un secteur' => [Role::Directeur, ['DESG'], 'RESPONSABLE', 'DESG/PRIVE'];
        yield 'directeur, une branche' => [Role::Directeur, ['DEN'], 'AGENT', 'DEN/PUBLIC/NORMAL_TECHNIQUE'];
        yield 'directeur, global lecture' => [Role::Directeur, ['DESG', '*'], 'CONSULTATION', '*'];
        yield 'responsable, rang inférieur' => [Role::Responsable, ['DESG/PRIVE'], 'AGENT', 'DESG/PRIVE'];
    }

    /**
     * @param list<string>         $siennes
     * @param array<string, mixed> $champs
     */
    #[DataProvider('octroisRefuses')]
    public function testRefuseUnOctroiSuperieur(Role $role, array $siennes, string $perimetre, array $champs, string $champ, string $cle): void
    {
        $this->auteur($role, ...$siennes);
        $this->envoyer('POST', self::ADRESSE, $this->saisie([...$champs, 'perimetres' => [$this->ligne($perimetre)]]));
        $this->verifierRefus($champ, $cle);
        self::assertSame(1, $this->em()->getRepository(Utilisateur::class)->count());
    }

    /** @return iterable<string, array{Role, list<string>, string, array<string, mixed>, string, string}> */
    public static function octroisRefuses(): iterable
    {
        $hors = ['perimetres.0.direction', 'utilisateur.perimetre_hors'];
        $role = ['role', 'utilisateur.role_refuse'];
        yield 'autre direction' => [Role::Directeur, ['DESG'], 'DESTP', [], ...$hors];
        yield 'global lecture non détenu' => [Role::Directeur, ['DESG'], '*', [], ...$hors];
        yield 'direction depuis le global lecture' => [Role::Directeur, ['*'], 'DESG', ['role' => 'CONSULTATION'], ...$hors];
        yield 'les deux secteurs' => [Role::Responsable, ['DESG/PRIVE'], 'DESG', [], ...$hors];
        yield 'autre secteur' => [Role::Responsable, ['DESG/PRIVE'], 'DESG/PUBLIC', [], ...$hors];
        yield 'toutes les branches' => [Role::Responsable, ['DEN//NORMAL_GENERAL'], 'DEN', [], ...$hors];
        yield 'deux lignes ne se combinent pas' => [Role::Directeur, ['DESG/PRIVE', 'DESG/PUBLIC'], 'DESG', [], ...$hors];
        yield 'super-administrateur' => [Role::Directeur, ['DESG'], 'DESG', ['role' => 'SUPER_ADMIN'], ...$role];
        yield 'établissement' => [Role::Directeur, ['DESG'], 'DESG', ['role' => 'ETABLISSEMENT'], ...$role];
        yield 'responsable, même rang' => [Role::Responsable, ['DESG'], 'DESG', ['role' => 'RESPONSABLE'], ...$role];
        yield 'responsable, rang supérieur' => [Role::Responsable, ['DESG'], 'DESG', ['role' => 'DIRECTEUR'], ...$role];
    }

    /** Chaque rôle détient au moins ce que détiennent les rangs inférieurs : le rang suffit à comparer les permissions. */
    public function testLesPermissionsSuiventLeRang(): void
    {
        foreach ([[false, true], [true, true], [false, false]] as [$donnees, $import]) {
            $matrice = new Matrice($donnees, $import);
            foreach (Delegation::ROLES as $haut) {
                foreach (Delegation::ROLES as $bas) {
                    foreach (Permission::cases() as $permission) {
                        if ($bas->rang() < $haut->rang() && $matrice->accorde($bas, $permission)) {
                            self::assertTrue($matrice->accorde($haut, $permission), "$haut->value, $permission->value");
                        }
                    }
                }
            }
        }
    }

    public function testUnResponsableNonAutoriseNADelegationAucune(): void
    {
        $auteur = $this->auteur(Role::Responsable, 'DESG');
        $auteur->definirRole(Role::Responsable);
        $this->em()->flush();
        foreach (['', '/options', '/'.$auteur->getId()] as $adresse) {
            $this->client->request('GET', self::ADRESSE.$adresse);
            self::assertResponseStatusCodeSame(403);
        }
        $this->envoyer('POST', self::ADRESSE, $this->saisie());
        self::assertResponseStatusCodeSame(403);
        self::assertNotContains('utilisateur.deleguer', $this->permissions());
    }

    /** L'accès aux comptes n'ouvre aucune autre adresse d'administration. */
    public function testLeResteDeLAdministrationResteFerme(): void
    {
        $this->auteur(Role::Directeur, 'DESG');
        self::assertContains('utilisateur.deleguer', $this->permissions());
        foreach (['/api/admin/referentiels', '/api/admin/sequence', '/api/admin/codes'] as $adresse) {
            $this->client->request('GET', $adresse);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
    }

    public function testLeCreateurSuspendEtReinitialiseMemeHorsDeSonPerimetre(): void
    {
        $auteur = $this->auteur(Role::Responsable, 'DESG/PRIVE');
        $compte = $this->compte('cree@minesec.test', Role::Agent, $auteur, 'DESG');
        $adresse = self::ADRESSE.'/'.$compte->getId();

        $this->client->request('GET', $adresse);
        self::assertSame(['modifier' => false, 'changer_adresse' => true, 'suspendre' => true, 'provisoire' => false, 'retablir' => false], $this->corps()['droits']);
        $this->envoyer('PUT', $adresse, $this->saisie(['perimetres' => [$this->ligne('DESG/PRIVE')]]));
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('POST', "$adresse/reinitialisation");
        self::assertResponseIsSuccessful();
        $this->envoyer('POST', "$adresse/suspension", ['motif' => 'Départ']);
        self::assertResponseIsSuccessful();
        self::assertCount(1, array_filter(
            $this->em()->getRepository(JournalAudit::class)->findBy(['utilisateurId' => $auteur->getId(), 'action' => ActionAudit::Modification, 'entite' => 'utilisateur']),
            static fn (JournalAudit $e) => \in_array('Départ', $e->getApres() ?? [], true),
        ));
        // Rendre l'accès accorderait de nouveau un périmètre plus large que le sien.
        $this->envoyer('DELETE', "$adresse/suspension");
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('DELETE', $adresse);
        self::assertResponseIsSuccessful();
        $this->envoyer('POST', "$adresse/reactivation");
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnCompteDevenuPlusHautEchappeASonCreateur(): void
    {
        $auteur = $this->auteur(Role::Responsable, 'DESG');
        $compte = $this->compte('promu@minesec.test', Role::Directeur, $auteur, 'DESG');
        foreach ([['PUT', ''], ['DELETE', ''], ['POST', '/suspension'], ['POST', '/reinitialisation']] as [$methode, $action]) {
            $this->envoyer($methode, self::ADRESSE.'/'.$compte->getId().$action, $this->saisie(['motif' => 'Essai']));
            self::assertResponseStatusCodeSame(403, "$methode $action");
        }
    }

    public function testModifierNAccordePasPlusQueSesDroits(): void
    {
        $auteur = $this->auteur(Role::Directeur, 'DESG');
        $adresse = self::ADRESSE.'/'.$this->compte('nouveau@minesec.test', Role::Agent, $auteur, 'DESG/PRIVE')->getId();
        $this->envoyer('PUT', $adresse, $this->saisie(['role' => 'SUPER_ADMIN']));
        $this->verifierRefus('role', 'utilisateur.role_refuse');
        $this->envoyer('PUT', $adresse, $this->saisie(['perimetres' => [$this->ligne('DESG'), $this->ligne('DEN')]]));
        $this->verifierRefus('perimetres.1.direction', 'utilisateur.perimetre_hors');
        $this->envoyer('PUT', $adresse, $this->saisie(['role' => 'RESPONSABLE', 'peut_deleguer' => true]));
        self::assertResponseIsSuccessful();
    }

    /** Sinon, il suffirait ensuite de réinitialiser le mot de passe pour agir au nom de la personne. */
    #[DataProvider('comptesDelegues')]
    public function testLAdresseDUnCompteUtiliseNeChangePlus(Role $role, Role $gere): void
    {
        $auteur = $this->auteur($role, 'DESG');
        $compte = $this->compte('gere@minesec.test', $gere, $auteur, 'DESG');
        $adresse = self::ADRESSE.'/'.$compte->getId();
        $saisie = fn (string $email): array => $this->saisie(['email' => $email, 'role' => $gere->value]);

        $this->envoyer('PUT', $adresse, $saisie('corrigee@minesec.test'));
        self::assertResponseIsSuccessful();

        $this->relire('corrigee@minesec.test')->enregistrerConnexion(new \DateTimeImmutable());
        $this->em()->flush();
        $this->client->request('GET', $adresse);
        self::assertSame(['modifier' => true, 'changer_adresse' => false, 'suspendre' => true, 'provisoire' => false, 'retablir' => true], $this->corps()['droits']);
        // Même refus pour une adresse libre ou déjà prise : rien n'est révélé.
        foreach (['autre@minesec.test', self::AUTEUR] as $email) {
            $this->envoyer('PUT', $adresse, $saisie($email));
            $this->verifierRefus('email', 'utilisateur.email_fixe');
            self::assertEmailCount(0);
        }
        $this->envoyer('PUT', $adresse, [...$saisie('Corrigee@minesec.test'), 'nom' => 'Nouveau nom']);
        self::assertResponseIsSuccessful();
        self::assertSame('Nouveau nom', $this->relire('corrigee@minesec.test')->getNom());
    }

    /** @return iterable<string, array{Role, Role}> */
    public static function comptesDelegues(): iterable
    {
        yield 'directeur, même rang' => [Role::Directeur, Role::Directeur];
        yield 'responsable, agent' => [Role::Responsable, Role::Agent];
    }

    public function testUneAdressePriseHorsPerimetreNEstPasRevelee(): void
    {
        $this->auteur(Role::Directeur, 'DESG');
        $this->compte('ailleurs@minesec.test', Role::Agent, null, 'DESTP');
        $this->envoyer('POST', self::ADRESSE, $this->saisie(['email' => 'ailleurs@minesec.test']));
        $this->verifierRefus('email', 'utilisateur.email_refuse');
        self::assertStringNotContainsString('existe', (string) $this->client->getResponse()->getContent());
    }

    public function testPersonneNeModifieSonPropreCompte(): void
    {
        $auteur = $this->auteur(Role::Directeur, 'DESG');
        $adresse = self::ADRESSE.'/'.$auteur->getId();
        $this->envoyer('PUT', $adresse, $this->saisie(['email' => self::AUTEUR, 'role' => 'DIRECTEUR']));
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('POST', "$adresse/suspension", ['motif' => 'Essai']);
        self::assertResponseStatusCodeSame(409);
    }

    public function testLUniteEstDansSesDirections(): void
    {
        $this->auteur(Role::Directeur, 'DESG');
        foreach (['DESG' => 'A', 'DEN' => 'B'] as $direction => $code) {
            $this->em()->persist($unites[$direction] = new UniteOrganisationnelle($code, $code, $code, $this->direction($direction)));
        }
        $this->em()->flush();
        $this->envoyer('POST', self::ADRESSE, $this->saisie(['unite' => $unites['DEN']->getId()]));
        $this->verifierRefus('unite', 'utilisateur.unite_hors');
        $this->envoyer('POST', self::ADRESSE, $this->saisie(['unite' => $unites['DESG']->getId()]));
        self::assertResponseStatusCodeSame(201);
    }

    public function testLesChoixSontLimites(): void
    {
        $this->auteur(Role::Responsable, 'DEN/PUBLIC');
        $this->client->request('GET', self::ADRESSE.'/options');
        $options = $this->corps();
        self::assertSame(['AGENT', 'CONSULTATION'], $options['roles']);
        self::assertFalse($options['global_lecture']);
        self::assertIsArray($options['directions']);
        self::assertSame(['DEN'], array_column($options['directions'], 'code'));
        self::assertSame([['direction' => $this->directions['DEN']->getId(), 'secteur' => 'PUBLIC', 'branche' => null]], $options['limites']);
    }

    /**
     * La liste (en base) et la fiche (objet par objet) donnent les mêmes comptes.
     *
     * @param list<string> $siennes
     * @param list<string> $attendus
     */
    #[DataProvider('comptesVisibles')]
    public function testComptesVisibles(Role $role, array $siennes, array $attendus): void
    {
        $auteur = $this->auteur($role, ...$siennes);
        $autre = $this->compte('admin@minesec.test', Role::SuperAdmin);
        $ids = [];
        foreach (['DESG', 'DESG/PRIVE', 'DESTP', 'DEN', 'DEN/PUBLIC/NORMAL_GENERAL', 'DEN//NORMAL_TECHNIQUE', '*', 'DESG+DEN', 'DESG/PRIVE+DEN//NORMAL_GENERAL'] as $lignes) {
            $ids[$lignes] = $this->compte(md5($lignes).'@minesec.test', Role::Agent, $autre, ...explode('+', $lignes))->getId();
        }
        $ids['sans ligne'] = $this->compte('vide@minesec.test', Role::Agent, $autre)->getId();
        $ids['créé'] = $this->compte('cree@minesec.test', Role::Agent, $auteur, 'DESTP')->getId();
        $ids['directeur'] = $this->compte('directeur@minesec.test', Role::Directeur, $autre, 'DESG')->getId();
        $ids['admin'] = $autre->getId();
        $ids['établissement'] = $this->compte('lycee@minesec.test', Role::Etablissement, $autre)->getId();

        $this->client->request('GET', self::ADRESSE);
        $comptes = $this->corps()['utilisateurs'];
        self::assertIsArray($comptes);
        $listes = array_column($comptes, 'id');
        self::assertEqualsCanonicalizing($attendus, array_keys(array_filter($ids, static fn (?int $id) => \in_array($id, $listes, true))));
        foreach ($ids as $nom => $id) {
            $this->client->request('GET', self::ADRESSE."/$id");
            self::assertResponseStatusCodeSame(\in_array($nom, $attendus, true) ? 200 : 404, $nom);
        }
    }

    /** @return iterable<string, array{Role, list<string>, list<string>}> */
    public static function comptesVisibles(): iterable
    {
        yield 'directeur DESG' => [Role::Directeur, ['DESG'], ['DESG', 'DESG/PRIVE', 'directeur', 'créé']];
        yield 'directeur DEN général' => [Role::Directeur, ['DEN//NORMAL_GENERAL'], ['DEN/PUBLIC/NORMAL_GENERAL', 'créé']];
        yield 'directeur DESG et DEN' => [Role::Directeur, ['DESG', 'DEN'], ['DESG', 'DESG/PRIVE', 'DEN', 'DEN/PUBLIC/NORMAL_GENERAL', 'DEN//NORMAL_TECHNIQUE', 'DESG+DEN', 'DESG/PRIVE+DEN//NORMAL_GENERAL', 'directeur', 'créé']];
        yield 'directeur privé' => [Role::Directeur, ['DESG/PRIVE'], ['DESG/PRIVE', 'créé']];
        yield 'directeur global' => [Role::Directeur, ['*'], ['*', 'créé']];
        yield 'directeur sans ligne' => [Role::Directeur, [], ['créé']];
        yield 'responsable' => [Role::Responsable, ['DESG'], ['créé']];
    }

    private function auteur(Role $role, string ...$lignes): Utilisateur
    {
        $auteur = $this->creerUtilisateur(self::AUTEUR, role: $role);
        $auteur->definirRole($role, peutDeleguer: true);
        $this->delimiter($auteur, ...$lignes);
        $this->connecter(self::AUTEUR);

        return $this->relire(self::AUTEUR);
    }

    private function compte(string $email, Role $role, ?Utilisateur $createur = null, string ...$lignes): Utilisateur
    {
        $compte = $this->creerUtilisateur($email, role: $role);
        if (null !== $createur) {
            $compte->setCreePar($createur);
        }

        return $this->delimiter($compte, ...$lignes);
    }

    private function verifierRefus(string $champ, string $cle): void
    {
        self::assertResponseStatusCodeSame(422);
        $violations = $this->corps()['violations'];
        self::assertIsArray($violations);
        self::assertSame([[$champ, $cle]], array_map(static fn (mixed $v) => \is_array($v) ? [$v['champ'], $v['cle']] : [], $violations));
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
    private function saisie(array $champs = []): array
    {
        return [...['email' => 'nouveau@minesec.test', 'nom' => 'Mbarga', 'role' => 'AGENT', 'perimetres' => [$this->ligne('DESG')]], ...$champs];
    }

    /** @return array<string, mixed> */
    private function ligne(string $ligne): array
    {
        if ('*' === $ligne) {
            return ['global_lecture' => true];
        }
        [$direction, $secteur, $branche] = [...explode('/', $ligne), '', ''];

        return [
            'direction' => $this->directions[$direction]->getId(),
            'secteur' => '' === $secteur ? null : $secteur,
            'branche' => '' === $branche ? null : $this->branches[$branche]->getId(),
        ];
    }
}
