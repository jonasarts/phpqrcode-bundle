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

use chillerlan\QRCode\Data\QRCodeDataException;
use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\BadRequestHttpException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\InvalidConfigurationException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException as SymfonyBadRequestHttpException;

final class PHPQRCodeControllerTest extends WebTestCase
{
    /**
     * @var callable|null exception handler active before the test
     */
    private $exceptionHandlerBefore;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->exceptionHandlerBefore = $this->currentExceptionHandler();
    }

    /**
     * Booting the kernel registers Symfony's ErrorHandler as exception handler
     * and does not remove it on shutdown (Symfony 7.0 does; newer versions and a
     * kernel whose boot fails don't). Undo exactly what this test added, so
     * PHPUnit does not flag the test as risky and no foreign handler is removed.
     */
    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        for ($i = 0; $i < 10 && $this->currentExceptionHandler() !== $this->exceptionHandlerBefore; ++$i) {
            restore_exception_handler();
        }
    }

    /**
     * Read the active exception handler without changing it (get_exception_handler()
     * needs PHP 8.5): set_exception_handler() pushes and returns the current one,
     * restore_exception_handler() pops it back.
     */
    private function currentExceptionHandler(): ?callable
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }

    private function browser(): KernelBrowser
    {
        return self::createClient();
    }

    /**
     * GET the URL again with exception catching disabled and return the
     * exception, so a 400 test can tell *which* check rejected the request
     * (e.g. length limit vs. QR capacity) from its message. It is caught as
     * Symfony's BadRequestHttpException, as before 8.3 (BC), and must be the
     * bundle's own subclass.
     */
    private function badRequest(KernelBrowser $client, string $url): BadRequestHttpException
    {
        $client->catchExceptions(false);

        try {
            $client->request('GET', $url);
        } catch (SymfonyBadRequestHttpException $symfonyBadRequestHttpException) {
            self::assertSame(BadRequestHttpException::class, $symfonyBadRequestHttpException::class);
            self::assertInstanceOf(BadRequestHttpException::class, $symfonyBadRequestHttpException);
            self::assertSame(400, $symfonyBadRequestHttpException->getStatusCode());

            return $symfonyBadRequestHttpException;
        } finally {
            $client->catchExceptions(true);
        }

        self::fail('Expected a BadRequestHttpException for '.$url);
    }

    /**
     * GET the URL, assert HTTP 200 and return the body.
     */
    private function fetchOk(KernelBrowser $client, string $url): string
    {
        $client->request('GET', $url);
        self::assertSame(200, $client->getResponse()->getStatusCode(), $url);

        return (string) $client->getResponse()->getContent();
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

    /**
     * Non-default path values (the config defaults are Q/4/3), compared
     * byte-for-byte with the service output: catches ignored or swapped
     * level/size/margin.
     */
    public function testPngParameterizedRoutePassesPathValues(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/H/6/0?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame((new PHPQRCode())->generatePNG('Test', 'H', 6, 0)->getContent(), $response->getContent());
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

    public function testSvgParameterizedRoutePassesPathValues(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/svg/M/2/1?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        self::assertSame((new PHPQRCode())->generateSVG('Test', 'M', 2, 1)->getContent(), $response->getContent());
    }

    /**
     * The configured `phpqrcode.default` values must reach the default routes
     * (routes registered through the bundle's routing.yaml).
     */
    public function testDefaultRoutesUseConfiguredDefaults(): void
    {
        $client = self::createClient(['environment' => TestKernel::CUSTOM_ENV]);
        ['level' => $level, 'size' => $size, 'margin' => $margin] = TestKernel::CUSTOM_DEFAULTS;
        $service = new PHPQRCode();

        self::assertSame($service->generatePNG('Configured', $level, $size, $margin)->getContent(), $this->fetchOk($client, '/qr/png?text=Configured'));
        self::assertSame($service->generateSVG('Configured', $level, $size, $margin)->getContent(), $this->fetchOk($client, '/qr/svg?text=Configured'));
    }

    public function testParameterizedRoutesWorkViaRoutingYaml(): void
    {
        $client = self::createClient(['environment' => TestKernel::CUSTOM_ENV]);
        $client->request('GET', '/qr/png/Q/4/3?text=Test');

        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testInvalidLevelReturns404(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/X/4/3?text=Test');

        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, int, int, int, ?string}>
     */
    public static function sizeAndMarginBounds(): iterable
    {
        foreach (['png', 'svg'] as $format) {
            yield $format.' size 0' => [$format, 0, 3, 400, '"size"'];
            yield $format.' size 1' => [$format, 1, 3, 200, null];
            yield $format.' size 10' => [$format, 10, 3, 200, null];
            yield $format.' size 11' => [$format, 11, 3, 400, '"size"'];
            yield $format.' margin 0' => [$format, 4, 0, 200, null];
            yield $format.' margin 100' => [$format, 4, 100, 200, null];
            yield $format.' margin 101' => [$format, 4, 101, 400, '"margin"'];
        }
    }

    #[DataProvider('sizeAndMarginBounds')]
    public function testSizeAndMarginBounds(string $format, int $size, int $margin, int $expectedStatus, ?string $rejectedParameter): void
    {
        $client = $this->browser();
        $url = sprintf('/qr/%s/L/%d/%d?text=Test', $format, $size, $margin);
        $client->request('GET', $url);

        self::assertSame($expectedStatus, $client->getResponse()->getStatusCode());

        if (null !== $rejectedParameter) {
            self::assertStringContainsString('Parameter '.$rejectedParameter, $this->badRequest($client, $url)->getMessage());
        }
    }

    public function testMatchingEtagReturns304(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png?text=Cache');

        $etag = $client->getResponse()->getEtag();
        self::assertNotNull($etag);

        $client->request('GET', '/qr/png?text=Cache', server: ['HTTP_IF_NONE_MATCH' => $etag]);

        self::assertSame(304, $client->getResponse()->getStatusCode());
        self::assertSame('', $client->getResponse()->getContent());
    }

    public function testForeignEtagReturns200(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png?text=Cache', server: ['HTTP_IF_NONE_MATCH' => '"not-the-etag"']);

        self::assertSame(200, $client->getResponse()->getStatusCode());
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
        self::assertStringContainsString('is required and must not be empty', $this->badRequest($client, $url)->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonStringTextUrls(): iterable
    {
        yield 'png, list' => ['/qr/png?text[]=a'];
        yield 'svg, map' => ['/qr/svg?text[a]=b'];
        yield 'parameterized png, nested' => ['/qr/png/Q/4/3?text[a][b]=c'];
        yield 'parameterized svg, empty list' => ['/qr/svg/Q/4/3?text[]='];
    }

    /**
     * An array in ?text= is a client error of the bundle's own type, not
     * Symfony's BadRequestException from InputBag::getString().
     */
    #[DataProvider('nonStringTextUrls')]
    public function testNonStringTextReturns400(string $url): void
    {
        $client = $this->browser();
        $client->request('GET', $url);

        self::assertSame(400, $client->getResponse()->getStatusCode());
        self::assertSame('Parameter "text" must be a string.', $this->badRequest($client, $url)->getMessage());
    }

    /**
     * max_text_length defaults to 1500 bytes. Uppercase text at level L uses
     * the alphanumeric mode (4296 chars), so the QR capacity does not interfere.
     */
    public function testTextAtMaxLengthIsRendered(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/L/1/0?text='.str_repeat('A', 1500));

        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testTextAboveMaxLengthReturns400(): void
    {
        $client = $this->browser();
        $url = '/qr/png/L/1/0?text='.str_repeat('A', 1501);
        $client->request('GET', $url);

        self::assertSame(400, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('exceeds the maximum length of 1500 bytes', $this->badRequest($client, $url)->getMessage());
    }

    /**
     * Level H holds at most 1273 bytes in byte mode (lowercase text; uppercase
     * would use the denser alphanumeric mode), below the default
     * max_text_length (1500): text that passes the length check but exceeds the
     * QR capacity must be a client error, not an HTTP 500. The chillerlan
     * exception is kept as the previous one.
     */
    public function testPngTextExceedingQrCapacityReturns400(): void
    {
        $client = $this->browser();
        $url = '/qr/png/H/4/3?text='.str_repeat('a', 1400);
        $client->request('GET', $url);

        self::assertSame(400, $client->getResponse()->getStatusCode());
        $badRequest = $this->badRequest($client, $url);
        self::assertStringContainsString('too long for error correction level "H"', $badRequest->getMessage());
        self::assertInstanceOf(QRCodeDataException::class, $badRequest->getPrevious());
        self::assertMatchesRegularExpression('/^estimated data exceeds \d+ bits$/', $badRequest->getPrevious()->getMessage());
    }

    public function testSvgTextExceedingQrCapacityReturns400(): void
    {
        $client = $this->browser();
        $url = '/qr/svg/H/4/3?text='.str_repeat('a', 1400);
        $client->request('GET', $url);

        self::assertSame(400, $client->getResponse()->getStatusCode());
        $badRequest = $this->badRequest($client, $url);
        self::assertStringContainsString('too long for error correction level "H"', $badRequest->getMessage());
        self::assertInstanceOf(QRCodeDataException::class, $badRequest->getPrevious());
        self::assertMatchesRegularExpression('/^estimated data exceeds \d+ bits$/', $badRequest->getPrevious()->getMessage());
    }

    public function testTextAtQrCapacityIsRendered(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/H/1/0?text='.str_repeat('a', 1273));

        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function allRoutes(): iterable
    {
        yield 'png default' => ['/qr/png?text=Test'];
        yield 'svg default' => ['/qr/svg?text=Test'];
        yield 'png parameterized' => ['/qr/png/Q/4/3?text=Test'];
        yield 'svg parameterized' => ['/qr/svg/Q/4/3?text=Test'];
    }

    #[DataProvider('allRoutes')]
    public function testAccessRoleRejectsAnonymousRequest(string $url): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $client->request('GET', $url);

        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    #[DataProvider('allRoutes')]
    public function testAccessRoleRejectsUserWithoutRole(string $url): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $client->request('GET', $url, server: ['PHP_AUTH_USER' => 'denied', 'PHP_AUTH_PW' => 'secret']);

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

    public function testAccessRoleWithoutSecurityBundleFailsAtBoot(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/security-bundle/');

        self::bootKernel(['environment' => TestKernel::MISCONFIGURED_ENV]);
    }

    /**
     * services.yaml declares the controller public (fetchable by id, BC). Checked
     * against the real container: self::getContainer() is the test container,
     * which also exposes private services.
     */
    public function testControllerIsPublicInTheRealContainer(): void
    {
        self::bootKernel();
        $container = self::$kernel?->getContainer();
        self::assertNotNull($container);

        self::assertTrue($container->has(PHPQRCodeController::class));
        self::assertInstanceOf(PHPQRCodeController::class, $container->get(PHPQRCodeController::class));
    }
}
