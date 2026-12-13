<?php

declare(strict_types=1);

use ComposerUnused\ComposerUnused\Configuration\Configuration;
use ComposerUnused\ComposerUnused\Configuration\NamedFilter;

// ext-gd is a real runtime dependency composer-unused cannot detect: required
// by chillerlan/php-qrcode to render PNG QR codes; used transitively, not
// through a direct symbol reference in this bundle.
return static fn (Configuration $config): Configuration => $config
    ->addNamedFilter(NamedFilter::fromString('ext-gd'));
