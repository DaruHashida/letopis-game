<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/config', __DIR__.'/public', __DIR__.'/migrations', __DIR__.'/packages/engine'])
    ->notPath('reference.php')
    ->append([__DIR__.'/bin/console', __FILE__]);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        // Скобки у битовых операций оставляем: без них порядок действий не виден.
        'no_unneeded_control_parentheses' => false,
    ])
    ->setCacheFile(__DIR__.'/var/cache/php-cs-fixer')
    ->setFinder($finder);
