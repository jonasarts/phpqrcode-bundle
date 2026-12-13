<?php

declare(strict_types=1);

$header = <<<'EOF'
    This file is part of the jonasarts/phpqrcode-bundle package.

    (c) Jonas Hauser <symfony@jonasarts.com>

    This source file is subject to the MIT license that is bundled
    with this source code in the file LICENSE.
    EOF;

// Parenthesized `(new X())->` on purpose: the package supports PHP 8.3, where the
// 8.4 form without parentheses is a parse error.
$finder = (new PhpCsFixer\Finder())
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/config',
        __DIR__ . '/tests',
    ]);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS2.0' => true,
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'native_function_invocation' => false,
        'php_unit_method_casing' => ['case' => 'camel_case'],
        'header_comment' => [
            'header' => $header,
            'comment_type' => 'comment',
            'location' => 'after_declare_strict',
            'separate' => 'both',
        ],
        'global_namespace_import' => [
            'import_classes' => true,
            'import_constants' => false,
            'import_functions' => false,
        ],
    ])
    ->setFinder($finder);
