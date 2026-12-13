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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit\PHPQRCode\Output;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\Output\QRMarkupSVGWithBackground;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QRMarkupSVGWithBackgroundTest extends TestCase
{
    private function render(mixed $bgColor): string
    {
        $svg = (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVGWithBackground::class,
            'outputBase64' => false,
            'drawLightModules' => false,
            'bgColor' => $bgColor,
        ])))->render('test');
        self::assertIsString($svg);

        return $svg;
    }

    public function testValidColorDrawsBackgroundRect(): void
    {
        self::assertStringContainsString('fill="#abcdef"/>', $this->render('#abcdef'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidColors(): iterable
    {
        yield 'null' => [null];
        yield 'named color' => ['red'];
        yield 'short hex' => ['#fff'];
        yield 'markup injection' => ['#ffffff"/><script>alert(1)</script><rect fill="'];
        yield 'rgb array' => [[255, 255, 255]];
    }

    /**
     * Anything but "#rrggbb" draws no rect, so no foreign markup can get into
     * the SVG through the background color.
     */
    #[DataProvider('invalidColors')]
    public function testInvalidColorDrawsNoBackground(mixed $bgColor): void
    {
        $svg = $this->render($bgColor);

        self::assertStringNotContainsString('<rect', $svg);
        self::assertStringNotContainsString('<script', $svg);
    }
}
