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

use chillerlan\QRCode\Data\QRCodeDataException;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use GdImage;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\UnexpectedValueException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use jonasarts\Bundle\PHPQRCodeBundle\Tests\Support\CollectsSilencedDeprecations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SimpleXMLElement;

#[CoversClass(PHPQRCode::class)]
final class PHPQRCodeTest extends TestCase
{
    use CollectsSilencedDeprecations;

    private PHPQRCode $service;

    protected function setUp(): void
    {
        $this->service = new PHPQRCode();
    }

    public function testPngIsAValidImageWithCacheHeaders(): void
    {
        $response = $this->service->generatePNG('content check', 'M', 4, 2);
        $body = (string) $response->getContent();

        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $body, 'PNG magic bytes');
        self::assertGreaterThan(0, \strlen($body));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertNotNull($response->getEtag());
    }

    public function testSvgIsWellFormedMarkup(): void
    {
        $response = $this->service->generateSVG('content check', 'M', 4, 2);
        $body = (string) $response->getContent();

        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        self::assertStringContainsString('<svg', $body);
        self::assertStringContainsString('</svg>', $body);
        // must parse as XML
        self::assertInstanceOf(SimpleXMLElement::class, simplexml_load_string($body));
    }

    public function testPngResponseHeaders(): void
    {
        $headers = $this->service->generatePNG('headers')->headers;

        self::assertSame('inline; filename=qrcode.png', $headers->get('Content-Disposition'));
        self::assertTrue($headers->hasCacheControlDirective('public'));
        self::assertSame('86400', $headers->getCacheControlDirective('max-age'));
        self::assertNotNull($headers->get('ETag'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
    }

    /**
     * Defense in depth: opened directly, an SVG is a document in the app's
     * origin. The QR markup holds no user text today, but a sandboxing CSP keeps
     * any future script or external reference inert.
     */
    public function testSvgResponseHeaders(): void
    {
        $headers = $this->service->generateSVG('headers')->headers;

        self::assertSame('inline; filename=qrcode.svg', $headers->get('Content-Disposition'));
        self::assertTrue($headers->hasCacheControlDirective('public'));
        self::assertSame('86400', $headers->getCacheControlDirective('max-age'));
        self::assertNotNull($headers->get('ETag'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $headers->get('Content-Security-Policy'));
    }

    /**
     * The decoded QR payload must equal the input (real content check, not just HTTP 200).
     */
    public function testPngEncodesTheInputText(): void
    {
        $input = 'https://www.jonasarts.com/?q=42';
        $response = $this->service->generatePNG($input, 'H', 5, 4);

        $result = (new QRCode())->readFromBlob((string) $response->getContent());

        self::assertSame($input, (string) $result->data);
    }

    /**
     * Regression test for the historical color bug: custom colors are now wired into chillerlan.
     */
    public function testPngHonorsCustomColors(): void
    {
        // red foreground on white background
        $response = $this->service->generatePNG('colors', 'L', 6, 1, 0xFFFFFF, 0xFF0000);

        $image = imagecreatefromstring((string) $response->getContent());
        self::assertNotFalse($image);

        [$hasRed, $hasWhite, $hasBlack] = $this->scanColors($image);

        self::assertTrue($hasRed, 'foreground modules should be red');
        self::assertTrue($hasWhite, 'background should be white');
        self::assertFalse($hasBlack, 'no default-black modules should remain');
    }

    public function testSvgHonorsCustomColors(): void
    {
        $response = $this->service->generateSVG('colors', 'L', 6, 1, 0xFFFFFF, 0xFF0000);
        $body = (string) $response->getContent();

        self::assertStringContainsString('#ff0000', $body, 'foreground fill color present');
        self::assertStringNotContainsString('#000000', $body, 'no default-black fill remaining');
    }

    /**
     * Stronger colour proof: a non-default background (so white can't pass by coincidence)
     * with a non-default, non-black foreground. Both must be wired independently.
     */
    public function testPngHonorsNonDefaultBackgroundAndForeground(): void
    {
        // blue foreground (0x0000FF) on a yellow background (0xFFFF00)
        $response = $this->service->generatePNG('bg+fg', 'L', 6, 1, 0xFFFF00, 0x0000FF);

        $image = imagecreatefromstring((string) $response->getContent());
        self::assertNotFalse($image);

        $colors = $this->distinctColors($image);

        self::assertContains('0,0,255', $colors, 'foreground should be blue');
        self::assertContains('255,255,0', $colors, 'background should be yellow');
        self::assertNotContains('0,0,0', $colors, 'no default-black pixels');
        self::assertNotContains('255,255,255', $colors, 'no default-white pixels');
    }

    public function testSvgHonorsNonDefaultBackgroundAndForeground(): void
    {
        $response = $this->service->generateSVG('bg+fg', 'L', 6, 1, 0xFFFF00, 0x0000FF);
        $body = (string) $response->getContent();

        self::assertStringContainsString('#0000ff', $body, 'foreground fill present');
        self::assertStringContainsString('#ffff00', $body, 'background fill present');
    }

    /**
     * Without colour arguments the output must stay the conventional black-on-white.
     */
    /**
     * The SVG paints the background as one rect covering the whole viewBox
     * (quiet zone included) instead of one path segment per light module, so
     * the markup no longer grows with the quiet zone.
     */
    public function testSvgPaintsBackgroundAsSingleRectInsteadOfLightModules(): void
    {
        $body = (string) $this->service->generateSVG('background', 'L', 2, 4, 0xFFFF00, 0x0000FF)->getContent();

        if (1 !== preg_match('/viewBox="0 0 (\d+) (\d+)"/', $body, $viewBox)) {
            self::fail('SVG has no viewBox');
        }

        self::assertSame(1, substr_count($body, '<rect'), 'exactly one background rect');
        self::assertStringContainsString(sprintf('<rect x="0" y="0" width="%s" height="%s" fill="#ffff00"/>', $viewBox[1], $viewBox[2]), $body);
        self::assertDoesNotMatchRegularExpression('/class="[^"]*\blight\b/', $body, 'no light-module paths');
        self::assertLessThan(strpos($body, '<path'), strpos($body, '<rect'), 'background is painted below the modules');
        self::assertInstanceOf(SimpleXMLElement::class, simplexml_load_string($body));
    }

    public function testSvgSizeDoesNotGrowWithTheQuietZone(): void
    {
        $text = str_repeat('a', 1000);
        $narrow = \strlen((string) $this->service->generateSVG($text, 'L', 1, 4)->getContent());
        $wide = \strlen((string) $this->service->generateSVG($text, 'L', 1, PHPQRCodeInterface::MAX_MARGIN)->getContent());

        // only the coordinates get longer ("M76 76" vs "M5 5"); with one path
        // segment per light module the wide variant was more than 5x larger
        self::assertLessThan($narrow * 1.15, $wide, sprintf('margin 75: %d bytes, margin 4: %d bytes', $wide, $narrow));
    }

    public function testPngDefaultsToBlackOnWhite(): void
    {
        $response = $this->service->generatePNG('default colors', 'L', 6, 1);

        $image = imagecreatefromstring((string) $response->getContent());
        self::assertNotFalse($image);

        [$hasRed, $hasWhite, $hasBlack] = $this->scanColors($image);

        self::assertTrue($hasBlack, 'default foreground should be black');
        self::assertTrue($hasWhite, 'default background should be white');
        self::assertFalse($hasRed);
    }

    /**
     * A higher ECC level changes the symbol -> proves the level is actually applied.
     */
    /**
     * Every level maps to its own ECC level: four pairwise different outputs
     * (catches e.g. M or Q being mapped to another level).
     */
    public function testEachEccLevelProducesDistinctOutput(): void
    {
        $bodies = array_map(
            fn (string $level): string => (string) $this->service->generatePNG('ecc level', $level, 4, 2)->getContent(),
            ['L', 'M', 'Q', 'H'],
        );

        self::assertCount(4, array_unique($bodies));
    }

    public function testEccLevelIsCaseInsensitive(): void
    {
        $upper = (string) $this->service->generatePNG('case', 'Q', 4, 2)->getContent();
        $lower = (string) $this->service->generatePNG('case', 'q', 4, 2)->getContent();

        self::assertSame($upper, $lower);
    }

    /**
     * Swept over valid and invalid levels on both formats: L/M/Q/H in any case
     * render without a deprecation; anything else renders as level L and
     * triggers exactly one deprecation (9.0 throws instead). The deprecation is
     * silenced (`@trigger_error`), so PHPUnit does not see it; a local error
     * handler collects it.
     */
    public function testUnknownEccLevelIsDeprecatedAndFallsBackToL(): void
    {
        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            foreach (['generatePNG', 'generateSVG'] as $method) {
                $explicitL = md5((string) $this->service->{$method}('fallback', 'L', 4, 2)->getContent());

                foreach (['L', 'M', 'Q', 'H', 'l', 'm', 'q', 'h'] as $level) {
                    $deprecations = [];
                    $this->service->{$method}('fallback', $level, 4, 2);
                    self::assertSame([], $deprecations, $method.' level '.$level);
                }

                foreach (['Z', '', ' Q', 'LL', 'low', '1'] as $level) {
                    $deprecations = [];
                    $body = md5((string) $this->service->{$method}('fallback', $level, 4, 2)->getContent());
                    self::assertSame($explicitL, $body, $method.' level "'.$level.'" renders as L');
                    self::assertCount(1, $deprecations, $method.' level "'.$level.'"');
                    self::assertStringContainsString(\sprintf('Since jonasarts/phpqrcode-bundle 8.3: passing the error correction level "%s" to %s is deprecated', $level, PHPQRCodeInterface::class), implode("\n", $deprecations));
                }
            }
        } finally {
            self::stopCollectingDeprecations();
        }
    }

    /**
     * The service rejects only text beyond the QR capacity of the level; the
     * chillerlan exception passes through unchanged in 8.x (documented on
     * PHPQRCodeInterface). Swept over both formats at the capacity limit of
     * level H (1273 bytes) and L (2953 bytes, the absolute maximum).
     */
    public function testTextBeyondTheCapacityThrowsChillerlansDataException(): void
    {
        foreach (['generatePNG', 'generateSVG'] as $method) {
            foreach (['H' => 1273, 'L' => 2953] as $level => $capacity) {
                $this->service->{$method}(str_repeat('a', $capacity), $level, 1, 0);

                try {
                    $this->service->{$method}(str_repeat('a', $capacity + 1), $level, 1, 0);
                    self::fail(\sprintf('%s accepted %d bytes at level %s', $method, $capacity + 1, $level));
                } catch (QRCodeDataException $qrCodeDataException) {
                    self::assertSame(QRCodeDataException::class, $qrCodeDataException::class);
                    // the capacity messages, not one of chillerlan's other data errors
                    self::assertMatchesRegularExpression('/^(estimated data exceeds \d+ bits|failed to guess minimum version)$/', $qrCodeDataException->getMessage());
                }
            }
        }
    }

    /**
     * Documented on PHPQRCodeInterface: $size is 1-50 and $margin 0-75. Swept
     * over values below, at and above each bound on both formats: a value
     * inside renders without a deprecation; a value outside renders as the
     * nearest bound and triggers exactly one deprecation (9.0 throws). The
     * values just inside the bounds must differ from the bound, so the range is
     * not narrower than documented.
     */
    public function testSizeAndMarginOutOfRangeAreDeprecatedAndClamped(): void
    {
        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            foreach (['generatePNG', 'generateSVG'] as $method) {
                // compared by hash, so a failure does not dump image bytes
                $render = fn (int $size, int $margin): string => md5((string) $this->service->{$method}('clamp', 'L', $size, $margin)->getContent());

                $cases = [
                    'size' => [[1, 2, 49, 50], [0, -1, 51, 1000, \PHP_INT_MIN, \PHP_INT_MAX], 1, 50, static fn (int $v): array => [$v, 0]],
                    'margin' => [[0, 1, 74, 75], [-1, -100, 76, 1000, \PHP_INT_MIN, \PHP_INT_MAX], 0, 75, static fn (int $v): array => [1, $v]],
                ];

                foreach ($cases as $parameter => [$inside, $outside, $min, $max, $args]) {
                    $deprecations = [];
                    $atMin = $render(...$args($min));
                    $atMax = $render(...$args($max));
                    foreach ($inside as $value) {
                        $render(...$args($value));
                    }

                    self::assertSame([], $deprecations, $method.' '.$parameter.' inside the range');

                    foreach ($outside as $value) {
                        $deprecations = [];
                        self::assertSame($value < $min ? $atMin : $atMax, $render(...$args($value)), $method.' '.$parameter.' '.$value);
                        self::assertCount(1, $deprecations, $method.' '.$parameter.' '.$value);
                        self::assertStringContainsString(\sprintf('Since jonasarts/phpqrcode-bundle 8.3: passing the %s %d to %s is deprecated and is clamped to %d-%d', $parameter, $value, PHPQRCodeInterface::class, $min, $max), implode("\n", $deprecations));
                    }

                    // the SVG is scale-free (viewBox): every size renders alike
                    if ('margin' === $parameter || 'generatePNG' === $method) {
                        self::assertNotSame($atMax, $render(...$args($max - 1)), $method.' '.$parameter.' '.($max - 1));
                        self::assertNotSame($atMin, $render(...$args($min + 1)), $method.' '.$parameter.' '.($min + 1));
                    }
                }
            }
        } finally {
            self::stopCollectingDeprecations();
        }
    }

    /**
     * The level may come from untrusted input: its deprecation message quotes
     * at most 16 bytes, escaped, so a long or multi-line value cannot flood or
     * forge log lines.
     */
    public function testUnknownLevelIsQuotedBoundedAndEscaped(): void
    {
        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            $this->service->generatePNG('escape', "Q\nforged: line\"\x00".str_repeat('x', 10000));
        } finally {
            self::stopCollectingDeprecations();
        }

        self::assertCount(1, $deprecations);
        // length first, so a failure does not dump 10 kB of message
        self::assertLessThan(300, \strlen($deprecations[0] ?? ''));
        self::assertStringNotContainsString("\n", $deprecations[0] ?? '');
        self::assertStringContainsString('level "Q\\nforged: line\\"\\000..." to ', $deprecations[0] ?? '');
        // backslash, DEL and every byte above 0x7F are escaped as well; the
        // ellipsis marks only a level longer than the 16 quoted bytes
        $cases = [
            'a\\b' => 'level "a\\\\b" to ',
            "\xC3\xA4\x7F\xFF" => 'level "\\303\\244\\177\\377" to ',
            str_repeat('z', 16) => 'level "'.str_repeat('z', 16).'" to ',
            str_repeat('z', 17) => 'level "'.str_repeat('z', 16).'..." to ',
        ];

        self::collectSilencedDeprecations($deprecations);

        try {
            foreach ($cases as $level => $quoted) {
                $deprecations = [];
                $this->service->generatePNG('escape', $level);
                self::assertCount(1, $deprecations, $quoted);
                self::assertStringContainsString($quoted, implode("\n", $deprecations));
            }
        } finally {
            self::stopCollectingDeprecations();
        }
    }

    /**
     * Documented on PHPQRCodeInterface: a color is 0x000000-0xFFFFFF. Swept
     * over both colors and formats: a value inside renders without a
     * deprecation; a value outside renders as its low 24 bits and triggers
     * exactly one deprecation (9.0 throws).
     */
    public function testColorsOutOfRangeAreDeprecatedAndMasked(): void
    {
        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            foreach (['generatePNG', 'generateSVG'] as $method) {
                foreach (['back_color' => static fn (int $c): array => [$c, 0x000000], 'fore_color' => static fn (int $c): array => [0xFFFFFF, $c]] as $parameter => $colors) {
                    $render = fn (int $color): string => md5((string) $this->service->{$method}('color', 'L', 1, 1, ...$colors($color))->getContent());

                    $deprecations = [];
                    foreach ([0x000000, 0x000001, 0x123456, 0xFFFFFE, 0xFFFFFF] as $inside) {
                        $render($inside);
                    }

                    self::assertSame([], $deprecations, $method.' '.$parameter.' inside the range');

                    foreach ([-1, 0x1000000, 0x1FFFFFF, 0x7F123456, \PHP_INT_MIN, \PHP_INT_MAX] as $outside) {
                        $expected = $render($outside & 0xFFFFFF); // inside the range: no deprecation
                        $deprecations = [];
                        self::assertSame($expected, $render($outside), \sprintf('%s %s %d', $method, $parameter, $outside));
                        self::assertCount(1, $deprecations, \sprintf('%s %s %d', $method, $parameter, $outside));
                        $given = $outside < 0 ? (string) $outside : \sprintf('0x%X', $outside);
                        self::assertStringContainsString(\sprintf('Since jonasarts/phpqrcode-bundle 8.3: passing the %s %s to %s is deprecated and is masked to 0x%06X', $parameter, $given, PHPQRCodeInterface::class, $outside & 0xFFFFFF), implode("\n", $deprecations));
                    }
                }
            }
        } finally {
            self::stopCollectingDeprecations();
        }
    }

    /**
     * The invariant guard: told to return a GD resource instead of the bytes,
     * the renderer's result is rejected with the bundle's own exception, so it
     * stays inside the documented `catch (PHPQRCodeException)` contract.
     */
    public function testRendererResultOtherThanBytesThrowsTheBundlesException(): void
    {
        $render = new ReflectionMethod(PHPQRCode::class, 'render');

        try {
            $render->invoke($this->service, ['outputInterface' => QRGdImagePNG::class, 'returnResource' => true], 'guard');
            self::fail('render() accepted a GdImage');
        } catch (UnexpectedValueException $unexpectedValueException) {
            self::assertSame(UnexpectedValueException::class, $unexpectedValueException::class);
            self::assertSame('chillerlan/php-qrcode rendered GdImage instead of the image bytes.', $unexpectedValueException->getMessage());
        }
    }

    /**
     * margin = 0 exercises the addQuietzone=false branch and must still produce a readable code.
     */
    public function testZeroMarginRendersDecodableCode(): void
    {
        $input = 'no-quiet-zone';
        $response = $this->service->generatePNG($input, 'M', 5, 0);

        self::assertStringStartsWith("\x89PNG", (string) $response->getContent());

        $result = (new QRCode())->readFromBlob((string) $response->getContent());
        self::assertSame($input, (string) $result->data);
    }

    public function testEtagIsDeterministicAndInputDependent(): void
    {
        $a = $this->service->generatePNG('same input', 'L', 4, 2);
        $b = $this->service->generatePNG('same input', 'L', 4, 2);
        $c = $this->service->generatePNG('other input', 'L', 4, 2);

        self::assertSame($a->getEtag(), $b->getEtag(), 'same input -> same ETag');
        self::assertNotSame($a->getEtag(), $c->getEtag(), 'different input -> different ETag');
    }

    /**
     * @return array{0: bool, 1: bool, 2: bool} [hasRed, hasWhite, hasBlack]
     */
    private function scanColors(GdImage $image): array
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $hasRed = false;
        $hasWhite = false;
        $hasBlack = false;

        for ($y = 0; $y < $h; ++$y) {
            for ($x = 0; $x < $w; ++$x) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                if (255 === $r && 0 === $g && 0 === $b) {
                    $hasRed = true;
                } elseif (255 === $r && 255 === $g && 255 === $b) {
                    $hasWhite = true;
                } elseif (0 === $r && 0 === $g && 0 === $b) {
                    $hasBlack = true;
                }
            }
        }

        return [$hasRed, $hasWhite, $hasBlack];
    }

    /**
     * @return list<string> distinct "r,g,b" colour tuples present in the image
     */
    private function distinctColors(GdImage $image): array
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $colors = [];

        for ($y = 0; $y < $h; ++$y) {
            for ($x = 0; $x < $w; ++$x) {
                $rgb = imagecolorat($image, $x, $y);
                $key = (($rgb >> 16) & 0xFF).','.(($rgb >> 8) & 0xFF).','.($rgb & 0xFF);
                $colors[$key] = true;
            }
        }

        return array_keys($colors);
    }
}
