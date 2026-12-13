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

namespace jonasarts\Bundle\PHPQRCodeBundle\DependencyInjection\Compiler;

use jonasarts\Bundle\PHPQRCodeBundle\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Fails the container build when `phpqrcode.access.role` is set but Symfony's
 * authorization checker (SecurityBundle) is missing. Otherwise the controller's
 * access check would throw on every request (HTTP 500), visible only at runtime.
 *
 * @internal
 */
final class AccessRoleRequiresSecurityPass implements CompilerPassInterface
{
    /**
     * @throws InvalidConfigurationException `phpqrcode.access.role` is set without SecurityBundle
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('phpqrcode.access.role') || null === $container->getParameter('phpqrcode.access.role')) {
            return;
        }

        if ($container->has('security.authorization_checker')) {
            return;
        }

        throw new InvalidConfigurationException('"phpqrcode.access.role" is set, but Symfony\'s authorization checker is not available. Install and enable symfony/security-bundle (with a firewall covering the /qr routes), or remove "phpqrcode.access.role".');
    }
}
