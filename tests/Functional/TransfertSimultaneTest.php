<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Attestation\Dto\DemandeAttestation;
use App\Attestation\Entity\Attestation;
use App\Attestation\Suivi;
use App\Etablissement\Dto\SaisiePosition;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\LectureEtablissements;
use App\Etablissement\Medias;
use App\Etablissement\PiecesJointes;
use App\Etablissement\Positions;
use App\Etablissement\Rubriques;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuExtensions;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** RG-45 : la DESTP applique le passage entre le contrôle du droit de la DESG et son écriture. */
final class TransfertSimultaneTest extends ApiTestCase
{
    use JeuExtensions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerExtensions();
    }

    /** @param \Closure(self, Etablissement, Utilisateur): void $ecrire */
    #[DataProvider('ecritures')]
    public function testLaDesgNEcritPlus(Permission $permission, \Closure $ecrire): void
    {
        [$fiche, $compte] = $this->lire($permission);
        $type = $this->idDe(TypeEnseignement::class, 'POLYVALENT');
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET type_enseignement_id = ?, direction_courante_id = (SELECT direction_id FROM type_enseignement WHERE id = ?) WHERE id = ?', [$type, $type, $fiche->getId()]);
        $this->expectException(AccessDeniedException::class);
        $ecrire($this, $fiche, $compte);
    }

    /** @return iterable<string, array{Permission, \Closure(self, Etablissement, Utilisateur): void}> */
    public static function ecritures(): iterable
    {
        yield 'rubrique' => [Permission::EtablissementModifier, static fn (self $t, Etablissement $e, Utilisateur $c) => self::getContainer()->get(Rubriques::class)
            ->enregistrer('contacts', $e, $c, Permission::EtablissementModifier, static fn () => self::fail('Écriture acceptée.'))];
        yield 'pièce' => [Permission::ActeSaisir, static function (self $t, Etablissement $e, Utilisateur $c): void {
            $chemin = tempnam(sys_get_temp_dir(), 'arrete') ?: self::fail('Fichier temporaire indisponible.');
            file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
            self::getContainer()->get(PiecesJointes::class)->ajouter($e, $t->idDe(TypePiece::class, 'ARRETE_EXTENSION'), new UploadedFile($chemin, 'a.pdf', 'application/pdf', test: true), $c);
        }];
        yield 'position' => [Permission::GpsProposer, static fn (self $t, Etablissement $e, Utilisateur $c) => self::getContainer()->get(Positions::class)
            ->proposer($e, new SaisiePosition(3.87, 11.52), $c)];
        yield 'photo' => [Permission::MediaTeleverser, static fn (self $t, Etablissement $e, Utilisateur $c) => self::getContainer()->get(Medias::class)->supprimer($e, 0, $c)];
        yield 'attestation' => [Permission::AttestationGenerer, static fn (self $t, Etablissement $e, Utilisateur $c) => self::getContainer()->get(Attestations::class)
            ->generer($e, new DemandeAttestation('N° 1', 'Yaoundé'), $c)];
        yield 'suivi' => [Permission::AttestationAnnuler, static fn (self $t, Etablissement $e, Utilisateur $c) => self::getContainer()->get(Suivi::class)
            ->annuler(new Attestation($e, 'jeton'), 'Erreur', $c)];
    }

    /** Sans transfert, la même écriture passe. */
    public function testSansTransfert(): void
    {
        [$fiche, $compte] = $this->lire(Permission::EtablissementModifier);
        $ecrit = false;
        self::getContainer()->get(Rubriques::class)->enregistrer('contacts', $fiche, $compte, Permission::EtablissementModifier, static function () use (&$ecrit): void {
            $ecrit = true;
        });
        self::assertTrue($ecrit);
    }

    /** @return array{Etablissement, Utilisateur} */
    private function lire(Permission $permission): array
    {
        $id = (int) $this->immatriculer()->getId();
        $compte = $this->em()->find(Utilisateur::class, $this->agir(Role::Directeur, 'DESG')->getId()) ?? self::fail('Compte absent.');

        return [self::getContainer()->get(LectureEtablissements::class)->trouver($id, $compte, $permission), $compte];
    }
}
