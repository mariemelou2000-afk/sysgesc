<?php

declare(strict_types=1);

namespace App\Tests\Unit\Acces;

use App\Acces\CibleProtegee;
use App\Acces\Droits;
use App\Acces\FamillesDeleguees;
use App\Acces\Matrice;
use App\Acces\Permission;
use App\Acces\PermissionVoter;
use App\Acces\Portee;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use App\Tests\Cibles\EssaiEtablissement;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** US-021 : règles d'accès sur des cibles simulées. Test sur de vraies fiches : US-030 et US-038. */
final class DroitsTest extends TestCase
{
    /** Matrice de docs/03 §3, recopiée : S super-admin, D directeur, R responsable, A agent, C consultation, E établissement. */
    private const array MATRICE = [
        'etablissement.voir' => 'SDRACE',
        'etablissement.creer' => 'SDRA',
        'etablissement.modifier' => 'SDRAE',
        'etablissement.supprimer' => 'SDR',
        'etablissement.exporter' => 'SDRAC',
        'immatriculation.soumettre' => 'SDRA',
        'immatriculation.valider' => 'SDR',
        'acte.saisir' => 'SDRA',
        'acte.appliquer' => 'SDR',
        'gps.proposer' => 'SDRAE',
        'gps.valider' => 'SDRA',
        'media.televerser' => 'SDRAE',
        'media.valider' => 'SDRA',
        'extension_technique.initier' => 'SDRA',
        'compte_etablissement.gerer' => 'SDRA',
        'attestation.generer' => 'SDRA',
        'attestation.suivre' => 'SDRA',
        'attestation.annuler' => 'SD',
        'donnees_personnelles.voir' => 'SDRA',
        'matricule.correction_exceptionnelle' => 'S',
        'utilisateur.deleguer' => 'SD',
        'filtre.enregistrer' => 'SDRAC',
        'filtre.partager' => 'SDR',
        'proximite.verifier' => 'SDRAC',
        'import.lancer' => 'SDR',
        'referentiel.gerer_famille' => 'SD',
        'referentiel.gerer' => 'S',
        'codification.gerer' => 'S',
        'audit.voir' => 'SD',
    ];
    private const array INITIALES = ['S' => Role::SuperAdmin, 'D' => Role::Directeur, 'R' => Role::Responsable, 'A' => Role::Agent, 'C' => Role::Consultation, 'E' => Role::Etablissement];

    public function testChaquePermissionEstDansLaMatrice(): void
    {
        self::assertEqualsCanonicalizing(array_keys(self::MATRICE), array_column(Permission::cases(), 'value'));
    }

    #[DataProvider('permissions')]
    public function testMatriceDesRoles(Permission $permission): void
    {
        foreach (self::INITIALES as $initiale => $role) {
            self::assertSame(
                str_contains(self::MATRICE[$permission->value], $initiale),
                self::droits()->possede(self::compte($role, 'DESTP'), $permission),
                "$permission->value, $role->value",
            );
        }
    }

    /** @return iterable<string, array{Permission}> */
    public static function permissions(): iterable
    {
        foreach (Permission::cases() as $permission) {
            yield $permission->value => [$permission];
        }
    }

    public function testPermissionsSelonConfiguration(): void
    {
        $ouverte = self::droits(new Matrice(true, false));
        self::assertTrue($ouverte->possede(self::compte(Role::Consultation, 'DESG'), Permission::DonneesPersonnellesVoir));
        self::assertFalse($ouverte->possede(self::compte(Role::Etablissement), Permission::DonneesPersonnellesVoir));
        foreach ([Role::Directeur, Role::Responsable] as $role) {
            self::assertFalse($ouverte->possede(self::compte($role, 'DESG'), Permission::ImportLancer));
        }
        self::assertTrue($ouverte->possede(self::compte(Role::SuperAdmin), Permission::ImportLancer));
    }

    public function testAutorisationsParticulieresDUnResponsable(): void
    {
        $responsable = self::compte(Role::Responsable, 'DEN');
        $responsable->definirRole(Role::Responsable, true, false);
        self::assertTrue(self::droits()->possede($responsable, Permission::UtilisateurDeleguer));
        self::assertFalse(self::droits()->possede($responsable, Permission::ReferentielGererFamille));
        $responsable->definirRole(Role::Responsable, false, true);
        self::assertFalse(self::droits()->possede($responsable, Permission::UtilisateurDeleguer));
        self::assertTrue(self::droits()->possede($responsable, Permission::ReferentielGererFamille));
        self::assertFalse(self::droits(delegation: false)->possede($responsable, Permission::ReferentielGererFamille), 'aucune famille confiée à sa direction');
        // Perdues avec le rôle.
        $responsable->definirRole(Role::Agent, true, true);
        self::assertFalse($responsable->peutDeleguer() || $responsable->peutGererReferentiels());
    }

    /** @param list<string> $lignes */
    #[DataProvider('visibilite')]
    public function testLectureEtEcriture(array $lignes, CibleProtegee $cible, bool $lecture, bool $ecriture): void
    {
        $compte = self::compte(Role::Directeur, ...$lignes);
        foreach (Permission::cases() as $permission) {
            $attendu = match ($permission->portee()) {
                Portee::Lecture => $lecture,
                Portee::Ecriture => $ecriture && Permission::MatriculeCorrectionExceptionnelle !== $permission,
                default => null,
            };
            if (null !== $attendu) {
                self::assertSame($attendu, self::droits()->permet($compte, $permission, $cible), $permission->value);
            }
        }
    }

    /** @return iterable<string, array{list<string>, CibleProtegee, bool, bool}> */
    public static function visibilite(): iterable
    {
        yield 'DESG et sa cible' => [['DESG'], self::cible('DESG'), true, true];
        yield 'DESG ne voit pas une cible DESTP' => [['DESG'], self::cible('DESTP'), false, false];
        yield 'sous-directeur du privé, cible privée' => [['DESG/PRIVE'], self::cible('DESG', secteur: Secteur::Prive), true, true];
        yield 'sous-directeur du privé, cible publique' => [['DESG/PRIVE'], self::cible('DESG'), false, false];
        yield 'global lecture ne modifie rien' => [['*'], self::cible('DEN'), true, false];
        yield 'global lecture et sa direction' => [['*', 'DEN'], self::cible('DEN'), true, true];
        yield "après transfert, la direction d'origine lit" => [['DESG'], self::cible('DESTP', 'DESG'), true, false];
        yield 'après transfert, la nouvelle direction écrit' => [['DESTP'], self::cible('DESTP', 'DESG'), true, true];
        yield "après transfert, l'origine reste limitée à son secteur" => [['DESG/PRIVE'], self::cible('DESTP', 'DESG'), false, false];
        yield 'branche : la sienne' => [['DEN/PUBLIC/NORMAL_TECHNIQUE'], self::cible('DEN', branche: 'NORMAL_TECHNIQUE'), true, true];
        yield "branche : l'autre" => [['DEN/PUBLIC/NORMAL_TECHNIQUE'], self::cible('DEN', branche: 'NORMAL_GENERAL'), false, false];
        yield 'branche : cible sans branche' => [['DEN//NORMAL_TECHNIQUE'], self::cible('DEN'), false, false];
        yield 'plusieurs lignes' => [['DESG/PRIVE', 'DEN/PUBLIC'], self::cible('DEN'), true, true];
        yield 'les lignes ne se mélangent pas' => [['DESG/PRIVE', 'DEN/PUBLIC'], self::cible('DESG'), false, false];
        yield 'aucun périmètre' => [[], self::cible('DESG'), false, false];
    }

    public function testUnConsultantNEcritJamais(): void
    {
        $compte = self::compte(Role::Consultation, 'DESG');
        self::assertTrue(self::droits()->permet($compte, Permission::EtablissementVoir, self::cible('DESG')));
        foreach (Permission::cases() as $permission) {
            if (Portee::Ecriture === $permission->portee()) {
                self::assertFalse(self::droits()->permet($compte, $permission, self::cible('DESG')), $permission->value);
            }
        }
    }

    /** Exception B : la DESTP peut initier l'extension d'un établissement général de la DESG, et rien d'autre. */
    public function testExtensionTechnique(): void
    {
        $droits = self::droits();
        $general = self::cible('DESG', type: 'GENERAL');
        $initier = Permission::ExtensionTechniqueInitier;

        foreach (['DESTP', 'DESTP/PUBLIC'] as $ligne) {
            $destp = self::compte(Role::Responsable, $ligne);
            self::assertTrue($droits->permet($destp, $initier, $general));
            foreach (Permission::cases() as $permission) {
                if ($initier !== $permission) {
                    self::assertFalse($droits->permet($destp, $permission, $general), $permission->value);
                }
            }
        }
        self::assertFalse($droits->permet(self::compte(Role::Responsable, 'DESTP/PRIVE'), $initier, $general), 'autre secteur');
        self::assertFalse($droits->permet(self::compte(Role::Responsable, 'DESG'), $initier, $general), 'DESG');
        self::assertFalse($droits->permet(self::compte(Role::Responsable, 'DEN', '*'), $initier, $general), 'lecture globale');
        self::assertFalse($droits->permet(self::compte(Role::Consultation, 'DESTP'), $initier, $general), 'consultation');

        $destp = self::compte(Role::Directeur, 'DESTP');
        self::assertFalse($droits->permet($destp, $initier, self::cible('DESTP', 'DESG', type: 'GENERAL')), 'déjà transféré');
        self::assertFalse($droits->permet($destp, $initier, self::cible('DEN', type: 'NORMAL')), 'enseignement normal');
        self::assertFalse($droits->permet(self::compte(Role::SuperAdmin), $initier, self::cible('DEN', type: 'NORMAL')), 'super-administrateur aussi');
    }

    /** Exception A : vérifier la proximité ne donne aucun droit sur les établissements voisins. */
    public function testProximite(): void
    {
        $agent = self::compte(Role::Agent, 'DESG');
        self::assertTrue(self::droits()->possede($agent, Permission::ProximiteVerifier));
        self::assertFalse(self::droits()->permet($agent, Permission::ProximiteVerifier, self::cible('DESTP')));
        self::assertFalse(self::droits()->permet($agent, Permission::EtablissementVoir, self::cible('DESTP')));
    }

    /** US-023 : un compte établissement n'agit que sur le sien. */
    public function testCompteEtablissement(): void
    {
        $compte = self::compte(Role::Etablissement);
        $compte->lierEtablissement(7);
        [$sienne, $autre, $nouvelle] = [self::cible('DESG'), self::cible('DESG'), self::cible('DESG')];
        [$sienne->id, $autre->id] = [7, 8];

        $permises = [Permission::EtablissementVoir, Permission::EtablissementModifier, Permission::GpsProposer, Permission::MediaTeleverser];
        foreach (Permission::cases() as $permission) {
            self::assertSame(\in_array($permission, $permises, true), self::droits()->permet($compte, $permission, $sienne), $permission->value);
            self::assertFalse(self::droits()->permet($compte, $permission, $autre), "$permission->value, un autre");
            self::assertFalse(self::droits()->permet($compte, $permission, $nouvelle), "$permission->value, pas encore enregistré");
        }
        // Un compte qui ne serait lié à rien ne voit rien.
        self::assertFalse(self::droits()->permet(self::compte(Role::Etablissement), Permission::EtablissementVoir, $nouvelle));
    }

    public function testVoter(): void
    {
        $voter = new PermissionVoter(self::droits());
        $agent = self::compte(Role::Agent, 'DESG');
        $jeton = new UsernamePasswordToken($agent, 'main', $agent->getRoles());

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($jeton, self::cible('DESG'), ['etablissement.modifier']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($jeton, self::cible('DESTP'), ['etablissement.modifier']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($jeton, null, ['etablissement.modifier']), 'cible oubliée');
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($jeton, new \stdClass(), ['proximite.verifier']), 'cible inattendue');
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($jeton, null, ['proximite.verifier']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($jeton, null, ['import.lancer']));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), null, ['proximite.verifier']), 'anonyme');
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($jeton, null, ['ROLE_USER']));
    }

    private static function droits(Matrice $matrice = new Matrice(false, true), bool $delegation = true): Droits
    {
        return new Droits($matrice, new class($delegation) implements FamillesDeleguees {
            public function __construct(private readonly bool $delegation)
            {
            }

            public function pour(Utilisateur $compte): array
            {
                return $this->delegation ? [new FamilleNiveau('ESSAI', 'Essai', null)] : [];
            }
        });
    }

    private static function compte(Role $role, string ...$lignes): Utilisateur
    {
        $compte = new Utilisateur('essai@minesec.test', 'Essai', $role);
        $compte->definirPerimetres(...array_map(static function (string $ligne) use ($compte): PerimetreUtilisateur {
            if ('*' === $ligne) {
                return PerimetreUtilisateur::globalLecture($compte);
            }
            [$direction, $secteur, $branche] = [...explode('/', $ligne), '', ''];

            return PerimetreUtilisateur::direction($compte, new Direction($direction, $direction, null), Secteur::tryFrom($secteur), self::branche($branche));
        }, $lignes));

        return $compte;
    }

    private static function cible(string $direction, ?string $creation = null, Secteur $secteur = Secteur::Public, string $branche = '', string $type = 'ESSAI'): EssaiEtablissement
    {
        $courante = new Direction($direction, $direction, null);

        return new EssaiEtablissement(
            new TypeEnseignement($type, $type, null, $courante),
            new Ordre('ESSAI', 'Essai', null, $secteur, '1'),
            $courante,
            new Direction($creation ?? $direction, 'Origine', null),
            self::branche($branche),
        );
    }

    private static function branche(string $code): ?Branche
    {
        return '' === $code ? null : new Branche($code, $code, null, new TypeEnseignement('NORMAL', 'Normal', null, new Direction('DEN', 'DEN', null)));
    }
}
