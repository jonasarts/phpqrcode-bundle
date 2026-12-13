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

namespace jonasarts\Bundle\PHPQRCodeBundle\Exception;

/**
 * An invalid request to the QR code routes (`/qr/png`, `/qr/svg`): `?text=`
 * missing, not a string, empty, longer than `phpqrcode.limits.max_text_length`
 * or too long for the error correction level (the chillerlan exception is the
 * previous one), or `size` / `margin` out of range. The kernel answers HTTP 400.
 *
 * Extends Symfony's {@see \Symfony\Component\HttpKernel\Exception\BadRequestHttpException},
 * which the controller threw before 8.3 (same messages), so the status code,
 * existing `catch` blocks and exception listeners keep working. An array in
 * `?text=` was answered with Symfony's own 400 before.
 */
final class BadRequestHttpException extends \Symfony\Component\HttpKernel\Exception\BadRequestHttpException implements PHPQRCodeException
{
}
