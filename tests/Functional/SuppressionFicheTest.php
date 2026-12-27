<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\NatureTechnique;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;

/** Suppression logique d'une fiche créée par erreur (docs/12, 27/12/2026). */
final class SuppressionFicheTest extends ApiTestCase
{
    use JeuEtablissements;

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PUBLIC');
    }

    public function testLaFicheDisparaitDesLecturesMaisResteEnBase(): void
    {
        $autre = $this->creerFiche('GENERAL/PUBLIC');
        $this->agir(Role::Responsable, 'DESG/PUBLIC');
        $this->client->request('GET', $this->adresse());
        self::assertTrue($this->lu('droits.supprimer'));

        $this->supprimer();
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(404);
        $this->envoyer('PUT', $this->adresse().'/contacts');
        self::assertResponseStatusCodeSame(404);
        $this->supprimer();
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::ADRESSE);
        self::assertSame([$autre->getId()], $this->colonne('etablissements', 'id'));
        self::assertSame(1, $this->lu('total'));

        $base = $this->em()->getConnection();
        self::assertNotNull($base->fetchOne('SELECT supprime_le FROM etablissement WHERE id = ?', [$this->fiche->getId()]));
        $apres = $base->fetchOne("SELECT apres FROM journal_audit WHERE entite = 'etablissement' AND entite_id = ? AND action = 'MODIFICATION' ORDER BY id DESC LIMIT 1", [$this->fiche->getId()]);
        self::assertStringContainsString('supprime_le', \is_string($apres) ? $apres : '');
    }

    /** La fiche reste en base avec ses liens : l'élément qu'elle utilise ne se supprime toujours pas. */
    public function testSesReferentielsRestentUtilises(): void
    {
        $this->fiche = $this->creerFiche('TECHNIQUE/PUBLIC');
        $this->agir(Role::SuperAdmin);
        $this->supprimer();
        self::assertResponseStatusCodeSame(204);
        $this->envoyer('DELETE', '/api/admin/referentiels/nature_technique/elements/'.$this->idDe(NatureTechnique::class, 'COMMERCIAL'));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('referentiel.element.utilise', $this->lu('cle'));
    }

    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 204])]
    #[TestWith([Role::Directeur, 'DESG', 204])]
    #[TestWith([Role::Agent, 'DESG', 403])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Directeur, '*', 403])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    #[TestWith([Role::Responsable, 'DESG/PRIVE', 404])]
    public function testAcces(Role $role, string $perimetre, int $statut): void
    {
        $this->agir($role, $perimetre);
        if (404 !== $statut) {
            $this->client->request('GET', $this->adresse());
            self::assertSame(204 === $statut, $this->lu('droits.supprimer'));
        }
        $this->supprimer();
        self::assertResponseStatusCodeSame($statut);
    }

    public function testRefusePourUnCompteEtablissement(): void
    {
        $this->agirPourEtablissement($this->fiche);
        $this->supprimer();
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnEtablissementImmatriculeNeSeSupprimePas(): void
    {
        $this->forcer($this->fiche, "matricule = 'ESSAI', numero_ordre = 12");
        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', $this->adresse());
        self::assertFalse($this->lu('droits.supprimer'));
        $this->supprimer();
        self::assertResponseStatusCodeSame(409);
        self::assertSame('etablissement.immatricule', $this->lu('cle'));

        // La base le refuse aussi.
        $this->expectException(DriverException::class);
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET supprime_le = NOW() WHERE id = '.$this->fiche->getId());
    }

    private function supprimer(): void
    {
        $this->envoyer('DELETE', $this->adresse());
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId();
    }
}
