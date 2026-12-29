<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Attestation\Entity\Attestation;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PositionGps;
use App\Extension\EtatEtablissement;
use App\Immatriculation\Entity\MatriculeHistorique;
use App\Notification\Entity\Notification;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Tests\ApiTestCase;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;

/** Matricule importé mal recopié, et ce qu'un réimport ne doit pas défaire (docs/12, 28/12/2026). */
final class CorrectionImportTest extends ApiTestCase
{
    use JeuTraitements;

    private const string FAUX = '2FA1GSFJPI4000099';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodesImport();
    }

    /** L'aperçu propose et compare ; la correction exige un motif, garde l'ancien et donne enfin le numéro. */
    public function testMatriculeNonConforme(): void
    {
        $admin = $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['matricule' => self::FAUX]));
        $adresse = $this->adresse(self::FAUX);
        $this->client->request('GET', $adresse);
        self::assertSame(['saisie', self::FAUX, null, self::MATRICULE, false, []], [$this->lu('mode'), $this->lu('matricule'), $this->lu('saisi'), $this->lu('suggestion'), $this->lu('conforme'), $this->lu('historique')]);
        self::assertSame(['bloc' => 'Cycles', 'valeur' => 'PI', 'reconnu' => false, 'fiche' => 'P1'], $this->lu('blocs.5'));

        $this->client->request('GET', "$adresse?saisie=".self::MATRICULE);
        self::assertSame([true, [], ['bloc' => "Numéro d'ordre", 'valeur' => '4000', 'reconnu' => true, 'fiche' => null]], [$this->lu('conforme'), $this->lu('avertissements'), $this->lu('blocs.6')]);

        $this->envoyer('POST', "$adresse/saisie", ['matricule' => self::MATRICULE, 'motif' => ' ']);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->envoyer('POST', "$adresse/saisie", ['matricule' => ' '.self::MATRICULE.' ', 'motif' => 'I recopié 1']);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        $e = $this->fiche();
        self::assertSame([4000, 1999, true, true], [$e->getNumeroOrdre(), $e->getAnneeOuvertureMatricule(), $e->estMatriculeConforme(), $e->estMatriculeImporte()]);
        self::assertSame('PREMIER_CYCLE', \is_array($e->getMatriculeInstantane()['cycles'] ?? null) ? $e->getMatriculeInstantane()['cycles']['code'] : null);
        $this->client->request('GET', $adresse);
        self::assertSame([[self::FAUX], ['I recopié 1'], [$admin->getEmail()]], [$this->colonne('historique', 'ancien'), $this->colonne('historique', 'motif'), $this->colonne('historique', 'auteur')]);
        // La séquence n'est pas initialisée : son responsable est prévenu de la nouvelle valeur.
        self::assertGreaterThan(0, $this->em()->getRepository(Notification::class)->count(['type' => 'SEQUENCE_IMPORT']));

        $this->envoyer('POST', "$adresse/saisie", ['matricule' => self::MATRICULE, 'motif' => 'Encore']);
        self::assertSame([409, 'matricule.inchange'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** Un numéro aberrant se corrige avant de fixer la séquence. */
    public function testMatriculeConformeAuNumeroFaux(): void
    {
        $this->agir(Role::SuperAdmin);
        $lignes = [self::ligne(), self::ligne(['matricule' => '2FA1GSFJP19999099', 'nom' => 'Aberrant'])];
        $adresse = $this->simuler(...$lignes);
        self::assertStringContainsString('9999 (2FA1GSFJP19999099)', implode('', array_filter((array) $this->lu('avertissements'), is_string(...))), 'dès la simulation');
        $this->lancer($adresse, 'execution');

        $this->client->request('GET', '/api/admin/sequence');
        self::assertSame([9999, [9999], [9999, 4000]], [$this->lu('proposition.valeur'), $this->lu('proposition.isoles'), $this->colonne('proposition.plus_grands', 'numero')]);
        $this->envoyer('PUT', '/api/admin/sequence/import', ['valeur' => 9999, 'confirmation' => true]);
        $this->verifierRefus(['numeros_verifies' => 'sequence.numeros_a_verifier']);

        $this->envoyer('POST', $this->adresse('2FA1GSFJP19999099').'/saisie', ['matricule' => '2FA1GSFJP14199099', 'motif' => 'Numéro mal lu']);
        self::assertResponseIsSuccessful();
        self::assertSame(4199, $this->fiche('2FA1GSFJP14199099')->getNumeroOrdre());
        $this->envoyer('PUT', '/api/admin/sequence/import', ['valeur' => 4199, 'confirmation' => true]);
        self::assertResponseIsSuccessful();
    }

    public function testNumeroOuMatriculeDejaPris(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(), self::ligne(['matricule' => self::FAUX, 'nom' => 'Second']));
        $adresse = $this->adresse(self::FAUX);
        $this->envoyer('POST', "$adresse/saisie", ['matricule' => self::MATRICULE, 'motif' => 'Essai']);
        $this->verifierRefus(['matricule' => 'matricule.deja_utilise']);
        self::assertSame(0, $this->em()->getRepository(MatriculeHistorique::class)->count());

        $this->client->request('GET', "$adresse?saisie=2FA1GSFJP14000188");
        self::assertStringContainsString('4000 appartient déjà', implode('', array_filter((array) $this->lu('avertissements'), is_string(...))));
        $this->envoyer('POST', "$adresse/saisie", ['matricule' => '2FA1GSFJP14000188', 'motif' => 'Essai']);
        self::assertResponseIsSuccessful();
        self::assertSame([null, true], [$this->fiche('2FA1GSFJP14000188')->getNumeroOrdre(), $this->fiche('2FA1GSFJP14000188')->estMatriculeConforme()]);
    }

    /** RG-10 : un matricule généré ici ne se ressaisit jamais ; un importé ne se recalcule pas d'après la fiche. */
    public function testChaqueMatriculeASonCircuit(): void
    {
        $genere = $this->immatriculer();
        $this->agir(Role::SuperAdmin);
        $this->envoyer('POST', self::ADRESSE.'/'.$genere->getId().'/matricule/saisie', ['matricule' => self::MATRICULE, 'motif' => 'Essai']);
        self::assertSame([409, 'matricule.non_importe'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->importer(self::ligne());
        $this->envoyer('POST', $this->adresse(), ['matricule' => 'X', 'motif' => 'Essai', 'blocs' => ['cycles']]);
        self::assertSame([409, 'matricule.a_ressaisir'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** La base n'accepte que ce que la dernière ligne d'historique annonce, et le numéro d'un matricule généré ne bouge pas. */
    public function testLaBaseProtege(): void
    {
        $this->immatriculer();
        $admin = $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['nom' => 'Importé']));
        $base = $this->em()->getConnection();
        foreach (['numero_ordre = 4001', 'numero_ordre = NULL', 'matricule_conforme = 0', "matricule = '2FA1GSFJP14001099', numero_ordre = 4001"] as $sql) {
            $this->refuseEnBase("$sql WHERE matricule = '".self::MATRICULE."'");
        }
        foreach ([['2FA1GSFJP14526126', '2FA1GSFJP14527126'], [self::MATRICULE, '2FA1GSFJP14001099']] as [$ancien, $nouveau]) {
            $base->executeStatement('INSERT INTO matricule_historique (etablissement_id, ancien_matricule, nouveau_matricule, motif, cree_par_id, cree_le) SELECT id, matricule, ?, ?, ?, NOW() FROM etablissement WHERE matricule = ?', [$nouveau, 'Essai', $admin->getId(), $ancien]);
        }
        $this->refuseEnBase("matricule = '2FA1GSFJP14527126', numero_ordre = 4527 WHERE matricule = '2FA1GSFJP14526126'");
        $this->refuseEnBase("matricule = '2FA1GSFJP14002099', numero_ordre = 4002 WHERE matricule = '".self::MATRICULE."'");
        self::assertSame(1, (int) $base->executeStatement("UPDATE etablissement SET matricule = '2FA1GSFJP14001099', numero_ordre = 4001 WHERE matricule = '".self::MATRICULE."'"));
        $this->refuseEnBase("numero_ordre = 4003 WHERE matricule = '2FA1GSFJP14001099'");
    }

    #[TestWith([Role::Directeur, 'DESG', 403])]
    #[TestWith([Role::Agent, 'DESG', 403])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    public function testReserveeAuSuperAdministrateur(Role $role, string $perimetre, int $statut): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['matricule' => self::FAUX]));
        $adresse = $this->adresse(self::FAUX);
        $this->agir($role, $perimetre);
        $this->envoyer('POST', "$adresse/saisie", ['matricule' => self::MATRICULE, 'motif' => 'Essai']);
        self::assertResponseStatusCodeSame($statut);
        self::assertSame(self::FAUX, $this->fiche(self::FAUX)->getMatricule());
    }

    /** RG-60 : l'ancien fichier ne recrée pas la fiche corrigée ; un autre établissement peut pourtant porter ce matricule. */
    public function testReimportDeLAncienFichier(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne());
        $this->envoyer('POST', $this->adresse().'/saisie', ['matricule' => '2FB1GSFJP14001099', 'motif' => 'Erreur']);
        self::assertResponseIsSuccessful();
        $adresse = $this->importer(self::ligne());
        self::assertSame([1, null], [$this->compteurs()['IGNOREE'], $this->compteurs()['CREEE'] ?? null]);
        self::assertStringContainsString('porte maintenant 2FB1GSFJP14001099', self::textes($this->lignes($adresse)[0]['avertissements']));
        self::assertSame(1, $this->em()->getRepository(Etablissement::class)->count());

        $adresse = $this->simuler(self::ligne(['nom' => 'Le vrai']));
        $this->envoyer('PUT', "$adresse/lignes/1", ['creer' => true]);
        self::assertResponseStatusCodeSame(204);
        $this->lancer($adresse, 'execution');
        self::assertSame(['Le vrai', 4000], [$this->fiche()->getNom(), $this->fiche()->getNumeroOrdre()]);

        // Hors du périmètre, le nouveau matricule n'est pas révélé.
        $this->envoyer('POST', $this->adresse().'/saisie', ['matricule' => '2FA1GSFJP14002099', 'motif' => 'Erreur']);
        $this->agir(Role::Directeur, 'DESTP');
        $adresse = $this->simuler(self::ligne(['type_enseignement' => 'Technique', 'natures_techniques' => 'Commercial']));
        self::assertSame("Cet établissement n'est pas dans votre périmètre.", self::textes($this->lignes($adresse)[0]['erreurs']));
    }

    /** RG-15 : le RN ne change plus après une attestation ; avant, oui. */
    public function testRnApresAttestation(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['numero_rn' => '4000', 'date_rn' => '10/10/1999']));
        $this->importer(self::ligne(['numero_rn' => '4001', 'date_rn' => '10/10/1999']));
        self::assertSame('4001', $this->fiche()->getNumeroRn());
        $this->envoyer('POST', self::ADRESSE.'/'.$this->fiche()->getId().'/attestations', ['numero' => 'N° 1', 'ville' => 'Yaoundé']);
        self::assertSame(1, $this->em()->getRepository(Attestation::class)->count());

        $adresse = $this->importer(self::ligne(['numero_rn' => '9999', 'date_rn' => '11/11/2001', 'ville' => 'Obala']));
        self::assertStringContainsString('Une attestation existe déjà', self::textes($this->lignes($adresse)[0]['avertissements']));
        self::assertSame(['4001', '1999-10-10', 'Obala'], [$this->fiche()->getNumeroRn(), $this->fiche()->getDateRn()?->format('Y-m-d'), $this->fiche()->ville]);
        $this->importer(self::ligne(['numero_rn' => '4001', 'date_rn' => '10/10/1999', 'ville' => 'Obala']));
        self::assertSame(['IGNOREE' => 1], array_diff_key($this->compteurs(), ['SANS_CONTACT' => 0, 'SANS_CHEF' => 0]));
    }

    /** Une position identique déjà proposée est validée, pas doublée. */
    public function testPositionDejaEnAttente(): void
    {
        $this->agir(Role::SuperAdmin);
        $ligne = self::ligne(['latitude' => '3.866', 'longitude' => '11.516']);
        $this->importer($ligne);
        $base = $this->em()->getConnection();
        $base->executeStatement("UPDATE position_gps SET statut = 'EN_ATTENTE', valide_par_id = NULL, valide_le = NULL");
        $base->executeStatement('UPDATE etablissement SET latitude_courante = NULL, longitude_courante = NULL');
        $this->importer($ligne);
        self::assertSame([1, ['latitude' => 3.866, 'longitude' => 11.516]], [$this->em()->getRepository(PositionGps::class)->count(['statut' => 'VALIDEE']), $this->fiche()->getPosition()]);
        self::assertSame(1, $this->em()->getRepository(PositionGps::class)->count());
    }

    private function adresse(string $matricule = self::MATRICULE): string
    {
        return self::ADRESSE.'/'.$this->fiche($matricule)->getId().'/matricule';
    }

    private function refuseEnBase(string $sql): void
    {
        try {
            $this->em()->getConnection()->executeStatement("UPDATE etablissement SET $sql");
            self::fail("Accepté : $sql");
        } catch (DriverException $refus) {
            self::assertStringContainsString('immuable', $refus->getMessage());
        }
    }

    /** US-070 : un fichier antérieur à une extension appliquée ne l'annule pas. */
    public function testUnReimportNAnnulePasUneExtension(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne());
        $fiche = $this->fiche();
        $deux = new Cycle('DEUX_CYCLES', 'Deux cycles', 'Both cycles', '11');
        $this->em()->persist($deux);
        $acte = new Acte($fiche, $this->element(TypeActe::class, 'EXTENSION'), $this->element(TypeExtension::class, 'NOUVEAU_CYCLE'), $fiche->getDirectionCourante(), 'E1', new \DateTimeImmutable('2010-01-01'), null, null);
        $avant = EtatEtablissement::figer($fiche);
        $fiche->cycle = $deux;
        $acte->appliquer($this->creerUtilisateur(), new \DateTimeImmutable(), $avant, EtatEtablissement::figer($fiche));
        $this->em()->persist($acte);
        $this->em()->flush();

        $adresse = $this->importer(self::ligne(['nom' => 'Lycée Renommé']));
        self::assertStringContainsString('Une extension appliquée', self::textes($this->lignes($adresse)[0]['avertissements']));
        self::assertSame(['Lycée Renommé', 'DEUX_CYCLES'], [$this->fiche()->getNom(), $this->fiche()->cycle?->getCode()]);
    }

    /** US-071 : ni le type, ni les natures d'un passage au polyvalent. */
    public function testUnReimportNAnnulePasUnPassageAuPolyvalent(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne());
        $fiche = $this->fiche();
        $passage = new TypeExtension('PASSAGE', 'Passage', 'Transfer', EffetExtension::PassagePolyvalent);
        $this->em()->persist($passage);
        $acte = new Acte($fiche, $this->element(TypeActe::class, 'EXTENSION'), $passage, $fiche->getDirectionCourante(), 'E1', new \DateTimeImmutable('2010-01-01'), null, null);
        $avant = EtatEtablissement::figer($fiche);
        $fiche->passerAuPolyvalent($this->element(TypeEnseignement::class, 'POLYVALENT'), $this->element(NatureTechnique::class, 'INDUSTRIEL'));
        $acte->appliquer($this->creerUtilisateur(), new \DateTimeImmutable(), $avant, EtatEtablissement::figer($fiche));
        $this->em()->persist($acte);
        $this->em()->flush();

        $adresse = $this->importer(self::ligne(['nom' => 'Lycée Renommé', 'type_enseignement' => 'Technique', 'natures_techniques' => 'Commercial']));
        self::assertSame(2, substr_count(self::textes($this->lignes($adresse)[0]['avertissements']), 'Une extension appliquée'));
        $fiche = $this->fiche();
        self::assertSame(['Lycée Renommé', 'POLYVALENT', ['INDUSTRIEL']], [$fiche->getNom(), $fiche->getTypeEnseignement()->getCode(), array_map(static fn (NatureTechnique $n): string => $n->getCode(), $fiche->getNatures())]);
    }
}
