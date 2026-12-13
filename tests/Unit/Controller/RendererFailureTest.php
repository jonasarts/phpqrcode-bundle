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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit\Controller;

use chillerlan\QRCode\Data\QRCodeDataException;
use chillerlan\QRCode\QRCodeException;
use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\BadRequestHttpException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\UnexpectedValueException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Only text that does not fit the level is a client error (HTTP 400). Any
 * other failure of the renderer is a server error: the controller lets it pass
 * unchanged, so the kernel answers HTTP 500.
 */
final class RendererFailureTest extends TestCase
{
    /**
     * Call every action with a renderer that throws $failure and return what
     * each action threw, keyed by action.
     *
     * @return array<string, Throwable|null>
     */
    private function thrownByEveryAction(Throwable $failure): array
    {
        $qr = $this->createStub(PHPQRCodeInterface::class);
        $qr->method('generatePNG')->willThrowException($failure);
        $qr->method('generateSVG')->willThrowException($failure);

        $controller = new PHPQRCodeController($qr, 'Q', 4, 3, 1500);
        $actions = [
            'png' => static fn (): mixed => $controller->getQRCodePNGAction(Request::create('/?text=fail'), 'Q', 4, 3),
            'png default' => static fn (): mixed => $controller->getQRCodePNGwDefaultsAction(Request::create('/?text=fail')),
            'svg' => static fn (): mixed => $controller->getQRCodeSVGAction(Request::create('/?text=fail'), 'Q', 4, 3),
            'svg default' => static fn (): mixed => $controller->getQRCodeSVGwDefaultsAction(Request::create('/?text=fail')),
        ];

        $thrown = [];
        foreach ($actions as $action => $call) {
            $thrown[$action] = null;

            try {
                $call();
            } catch (Throwable $throwable) {
                $thrown[$action] = $throwable;
            }
        }

        return $thrown;
    }

    public function testOtherRendererExceptionsPassThroughUnchanged(): void
    {
        foreach ([new QRCodeException('renderer failed'), new UnexpectedValueException('no bytes')] as $failure) {
            foreach ($this->thrownByEveryAction($failure) as $action => $thrown) {
                self::assertSame($failure, $thrown, $action.': '.$failure::class);
            }
        }
    }

    public function testTextThatDoesNotFitTheLevelIsABadRequest(): void
    {
        $failure = new QRCodeDataException('estimated data exceeds 1 bits');

        foreach ($this->thrownByEveryAction($failure) as $action => $thrown) {
            self::assertInstanceOf(BadRequestHttpException::class, $thrown, $action);
            self::assertSame('Parameter "text" is too long for error correction level "Q".', $thrown->getMessage(), $action);
            self::assertSame($failure, $thrown->getPrevious(), $action);
        }
    }
}
