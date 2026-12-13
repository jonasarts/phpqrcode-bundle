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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit\Controller;

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use jonasarts\Bundle\PHPQRCodeBundle\Tests\Support\CollectsSilencedDeprecations;
use jonasarts\Bundle\PHPQRCodeBundle\Tests\Support\PHPQRCodeSpy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The service deprecates a margin above PHPQRCodeInterface::MAX_MARGIN (75;
 * 9.0 throws), while the routes and `phpqrcode.default.margin` accept up to
 * 100 (BC). The controller passes such a margin as 75 and everything else
 * unchanged, so an accepted request never triggers the service's deprecation
 * and renders the same image as before (a margin above 75 always rendered as
 * 75). The parameterized routes deprecate such a margin themselves (9.0
 * answers HTTP 400); the configured default is deprecated by the
 * configuration tree.
 */
final class ServiceDeprecationTest extends TestCase
{
    use CollectsSilencedDeprecations;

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
     * The parameterized routes accept a margin up to 100; above 75 exactly one
     * silenced deprecation of the route (not of the service), swept over
     * 0-100 on both formats. The default routes trigger none: the configured
     * margin is deprecated once, at container build.
     */
    public function testParameterizedRoutesDeprecateAMarginAbove75(): void
    {
        $controller = new PHPQRCodeController(new PHPQRCodeSpy(), 'Q', 4, 3, 1500);
        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            foreach (['png', 'svg'] as $format) {
                for ($margin = 0; $margin <= 100; ++$margin) {
                    $deprecations = [];
                    'png' === $format
                        ? $controller->getQRCodePNGAction(Request::create('/?text=sweep'), 'L', 4, $margin)
                        : $controller->getQRCodeSVGAction(Request::create('/?text=sweep'), 'L', 4, $margin);

                    $expected = $margin > 75
                        ? [sprintf('Since jonasarts/phpqrcode-bundle 8.3: requesting a QR code with the margin %d is deprecated and renders as 75; 9.0 answers a margin above 75 with HTTP 400.', $margin)]
                        : [];
                    self::assertSame($expected, $deprecations, sprintf('%s margin %d', $format, $margin));
                }
            }

            $deprecations = [];
            $defaults = new PHPQRCodeController(new PHPQRCodeSpy(), 'Q', 4, 100, 1500);
            $defaults->getQRCodePNGwDefaultsAction(Request::create('/?text=defaults'));
            $defaults->getQRCodeSVGwDefaultsAction(Request::create('/?text=defaults'));
            self::assertSame([], $deprecations, 'default routes');
        } finally {
            self::stopCollectingDeprecations();
        }
    }

    /**
     * With the real service, around the bound: no deprecation of the service,
     * margins above 75 render as the service renders 75, and 74 differs from
     * 75.
     */
    public function testRealRenderingAroundTheBound(): void
    {
        $controller = new PHPQRCodeController(new PHPQRCode(), 'Q', 4, 3, 1500);
        $service = new PHPQRCode();
        $render = static fn (string $format, int $margin): string => md5((string) ('png' === $format
            ? $controller->getQRCodePNGAction(Request::create('/?text=bound'), 'L', 1, $margin)
            : $controller->getQRCodeSVGAction(Request::create('/?text=bound'), 'L', 1, $margin))->getContent());

        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            foreach (['png', 'svg'] as $format) {
                $serviceAt75 = md5((string) ('png' === $format ? $service->generatePNG('bound', 'L', 1, 75) : $service->generateSVG('bound', 'L', 1, 75))->getContent());

                self::assertSame($serviceAt75, $render($format, 75), $format.' margin 75');
                self::assertSame($serviceAt75, $render($format, 76), $format.' margin 76');
                self::assertSame($serviceAt75, $render($format, 100), $format.' margin 100');
                self::assertNotSame($serviceAt75, $render($format, 74), $format.' margin 74');
            }
        } finally {
            self::stopCollectingDeprecations();
        }

        self::assertSame([], array_filter($deprecations, static fn (string $message): bool => str_contains($message, PHPQRCodeInterface::class)), 'no deprecation of the service');
    }
}
