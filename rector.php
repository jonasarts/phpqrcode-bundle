<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    // PHP 8.3 language-level migration set - the package installs from 8.3 up, so
    // rector must not introduce new-without-parentheses, property hooks or other
    // 8.4-only syntax (parse errors on 8.3).
    ->withPhpSets(php83: true)
    // Downgrade anything newer than 8.3 that slipped in (e.g. 8.4
    // new-without-parentheses): rector-check reports it, `composer fix` rewrites it.
    ->withDowngradeSets(php83: true)
    // Generic quality / dead-code / coding-style sets.
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
    )
    // Framework sets are applied automatically based on installed composer
    // versions. Symfony & PHPUnit rules activate once the optional extension
    // packages (rector/rector-symfony, rector/rector-phpunit) are present;
    // harmless no-op otherwise.
    ->withComposerBased(
        phpunit: true,
        symfony: true,
    );
