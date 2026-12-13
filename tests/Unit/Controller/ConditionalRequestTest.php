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

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use PHPUnit\Framework\TestCase;
use Stringable;
use Symfony\Component\HttpFoundation\Request;

/**
 * The ETag is derived from the inputs, so a conditional request is answered
 * with 304 before the QR code is rendered (rendering is the expensive part).
 */
final class ConditionalRequestTest extends TestCase
{
    private function controller(PHPQRCodeInterface $qr): PHPQRCodeController
    {
        return new PHPQRCodeController($qr, 'Q', 4, 3, 1500);
    }

    private function etagFor(string $url): string
    {
        $response = $this->controller(new PHPQRCode())->getQRCodePNGwDefaultsAction(Request::create($url));
        $etag = $response->getEtag();
        self::assertNotNull($etag);

        return $etag;
    }

    public function testMatchingEtagIsAnsweredWithoutRendering(): void
    {
        $etag = $this->etagFor('/qr/png?text=Cache');

        $qr = $this->createMock(PHPQRCodeInterface::class);
        $qr->expects(self::never())->method('generatePNG');

        $request = Request::create('/qr/png?text=Cache');
        $request->headers->set('If-None-Match', $etag);

        $response = $this->controller($qr)->getQRCodePNGwDefaultsAction($request);

        self::assertSame(304, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame('86400', $response->headers->getCacheControlDirective('max-age'));
    }

    public function testEtagIsWeakAndDependsOnEveryInput(): void
    {
        $base = $this->etagFor('/qr/png?text=Cache');

        self::assertStringStartsWith('W/"', $base);
        self::assertSame($base, $this->etagFor('/qr/png?text=Cache'), 'deterministic');
        self::assertNotSame($base, $this->etagFor('/qr/png?text=Other'), 'text');

        $controller = $this->controller(new PHPQRCode());
        $variants = [
            $controller->getQRCodePNGAction(Request::create('/?text=Cache'), 'Q', 4, 3)->getEtag(),
            $controller->getQRCodePNGAction(Request::create('/?text=Cache'), 'H', 4, 3)->getEtag(),
            $controller->getQRCodePNGAction(Request::create('/?text=Cache'), 'Q', 5, 3)->getEtag(),
            $controller->getQRCodePNGAction(Request::create('/?text=Cache'), 'Q', 4, 2)->getEtag(),
            $controller->getQRCodeSVGAction(Request::create('/?text=Cache'), 'Q', 4, 3)->getEtag(),
        ];

        self::assertCount(5, array_unique($variants), 'level, size, margin and format change the ETag');
    }

    /**
     * A margin above 75 renders the same image as 75, so it gets the same
     * ETag: one image, one cache entry. Swept over 75-100 on both formats; 74
     * differs.
     */
    public function testMarginsAboveTheRenderedMaximumShareTheEtagOf75(): void
    {
        $controller = $this->controller(new PHPQRCode());
        $etag = static fn (string $format, int $margin): ?string => ('png' === $format
            ? $controller->getQRCodePNGAction(Request::create('/?text=Cache'), 'Q', 4, $margin)
            : $controller->getQRCodeSVGAction(Request::create('/?text=Cache'), 'Q', 4, $margin))->getEtag();

        foreach (['png', 'svg'] as $format) {
            $at75 = $etag($format, 75);
            self::assertNotNull($at75);

            for ($margin = 76; $margin <= 100; ++$margin) {
                self::assertSame($at75, $etag($format, $margin), $format.' margin '.$margin);
            }

            self::assertNotSame($at75, $etag($format, 74), $format.' margin 74');
        }
    }

    /**
     * A scalar or Stringable `text` (only possible in a request built in
     * code, e.g. a sub-request) is cast as InputBag::getString() did before
     * 8.3: it renders like its string form instead of being rejected as "not a
     * string".
     */
    public function testScalarTextIsCastLikeItsStringForm(): void
    {
        $controller = $this->controller(new PHPQRCode());
        $stringable = new class implements Stringable {
            public function __toString(): string
            {
                return 'stringable';
            }
        };

        foreach ([[123, '123'], [1.5, '1.5'], [true, '1'], [$stringable, 'stringable']] as [$scalar, $string]) {
            $fromScalar = $controller->getQRCodePNGwDefaultsAction(Request::create('/', 'GET', ['text' => $scalar]));
            $fromString = $controller->getQRCodePNGwDefaultsAction(Request::create('/', 'GET', ['text' => $string]));

            self::assertSame(200, $fromScalar->getStatusCode(), $string);
            self::assertSame(md5((string) $fromString->getContent()), md5((string) $fromScalar->getContent()), $string);
        }
    }
}
