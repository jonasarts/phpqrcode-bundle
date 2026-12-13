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

namespace jonasarts\Bundle\PHPQRCodeBundle;

use jonasarts\Bundle\PHPQRCodeBundle\DependencyInjection\Compiler\AccessRoleRequiresSecurityPass;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use Override;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * PHP QR Code Bundle.
 *
 * Thin Symfony wrapper around chillerlan/php-qrcode.
 */
class PHPQRCodeBundle extends AbstractBundle
{
    /**
     * Pin the config/extension alias to "phpqrcode".
     *
     * AbstractBundle would otherwise derive "phpqr_code" from the class name,
     * which would break the historical `phpqrcode:` configuration key.
     */
    protected string $extensionAlias = 'phpqrcode';

    /**
     * Keep the historical root path ("@PHPQRCodeBundle/src/..." in routing).
     */
    #[Override]
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new AccessRoleRequiresSecurityPass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('default')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // level L M Q H
                        ->enumNode('level')
                            ->values(['L', 'M', 'Q', 'H'])
                            ->defaultValue('Q')
                        ->end()
                        // size 1 - 10
                        ->integerNode('size')
                            ->min(1)
                            ->max(10)
                            ->defaultValue(4)
                        ->end()
                        // margin (quiet zone modules) 0 - 100, same bound as the routes;
                        // above 75 it renders as 75, deprecated since 8.3 (9.0 rejects it)
                        ->integerNode('margin')
                            ->min(0)
                            ->max(100)
                            ->defaultValue(3)
                            ->validate()
                                ->ifTrue(static fn (mixed $margin): bool => \is_int($margin) && $margin > PHPQRCodeInterface::MAX_MARGIN)
                                ->then(static function (int $margin): int {
                                    @trigger_error(sprintf('Since jonasarts/phpqrcode-bundle 8.3: setting "phpqrcode.default.margin" to %d is deprecated and renders as %2$d; 9.0 rejects a margin above %2$d.', $margin, PHPQRCodeInterface::MAX_MARGIN), \E_USER_DEPRECATED);

                                    return $margin;
                                })
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('limits')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // hard cap for the ?text= payload in bytes (DoS protection); in
                        // byte mode no QR code holds more than 2953 bytes (level L)
                        ->integerNode('max_text_length')
                            ->min(1)
                            ->max(2953)
                            ->defaultValue(1500)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('access')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // optional role/attribute checked on every route; null = no check
                        ->scalarNode('role')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $role): bool => null !== $role && (!\is_string($role) || '' === trim($role)))
                                ->thenInvalid('"role" must be null or a non-empty role/attribute string, %s given.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array{
     *     default: array{level: string, size: int, margin: int},
     *     limits: array{max_text_length: int},
     *     access: array{role: string|null},
     * } $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('phpqrcode.default.level', $config['default']['level']);
        $builder->setParameter('phpqrcode.default.size', $config['default']['size']);
        $builder->setParameter('phpqrcode.default.margin', $config['default']['margin']);
        $builder->setParameter('phpqrcode.limits.max_text_length', $config['limits']['max_text_length']);
        $builder->setParameter('phpqrcode.access.role', $config['access']['role']);

        $container->import($this->getPath().'/config/services.php');
    }
}
