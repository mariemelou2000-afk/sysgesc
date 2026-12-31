<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\EtablissementLocal;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\Entity\StatutHistorique;
use App\Etablissement\StatutDossier;
use App\Import\Entity\AliasImport;
use App\Import\Entity\ImportLigne;
use App\Import\Entity\ImportLot;
use App\Import\Message;
use App\Import\Traitement\Traitement;
use App\Import\Traitement\TraiterImport;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeLocal;
use App\Tests\ApiTestCase;
use App\Tests\JeuClasses;
use App\Tests\JeuTraitements;
use App\Utilisateur\Role;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Messenger\MessageBusInterface;

/** US-053 : simulation, exécution et rapport (RG-60 à RG-62, docs/08). */
final class ImportTest extends ApiTestCase
{
    use JeuClasses;
    use JeuTraitements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodesImport();
    }

    /** La simulation n'écrit rien ; l'exécution donne le même résultat et reprend toute la ligne. */
    public function testSimulationPuisExecution(): void
    {
        $directeur = $this->agir(Role::Directeur, 'DESG');
        $complete = self::ligne([
            'zone' => 'Urban', 'ville' => 'Yaoundé', 'chefferie' => 'Mvog-Ada', 'adresse' => 'BP 1', 'latitude' => '3,866', 'longitude' => '11.5167', 'telephone' => '222.00.11-22', 'email' => 'Lycee@Exemple.CM', 'site_web' => 'www.exemple.cm',
            'statut' => 'Non fonctionnel', 'date_statut' => '2020-01-15', 'raison_non_fonctionnel' => 'Toiture effondrée', 'chef_nom' => 'Mme Essai', 'chef_prise_fonction' => '01/09/2020', 'chef_telephone' => '699 00 11 22',
            'numero_rn' => '4000', 'date_rn' => '10/10/1999', 'ref_transformation' => 'N° 3/T', 'date_transformation' => '01/02/2005',
        ]);
        $avant = $this->nombres();
        $adresse = $this->simuler($complete);
        self::assertSame($avant, $this->nombres());
        self::assertSame(['CREEE' => 1, 'AVERTISSEMENT' => 1], $this->compteurs());
        self::assertSame([true, 1, ['correspondre', 'simuler', 'executer']], [$this->lu('simulation'), $this->lu('nombre_lignes'), $this->lu('actions')]);
        self::assertSame([['CREEE'], [null]], [array_column($this->lignes($adresse), 'resultat'), array_column($this->lignes($adresse), 'etablissement')]);

        $this->lancer($adresse, 'execution');
        self::assertSame([['CREEE' => 1, 'AVERTISSEMENT' => 1], []], [$this->compteurs(), $this->lu('actions')]);
        $e = $this->fiche();
        self::assertSame([$e->getId()], array_column($this->lignes($adresse), 'etablissement'));
        self::assertSame(['Lycée Importé', 4000, 1999, true, true, StatutDossier::Valide, StatutDossier::Valide, 'IMPORT', 'DESG'],
            [$e->getNom(), $e->getNumeroOrdre(), $e->getAnneeOuvertureMatricule(), $e->estMatriculeImporte(), $e->estMatriculeConforme(), $e->getStatutDossier(), $e->getDossier()->getStatut(), $e->getDossier()->getSource()->value, $e->getDirectionCourante()->getCode()]);
        self::assertSame(['Yaoundé 1', 'Urbaine', 'Francophone', 'Premier cycle', 'Cours du jour', 'Externat', 'Yaoundé', 'Mvog-Ada', 'BP 1', '222 00 11 22', 'lycee@exemple.cm', 'http://www.exemple.cm'],
            [$e->arrondissement?->getLibelleFr(), $e->zone?->getLibelleFr(), $e->sousSysteme?->getLibelleFr(), $e->cycle?->getLibelleFr(), $e->modeFonctionnement?->getLibelleFr(), $e->regime?->getLibelleFr(), $e->ville, $e->chefferie, $e->adresse, $e->telephone, $e->email, $e->siteWeb]);
        self::assertSame(['NON_FONCTIONNEL', '2020-01-15', 'AUTRE', 'Toiture effondrée', '4000', '1999-10-10'],
            [$e->getStatut()->getCode(), $e->getStatutDepuis()->format('Y-m-d'), $e->getRaisonNonFonctionnel()?->getCode(), $e->getRaisonAutre(), $e->getNumeroRn(), $e->getDateRn()?->format('Y-m-d')]);
        self::assertSame(['latitude' => 3.866, 'longitude' => 11.5167], $e->getPosition());
        self::assertSame([['CREATION', 'N° 1/C', '1998-03-15'], ['OUVERTURE', 'N° 2/O', '1999-09-07'], ['EXTENSION', 'N° 3/T', '2005-02-01']],
            array_map(static fn (Acte $a): array => [$a->getTypeActe()->getCode(), $a->getReference(), $a->getDateActe()->format('Y-m-d')], $this->em()->getRepository(Acte::class)->findBy([], ['id' => 'ASC'])));
        self::assertSame('État', $this->em()->getRepository(Fondateur::class)->findOneBy([])?->getRaisonSociale());
        self::assertSame('Mme Essai', $this->em()->getRepository(ChefEtablissement::class)->findOneBy([])?->nom);
        self::assertSame('IMPORT', $this->em()->getRepository(PositionGps::class)->findOneBy([])?->getSource()->value);
        self::assertSame(1, $this->em()->getRepository(StatutHistorique::class)->count());

        // docs/08 §4, étape 6 : l'audit cite le lot, la ligne et l'auteur.
        $entrees = $this->em()->getRepository(JournalAudit::class)->findBy(['origine' => 'import:'.basename($adresse).':2']);
        self::assertEqualsCanonicalizing(['etablissement', 'dossier_immatriculation', 'statut_historique', 'acte', 'acte', 'acte', 'fondateur', 'chef_etablissement', 'position_gps'], array_map(static fn (JournalAudit $j): string => $j->getEntite(), $entrees));
        self::assertSame([$directeur->getId()], array_values(array_unique(array_map(static fn (JournalAudit $j): ?int => $j->getUtilisateurId(), $entrees))));
        self::assertSame(['depot', 'simulation', 'execution', 'fin'], $this->etapes());
        self::assertSame(['IMPORT_TERMINE'], array_map(static fn (Notification $n): string => $n->getType(), $this->em()->getRepository(Notification::class)->findAll()));
    }

    /** CA, RG-60 : relancer le même fichier ne crée aucun doublon ; une cellule vide n'efface rien. */
    public function testReimport(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $ligne = self::ligne(['ville' => 'Yaoundé', 'telephone' => '222001122', 'chef_nom' => 'M. Un', 'chef_prise_fonction' => '01/09/2020']);
        $this->importer($ligne);
        $avant = $this->nombres(true);
        $adresse = $this->importer($ligne);
        self::assertSame(['IGNOREE' => 1], $this->compteurs());
        self::assertSame($avant, $this->nombres(true));
        self::assertSame($this->fiche()->getId(), $this->lignes($adresse)[0]['etablissement']);

        $adresse = $this->importer(self::ligne(['nom' => 'Lycée Renommé', 'ville' => '', 'telephone' => '699001122', 'ref_ouverture' => 'N° 22/O', 'regime' => '', 'chef_nom' => 'M. Un Deux', 'chef_prise_fonction' => '01/09/2020', 'statut' => 'Non fonctionnel', 'raison_non_fonctionnel' => 'Insécurité', 'date_statut' => '01/01/2024']));
        self::assertSame(['MISE_A_JOUR'], array_column($this->lignes($adresse), 'resultat'));
        self::assertEqualsCanonicalizing(["Nom de l'établissement", "Téléphone de l'établissement", "Référence de l'arrêté d'ouverture", "Nom du chef d'établissement", "Statut de l'établissement"], $this->lignes($adresse)[0]['changements']);
        $e = $this->fiche();
        self::assertSame(['Lycée Renommé', 'Yaoundé', '699001122', 'EXTERNAT', 'NON_FONCTIONNEL', 4000], [$e->getNom(), $e->ville, $e->telephone, $e->regime?->getCode(), $e->getStatut()->getCode(), $e->getNumeroOrdre()]);
        self::assertSame([1, 2, 1, 1, 2], array_map(fn (string $classe): int => $this->em()->getRepository($classe)->count(), [Etablissement::class, Acte::class, Fondateur::class, ChefEtablissement::class, StatutHistorique::class]));
    }

    /** docs/12, 28/12/2026 : un import ne rend pas fausse une classe ouverte ; le reste de la fiche se met à jour. */
    public function testUnImportGardeLesClassesOuvertes(): void
    {
        $this->creerNiveaux();
        $this->agir(Role::Directeur, 'DESG');
        $this->importer(self::ligne());
        $this->ouvrirClasses($this->fiche(), '6EME');
        $adresse = $this->importer(self::ligne(['sous_systeme' => 'English-speaking', 'nom' => 'Lycée Renommé']));
        self::assertSame(['ERREUR'], array_column($this->lignes($adresse), 'resultat'));
        self::assertSame(['Lycée Importé', 'FRANCOPHONE'], [$this->fiche()->getNom(), $this->fiche()->sousSysteme?->getCode()]);
        $this->importer(self::ligne(['nom' => 'Lycée Renommé']));
        self::assertSame('Lycée Renommé', $this->fiche()->getNom());
    }

    /** RG-125 : un import qui ferme l'établissement coupe aussi la session de son compte. */
    public function testUnImportCoupeLaSessionDuCompte(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->importer(self::ligne());
        $this->agirPourEtablissement($this->fiche());
        self::assertNotNull($this->session()['utilisateur']);
        $session = $this->client->getCookieJar()->all();

        $this->agir(Role::Directeur, 'DESG');
        $this->importer(self::ligne(['statut' => 'Non fonctionnel', 'raison_non_fonctionnel' => 'Insécurité', 'date_statut' => '01/01/2024']));
        $this->importer(self::ligne(['statut' => 'Ouvert et fonctionnel', 'date_statut' => '01/02/2024']));
        self::assertSame('OUVERT_FONCTIONNEL', $this->fiche()->getStatut()->getCode());
        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $session);
        self::assertNull($this->session()['utilisateur']);
    }

    /** docs/14 §7 : un nouveau chef importé conseille une ré-vérification du compte ; la simulation ne prévient personne. */
    public function testNouveauChefImporte(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->importer(self::ligne(['chef_nom' => 'M. Un', 'chef_prise_fonction' => '01/09/2020']));
        $avis = fn (): int => \count($this->em()->getConnection()->fetchFirstColumn("SELECT id FROM messenger_messages WHERE body LIKE '%SignalerChef%'"));
        $compte = $this->agirPourEtablissement($this->fiche());
        $compte->verifierEmail(new \DateTimeImmutable('2026-12-01'));
        $this->em()->flush();
        $this->agir(Role::Directeur, 'DESG');
        $this->importer(self::ligne(['chef_nom' => 'M. Ancien', 'chef_prise_fonction' => '01/09/2010']));
        $this->importer(self::ligne(['chef_nom' => 'M. Un', 'chef_prise_fonction' => '01/09/2020', 'chef_telephone' => '699001122']));
        self::assertSame(0, $avis());
        $this->importer(self::ligne(['chef_nom' => 'M. Deux', 'chef_prise_fonction' => '01/09/2024']));
        self::assertSame(1, $avis());
    }

    /** Rien n'est ignoré en silence : une date de statut sans changement de statut est signalée. */
    public function testDateDeStatutSeule(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['statut' => 'Ouvert et fonctionnel', 'date_statut' => '01/01/2020']));
        $this->importer(self::ligne(['statut' => 'Ouvert et fonctionnel', 'date_statut' => '01/01/2020']));
        self::assertSame(0, $this->compteurs()['AVERTISSEMENT'] ?? 0);
        foreach (['Ouvert et fonctionnel', ''] as $statut) {
            $adresse = $this->importer(self::ligne(['statut' => $statut, 'date_statut' => '05/05/2021']));
            self::assertSame('IGNOREE', $this->lignes($adresse)[0]['resultat']);
            self::assertStringContainsString("sa date n'est pas reprise", self::textes($this->lignes($adresse)[0]['avertissements']));
        }
        self::assertSame('2020-01-01', $this->fiche()->getStatutDepuis()->format('Y-m-d'));
    }

    /** RG-12 : conservé tel quel, sans numéro d'ordre ; les débuts inconnus sont comptés pour décider avant d'exécuter. */
    public function testMatriculesNonConformes(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['matricule' => '1CB1GSFJP14000099']), self::ligne(['matricule' => 'MINESEC/98/1', 'nom' => 'Autre']));
        self::assertSame(2, $this->compteurs()['NON_CONFORME']);
        self::assertStringContainsString('1CB (1)', implode('', array_filter((array) $this->lu('avertissements'), is_string(...))));
        $e = $this->fiche('1CB1GSFJP14000099');
        self::assertSame([null, false], [$e->getNumeroOrdre(), $e->estMatriculeConforme()]);
        self::assertFalse($this->fiche('MINESEC/98/1')->estMatriculeConforme());

        // docs/12, 28/12/2026 : le code corrigé, un second import complète la fiche.
        $this->em()->getConnection()->executeStatement("UPDATE arrondissement SET code_matricule = '1CB' WHERE code = 'YAOUNDE_1'");
        $this->importer(self::ligne(['matricule' => '1CB1GSFJP14000099']));
        $e = $this->fiche('1CB1GSFJP14000099');
        self::assertSame([4000, true], [$e->getNumeroOrdre(), $e->estMatriculeConforme()]);
    }

    /** docs/08 §6 : matricule en double dans le fichier, toutes les lignes en erreur. Même numéro d'ordre : le premier le garde. */
    public function testDoublonsDansLeFichier(): void
    {
        $this->agir(Role::SuperAdmin);
        $lignes = [
            self::ligne(), self::ligne(['nom' => 'Copie', 'matricule' => strtolower(self::MATRICULE)]),
            self::ligne(['nom' => 'Premier', 'matricule' => '2FA1GSFJP14000199']), self::ligne(['nom' => 'Second', 'matricule' => '2FA1GSFJP14000188']),
        ];
        foreach (['simuler', 'importer'] as $traitement) {
            $adresse = $this->{$traitement}(...$lignes);
            self::assertSame(['ERREUR', 'ERREUR', 'CREEE', 'CREEE'], array_column($this->lignes($adresse), 'resultat'));
            self::assertStringContainsString('4000 appartient déjà', self::textes($this->lignes($adresse)[3]['avertissements']));
        }
        self::assertSame([4000, null], [$this->fiche('2FA1GSFJP14000199')->getNumeroOrdre(), $this->fiche('2FA1GSFJP14000188')->getNumeroOrdre()]);
    }

    /** Même nom, même arrondissement : ignoré, sauf décision ; y compris entre deux lignes, et dès la simulation. */
    public function testHomonymes(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $second = self::ligne(['nom' => 'LYCEE  importé', 'matricule' => '2FA1GSFJP14001099']);
        $adresse = $this->simuler(self::ligne(), $second, self::ligne(['matricule' => '2FB1GSFJP14002099', 'arrondissement' => 'Yaoundé 2']));
        self::assertSame(['CREEE', 'IGNOREE', 'CREEE'], array_column($this->lignes($adresse), 'resultat'));
        self::assertStringContainsString('« Lycée Importé » existe déjà dans cet arrondissement, avec le matricule '.self::MATRICULE, self::textes($this->lignes($adresse)[1]['avertissements']));
        self::assertSame([false, true, false], array_column($this->lignes($adresse), 'homonyme'));

        $this->envoyer('PUT', "$adresse/lignes/1", ['creer' => true]);
        self::assertResponseStatusCodeSame(409);
        // Refusé sans la permission, et sur le fichier d'un autre.
        foreach ([[Role::Agent, 'DESG', 403], [Role::Directeur, 'DESTP', 404]] as [$role, $perimetre, $statut]) {
            $this->agir($role, $perimetre);
            $this->envoyer('PUT', "$adresse/lignes/2", ['creer' => true]);
            self::assertResponseStatusCodeSame($statut);
            $this->envoyer('PUT', "$adresse/correspondance", ['colonnes' => []]);
            self::assertResponseStatusCodeSame($statut);
        }
        $this->agir(Role::Directeur, 'DESG');
        $this->envoyer('PUT', "$adresse/lignes/2", ['creer' => true]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('decision', $this->etapes()[2], 'RG-90');
        $this->lancer($adresse, 'execution');
        self::assertSame(3, $this->compteurs()['CREEE']);
        self::assertSame(3, $this->em()->getRepository(Etablissement::class)->count());
    }

    /** Une ligne hors du périmètre est refusée, sans rien dire de l'établissement en cause. */
    public function testPerimetre(): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['ordre' => 'Privé laïc', 'matricule' => '2FA2GSFJP14000099']));

        $this->agir(Role::Responsable, 'DESG/PUBLIC');
        $adresse = $this->importer(
            self::ligne(['matricule' => '2FA1GSFJP14001099', 'nom' => 'A']),
            self::ligne(['matricule' => '2FA2GSFJP14002099', 'nom' => 'B', 'ordre' => 'Privé laïc']),
            self::ligne(['matricule' => '2FA1GSFJP14003099', 'nom' => 'C', 'type_enseignement' => 'Technique', 'natures_techniques' => 'Commercial']),
            // Existe, mais dans le privé : déclarée publique, la ligne ne prend pas la fiche.
            self::ligne(['matricule' => '2FA2GSFJP14000099', 'nom' => 'D']),
            // Homonyme d'une fiche que ce compte ne voit pas : rien n'est signalé.
            self::ligne(['matricule' => '2FA1GSFJP14005099']),
        );
        $lignes = $this->lignes($adresse);
        self::assertSame(['CREEE', 'ERREUR', 'ERREUR', 'ERREUR', 'CREEE'], array_column($lignes, 'resultat'));
        foreach ([1, 2, 3] as $i) {
            self::assertSame("Cet établissement n'est pas dans votre périmètre.", self::textes($lignes[$i]['erreurs']));
        }
        self::assertSame(['Lycée Importé', 'PRIVE_LAIC'], [$this->fiche('2FA2GSFJP14000099')->getNom(), $this->fiche('2FA2GSFJP14000099')->getOrdre()->getCode()]);
    }

    /** RG-60, docs/12 : une fiche immatriculée ici n'est jamais modifiée ; une fiche ne change pas de direction par un import. */
    public function testFichesProtegees(): void
    {
        $ici = $this->immatriculer();
        $this->agir(Role::SuperAdmin);
        $adresse = $this->importer(self::ligne(['matricule' => (string) $ici->getMatricule(), 'nom' => 'Autre nom']), self::ligne());
        self::assertSame(['IGNOREE', 'CREEE'], array_column($this->lignes($adresse), 'resultat'));
        self::assertStringContainsString('sur la plateforme', self::textes($this->lignes($adresse)[0]['avertissements']));
        self::assertSame('Lycée Complet', $this->fiche('2FA1GSFJP14526126')->getNom());

        $adresse = $this->importer(self::ligne(['type_enseignement' => 'Polyvalent', 'natures_techniques' => 'Commercial;Industriel']));
        self::assertStringContainsString('ne transfère pas', self::textes($this->lignes($adresse)[0]['erreurs']));
    }

    /** docs/08 §6 : ancien polyvalent, venu de la DESG. */
    public function testPolyvalent(): void
    {
        $this->agir(Role::Directeur, 'DESTP');
        $this->importer(self::ligne(['type_enseignement' => 'Polyvalent', 'natures_techniques' => 'Industriel ; Commercial', 'direction_creation' => 'DESG']));
        $e = $this->fiche();
        self::assertSame(['DESTP', 'DESG'], [$e->getDirectionCourante()->getCode(), $e->getDirectionCreation()->getCode()]);
        self::assertCount(2, $e->getNatures());
        $this->agir(Role::Directeur, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$e->getId());
        self::assertFalse($this->lu('droits.modifier'), 'la direction d’origine garde la lecture');
    }

    /** Comme à l'écran : redevenu général, l'établissement n'a plus d'atelier (RG-110). */
    public function testAtelierRetireAvecLeType(): void
    {
        // Un import ne change pas la direction : ici, les deux types ont la même.
        $this->element(TypeEnseignement::class, 'GENERAL')->direction = $this->element(Direction::class, 'DESTP');
        $this->em()->flush();
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['type_enseignement' => 'Polyvalent', 'natures_techniques' => 'Commercial']));
        $fiche = $this->fiche();
        $atelier = new TypeLocal('ATELIER', 'Atelier', 'Workshop');
        $salle = new TypeLocal('SALLE_CLASSE', 'Salles de classe', 'Classrooms');
        array_map($this->em()->persist(...), [$atelier, $salle, new EtablissementLocal($fiche, $atelier, null, 2), new EtablissementLocal($fiche, $salle, null, 5)]);
        $this->em()->flush();
        $this->importer(self::ligne());
        self::assertSame('GENERAL', $this->fiche()->getTypeEnseignement()->getCode());
        self::assertSame(['SALLE_CLASSE'], $this->em()->getConnection()->executeQuery('SELECT t.code FROM etablissement_local l JOIN type_local t ON t.id = l.type_local_id')->fetchFirstColumn());
    }

    public function testAliasEtAnglais(): void
    {
        $this->em()->persist(new AliasImport('ordre', 'GOUVERNEMENTAL', 'PUBLIC'));
        $this->em()->flush();
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['ordre' => 'Gouvernemental', 'type_enseignement' => 'General', 'sous_systeme' => 'French-speaking', 'nom' => 'LycÃ©e de Buea', 'arrondissement' => 'YAOUNDE I']));
        self::assertSame(['Lycée de Buea', 'PUBLIC', 'YAOUNDE_1'], [$this->fiche()->getNom(), $this->fiche()->getOrdre()->getCode(), $this->fiche()->arrondissement?->getCode()]);
    }

    /** RG-35 : seul un établissement privé est « à compléter » sans fondateur, à l'import comme dans la recherche. */
    #[TestWith(['Public', 0])]
    #[TestWith(['Privé laïc', 1])]
    public function testFondateurAttenduDuPriveSeulement(string $ordre, int $incompletes): void
    {
        $this->agir(Role::SuperAdmin);
        $this->importer(self::ligne(['ordre' => $ordre, 'fondateur_type' => '', 'fondateur_nom' => '']));
        self::assertSame($incompletes, $this->compteurs()['A_COMPLETER'] ?? 0);
        self::assertSame(0, $this->em()->getRepository(Fondateur::class)->count());
        $this->envoyer('POST', self::ADRESSE.'/recherche', ['filtre' => ['champ' => 'A_COMPLETER', 'operateur' => 'oui']]);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame($incompletes, $this->lu('total'));
    }

    /** Une fiche incomplète le dit à l'écran, sans réclamer les pièces ; elle reste modifiable par un validateur. */
    public function testFicheACompleter(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->importer(self::ligne(['regime' => '', 'ref_creation' => '', 'date_creation' => '']));
        self::assertSame(1, $this->compteurs()['A_COMPLETER']);
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche()->getId());
        self::assertSame([['creation', 'regime'], true, 'VALIDE'], [$this->colonne('dossier.manques', 'champ'), $this->lu('droits.immatriculation'), $this->lu('statut_dossier')]);
    }

    /** CA : reprise après une coupure, sans perte ni doublon. Un message en double est sans effet. */
    public function testReprise(): void
    {
        $this->agir(Role::SuperAdmin);
        $lignes = array_map(static fn (int $i): array => self::ligne(['nom' => "Lycée $i", 'matricule' => \sprintf('2FA1GSFJP1%04d099', $i)]), range(1, 250));
        $adresse = $this->simuler(...$lignes);
        self::assertSame([250, 250], [$this->compteurs()['CREEE'], $this->lu('position')]);

        $this->envoyer('POST', "$adresse/execution");
        $traitement = self::getContainer()->get(Traitement::class);
        $lot = (int) basename($adresse);
        self::assertTrue($traitement->avancer($lot));
        self::assertSame(200, $this->em()->getRepository(Etablissement::class)->count());
        $traitement->interrompre($lot, new Message('fichier.interrompu'));

        $this->client->request('GET', $adresse);
        self::assertSame(['ECHEC', 200, ['reprendre']], [$this->lu('statut'), $this->lu('position'), $this->lu('actions')]);
        $this->consommer(); // Message resté dans la file : l'import interrompu ne repart pas tout seul.
        self::assertSame(200, $this->em()->getRepository(Etablissement::class)->count());

        $this->envoyer('POST', "$adresse/execution");
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new TraiterImport($lot));
        $this->consommer(2);
        $this->client->request('GET', $adresse);
        self::assertSame(['TERMINE', 250], [$this->lu('statut'), $this->compteurs()['CREEE']]);
        self::assertSame(250, $this->em()->getRepository(Etablissement::class)->count());
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => 'IMPORT_TERMINE']));
    }

    /** Une cause générale n'est pas la faute des lignes : l'import s'arrête, puis reprend sans rien perdre. */
    #[TestWith([2])]
    #[TestWith([7])]
    public function testPanneGenerale(int $nombre): void
    {
        $this->agir(Role::SuperAdmin);
        $lignes = array_map(static fn (int $i): array => self::ligne(['nom' => "Lycée $i", 'matricule' => \sprintf('2FA1GSFJP1%04d099', $i)]), range(1, $nombre));
        $adresse = $this->simuler(...$lignes);
        $base = $this->em()->getConnection();
        $base->executeStatement("UPDATE type_acte SET code = 'ABSENT' WHERE code = 'CREATION'");
        $this->envoyer('POST', "$adresse/execution");
        $this->consommer();
        $this->client->request('GET', $adresse);
        self::assertSame(['ECHEC', 0, ['reprendre']], [$this->lu('statut'), $this->lu('position'), $this->lu('actions')]);
        self::assertSame([], $this->lignes($adresse));

        $base->executeStatement("UPDATE type_acte SET code = 'CREATION' WHERE code = 'ABSENT'");
        $this->lancer($adresse, 'execution');
        self::assertSame($nombre, $this->compteurs()['CREEE']);
        self::assertSame(0, $this->compteurs()['ERREUR'] ?? 0);
    }

    /** Une exécution demande une simulation à jour ; un import exécuté ne se rejoue pas. */
    public function testOrdreDesEtapes(): void
    {
        $this->agir(Role::SuperAdmin);
        $adresse = $this->deposer(self::ligne());
        $this->envoyer('POST', "$adresse/execution");
        self::assertResponseStatusCodeSame(409);
        $this->envoyer('POST', "$adresse/simulation");
        $this->envoyer('POST', "$adresse/simulation");
        self::assertResponseStatusCodeSame(409, 'déjà en cours');
        $this->envoyer('PUT', "$adresse/correspondance", ['colonnes' => []]);
        self::assertResponseStatusCodeSame(409);
        $this->consommer();

        // Changer une colonne oblige à simuler de nouveau.
        $this->client->request('GET', $adresse);
        self::assertSame('regime', $this->colonne('colonnes', 'champ')[7]);
        $this->envoyer('PUT', "$adresse/correspondance", ['colonnes' => [...$this->colonne('colonnes', 'champ'), 7 => null]]);
        self::assertSame(['DEPOSE', 0], [$this->lu('statut'), $this->lu('nombre_lignes')]);
        $this->envoyer('POST', "$adresse/execution");
        self::assertResponseStatusCodeSame(409);
        $this->lancer($adresse, 'simulation');
        self::assertSame(1, $this->em()->getRepository(ImportLigne::class)->count());
        $this->lancer($adresse, 'execution');
        self::assertNull($this->fiche()->regime);
        foreach (['simulation', 'execution'] as $traitement) {
            $this->envoyer('POST', "$adresse/$traitement");
            self::assertResponseStatusCodeSame(409);
        }
    }

    /** Droit retiré pendant le traitement : rien de plus n'est écrit. */
    public function testDroitRetireEnCoursDeRoute(): void
    {
        $compte = $this->agir(Role::Directeur, 'DESG');
        $adresse = $this->simuler(self::ligne());
        $this->envoyer('POST', "$adresse/execution");
        $this->em()->getConnection()->executeStatement('UPDATE utilisateur SET actif = 0 WHERE id = ?', [$compte->getId()]);
        $this->consommer();
        $this->em()->clear();
        $lot = $this->em()->find(ImportLot::class, (int) basename($adresse));
        self::assertSame(['ECHEC', 'fichier.droit_retire'], [$lot?->getStatut()->value, $lot?->getAvertissements()[0]->cle]);
        self::assertSame(0, $this->em()->getRepository(Etablissement::class)->count());
    }

    public function testFichierSansLigne(): void
    {
        $this->agir(Role::SuperAdmin);
        $adresse = $this->deposer(self::ligne(['matricule' => 'exemple']));
        $this->envoyer('POST', "$adresse/simulation");
        $this->consommer();
        $this->client->request('GET', $adresse);
        self::assertSame(['ECHEC', ['Ce fichier ne contient aucun établissement.']], [$this->lu('statut'), $this->lu('avertissements')]);
    }

    /** RG-62 : rapport téléchargeable, avec le matricule décodé ; une valeur du fichier n'y devient pas une formule. */
    public function testRapport(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $adresse = $this->simuler(self::ligne(['nom' => '=1+1']), self::ligne(['ordre' => 'Inconnu', 'matricule' => '2FA1GSFJP14001099']));
        $this->client->request('GET', "$adresse/rapport.xlsx");
        self::assertResponseIsSuccessful();
        file_put_contents($chemin = $this->temporaire(), $this->client->getInternalResponse()->getContent());
        $feuille = IOFactory::load($chemin, readers: [IOFactory::READER_XLSX])->getActiveSheet();
        self::assertSame(['Ligne', 'Matricule', "Nom de l'établissement", 'Résultat', 'Erreurs', 'Avertissements'], \array_slice($feuille->rangeToArray('A1:F1')[0], 0, 6));
        self::assertSame(['2', self::MATRICULE, '=1+1', 'Créé'], $feuille->rangeToArray('A2:D2')[0]);
        self::assertSame(DataType::TYPE_INLINE, $feuille->getCell('C2')->getDataType());
        self::assertSame(['Oui', '2FA', '1', 'GS', 'F', 'J', 'P1', '4000', '1999'], $feuille->rangeToArray('H2:P2')[0]);
        self::assertStringContainsString('Ordre : « Inconnu »', $feuille->getCell('E3')->getValueString());
        self::assertSame(1, $this->em()->getRepository(JournalAudit::class)->count(['action' => ActionAudit::Export]));

        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        $this->client->request('GET', "$adresse/rapport.xlsx");
        file_put_contents($chemin = $this->temporaire(), $this->client->getInternalResponse()->getContent());
        self::assertStringContainsString('School ownership: “Inconnu”', IOFactory::load($chemin, readers: [IOFactory::READER_XLSX])->getActiveSheet()->getCell('E3')->getValueString());
    }

    #[TestWith([Role::Agent])]
    #[TestWith([Role::Consultation])]
    public function testRefuseSansLaPermission(Role $role): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $adresse = $this->simuler(self::ligne());
        $this->agir($role, 'DESG');
        foreach (['', '/lignes', '/rapport.xlsx'] as $suite) {
            $this->client->request('GET', $adresse.$suite);
            self::assertResponseStatusCodeSame(403, $suite);
        }
        foreach (['simulation', 'execution'] as $traitement) {
            $this->envoyer('POST', "$adresse/$traitement");
            self::assertResponseStatusCodeSame(403);
        }
        // Un autre directeur ne voit pas ce fichier.
        $this->agir(Role::Directeur, 'DESTP');
        foreach (['/lignes', '/rapport.xlsx'] as $suite) {
            $this->client->request('GET', $adresse.$suite);
            self::assertResponseStatusCodeSame(404, $suite);
        }
        $this->envoyer('POST', "$adresse/execution");
        self::assertResponseStatusCodeSame(404);
    }

    /** @return list<mixed> étapes d'import inscrites dans le journal d'audit */
    private function etapes(): array
    {
        return array_map(static fn (JournalAudit $j): mixed => $j->getApres()['etape'] ?? null, $this->em()->getRepository(JournalAudit::class)->findBy(['action' => ActionAudit::Import], ['id' => 'ASC']));
    }

    /** @return array<string, int> lignes des tables métier */
    private function nombres(bool $audit = false): array
    {
        $nombres = [];
        foreach ([Etablissement::class, Acte::class, Fondateur::class, ChefEtablissement::class, PositionGps::class, StatutHistorique::class, Direction::class] as $classe) {
            $nombres[$classe] = $this->em()->getRepository($classe)->count();
        }

        return $audit ? [...$nombres, 'audit' => $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'etablissement'])] : $nombres;
    }
}
