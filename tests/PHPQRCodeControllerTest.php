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

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PHPQRCodeControllerTest extends WebTestCase
{
    /**
     * Booting the kernel registers an error/exception handler that the framework
     * does not always restore; drop it so PHPUnit does not flag the test as risky
     * for leaking a handler.
     */
    #[Override]
    protected function tearDown(): void
    {
        restore_exception_handler();

        parent::tearDown();
    }

    private function browser(): KernelBrowser
    {
        return self::createClient();
    }

    public function testPngDefaultRoute(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertStringStartsWith("\x89PNG", (string) $response->getContent());
        self::assertGreaterThan(0, \strlen((string) $response->getContent()));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
    }

    public function testPngParameterizedRoute(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/Q/4/3?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->headers->get('Content-Type'));
    }

    public function testSvgDefaultRoute(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/svg?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        self::assertStringContainsString('<svg', (string) $response->getContent());
    }

    public function testSvgParameterizedRoute(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/svg/Q/4/3?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
    }

    public function testInvalidLevelReturns404(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/X/4/3?text=Test');

        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    public function testOutOfRangeSizeReturns400(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/Q/99/3?text=Test');

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    public function testOutOfRangeMarginReturns400(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/Q/4/101?text=Test');

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyTextUrls(): iterable
    {
        yield 'png, no text parameter' => ['/qr/png'];
        yield 'png, empty text' => ['/qr/png?text='];
        yield 'svg, whitespace only' => ['/qr/svg?text=%20%20'];
        yield 'parameterized png, empty text' => ['/qr/png/Q/4/3?text='];
        yield 'parameterized svg, no text parameter' => ['/qr/svg/Q/4/3'];
    }

    #[DataProvider('emptyTextUrls')]
    public function testEmptyTextReturns400(string $url): void
    {
        $client = $this->browser();
        $client->request('GET', $url);

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    public function testOverlongTextReturns400(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png?text='.str_repeat('A', 2000));

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    /**
     * Level H holds at most 1273 bytes in byte mode (lowercase text; uppercase
     * would use the denser alphanumeric mode), below the default
     * max_text_length (1500): text that passes the length check but exceeds the
     * QR capacity must be a client error, not an HTTP 500.
     */
    public function testPngTextExceedingQrCapacityReturns400(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/H/4/3?text='.str_repeat('a', 1400));

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    public function testSvgTextExceedingQrCapacityReturns400(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/svg/H/4/3?text='.str_repeat('a', 1400));

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    public function testTextAtQrCapacityIsRendered(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/H/1/0?text='.str_repeat('a', 1273));

        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testAccessRoleRejectsAnonymousRequest(): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $client->request('GET', '/qr/png?text=Test');

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    public function testAccessRoleRejectsUserWithoutRole(): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $client->request('GET', '/qr/svg?text=Test', server: ['PHP_AUTH_USER' => 'denied', 'PHP_AUTH_PW' => 'secret']);

        self::assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testAccessRoleAllowsUserWithRole(): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $client->request('GET', '/qr/png?text=Test', server: ['PHP_AUTH_USER' => 'granted', 'PHP_AUTH_PW' => 'secret']);

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->headers->get('Content-Type'));
    }

    /**
     * With an access role, a shared cache (proxy/CDN) must not store the QR
     * code and serve it to users without the role.
     */
    public function testAccessRoleResponseIsNotPubliclyCacheable(): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $client->request('GET', '/qr/svg/Q/4/3?text=Test', server: ['PHP_AUTH_USER' => 'granted', 'PHP_AUTH_PW' => 'secret']);

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
    }
}
