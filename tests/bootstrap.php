<?php

declare(strict_types=1);

// Toujours l'environnement de test, donc la base suffixée « _test ».
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

require dirname(__DIR__).'/config/demarrage.php';
