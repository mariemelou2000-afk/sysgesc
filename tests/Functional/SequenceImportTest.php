<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\Entity\SequenceMatricule;
use App\Codification\OrigineSequence;
use App\Commun\Erreur\ErreurMetier;
use App\Notification\Entity\Notification;
use App\Tests\ApiTestCase;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-054 : la séquence initialisée d'après les matricules importés (RG-13, docs/06 §4 quater). */
final class SequenceImportTest extends ApiTestCase
{
    use JeuTraitements;

    private const string SEQUENCE = '/api/admin/sequence';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodesImport();
    }

    /** CA : après l'import et sa confirmation, la validation suivante reçoit max + 1. */
    public function testLaValidationSuivanteRecoitLeMaximumPlusUn(): void
    {
        $admin = $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['matricule' => '2FA1GSFJP14000099', 'nom' => 'A']), self::ligne(['matricule' => '2FA1GSFJP14210099', 'nom' => 'B']), self::ligne(['matricule' => 'ANCIEN5001099', 'nom' => 'C']));
        self::assertFalse($this->sequence()->estInitialisee(), "l'import seul n'initialise rien");
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => 'SEQUENCE_IMPORT', 'destinataire' => $admin->getId()]));

        // Avant la confirmation : E07.
        $fiche = $this->aValider(sequence: null);
        try {
            $this->valider($fiche);
            self::fail('E07 attendu.');
        } catch (ErreurMetier $refus) {
            self::assertSame('codification.sequence.non_initialisee', $refus->cle);
        }

        $this->client->request('GET', self::SEQUENCE);
        self::assertSame([4210, 2, ['Établissements.xlsx'], [4210, 4000], []], [$this->lu('proposition.valeur'), $this->lu('proposition.importes'), $this->lu('proposition.fichiers'), $this->colonne('proposition.plus_grands', 'numero'), $this->lu('proposition.isoles')]);
        self::assertSame(['nombre' => 1, 'plus_grand' => 5001], $this->lu('non_conformes'));
        $this->envoyer('PUT', self::SEQUENCE.'/import', ['valeur' => 4210, 'confirmation' => true]);
        self::assertResponseIsSuccessful();
        self::assertSame([true, 4210, 'IMPORT', 'Établissements.xlsx', $admin->getEmail(), null], [$this->lu('initialisee'), $this->lu('derniere_valeur'), $this->lu('origine'), $this->lu('motif'), $this->lu('auteur'), $this->lu('proposition')]);

        $this->em()->clear();
        $fiche = $this->aValider('Lycée Suivant', sequence: null);
        $this->valider($fiche);
        self::assertSame('2FA1GSFJP14211126', $fiche->getMatricule());
    }

    /** CA : jamais de collision, ni de baisse. Un import ultérieur ne relève la séquence qu'avec un accord. */
    public function testImportUlterieur(): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE sequence_matricule SET initialisee = 1, derniere_valeur = 4100');
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne());
        $this->client->request('GET', self::SEQUENCE);
        self::assertSame([null, 4100], [$this->lu('proposition'), $this->lu('derniere_valeur')], 'le plus grand numéro importé est déjà couvert');
        self::assertSame(0, $this->em()->getRepository(Notification::class)->count(['type' => 'SEQUENCE_IMPORT']));
        $this->envoyer('PUT', self::SEQUENCE.'/import', ['valeur' => 4000, 'confirmation' => true]);
        self::assertResponseStatusCodeSame(409, 'refus d’abaisser');

        $this->importer(self::ligne(['matricule' => '2FA1GSFJP14300099', 'nom' => 'Tardif']));
        self::assertSame(4100, $this->sequence()->getDerniereValeur());
        $this->envoyer('PUT', self::SEQUENCE.'/import', ['valeur' => 4299, 'confirmation' => true]);
        self::assertSame([409, 'codification.sequence.proposition_depassee'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->envoyer('PUT', self::SEQUENCE.'/import', ['valeur' => 4300]);
        $this->verifierRefus(['confirmation' => 'sequence.confirmation_requise']);
        $this->envoyer('PUT', self::SEQUENCE.'/import', ['valeur' => 4300, 'confirmation' => true]);
        self::assertResponseIsSuccessful();
        self::assertSame([4300, OrigineSequence::Import], [$this->sequence()->getDerniereValeur(), $this->sequence()->getOrigine()]);
    }

    /** Aucun matricule conforme : rien à proposer, mais le numéro lisible est signalé, et son responsable prévenu. */
    public function testSeulementDesNonConformes(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['matricule' => '1CB1GSFJP14000099']));
        $this->client->request('GET', self::SEQUENCE);
        self::assertSame([null, ['nombre' => 1, 'plus_grand' => 4000]], [$this->lu('proposition'), $this->lu('non_conformes')]);
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => 'SEQUENCE_IMPORT']));
    }

    /**
     * docs/12, 28/12/2026 : rien ne se fixe pendant un import, même à la main.
     *
     * @param array<string, mixed> $saisie
     */
    #[TestWith(['/import', ['valeur' => 4000, 'confirmation' => true]])]
    #[TestWith(['', ['valeur' => 9000, 'motif' => 'Registre', 'confirmation' => true]])]
    public function testRefusPendantUnImport(string $suite, array $saisie): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne());
        $adresse = $this->simuler(self::ligne(['matricule' => '2FA1GSFJP14500099', 'nom' => 'Autre']));
        $this->envoyer('POST', "$adresse/execution");
        $this->client->request('GET', self::SEQUENCE);
        self::assertTrue($this->lu('import_en_cours'));
        $this->envoyer('PUT', self::SEQUENCE.$suite, $saisie);
        self::assertSame([409, 'codification.sequence.import_en_cours'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        self::assertFalse($this->sequence()->estInitialisee());
    }

    #[TestWith([Role::Directeur])]
    #[TestWith([Role::Responsable])]
    #[TestWith([Role::Agent])]
    public function testReserveeAuSuperAdministrateur(Role $role): void
    {
        $this->agir($role, 'DESG');
        $this->client->request('GET', self::SEQUENCE);
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('PUT', self::SEQUENCE.'/import', ['valeur' => 1, 'confirmation' => true]);
        self::assertResponseStatusCodeSame(403);
    }

    private function sequence(): SequenceMatricule
    {
        $this->em()->clear();

        return $this->em()->find(SequenceMatricule::class, SequenceMatricule::ID) ?? self::fail();
    }
}
