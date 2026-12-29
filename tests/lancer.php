<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * Toute la suite PHP, un processus par fichier, plusieurs à la fois (« composer test »).
 * Chaque file a sa base (sysgesc_test, sysgesc_test_2…) et son cache : les tests ne se gênent pas.
 * TESTS_FILES=1 pour tout lancer l'un après l'autre.
 */
require dirname(__DIR__).'/vendor/autoload.php';

$racine = dirname(__DIR__);
$files = max(1, (int) (getenv('TESTS_FILES') ?: min(4, (int) (getenv('NUMBER_OF_PROCESSORS') ?: 2))));
// opcache divise la durée par deux ; il est désactivé par défaut hors du serveur web.
$php = [\PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=0'];
$lancer = static function (int $file, string ...$commande) use ($php, $racine): Process {
    $processus = new Process([...$php, ...$commande], $racine, ['TEST_TOKEN' => 1 === $file ? '' : "_$file", 'APP_ENV' => 'test', 'XDEBUG_MODE' => 'off'], timeout: 600);
    $processus->start();

    return $processus;
};

foreach ([['doctrine:database:create', '--if-not-exists'], ['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration']] as $commande) {
    $preparations = [];
    for ($file = 1; $file <= $files; ++$file) {
        $preparations[] = $lancer($file, 'bin/console', ...$commande, ...['--env=test']);
    }
    foreach ($preparations as $preparation) {
        if (0 !== $preparation->wait()) {
            fwrite(\STDERR, $preparation->getOutput().$preparation->getErrorOutput());
            exit(1);
        }
    }
}

// Les plus longs d'abord, pour que les files finissent ensemble.
$recette = in_array('--recette', $argv, true); // « composer test:recette » : les scénarios de docs/11 (US-084)
$attente = [...(glob($racine.($recette ? '/tests/Recette' : '/tests/Functional').'/*Test.php') ?: [])];
usort($attente, static fn (string $a, string $b): int => filesize($b) <=> filesize($a));
if (!$recette) {
    array_unshift($attente, $racine.'/tests/Unit', $racine.'/tests/Functional/ValidationsSimultaneesTest.php');
}
$attente = array_values(array_unique($attente));
// « composer test -- Statut Chefs » : seulement les fichiers dont le nom contient l'un de ces mots.
$mots = array_values(array_diff(array_slice($argv, 1), ['--recette']));
if ([] !== $mots) {
    $attente = array_values(array_filter($attente, static fn (string $f): bool => array_any($mots, static fn (string $mot): bool => str_contains(basename($f), $mot))));
}

$debut = microtime(true);
$total = 0;
$echecs = [];
/** @var array<int, array{string, Process}> $enCours */
$enCours = [];
while ([] !== $attente || [] !== $enCours) {
    for ($file = 1; $file <= $files; ++$file) {
        if (isset($enCours[$file]) && !$enCours[$file][1]->isRunning()) {
            [$nom, $processus] = $enCours[$file];
            unset($enCours[$file]);
            $sortie = $processus->getOutput().$processus->getErrorOutput();
            $nombre = 1 === preg_match('/OK \((\d+) tests?,/', $sortie, $trouve) ? (int) $trouve[1] : 0;
            $reussi = 0 === $processus->getExitCode() && $nombre > 0;
            $total += $nombre;
            if (!$reussi) {
                $echecs[$nom] = $sortie;
            }
            echo $reussi ? 'OK     ' : 'ÉCHEC  ', $nom, ' (', $nombre, ")\n";
        }
        if (!isset($enCours[$file]) && [] !== $attente) {
            $chemin = (string) array_shift($attente);
            $enCours[$file] = [basename($chemin), $lancer($file, 'vendor/bin/phpunit', '--do-not-cache-result', $chemin)];
        }
    }
    usleep(20_000);
}

foreach ($echecs as $nom => $sortie) {
    echo "\n===== $nom =====\n$sortie";
}
printf("\n%d tests, %d fichier(s) en échec, %d s\n", $total, count($echecs), microtime(true) - $debut);
exit([] === $echecs ? 0 : 1);
