<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\EtablissementCommodite;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\Media;
use App\Etablissement\Entity\PieceJointe;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\SourcePosition;
use App\Fichier\FichierDepose;
use App\Notification\Entity\Notification;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\RechercheEtablissements;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypePiece;
use App\Referentiel\TypeValeur;
use App\Tests\ApiTestCase;
use App\Tests\JeuClasses;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** US-064 : indicateur de complétude et rappels (RG-53, RG-01). */
final class CompletudeTest extends ApiTestCase
{
    use JeuClasses;

    private Etablissement $fiche;
    private Utilisateur $compte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->creerNiveaux();
        foreach (['LOGO' => true, 'COUVERTURE' => true, 'GALERIE' => false] as $code => $unique) {
            $categorie = new CategorieMedia($code, $code, $code);
            $categorie->unique = $unique;
            $this->em()->persist($categorie);
        }
        $source = new Commodite('SOURCE', 'Source', 'Source', TypeValeur::Nombre);
        $source->siCommodite = $eau = new Commodite('EAU', 'Eau', 'Water', TypeValeur::Booleen);
        array_map($this->em()->persist(...), [$eau, $source, new TypePiece('DIPLOME_FONDATEUR', 'Diplôme', 'Diploma')]);
        $this->fiche = $this->creerFiche('GENERAL/PRIVE_LAIC');
        $this->fiche->sousSysteme = $this->element(SousSysteme::class, 'FRANCOPHONE');
        $this->em()->flush();
        $this->forcer($this->fiche, "matricule = '2FA1234567', statut_dossier = 'VALIDE'");
        $this->compte = $this->agirPourEtablissement($this->fiche);
    }

    /** CA : pourcentage calculé, à poids égal, jamais bloquant. */
    public function testPourcentage(): void
    {
        self::assertSame([0, []], $this->completude());
        self::assertSame(10, $this->lu('completude.galerie_minimum'));

        $this->photos('LOGO', 1);
        $this->photos('COUVERTURE', 1, 'REJETE');
        $this->photos('GALERIE', 9);
        self::assertSame([12, ['LOGO']], $this->completude(), 'une photo compte dès son dépôt, sauf si elle est rejetée');
        $this->photos('GALERIE', 1);
        $this->photos('COUVERTURE', 1);
        self::assertSame([37, ['LOGO', 'COUVERTURE', 'GALERIE']], $this->completude());

        $this->repondre('EAU', true);
        self::assertSame(37, $this->completude()[0], 'la source reste à renseigner');
        $this->repondre('SOURCE', 0);
        $this->position();
        $this->em()->persist(new ClasseOuverte($this->fiche, $this->element(Niveau::class, '6EME'), null, null));
        $this->em()->persist(new ChefEtablissement($this->fiche, 'Chef', new \DateTimeImmutable('2020-01-01')));
        $this->em()->flush();
        self::assertSame(75, $this->completude()[0], 'une position proposée ne compte pas encore');
        ($this->em()->getRepository(PositionGps::class)->findOneBy([]) ?? self::fail('Position absente.'))->valider($this->compte, new \DateTimeImmutable());
        $this->em()->flush();
        self::assertSame(87, $this->completude()[0], 'la devise manque');
        $this->fiche->devise = 'Discipline, Travail, Succès';
        $this->em()->flush();
        self::assertSame(100, $this->completude()[0]);

        // Le diplôme ne concerne qu'un fondateur personne physique.
        $fondateur = new Fondateur($this->fiche);
        $fondateur->definirPersonneMorale('Groupe', null);
        $this->em()->persist($fondateur);
        $this->em()->flush();
        self::assertSame(100, $this->completude()[0]);
        ($this->em()->getRepository(Fondateur::class)->findOneBy([]) ?? self::fail('Fondateur absent.'))->definirPersonnePhysique('Fondateur', null, null);
        $this->em()->flush();
        self::assertSame(88, $this->completude()[0]);
        $ordre = 'ordre_id = (SELECT id FROM ordre WHERE code = ';
        $this->forcer($this->fiche, $ordre."'PUBLIC')");
        self::assertSame(100, $this->completude()[0], "l'État n'a pas de diplôme à fournir");
        $this->forcer($this->fiche, $ordre."'PRIVE_LAIC')");
        $this->em()->persist(new PieceJointe($this->fiche, $this->element(TypePiece::class, 'DIPLOME_FONDATEUR'), new FichierDepose('a.pdf', 'a.pdf', 1, 'application/pdf', str_repeat('0', 64)), $this->compte, new \DateTimeImmutable()));
        $this->em()->flush();
        self::assertSame(100, $this->completude()[0]);
    }

    public function testRienAvantLeMatricule(): void
    {
        $this->relireTout();
        $brouillon = $this->creerFiche(nom: 'Brouillon');
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$brouillon->getId());
        self::assertNull($this->lu('completude'));
    }

    /** Elle dit s'il y a un chef et ce qu'est le fondateur : réservée à qui voit ces données. */
    public function testReserveeAuxDonneesPersonnelles(): void
    {
        foreach ([[Role::Agent, true], [Role::Consultation, false]] as [$role, $visible]) {
            $this->agir($role, 'DESG');
            $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
            self::assertResponseIsSuccessful();
            self::assertSame($visible, null !== $this->lu('completude'), $role->value);
        }
    }

    /** CA : un rappel par semaine au maximum, tant que le profil est incomplet. */
    public function testRappelHebdomadaire(): void
    {
        $this->creerUtilisateur('agent@minesec.test');
        self::assertSame(0, $this->rappeler(), 'compte créé aujourd\'hui');
        $this->vieillir(7);
        self::assertSame(1, $this->rappeler());
        self::assertSame(0, $this->rappeler());
        $rappels = $this->em()->getRepository(Notification::class)->findAll();
        self::assertSame([['RAPPEL_PHOTOS', $this->compte->getId(), '/etablissements/'.$this->fiche->getId()]], array_map(static fn (Notification $n): array => [$n->getType(), $n->getDestinataire()->getId(), $n->getLien()], $rappels));
        self::assertSame(['%nom%' => 'Lycée de Test', '%pourcentage%' => '0'], $rappels[0]->getRemplacements());

        $this->vieillir(6);
        self::assertSame(0, $this->rappeler());
        $this->vieillir(7);
        self::assertSame(1, $this->rappeler());
    }

    /** Ni compte sans accès, ni ce qui dépend d'un agent. */
    public function testPasDeRappelInutile(): void
    {
        $this->vieillir(30);
        $this->relireTout();
        $this->forcer($this->fiche, "statut_dossier = 'A_VALIDER'");
        self::assertSame(0, $this->rappeler(), 'dossier en cours d\'examen');
        $this->forcer($this->fiche, "statut_dossier = 'VALIDE'");
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET statut_id = (SELECT id FROM statut_etablissement WHERE code = 'CLANDESTIN')");
        self::assertSame(0, $this->rappeler(), 'accès fermé');
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET statut_id = (SELECT id FROM statut_etablissement WHERE code = 'OUVERT_FONCTIONNEL')");

        // Tout ce qui reste attend un agent : la position proposée, le sous-système, le diplôme.
        $this->em()->refresh($this->fiche);
        $this->fiche->sousSysteme = null;
        $this->fiche->devise = 'Devise';
        foreach (['LOGO' => 1, 'COUVERTURE' => 1, 'GALERIE' => 10] as $code => $nombre) {
            $this->photos($code, $nombre);
        }
        $this->repondre('EAU', false);
        $fondateur = new Fondateur($this->fiche);
        $fondateur->definirPersonnePhysique('Fondateur', null, null);
        array_map($this->em()->persist(...), [$fondateur, new ChefEtablissement($this->fiche, 'Chef', new \DateTimeImmutable('2020-01-01'))]);
        $position = $this->position();
        self::assertSame(0, $this->rappeler());

        // Rejetée, la position dépend de nouveau de lui.
        $this->em()->getConnection()->executeStatement("UPDATE position_gps SET statut = 'REJETEE' WHERE id = ".$position->getId());
        self::assertSame(1, $this->rappeler());

        // La devise suffit à rappeler.
        $this->em()->getConnection()->executeStatement("UPDATE position_gps SET statut = 'EN_ATTENTE'");
        $this->forcer($this->fiche, 'devise = NULL');
        $this->vieillir(7);
        $this->relireTout();
        self::assertSame(1, $this->rappeler());
    }

    /** @return array{int, list<mixed>} pourcentage affiché et éléments faits */
    private function completude(): array
    {
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertResponseIsSuccessful();
        $this->relireTout();
        $pourcentage = $this->lu('completude.pourcentage');
        $this->verifierRecherche($pourcentage, $this->colonne('completude.elements'), $this->colonne('completude.elements', 'fait'));
        $faits = array_filter($this->colonne('completude.elements', 'fait'));

        return [\is_int($pourcentage) ? $pourcentage : self::fail('Pourcentage absent.'), array_values(array_intersect_key($this->colonne('completude.elements'), $faits))];
    }

    /**
     * La recherche calcule la même complétude dans la base (US-091).
     *
     * @param list<mixed> $codes
     * @param list<mixed> $faits
     */
    private function verifierRecherche(mixed $pourcentage, array $codes, array $faits): void
    {
        $admin = $this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => 'super@minesec.test']) ?? $this->creerUtilisateur('super@minesec.test', role: Role::SuperAdmin);
        $recherche = self::getContainer()->get(RechercheEtablissements::class);
        $page = $recherche->page(new DemandeRecherche('Lycée', ['champ' => 'COMPLETUDE', 'operateur' => 'egal', 'valeur' => $pourcentage], colonnes: ['COMPLETUDE']), $admin);
        self::assertSame([['COMPLETUDE' => $pourcentage]], array_column($page['lignes'], 'valeurs'), (string) json_encode($page));
        foreach (['LOGO', 'COUVERTURE', 'GALERIE', 'POSITION', 'CLASSES', 'COMMODITES', 'DEVISE', 'CHEF', 'DIPLOME'] as $code) {
            $rang = array_search($code, $codes, true);
            $manque = false !== $rang && false === $faits[$rang];
            self::assertSame($manque ? 1 : 0, $recherche->page(new DemandeRecherche('Lycée', ['champ' => 'CHAMPS_MANQUANTS', 'operateur' => 'un', 'valeur' => [$code]]), $admin)['total'], $code);
        }
    }

    /** Requêtes et commandes vident la mémoire de Doctrine : les objets du test doivent la suivre. */
    private function relireTout(): void
    {
        // D'abord le compte : relire() vide aussi cette mémoire.
        $this->compte = $this->relire('etablissement@minesec.test');
        $this->fiche = $this->em()->find(Etablissement::class, $this->fiche->getId()) ?? self::fail('Fiche absente.');
    }

    private function photos(string $categorie, int $nombre, string $statut = 'EN_ATTENTE'): void
    {
        $photo = new FichierDepose('medias/a.png', 'a.png', 1, 'image/png', str_repeat('0', 64));
        for ($i = 0; $i < $nombre; ++$i) {
            $media = new Media($this->fiche, $this->element(CategorieMedia::class, $categorie), $photo, $photo, null, $this->compte, new \DateTimeImmutable());
            if ('REJETE' === $statut) {
                $media->traiter('Floue', $this->compte, new \DateTimeImmutable());
            }
            $this->em()->persist($media);
        }
        $this->em()->flush();
    }

    private function repondre(string $commodite, bool|int $valeur): void
    {
        $reponse = new EtablissementCommodite($this->fiche, $this->element(Commodite::class, $commodite));
        $reponse->repondre($valeur);
        $this->em()->persist($reponse);
        $this->em()->flush();
    }

    private function position(): PositionGps
    {
        $position = new PositionGps($this->fiche, '3.866700', '11.516700', SourcePosition::Etablissement, $this->compte, new \DateTimeImmutable());
        $this->em()->persist($position);
        $this->em()->flush();

        return $position;
    }

    /** Comptes et rappels reculent de quelques jours. */
    private function vieillir(int $jours): void
    {
        foreach (['utilisateur', 'notification'] as $table) {
            $this->em()->getConnection()->executeStatement("UPDATE $table SET cree_le = DATE_SUB(UTC_TIMESTAMP(), INTERVAL $jours DAY)");
        }
    }

    private function rappeler(): int
    {
        \assert(null !== self::$kernel);
        $commande = new CommandTester((new Application(self::$kernel))->find('app:compte-etablissement:rappeler-profils'));
        $commande->execute([]);
        $commande->assertCommandIsSuccessful();
        $this->relireTout();

        return 1 === preg_match('/(\d+)\./', $commande->getDisplay(), $lu) ? (int) $lu[1] : self::fail($commande->getDisplay());
    }
}
