<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\CompteurEtablissements;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Codification\Entity\SequenceMatricule;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Immatriculation\Validation;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\TypeEnseignement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Tests\Unit\Codification\ComposantesMatriculeTest;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Contracts\Translation\TranslatorInterface;

/** US-041 : génération du matricule, avec les jeux d'essai de referentiels/tests/. E05 : ValidationsSimultaneesTest. */
final class GenerationMatriculeTest extends ApiTestCase
{
    use JeuEtablissements;

    private Utilisateur $validateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->em()->persist(new RegleCodeType($this->element(TypeEnseignement::class, 'GENERAL'), '', 'GS'));
        $this->em()->persist(new CodificationVersion(1, 'Codes livrés', null, new \DateTimeImmutable()));
        $this->validateur = $this->creerUtilisateur('validateur@minesec.test', role: Role::Directeur);
    }

    /**
     * CA : les cas du jeu d'essai donnent exactement le matricule attendu.
     *
     * @param array<string, string> $l
     */
    #[DataProviderExternal(ComposantesMatriculeTest::class, 'cas')]
    public function testMatriculeAttendu(array $l): void
    {
        $fiche = $this->aValider(ouverture: $l['annee_ouverture'].'-09-01', sequence: (int) $l['numero_ordre'] - 1);
        \assert(null !== $fiche->arrondissement && null !== $fiche->sousSysteme && null !== $fiche->modeFonctionnement && null !== $fiche->cycle);
        $fiche->arrondissement->codeMatricule = $l['arrondissement_code'];
        // Deux ordres ou deux sous-systèmes des listes ne se partagent pas un code.
        $this->em()->getConnection()->executeStatement("UPDATE sous_systeme SET code_matricule = 'x' WHERE code = 'ANGLOPHONE'");
        $fiche->getOrdre()->codeMatricule = $l['ordre_code'];
        $fiche->sousSysteme->codeMatricule = $l['sous_systeme_code'];
        $fiche->modeFonctionnement->codeMatricule = $l['mode_code'];
        $fiche->cycle->codeMatricule = $l['cycles_code'];
        $this->regle('GENERAL')->codeMatricule = $l['type_code'];
        $this->em()->flush();
        $this->valider($fiche);

        self::assertSame([$l['matricule_attendu'], (int) $l['numero_ordre'], (int) $l['annee_ouverture']], [$fiche->getMatricule(), $fiche->getNumeroOrdre(), $fiche->getAnneeOuvertureMatricule()]);
        self::assertSame((int) $l['numero_ordre'], $this->derniereValeur());
    }

    public function testInstantaneVersionEtDossier(): void
    {
        $fiche = $this->aValider();
        $this->valider($fiche);
        $this->em()->clear();
        $fiche = $this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail();

        self::assertSame('2FA1GSFJP14526126', $fiche->getMatricule());
        $instantane = $fiche->getMatriculeInstantane() ?? [];
        self::assertSame(['code' => 'YAOUNDE_1', 'code_matricule' => '2FA', 'libelle_fr' => 'Yaoundé 1', 'libelle_en' => 'Yaoundé 1'], $instantane['arrondissement']);
        self::assertSame(['code' => 'GENERAL', 'code_matricule' => 'GS', 'libelle_fr' => 'Général', 'libelle_en' => 'General', 'regle' => '', 'natures' => []], $instantane['type']);
        self::assertSame([4526, ['annee' => 2026, 'code' => '126'], 1], [$instantane['numero_ordre'], $instantane['annee'], $instantane['version_codification']]);
        self::assertSame(1, $fiche->getCodificationVersion()?->getNumero());
        self::assertSame(['4526', (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Douala')))->format('Y-m-d')], [$fiche->getNumeroRn(), $fiche->getDateRn()?->format('Y-m-d')]);
        $dossier = $fiche->getDossier();
        self::assertSame([StatutDossier::Valide, StatutDossier::Valide, 'validateur@minesec.test'], [$dossier->getStatut(), $fiche->getStatutDossier(), $dossier->getValidePar()?->getEmail()]);
        self::assertNotNull($dossier->getValideLe());
    }

    /** Le validateur peut corriger l'année ; celle de l'arrêté ne sert qu'à défaut. */
    public function testAnneeCorrigeeParLeValidateur(): void
    {
        $fiche = $this->aValider();
        $this->valider($fiche, 1999);
        self::assertSame(['2FA1GSFJP14526099', 1999], [$fiche->getMatricule(), $fiche->getDossier()->anneeOuvertureProposee]);
    }

    /** RG-11 : changer un code ne touche pas les matricules déjà attribués, et le décompte suit l'instantané (US-013). */
    public function testUnChangementDeCodeNeTouchePasLesMatricules(): void
    {
        $fiche = $this->aValider();
        $this->valider($fiche);
        $arrondissement = $fiche->arrondissement ?? self::fail();
        $compteur = self::getContainer()->get(CompteurEtablissements::class);
        $elements = [$arrondissement, $arrondissement->departement->region, $fiche->getOrdre(), $fiche->sousSysteme, $fiche->modeFonctionnement, $fiche->cycle, $this->regle('GENERAL')];
        foreach ($elements as $element) {
            self::assertSame(1, $compteur->compter($element ?? self::fail()));
        }

        $arrondissement->codeMatricule = '2FZ';
        $this->em()->flush();
        $this->em()->refresh($fiche);
        self::assertSame('2FA1GSFJP14526126', $fiche->getMatricule());
        self::assertSame(0, $compteur->compter($arrondissement));

        $suivante = $this->aValider('Lycée Suivant', sequence: null);
        $this->valider($suivante);
        self::assertSame('2FZ1GSFJP14527126', $suivante->getMatricule());
    }

    /** E01. */
    public function testRefuseSansCodeDeType(): void
    {
        $fiche = $this->aValider(genre: 'TECHNIQUE/PRIVE_LAIC');
        $this->em()->persist(new RegleCodeType($this->element(TypeEnseignement::class, 'TECHNIQUE'), 'AGRICOLE', 'TA'));
        $agricole = new NatureTechnique('AGRICOLE', 'Agricole', 'Agricultural');
        $this->em()->persist($agricole);
        $fiche->definirIdentite($fiche->getNom(), $fiche->getTypeEnseignement(), $fiche->getOrdre(), null, [$this->element(NatureTechnique::class, 'INDUSTRIEL'), $agricole]);
        $this->em()->flush();
        // Le jeu d'essai écrit les natures dans un autre ordre ; docs/06 §3 les trie.
        self::assertStringStartsWith('Code manquant pour AGRICOLE+INDUSTRIEL', $this->refuser($fiche, 'matricule.sans_code_type'));
    }

    /** E02. */
    public function testRefuseSansCodeDArrondissement(): void
    {
        $fiche = $this->aValider();
        \assert(null !== $fiche->arrondissement);
        $fiche->arrondissement->codeMatricule = null;
        $this->em()->flush();
        self::assertStringContainsString("L'arrondissement Yaoundé 1 n'a pas de code", $this->refuser($fiche, 'matricule.sans_code_arrondissement'));
    }

    /** E03 : avec alerte au super-administrateur, une seule par jour. */
    public function testRefuseQuandLaSequenceEstEpuisee(): void
    {
        $admin = $this->creerUtilisateur('admin@minesec.test', role: Role::SuperAdmin);
        $fiche = $this->aValider(sequence: 9999);
        $this->refuser($fiche, 'matricule.sequence_epuisee', 9999);
        $this->refuser($fiche, 'matricule.sequence_epuisee', 9999);
        self::assertSame([$admin->getId()], $this->prevenus('SEQUENCE_EPUISEE'));
    }

    /** E04. */
    public function testRefuseUnSecondMatricule(): void
    {
        $fiche = $this->aValider();
        $this->valider($fiche);
        try {
            $this->valider($fiche);
            self::fail('E04 attendu.');
        } catch (ErreurMetier $refus) {
            self::assertSame('matricule.deja_genere', $refus->cle);
        }
        self::assertSame(['2FA1GSFJP14526126', 4526], [$fiche->getMatricule(), $this->derniereValeur()]);
    }

    /** E07. */
    public function testRefuseTantQueLaSequenceNEstPasInitialisee(): void
    {
        $fiche = $this->aValider(sequence: null);
        self::assertStringContainsString("n'est pas initialisée", $this->refuser($fiche, 'codification.sequence.non_initialisee', 0));
    }

    /** E08 : avec alerte ; aucun doublon. */
    public function testRefuseUnNumeroDejaUtilise(): void
    {
        $admin = $this->creerUtilisateur('admin@minesec.test', role: Role::SuperAdmin);
        $this->forcer($this->creerFiche(), 'numero_ordre = 4526');
        $this->refuser($this->aValider(), 'matricule.sequence_incoherente');
        self::assertSame([$admin->getId()], $this->prevenus('SEQUENCE_INCOHERENTE'));
    }

    /** RG-01 et année : un dossier incomplet ou hors des années codées ne consomme rien. */
    public function testRefuseUnDossierNonValidable(): void
    {
        $this->refuser($this->aValider(ouverture: '1899-12-31'), 'matricule.annee_sans_code');
        $brouillon = $this->creerFicheComplete(nom: 'Brouillon');
        $this->refuser($brouillon, 'dossier.etat_incompatible', statut: StatutDossier::Brouillon);
    }

    /** RG-13 bis : alerte au seuil, une seule fois. */
    public function testAlerteAuSeuil(): void
    {
        $admin = $this->creerUtilisateur('admin@minesec.test', role: Role::SuperAdmin);
        $this->valider($this->aValider('A', sequence: 8998));
        self::assertSame([], $this->prevenus('SEQUENCE_SEUIL'));
        $this->valider($this->aValider('B', sequence: null));
        $this->valider($this->aValider('C', sequence: null));
        self::assertSame([$admin->getId()], $this->prevenus('SEQUENCE_SEUIL'));
    }

    /** RG-14 : le code manquant est signalé à l'agent, qui peut quand même soumettre. */
    public function testCodeManquantSignaleSansBloquerLaSoumission(): void
    {
        $fiche = $this->creerFicheComplete();
        $this->agir(Role::Agent, 'DESG');
        \assert(null !== $fiche->arrondissement);
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->client->request('GET', $adresse);
        self::assertSame([], $this->lu('dossier.avertissements'));

        $this->em()->getConnection()->executeStatement("UPDATE arrondissement SET code_matricule = NULL WHERE code = 'YAOUNDE_1'");
        $this->em()->clear();
        $this->envoyer('POST', "$adresse/dossier/soumission");
        self::assertResponseIsSuccessful();
        self::assertSame(['A_VALIDER', ["L'arrondissement Yaoundé 1 n'a pas de code : aucun matricule ne peut être attribué. Un super-administrateur doit l'ajouter."]], [$this->lu('statut_dossier'), $this->lu('dossier.avertissements')]);
    }

    #[TestWith([4526, 'sequence.inferieure'])]
    #[TestWith([4600, null])]
    public function testInitialisationCompareeAuPlusGrandNumero(int $valeur, ?string $refus): void
    {
        $this->forcer($this->creerFiche(), 'numero_ordre = 4600');
        $this->agir(Role::SuperAdmin);
        $this->envoyer('PUT', '/api/admin/sequence', ['valeur' => $valeur, 'motif' => 'Registre', 'confirmation' => true]);
        null === $refus ? self::assertResponseIsSuccessful() : $this->verifierRefus(['valeur' => $refus]);
    }

    private function aValider(string $nom = 'Lycée Complet', string $genre = 'GENERAL/PUBLIC', string $ouverture = '2026-09-01', ?int $sequence = 4525): Etablissement
    {
        // Une seule fois par test : la base refuse d'abaisser la valeur.
        if (null !== $sequence) {
            $this->em()->getConnection()->executeStatement('UPDATE sequence_matricule SET initialisee = 1, derniere_valeur = ?', [$sequence]);
        }
        $fiche = $this->creerFicheComplete($genre, $nom, $ouverture);
        $fiche->getDossier()->setStatut(StatutDossier::AValider);
        $this->em()->flush();

        return $fiche;
    }

    private function valider(Etablissement $fiche, ?int $annee = null): void
    {
        self::getContainer()->get(Validation::class)->valider($fiche, $annee, $this->validateur);
    }

    /** Refus attendu, sans numéro consommé ; renvoie le message français. */
    private function refuser(Etablissement $fiche, string $cle, int $valeur = 4525, StatutDossier $statut = StatutDossier::AValider): string
    {
        try {
            $this->valider($fiche);
            self::fail("Refus attendu : $cle");
        } catch (ErreurMetier $refus) {
            self::assertSame([$cle, 409], [$refus->cle, $refus->getStatusCode()]);
        }
        $this->em()->refresh($fiche);
        self::assertSame([null, null, $statut, $valeur], [$fiche->getMatricule(), $fiche->getNumeroOrdre(), $fiche->getStatutDossier(), $this->derniereValeur()]);
        $parametres = [];
        foreach ($refus->parametres as $nom => $v) {
            $parametres["%$nom%"] = (string) $v;
        }

        return self::getContainer()->get(TranslatorInterface::class)->trans($cle, $parametres, locale: 'fr');
    }

    private function regle(string $type): RegleCodeType
    {
        return $this->em()->getRepository(RegleCodeType::class)->findOneBy(['typeEnseignement' => $this->element(TypeEnseignement::class, $type)]) ?? self::fail();
    }

    private function derniereValeur(): int
    {
        return (int) $this->em()->createQuery('SELECT s.derniereValeur FROM '.SequenceMatricule::class.' s')->getSingleScalarResult();
    }

    /** @return list<int|null> */
    private function prevenus(string $type): array
    {
        return array_map(static fn (Notification $n): ?int => $n->getDestinataire()->getId(), $this->em()->getRepository(Notification::class)->findBy(['type' => $type]));
    }
}
