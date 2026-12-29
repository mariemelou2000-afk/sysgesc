<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeExtension;
use App\Tests\ApiTestCase;
use App\Tests\BaseSimultanee;
use App\Tests\JeuExtensions;
use App\Utilisateur\Role;

/** US-070, US-071 : deux responsables appliquent la même extension au même moment ; un seul y parvient. */
final class ApplicationsSimultaneesTest extends ApiTestCase
{
    use BaseSimultanee;
    use JeuExtensions;

    protected function setUp(): void
    {
        $this->ouvrirBase();
        parent::setUp();
        $this->creerExtensions();
    }

    protected function tearDown(): void
    {
        $this->supprimerBase();
        parent::tearDown();
        $this->reprendreBase();
    }

    public function testUneSeuleApplication(): void
    {
        $fiche = $this->immatriculer();
        $this->appliquerDeuxFois($this->acte($fiche, 'NOUVEAU_CYCLE'), 'DESG');
        $this->appliquerDeuxFois($this->acte($fiche, 'AJOUT_ENSEIGNEMENT_TECHNIQUE'), 'DESTP');

        $base = $this->em()->getConnection();
        self::assertEquals(1, $base->fetchOne('SELECT COUNT(*) FROM transfert_direction'));
        self::assertEquals(['POLYVALENT', 'DESTP', 'DEUX_CYCLES'], $base->fetchNumeric('SELECT t.code, d.code, c.code FROM etablissement e JOIN type_enseignement t ON t.id = e.type_enseignement_id JOIN direction d ON d.id = e.direction_courante_id JOIN cycle c ON c.id = e.cycle_id'));
    }

    private function appliquerDeuxFois(int $acte, string $direction): void
    {
        $commandes = [];
        foreach ([1, 2] as $rang) {
            $compte = $this->delimiter($this->creerUtilisateur("$direction$rang@minesec.test", role: Role::Responsable), $direction);
            $commandes[] = ['essai:appliquer', (string) $compte->getId(), (string) $acte];
        }
        $resultats = array_merge(...$this->ensemble($commandes));
        sort($resultats);
        self::assertSame(['appliquée', 'extension.deja_appliquee'], $resultats);
    }

    private function acte(Etablissement $fiche, string $type): int
    {
        $piece = $this->em()->find(PieceJointe::class, $this->piece($fiche));
        $acte = new Acte($fiche, $this->element(TypeActe::class, 'EXTENSION'), $this->element(TypeExtension::class, $type), $fiche->getDirectionCourante(), $type, new \DateTimeImmutable('2026-12-01'), null, $piece);
        $passage = 'NOUVEAU_CYCLE' !== $type;
        $acte->cibler($passage ? null : $this->element(Cycle::class, 'DEUX_CYCLES'), null, $passage ? [$this->element(NatureTechnique::class, 'INDUSTRIEL')] : []);
        $this->em()->persist($acte);
        $this->em()->flush();

        return (int) $acte->getId();
    }
}
