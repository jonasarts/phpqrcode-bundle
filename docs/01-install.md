# Setting up the bundle

## Requirements

- PHP 8.3+ with the `gd` extension
- Symfony 7.x or 8.x (Symfony 8 needs PHP 8.4+)

## Install the bundle

Execute this console command in your project:

``` bash
composer require jonasarts/phpqrcode-bundle
```

## Enable the bundle

Composer enables the bundle for you in config/bundles.php

The bundle registers its own services (the `PHPQRCode` service, the
`PHPQRCodeInterface` alias and the controller). **No manual service
registration is required** — just type-hint
`jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface` where you
need it.

Register the routes:

Add a routing configuration in the `config/routes` directory that imports the
bundle's route file:

```yaml
#config/routes/phpqrcode.yaml
phpqrcode:
    resource: '@PHPQRCodeBundle/config/routes.php'
```

or import the controller directly:

```yaml
#config/routes/phpqrcode.yaml
phpqrcode:
    resource: '@PHPQRCodeBundle/src/Controller/'
    type: attribute
```

The former route file `@PHPQRCodeBundle/src/Resources/config/routing.yaml` is
deprecated since 8.3 and removed in 9.0. It still works: it forwards to
`config/routes.php` and registers exactly the same routes. Replace the import
before upgrading to 9.0.

Optional, add a configuration:

```yaml
# config/packages/phpqrcode.yaml
phpqrcode:
    default:
        level: Q          # L | M | Q | H
        size: 4           # 1 - 10
        margin: 3         # quiet-zone modules, 0 - 75 (76 - 100 render as 75, deprecated since 8.3)
    limits:
        max_text_length: 1500   # 1 - 2953; ?text= is rejected with HTTP 400 above this
    access:
        role: null        # e.g. 'ROLE_USER' to protect the routes; null = public
```

> Security note: the QR routes are public by default. If the codes are not
> meant to be world-readable, set `phpqrcode.access.role` to an appropriate
> role/attribute — every route then enforces it, and the responses are sent
> as `Cache-Control: private` (no storage in shared caches such as proxies/CDNs).
> `access.role` requires `symfony/security-bundle` with a firewall covering the
> `/qr` routes; without SecurityBundle the container build fails with a clear
> error instead of every request ending in HTTP 500.
>
> If you protect `/qr` only through your firewall / `access_control`, set
> `phpqrcode.access.role` as well: otherwise the responses stay
> `Cache-Control: public` and a shared cache may store them.
>
> Do not pass secrets (TOTP `otpauth://` URIs, tokens, password-reset links)
> or personal data through the routes, with or without `access.role`: the
> `?text=` value ends up in web server, proxy/CDN and APM access logs and in
> the browser history, and the response stays in the browser cache for a day.
> Render such codes with the service in your own controller instead (see
> [Caching of service responses](02-basic-usage.md#caching-of-service-responses)).
>
> Every new `?text=` value is rendered from scratch, and caches don't help
> against changing input. The largest image the routes render
> (`/qr/png/H/10/75` with ~1270 bytes of text, a 3270×3270 px PNG) costs about
> 0.5 s of CPU and 100+ MB of memory per request; with the system's libgd that
> memory is allocated outside PHP's `memory_limit`. A few parallel requests of
> that kind in parallel can exhaust a server's memory. On public routes,
> therefore:
>
> - add a rate limit for `/qr/*`, at the reverse proxy or with
>   `symfony/rate-limiter`; e.g. for nginx:
>
>   ```nginx
>   limit_req_zone $binary_remote_addr zone=qr:10m rate=10r/s;
>
>   location /qr/ {
>       limit_req zone=qr burst=20 nodelay;
>       # ... pass to PHP as usual
>   }
>   ```
>
> - keep `limits.max_text_length` as low as your use case allows;
> - if you only need the default routes (`/qr/png`, `/qr/svg`), register them
>   alone instead of importing the whole controller, so size and margin are
>   not chosen by the client:
>
>   ```yaml
>   # config/routes/phpqrcode.yaml
>   qrcode_png_default:
>       path: /qr/png
>       controller: jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController::getQRCodePNGwDefaultsAction
>   qrcode_svg_default:
>       path: /qr/svg
>       controller: jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController::getQRCodeSVGwDefaultsAction
>   ```

## That's it

Check out the docs for information on how to use the bundle! [Return to the index.](index.md)
