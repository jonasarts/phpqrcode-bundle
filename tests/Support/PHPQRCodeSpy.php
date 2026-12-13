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

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Support;

use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use Override;
use Symfony\Component\HttpFoundation\Response;

/**
 * A PHPQRCodeInterface that records the size and margin it receives.
 */
final class PHPQRCodeSpy implements PHPQRCodeInterface
{
    /** @var list<array{string, int, int}> */
    public array $calls = [];

    #[Override]
    public function generatePNG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response
    {
        $this->calls[] = ['generatePNG', $size, $margin];

        return new Response('png');
    }

    #[Override]
    public function generateSVG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response
    {
        $this->calls[] = ['generateSVG', $size, $margin];

        return new Response('svg');
    }
}
