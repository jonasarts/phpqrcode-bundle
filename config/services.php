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

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // the QR code service
    $services->set(PHPQRCode::class);

    // type-hint the interface to receive the service
    $services->alias(PHPQRCodeInterface::class, PHPQRCode::class);

    // the controller (autowired, registered as a service for argument resolution)
    $services->set(PHPQRCodeController::class)
        ->autowire()
        ->autoconfigure()
        ->public()
        ->arg('$defaultLevel', param('phpqrcode.default.level'))
        ->arg('$defaultSize', param('phpqrcode.default.size'))
        ->arg('$defaultMargin', param('phpqrcode.default.margin'))
        ->arg('$maxTextLength', param('phpqrcode.limits.max_text_length'))
        ->arg('$accessRole', param('phpqrcode.access.role'));
};
