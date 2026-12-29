<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Extension\Applications;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Tests\ApiTestCase;
use App\Tests\JeuExtensions;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-070 : effets d'une extension (RG-04, RG-43), sans toucher au matricule (RG-10). */
final class ApplicationExtensionTest extends ApiTestCase
{
    use JeuExtensions;

    private const string MATRICULE = '2FA1GSFJP14526126';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerExtensions();
    }

    /** CA : le matricule reste inchangé ; l'historique conserve l'état avant/après. */
    public function testNouveauCycle(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Responsable, 'DESG/PUBLIC');
        $agent = $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES')]);
        self::assertSame(['PREMIER_CYCLE', []], [$this->lu('profil.cycle.code'), $this->lu('applications')], 'saisir ne change rien, et un agent n’applique pas');
        self::assertSame('DEUX_CYCLES', $this->acte('cible.cycle.code'));

        $responsable = $this->agir(Role::Responsable, 'DESG/PUBLIC');
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertSame([['acte' => $acte, 'obstacles' => []]], $this->lu('applications'));
        $this->appliquerExtension($fiche, $acte);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['DEUX_CYCLES', self::MATRICULE, []], [$this->lu('profil.cycle.code'), $this->lu('matricule'), $this->lu('applications')]);
        self::assertSame([true, false], [$this->acte('applique'), $this->acte('a_appliquer')]);
        self::assertSame([['champ' => 'cycle', 'avant' => [['code' => 'PREMIER_CYCLE', 'libelle' => 'Premier cycle']], 'apres' => [['code' => 'DEUX_CYCLES', 'libelle' => 'Deux cycles']]]], $this->acte('changements'));

        // Renommer la liste ensuite ne réécrit pas l'histoire.
        $this->em()->getConnection()->executeStatement("UPDATE cycle SET libelle_fr = 'Autre nom'");
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertStringContainsString('Deux cycles', (string) json_encode($this->acte('changements')));

        $audit = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'acte', 'action' => ActionAudit::Modification], ['id' => 'DESC']);
        self::assertSame([true, $responsable->getId()], [$audit?->getApres()['applique'] ?? null, $audit?->getUtilisateurId()]);
        self::assertSame([1, 1], [
            $this->em()->getRepository(Notification::class)->count(['type' => 'EXTENSION_A_APPLIQUER', 'destinataire' => $responsable]),
            $this->em()->getRepository(Notification::class)->count(['type' => 'EXTENSION_APPLIQUEE', 'destinataire' => $agent]),
        ]);

        $this->appliquerExtension($fiche, $acte);
        self::assertSame([409, 'extension.deja_appliquee'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** Scénario de recette 2 : une nature ajoutée s'additionne aux autres, même sans règle de code pour cette combinaison. */
    public function testNatureAjoutee(): void
    {
        $fiche = $this->creerFicheComplete('TECHNIQUE/PRIVE_LAIC');
        $this->heriter($fiche);
        $famille = new FamilleNiveau(FamilleNiveau::TECHNIQUE, 'Technique', 'Technical');
        $elevage = new Specialite('ELEVAGE', 'Élevage', 'Animal production', 'ELV');
        $elevage->natures->add($this->element(NatureTechnique::class, 'AGRICOLE'));
        $this->element(TypeEnseignement::class, 'TECHNIQUE')->familles->add($famille);
        array_map($this->em()->persist(...), [$famille, new Niveau('ANNEE_1', '1ère année', 'Year 1', $famille), $elevage]);
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESTP');
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId().'/classes');
        self::assertSame([], $this->colonne('specialites'));
        $acte = $this->saisirExtension($fiche, 'AJOUT_NATURE_TECHNIQUE', ['natures' => [$this->idDe(NatureTechnique::class, 'AGRICOLE')]]);
        $this->agir(Role::Responsable, 'DESTP/PRIVE');
        $this->appliquerExtension($fiche, $acte);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertEqualsCanonicalizing(['COMMERCIAL', 'AGRICOLE'], $this->colonne('natures'));
        self::assertSame('HERITE', $this->lu('matricule'));
        self::assertSame(['natures'], array_column((array) $this->acte('changements'), 'champ'));
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId().'/classes');
        self::assertSame(['ELEVAGE'], $this->colonne('specialites'));
    }

    public function testNatureInutilePourUnEtablissementGeneral(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/actes', ['extensions' => [
            ['type_extension' => $this->idDe(TypeExtension::class, 'AJOUT_NATURE_TECHNIQUE'), 'reference' => 'E1', 'date' => '2026-12-01', 'natures' => [$this->idDe(NatureTechnique::class, 'AGRICOLE')]],
        ]]);
        $this->verifierRefus(['extensions[0].natures' => 'etablissement.natures_inutiles']);
    }

    /** Remplacer un sous-système par un autre n'est pas l'ajouter ; un bilingue garde toutes les classes (RG-50). */
    public function testSousSysteme(): void
    {
        $fiche = $this->immatriculer();
        $famille = new FamilleNiveau('GENERAL', 'Général', 'General');
        $niveau = new Niveau('SIXIEME', '6ème', 'Form 1', $famille);
        $niveau->sousSysteme = $this->element(SousSysteme::class, 'FRANCOPHONE');
        $this->element(TypeEnseignement::class, 'GENERAL')->familles->add($famille);
        array_map($this->em()->persist(...), [$famille, $niveau, new ClasseOuverte($fiche, $niveau, null, null)]);
        $this->em()->flush();

        $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'AJOUT_SOUS_SYSTEME', ['sous_systeme' => $this->idDe(SousSysteme::class, 'ANGLOPHONE')]);
        $this->agir(Role::Directeur, 'DESG');
        $this->appliquerExtension($fiche, $acte);
        self::assertSame([409, 'extension.reduction'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);

        $this->em()->getConnection()->executeStatement("UPDATE acte SET sous_systeme_id = (SELECT id FROM sous_systeme WHERE code = 'BILINGUE') WHERE id = $acte");
        $this->appliquerExtension($fiche, $acte);
        self::assertResponseIsSuccessful();
        self::assertSame(['BILINGUE', self::MATRICULE], [$this->lu('profil.sous_systeme.code'), $this->lu('matricule')]);
    }

    /** @param array<string, string> $cible */
    #[TestWith([['cycle' => 'DEUX_CYCLES'], false, 'extension.sans_piece'])]
    #[TestWith([[], true, 'extension.sans_cycle'])]
    public function testExtensionIncomplete(array $cible, bool $piece, string $cle): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', array_map(fn (string $code): int => $this->idDe(Cycle::class, $code), $cible), $piece);
        self::assertSame(0, $this->em()->getRepository(Notification::class)->count(['type' => 'EXTENSION_A_APPLIQUER']), 'rien à appliquer encore');
        $this->agir(Role::Responsable, 'DESG');
        $this->appliquerExtension($fiche, $acte);
        self::assertSame([409, $cle], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    public function testAvantLeMatriculeLaFicheSeCorrigeDirectement(): void
    {
        $fiche = $this->creerFicheComplete();
        $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES')], autres: $this->arretesDeLaFiche());
        $this->agir(Role::Directeur, 'DESG');
        $this->appliquerExtension($fiche, $acte);
        self::assertSame([409, 'extension.non_immatricule'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** Qui a rempli l'extension en dernier ne l'applique pas ; la renvoyer sans changement ne compte pas. */
    public function testSeparationDesTaches(): void
    {
        $fiche = $this->immatriculer();
        $cycle = ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES')];
        $this->agir(Role::Responsable, 'DESG');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', $cycle, autres: $this->arretesDeLaFiche());
        self::assertSame(['Vous avez saisi cette extension : une autre personne doit l\'appliquer.'], $this->colonne('applications', 'obstacles')[0]);
        $this->appliquerExtension($fiche, $acte);
        self::assertSame([409, 'extension.meme_personne'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);

        $renvoi = ['id' => $acte, 'type_extension' => $this->idDe(TypeExtension::class, 'NOUVEAU_CYCLE'), 'reference' => 'E1', 'date' => '2026-12-01', 'piece' => $this->acteEnBase('piece_jointe_id'), ...$cycle];
        $this->agir(Role::Directeur, 'DESG');
        $actes = self::ADRESSE.'/'.$fiche->getId().'/actes';
        $identiques = $this->arretesDeLaFiche();
        $this->envoyer('PUT', $actes, [...$identiques, 'extensions' => [$renvoi]]);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame([[]], $this->colonne('applications', 'obstacles'));
        $this->envoyer('PUT', $actes, [...$identiques, 'extensions' => [[...$renvoi, 'reference' => 'E2']]]);
        self::assertNotSame([[]], $this->colonne('applications', 'obstacles'));
    }

    #[TestWith([Role::SuperAdmin, '', 200])]
    #[TestWith([Role::Directeur, 'DESG', 200])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Responsable, 'DESG/PRIVE', 404])]
    #[TestWith([Role::Agent, 'DESG', 403])]
    #[TestWith([Role::Consultation, '*', 403])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    public function testAcces(Role $role, string $perimetre, int $statut): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESG/PUBLIC');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES')]);
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        $this->appliquerExtension($fiche, $acte);
        self::assertResponseStatusCodeSame($statut);
    }

    /** Ni un arrêté sans effet, ni l'acte d'un autre établissement. */
    public function testActeSansEffetOuDAilleurs(): void
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'AUTRE', []);
        $autre = $this->creerFicheComplete(nom: 'Autre');
        $this->agir(Role::Directeur, 'DESG');
        foreach ([[$fiche, $acte], [$autre, $acte], [$fiche, 999999]] as [$cible, $id]) {
            $this->appliquerExtension($cible, $id);
            self::assertResponseStatusCodeSame(404);
        }
    }

    /** Option désactivée : la même personne saisit et applique. */
    public function testSeparationDesactivee(): void
    {
        $fiche = $this->immatriculer();
        $responsable = $this->agir(Role::Responsable, 'DESG');
        $id = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES')], autres: $this->arretesDeLaFiche());
        $auteur = $this->em()->find(Utilisateur::class, $responsable->getId()) ?? self::fail('Compte absent.');
        $acte = $this->em()->find(Acte::class, $id) ?? self::fail('Acte absent.');
        $livrees = self::getContainer()->get(Applications::class);
        self::assertTrue($livrees->memePersonne($acte, $auteur));

        // Le même service, avec l'autre valeur du réglage.
        $classe = new \ReflectionClass(Applications::class);
        $libres = $classe->newInstanceWithoutConstructor();
        foreach ($classe->getProperties() as $propriete) {
            $propriete->setValue($libres, 'separation' === $propriete->getName() ? false : $propriete->getValue($livrees));
        }
        $libres->appliquer($acte->getEtablissement(), $id, $auteur);
        self::assertSame(1, $this->acteEnBase('applique'));
    }

    /** Une extension ajoute : l'appliquer est définitif, elle ne doit ni être sans effet, ni retirer un cycle. */
    #[TestWith(['PREMIER', 'PREMIER', 'extension.sans_effet'])]
    #[TestWith(['PREMIER', 'SECOND', 'extension.reduction'])]
    #[TestWith(['DEUX_CYCLES', 'PREMIER', 'extension.reduction'])]
    #[TestWith(['PREMIER', 'DEUX_CYCLES', null])]
    public function testUneExtensionAjoute(string $actuel, string $nouveau, ?string $refus): void
    {
        $fiche = $this->immatriculer();
        array_map($this->em()->persist(...), [new Cycle('PREMIER', 'Premier', 'First', '10'), new Cycle('SECOND', 'Second', 'Second', '01')]);
        $this->em()->flush();
        $this->forcer($fiche, 'cycle_id = '.$this->idDe(Cycle::class, $actuel));
        $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, $nouveau)]);
        $this->agir(Role::Directeur, 'DESG');
        $this->appliquerExtension($fiche, $acte);
        self::assertSame(null === $refus ? 200 : 409, $this->client->getResponse()->getStatusCode());
        if (null !== $refus) {
            self::assertSame($refus, $this->lu('cle'));
            self::assertSame(0, $this->acteEnBase('applique'));
        }
    }

    public function testNatureDejaPresente(): void
    {
        $fiche = $this->creerFicheComplete('TECHNIQUE/PRIVE_LAIC');
        $this->heriter($fiche);
        $this->agir(Role::Agent, 'DESTP');
        $acte = $this->saisirExtension($fiche, 'AJOUT_NATURE_TECHNIQUE', ['natures' => [$this->idDe(NatureTechnique::class, 'COMMERCIAL')]]);
        $this->agir(Role::Directeur, 'DESTP');
        $this->appliquerExtension($fiche, $acte);
        self::assertSame([409, 'extension.sans_effet'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** La pièce d'une extension appliquée la justifie. */
    public function testPieceDefinitive(): void
    {
        [$fiche] = $this->etendre();
        $this->televerserPiece(self::ADRESSE.'/'.$fiche->getId().'/pieces/'.$this->acteEnBase('piece_jointe_id').'/remplacement');
        self::assertSame([409, 'extension.piece_definitive'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    /** RG-10 : après une extension, corriger autre chose ne fait pas entrer le nouveau cycle dans le matricule. */
    public function testCorrectionDuMatriculeApresExtension(): void
    {
        [$fiche] = $this->etendre();
        $this->agir(Role::SuperAdmin);
        $matricule = self::ADRESSE.'/'.$fiche->getId().'/matricule';
        $this->client->request('GET', $matricule);
        self::assertSame(['bloc' => 'cycles', 'actuel' => 'P1', 'fiche' => '11', 'corrige' => false, 'etendu' => true], $this->lu('blocs.5'));
        $this->client->request('GET', "$matricule?blocs[]=cycles");
        self::assertSame([409, 'matricule.bloc_etendu'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->client->request('GET', "$matricule?blocs[]=ordre");
        self::assertResponseIsSuccessful();
    }

    /** @return array{Etablissement} deux cycles, appliqué par le directeur, qui reste connecté */
    private function etendre(): array
    {
        $fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESG');
        $acte = $this->saisirExtension($fiche, 'NOUVEAU_CYCLE', ['cycle' => $this->idDe(Cycle::class, 'DEUX_CYCLES')]);
        $this->agir(Role::Directeur, 'DESG');
        $this->appliquerExtension($fiche, $acte);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());

        return [$fiche];
    }

    private function heriter(Etablissement $fiche): void
    {
        $fiche->getDossier()->setStatut(StatutDossier::Valide);
        $this->em()->flush();
        $this->forcer($fiche, "matricule = 'HERITE', matricule_importe = 1, matricule_conforme = 0");
    }

    /** Valeur de l'extension « E1 » dans la réponse. */
    private function acte(string $chemin): mixed
    {
        $rang = array_search('E1', $this->colonne('actes', 'reference'), true);

        return $this->lu("actes.$rang.$chemin");
    }

    private function acteEnBase(string $colonne): int
    {
        $valeur = $this->em()->getConnection()->fetchOne("SELECT $colonne FROM acte WHERE reference = 'E1'");

        return is_numeric($valeur) ? (int) $valeur : self::fail($colonne);
    }

    /**
     * Création et ouverture, telles qu'enregistrées.
     *
     * @return array<string, mixed>
     */
    private function arretesDeLaFiche(): array
    {
        $id = $this->em()->getConnection()->fetchOne("SELECT piece_jointe_id FROM acte WHERE unicite = 'CREATION'");

        return [
            'creation' => ['reference' => 'N° 1', 'date' => '1890-09-01', 'piece' => is_numeric($id) ? (int) $id : self::fail()],
            'ouverture' => ['reference' => 'N° 2', 'date' => '2026-09-01'],
        ];
    }
}
