<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Notification\Entity\Notification;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-044 : validation, renvoi et rejet par un validateur du périmètre. */
final class ValidationDossierTest extends ApiTestCase
{
    use JeuMatricules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
        // Sans périmètre : il ne valide rien ici, et ne doit recevoir aucun avis.
        $this->delimiter($this->validateur);
    }

    /** CA : transitions journalisées ; l'agent et les autres validateurs sont prévenus, pas l'auteur. */
    public function testDuDepotALaValidation(): void
    {
        [$fiche, $agent, $autre] = $this->soumettre();
        $validateur = $this->agir(Role::Responsable, 'DESG');
        self::assertSame([$autre->getId(), $validateur->getId()], $this->prevenus('DOSSIER_A_VALIDER'));

        $this->client->request('GET', $this->adresse($fiche));
        self::assertSame([['valider', 'renvoyer', 'rejeter'], false, 2026], [$this->lu('dossier.actions'), $this->lu('dossier.validation_par_un_autre'), $this->lu('dossier.annee_ouverture')]);
        $this->envoyer('POST', $this->adresse($fiche, 'validation'), ['annee' => 1999]);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['VALIDE', '2FA1GSFJP14526099', 'Essai', []], [$this->lu('statut_dossier'), $this->lu('matricule'), $this->lu('dossier.valide_par'), $this->lu('dossier.actions')]);

        self::assertSame([[$agent->getId()], [$autre->getId()]], [$this->prevenus('DOSSIER_VALIDE'), $this->prevenus('DOSSIER_TRAITE')]);
        self::assertMatchesRegularExpression('/A_VALIDER.* puis .*VALIDE/s', $this->journal());

        // Une seconde validation, depuis un autre poste, est refusée (E04).
        $this->envoyer('POST', $this->adresse($fiche, 'validation'));
        self::assertSame([409, 'matricule.deja_genere'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    public function testRenvoiAvecCommentairePuisNouvelleSoumission(): void
    {
        [$fiche, $agent, $autre] = $this->soumettre();
        $this->agir(Role::Responsable, 'DESG');
        $this->envoyer('POST', $this->adresse($fiche, 'renvoi'), ['motif' => ' ']);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->envoyer('POST', $this->adresse($fiche, 'renvoi'), ['motif' => ' Corrigez la date ']);
        self::assertSame(['INCOMPLET', 'Corrigez la date', null], [$this->lu('statut_dossier'), $this->lu('dossier.commentaire'), $this->lu('matricule')]);
        self::assertSame([[$agent->getId()], [$autre->getId()]], [$this->prevenus('DOSSIER_RENVOYE'), $this->prevenus('DOSSIER_TRAITE')]);
        self::assertMatchesRegularExpression('/A_VALIDER.* puis .*INCOMPLET/s', $this->journal());

        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse($fiche, 'soumission'));
        self::assertSame(['A_VALIDER', null], [$this->lu('statut_dossier'), $this->lu('dossier.commentaire')]);
    }

    public function testRejetAvecMotifPuisReouverture(): void
    {
        [$fiche, $agent] = $this->soumettre();
        $this->agir(Role::Responsable, 'DESG');
        $this->envoyer('POST', $this->adresse($fiche, 'rejet'));
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->envoyer('POST', $this->adresse($fiche, 'rejet'), ['motif' => 'Arrêté non conforme']);
        self::assertSame(['REJETE', 'Arrêté non conforme'], [$this->lu('statut_dossier'), $this->lu('dossier.motif_rejet')]);
        self::assertSame([$agent->getId()], $this->prevenus('DOSSIER_REJETE'));
        self::assertMatchesRegularExpression('/A_VALIDER.* puis .*REJETE/s', $this->journal());
        $this->envoyer('POST', $this->adresse($fiche, 'renvoi'), ['motif' => 'Trop tard']);
        self::assertSame([409, 'dossier.etat_incompatible'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** Un validateur qui a soumis reçoit l'avis de rejet, pas en plus celui des autres validateurs. */
    public function testUnSeulAvisParPersonne(): void
    {
        $fiche = $this->aValider();
        $responsable = $this->agir(Role::Responsable, 'DESG');
        $autre = $this->agir(Role::Responsable, 'DESG/PUBLIC');
        $this->em()->getConnection()->executeStatement('UPDATE dossier_immatriculation SET soumis_par_id = ?', [$responsable->getId()]);
        $this->em()->clear();
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyer('POST', $this->adresse($fiche, 'rejet'), ['motif' => 'Arrêté non conforme']);
        self::assertResponseIsSuccessful();
        self::assertSame([[$responsable->getId()], [$autre->getId()]], [$this->prevenus('DOSSIER_REJETE'), $this->prevenus('DOSSIER_TRAITE')]);
    }

    /** US-043 par l'API : le bouton n'est pas proposé, l'adresse refuse ; renvoyer reste possible. */
    public function testLeSoumissionnaireNeValidePas(): void
    {
        $fiche = $this->aValider();
        $responsable = $this->agir(Role::Responsable, 'DESG');
        $this->em()->getConnection()->executeStatement('UPDATE dossier_immatriculation SET soumis_par_id = ?', [$responsable->getId()]);
        $this->em()->clear();
        $this->client->request('GET', $this->adresse($fiche));
        self::assertSame([['renvoyer', 'rejeter'], true], [$this->lu('dossier.actions'), $this->lu('dossier.validation_par_un_autre')]);
        $this->envoyer('POST', $this->adresse($fiche, 'validation'));
        self::assertSame([403, 'dossier.validation_par_un_autre'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Directeur, 'DESG', 200])]
    #[TestWith([Role::Agent, 'DESG', 403])]
    #[TestWith([Role::Consultation, '*', 403])]
    #[TestWith([Role::Responsable, 'DESG/PRIVE', 404])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    public function testAcces(Role $role, string $perimetre, int $attendu): void
    {
        $fiche = $this->aValider();
        $this->agir($role, $perimetre);
        // Les refus d'abord : la validation change l'état.
        foreach (200 === $attendu ? ['validation'] : ['renvoi', 'rejet', 'validation'] as $action) {
            $this->envoyer('POST', $this->adresse($fiche, $action), ['motif' => 'Essai']);
            self::assertResponseStatusCodeSame($attendu, $action);
        }
        self::assertEquals(200 === $attendu ? 4526 : 4525, $this->em()->getConnection()->fetchOne('SELECT derniere_valeur FROM sequence_matricule'));
    }

    /**
     * CA : seules les personnes du périmètre voient les dossiers à valider.
     *
     * @param list<string> $attendus
     */
    #[TestWith([Role::Responsable, 'DESG', ['Général']])]
    #[TestWith([Role::Directeur, '*', []])]
    #[TestWith([Role::Responsable, 'DESTP', []])]
    #[TestWith([Role::Agent, 'DESG', []])]
    #[TestWith([Role::SuperAdmin, '', ['Général']])]
    public function testListeDesDossiersAValider(Role $role, string $perimetre, array $attendus): void
    {
        $this->aValider('Général');
        $this->creerFicheComplete(nom: 'Brouillon');
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        $this->envoyer('POST', self::ADRESSE.'/recherche', ['a_valider' => true]);
        self::assertSame($attendus, $this->colonne('lignes', 'nom'));
    }

    public function testFiltreParStatutDuDossier(): void
    {
        $this->aValider('Général');
        $this->creerFicheComplete(nom: 'Brouillon');
        $this->agir(Role::Agent, 'DESG');
        foreach (StatutDossier::cases() as $statut) {
            $this->envoyer('POST', self::ADRESSE.'/recherche', ['filtre' => ['champ' => 'STATUT_DOSSIER', 'operateur' => 'parmi', 'valeur' => [$statut->value]]]);
            $attendus = match ($statut) {
                StatutDossier::AValider => ['Général'],
                StatutDossier::Brouillon => ['Brouillon'],
                default => [],
            };
            self::assertSame($attendus, $this->colonne('lignes', 'nom'), $statut->value);
        }
    }

    /** @return array{Etablissement, Utilisateur, Utilisateur} fiche soumise, agent, et un validateur qui n'agira pas */
    private function soumettre(): array
    {
        $fiche = $this->creerFicheComplete();
        $this->em()->getConnection()->executeStatement('UPDATE sequence_matricule SET initialisee = 1, derniere_valeur = 4525');
        $autre = $this->agir(Role::Directeur, 'DESG');
        $this->agir(Role::Responsable, 'DESG');
        $this->agir(Role::Directeur, 'DESTP'); // Hors du périmètre : jamais prévenu.
        $agent = $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse($fiche, 'soumission'));
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());

        return [$fiche, $agent, $autre];
    }

    private function adresse(Etablissement $fiche, ?string $action = null): string
    {
        return self::ADRESSE.'/'.$fiche->getId().(null === $action ? '' : "/dossier/$action");
    }

    private function journal(): string
    {
        $ligne = $this->em()->getConnection()->fetchOne("SELECT CONCAT(avant, ' puis ', apres) FROM journal_audit WHERE entite = 'dossier_immatriculation' ORDER BY id DESC LIMIT 1");

        return \is_string($ligne) ? $ligne : self::fail();
    }

    /** @return list<int|null> */
    private function prevenus(string $type): array
    {
        return array_map(static fn (Notification $n): ?int => $n->getDestinataire()->getId(), $this->em()->getRepository(Notification::class)->findBy(['type' => $type], ['destinataire' => 'ASC']));
    }
}
