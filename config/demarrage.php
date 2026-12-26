<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

/*
 * Démarrage commun (web, console, tests).
 *
 * Aucun fichier .env n'est requis. Les valeurs propres à une machine sont lues dans :
 *   - .env.local       (développement, recette, production) ;
 *   - .env.test.local  (tests uniquement).
 * Les variables d'environnement réelles restent prioritaires.
 * Sans configuration, l'environnement est « prod » : un oubli chez l'hébergeur
 * n'active jamais le mode débogage.
 */
require_once dirname(__DIR__).'/vendor/autoload.php';

// Les dates sont stockées en UTC et converties à l'affichage (docs/10 §6), quel que soit php.ini.
date_default_timezone_set('UTC');

(static function (): void {
    // Selon la configuration de PHP, l'environnement réel n'est pas toujours dans $_SERVER.
    foreach (['APP_ENV', 'APP_DEBUG'] as $nom) {
        if (!isset($_SERVER[$nom]) && false !== $valeur = getenv($nom)) {
            $_SERVER[$nom] = $valeur;
        }
    }

    $fichier = dirname(__DIR__).('test' === ($_SERVER['APP_ENV'] ?? null) ? '/.env.test.local' : '/.env.local');
    if (is_file($fichier)) {
        (new Dotenv())->load($fichier);
    }

    $_SERVER['APP_ENV'] ??= $_ENV['APP_ENV'] ?? 'prod';
    $_ENV['APP_ENV'] = $_SERVER['APP_ENV'];
    $_SERVER['APP_DEBUG'] ??= $_ENV['APP_DEBUG'] ?? ('prod' === $_SERVER['APP_ENV'] ? '0' : '1');
    $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'];
})();
