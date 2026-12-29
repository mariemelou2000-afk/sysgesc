<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\Entity\RegleCodeType;
use App\Etablissement\StatutDossier;
use App\Referentiel\Entity\TypeEnseignement;
use App\Tests\ApiTestCase;
use App\Tests\BaseSimultanee;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;

/**
 * US-041 (E05) : de vrais processus se disputent la séquence. Voir BaseSimultanee.
 */
final class ValidationsSimultaneesTest extends ApiTestCase
{
    use BaseSimultanee;
    use JeuEtablissements;

    protected function setUp(): void
    {
        $this->ouvrirBase();
        parent::setUp();
        $this->creerListes();
    }

    protected function tearDown(): void
    {
        $this->supprimerBase();
        parent::tearDown();
        $this->reprendreBase();
    }

    /** CA : deux validations simultanées réussissent ; 50 validations concurrentes donnent 50 matricules distincts et consécutifs. */
    public function testMatriculesDistinctsEtConsecutifs(): void
    {
        $this->em()->persist(new RegleCodeType($this->element(TypeEnseignement::class, 'GENERAL'), '', 'GS'));
        $this->em()->getConnection()->executeStatement('UPDATE sequence_matricule SET initialisee = 1, derniere_valeur = 100');
        $compte = (int) $this->delimiter($this->creerUtilisateur('validateur@minesec.test', role: Role::Directeur), 'DESG')->getId();

        $this->validerEnMemeTemps($compte, 101, validateurs: 2, fichesChacun: 1);
        // Dix processus, et non cinquante, pour ne pas saturer le poste : dix validations sont toujours en attente du verrou.
        $this->validerEnMemeTemps($compte, 103, validateurs: 10, fichesChacun: 5);
    }

    private function validerEnMemeTemps(int $compte, int $premier, int $validateurs, int $fichesChacun): void
    {
        $dernier = $premier + $validateurs * $fichesChacun - 1;
        $ids = [];
        for ($i = $premier; $i <= $dernier; ++$i) {
            $fiche = $this->creerFicheComplete(nom: "Lycée $i");
            $fiche->getDossier()->setStatut(StatutDossier::AValider);
            $ids[] = (string) $fiche->getId();
        }
        $this->em()->flush();

        $processus = $this->ensemble(array_map(static fn (array $lot): array => ['essai:valider', (string) $compte, ...$lot], array_chunk($ids, max(1, $fichesChacun))));

        $matricules = [];
        foreach ($processus as $lignes) {
            array_push($matricules, ...$lignes);
        }
        $attendus = array_map(static fn (int $numero): string => \sprintf('2FA1GSFJP1%04d126', $numero), range($premier, $dernier));
        sort($matricules);
        self::assertSame($attendus, $matricules);
        $base = $this->em()->getConnection();
        self::assertSame($attendus, $base->fetchFirstColumn('SELECT matricule FROM etablissement WHERE numero_ordre >= ? ORDER BY numero_ordre', [$premier]));
        self::assertEquals($dernier, $base->fetchOne('SELECT derniere_valeur FROM sequence_matricule'));
    }
}
