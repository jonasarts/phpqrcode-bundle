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
 * The "custom" environment sets non-default `phpqrcode.default` and
 * `phpqrcode.limits` values and imports the routes through the bundle's
 * documented `config/routes.php`; the "legacy_routing" environment imports them
 * through the deprecated `src/Resources/config/routing.yaml`.
 */
class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const SECURED_ENV = 'secured';

    /**
     * Non-default `phpqrcode.default` values, routes imported via the bundle's
     * documented `config/routes.php`.
     */
    public const CUSTOM_ENV = 'custom';

    /**
     * Default configuration, routes imported via the deprecated
     * `src/Resources/config/routing.yaml` (forwards to `config/routes.php`).
     */
    public const LEGACY_ROUTING_ENV = 'legacy_routing';

    public const CUSTOM_DEFAULTS = ['level' => 'H', 'size' => 7, 'margin' => 0];

    /**
     * Non-default `phpqrcode.limits.max_text_length` of the "custom" environment.
     */
    public const CUSTOM_MAX_TEXT_LENGTH = 12;

    /**
     * `phpqrcode.access.role` without SecurityBundle: the build must fail.
     */
    public const MISCONFIGURED_ENV = 'misconfigured';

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

        if (self::MISCONFIGURED_ENV === $this->environment) {
            $container->extension('phpqrcode', [
                'access' => ['role' => self::ACCESS_ROLE],
            ]);

            return;
        }

        if (self::CUSTOM_ENV === $this->environment) {
            $container->extension('phpqrcode', [
                'default' => self::CUSTOM_DEFAULTS,
                'limits' => ['max_text_length' => self::CUSTOM_MAX_TEXT_LENGTH],
            ]);

            return;
        }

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
        if (self::CUSTOM_ENV === $this->environment) {
            // the way docs/01-install.md tells applications to register the routes
            $routes->import('@PHPQRCodeBundle/config/routes.php');

            return;
        }

        if (self::LEGACY_ROUTING_ENV === $this->environment) {
            // deprecated since 8.3: existing applications import this file
            $routes->import('@PHPQRCodeBundle/src/Resources/config/routing.yaml');

            return;
        }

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
        return $this->tempDir();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->tempDir().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->tempDir().'/logs';
    }

    /**
     * Temp dir unique per checkout, PHP version and installed dependency set.
     *
     * The compiled container is not invalidated when vendor/ changes, so a
     * shared dir lets one checkout (e.g. PHP 8.3 + Symfony 7.4) load a container
     * compiled by another (PHP 8.5 + Symfony 8) and fail with missing classes.
     */
    private function tempDir(): string
    {
        $root = \dirname(__DIR__, 2);
        $installed = $root.'/vendor/composer/installed.json';
        $key = hash('xxh128', $root.'|'.\PHP_VERSION.'|'.(is_file($installed) ? (string) filemtime($installed) : ''));

        return sys_get_temp_dir().'/phpqrcode-bundle/'.$key;
    }
}
