<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\StatutHistorique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** US-035 : RG-20 à RG-22, après la création (à la création : FicheEtablissementTest). */
final class StatutTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuEtablissements;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-27 12:00:00 UTC');
        $this->creerListes();
        // Créée par l'API : son premier statut entre dans l'historique.
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::ADRESSE, ['nom' => 'Lycée', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC'), 'statut' => $this->saisie('OUVERT_FONCTIONNEL', '2020-09-01')]);
        self::assertResponseStatusCodeSame(201);
        $this->id = $this->idRecu();
    }

    /** CA : historique visible, du plus récent au plus ancien. « Clandestin » redevient permis après la création. */
    public function testChangementsHistorises(): void
    {
        self::assertSame(['2020-09-01'], $this->colonne('statuts', 'depuis'));

        $this->changer('NON_FONCTIONNEL', '2024-03-01', ['raison' => $this->idDe(RaisonNonFonctionnel::class, 'AUTRE'), 'raison_autre' => 'Inondation']);
        self::assertResponseIsSuccessful();
        self::assertSame(['NON_FONCTIONNEL', '2024-03-01', 'Inondation'], [$this->lu('statut.statut.code'), $this->lu('statut.depuis'), $this->lu('statut.raison_autre')]);

        // Seule la raison change : c'est aussi un changement.
        $this->changer('NON_FONCTIONNEL', '2024-05-01', ['raison' => $this->idDe(RaisonNonFonctionnel::class, 'INSECURITE')]);
        self::assertResponseIsSuccessful();
        $this->changer('CLANDESTIN', '2024-05-01');
        self::assertResponseIsSuccessful();

        self::assertSame(['CLANDESTIN', 'NON_FONCTIONNEL', 'NON_FONCTIONNEL', 'OUVERT_FONCTIONNEL'], array_column($this->colonne('statuts', 'statut'), 'code'));
        self::assertSame(['2024-05-01', '2024-05-01', '2024-03-01', '2020-09-01'], $this->colonne('statuts', 'depuis'));
        self::assertSame([null, null, 'Inondation', null], $this->colonne('statuts', 'raison_autre'));
        self::assertNull($this->lu('statut.raison'));
    }

    /** Au retour sur la première étape de la création, le premier statut se corrige, sans devenir un changement. */
    public function testCorrectionDuPremierStatut(): void
    {
        $identite = ['nom' => 'Lycée', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC')];
        $corriger = fn (array $statut) => $this->envoyer('PUT', self::ADRESSE."/$this->id/identite", [...$identite, 'statut' => $statut]);

        $corriger($this->saisie('CLANDESTIN', '2019-09-01'));
        $this->verifierRefus(['statut.statut' => 'etablissement.statut_creation']);
        $corriger($this->saisie('NON_FONCTIONNEL', '2019-09-01'));
        $this->verifierRefus(['statut.raison' => 'referentiel.requis']);

        $premier = $this->em()->getRepository(StatutHistorique::class)->findOneBy(['etablissement' => $this->id])?->getId();
        $corrige = $this->saisie('NON_FONCTIONNEL', '2019-09-01') + ['raison' => $this->idDe(RaisonNonFonctionnel::class, 'INSECURITE')];
        $corriger($corrige);
        self::assertResponseIsSuccessful();
        self::assertSame(['NON_FONCTIONNEL', '2019-09-01', 'INSECURITE'], [$this->lu('statut.statut.code'), $this->lu('statut.depuis'), $this->lu('statut.raison.code')]);
        self::assertSame(['2019-09-01'], $this->colonne('statuts', 'depuis'));
        self::assertEquals(1, $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM journal_audit WHERE entite = 'statut_historique' AND entite_id = ? AND action = 'SUPPRESSION'", [$premier]));

        // Renvoyé tel quel, ou sans statut : rien ne change.
        $lignes = $this->colonne('statuts', 'id');
        $corriger($corrige);
        $this->envoyer('PUT', self::ADRESSE."/$this->id/identite", $identite);
        self::assertSame($lignes, $this->colonne('statuts', 'id'));

        // Une fois le statut changé, l'historique ne se réécrit plus.
        $this->changer('CLANDESTIN', '2024-05-01');
        $corriger($corrige);
        self::assertResponseStatusCodeSame(409);
        $this->client->request('GET', self::ADRESSE."/$this->id");
        self::assertSame(['2024-05-01', '2019-09-01'], $this->colonne('statuts', 'depuis'));
    }

    /** @param array<string, string> $refus */
    #[TestWith(['NON_FONCTIONNEL', '2024-03-01', ['raison' => 'referentiel.requis']])]
    #[TestWith(['CLANDESTIN', null, ['depuis' => 'referentiel.requis']])]
    #[TestWith(['CLANDESTIN', '2026-12-28', ['depuis' => 'date.future']])]
    #[TestWith(['CLANDESTIN', '2020-08-31', ['depuis' => 'etablissement.statut_anterieur']])]
    #[TestWith(['OUVERT_FONCTIONNEL', '2024-03-01', ['statut' => 'etablissement.statut_inchange']])]
    public function testRefusDeSaisie(string $statut, ?string $depuis, array $refus): void
    {
        $this->changer($statut, $depuis);
        $this->verifierRefus($refus);
        self::assertSame(1, $this->em()->getRepository(StatutHistorique::class)->count(['etablissement' => $this->id]));
    }

    #[TestWith([Role::Agent, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Directeur, '*', 403])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    public function testAcces(Role $role, string $perimetre, int $statut): void
    {
        $this->agir($role, $perimetre);
        $this->changer('CLANDESTIN', '2024-05-01');
        self::assertResponseStatusCodeSame($statut);
    }

    /** @param array<string, int|string> $autres */
    private function changer(string $statut, ?string $depuis, array $autres = []): void
    {
        $this->envoyer('PUT', self::ADRESSE."/$this->id/statut", $this->saisie($statut, $depuis) + $autres);
    }

    /** @return array<string, int|string|null> */
    private function saisie(string $statut, ?string $depuis): array
    {
        return ['statut' => $this->idDe(StatutEtablissement::class, $statut), 'depuis' => $depuis];
    }
}
