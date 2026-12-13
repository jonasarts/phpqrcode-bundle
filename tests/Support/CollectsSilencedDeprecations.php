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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * The bundle's deprecations are silenced (`@trigger_error`), so PHPUnit does
 * not see them; a local error handler collects them. It also fails on a
 * deprecation that is not silenced: that one would break the test suites of
 * applications that fail on deprecations.
 */
trait CollectsSilencedDeprecations
{
    private static ?int $errorReportingBeforeCollecting = null;

    /**
     * Collect every E_USER_DEPRECATED into $deprecations until
     * stopCollectingDeprecations() is called.
     *
     * PHPUnit lowers error_reporting() to the fatal levels while a test runs,
     * which would hide whether `@` was used; it is raised to E_ALL meanwhile.
     * Under `@`, PHP 8 reports only the fatal levels.
     *
     * @param list<string> $deprecations
     */
    private static function collectSilencedDeprecations(array &$deprecations): void
    {
        self::$errorReportingBeforeCollecting = error_reporting(\E_ALL);

        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            Assert::assertSame(0, error_reporting() & $errno, 'the deprecation is not silenced: '.$message);
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);
    }

    private static function stopCollectingDeprecations(): void
    {
        restore_error_handler();

        if (null !== self::$errorReportingBeforeCollecting) {
            error_reporting(self::$errorReportingBeforeCollecting);
            self::$errorReportingBeforeCollecting = null;
        }
    }
}
