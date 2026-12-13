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

namespace jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\Output;

use chillerlan\QRCode\Output\QRMarkupSVG;
use Override;

/**
 * SVG output that paints the background as one rect covering the whole
 * viewBox (quiet zone included).
 *
 * Used with `drawLightModules => false`: instead of one path segment per light
 * module (which made the markup grow with the quiet zone, ~1.2 MB at margin
 * 100), the light area is a single element. `bgColor` must be a "#rrggbb"
 * string; anything else draws no background (transparent).
 *
 * @internal
 */
final class QRMarkupSVGWithBackground extends QRMarkupSVG
{
    #[Override]
    protected function header(): string
    {
        $header = parent::header();
        $color = $this->options->__get('bgColor');

        if (!\is_string($color) || 1 !== preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            return $header;
        }

        [$width, $height] = $this->getOutputDimensions();

        return $header.sprintf('<rect x="0" y="0" width="%s" height="%s" fill="%s"/>%s', $width, $height, $color, $this->eol);
    }
}
