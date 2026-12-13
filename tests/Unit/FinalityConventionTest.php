<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/phpqrcode-bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * Class finality convention (CLAUDE.md): every concrete class in src/ is final,
 * or marked @final (it becomes final in the next major), or a documented
 * exception.
 */
final class FinalityConventionTest extends TestCase
{
    /** Concrete classes that stay extensible, with the reason. */
    private const array EXCEPTIONS = [
        'jonasarts\Bundle\PHPQRCodeBundle\PHPQRCodeBundle' => 'bundle class',
    ];

    public function testEveryConcreteClassIsFinalMarkedFinalOrAnException(): void
    {
        $src = __DIR__.'/../../src';
        $checked = 0;

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen($src) + 1, -4);
            $class = 'jonasarts\Bundle\PHPQRCodeBundle\\'.str_replace('/', '\\', $relative);

            if (!class_exists($class)) {
                continue; // interface, trait or enum
            }

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            ++$checked;

            if (\array_key_exists($class, self::EXCEPTIONS)) {
                $this->assertFalse($reflection->isFinal(), $class.' is listed as an exception but is final');

                continue;
            }

            $this->assertTrue(
                $reflection->isFinal() || 1 === preg_match('/^\s*\*\s*@final\b/m', (string) $reflection->getDocComment()),
                $class.' must be final or marked @final',
            );
        }

        $this->assertGreaterThanOrEqual(5, $checked, 'expected to find the concrete classes in src/');
    }
}
