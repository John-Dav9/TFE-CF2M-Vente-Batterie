<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([
        __DIR__.'/src',
        __DIR__.'/tests',
        __DIR__.'/config',
        __DIR__.'/migrations',
    ])
    ->append([__DIR__.'/public/index.php'])
    // Fichiers régénérés par Flex : dérogation à declare(strict_types=1) (MEMORY.md).
    ->notPath([
        'bundles.php',
        'preload.php',
        'reference.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'strict_param' => true,
        'ordered_imports' => true,
        'no_unused_imports' => true,
        // Les annotations `@var` en ligne servent à PHPStan (variables de foreach) : ne pas les dégrader en commentaire.
        'phpdoc_to_comment' => ['ignored_tags' => ['var']],
    ])
    ->setFinder($finder)
;
