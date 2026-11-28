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
integers (these are now applied to the rendered code):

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
