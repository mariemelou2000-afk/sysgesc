<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\PieceJointe;
use App\Extension\Entity\TransfertDirection;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Tests\ApiTestCase;
use App\Tests\JeuExtensions;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;

/** US-071 : passage au polyvalent, saisi puis appliqué par la DESTP (RG-45, docs/03 exception B). */
final class PassagePolyvalentTest extends ApiTestCase
{
    use JeuExtensions;

    private const string MATRICULE = '2FA1GSFJP14526126';
    private const string EXTENSIONS = '/api/extensions-techniques';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerExtensions();
    }

    /** CA : rien ne change avant l'application ; ensuite la DESTP modifie, la DESG lit, et le matricule reste le même. */
    public function testParcoursComplet(): void
    {
        $fiche = $this->immatriculer();
        $desg = $this->agir(Role::Directeur, 'DESG');
        $responsable = $this->agir(Role::Responsable, 'DESTP/PUBLIC');
        $agent = $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        self::assertSame([
            'nom' => 'Lycée Complet', 'matricule' => self::MATRICULE, 'type' => 'Général', 'ordre' => 'Public', 'secteur' => 'Public',
            'sous_systeme' => 'Francophone', 'arrondissement' => 'Yaoundé 1', 'statut' => 'Ouvert et fonctionnel',
        ], $this->lu('etablissement'), 'les champs de l’exception B, et eux seuls');
        self::assertSame([null, ['nom' => 'arrete.pdf', 'taille' => $this->lu('piece.taille')]], [$this->lu('obstacles'), $this->lu('piece')]);
        self::assertSame([1, 1, 0], [$this->avis('EXTENSION_TECHNIQUE_SAISIE', $desg), $this->avis('EXTENSION_TECHNIQUE_A_APPLIQUER', $responsable), $this->avis('EXTENSION_TECHNIQUE_A_APPLIQUER', $desg)]);

        // Avant : la DESTP ne lit ni ne modifie la fiche, ni ses pièces.
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $piece = $this->em()->getRepository(Acte::class)->find($acte)?->getPieceJointe()?->getId();
        foreach ([$responsable, $agent] as $compte) {
            $this->connecterComme($compte);
            foreach ([['GET', ''], ['PUT', '/identite'], ['PUT', '/actes'], ['GET', "/pieces/$piece/fichier"], ['POST', "/actes/$acte/application"]] as [$methode, $suite]) {
                $this->envoyer($methode, $adresse.$suite, ['nom' => 'Autre nom']);
                self::assertResponseStatusCodeSame(404, "$methode $suite");
            }
        }
        // … et la DESG garde tout, en voyant l'acte en attente.
        $this->connecterComme($desg);
        $this->client->request('GET', $adresse);
        self::assertSame(['GENERAL', 'DESG', true, []], [$this->lu('type_enseignement.code'), $this->lu('direction.code'), $this->lu('droits.modifier'), $this->lu('applications')]);
        self::assertSame([true, true, false, 'DESTP', ['INDUSTRIEL']], [$this->passage('a_appliquer'), $this->passage('passage'), $this->passage('applique'), $this->passage('direction_saisie.code'), array_column((array) $this->passage('cible.natures'), 'code')]);

        $this->connecterComme($responsable);
        $this->client->request('GET', self::EXTENSIONS);
        self::assertSame([[]], $this->colonne('extensions', 'obstacles'));
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame($fiche->getId(), $this->lu('etablissement'));

        $this->client->request('GET', $adresse);
        self::assertSame(['POLYVALENT', 'DESTP', self::MATRICULE, true], [$this->lu('type_enseignement.code'), $this->lu('direction.code'), $this->lu('matricule'), $this->lu('droits.modifier')]);
        self::assertSame(['INDUSTRIEL'], $this->colonne('natures'));
        self::assertEqualsCanonicalizing(['type_enseignement', 'direction', 'natures'], array_column((array) $this->passage('changements'), 'champ'));
        $transfert = $this->em()->getRepository(TransfertDirection::class)->findOneBy(['etablissement' => $fiche->getId()]);
        self::assertSame(['DESG', 'DESTP', $agent->getId(), $acte], [$transfert?->getDeDirection()->getCode(), $transfert?->getVersDirection()->getCode(), $transfert?->getInitiePar()->getId(), $transfert?->getActe()->getId()]);
        self::assertSame([1, 1], [$this->avis('EXTENSION_TECHNIQUE_APPLIQUEE', $desg), $this->avis('EXTENSION_APPLIQUEE', $agent)]);
        $this->client->request('GET', self::EXTENSIONS);
        self::assertSame([], $this->lu('extensions'));

        // La DESG garde la lecture seule.
        $this->connecterComme($desg);
        $this->client->request('GET', $adresse);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->lu('droits.modifier'));
        $this->envoyer('PUT', "$adresse/actes", ['extensions' => []]);
        self::assertResponseStatusCodeSame(403);
    }

    /** L'arrêté de la DESTP n'est ni modifié ni détourné par la DESG. */
    public function testLaDesgNeTouchePasALaSaisie(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        $piece = $this->em()->getRepository(Acte::class)->find($acte)?->getPieceJointe()?->getId();
        $this->agir(Role::Agent, 'DESG');
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->envoyer('PUT', "$adresse/actes", ['extensions' => [['id' => $acte, 'type_extension' => $this->idDe(TypeExtension::class, 'AUTRE'), 'reference' => 'X', 'date' => '2026-12-01']]]);
        $this->verifierRefus(['extensions[0].type_extension' => 'acte.passage_polyvalent']);
        $this->televerserPiece("$adresse/pieces/$piece/remplacement");
        self::assertSame([409, 'extension.piece_destp'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        foreach ([['GET', ''], ['GET', "/$acte"], ['POST', "/$acte"], ['POST', "/$acte/retrait"], ['POST', "/$acte/application"], ['GET', "/$acte/fichier"]] as [$methode, $suite]) {
            $this->envoyer($methode, self::EXTENSIONS.$suite, ['motif' => 'Non']);
            self::assertResponseStatusCodeSame(403, "$methode $suite");
        }
    }

    /** Même refus dans tous les cas : il ne dit pas si l'établissement existe. */
    public function testEtablissementsHorsDeLException(): void
    {
        $this->immatriculer();
        $this->creerFicheComplete(nom: 'Sans matricule');
        foreach (['TECHNIQUE/PUBLIC' => 'T1', 'NORMAL/PUBLIC/NORMAL_GENERAL' => 'N1', 'GENERAL/PRIVE_LAIC' => 'P1', 'GENERAL/PUBLIC' => 'B1'] as $genre => $matricule) {
            $fiche = $this->creerFicheComplete($genre, "École $matricule");
            // Le dernier a un matricule sans que son dossier soit validé.
            $this->forcer($fiche, "matricule = '$matricule', matricule_importe = 1, matricule_conforme = 0".('B1' === $matricule ? '' : ", statut_dossier = 'VALIDE'"));
        }
        $this->agir(Role::Agent, 'DESTP/PUBLIC');
        foreach (['INCONNU', 'T1', 'N1', 'P1', 'B1'] as $matricule) {
            $this->envoyerSaisie(['matricule' => $matricule]);
            $this->verifierRefus(['matricule' => 'extension.etablissement_inconnu']);
        }
        $this->envoyerSaisie(['matricule' => ' ']);
        $this->verifierRefus(['matricule' => 'referentiel.requis']);
        self::assertSame(0, $this->em()->getRepository(Acte::class)->count(['reference' => 'P-1']));
    }

    /** CA : les natures sont obligatoires à la saisie, comme la référence, la date et la pièce. */
    public function testSaisieIncomplete(): void
    {
        $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $this->envoyerSaisie(['reference' => ' ', 'date' => '', 'natures' => []]);
        $this->verifierRefus(['reference' => 'referentiel.requis', 'date' => 'referentiel.requis', 'natures' => 'etablissement.natures_requises']);
        $this->envoyerSaisie(['natures' => ['999999']]);
        $this->verifierRefus(['natures' => 'referentiel.valeur_inconnue']);
        $this->envoyerSaisie([], fichier: false);
        $this->verifierRefus(['fichier' => 'fichier.requis']);
        self::assertSame(0, $this->em()->getRepository(Acte::class)->count(['reference' => 'P-1']));
    }

    public function testUneSeuleEnAttente(): void
    {
        $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $this->saisir();
        $this->envoyerSaisie();
        self::assertSame([409, 'extension.passage_en_attente'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** Qui a rempli l'extension en dernier ne l'applique pas ; sans nouveau fichier, la pièce est gardée. */
    public function testModificationEtSeparation(): void
    {
        $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        $this->agir(Role::Directeur, 'DESTP');
        $this->envoyerSaisie(['reference' => 'P-2', 'natures' => [(string) $this->idDe(NatureTechnique::class, 'COMMERCIAL')]], "/$acte", fichier: false);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['P-2', 'arrete.pdf', ['COMMERCIAL']], [$this->lu('reference'), $this->lu('piece.nom'), $this->colonne('natures')]);
        self::assertSame(["Vous avez saisi cette extension : une autre personne doit l'appliquer."], $this->lu('obstacles'));
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertSame([409, 'extension.meme_personne'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->client->request('GET', self::EXTENSIONS."/$acte/fichier");
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['action' => ActionAudit::Telechargement, 'entite' => 'piece_jointe']));
    }

    /** La DESG a cité l'arrêté dans sa propre extension, déjà appliquée : le remplacer ici ne change pas le sien. */
    public function testPieceCiteeParUnAutreActe(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $passage = $this->saisir();
        $base = $this->em()->getConnection();
        $piece = $base->fetchOne('SELECT piece_jointe_id FROM acte WHERE id = ?', [$passage]);
        $avant = $base->fetchAssociative('SELECT * FROM piece_jointe WHERE id = ?', [$piece]);
        $this->agir(Role::Agent, 'DESG');
        $extension = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES'), 'piece' => $piece]);
        $this->agir(Role::Responsable, 'DESG');
        $this->appliquerExtension($fiche, $extension);
        self::assertResponseIsSuccessful();

        $this->agir(Role::Agent, 'DESTP');
        $this->envoyerSaisie([], "/$passage");
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame($avant, $base->fetchAssociative('SELECT * FROM piece_jointe WHERE id = ?', [$piece]));
        self::assertSame($piece, $base->fetchOne('SELECT piece_jointe_id FROM acte WHERE id = ?', [$extension]));
        $nouvelle = $base->fetchOne('SELECT piece_jointe_id FROM acte WHERE id = ?', [$passage]);
        self::assertNotSame($piece, $nouvelle);

        // Seule à la citer, l'extension remplace ensuite sa pièce sur place.
        $this->envoyerSaisie([], "/$passage");
        self::assertSame($nouvelle, $base->fetchOne('SELECT piece_jointe_id FROM acte WHERE id = ?', [$passage]));
    }

    /** L'historique est protégé en base, même d'une requête directe. */
    #[TestWith(["UPDATE acte SET reference = 'FAUX' WHERE applique = 1", 'extension appliquee'])]
    #[TestWith(["UPDATE acte SET etat_avant = '{}' WHERE applique = 1", 'extension appliquee'])]
    #[TestWith(['UPDATE acte SET applique = 0 WHERE applique = 1', 'extension appliquee'])]
    #[TestWith(['DELETE FROM acte WHERE applique = 1', 'extension appliquee'])]
    #[TestWith(['DELETE FROM acte_nature', 'extension appliquee'])]
    #[TestWith(["INSERT INTO acte_nature SELECT a.id, n.id FROM acte a JOIN nature_technique n WHERE a.applique = 1 AND n.code = 'AGRICOLE'", 'extension appliquee'])]
    #[TestWith(["UPDATE acte_nature SET nature_technique_id = (SELECT id FROM nature_technique WHERE code = 'AGRICOLE')", 'extension appliquee'])]
    #[TestWith(["UPDATE transfert_direction SET date_transfert = '2000-01-01'", 'transfert de direction'])]
    #[TestWith(['DELETE FROM transfert_direction', 'transfert de direction'])]
    public function testHistoriqueProtegeEnBase(string $sql, string $message): void
    {
        $this->immatriculer();
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        $this->agir(Role::Responsable, 'DESTP');
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertResponseIsSuccessful();
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage($message);
        $this->em()->getConnection()->executeStatement($sql);
    }

    public function testRetrait(): void
    {
        $fiche = $this->immatriculer();
        $desg = $this->agir(Role::Directeur, 'DESG');
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        $this->envoyer('POST', self::EXTENSIONS."/$acte/retrait", ['motif' => ' ']);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->envoyer('POST', self::EXTENSIONS."/$acte/retrait", ['motif' => 'Mauvais établissement']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([0, 0, 1], [
            $this->em()->getRepository(Acte::class)->count(['id' => $acte]),
            $this->em()->getRepository(PieceJointe::class)->count(['etablissement' => $fiche->getId(), 'nomOriginal' => 'arrete.pdf']),
            $this->avis('EXTENSION_TECHNIQUE_RETIREE', $desg),
        ]);
        $motifs = array_map(static fn (JournalAudit $j): mixed => $j->getApres()['motif'] ?? null, $this->em()->getRepository(JournalAudit::class)->findBy(['action' => ActionAudit::Suppression, 'entite' => 'acte']));
        self::assertContains('Mauvais établissement', $motifs);
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertResponseStatusCodeSame(404);
        $this->saisir();
    }

    /** Une classe qu'un polyvalent n'aurait pas bloque l'application. */
    public function testClassesIncompatibles(): void
    {
        $fiche = $this->immatriculer();
        $famille = new FamilleNiveau('GENERAL', 'Général', 'General');
        $niveau = new Niveau('SIXIEME', '6ème', 'Form 1', $famille);
        array_map($this->em()->persist(...), [$famille, $niveau, new ClasseOuverte($fiche, $niveau, null, null)]);
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        $this->agir(Role::Directeur, 'DESTP');
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertSame([409, 'extension.classes'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);

        $this->element(TypeEnseignement::class, 'POLYVALENT')->familles->add($this->element(FamilleNiveau::class, 'GENERAL'));
        $this->em()->flush();
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }

    /** Saisir, puis appliquer. */
    #[TestWith([Role::SuperAdmin, '', 201, 200])]
    #[TestWith([Role::Directeur, 'DESTP', 201, 200])]
    #[TestWith([Role::Responsable, 'DESTP/PUBLIC', 201, 200])]
    #[TestWith([Role::Responsable, 'DESTP/PRIVE', 422, 404])]
    #[TestWith([Role::Agent, 'DESTP/PUBLIC', 201, 403])]
    #[TestWith([Role::Consultation, 'DESTP', 403, 403])]
    #[TestWith([Role::Consultation, '*', 403, 403])]
    #[TestWith([Role::Directeur, 'DESG', 403, 403])]
    #[TestWith([Role::Directeur, 'DEN', 403, 403])]
    public function testAcces(Role $role, string $perimetre, int $saisie, int $application): void
    {
        $this->immatriculer();
        $lignes = '' === $perimetre ? [] : [$perimetre];
        $this->agir($role, ...$lignes);
        $this->envoyerSaisie();
        self::assertResponseStatusCodeSame($saisie);
        if (201 === $saisie) {
            $this->envoyer('POST', self::EXTENSIONS.'/'.$this->idRecu().'/retrait', ['motif' => 'Essai']);
            self::assertResponseStatusCodeSame(204);
        }
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisir();
        $this->agir($role, ...$lignes);
        $this->envoyer('POST', self::EXTENSIONS."/$acte/application");
        self::assertResponseStatusCodeSame($application);
    }

    public function testSansConnexion(): void
    {
        $this->client->request('GET', self::EXTENSIONS);
        self::assertResponseStatusCodeSame(401);
    }

    /** @param array<string, mixed> $champs */
    private function envoyerSaisie(array $champs = [], string $suite = '', bool $fichier = true): void
    {
        $this->televerserPiece(self::EXTENSIONS.$suite, [
            'matricule' => ' 2fa1 GSFJP14526126', 'reference' => 'P-1', 'date' => '2026-12-01', 'objet' => '', 'natures' => [(string) $this->idDe(NatureTechnique::class, 'INDUSTRIEL')], ...$champs,
        ], $fichier);
    }

    private function saisir(): int
    {
        $this->envoyerSaisie();
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return $this->idRecu();
    }

    private function connecterComme(Utilisateur $compte): void
    {
        $this->client->getCookieJar()->clear();
        $this->connecter($compte->getEmail());
        self::assertResponseIsSuccessful();
    }

    private function avis(string $type, Utilisateur $compte): int
    {
        return $this->em()->getRepository(Notification::class)->count(['type' => $type, 'destinataire' => $compte->getId()]);
    }

    /** Valeur du passage dans la fiche reçue. */
    private function passage(string $chemin): mixed
    {
        $rang = array_search('P-1', $this->colonne('actes', 'reference'), true);

        return $this->lu("actes.$rang.$chemin");
    }
}
