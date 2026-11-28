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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests;

use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCodeBundle;
use Override;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Minimal kernel to exercise the bundle in functional (WebTestCase) tests.
 *
 * The "secured" environment additionally enables SecurityBundle (HTTP basic auth,
 * in-memory users) and sets `phpqrcode.access.role`, to cover the access check.
 */
class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const SECURED_ENV = 'secured';

    public const ACCESS_ROLE = 'ROLE_QR';

    #[Override]
    public function registerBundles(): iterable
    {
        $bundles = [
            new FrameworkBundle(),
            new PHPQRCodeBundle(),
        ];

        if (self::SECURED_ENV === $this->environment) {
            $bundles[] = new SecurityBundle();
        }

        return $bundles;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'phpqrcode-test',
            'test' => true,
            'http_method_override' => false,
            'php_errors' => ['log' => true],
        ]);

        if (self::SECURED_ENV !== $this->environment) {
            return;
        }

        $container->extension('phpqrcode', [
            'access' => ['role' => self::ACCESS_ROLE],
        ]);

        $container->extension('security', [
            'password_hashers' => [
                InMemoryUser::class => 'plaintext',
            ],
            'providers' => [
                'users' => [
                    'memory' => [
                        'users' => [
                            'granted' => ['password' => 'secret', 'roles' => [self::ACCESS_ROLE]],
                            'denied' => ['password' => 'secret', 'roles' => ['ROLE_USER']],
                        ],
                    ],
                ],
            ],
            'firewalls' => [
                'main' => [
                    'stateless' => true,
                    'provider' => 'users',
                    'http_basic' => null,
                ],
            ],
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PHPQRCodeBundle/src/Controller/', 'attribute');
    }

    /**
     * Keep the kernel's project (and thus config) dir out of the bundle root: in
     * debug mode FrameworkBundle dumps `<project>/config/reference.php`, which
     * would otherwise land in this repo's `config/` and ship with the dist.
     */
    #[Override]
    public function getProjectDir(): string
    {
        return sys_get_temp_dir().'/phpqrcode-bundle';
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phpqrcode-bundle/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phpqrcode-bundle/logs';
    }
}
