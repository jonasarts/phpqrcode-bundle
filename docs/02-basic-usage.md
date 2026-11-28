Using the bundle
================

The service class provides methods to generate the different QR Code images.

Use dependency injection (type-hint the interface) to retrieve the service
within a controller:

```php
    use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;

    function someAction(PHPQRCodeInterface $qrc)
    {
        // use $qrc ...
        return $qrc->generatePNG("test", 'Q', 4, 3);
    }
```

Both methods accept optional background and foreground colors as `0xRRGGBB`
integers:

```php
    // red foreground on a white background
    $response = $qrc->generatePNG("custom test", 'Q', 4, 3, 0xFFFFFF, 0xFF0000);

    return $response;
```

Method signatures:

```php
    generatePNG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response
    generateSVG(string $text, string $level = 'Q', int $size = 4, int $margin = 3, int $back_color = 0xFFFFFF, int $fore_color = 0x000000): Response
```

The method defaults (level `Q`, size `4`, margin `3`) are the same as the
bundle's configuration defaults. Note that `phpqrcode.default.*` only applies to
the default routes (`/qr/png`, `/qr/svg`); when you call the service directly,
pass the values you want explicitly.

### Caching of service responses

The returned `Response` is cacheable by anyone: `Cache-Control: public,
max-age=86400` plus an `ETag`. That is fine for content that may be public,
but **not** for user-specific or secret content (e.g. a TOTP provisioning
`otpauth://` URI): a proxy or CDN could store it and serve it to other users.
In that case adjust the response before returning it:

```php
    $response = $qrc->generatePNG($otpauthUri);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');

    return $response;
```

The bundle's own routes switch to `private` automatically when
`phpqrcode.access.role` is set. They also use a weak ETag derived from the
request (format, level, size, margin, text), so a revalidation
(`If-None-Match`) is answered with `304` without rendering the code again.

As pure HTML tags (if routes are registered)
```html
    <img src='/qr/png?text=Test'>

    <img src='/qr/svg?text=Test'>
```

The `?text=` parameter is required. The routes answer HTTP 400 when it is
missing, empty or whitespace-only, longer than `phpqrcode.limits.max_text_length`,
or too long for the requested error correction level (in byte mode at most
2953 / 2331 / 1663 / 1273 bytes for `L` / `M` / `Q` / `H`).

Use routes with Twig
```twig
    <img src="{{ path('qrcode_png_default', { 'text': 'Test' }) }}">

    <img src="{{ path('qrcode_svg_default', { 'text': 'Test' }) }}">
```

Eventually, you need to encode the text value:

```php
    echo "<img src='/qr/png?text=".urlencode("test@localhost")."'>\n";
```

[Return to the index.](index.md)
