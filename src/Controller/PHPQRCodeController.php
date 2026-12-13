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

namespace jonasarts\Bundle\PHPQRCodeBundle\Controller;

use chillerlan\QRCode\Data\QRCodeDataException;
use chillerlan\QRCode\QRCodeException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\BadRequestHttpException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\UnexpectedValueException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use Stringable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * HTTP routes rendering QR codes (/qr/png, /qr/svg).
 *
 * @final since 8.2, will be final in 9.0; write your own controller and use
 *        PHPQRCodeInterface instead of extending this class
 */
#[Route('/qr')]
class PHPQRCodeController extends AbstractController
{
    /**
     * At most 9 digits, so a path value always fits an int (also on 32-bit):
     * on Symfony 7.x a longer number made the int coercion of the action
     * argument fail with a TypeError (HTTP 500) before the access check.
     */
    private const array PATH_REQUIREMENTS = ['level' => 'L|M|Q|H', 'size' => '\d{1,9}', 'margin' => '\d{1,9}'];

    public function __construct(
        private readonly PHPQRCodeInterface $qr,
        private readonly string $defaultLevel,
        private readonly int $defaultSize,
        private readonly int $defaultMargin,
        private readonly int $maxTextLength,
        private readonly ?string $accessRole = null,
    ) {
    }

    /**
     * Answers HTTP 400 (the bundle's BadRequestHttpException) when `?text=` is
     * missing, not a string, empty, longer than `phpqrcode.limits.max_text_length` or too
     * long for the level, or `size` / `margin` is out of range. With
     * `phpqrcode.access.role` set, Symfony's access check runs first (login
     * redirect, 401 or 403).
     *
     * A failure of the renderer is a server error (HTTP 500).
     *
     * @throws BadRequestHttpException
     * @throws \Symfony\Component\Security\Core\Exception\AccessDeniedException
     * @throws QRCodeException
     * @throws UnexpectedValueException
     */
    #[Route('/png/{level}/{size}/{margin}', name: 'qrcode_png', requirements: self::PATH_REQUIREMENTS)]
    public function getQRCodePNGAction(Request $request, string $level, int $size, int $margin): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);
        $this->assertValidParams($size, $margin);

        return $this->qrResponse($request, 'png', $text, $level, $size, $margin);
    }

    /**
     * Renders with the configured defaults. Answers HTTP 400 (the bundle's
     * BadRequestHttpException) when `?text=` is missing, not a string, empty,
     * longer than `phpqrcode.limits.max_text_length` or too long for the
     * configured level.
     * With `phpqrcode.access.role` set, Symfony's access check runs first
     * (login redirect, 401 or 403).
     *
     * A failure of the renderer is a server error (HTTP 500).
     *
     * @throws BadRequestHttpException
     * @throws \Symfony\Component\Security\Core\Exception\AccessDeniedException
     * @throws QRCodeException
     * @throws UnexpectedValueException
     */
    #[Route('/png', name: 'qrcode_png_default')]
    public function getQRCodePNGwDefaultsAction(Request $request): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);

        return $this->qrResponse($request, 'png', $text, $this->defaultLevel, $this->defaultSize, $this->defaultMargin);
    }

    /**
     * Answers HTTP 400 (the bundle's BadRequestHttpException) when `?text=` is
     * missing, not a string, empty, longer than `phpqrcode.limits.max_text_length` or too
     * long for the level, or `size` / `margin` is out of range. With
     * `phpqrcode.access.role` set, Symfony's access check runs first (login
     * redirect, 401 or 403).
     *
     * A failure of the renderer is a server error (HTTP 500).
     *
     * @throws BadRequestHttpException
     * @throws \Symfony\Component\Security\Core\Exception\AccessDeniedException
     * @throws QRCodeException
     * @throws UnexpectedValueException
     */
    #[Route('/svg/{level}/{size}/{margin}', name: 'qrcode_svg', requirements: self::PATH_REQUIREMENTS)]
    public function getQRCodeSVGAction(Request $request, string $level, int $size, int $margin): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);
        $this->assertValidParams($size, $margin);

        return $this->qrResponse($request, 'svg', $text, $level, $size, $margin);
    }

    /**
     * Renders with the configured defaults. Answers HTTP 400 (the bundle's
     * BadRequestHttpException) when `?text=` is missing, not a string, empty,
     * longer than `phpqrcode.limits.max_text_length` or too long for the
     * configured level.
     * With `phpqrcode.access.role` set, Symfony's access check runs first
     * (login redirect, 401 or 403).
     *
     * A failure of the renderer is a server error (HTTP 500).
     *
     * @throws BadRequestHttpException
     * @throws \Symfony\Component\Security\Core\Exception\AccessDeniedException
     * @throws QRCodeException
     * @throws UnexpectedValueException
     */
    #[Route('/svg', name: 'qrcode_svg_default')]
    public function getQRCodeSVGwDefaultsAction(Request $request): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);

        return $this->qrResponse($request, 'svg', $text, $this->defaultLevel, $this->defaultSize, $this->defaultMargin);
    }

    /**
     * Enforce the configured access role, if any.
     */
    private function denyUnlessAllowed(): void
    {
        if (null !== $this->accessRole) {
            $this->denyAccessUnlessGranted($this->accessRole);
        }
    }

    /**
     * Read and validate the ?text= query parameter (required, string,
     * DoS-bounded). Read via all(): InputBag::getString() would throw Symfony's
     * BadRequestException for an array (`?text[]=`) instead of the bundle's.
     * A scalar or Stringable (only possible in a request built in code) is
     * cast, as getString() did.
     *
     * @throws BadRequestHttpException
     */
    private function resolveText(Request $request): string
    {
        $text = $request->query->all()['text'] ?? '';

        if (\is_scalar($text) || $text instanceof Stringable) {
            $text = (string) $text;
        }

        if (!\is_string($text)) {
            throw new BadRequestHttpException('Parameter "text" must be a string.');
        }

        if (\strlen($text) > $this->maxTextLength) {
            throw new BadRequestHttpException(sprintf('Parameter "text" exceeds the maximum length of %d bytes.', $this->maxTextLength));
        }

        $text = trim($text);

        if ('' === $text) {
            throw new BadRequestHttpException('Parameter "text" is required and must not be empty.');
        }

        return $text;
    }

    /**
     * Whitelist the numeric route parameters. A margin above
     * PHPQRCodeInterface::MAX_MARGIN (75) renders as 75, deprecated since 8.3:
     * 9.0 answers it with HTTP 400.
     *
     * @throws BadRequestHttpException
     */
    private function assertValidParams(int $size, int $margin): void
    {
        if ($size < 1 || $size > 10) {
            throw new BadRequestHttpException('Parameter "size" must be between 1 and 10.');
        }

        if ($margin < 0 || $margin > 100) {
            throw new BadRequestHttpException('Parameter "margin" must be between 0 and 100.');
        }

        if ($margin > PHPQRCodeInterface::MAX_MARGIN) {
            @trigger_error(sprintf('Since jonasarts/phpqrcode-bundle 8.3: requesting a QR code with the margin %d is deprecated and renders as %2$d; 9.0 answers a margin above %2$d with HTTP 400.', $margin, PHPQRCodeInterface::MAX_MARGIN), \E_USER_DEPRECATED);
        }
    }

    /**
     * Render the QR code; text that does not fit the requested ECC level (e.g.
     * more than 1273 bytes at level H) is a client error, not an HTTP 500.
     *
     * @param 'png'|'svg' $format
     *
     * @throws BadRequestHttpException  $text does not fit the level
     * @throws QRCodeException          any other failure of chillerlan/php-qrcode
     * @throws UnexpectedValueException chillerlan/php-qrcode did not return the image bytes
     */
    private function renderQrCode(string $format, string $text, string $level, int $size, int $margin): Response
    {
        try {
            return 'png' === $format
                ? $this->qr->generatePNG($text, $level, $size, $margin)
                : $this->qr->generateSVG($text, $level, $size, $margin);
        } catch (QRCodeDataException $qrCodeDataException) {
            throw new BadRequestHttpException(sprintf('Parameter "text" is too long for error correction level "%s".', $level), $qrCodeDataException);
        }
    }

    /**
     * Build the QR response, answering conditional requests (304) before
     * rendering: the ETag is derived from the inputs, so a revalidation costs
     * no rendering. It is weak because it promises equivalent content (the
     * same QR code), not byte-identical markup across bundle versions.
     *
     * @param 'png'|'svg' $format
     *
     * @throws BadRequestHttpException
     * @throws QRCodeException
     * @throws UnexpectedValueException
     */
    private function qrResponse(Request $request, string $format, string $text, string $level, int $size, int $margin): Response
    {
        // the routes and phpqrcode.default.margin accept up to 100 (BC;
        // deprecated above 75, 9.0 rejects it), which renders as the service's
        // maximum: pass that, so an accepted request never triggers the
        // service's out-of-range deprecation and one image has one ETag
        $margin = min($margin, PHPQRCodeInterface::MAX_MARGIN);

        $etag = hash('xxh128', implode("\n", [$format, $level, $size, $margin, $text]));

        $notModified = $this->applyCachePolicy(new Response(), $etag);
        if ($notModified->isNotModified($request)) {
            return $notModified;
        }

        return $this->applyCachePolicy($this->renderQrCode($format, $text, $level, $size, $margin), $etag);
    }

    /**
     * Same cache headers on 200 and 304. With an access role the response must
     * not be stored by shared caches (proxy/CDN), which would otherwise serve
     * it to users without the role.
     */
    private function applyCachePolicy(Response $response, string $etag): Response
    {
        $response->setEtag($etag, true);
        $response->setMaxAge(86400);

        if (null !== $this->accessRole) {
            $response->setPrivate();
        } else {
            $response->setPublic();
        }

        return $response;
    }
}
