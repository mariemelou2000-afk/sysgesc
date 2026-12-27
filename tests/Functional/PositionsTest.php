<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PositionGps;
use App\Notification\Entity\Notification;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-036 : RG-32, RG-33 et notifications réelles, de bout en bout (test différé d'US-024). */
final class PositionsTest extends ApiTestCase
{
    use JeuEtablissements;

    private const array YAOUNDE = ['latitude' => 3.8667, 'longitude' => 11.5167];
    private const array DOUALA = ['latitude' => 4.05, 'longitude' => 9.7];

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PUBLIC');
    }

    /** CA : une position en attente n'est pas la position courante ; les agents du périmètre, et eux seuls, sont prévenus. */
    public function testPropositionDUnEtablissementPuisValidation(): void
    {
        $agent = $this->agir(Role::Agent, 'DESG/PUBLIC');
        $responsable = $this->agir(Role::Responsable, 'DESG');
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->agir(Role::Agent, 'DESTP');
        $this->agir(Role::Consultation, 'DESG');

        $auteur = $this->agirPourEtablissement($this->fiche);
        $this->proposer(self::YAOUNDE);
        self::assertResponseIsSuccessful();
        self::assertNull($this->lu('position'));
        self::assertSame(['EN_ATTENTE'], $this->colonne('positions', 'statut'));
        self::assertSame(['ETABLISSEMENT'], $this->colonne('positions', 'source'));
        self::assertSame([$agent->getId(), $responsable->getId()], $this->prevenus('GPS_A_VALIDER'));

        $this->agir(Role::Agent, 'DESG/PUBLIC');
        $this->client->request('GET', '/api/notifications');
        self::assertStringContainsString("Une position GPS est à valider pour l'établissement Lycée de Test.", $this->texte());
        self::assertStringContainsString('/etablissements/'.$this->fiche->getId(), $this->texte());

        $this->traiter('validation');
        self::assertResponseIsSuccessful();
        self::assertSame(self::YAOUNDE, $this->lu('position'));
        self::assertSame(['VALIDEE'], $this->colonne('positions', 'statut'));
        self::assertSame([$auteur->getId()], $this->prevenus('GPS_VALIDEE'));

        // Traitée par quelqu'un d'autre entre-temps.
        $this->traiter('rejet', ['motif' => 'Trop tard']);
        self::assertResponseStatusCodeSame(409);
    }

    /** CA : rejet avec motif ; la position courante ne change pas. */
    public function testRejet(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->proposer([...self::DOUALA, 'valider' => true]);
        $auteur = $this->agirPourEtablissement($this->fiche);
        $this->proposer(self::YAOUNDE);

        $this->agir(Role::Agent, 'DESG');
        $this->traiter('rejet', ['motif' => " \u{a0} "]);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->traiter('rejet', ['motif' => ' Position au milieu du fleuve ']);
        self::assertResponseIsSuccessful();
        self::assertSame(self::DOUALA, $this->lu('position'));
        self::assertSame(['REJETEE', 'VALIDEE'], $this->colonne('positions', 'statut'));
        self::assertSame(['Position au milieu du fleuve', null], $this->colonne('positions', 'motif_rejet'));
        self::assertSame([$auteur->getId()], $this->prevenus('GPS_REJETEE'));
        // Le courriel reprend ces paramètres : le motif n'y est pas.
        self::assertStringNotContainsString('fleuve', (string) json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT parametres FROM notification')));
    }

    /** RG-32 : un agent habilité saisit et valide en une fois, sans prévenir personne. */
    public function testSaisieValideeParUnAgent(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->proposer([...self::YAOUNDE, 'valider' => true]);
        self::assertSame(self::YAOUNDE, $this->lu('position'));
        self::assertSame(['AGENT'], $this->colonne('positions', 'source'));
        $this->proposer([...self::YAOUNDE, 'valider' => true]);
        $this->proposer(self::YAOUNDE);
        $this->proposer([]);
        self::assertCount(1, $this->colonne('positions', 'id'), 'saisies sans changement');

        $this->proposer([...self::DOUALA, 'valider' => true]);
        self::assertSame(self::DOUALA, $this->lu('position'));
        self::assertSame(['VALIDEE', 'VALIDEE'], $this->colonne('positions', 'statut'));
        self::assertSame(0, $this->em()->getRepository(Notification::class)->count());
    }

    /** L'auteur d'une position qui la valide lui-même n'est pas prévenu. */
    public function testValiderSaPropreProposition(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $collegue = $this->agir(Role::Responsable, 'DESG');
        $this->agir(Role::Agent, 'DESG');
        $this->proposer(self::YAOUNDE);
        self::assertSame([$collegue->getId()], $this->prevenus('GPS_A_VALIDER'), 'ses collègues, pas lui');
        $this->traiter('validation');
        self::assertSame(self::YAOUNDE, $this->lu('position'));
        self::assertSame([], $this->prevenus('GPS_VALIDEE'));
    }

    /** Saisir en validant les coordonnées qui attendent déjà valide la proposition elle-même. */
    public function testValiderLesCoordonneesEnAttente(): void
    {
        $auteur = $this->agirPourEtablissement($this->fiche);
        $this->proposer(self::YAOUNDE);
        $this->agir(Role::Agent, 'DESG');
        $this->proposer([...self::YAOUNDE, 'valider' => true]);
        self::assertSame(self::YAOUNDE, $this->lu('position'));
        self::assertSame(['VALIDEE'], $this->colonne('positions', 'statut'));
        self::assertSame([$auteur->getId()], $this->prevenus('GPS_VALIDEE'));
    }

    /** Une nouvelle proposition remplace celle qui attend, sans nouvelle notification ; le journal garde l'ancienne. */
    public function testUneSeulePropositionEnAttente(): void
    {
        $agent = $this->agir(Role::Agent, 'DESG');
        $auteur = $this->agirPourEtablissement($this->fiche);
        $this->proposer(self::YAOUNDE);
        $ancienne = $this->colonne('positions', 'id')[0];
        $this->proposer(self::YAOUNDE);
        self::assertSame([$ancienne], $this->colonne('positions', 'id'), 'renvoyée sans changement');
        $this->proposer(self::DOUALA);
        self::assertSame([4.05], $this->colonne('positions', 'latitude'));
        self::assertNotSame([$ancienne], $this->colonne('positions', 'id'));
        self::assertEquals(1, $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM journal_audit WHERE entite = 'position_gps' AND entite_id = ? AND action = 'SUPPRESSION'", [$ancienne]));
        self::assertSame([$agent->getId()], $this->prevenus('GPS_A_VALIDER'));

        // Une fois celle-ci traitée, la suivante est annoncée.
        $this->agir(Role::Agent, 'DESG');
        $this->traiter('rejet', ['motif' => 'Imprécise']);
        $this->client->getCookieJar()->clear();
        $this->connecter($auteur->getEmail());
        $this->proposer(self::YAOUNDE);
        self::assertResponseIsSuccessful();
        self::assertSame([$agent->getId(), $agent->getId()], $this->prevenus('GPS_A_VALIDER'));
    }

    /**
     * RG-33.
     *
     * @param array<string, float|null> $saisie
     * @param array<string, string>     $refus
     */
    #[TestWith([['latitude' => 1.59, 'longitude' => 11.5], ['latitude' => 'gps.hors_emprise']])]
    #[TestWith([['latitude' => 13.11, 'longitude' => 16.31], ['latitude' => 'gps.hors_emprise', 'longitude' => 'gps.hors_emprise']])]
    #[TestWith([['latitude' => 3.8, 'longitude' => 8.39], ['longitude' => 'gps.hors_emprise']])]
    #[TestWith([['latitude' => 3.8], ['longitude' => 'referentiel.requis']])]
    public function testRefusDeSaisie(array $saisie, array $refus): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->proposer($saisie);
        $this->verifierRefus($refus);
        self::assertSame(0, $this->em()->getRepository(PositionGps::class)->count());
    }

    /** Les limites de l'emprise sont permises. */
    public function testLimitesDeLEmprise(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->proposer(['latitude' => 1.6, 'longitude' => 16.3]);
        self::assertResponseIsSuccessful();
    }

    #[TestWith([Role::Agent, 'DESG/PUBLIC', 200, 200])]
    #[TestWith([Role::Responsable, 'DESG', 200, 200])]
    #[TestWith([Role::Consultation, 'DESG', 403, 403])]
    #[TestWith([Role::Directeur, '*', 403, 403])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404, 404])]
    public function testAcces(Role $role, string $perimetre, int $proposer, int $valider): void
    {
        $this->agirPourEtablissement($this->fiche);
        $this->proposer(self::YAOUNDE);

        $this->agir($role, $perimetre);
        $this->traiter('validation');
        self::assertResponseStatusCodeSame($valider);
        $this->traiter('rejet', ['motif' => 'Essai']);
        self::assertResponseStatusCodeSame(200 === $valider ? 409 : $valider);
        $this->proposer(self::DOUALA);
        self::assertResponseStatusCodeSame($proposer);
    }

    /** RG-32 : un établissement propose pour lui seul, sans jamais valider. */
    public function testUnEtablissementNeValidePas(): void
    {
        $autre = $this->creerFiche('GENERAL/PUBLIC', 'Autre lycée');
        $this->agirPourEtablissement($this->fiche);
        $this->proposer([...self::YAOUNDE, 'valider' => true]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em()->getRepository(PositionGps::class)->count());

        $this->proposer(self::YAOUNDE);
        self::assertTrue($this->lu('droits.position'));
        self::assertFalse($this->lu('droits.position_valider'));
        $this->traiter('validation');
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('PUT', self::ADRESSE.'/'.$autre->getId().'/position', self::DOUALA);
        self::assertResponseStatusCodeSame(404);
    }

    /** L'historique est réservé à ceux qui proposent ou valident ; la position d'une autre fiche reste introuvable. */
    public function testLecture(): void
    {
        $autre = $this->creerFiche('GENERAL/PUBLIC', 'Autre lycée');
        $this->agir(Role::Agent, 'DESG');
        $this->proposer([...self::YAOUNDE, 'valider' => true]);
        $this->proposer(self::DOUALA);
        $this->agir(Role::Consultation, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertSame(self::YAOUNDE, $this->lu('position'));
        self::assertNull($this->lu('positions'));

        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', self::ADRESSE.'/'.$autre->getId().'/positions/'.$this->derniere().'/validation', []);
        self::assertResponseStatusCodeSame(404);
    }

    public function testReglagesDeLaCarte(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $this->client->request('GET', '/api/carte');
        self::assertResponseIsSuccessful();
        self::assertSame([1.6, 13.1], $this->lu('emprise.latitude'));
        self::assertStringContainsString('{z}', (string) json_encode($this->lu('tuiles')));
    }

    /** @param array<string, float|bool|null> $saisie */
    private function proposer(array $saisie): void
    {
        $this->envoyer('PUT', self::ADRESSE.'/'.$this->fiche->getId().'/position', $saisie);
    }

    /** @param array<string, string> $saisie */
    private function traiter(string $action, array $saisie = []): void
    {
        $this->envoyer('POST', self::ADRESSE.'/'.$this->fiche->getId().'/positions/'.$this->derniere()."/$action", $saisie);
    }

    private function derniere(): int
    {
        return (int) $this->em()->getRepository(PositionGps::class)->findOneBy([], ['id' => 'DESC'])?->getId();
    }

    private function texte(): string
    {
        return (string) json_encode($this->corps(), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /** @return list<int|null> comptes prévenus par ce type de notification */
    private function prevenus(string $type): array
    {
        return array_map(
            static fn (Notification $n): ?int => $n->getDestinataire()->getId(),
            $this->em()->getRepository(Notification::class)->findBy(['type' => $type], ['destinataire' => 'ASC']),
        );
    }
}
