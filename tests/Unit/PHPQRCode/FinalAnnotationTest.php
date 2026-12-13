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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit\PHPQRCode;

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCodeBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\ErrorHandler\DebugClassLoader;

/**
 * The `@final` deprecation promised in the CHANGELOG: Symfony's
 * DebugClassLoader reports extending PHPQRCode / PHPQRCodeController.
 *
 * Uses a private DebugClassLoader instance (no global enable()) and subclasses
 * created via eval(), so neither the other tests nor static analysis see them.
 */
final class FinalAnnotationTest extends TestCase
{
    /**
     * @param class-string $parent
     *
     * @return list<string> deprecations reported for a fresh subclass of $parent
     */
    private function deprecationsForSubclassOf(string $parent): array
    {
        $loader = new DebugClassLoader(static function (string $class): void {});
        // the parent is inspected first: that is where its @final is recorded
        $loader->checkAnnotations(new ReflectionClass($parent), $parent);

        $short = 'Sub'.bin2hex(random_bytes(6));
        eval(sprintf('namespace FinalAnnotationProbe; class %s extends \\%s {}', $short, $parent));

        $subclass = 'FinalAnnotationProbe\\'.$short;
        if (!class_exists($subclass, false)) {
            self::fail('probe subclass was not created');
        }

        $deprecations = [];
        foreach ($loader->checkAnnotations(new ReflectionClass($subclass), $subclass) as $deprecation) {
            self::assertIsString($deprecation);
            $deprecations[] = $deprecation;
        }

        return $deprecations;
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function finalClasses(): iterable
    {
        yield 'service' => [PHPQRCode::class, 'PHPQRCodeInterface'];
        yield 'controller' => [PHPQRCodeController::class, 'write your own controller'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('finalClasses')]
    public function testExtendingIsReportedAsDeprecated(string $class, string $hint): void
    {
        $deprecations = $this->deprecationsForSubclassOf($class);

        self::assertCount(1, $deprecations);
        self::assertStringContainsString(sprintf('"%s" class is considered final since 8.2, will be final in 9.0', $class), $deprecations[0]);
        self::assertStringContainsString($hint, $deprecations[0]);
    }

    public function testBundleClassStaysExtensible(): void
    {
        self::assertSame([], $this->deprecationsForSubclassOf(PHPQRCodeBundle::class));
    }
}
