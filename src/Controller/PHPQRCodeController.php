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

namespace jonasarts\Bundle\PHPQRCodeBundle\Controller;

use chillerlan\QRCode\Data\QRCodeDataException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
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
    public function __construct(
        private readonly PHPQRCodeInterface $qr,
        private readonly string $defaultLevel,
        private readonly int $defaultSize,
        private readonly int $defaultMargin,
        private readonly int $maxTextLength,
        private readonly ?string $accessRole = null,
    ) {
    }

    #[Route('/png/{level}/{size}/{margin}', name: 'qrcode_png', requirements: ['level' => 'L|M|Q|H', 'size' => '\d+', 'margin' => '\d+'])]
    public function getQRCodePNGAction(Request $request, string $level, int $size, int $margin): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);
        $this->assertValidParams($size, $margin);

        return $this->qrResponse($request, 'png', $text, $level, $size, $margin);
    }

    #[Route('/png', name: 'qrcode_png_default')]
    public function getQRCodePNGwDefaultsAction(Request $request): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);

        return $this->qrResponse($request, 'png', $text, $this->defaultLevel, $this->defaultSize, $this->defaultMargin);
    }

    #[Route('/svg/{level}/{size}/{margin}', name: 'qrcode_svg', requirements: ['level' => 'L|M|Q|H', 'size' => '\d+', 'margin' => '\d+'])]
    public function getQRCodeSVGAction(Request $request, string $level, int $size, int $margin): Response
    {
        $this->denyUnlessAllowed();

        $text = $this->resolveText($request);
        $this->assertValidParams($size, $margin);

        return $this->qrResponse($request, 'svg', $text, $level, $size, $margin);
    }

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
     * Read and validate the ?text= query parameter (required, DoS-bounded).
     */
    private function resolveText(Request $request): string
    {
        $text = $request->query->getString('text');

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
     * Clamp/whitelist the numeric route parameters.
     */
    private function assertValidParams(int $size, int $margin): void
    {
        if ($size < 1 || $size > 10) {
            throw new BadRequestHttpException('Parameter "size" must be between 1 and 10.');
        }

        if ($margin < 0 || $margin > 100) {
            throw new BadRequestHttpException('Parameter "margin" must be between 0 and 100.');
        }
    }

    /**
     * Render the QR code; text that does not fit the requested ECC level (e.g.
     * more than 1273 bytes at level H) is a client error, not an HTTP 500.
     *
     * @param 'png'|'svg' $format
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
     */
    private function qrResponse(Request $request, string $format, string $text, string $level, int $size, int $margin): Response
    {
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
