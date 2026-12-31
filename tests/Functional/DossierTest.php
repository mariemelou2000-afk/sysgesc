<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\StatutDossier;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-040 : états, transitions et contrôles du dossier (docs/07 §2, RG-01 à RG-03, RG-84). */
final class DossierTest extends ApiTestCase
{
    use JeuEtablissements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /** CA : un dossier incomplet s'enregistre sans validation ; la fiche recopie le statut du dossier. */
    public function testDossierIncompletMisEnAttentePuisRepris(): void
    {
        $fiche = $this->creerFiche();
        $this->agir(Role::Agent, 'DESG');
        $this->passer($fiche, 'attente', ['commentaire' => ' Diplôme attendu ']);
        self::assertResponseIsSuccessful();
        self::assertSame(['INCOMPLET', 'INCOMPLET', 'Diplôme attendu', ['reprendre', 'soumettre']], [$this->lu('statut_dossier'), $this->lu('dossier.statut'), $this->lu('dossier.commentaire'), $this->lu('dossier.actions')]);
        self::assertSame(['INCOMPLET', 'INCOMPLET'], $this->statutsEnBase($fiche));

        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/contacts', ['telephone' => '600000001']);
        self::assertResponseIsSuccessful('un dossier incomplet se complète');
        $this->passer($fiche, 'reprise');
        self::assertSame(['BROUILLON', 'BROUILLON'], $this->statutsEnBase($fiche));
    }

    /** CA : A_VALIDER exige RG-01 à RG-03, avec un message par champ. */
    public function testSoumissionRefuseeChampParChamp(): void
    {
        foreach (['ARRETE_CREATION', 'ARRETE_OUVERTURE'] as $code) {
            $this->element(TypePiece::class, $code)->obligatoireValidation = true;
        }
        $fiche = $this->creerFiche('GENERAL/PRIVE_LAIC');
        $this->agir(Role::Agent, 'DESG');
        $this->passer($fiche, 'soumission');
        $this->verifierRefus([
            'creation' => 'dossier.creation', 'ouverture' => 'dossier.ouverture', 'arrondissement' => 'dossier.arrondissement',
            'sous_systeme' => 'dossier.sous_systeme', 'cycle' => 'dossier.cycle', 'mode_fonctionnement' => 'dossier.mode_fonctionnement',
            'regime' => 'dossier.regime', 'fondateur' => 'dossier.fondateur',
            'pieces.arrete_creation' => 'dossier.piece', 'pieces.arrete_ouverture' => 'dossier.piece',
        ]);
        self::assertContains('Ajoutez la pièce : Arrêté de création.', $this->colonne('violations', 'message'));
        self::assertSame(['BROUILLON', 'BROUILLON'], $this->statutsEnBase($fiche));

        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertSame(['actes', 'actes', 'localisation', 'profil', 'profil', 'profil', 'profil', 'fondateur', 'pieces', 'pieces'], $this->colonne('dossier.manques', 'rubrique'));
        self::assertSame(['chefs', 'position'], $this->colonne('dossier.conseils', 'rubrique'), 'utiles, sans bloquer');
    }

    /** RG-35 : l'État crée ses établissements ; ni fondateur, ni diplôme, ni demande, même si ces pièces sont exigées. */
    public function testUnEtablissementPublicSeSoumetSansFondateur(): void
    {
        foreach (['DEMANDE_IMMATRICULATION', 'DIPLOME_FONDATEUR'] as $code) {
            $piece = $this->em()->getRepository(TypePiece::class)->findOneBy(['code' => $code]) ?? new TypePiece($code, $code, $code);
            $piece->obligatoireValidation = true;
            $this->em()->persist($piece);
        }
        $public = $this->creerFicheComplete();
        $prive = $this->creerFicheComplete('GENERAL/PRIVE_LAIC', 'Collège Complet');
        $this->em()->getConnection()->executeStatement('DELETE FROM fondateur');
        $this->em()->clear();
        $this->agir(Role::Agent, 'DESG');

        $this->client->request('GET', self::ADRESSE.'/'.$public->getId());
        self::assertSame([[], false, false], [$this->lu('dossier.manques'), $this->lu('fondateur_attendu'), \in_array('fondateur', (array) $this->lu('dossier.rubriques'), true)]);
        $this->passer($public, 'soumission');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame('A_VALIDER', $this->lu('statut_dossier'));

        $this->passer($prive, 'soumission');
        $this->verifierRefus(['fondateur' => 'dossier.fondateur', 'pieces.demande_immatriculation' => 'dossier.piece', 'pieces.diplome_fondateur' => 'dossier.piece']);
    }

    /** RG-44 et RG-41. */
    public function testBrancheEtNaturesExigeesSelonLeType(): void
    {
        $normal = $this->creerFicheComplete('NORMAL/PUBLIC/NORMAL_GENERAL');
        $technique = $this->creerFicheComplete('TECHNIQUE/PUBLIC');
        $this->forcer($normal, 'branche_id = NULL');
        $this->em()->getConnection()->executeStatement('DELETE FROM etablissement_nature');
        $this->em()->clear();
        $this->agir(Role::SuperAdmin);
        $this->passer($normal, 'soumission');
        $this->verifierRefus(['branche' => 'dossier.branche']);
        $this->passer($technique, 'soumission');
        $this->verifierRefus(['natures' => 'dossier.natures']);
    }

    /** Une fois soumise, la fiche ne change plus, sauf la validation de sa position. */
    public function testFicheVerrouilleeApresSoumission(): void
    {
        $fiche = $this->creerFicheComplete();
        $agent = $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/position', ['latitude' => 3.8667, 'longitude' => 11.5167]);
        self::assertResponseIsSuccessful();
        $this->passer($fiche, 'soumission');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['A_VALIDER', 'A_VALIDER'], $this->statutsEnBase($fiche));
        self::assertSame(['Essai', []], [$this->lu('dossier.soumis_par'), $this->lu('dossier.actions')]);
        foreach (['modifier', 'contacts', 'chefs', 'actes', 'position'] as $droit) {
            self::assertFalse($this->lu("droits.$droit"), $droit);
        }
        self::assertTrue($this->lu('droits.position_valider'));

        foreach (['contacts' => ['telephone' => '600000001'], 'localisation' => ['ville' => 'X'], 'actes' => [], 'chefs' => [], 'position' => ['latitude' => 4.05, 'longitude' => 9.7]] as $rubrique => $saisie) {
            $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId()."/$rubrique", $saisie);
            self::assertResponseStatusCodeSame(409, $rubrique);
            self::assertSame('dossier.verrouille', $this->lu('cle'), $rubrique);
        }
        $this->passer($fiche, 'soumission');
        self::assertResponseStatusCodeSame(409);
        self::assertSame('dossier.etat_incompatible', $this->lu('cle'));

        $position = $this->em()->getRepository(PositionGps::class)->findOneBy([]) ?? self::fail('Position absente.');
        $this->envoyer('POST', self::ADRESSE.'/'.$fiche->getId().'/positions/'.$position->getId().'/validation');
        self::assertResponseIsSuccessful();
        self::assertEquals($agent->getId(), $this->em()->getConnection()->fetchOne('SELECT soumis_par_id FROM dossier_immatriculation'));
    }

    public function testDossierRejeteRouvert(): void
    {
        $fiche = $this->creerFicheComplete();
        $fiche->getDossier()->setStatut(StatutDossier::Rejete);
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/contacts', ['telephone' => '600000001']);
        self::assertResponseStatusCodeSame(409);
        $this->passer($fiche, 'soumission');
        self::assertResponseStatusCodeSame(409);
        $this->passer($fiche, 'reouverture');
        self::assertSame('INCOMPLET', $this->lu('statut_dossier'));
        self::assertTrue($this->lu('droits.modifier'));
    }

    /** RG-90 : chaque transition est au journal. */
    public function testTransitionJournalisee(): void
    {
        $fiche = $this->creerFicheComplete();
        $this->agir(Role::Agent, 'DESG');
        $this->passer($fiche, 'soumission');
        $entree = $this->em()->getConnection()->fetchFirstColumn("SELECT CONCAT(avant, ' puis ', apres) FROM journal_audit WHERE entite = 'dossier_immatriculation' ORDER BY id DESC LIMIT 1");
        self::assertCount(1, $entree);
        self::assertIsString($entree[0]);
        self::assertMatchesRegularExpression('/BROUILLON.* puis .*A_VALIDER/s', $entree[0]);
    }

    /** L'écran d'un autre agent, ouvert avant la transition, ne l'annule pas. */
    public function testTransitionDepuisUnEcranDepasse(): void
    {
        $fiche = $this->creerFiche();
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        $lue = $this->lu('empreintes.dossier');
        self::assertIsString($lue);
        $this->passer($fiche, 'attente');
        $jeton = $this->session()['jeton_csrf'];
        self::assertIsString($jeton);
        $this->client->jsonRequest('POST', self::ADRESSE.'/'.$fiche->getId().'/dossier/reprise', [], ['HTTP_X_CSRF_TOKEN' => $jeton, 'HTTP_X_EMPREINTE' => $lue]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('etablissement.modifie_ailleurs', $this->lu('cle'));
    }

    #[TestWith([Role::Agent, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Responsable, 'DESG', 200])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    #[TestWith([Role::Agent, 'DESTP', 404])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Directeur, '*', 403])]
    public function testAcces(Role $role, string $perimetre, int $attendu): void
    {
        $fiche = $this->creerFicheComplete();
        $this->agir($role, $perimetre);
        $this->passer($fiche, 'attente');
        self::assertResponseStatusCodeSame($attendu);
        $this->passer($fiche, 'soumission');
        self::assertResponseStatusCodeSame($attendu);
    }

    public function testCompteEtablissementSansAccesAuDossier(): void
    {
        $fiche = $this->creerFicheComplete();
        $this->agirPourEtablissement($fiche);
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertNull($this->lu('dossier'));
        $this->passer($fiche, 'soumission');
        self::assertResponseStatusCodeSame(403);
    }

    /** @param array<string, mixed> $saisie */
    private function passer(Etablissement $fiche, string $action, array $saisie = []): void
    {
        $this->envoyer('POST', self::ADRESSE.'/'.$fiche->getId()."/dossier/$action", $saisie);
    }

    /** @return list<mixed> statut du dossier, puis son miroir */
    private function statutsEnBase(Etablissement $fiche): array
    {
        return $this->em()->getConnection()->fetchNumeric('SELECT d.statut, e.statut_dossier FROM dossier_immatriculation d JOIN etablissement e ON e.id = d.etablissement_id WHERE e.id = ?', [$fiche->getId()]) ?: self::fail('Dossier absent.');
    }
}
