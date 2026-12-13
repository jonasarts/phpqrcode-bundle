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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit\DependencyInjection;

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCodeBundle;
use jonasarts\Bundle\PHPQRCodeBundle\Tests\Support\CollectsSilencedDeprecations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Exercises the bundle's configuration tree and service wiring (no Kernel).
 */
final class BundleExtensionTest extends TestCase
{
    use CollectsSilencedDeprecations;

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        // AbstractBundle's extension reads these kernel parameters when loading
        // (required on Symfony 7.0; defaulted on 8.x). Provide them so the bare
        // test container works across the whole supported Symfony range.
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = (new PHPQRCodeBundle())->getContainerExtension();

        self::assertNotNull($extension);
        $extension->load([] === $config ? [] : [$config], $container);

        return $container;
    }

    public function testExtensionAliasIsPinnedToPhpqrcode(): void
    {
        $extension = (new PHPQRCodeBundle())->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('phpqrcode', $extension->getAlias());
    }

    public function testDefaultParametersAreApplied(): void
    {
        $container = $this->load();

        self::assertSame('Q', $container->getParameter('phpqrcode.default.level'));
        self::assertSame(4, $container->getParameter('phpqrcode.default.size'));
        self::assertSame(3, $container->getParameter('phpqrcode.default.margin'));
        self::assertSame(1500, $container->getParameter('phpqrcode.limits.max_text_length'));
        self::assertNull($container->getParameter('phpqrcode.access.role'));
    }

    public function testCustomConfigurationOverridesDefaults(): void
    {
        $container = $this->load([
            'default' => ['level' => 'H', 'size' => 8, 'margin' => 0],
            'limits' => ['max_text_length' => 500],
            'access' => ['role' => 'ROLE_USER'],
        ]);

        self::assertSame('H', $container->getParameter('phpqrcode.default.level'));
        self::assertSame(8, $container->getParameter('phpqrcode.default.size'));
        self::assertSame(0, $container->getParameter('phpqrcode.default.margin'));
        self::assertSame(500, $container->getParameter('phpqrcode.limits.max_text_length'));
        self::assertSame('ROLE_USER', $container->getParameter('phpqrcode.access.role'));
    }

    public function testMarginUpperBoundMatchesTheRoutes(): void
    {
        $container = $this->load(['default' => ['margin' => 100]]);

        self::assertSame(100, $container->getParameter('phpqrcode.default.margin'));
    }

    /**
     * A configured margin above 75 renders as 75: exactly one silenced
     * deprecation (9.0 rejects it), swept over 0-100.
     */
    public function testMarginAbove75IsDeprecated(): void
    {
        $deprecations = [];
        self::collectSilencedDeprecations($deprecations);

        try {
            for ($margin = 0; $margin <= 100; ++$margin) {
                $deprecations = [];
                $container = $this->load(['default' => ['margin' => $margin]]);

                self::assertSame($margin, $container->getParameter('phpqrcode.default.margin'));
                $expected = $margin > 75
                    ? [sprintf('Since jonasarts/phpqrcode-bundle 8.3: setting "phpqrcode.default.margin" to %d is deprecated and renders as 75; 9.0 rejects a margin above 75.', $margin)]
                    : [];
                self::assertSame($expected, $deprecations, 'margin '.$margin);
            }
        } finally {
            self::stopCollectingDeprecations();
        }
    }

    public function testMarginAboveRouteLimitIsRejected(): void
    {
        // the parameterized routes reject margin > 100 with HTTP 400; the
        // configured default (used by the default routes) must obey the same bound
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/margin/');

        $this->load(['default' => ['margin' => 101]]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'unknown level' => [['default' => ['level' => 'X']], 'level'];
        yield 'size 0' => [['default' => ['size' => 0]], 'size'];
        yield 'size 11' => [['default' => ['size' => 11]], 'size'];
        yield 'negative margin' => [['default' => ['margin' => -1]], 'margin'];
        yield 'max_text_length 0' => [['limits' => ['max_text_length' => 0]], 'max_text_length'];
        // in byte mode no QR code holds more than 2953 bytes (level L)
        yield 'max_text_length above QR capacity' => [['limits' => ['max_text_length' => 2954]], 'max_text_length'];
        yield 'role true' => [['access' => ['role' => true]], 'role'];
        yield 'role integer' => [['access' => ['role' => 1]], 'role'];
        yield 'role empty string' => [['access' => ['role' => '']], 'role'];
        yield 'role whitespace' => [['access' => ['role' => '  ']], 'role'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationIsRejected(array $config, string $key): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/'.$key.'/');

        $this->load($config);
    }

    public function testMaxTextLengthAtQrCapacityIsAccepted(): void
    {
        $container = $this->load(['limits' => ['max_text_length' => 2953]]);

        self::assertSame(2953, $container->getParameter('phpqrcode.limits.max_text_length'));
    }

    /**
     * Calling the service without level/size/margin must render exactly what the
     * default routes render with the bundle's configured defaults.
     */
    public function testServiceDefaultsMatchConfigurationDefaults(): void
    {
        $container = $this->load();
        $level = $container->getParameter('phpqrcode.default.level');
        $size = $container->getParameter('phpqrcode.default.size');
        $margin = $container->getParameter('phpqrcode.default.margin');
        self::assertIsString($level);
        self::assertIsInt($size);
        self::assertIsInt($margin);

        $service = new PHPQRCode();

        self::assertSame(
            $service->generatePNG('defaults', $level, $size, $margin)->getContent(),
            $service->generatePNG('defaults')->getContent(),
            'PNG defaults',
        );
        self::assertSame(
            $service->generateSVG('defaults', $level, $size, $margin)->getContent(),
            $service->generateSVG('defaults')->getContent(),
            'SVG defaults',
        );
    }

    public function testServiceAliasAndControllerAreRegistered(): void
    {
        $container = $this->load();

        self::assertTrue($container->hasDefinition(PHPQRCode::class), 'service is registered');
        self::assertTrue($container->hasAlias(PHPQRCodeInterface::class), 'interface alias is registered');
        self::assertTrue($container->hasDefinition(PHPQRCodeController::class), 'controller is registered');
    }

    public function testPathIsPackageRootForHistoricalResourcePaths(): void
    {
        $path = (new PHPQRCodeBundle())->getPath();

        self::assertSame(\dirname(__DIR__, 3), $path);
        // "@PHPQRCodeBundle/src/Controller/", "@PHPQRCodeBundle/config/routes.php"
        // and the deprecated "@PHPQRCodeBundle/src/Resources/config/routing.yaml"
        // only resolve when the bundle path is the package root (not src/).
        self::assertDirectoryExists($path.'/src/Controller');
        self::assertFileExists($path.'/config/routes.php');
        self::assertFileExists($path.'/config/services.php');
        self::assertFileExists($path.'/src/Resources/config/routing.yaml');
    }
}
