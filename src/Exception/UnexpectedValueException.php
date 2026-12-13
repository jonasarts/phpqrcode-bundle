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
 * chillerlan/php-qrcode returned something other than the image bytes. With the
 * options the bundle sets this does not happen; it is an invariant guard, not
 * an input error.
 *
 * Extends the SPL {@see \UnexpectedValueException}.
 */
final class UnexpectedValueException extends \UnexpectedValueException implements PHPQRCodeException
{
}
