<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\Entity\RegleCodeType;
use App\Etablissement\StatutDossier;
use App\Referentiel\Entity\TypeEnseignement;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * US-041 (E05) : de vrais processus se disputent la séquence. Leurs écritures sont définitives : ce test a sa propre
 * base, refaite à chaque fois, et n'utilise pas l'annulation automatique des autres tests.
 */
final class ValidationsSimultaneesTest extends ApiTestCase
{
    use JeuEtablissements;

    private string $file;

    protected function setUp(): void
    {
        $this->file = (string) getenv('TEST_TOKEN');
        putenv("TEST_TOKEN={$this->file}_simultane");
        $_SERVER['TEST_TOKEN'] = $_ENV['TEST_TOKEN'] = "{$this->file}_simultane";
        StaticDriver::setKeepStaticConnections(false);
        $this->console('doctrine:database:drop', '--force', '--if-exists');
        $this->console('doctrine:database:create');
        $this->console('doctrine:migrations:migrate', '--no-interaction');
        parent::setUp();
        $this->creerListes();
    }

    protected function tearDown(): void
    {
        $this->em()->getConnection()->close();
        $this->console('doctrine:database:drop', '--force', '--if-exists');
        parent::tearDown();
        StaticDriver::setKeepStaticConnections(true);
        putenv("TEST_TOKEN={$this->file}");
        $_SERVER['TEST_TOKEN'] = $_ENV['TEST_TOKEN'] = $this->file;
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

        $depart = new InputStream();
        $processus = [];
        foreach (array_chunk($ids, max(1, $fichesChacun)) as $lot) {
            $p = $this->php('bin/console', '--env=test', 'essai:valider', (string) $compte, ...$lot);
            $p->setInput($depart);
            $p->start();
            $processus[] = $p;
        }
        foreach ($processus as $p) {
            $p->waitUntil(static fn (string $type, string $sortie): bool => str_contains($sortie, 'prêt'));
        }
        // Tous sont prêts : le départ est donné à tous en même temps.
        $depart->write(str_repeat("partez\n", 2));
        $depart->close();

        $matricules = [];
        foreach ($processus as $p) {
            self::assertSame(0, $p->wait(), $p->getErrorOutput().$p->getOutput());
            array_push($matricules, ...\array_slice(preg_split('/\R/', trim($p->getOutput())) ?: [], 1));
        }
        $attendus = array_map(static fn (int $numero): string => \sprintf('2FA1GSFJP1%04d126', $numero), range($premier, $dernier));
        sort($matricules);
        self::assertSame($attendus, $matricules);
        $base = $this->em()->getConnection();
        self::assertSame($attendus, $base->fetchFirstColumn('SELECT matricule FROM etablissement WHERE numero_ordre >= ? ORDER BY numero_ordre', [$premier]));
        self::assertEquals($dernier, $base->fetchOne('SELECT derniere_valeur FROM sequence_matricule'));
    }

    private function console(string ...$commande): void
    {
        $this->php('bin/console', '--env=test', '--quiet', ...$commande)->mustRun();
    }

    private function php(string ...$commande): Process
    {
        return new Process([\PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=0', ...$commande], \dirname(__DIR__, 2), ['TEST_TOKEN' => "{$this->file}_simultane", 'APP_ENV' => 'test', 'XDEBUG_MODE' => 'off'], timeout: 120);
    }
}
