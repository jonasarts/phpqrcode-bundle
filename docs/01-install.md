Setting up the bundle
=====================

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

Add a routing configuration in `config/routes` directory:

```yaml
#config/routes/phpqrcode.yaml
phpqrcode:
    resource: '@PHPQRCodeBundle/src/Controller/'
    type: attribute
```

or

```yaml
#config/routes/phpqrcode.yaml
phpqrcode:
    resource: "@PHPQRCodeBundle/src/Resources/config/routing.yaml"
    prefix:   /
```

Optional, add a configuration:

```yaml
# config/packages/phpqrcode.yaml
phpqrcode:
    default:
        level: Q          # L | M | Q | H
        size: 4           # 1 - 10
        margin: 3         # quiet-zone modules, 0 - 100 (above 75 renders as 75)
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
> Every new `?text=` value is rendered from scratch (roughly 0.1–0.3 s of CPU
> per request at the maximum text length), and caches don't help against
> changing input. On public routes, add a rate limit for `/qr/*`, e.g. with
> `symfony/rate-limiter` or at the reverse proxy, and keep
> `limits.max_text_length` as low as your use case allows.

## That's it

Check out the docs for information on how to use the bundle! [Return to the index.](index.md)
