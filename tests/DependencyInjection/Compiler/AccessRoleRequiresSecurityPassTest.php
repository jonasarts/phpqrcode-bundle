<?php

declare(strict_types=1);

/*
 * This file is part of the PHP QR Code bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\DependencyInjection\Compiler;

use jonasarts\Bundle\PHPQRCodeBundle\DependencyInjection\Compiler\AccessRoleRequiresSecurityPass;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCodeBundle;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * `phpqrcode.access.role` relies on Symfony's authorization checker: without
 * SecurityBundle every request would fail at runtime with HTTP 500, so the
 * container build must fail instead.
 */
final class AccessRoleRequiresSecurityPassTest extends TestCase
{
    public function testRoleWithoutAuthorizationCheckerFailsTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('phpqrcode.access.role', 'ROLE_USER');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/security-bundle/');

        (new AccessRoleRequiresSecurityPass())->process($container);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testRoleWithAuthorizationCheckerPasses(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('phpqrcode.access.role', 'ROLE_USER');
        $container->register('security.authorization_checker', stdClass::class);

        (new AccessRoleRequiresSecurityPass())->process($container);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testNoRoleNeedsNoSecurity(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('phpqrcode.access.role', null);

        (new AccessRoleRequiresSecurityPass())->process($container);
    }

    public function testBundleRegistersThePass(): void
    {
        $container = new ContainerBuilder();
        (new PHPQRCodeBundle())->build($container);

        $passes = array_filter(
            $container->getCompilerPassConfig()->getPasses(),
            static fn (object $pass): bool => $pass instanceof AccessRoleRequiresSecurityPass,
        );

        self::assertCount(1, $passes);
    }
}
