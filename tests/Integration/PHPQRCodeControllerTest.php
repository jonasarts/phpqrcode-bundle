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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Integration;

use chillerlan\QRCode\Data\QRCodeDataException;
use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\BadRequestHttpException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\InvalidConfigurationException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use jonasarts\Bundle\PHPQRCodeBundle\Tests\Support\TestKernel;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException as SymfonyBadRequestHttpException;
use Symfony\Component\Routing\RouterInterface;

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
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertFalse($response->headers->has('Content-Security-Policy'));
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
        $this->assertSvgSecurityHeaders($response);
    }

    /**
     * An SVG opened directly is a document in the app's origin: the route must
     * keep the service's sandboxing CSP and nosniff.
     */
    private function assertSvgSecurityHeaders(Response $response): void
    {
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $response->headers->get('Content-Security-Policy'));
    }

    public function testSvgParameterizedRoutePassesPathValues(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/svg/M/2/1?text=Test');

        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        self::assertSame((new PHPQRCode())->generateSVG('Test', 'M', 2, 1)->getContent(), $response->getContent());
        $this->assertSvgSecurityHeaders($response);
    }

    /**
     * The configured `phpqrcode.default` values must reach the default routes
     * (routes registered through the bundle's config/routes.php).
     */
    public function testDefaultRoutesUseConfiguredDefaults(): void
    {
        $client = self::createClient(['environment' => TestKernel::CUSTOM_ENV]);
        ['level' => $level, 'size' => $size, 'margin' => $margin] = TestKernel::CUSTOM_DEFAULTS;
        $service = new PHPQRCode();

        self::assertSame($service->generatePNG('Configured', $level, $size, $margin)->getContent(), $this->fetchOk($client, '/qr/png?text=Configured'));
        self::assertSame($service->generateSVG('Configured', $level, $size, $margin)->getContent(), $this->fetchOk($client, '/qr/svg?text=Configured'));
    }

    public function testParameterizedRoutesWorkViaRoutesPhp(): void
    {
        $client = self::createClient(['environment' => TestKernel::CUSTOM_ENV]);
        $client->request('GET', '/qr/png/Q/4/3?text=Test');

        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    /**
     * Deprecated since 8.4: applications that still import
     * src/Resources/config/routing.yaml get exactly the routes of
     * config/routes.php (same names, paths, requirements, methods, defaults).
     */
    public function testLegacyRoutingYamlRegistersTheSameRoutes(): void
    {
        self::bootKernel(['environment' => TestKernel::CUSTOM_ENV]);
        $documented = $this->describeRoutes();
        self::ensureKernelShutdown();

        self::bootKernel(['environment' => TestKernel::LEGACY_ROUTING_ENV]);
        $legacy = $this->describeRoutes();

        self::assertNotSame([], $documented);
        self::assertSame($documented, $legacy);
    }

    /**
     * @return array<string, array{path: string, methods: array<int|string, string>, requirements: array<int|string, mixed>, defaults: array<int|string, mixed>}>
     */
    private function describeRoutes(): array
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $routes = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            $routes[$name] = [
                'path' => $route->getPath(),
                'methods' => $route->getMethods(),
                'requirements' => $route->getRequirements(),
                'defaults' => $route->getDefaults(),
            ];
        }
        ksort($routes);

        return $routes;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unmatchedPaths(): iterable
    {
        foreach (['png', 'svg'] as $format) {
            yield $format.' unknown level' => ['/qr/'.$format.'/X/4/3?text=Test'];
            yield $format.' lowercase level' => ['/qr/'.$format.'/q/4/3?text=Test'];
            yield $format.' size not a number' => ['/qr/'.$format.'/Q/abc/3?text=Test'];
            yield $format.' negative size' => ['/qr/'.$format.'/Q/-1/3?text=Test'];
            // more than 9 digits: on Symfony 7.x the int coercion overflowed (HTTP 500)
            yield $format.' size of 10 digits' => ['/qr/'.$format.'/Q/1000000000/3?text=Test'];
            yield $format.' size beyond PHP_INT_MAX' => ['/qr/'.$format.'/Q/99999999999999999999/3?text=Test'];
            yield $format.' margin beyond PHP_INT_MAX' => ['/qr/'.$format.'/Q/4/99999999999999999999?text=Test'];
        }
    }

    #[DataProvider('unmatchedPaths')]
    public function testUnmatchedPathReturns404(string $url): void
    {
        $client = $this->browser();
        $client->request('GET', $url);

        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, int, int, int, ?string}>
     */
    public static function sizeAndMarginBounds(): iterable
    {
        $size = 'Parameter "size" must be between 1 and 10.';
        $margin = 'Parameter "margin" must be between 0 and 100.';

        foreach (['png', 'svg'] as $format) {
            yield $format.' size 0' => [$format, 0, 3, 400, $size];
            yield $format.' size 1' => [$format, 1, 3, 200, null];
            yield $format.' size 10' => [$format, 10, 3, 200, null];
            yield $format.' size 11' => [$format, 11, 3, 400, $size];
            yield $format.' size of 9 digits' => [$format, 999999999, 3, 400, $size];
            yield $format.' margin 0' => [$format, 4, 0, 200, null];
            yield $format.' margin 100' => [$format, 4, 100, 200, null];
            yield $format.' margin 101' => [$format, 4, 101, 400, $margin];
            yield $format.' margin of 9 digits' => [$format, 4, 999999999, 400, $margin];
        }
    }

    /**
     * The messages are part of the contract (kept in a minor), so they are
     * compared in full.
     */
    #[DataProvider('sizeAndMarginBounds')]
    public function testSizeAndMarginBounds(string $format, int $size, int $margin, int $expectedStatus, ?string $expectedMessage): void
    {
        $client = $this->browser();
        $url = sprintf('/qr/%s/L/%d/%d?text=Test', $format, $size, $margin);
        $client->request('GET', $url);

        self::assertSame($expectedStatus, $client->getResponse()->getStatusCode());

        if (null !== $expectedMessage) {
            self::assertSame($expectedMessage, $this->badRequest($client, $url)->getMessage());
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
        self::assertSame('Parameter "text" is required and must not be empty.', $this->badRequest($client, $url)->getMessage());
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
        self::assertSame('Parameter "text" exceeds the maximum length of 1500 bytes.', $this->badRequest($client, $url)->getMessage());
    }

    /**
     * The limit counts bytes, not characters: 750 "ä" are 1500 bytes, 751 are
     * 1502 bytes (but only 751 characters).
     */
    public function testMaxLengthCountsBytes(): void
    {
        $client = $this->browser();
        $client->request('GET', '/qr/png/L/1/0?text='.rawurlencode(str_repeat('ä', 750)));
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $url = '/qr/png/L/1/0?text='.rawurlencode(str_repeat('ä', 751));
        self::assertSame('Parameter "text" exceeds the maximum length of 1500 bytes.', $this->badRequest($client, $url)->getMessage());
    }

    /**
     * A configured `phpqrcode.limits.max_text_length` reaches the routes.
     */
    public function testConfiguredMaxTextLengthIsEnforced(): void
    {
        $client = self::createClient(['environment' => TestKernel::CUSTOM_ENV]);
        $limit = TestKernel::CUSTOM_MAX_TEXT_LENGTH;

        $this->fetchOk($client, '/qr/png?text='.str_repeat('a', $limit));

        $url = '/qr/png?text='.str_repeat('a', $limit + 1);
        self::assertSame(sprintf('Parameter "text" exceeds the maximum length of %d bytes.', $limit), $this->badRequest($client, $url)->getMessage());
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
        self::assertSame('Parameter "text" is too long for error correction level "H".', $badRequest->getMessage());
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
        self::assertSame('Parameter "text" is too long for error correction level "H".', $badRequest->getMessage());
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

    /**
     * The access check runs before anything else: an anonymous request is
     * answered with 401 even when it is invalid (instead of revealing the 400)
     * or carries the ETag (computable from the inputs) of a cached copy
     * (instead of a 304).
     */
    #[DataProvider('allRoutes')]
    public function testAccessIsCheckedBeforeValidationAndRevalidation(string $url): void
    {
        $client = self::createClient(['environment' => TestKernel::SECURED_ENV]);
        $granted = ['PHP_AUTH_USER' => 'granted', 'PHP_AUTH_PW' => 'secret'];

        $client->request('GET', $url, server: $granted);
        $etag = $client->getResponse()->getEtag();
        self::assertNotNull($etag);

        $client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertSame(401, $client->getResponse()->getStatusCode(), 'anonymous with the ETag');

        $client->request('GET', explode('?', $url)[0]);
        self::assertSame(401, $client->getResponse()->getStatusCode(), 'anonymous without text');

        $client->request('GET', str_replace('/Q/4/3', '/Q/11/3', $url));
        self::assertSame(401, $client->getResponse()->getStatusCode(), 'anonymous with an invalid size');

        // granted with the ETag: 304, and not storable by shared caches either
        $client->request('GET', $url, server: $granted + ['HTTP_IF_NONE_MATCH' => $etag]);
        $response = $client->getResponse();
        self::assertSame(304, $response->getStatusCode(), 'granted with the ETag');
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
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
        $this->expectExceptionMessage('"phpqrcode.access.role" is set, but Symfony\'s authorization checker is not available. Install and enable symfony/security-bundle (with a firewall covering the /qr routes), or remove "phpqrcode.access.role".');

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
        // the service is private: PHPQRCodeInterface via DI is the API
        self::assertFalse($container->has(PHPQRCode::class));
        self::assertFalse($container->has(PHPQRCodeInterface::class));
    }
}
