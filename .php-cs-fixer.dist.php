<?php

declare(strict_types=1);

$fichiers = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/config', __DIR__.'/migrations', __DIR__.'/public'])
    ->notPath('reference.php') // généré par Symfony
    ->append([__FILE__, __DIR__.'/bin/console']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules(['@Symfony' => true, '@Symfony:risky' => true, 'declare_strict_types' => true])
    ->setCacheFile(__DIR__.'/var/cache/php-cs-fixer.json')
    ->setFinder($fichiers);
