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
use chillerlan\QRCode\QRCodeException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\UnexpectedValueException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a QR code into a cacheable inline HTTP response.
 *
 * In 8.x the only input it rejects is text that does not fit the error
 * correction level; an unknown $level and $size / $margin / colors out of range
 * still render (normalized), but are deprecated and rejected in 9.0. The bundle's own
 * exceptions implement
 * {@see \jonasarts\Bundle\PHPQRCodeBundle\Exception\PHPQRCodeException}.
 */
interface PHPQRCodeInterface
{
    /**
     * Largest module size in pixels (the renderer's bound).
     */
    public const int MAX_SIZE = 50;

    /**
     * Largest quiet zone in modules (the renderer's bound). The bundle's
     * controller never passes a larger margin.
     */
    public const int MAX_MARGIN = 75;

    /**
     * Renders $text as a PNG image (`image/png`).
     *
     * @param string $text       the content; any byte string, at most what fits
     *                           the error correction level (2953 bytes at "L",
     *                           1273 at "H" in byte mode)
     * @param string $level      error correction level L, M, Q or H (case
     *                           insensitive); another value is deprecated since
     *                           8.3 and falls back to "L" (9.0 throws an
     *                           InvalidArgumentException)
     * @param int    $size       module size in pixels, 1-MAX_SIZE (50);
     *                           another value is deprecated since 8.3 and
     *                           clamped (9.0 throws an InvalidArgumentException)
     * @param int    $margin     quiet zone in modules, 0-MAX_MARGIN (75);
     *                           another value is deprecated since 8.3 and
     *                           clamped (9.0 throws an InvalidArgumentException)
     * @param int    $back_color background color, 0x000000-0xFFFFFF; another
     *                           value is deprecated since 8.3 and masked to
     *                           its low 24 bits (9.0 throws an
     *                           InvalidArgumentException)
     * @param int    $fore_color foreground color, same range as $back_color
     *
     * @throws QRCodeDataException      $text does not fit the error correction
     *                                  level (passes through from
     *                                  chillerlan/php-qrcode; 9.0 wraps it)
     * @throws QRCodeException          any other failure of chillerlan/php-qrcode
     *                                  (not expected with the bundle's options)
     * @throws UnexpectedValueException chillerlan/php-qrcode did not return the
     *                                  image bytes (invariant guard)
     */
    public function generatePNG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response;

    /**
     * Renders $text as an SVG image (`image/svg+xml`).
     *
     * @param string $text       the content; any byte string, at most what fits
     *                           the error correction level (2953 bytes at "L",
     *                           1273 at "H" in byte mode)
     * @param string $level      error correction level L, M, Q or H (case
     *                           insensitive); another value is deprecated since
     *                           8.3 and falls back to "L" (9.0 throws an
     *                           InvalidArgumentException)
     * @param int    $size       module size in pixels, 1-MAX_SIZE (50);
     *                           another value is deprecated since 8.3 and
     *                           clamped (9.0 throws an InvalidArgumentException)
     * @param int    $margin     quiet zone in modules, 0-MAX_MARGIN (75);
     *                           another value is deprecated since 8.3 and
     *                           clamped (9.0 throws an InvalidArgumentException)
     * @param int    $back_color background color, 0x000000-0xFFFFFF; another
     *                           value is deprecated since 8.3 and masked to
     *                           its low 24 bits (9.0 throws an
     *                           InvalidArgumentException)
     * @param int    $fore_color foreground color, same range as $back_color
     *
     * @throws QRCodeDataException      $text does not fit the error correction
     *                                  level (passes through from
     *                                  chillerlan/php-qrcode; 9.0 wraps it)
     * @throws QRCodeException          any other failure of chillerlan/php-qrcode
     *                                  (not expected with the bundle's options)
     * @throws UnexpectedValueException chillerlan/php-qrcode did not return the
     *                                  image bytes (invariant guard)
     */
    public function generateSVG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response;
}
