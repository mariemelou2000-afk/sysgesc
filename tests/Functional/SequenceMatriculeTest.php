<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Codification\Sequence;
use App\Commun\Erreur\ErreurMetier;
use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Contracts\Translation\TranslatorInterface;

/** US-017 : initialisation de la séquence nationale. */
final class SequenceMatriculeTest extends ApiTestCase
{
    private const string ADRESSE = '/api/admin/sequence';

    #[TestWith(['GET'])]
    #[TestWith(['PUT'])]
    public function testReserveeAuSuperAdministrateur(string $methode): void
    {
        $saisie = ['valeur' => 10, 'motif' => 'Essai', 'confirmation' => true];
        $this->envoyer($methode, self::ADRESSE, $saisie);
        self::assertResponseStatusCodeSame(401);

        foreach ([Role::Directeur, Role::Agent] as $role) {
            $this->creerUtilisateur("$role->value@minesec.test", role: $role);
            $this->connecter("$role->value@minesec.test");
            $this->envoyer($methode, self::ADRESSE, $saisie);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame(['0', '0'], $this->ligne());
    }

    /** CA : non initialisée à l'installation, toute génération est refusée avec un message clair (E07). */
    public function testNonInitialiseeAInstallation(): void
    {
        $this->administrer();
        $this->client->request('GET', self::ADRESSE.'/etat');
        self::assertSame(['initialisee' => false], $this->corps());
        $this->client->request('GET', self::ADRESSE);
        self::assertResponseIsSuccessful();
        self::assertSame([
            'initialisee' => false, 'derniere_valeur' => 0, 'maximum' => 9999, 'seuil_alerte' => 9000,
            'origine' => null, 'motif' => null, 'auteur' => null, 'initialisee_le' => null, 'import_en_cours' => false, 'import_interrompu' => false, 'proposition' => null, 'non_conformes' => ['nombre' => 0, 'plus_grand' => null],
        ], $this->corps());

        try {
            $this->em()->getConnection()->transactional(static fn () => self::getContainer()->get(Sequence::class)->verrouiller());
            self::fail('E07 attendu.');
        } catch (ErreurMetier $refus) {
            self::assertSame(409, $refus->getStatusCode());
            $message = self::getContainer()->get(TranslatorInterface::class)->trans($refus->cle, locale: 'fr');
            self::assertStringContainsString("n'est pas initialisée", $message);
        }
    }

    public function testInitialiserPuisRelever(): void
    {
        $administrateur = $this->administrer();

        $this->initialiser(0, ' Aucun établissement immatriculé ');
        self::assertResponseIsSuccessful();
        self::assertSame(
            [true, 0, 'MANUELLE', 'Aucun établissement immatriculé', 'agent@minesec.test'],
            [$this->corps()['initialisee'], $this->corps()['derniere_valeur'], $this->corps()['origine'], $this->corps()['motif'], $this->corps()['auteur']],
        );
        self::assertNotNull($this->corps()['initialisee_le']);
        self::assertSame(0, $this->em()->getConnection()->transactional(static fn (): int => self::getContainer()->get(Sequence::class)->verrouiller()->getDerniereValeur()));

        $this->initialiser(4526, 'Registre papier');
        self::assertResponseIsSuccessful();
        self::assertSame(4526, $this->corps()['derniere_valeur']);

        $entrees = $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'sequence_matricule', 'action' => ActionAudit::Modification], ['id' => 'ASC']);
        self::assertCount(2, $entrees);
        self::assertFalse($entrees[0]->getAvant()['initialisee'] ?? null);
        self::assertTrue($entrees[0]->getApres()['initialisee'] ?? null);
        self::assertSame([0, 4526], [$entrees[1]->getAvant()['derniere_valeur'] ?? null, $entrees[1]->getApres()['derniere_valeur'] ?? null]);
        self::assertSame('Registre papier', $entrees[1]->getApres()['motif'] ?? null);
        self::assertSame($administrateur, $entrees[1]->getUtilisateurId());
    }

    /** CA : refus d'une valeur inférieure à la valeur courante. */
    public function testUneValeurInferieureEstRefusee(): void
    {
        $this->administrer();
        $this->initialiser(4526, 'Registre');

        $this->initialiser(4525, 'Erreur');
        $this->verifierRefus(['valeur' => 'sequence.inferieure']);
        self::assertStringContainsString('4526', json_encode($this->corps(), \JSON_THROW_ON_ERROR));
        self::assertSame(['4526', '1'], $this->ligne());
    }

    /**
     * @param array<string, mixed>  $saisie
     * @param array<string, string> $refus
     */
    #[TestWith([['motif' => 'M', 'confirmation' => true], ['valeur' => 'referentiel.requis']])]
    #[TestWith([['valeur' => -1, 'motif' => 'M', 'confirmation' => true], ['valeur' => 'sequence.hors_limites']])]
    #[TestWith([['valeur' => 10000, 'motif' => 'M', 'confirmation' => true], ['valeur' => 'sequence.hors_limites']])]
    #[TestWith([['valeur' => 5, 'motif' => ' ', 'confirmation' => true], ['motif' => 'referentiel.requis']])]
    #[TestWith([['valeur' => 5, 'motif' => 'M'], ['confirmation' => 'sequence.confirmation_requise']])]
    public function testSaisieIncompleteOuHorsLimites(array $saisie, array $refus): void
    {
        $this->administrer();
        $this->envoyer('PUT', self::ADRESSE, $saisie);
        $this->verifierRefus($refus);
        self::assertSame(['0', '0'], $this->ligne());
    }

    /** Dernier garde-fou, même si le code se trompait. */
    #[TestWith(['UPDATE sequence_matricule SET derniere_valeur = 9'])]
    #[TestWith(['UPDATE sequence_matricule SET initialisee = 0'])]
    #[TestWith(['DELETE FROM sequence_matricule'])]
    public function testLaBaseRefuseDeRevenirEnArriere(string $sql): void
    {
        $base = $this->em()->getConnection();
        $base->executeStatement('UPDATE sequence_matricule SET derniere_valeur = 10, initialisee = 1');

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('La séquence du matricule');
        $base->executeStatement($sql);
    }

    public function testLaBaseRefuseDAvancerAvantLInitialisation(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('une fois initialisée');
        $this->em()->getConnection()->executeStatement('UPDATE sequence_matricule SET derniere_valeur = 1');
    }

    private function administrer(): ?int
    {
        $utilisateur = $this->creerUtilisateur(role: Role::SuperAdmin);
        $this->connecter();

        return $utilisateur->getId();
    }

    private function initialiser(int $valeur, string $motif): void
    {
        $this->envoyer('PUT', self::ADRESSE, ['valeur' => $valeur, 'motif' => $motif, 'confirmation' => true]);
    }

    /** @return array<mixed> dernière valeur et état, lus en base */
    private function ligne(): array
    {
        return $this->em()->getConnection()->fetchNumeric('SELECT CAST(derniere_valeur AS CHAR), CAST(initialisee AS CHAR) FROM sequence_matricule') ?: [];
    }

    /** @param array<string, string> $attendu */
    private function verifierRefus(array $attendu): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame($attendu, array_column((array) $this->corps()['violations'], 'cle', 'champ'));
    }
}
