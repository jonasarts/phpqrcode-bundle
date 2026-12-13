<?php

declare(strict_types=1);

/*
 * This file is part of the PHP QR Code bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Controller;

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The service deprecates a margin above 75 (9.0 throws), while the routes and
 * `phpqrcode.default.margin` accept up to 100 (BC). A request the controller
 * accepts must never trigger that deprecation, and must render the same image
 * as before (a margin above 75 always rendered as 75).
 *
 * The deprecation is silenced (`@trigger_error`), so PHPUnit does not see it;
 * a local error handler collects it.
 */
final class ServiceDeprecationTest extends TestCase
{
    /**
     * Swept over every margin (0-100) and size (1-10) the parameterized routes
     * accept, on both formats.
     */
    public function testParameterizedRoutesNeverTriggerAServiceDeprecation(): void
    {
        $controller = new PHPQRCodeController(new PHPQRCode(), 'Q', 4, 3, 1500);
        $render = static fn (string $format, int $size, int $margin): string => (string) ('png' === $format
            ? $controller->getQRCodePNGAction(Request::create('/?text=sweep'), 'L', $size, $margin)
            : $controller->getQRCodeSVGAction(Request::create('/?text=sweep'), 'L', $size, $margin))->getContent();

        $deprecations = $this->collectDeprecations(static function () use ($render): void {
            foreach (['png', 'svg'] as $format) {
                for ($margin = 0; $margin <= 100; ++$margin) {
                    $render($format, 1, $margin);
                }

                for ($size = 1; $size <= 10; ++$size) {
                    $render($format, $size, 0);
                }
            }
        });

        self::assertSame([], $deprecations);

        foreach (['png', 'svg'] as $format) {
            self::assertSame(md5($render($format, 1, 75)), md5($render($format, 1, 76)), $format.' margin 76');
            self::assertSame(md5($render($format, 1, 75)), md5($render($format, 1, 100)), $format.' margin 100');
        }
    }

    /**
     * The default routes with a configured margin at and around the bound
     * (`phpqrcode.default.margin` accepts 0-100).
     */
    public function testDefaultRoutesNeverTriggerAServiceDeprecation(): void
    {
        $deprecations = $this->collectDeprecations(static function (): void {
            foreach ([0, 74, 75, 76, 100] as $margin) {
                $controller = new PHPQRCodeController(new PHPQRCode(), 'H', 10, $margin, 1500);
                $controller->getQRCodePNGwDefaultsAction(Request::create('/?text=defaults'));
                $controller->getQRCodeSVGwDefaultsAction(Request::create('/?text=defaults'));
            }
        });

        self::assertSame([], $deprecations);
    }

    /**
     * @param callable(): void $run
     *
     * @return list<string>
     */
    private function collectDeprecations(callable $run): array
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $run();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }
}
