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
 * The service deprecates a margin above PHPQRCodeInterface::MAX_MARGIN (75;
 * 9.0 throws), while the routes and `phpqrcode.default.margin` accept up to
 * 100 (BC). The controller passes such a margin as 75 and everything else
 * unchanged, so an accepted request never triggers the deprecation and renders
 * the same image as before (a margin above 75 always rendered as 75).
 */
final class ServiceDeprecationTest extends TestCase
{
    /**
     * Swept over every margin (0-100) and size (1-10) the parameterized routes
     * accept, on both formats, against a spy: the service receives
     * min($margin, 75) and the size unchanged.
     */
    public function testParameterizedRoutesPassTheMarginCappedAndTheSizeUnchanged(): void
    {
        $spy = new PHPQRCodeSpy();
        $controller = new PHPQRCodeController($spy, 'Q', 4, 3, 1500);

        foreach (['png', 'svg'] as $format) {
            for ($size = 1; $size <= 10; ++$size) {
                for ($margin = 0; $margin <= 100; ++$margin) {
                    $spy->calls = [];
                    'png' === $format
                        ? $controller->getQRCodePNGAction(Request::create('/?text=sweep'), 'L', $size, $margin)
                        : $controller->getQRCodeSVGAction(Request::create('/?text=sweep'), 'L', $size, $margin);

                    self::assertSame([['generate'.strtoupper($format), $size, min($margin, 75)]], $spy->calls, sprintf('%s size %d margin %d', $format, $size, $margin));
                }
            }
        }
    }

    /**
     * The default routes with every margin `phpqrcode.default.margin` accepts.
     */
    public function testDefaultRoutesPassTheConfiguredMarginCapped(): void
    {
        $spy = new PHPQRCodeSpy();

        for ($margin = 0; $margin <= 100; ++$margin) {
            $controller = new PHPQRCodeController($spy, 'H', 10, $margin, 1500);
            $spy->calls = [];
            $controller->getQRCodePNGwDefaultsAction(Request::create('/?text=defaults'));
            $controller->getQRCodeSVGwDefaultsAction(Request::create('/?text=defaults'));

            self::assertSame([['generatePNG', 10, min($margin, 75)], ['generateSVG', 10, min($margin, 75)]], $spy->calls, 'margin '.$margin);
        }
    }

    /**
     * With the real service, around the bound: no deprecation (the service's
     * is silenced, so a local error handler collects it), margins above 75
     * render as the service renders 75, and 74 differs from 75.
     */
    public function testRealRenderingAroundTheBound(): void
    {
        $controller = new PHPQRCodeController(new PHPQRCode(), 'Q', 4, 3, 1500);
        $service = new PHPQRCode();
        $render = static fn (string $format, int $margin): string => md5((string) ('png' === $format
            ? $controller->getQRCodePNGAction(Request::create('/?text=bound'), 'L', 1, $margin)
            : $controller->getQRCodeSVGAction(Request::create('/?text=bound'), 'L', 1, $margin))->getContent());

        $deprecations = [];
        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            foreach (['png', 'svg'] as $format) {
                $serviceAt75 = md5((string) ('png' === $format ? $service->generatePNG('bound', 'L', 1, 75) : $service->generateSVG('bound', 'L', 1, 75))->getContent());

                self::assertSame($serviceAt75, $render($format, 75), $format.' margin 75');
                self::assertSame($serviceAt75, $render($format, 76), $format.' margin 76');
                self::assertSame($serviceAt75, $render($format, 100), $format.' margin 100');
                self::assertNotSame($serviceAt75, $render($format, 74), $format.' margin 74');
            }
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $deprecations);
    }
}
