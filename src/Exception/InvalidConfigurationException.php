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
 * The bundle configuration cannot work, detected while the container is built:
 * `phpqrcode.access.role` is set, but Symfony's authorization checker
 * (SecurityBundle) is missing.
 *
 * Extends Symfony's {@see \Symfony\Component\Config\Definition\Exception\InvalidConfigurationException},
 * which the bundle threw before 8.3 (same message), so existing `catch` blocks
 * keep working. Values outside the configuration tree's own rules (e.g. an
 * unknown level, a size out of range) are rejected by Symfony's Config
 * component with its own `InvalidConfigurationException`, not this class.
 */
final class InvalidConfigurationException extends \Symfony\Component\Config\Definition\Exception\InvalidConfigurationException implements PHPQRCodeException
{
}
