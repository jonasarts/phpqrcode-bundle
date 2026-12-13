# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [8.3.0] - 2026-12-14

### Added

- Own exceptions under one base interface,
  `jonasarts\Bundle\PHPQRCodeBundle\Exception\PHPQRCodeException`:
  `BadRequestHttpException`, `InvalidConfigurationException` and
  `UnexpectedValueException`. Every exception the bundle throws itself
  implements it, so one `catch` (or one check in an exception listener)
  handles them all. The user docs have an Exceptions section (class, parent,
  when) and list what passes through.
- The public API documents what it throws (`@throws` on `PHPQRCodeInterface`,
  `PHPQRCode` and the route actions), and the valid argument ranges of
  `generatePNG()` / `generateSVG()`. PHPStan checks the `@throws` of every
  method in `src/` for the bundle's exceptions and those of
  chillerlan/php-qrcode; `tests/ExceptionContractTest.php` sweeps every `throw`
  in `src/` (only `throw new` of an own exception is allowed).
- `PHPQRCodeInterface::MAX_SIZE` (50) and `PHPQRCodeInterface::MAX_MARGIN`
  (75), the largest size and margin the service renders.
- `SECURITY.md`: the supported versions and how to report a vulnerability
  (privately, by e-mail). It ships in the dist.

### Changed

- PHPStan analyses `src` and `tests` on level `max` (was: level 8). The PNG
  and SVG renderers check that chillerlan/php-qrcode returned the image bytes
  (its `render()` is declared `mixed`) and throw the bundle's
  `Exception\UnexpectedValueException` otherwise, instead of passing an
  unchecked value to the response; the test code is typed accordingly.
- The routes reject a request with `Exception\BadRequestHttpException` (was
  Symfony's `BadRequestHttpException`), the compiler pass for
  `phpqrcode.access.role` without SecurityBundle fails with
  `Exception\InvalidConfigurationException` (was Symfony's). Each extends the
  Symfony class thrown before, with the same message, so the HTTP status (400),
  existing `catch` blocks and exception listeners keep working; only code that
  compares the exact class (`$e::class === …`) notices the change.
- An array in `?text=` (`?text[]=a`) is rejected with the bundle's
  `BadRequestHttpException` ("Parameter "text" must be a string.") instead of
  Symfony's `BadRequestException` from `InputBag::getString()`; the response
  stays HTTP 400.
- The routes pass a `margin` above 75 (they accept up to 100) to the service as
  75 (`PHPQRCodeInterface::MAX_MARGIN`), which renders the same image as before,
  so an accepted request never triggers the new margin deprecation. A custom
  `PHPQRCodeInterface` implementation behind the routes now receives at most
  75. Margins 76–100 share the ETag of 75 (one image, one cache entry), so
  cached copies for them revalidate once.
- A scalar or `Stringable` `text` in a request built in code (e.g.
  `['text' => 123]`) is still cast to a string, as `InputBag::getString()` did.
- The docs give the real worst case of the routes (about 0.5 s CPU and 100+ MB
  for the largest PNG), a rate-limit example and how to register only the
  default routes, and warn against secrets and personal data in `?text=`
  (access logs, browser history).
- CI: every `actions/checkout` step sets `persist-credentials: false`, so the
  third-party plugin code that `composer update` runs cannot read the
  `GITHUB_TOKEN` from `.git/config`; Composer is pinned to an exact version
  (`composer:2.11.4`, was `composer:v2`). Renovate keeps the exact versions of
  Composer, composer-require-checker and composer-unused in the CI current.
- Symfony `^7.4 || ^8.0` (was `^7.0 || ^8.0`): Symfony 7.0-7.3 are out of
  support; 7.4 is the LTS line.
- The services are configured in `config/services.php` (was
  `src/Resources/config/services.yaml`), so `symfony/yaml` is no longer
  required at runtime.
- The routes are in `config/routes.php`; applications import
  `@PHPQRCodeBundle/config/routes.php` (see `docs/01-install.md`).
- Tests: `tests/Unit`, `tests/Integration` and `tests/Support`; the PHPUnit
  suites select their tests by directory.
- Every PHP file carries the same file header (kept by PHP-CS-Fixer's
  `header_comment`).
- Docs: all headings in ATX (`#`).
- CI: a backward-compatibility job (`roave/backward-compatibility-check`)
  compares the public API with the latest release tag. The unit tests run with
  lowest dependencies on PHP 8.4 and 8.5 too.

### Deprecated

- Passing an unknown error correction level to `generatePNG()` /
  `generateSVG()` (it still falls back to `L`), a `size` outside 1–50 or a
  `margin` outside 0–75 (still clamped to the nearest bound), or a color
  outside `0x000000`–`0xFFFFFF` (still masked to its low 24 bits) triggers a
  silenced `E_USER_DEPRECATED`; 9.0 throws an `InvalidArgumentException`. The
  bundle's routes and configuration never pass such a value. The message
  quotes at most 16 bytes of an unknown level, escaped.
- A `margin` of 76–100 in the parameterized routes or in
  `phpqrcode.default.margin` (it renders as 75) triggers a silenced
  `E_USER_DEPRECATED`; 9.0 answers it with HTTP 400 and rejects it in the
  configuration. This sets the lower margin maximum announced in 8.2 to 75,
  the largest quiet zone the renderer draws.
- Planned for 9.0: the exceptions of chillerlan/php-qrcode no longer pass
  through `generatePNG()` / `generateSVG()`; they are wrapped in the bundle's
  own exceptions, with the chillerlan exception as the previous one (text that
  does not fit the level: `Exception\InvalidArgumentException` instead of
  `chillerlan\QRCode\Data\QRCodeDataException`). They are not wrapped in 8.x
  because `QRCodeDataException` is final: no wrapper could extend it, so
  existing `catch` blocks for it would break.
- `src/Resources/config/routing.yaml`: import
  `@PHPQRCodeBundle/config/routes.php` instead. The old file forwards to it and
  registers the same routes; it is removed in 9.0.

### Fixed

- The `size` and `margin` path values of the parameterized routes match at
  most 9 digits; a longer value matches no route (HTTP 404). On Symfony 7.x a
  number beyond `PHP_INT_MAX` failed the int coercion of the action argument
  with a `TypeError` (HTTP 500), before the access check.

## [8.2.0] - 2026-11-29

### Added

- Integration tests that would catch regressions the line coverage missed:
  parameterized routes with non-default values (byte-compared with the
  service), configured defaults reaching the default routes (new `custom`
  test-kernel environment, routes imported via the bundle's `routing.yaml`),
  `If-None-Match` → 304 / 200, size and margin bounds on both formats, the
  1500/1501-byte text limit, and the access role (401/403) on all four routes.
- CI runs the integration suite on the same matrix as the unit suite.
- `tests/FinalityConventionTest.php` sweeps `src/`: every concrete class is
  `final`, `@final` or a listed exception (the bundle class).
- Integration test: the controller is public in the real container.
- Every 400 test also asserts the cause (the exception message), all four ECC
  levels must render differently, and a test covers the `@final` deprecation.

### Changed

- Setting `phpqrcode.access.role` without SecurityBundle now fails the
  container build with a clear `InvalidConfigurationException` (compiler pass)
  instead of every `/qr` request ending in HTTP 500. `symfony/security-bundle`
  is listed under `suggest`.
- Stricter configuration: `phpqrcode.access.role` must be `null` or a
  non-empty string (e.g. `true`, `1` or `''` are rejected), and
  `limits.max_text_length` is capped at 2953 (no QR code holds more bytes).
- The routes derive a weak ETag from the request (format, level, size, margin,
  text) and answer a matching `If-None-Match` with 304 **before** rendering;
  previously the ETag was a hash of the rendered image, so a revalidation cost
  a full render. Cache headers are the same on 200 and 304.
- QR responses send `X-Content-Type-Options: nosniff`; SVG responses also send
  `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox`
  (defense in depth — the markup contains no user input).
- SVG output paints the background as one `<rect>` covering the whole image
  instead of one path segment per light module (`drawLightModules: false`).
  The image looks the same, but the markup no longer grows with the quiet zone:
  for 1500 bytes of text at level `L`, 1.50 MB → 156 KB at margin 100 and
  345 KB → 147 KB at margin 4. This removes the response-size amplification
  of large margins on the public SVG routes.
- Aligned with the registry2 template: GitHub Actions pinned to commit SHAs,
  CI tools to exact versions (`composer-require-checker` 4.24.0,
  `composer-unused` 0.9.6); Renovate pins action digests and waits 3 days
  before auto-merging. `phpunit.dist.xml` fails on warnings, deprecations and
  risky tests. Both suites run on PHP 8.3–8.5 with highest and on PHP 8.3 with
  lowest dependencies (Symfony 7.0 raises vendor deprecations on 8.4/8.5);
  `masterminds/html5: ^2.7.5` in `require-dev` keeps the PHP 8.3 lowest run
  deprecation-free. CLAUDE.md / CONTRIBUTING.md carry the template's
  conventions.
- Docs: caching of service responses (and how to make them private for
  secret content such as TOTP URIs), rate limiting for public `/qr` routes,
  `access.role` together with firewall-only protection, and an up-to-date
  description of the test suites in `docs/test.md`.
- Integration tests restore only the exception handlers they added; the
  unconditional restore removed a foreign handler when the kernel left none
  (failed boot, newer Symfony versions).

### Deprecated

- Extending `PHPQRCode` (service) and `PHPQRCodeController` is deprecated: both
  are marked `@final` and will become `final` in 9.0. Type-hint and decorate
  `PHPQRCodeInterface`, or write your own controller on top of it. Symfony's
  `DebugClassLoader` reports a deprecation when a subclass is loaded (covered
  by a test).
- Planned for 9.0: `margin` will be limited to a much lower maximum than 100
  (the QR specification asks for a quiet zone of 4 modules), and the service
  will no longer set a public cache policy on its responses (caching becomes
  the controller's decision).

## [8.1.0] - 2026-11-28

### Added

- PHP 8.3 support (see Changed).
- Tests for the `phpqrcode.access.role` check (anonymous → 401, user without
  the role → 403, user with the role → 200; a `secured` test-kernel environment
  enables SecurityBundle), the `margin` range check (→ 400), the QR capacity
  limit (→ 400), empty text (→ 400) and the bundle's `getPath()`. Line and
  method coverage is 100 %.
- Local cleanup workflow: `composer fix` (Rector, then PHP-CS-Fixer),
  `composer check` (all gates, report only), and a versioned pre-commit hook
  (`.githooks/pre-commit`: cs-check, rector-check, phpstan; activate with
  `composer hooks`).

### Changed

- Lowered the PHP requirement to 8.3 (was 8.4). On PHP 8.3 Composer resolves
  Symfony 7.4; Symfony 8 still needs PHP 8.4. Rector targets the PHP 8.3
  language level and applies the 8.3 downgrade set (so 8.4-only syntax such as
  new-without-parentheses is reported and auto-fixed), PHPStan checks the
  8.3–8.5 range, and CI tests PHP 8.3.
- A missing, empty or whitespace-only `?text=` now returns HTTP 400 instead of
  rendering a QR code that contains the word `EMPTY`.
- The service defaults of `generatePNG()` / `generateSVG()` now match the
  bundle configuration defaults: level `Q`, size `4`, margin `3` (was `L`/3/4).
  Callers that rely on the defaults get a slightly larger code with higher
  error correction; pass the arguments explicitly to keep the old output.
- `phpqrcode.default.margin` is now limited to 0–100, the same bound the
  parameterized routes enforce (a larger value now fails at container build
  instead of being used unchecked by the default routes).
- PHPStan now also analyses `tests/TestKernel.php` (previously excluded); only
  the `method.unused` false positive for `configureContainer()` is ignored.
- Test kernel uses a temporary project dir (no artifacts in the bundle root),
  unique per checkout, PHP version and installed dependency set, so a container
  compiled for one setup (e.g. PHP 8.5 + Symfony 8) is never reused by another
  (PHP 8.3 + Symfony 7.4).
- Tests no longer call `imagedestroy()` (a no-op since PHP 8.0, deprecated in
  PHP 8.5).
- Dropped the executable bit from non-executable files.

### Fixed

- Text that passes `max_text_length` but exceeds the QR capacity of the
  requested error correction level (e.g. more than 1273 bytes at level `H`)
  now returns HTTP 400 instead of HTTP 500.

### Security

- With `phpqrcode.access.role` set, QR responses are now `Cache-Control: private`
  instead of `public`, so shared caches (proxy/CDN) can no longer serve them to
  users without the role.

## [8.0.2] - 2026-06-28

### Fixed

- Test hygiene: the controller integration test restores the exception handler
  in `tearDown()` (removes the PHPUnit "risky" warning), and PHPStan (level 8)
  now also analyses `tests/`.

## [8.0.1] - 2026-06-28

### Fixed

- CI: the `composer normalize` gate now uses a project-local
  `ergebnis/composer-normalize`; the php-cs-fixer and Rector configs point at the
  lowercase `tests/` directory (case-sensitive on Linux).
- The extension test provides the `kernel.environment` / `kernel.build_dir`
  parameters so it passes on the lowest supported Symfony (7.0).

### Removed

- Unused `symfony/phpunit-bridge` dev dependency (its lowest version crashes on
  PHP 8.4).

## [8.0.0] - 2026-06-28

### Added

- Explicit `symfony/* ^7.0 || ^8.0` constraints and `ext-gd`.
- Real test suite: service unit tests decode the rendered QR and verify the
  embedded content and colors; functional tests assert content-type, magic bytes,
  cache headers and the 400/404 paths.
- `phpunit.dist.xml`, PHPStan, PHP-CS-Fixer and a GitHub Actions CI matrix.

### Changed

- Requires PHP 8.4 and Symfony `^7.0 || ^8.0`.
- Bumped `chillerlan/php-qrcode` to `^6.0` (new output API: `outputInterface`,
  Enum-style ECC, module values).
- Migrated the bundle to `AbstractBundle`; removed the deprecated `Extension`
  class.
- Controller now uses constructor dependency injection (no more `setContainer` /
  `getParameter`).
- Hardened the controller: optional access role (`phpqrcode.access.role`), `?text=`
  length limit (`phpqrcode.limits.max_text_length`, default 1500 → HTTP 400),
  `size` clamped to 1–10 and `margin` validated (→ HTTP 400), HTTP caching
  (public, max-age, ETag).
- PHPStan level 8 clean (no baseline, no ignores) — array-shape typed config,
  `Request::getString()` for `?text=`.
- **Breaking:** minimum PHP/Symfony raised; manual service registration is no
  longer required (see the install docs).

### Removed

- The duplicated option/response building in the service (shared `buildOptions` /
  `toResponse`).
- The `/qr/test` debug route.

### Fixed

- `$back_color` / `$fore_color` are now actually applied to the rendered QR code
  (PNG via `bgColor` + `moduleValues`, SVG via fill colors). Previously these
  parameters were ignored.

## [6.4.5]

- Moved from annotations to attributes.
- Merged PR7.
- Minor code cleanup.

## [6.3.1]

- Applied missing PHP 8.1 changes.

## [6.3.0]

- Requires PHP 8.1.
- Updated for the Symfony 6.3 branch.

## [6.0.5]

- Changed QR code version from 7 to auto to avoid code-length issues.
- Renamed files from `.yml` to `.yaml`.

## [6.0.0]

- Removed the old QR code lib; moved to `chillerlan/php-qrcode` for QR code
  generation.
- Update for PHP 8.* compatibility.
- Update for Symfony 5.* compatibility.
- Test release for Symfony 6.x (not ready for production).
- Breaking changes in the `PHPQRCodeInterface` methods (the
  `bool $saveandprint = false` argument was removed).

## [5.0.0]

- Update for Symfony 5.* compatibility.
- Updated docs & examples for Symfony 4|5.

## [4.0.2]

- Update for Symfony 4.3 compatibility.

## [4.0.1]

- Updated `TreeBuilder` to support Symfony 5.0.

## [2.0.1]

- Fixed PSR-4 config.

## [2.0.0]

- Release for Symfony 3.x.
- Updated phpqrcode lib to `t0k4rt/phpqrcode` commit d213c48 (2 Nov 2016).
- Added SVG routes.
- Updated controller responses to proper
  `Symfony\Component\HttpFoundation\Response` objects.

## [1.1.3]

- Release for Symfony 2.x.
