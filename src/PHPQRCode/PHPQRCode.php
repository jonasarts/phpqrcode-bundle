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

namespace jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode;

use chillerlan\QRCode\Data\QRCodeDataException;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QRCodeException;
use chillerlan\QRCode\QROptions;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\UnexpectedValueException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\Output\QRMarkupSVGWithBackground;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * PHP QR Code service.
 *
 * Thin wrapper around chillerlan/php-qrcode (v6) that renders a QR code
 * straight into an HTTP Response.
 *
 * @final since 8.2, will be final in 9.0; type-hint and decorate
 *        PHPQRCodeInterface instead of extending this class
 */
class PHPQRCode implements PHPQRCodeInterface
{
    /**
     * Longest part of an unknown level quoted in its deprecation message.
     */
    private const int QUOTED_LEVEL_LENGTH = 16;

    /**
     * Module types that represent a "dark" (foreground) pixel.
     */
    private const array DARK_MODULES = [
        QRMatrix::M_DARKMODULE,
        QRMatrix::M_DATA_DARK,
        QRMatrix::M_FINDER_DARK,
        QRMatrix::M_SEPARATOR_DARK,
        QRMatrix::M_ALIGNMENT_DARK,
        QRMatrix::M_TIMING_DARK,
        QRMatrix::M_FORMAT_DARK,
        QRMatrix::M_VERSION_DARK,
        QRMatrix::M_QUIETZONE_DARK,
        QRMatrix::M_LOGO_DARK,
        QRMatrix::M_FINDER_DOT,
    ];

    /**
     * Module types that represent a "light" (background) pixel.
     */
    private const array LIGHT_MODULES = [
        QRMatrix::M_DARKMODULE_LIGHT,
        QRMatrix::M_DATA,
        QRMatrix::M_FINDER,
        QRMatrix::M_SEPARATOR,
        QRMatrix::M_ALIGNMENT,
        QRMatrix::M_TIMING,
        QRMatrix::M_FORMAT,
        QRMatrix::M_VERSION,
        QRMatrix::M_QUIETZONE,
        QRMatrix::M_LOGO,
        QRMatrix::M_FINDER_DOT_LIGHT,
    ];

    /**
     * @throws QRCodeDataException      $text does not fit the error correction level
     * @throws QRCodeException          any other failure of chillerlan/php-qrcode
     * @throws UnexpectedValueException chillerlan/php-qrcode did not return the image bytes
     *
     * @see PHPQRCodeInterface::generatePNG() for the parameters and the error contract
     */
    public function generatePNG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response
    {
        $options = $this->buildOptions(QRGdImagePNG::class, $level, $size, $margin, $back_color, $fore_color, false);
        // PNG also needs an explicit background color
        $options['bgColor'] = $this->hexToRgb($back_color);
        $options['imageTransparent'] = false;

        return $this->toResponse($this->render($options, $text), 'image/png', 'qrcode.png');
    }

    /**
     * @throws QRCodeDataException      $text does not fit the error correction level
     * @throws QRCodeException          any other failure of chillerlan/php-qrcode
     * @throws UnexpectedValueException chillerlan/php-qrcode did not return the image bytes
     *
     * @see PHPQRCodeInterface::generateSVG() for the parameters and the error contract
     */
    public function generateSVG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response
    {
        $options = $this->buildOptions(QRMarkupSVGWithBackground::class, $level, $size, $margin, $back_color, $fore_color, true);
        // connect the dark module paths for cleaner SVG markup
        $options['connectPaths'] = true;
        // one background rect instead of a path segment per light module
        // (keeps the markup size independent of the quiet zone)
        $options['drawLightModules'] = false;
        $options['bgColor'] = $this->hexToString($back_color);

        return $this->toResponse($this->render($options, $text), 'image/svg+xml', 'qrcode.svg');
    }

    /**
     * Shared options builder for every output type.
     *
     * @param class-string $outputInterface FQCN of the chillerlan output class
     * @param bool         $markup          true for markup outputs (hex colors), false for GD (RGB arrays)
     *
     * @return array<string, mixed>
     */
    private function buildOptions(string $outputInterface, string $level, int $size, int $margin, int $back_color, int $fore_color, bool $markup): array
    {
        return [
            'outputInterface' => $outputInterface,
            'outputBase64' => false, // return raw bytes, not a data URI
            'eccLevel' => $this->normalizeLevel($level), // v6 accepts L/M/Q/H directly
            'scale' => $this->clamp('size', $size, 1, self::MAX_SIZE),
            'addQuietzone' => $margin > 0,
            'quietzoneSize' => $this->clamp('margin', $margin, 0, self::MAX_MARGIN),
            'moduleValues' => $this->moduleValues($this->color('back_color', $back_color), $this->color('fore_color', $fore_color), $markup),
        ];
    }

    /**
     * Normalize the ECC level to one of L/M/Q/H (case insensitive). Another
     * value falls back to L, deprecated since 8.3: it silently changes the error
     * correction, so 9.0 rejects it.
     */
    private function normalizeLevel(string $level): string
    {
        $normalized = strtoupper($level);

        if (\in_array($normalized, ['L', 'M', 'Q', 'H'], true)) {
            return $normalized;
        }

        // the level may come from untrusted input: quote a bounded, escaped part
        $quoted = addcslashes(substr($level, 0, self::QUOTED_LEVEL_LENGTH), "\0..\37\"\\\177..\377").(\strlen($level) > self::QUOTED_LEVEL_LENGTH ? '...' : '');
        @trigger_error(sprintf('Since jonasarts/phpqrcode-bundle 8.3: passing the error correction level "%s" to %s is deprecated and falls back to "L"; it will throw an InvalidArgumentException in 9.0. Pass L, M, Q or H.', $quoted, PHPQRCodeInterface::class), \E_USER_DEPRECATED);

        return 'L';
    }

    /**
     * A color is 0xRRGGBB. Bits outside 0x000000-0xFFFFFF are masked off,
     * deprecated since 8.3: the image silently shows another color, so 9.0
     * rejects it.
     */
    private function color(string $parameter, int $color): int
    {
        if ($color >= 0x000000 && $color <= 0xFFFFFF) {
            return $color;
        }

        // as callers write it: 0x... (a negative value would print as its two's complement)
        $given = $color < 0 ? (string) $color : sprintf('0x%X', $color);
        @trigger_error(sprintf('Since jonasarts/phpqrcode-bundle 8.3: passing the %s %s to %s is deprecated and is masked to 0x%06X; it will throw an InvalidArgumentException in 9.0. Pass 0x000000-0xFFFFFF.', $parameter, $given, PHPQRCodeInterface::class, $color & 0xFFFFFF), \E_USER_DEPRECATED);

        return $color & 0xFFFFFF;
    }

    /**
     * Clamp $value to $min-$max. A value outside is deprecated since 8.3: the
     * image silently differs from the one asked for, so 9.0 rejects it.
     */
    private function clamp(string $parameter, int $value, int $min, int $max): int
    {
        if ($value >= $min && $value <= $max) {
            return $value;
        }

        @trigger_error(sprintf('Since jonasarts/phpqrcode-bundle 8.3: passing the %s %d to %s is deprecated and is clamped to %d-%d; it will throw an InvalidArgumentException in 9.0.', $parameter, $value, PHPQRCodeInterface::class, $min, $max), \E_USER_DEPRECATED);

        return max($min, min($value, $max));
    }

    /**
     * Build the chillerlan moduleValues map from the requested colors.
     *
     * @return array<int, array{0: int, 1: int, 2: int}|string>
     */
    private function moduleValues(int $back_color, int $fore_color, bool $markup): array
    {
        $back = $markup ? $this->hexToString($back_color) : $this->hexToRgb($back_color);
        $fore = $markup ? $this->hexToString($fore_color) : $this->hexToRgb($fore_color);

        $values = [];

        foreach (self::DARK_MODULES as $type) {
            $values[$type] = $fore;
        }

        foreach (self::LIGHT_MODULES as $type) {
            $values[$type] = $back;
        }

        return $values;
    }

    /**
     * Convert a 0xRRGGBB integer to a [R, G, B] array (0-255), for the PNG (GD) output.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(int $color): array
    {
        return [
            ($color >> 16) & 0xFF,
            ($color >> 8) & 0xFF,
            $color & 0xFF,
        ];
    }

    /**
     * Convert a 0xRRGGBB integer to a "#rrggbb" string, for the SVG output.
     */
    private function hexToString(int $color): string
    {
        return sprintf('#%06x', $color & 0xFFFFFF);
    }

    /**
     * Renders $text with chillerlan/php-qrcode. With raw output (no base64, no
     * GD resource) render() returns the image bytes; its declared return type is
     * mixed, so anything else is a programming error here.
     *
     * @param array<string, mixed> $options
     *
     * @throws QRCodeException          the renderer fails (e.g. $text does not fit the level)
     * @throws UnexpectedValueException the renderer did not return the image bytes
     */
    private function render(array $options, string $text): string
    {
        $body = (new QRCode(new QROptions($options)))->render($text);
        if (!is_string($body)) {
            throw new UnexpectedValueException(sprintf('chillerlan/php-qrcode rendered %s instead of the image bytes.', get_debug_type($body)));
        }

        return $body;
    }

    /**
     * Wrap a rendered QR code body into a cacheable inline HTTP Response.
     */
    private function toResponse(string $body, string $contentType, string $filename): Response
    {
        $response = new Response($body, Response::HTTP_OK, ['Content-Type' => $contentType]);

        $disposition = HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $filename);
        $response->headers->set('Content-Disposition', $disposition);
        // defense in depth: no MIME sniffing; an SVG opened directly is a
        // document in the app's origin, so keep any script/reference inert
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ('image/svg+xml' === $contentType) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        }

        // QR output is deterministic for a given input -> safe to cache
        $response->setPublic();
        $response->setMaxAge(86400);
        $response->setEtag(md5($body));

        return $response;
    }
}
