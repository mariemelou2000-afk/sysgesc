<?php

declare(strict_types=1);

use App\Kernel;
use App\Referentiel\Entity\Direction;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;

/*
 * Base neuve de la recette sur téléphone (npm run test:recette) : sysgesc_test_recette, jamais celle du développement.
 * Listes livrées, séquence en service, et un compte par rôle du parcours.
 */
if ('test' !== getenv('APP_ENV') || '_recette' !== getenv('TEST_TOKEN')) {
    fwrite(\STDERR, "Lancer par « npm run test:recette ».\n");
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';

$noyau = new Kernel('test', true);
$console = new Application($noyau);
$console->setAutoExit(false);
$console->setCatchExceptions(false);
foreach ([
    ['command' => 'doctrine:database:drop', '--force' => true, '--if-exists' => true, '--quiet' => true],
    ['command' => 'doctrine:database:create', '--quiet' => true],
    ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true, '--quiet' => true],
    ['command' => 'app:referentiels:charger', '--quiet' => true],
    ['command' => 'cache:pool:clear', 'pools' => ['cache.rate_limiter'], '--quiet' => true],
] as $commande) {
    $entree = new ArrayInput($commande);
    $entree->setInteractive(false);
    if (0 !== $console->run($entree)) {
        exit(1);
    }
}

$registre = $noyau->getContainer()->get('doctrine');
$em = $registre->getManager();
$direction = $em->getRepository(Direction::class)->findOneBy(['code' => 'DESG']) ?? throw new LogicException('Direction absente.');
foreach (['agent' => Role::Agent, 'responsable' => Role::Responsable] as $nom => $role) {
    $compte = new Utilisateur("$nom@recette.test", ucfirst($nom), $role);
    $compte->definirMotDePasse(password_hash('Okola-Lycee-2026!', \PASSWORD_BCRYPT, ['cost' => 4]));
    $compte->definirPerimetres(PerimetreUtilisateur::direction($compte, $direction));
    $em->persist($compte);
}
$em->flush();
$noyau->getContainer()->get('doctrine.dbal.default_connection')->executeStatement('UPDATE sequence_matricule SET initialisee = 1, derniere_valeur = 4526');
