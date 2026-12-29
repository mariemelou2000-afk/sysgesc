<?php

declare(strict_types=1);

namespace App\Tests;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * De vrais processus en concurrence. Leurs écritures sont définitives : ces tests ont leur propre base,
 * refaite à chaque fois, et n'utilisent pas l'annulation automatique des autres tests.
 */
trait BaseSimultanee
{
    private string $file;

    /** À appeler avant parent::setUp(). */
    private function ouvrirBase(): void
    {
        $this->file = (string) getenv('TEST_TOKEN');
        putenv("TEST_TOKEN={$this->file}_simultane");
        $_SERVER['TEST_TOKEN'] = $_ENV['TEST_TOKEN'] = "{$this->file}_simultane";
        StaticDriver::setKeepStaticConnections(false);
        $this->console('doctrine:database:drop', '--force', '--if-exists');
        $this->console('doctrine:database:create');
        $this->console('doctrine:migrations:migrate', '--no-interaction');
    }

    /** À appeler avant parent::tearDown(). */
    private function supprimerBase(): void
    {
        $this->em()->getConnection()->close();
        $this->console('doctrine:database:drop', '--force', '--if-exists');
    }

    /** À appeler après parent::tearDown(). */
    private function reprendreBase(): void
    {
        StaticDriver::setKeepStaticConnections(true);
        putenv("TEST_TOKEN={$this->file}");
        $_SERVER['TEST_TOKEN'] = $_ENV['TEST_TOKEN'] = $this->file;
    }

    /**
     * Chaque commande écrit « prêt », puis attend une ligne : le départ est donné à toutes en même temps.
     *
     * @param list<list<string>> $commandes
     *
     * @return list<list<string>> lignes écrites ensuite par chacune
     */
    private function ensemble(array $commandes): array
    {
        $depart = new InputStream();
        $processus = [];
        foreach ($commandes as $commande) {
            $p = $this->php('bin/console', '--env=test', ...$commande);
            $p->setInput($depart);
            $p->start();
            $processus[] = $p;
        }
        foreach ($processus as $p) {
            $p->waitUntil(static fn (string $type, string $sortie): bool => str_contains($sortie, 'prêt'));
        }
        $depart->write(str_repeat("partez\n", 2));
        $depart->close();

        return array_map(static function (Process $p): array {
            self::assertSame(0, $p->wait(), $p->getErrorOutput().$p->getOutput());

            return \array_slice(preg_split('/\R/', trim($p->getOutput())) ?: [], 1);
        }, $processus);
    }

    private function console(string ...$commande): void
    {
        $this->php('bin/console', '--env=test', '--quiet', ...$commande)->mustRun();
    }

    private function php(string ...$commande): Process
    {
        return new Process([\PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=0', ...$commande], \dirname(__DIR__), ['TEST_TOKEN' => "{$this->file}_simultane", 'APP_ENV' => 'test', 'XDEBUG_MODE' => 'off'], timeout: 120);
    }
}
