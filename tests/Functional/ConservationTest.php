<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Langue\Langue;
use App\CompteEtablissement\Dto\SaisieDemande;
use App\CompteEtablissement\Entity\DemandeCompte;
use App\CompteEtablissement\PurgeInscriptions;
use App\CompteEtablissement\StatutDemande;
use App\Fichier\Stockage;
use App\Import\PurgeImports;
use App\Tests\ApiTestCase;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** US-080 : le contenu des imports et les justificatifs sans suite s'effacent après 90 jours. */
final class ConservationTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuTraitements;

    public function testImport(): void
    {
        $this->creerCodesImport();
        $this->agir(Role::Directeur, 'DESG');
        $adresse = $this->simuler(self::ligne());
        $fichier = $this->fichierImport();
        self::assertFileExists($fichier);
        $purge = self::getContainer()->get(PurgeImports::class);

        self::mockTime('+89 days');
        self::assertSame(0, $purge->purger());
        self::mockTime('+2 days');
        self::assertSame(1, $purge->purger());
        self::assertSame(0, $purge->purger());
        self::assertFileDoesNotExist($fichier);
        self::assertEquals(0, $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM import_ligne'));
        // Les exemples de valeurs montrés pour reconnaître les colonnes aussi.
        self::assertEquals(0, $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM import_lot WHERE correspondance LIKE '%2FA1%'"));

        // La session a expiré entre-temps. Les totaux restent ; plus rien ne se lance ni ne se télécharge.
        $this->agir(Role::Directeur, 'DESG');
        $this->client->request('GET', $adresse);
        self::assertSame([true, [], 1], [$this->lu('efface'), $this->lu('actions'), $this->lu('nombre_lignes')]);
        $this->client->request('GET', "$adresse/rapport.xlsx");
        self::assertResponseStatusCodeSame(410);
        self::assertSame('import.efface', $this->lu('cle'));
        foreach (['simulation', 'execution'] as $traitement) {
            $this->envoyer('POST', "$adresse/$traitement");
            self::assertResponseStatusCodeSame(409);
        }
        $this->envoyer('PUT', "$adresse/correspondance", ['colonnes' => []]);
        self::assertResponseStatusCodeSame(409);
    }

    /** Un import en cours n'est jamais effacé, même arrêté depuis longtemps. */
    public function testImportEnCours(): void
    {
        $this->creerCodesImport();
        $this->agir(Role::Directeur, 'DESG');
        // Lancé, jamais traité.
        $this->envoyer('POST', $this->deposer(self::ligne()).'/simulation');
        self::assertSame('EN_COURS', $this->lu('statut'));
        self::mockTime('+1 year');
        self::assertSame(0, self::getContainer()->get(PurgeImports::class)->purger());
    }

    public function testJustificatifs(): void
    {
        $this->creerListes();
        $fiche = $this->creerFiche();
        $stockage = self::getContainer()->get(Stockage::class);
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $demandes = [];
        foreach ([[StatutDemande::Rejetee, '-91 days'], [StatutDemande::Expiree, '-91 days'], [StatutDemande::Rejetee, '-89 days'], [StatutDemande::Approuvee, '-1 year'], [null, '-1 year']] as [$statut, $date]) {
            $saisie = new SaisieDemande(matricule: 'M', nom: 'N', chef: 'C', reference: 'R', demandeurNom: 'Essai', demandeurPrenom: null, email: 'a@exemple.cm', telephone: '699001122', langue: Langue::Francais);
            $demande = new DemandeCompte($fiche, $saisie, $stockage->ranger('identité', 'demandes', 'cni.pdf', 'pdf', 'application/pdf'), null, $maintenant->modify('-2 years'));
            if (null !== $statut) {
                $demande->traiter($statut, $maintenant->modify($date));
            }
            $this->em()->persist($demande);
            $demandes[] = $demande;
        }
        $this->em()->flush();
        $purge = self::getContainer()->get(PurgeInscriptions::class);
        self::assertSame(2, $purge->justificatifs());
        self::assertSame(0, $purge->justificatifs());
        self::assertSame([false, false, true, true, true], array_map(static fn (DemandeCompte $d): bool => is_file($stockage->chemin($d->getFichier())), $demandes));

        $this->agir(Role::Agent, 'DESG');
        [$effacee, , $gardee] = array_map(static fn (DemandeCompte $d): string => '/api/demandes-compte/'.$d->getId(), $demandes);
        $this->client->request('GET', $effacee);
        self::assertTrue($this->lu('justificatif.efface'));
        $this->client->request('GET', "$effacee/justificatif");
        self::assertResponseStatusCodeSame(410);
        $this->client->request('GET', "$gardee/justificatif");
        self::assertResponseIsSuccessful();
    }

    private function fichierImport(): string
    {
        $chemin = $this->em()->getConnection()->fetchOne('SELECT fichier FROM import_lot');

        return self::getContainer()->get(Stockage::class)->chemin(\is_string($chemin) ? $chemin : self::fail());
    }
}
