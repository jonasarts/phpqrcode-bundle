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

Valid arguments: `$level` is `L`, `M`, `Q` or `H` (case-insensitive), `$size`
1–50 (pixels per module, `PHPQRCodeInterface::MAX_SIZE`), `$margin` 0–75
(quiet-zone modules, `PHPQRCodeInterface::MAX_MARGIN`), the colors
`0x000000`–`0xFFFFFF`, and `$text` at most what fits the level (in byte mode
2953 / 2331 / 1663 / 1273 bytes for `L` / `M` / `Q` / `H`). Since 8.3, any
other level, size, margin or color still renders (as `L`, clamped to the
nearest bound, or masked to 24 bits) but triggers a deprecation; 9.0 throws an
`InvalidArgumentException` instead. See [Exceptions](#exceptions) for text that
does not fit.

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

Render such content inline in your own controller (or as a data URI in the
page); do not send it through the bundle's routes, where the text is part of
the URL and ends up in access logs and the browser history.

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
missing, not a string (`?text[]=…`), empty or whitespace-only, longer than
`phpqrcode.limits.max_text_length`, or too long for the requested error
correction level (in byte mode at most 2953 / 2331 / 1663 / 1273 bytes for
`L` / `M` / `Q` / `H`), and when `size` (1–10) or `margin` (0–100) is out of
range. A margin above 75 renders the same image as 75 and shares its ETag; a
custom `PHPQRCodeInterface` implementation receives it as 75. Since 8.3 such a
margin is deprecated (in the route and in `phpqrcode.default.margin`); 9.0
answers it with HTTP 400 and rejects it in the configuration. A path value
that is not a number of at most 9 digits matches no route (HTTP 404).

Only public content belongs in `?text=`: it is part of the URL (see the
security note in the [installation docs](01-install.md)).

Use routes with Twig
```twig
    <img src="{{ path('qrcode_png_default', { 'text': 'Test' }) }}">

    <img src="{{ path('qrcode_svg_default', { 'text': 'Test' }) }}">
```

Eventually, you need to encode the text value:

```php
    echo "<img src='/qr/png?text=".urlencode("test@localhost")."'>\n";
```

Exceptions
----------

Every exception the bundle throws itself implements
`jonasarts\Bundle\PHPQRCodeBundle\Exception\PHPQRCodeException`, so one `catch`
(or one check in an exception listener) handles any error of the bundle:

| Exception (`jonasarts\Bundle\PHPQRCodeBundle\Exception\…`) | Extends | Thrown when |
|---|---|---|
| `BadRequestHttpException` | Symfony's `BadRequestHttpException` (HTTP 400) | the `/qr` routes reject a request: `?text=` missing, not a string, empty, above `max_text_length` or too long for the level (the chillerlan exception is the previous one), `size` / `margin` out of range |
| `InvalidConfigurationException` | Symfony's `Config\Definition\Exception\InvalidConfigurationException` | the container is built with `phpqrcode.access.role` set but without SecurityBundle |
| `UnexpectedValueException` | `\UnexpectedValueException` | chillerlan/php-qrcode did not return the image bytes (an invariant guard; does not happen with the bundle's options) |

`BadRequestHttpException` and `InvalidConfigurationException` extend the
Symfony exception the bundle threw before 8.3, with the same messages, so
existing `catch` blocks, exception listeners and the HTTP status code keep
working. `UnexpectedValueException` is new in 8.3.

These pass through unchanged and do **not** implement `PHPQRCodeException`:

- `chillerlan\QRCode\Data\QRCodeDataException` from `generatePNG()` /
  `generateSVG()` when `$text` does not fit the error correction level (all
  exceptions of chillerlan/php-qrcode extend `chillerlan\QRCode\QRCodeException`).
  9.0 wraps them in the bundle's own exceptions, with the chillerlan exception
  as the previous one.
- Symfony's `AccessDeniedException` from the routes when `phpqrcode.access.role`
  is not granted; the firewall turns it into a login redirect, 401 or 403.
- Values the configuration tree rejects (unknown level, size out of range, …)
  raise Symfony's own `InvalidConfigurationException`.

Calling the service with user input, catch the capacity error yourself:

```php
    use chillerlan\QRCode\Data\QRCodeDataException;
    use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

    try {
        return $qrc->generatePNG($text, 'H');
    } catch (QRCodeDataException $e) {
        throw new BadRequestHttpException('The text is too long for a QR code.', $e);
    }
```

[Return to the index.](index.md)
