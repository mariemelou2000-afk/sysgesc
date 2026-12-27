<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Fichier\FichierDepose;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** US-032 : RG-02, RG-04, RG-06. */
final class ActesTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuEtablissements;

    private const array CREATION = ['reference' => ' N° 12/MINESEC ', 'date' => '2001-09-03'];
    private const array OUVERTURE = ['reference' => 'N° 45/MINESEC', 'date' => '2001-09-03'];
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PUBLIC');
    }

    /** Un dossier s'enregistre incomplet ; chaque acte se corrige ensuite, sans jamais en créer un second. */
    public function testCreationPuisOuverture(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire([]);
        self::assertSame([], $this->lu('actes'));

        $this->ecrire(['creation' => self::CREATION]);
        self::assertSame(['N° 12/MINESEC'], $this->colonne('actes', 'reference'));
        $id = $this->colonne('actes', 'id');

        $this->ecrire(['creation' => ['reference' => 'N° 13', 'objet' => 'Corrigé', ...\array_slice(self::CREATION, 1)], 'ouverture' => self::OUVERTURE]);
        self::assertSame(['CREATION', 'OUVERTURE'], array_column($this->colonne('actes', 'type'), 'code'));
        self::assertSame(['N° 13', 'N° 45/MINESEC'], $this->colonne('actes', 'reference'));
        self::assertSame($id[0], $this->colonne('actes', 'id')[0]);
        $acte = $this->em()->getRepository(Acte::class)->findOneBy(['reference' => 'N° 13']);
        self::assertSame('DESG', $acte?->getDirectionSaisie()->getCode());
    }

    /**
     * @param array<string, mixed>  $saisie
     * @param array<string, string> $refus
     */
    #[TestWith([['creation' => ['reference' => 'N° 1']], ['creation.date' => 'referentiel.requis']])]
    #[TestWith([['ouverture' => ['date' => '2001-09-03']], ['ouverture.reference' => 'referentiel.requis']])]
    #[TestWith([['creation' => ['reference' => 'N° 1', 'date' => '2026-12-28']], ['creation.date' => 'date.future']])]
    #[TestWith([['creation' => ['reference' => 'N° 1', 'date' => '2001-02-30']], ['creation.date' => 'date.invalide']])]
    #[TestWith([['creation' => self::CREATION, 'ouverture' => ['reference' => 'N° 2', 'date' => '2001-09-02']], ['ouverture.date' => 'acte.ouverture_avant_creation']])]
    #[TestWith([['extensions' => [['reference' => 'N° 3']]], ['extensions[0].date' => 'referentiel.requis', 'extensions[0].type_extension' => 'referentiel.requis']])]
    #[TestWith([['creation' => [...self::CREATION, 'piece' => 999999]], ['creation.piece' => 'referentiel.valeur_inconnue']])]
    #[TestWith([['extensions' => [['id' => 999999]]], ['extensions[0]' => 'referentiel.valeur_inconnue']])]
    public function testRefusDeSaisie(array $saisie, array $refus): void
    {
        self::mockTime('2026-12-27 12:00:00 UTC');
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', $this->adresse(), $saisie);
        $this->verifierRefus($refus);
        self::assertSame(0, $this->em()->getRepository(Acte::class)->count());
    }

    /** RG-05 : un scan envoyé avant que la référence et la date soient connues ne bloque pas l'étape. */
    public function testUnePieceSeuleNeFaitPasUnActe(): void
    {
        $piece = new PieceJointe($this->fiche, $this->element(TypePiece::class, 'ARRETE_CREATION'), new FichierDepose('x.pdf', 'x.pdf', 1, 'application/pdf', str_repeat('0', 64)), $this->creerUtilisateur(), new \DateTimeImmutable());
        $this->em()->persist($piece);
        $this->em()->flush();

        $this->agir(Role::Agent, 'DESG');
        $ouverture = ['reference' => 'N° 45/MINESEC', 'date' => '2002-09-02'];
        $this->ecrire(['creation' => ['piece' => $piece->getId()], 'ouverture' => $ouverture]);
        self::assertSame(['N° 45/MINESEC'], $this->colonne('actes', 'reference'));
        self::assertSame([$piece->getId()], $this->colonne('pieces', 'id'));

        $this->ecrire(['creation' => [...self::CREATION, 'piece' => $piece->getId()], 'ouverture' => $ouverture]);
        self::assertSame([$piece->getId(), null], $this->colonne('actes', 'piece'));
    }

    public function testUnActeEnregistreNeSEffacePas(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire(['creation' => self::CREATION]);
        $this->envoyer('PUT', $this->adresse(), []);
        $this->verifierRefus(['creation.reference' => 'referentiel.requis', 'creation.date' => 'referentiel.requis']);
    }

    /** CA : extensions multiples listées chronologiquement. */
    public function testExtensions(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $cycle = $this->idDe(TypeExtension::class, 'NOUVEAU_CYCLE');
        $autre = $this->idDe(TypeExtension::class, 'AUTRE');
        $actes = ['creation' => self::CREATION, 'ouverture' => self::OUVERTURE];
        $this->ecrire([...$actes, 'extensions' => [
            ['type_extension' => $cycle, 'reference' => 'E2015', 'date' => '2015-01-10'],
            ['type_extension' => $autre, 'reference' => 'E2008', 'date' => '2008-01-10'],
        ]]);
        self::assertSame(['N° 12/MINESEC', 'N° 45/MINESEC', 'E2008', 'E2015'], $this->colonne('actes', 'reference'));
        self::assertSame([false, false, false, true], $this->colonne('actes', 'a_appliquer'));

        // Une extension absente de l'envoi reste ; une extension citée est corrigée.
        $id = $this->colonne('actes', 'id')[2];
        $this->ecrire([...$actes, 'extensions' => [['id' => $id, 'type_extension' => $cycle, 'reference' => 'E2018', 'date' => '2018-01-10']]]);
        self::assertSame(['N° 12/MINESEC', 'N° 45/MINESEC', 'E2015', 'E2018'], $this->colonne('actes', 'reference'));

        $this->em()->getConnection()->executeStatement("UPDATE acte SET applique = 1 WHERE reference = 'E2018'");
        $this->em()->clear();
        $this->envoyer('PUT', $this->adresse(), [...$actes, 'extensions' => [['id' => $id, 'type_extension' => $cycle, 'reference' => 'X', 'date' => '2018-01-10']]]);
        $this->verifierRefus(['extensions[0]' => 'acte.applique']);
    }

    /** Décision du 27/12/2026 : l'écran avertit, le serveur accepte (arrêtés anciens mal datés). */
    public function testExtensionAvantLaCreationAcceptee(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire(['creation' => self::CREATION, 'extensions' => [
            ['type_extension' => $this->idDe(TypeExtension::class, 'AUTRE'), 'reference' => 'E1999', 'date' => '1999-01-10'],
        ]]);
        self::assertSame(['E1999', 'N° 12/MINESEC'], $this->colonne('actes', 'reference'));
    }

    /** RG-45 : le passage au polyvalent n'est pas une extension ordinaire. */
    public function testPassageAuPolyvalentRefuse(): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/options');
        self::assertSame(['NOUVEAU_CYCLE', 'AUTRE'], $this->colonne('types_extension'));
        $this->envoyer('PUT', $this->adresse(), ['extensions' => [
            ['type_extension' => $this->idDe(TypeExtension::class, 'AJOUT_ENSEIGNEMENT_TECHNIQUE'), 'reference' => 'E1', 'date' => '2015-01-10'],
        ]]);
        $this->verifierRefus(['extensions[0].type_extension' => 'acte.passage_polyvalent']);
    }

    /** CA : un seul acte de création, garanti par la base. */
    public function testUnSeulActeDeCreationEnBase(): void
    {
        $type = $this->element(TypeActe::class, 'CREATION');
        foreach (['A', 'B'] as $reference) {
            $this->em()->persist(new Acte($this->fiche, $type, null, $this->directions['DESG'], $reference, new \DateTimeImmutable('2001-09-03'), null, null));
        }
        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->flush();
    }

    public function testPieceDeLActe(): void
    {
        $autre = $this->creerFiche('GENERAL/PUBLIC', 'Autre');
        $agent = $this->creerUtilisateur();
        $pieces = array_map(fn (Etablissement $e): PieceJointe => new PieceJointe(
            $e, $this->element(TypePiece::class, 'ARRETE_CREATION'), new FichierDepose('x.pdf', 'x.pdf', 1, 'application/pdf', str_repeat('0', 64)), $agent, new \DateTimeImmutable(),
        ), [$this->fiche, $autre]);
        array_map($this->em()->persist(...), $pieces);
        $this->em()->flush();

        $this->agir(Role::Agent, 'DESG');
        $this->ecrire(['creation' => [...self::CREATION, 'piece' => $pieces[0]->getId()]]);
        self::assertSame([$pieces[0]->getId()], $this->colonne('actes', 'piece'));
        $this->envoyer('PUT', $this->adresse(), ['creation' => [...self::CREATION, 'piece' => $pieces[1]->getId()]]);
        $this->verifierRefus(['creation.piece' => 'referentiel.valeur_inconnue']);
    }

    #[TestWith([Role::Agent, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Directeur, '*', 403])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    public function testAcces(Role $role, string $perimetre, int $statut): void
    {
        $this->agir($role, $perimetre);
        $this->envoyer('PUT', $this->adresse(), ['creation' => self::CREATION]);
        self::assertResponseStatusCodeSame($statut);
    }

    public function testCompteEtablissementLitSansModifier(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire(['creation' => self::CREATION]);
        $this->agirPourEtablissement($this->fiche);
        $this->envoyer('PUT', $this->adresse(), ['creation' => self::CREATION]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
        self::assertSame(['N° 12/MINESEC'], $this->colonne('actes', 'reference'));
    }

    /** @param array<string, mixed> $saisie */
    private function ecrire(array $saisie): void
    {
        $this->envoyer('PUT', $this->adresse(), $saisie);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/actes';
    }
}
