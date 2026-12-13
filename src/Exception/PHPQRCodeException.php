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

use Throwable;

/**
 * Base interface of every exception this bundle throws.
 *
 * Catch it to handle any error of the bundle in one place. The concrete classes
 * extend the SPL or Symfony exception of the same name; for those the bundle
 * threw before 8.3, existing `catch` blocks keep working.
 *
 * Not covered (they pass through unchanged and do not implement this
 * interface):
 * - exceptions of chillerlan/php-qrcode from PHPQRCodeInterface::generatePNG()
 *   / generateSVG(), all `chillerlan\QRCode\QRCodeException`; the one an
 *   application can cause is `chillerlan\QRCode\Data\QRCodeDataException`
 *   (the text does not fit the error correction level). 9.0 wraps them in the
 *   bundle's own exceptions;
 * - Symfony's access check in the controller (`phpqrcode.access.role`), which
 *   the security firewall turns into a login redirect, 401 or 403.
 */
interface PHPQRCodeException extends Throwable
{
}
