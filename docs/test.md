# Testing the bundle

This bundle ships a real test suite (not just HTTP-200 smoke tests) plus the
usual static-analysis and code-style tooling. All commands are exposed as
Composer scripts, mirroring the other jonasarts bundles.

## Requirements

- PHP 8.3+ with the `gd` extension (the QR rendering and the unit tests need it)
- Composer

## Install the dev dependencies

From the bundle root:

```bash
composer install
```

This pulls in PHPUnit, PHPStan, Rector and PHP-CS-Fixer (see `require-dev`).

## Composer scripts

| Command | What it runs |
|---------|--------------|
| `composer test` | PHPUnit – **unit** suite (default suite) |
| `composer test-integration` | PHPUnit – **integration** suite |
| `composer phpstan` | Static analysis (`phpstan.dist.neon`) |
| `composer cs-check` | PHP-CS-Fixer dry-run (report only) |
| `composer cs` | PHP-CS-Fixer – apply fixes |
| `composer rector-check` | Rector dry-run (report only) |
| `composer rector` | Rector – apply changes |
| `composer fix` | Rector, then PHP-CS-Fixer – apply all cleanups |
| `composer check` | All local gates, report only (validate, normalize, cs, rector, phpstan, both suites, audit) |
| `composer hooks` | Activate the repository's git hooks (`.githooks/`) |

CI only *reports* (dry-runs); it never pushes fixes back. Cleanups are applied
and reviewed locally:

```bash
composer fix      # Rector + PHP-CS-Fixer
git diff          # review the cleanups
composer check    # full local check before committing / tagging
```

`composer-require-checker check` and `composer-unused` are global tools and are
run separately (CI runs them too).

### Pre-commit hook

`.githooks/pre-commit` runs `cs-check`, `rector-check` and `phpstan` when a
commit touches PHP files, `composer.json` or `phpstan.dist.neon`, and aborts the
commit if anything needs cleaning. It never changes files itself: run
`composer fix`, review with `git diff`, stage and commit again. Activate it once
per clone with `composer hooks` (`git config core.hooksPath .githooks`). The
checks run against the working tree, not only the staged content.

## Test suites

The suites are defined in `phpunit.dist.xml`. The config is strict:
`failOnWarning`, `failOnDeprecation` and `failOnRisky` are on, so a deprecation
— in the bundle, its tests or a dependency — fails the run. It is never relaxed
(no `ignoreIndirectDeprecations`, which would also hide deprecations of the
bundle's own API).

### unit — `tests/Unit/` (`PHPQRCode/`, `DependencyInjection/`, `Controller/` and the convention sweeps)

Pure unit tests. No Symfony kernel is booted.

`PHPQRCodeTest` covers the `PHPQRCode` service — the real proof that the v6
rewrite and the colour fix work:

- PNG is a valid image (magic bytes) and carries the public cache headers + ETag.
- SVG is well-formed markup (parses as XML).
- **Content check:** the rendered PNG is decoded again with the chillerlan
  reader and the embedded payload must equal the input string.
- **Colour regression (the historical bug):** custom foreground/background
  colours are honoured. A red-on-white code contains red + white and no
  default-black; a stronger blue-on-yellow case proves *both* colours are
  wired independently (no coincidental default), and the defaults still render
  black-on-white.
- **ECC level:** `L`/`M`/`Q`/`H` produce pairwise different output, the `level` argument
  is case-insensitive; swept over invalid levels, each renders as `L` and
  triggers exactly one deprecation (valid ones none).
- **Input contract:** swept over values below, at and above the bounds, `size`
  1–50, `margin` 0–75 and both colors 0x000000–0xFFFFFF render without a
  deprecation; a value outside renders as the nearest bound (colors: the low
  24 bits) and triggers exactly one deprecation. An unknown level is quoted in
  its deprecation bounded and escaped. Text beyond the capacity of `H` (1273
  bytes) and `L` (2953 bytes) throws chillerlan's `QRCodeDataException` (exact
  class, capacity message) on both formats; at the capacity it renders. The
  invariant guard of `render()` (a `GdImage` instead of bytes) throws the
  bundle's `UnexpectedValueException` with its message.
- **Edge cases:** `margin = 0` still produces a decodable code; the ETag is
  deterministic for equal input and differs for different input.
- **SVG background:** one `<rect>` covering the viewBox below the modules, no
  light-module paths, and the markup size does not grow with the quiet zone.

`FinalityConventionTest` sweeps `src/`: every concrete class is `final`,
marked `@final`, or a listed exception (only the bundle class).

`ExceptionContractTest` sweeps `src/` by tokens: every `throw` is a
`throw new` of one of the bundle's own exceptions (base interface
`PHPQRCodeException`; a rethrow or a helper call fails); each of them is final
and extends exactly the listed SPL or Symfony exception of the same name; and
the public API (`PHPQRCodeInterface`, `PHPQRCode`, the route actions) has
`@throws` naming existing classes (every type of a union), the class the same
as its interface. PHPStan checks that every method in `src/` documents the
checked exceptions it throws (see `phpstan.dist.neon`).

`Controller/ServiceDeprecationTest` sweeps, against a recording spy, every
margin (0–100) and size (1–10) the routes accept and every configured default
margin: the service receives `min(margin, 75)` and the size unchanged. With
the real service, margins 75, 76 and 100 render as the service renders 75, 74
differs, and no deprecation is triggered. `ConditionalRequestTest` also pins
that margins 76–100 share the ETag of 75, and that a scalar `text` renders
like its string form.

`FinalAnnotationTest` proves the `@final` deprecation: Symfony's
`DebugClassLoader` reports a subclass of `PHPQRCode` or `PHPQRCodeController`
(with the migration hint), while `PHPQRCodeBundle` stays extensible.

`Output/QRMarkupSVGWithBackgroundTest` covers the internal SVG output class:
a `#rrggbb` background draws the rect; anything else (named colours, short
hex, injected markup, arrays) draws none.

`BundleExtensionTest` covers the DI layer (`configure()` + `loadExtension()`):
default and overridden config parameters, the margin bound (100 accepted, 101
rejected), service defaults equal to the configuration defaults, the
`PHPQRCodeInterface` alias, the controller service registration, the pinned
`phpqrcode` extension alias and `getPath()` (package root, so
`@PHPQRCodeBundle/src/...` resolves).

`Compiler/AccessRoleRequiresSecurityPassTest` covers the compiler pass that
fails the build when `phpqrcode.access.role` is set without SecurityBundle.

`Controller/ConditionalRequestTest` instantiates the controller with a mocked
service: a matching `If-None-Match` is answered with `304` without rendering,
and the weak ETag is deterministic and changes with text, level, size, margin
and format.

Run only the unit suite:

```bash
composer test
# or
vendor/bin/phpunit --testsuite unit
```

### integration — `tests/Integration/PHPQRCodeControllerTest.php`

Functional tests that boot the minimal `tests/Support/TestKernel.php`
(FrameworkBundle + this bundle) and drive the HTTP routes with a `WebTestCase`
client. The kernel has five environments:

| Environment | Purpose |
|---|---|
| `test` | default config, routes imported from the controller |
| `custom` | non-default `phpqrcode.default` (H/7/0), routes imported via the bundle's `config/routes.php` |
| `legacy_routing` | default config, routes imported via the deprecated `src/Resources/config/routing.yaml`; must yield the same routes as `config/routes.php` |
| `secured` | SecurityBundle (HTTP basic, in-memory users) and `phpqrcode.access.role` |
| `misconfigured` | `access.role` without SecurityBundle — booting must fail |

Covered:

- All four routes return `200` with the correct `Content-Type` and body; the
  parameterized routes pass their path values (byte-compared with the service
  for non-default values), and the default routes use the configured defaults.
- Caching: `public` without access role; `If-None-Match` with the ETag → `304`,
  with a foreign ETag → `200`.
- Input hardening: invalid `level` → `404` (route requirement); size `0`/`11`
  and margin `101` → `400`, size `1`/`10` and margin `0`/`100` → `200` (PNG and
  SVG); `?text=` missing, empty or whitespace-only → `400`; an array in
  `?text=` → `400`; 1500 bytes render, 1501 → `400`; text exceeding the QR
  capacity of the level (e.g. 1400 bytes at `H`) → `400`, with chillerlan's
  `QRCodeDataException` as the previous exception. Every `400` is the bundle's
  own `Exception\BadRequestHttpException` (exact class, caught as Symfony's
  `BadRequestHttpException`) with the expected message.
- Access role (`secured`): anonymous → `401` and user without the role → `403`
  on all four routes, user with the role → `200` with `Cache-Control: private`.
- `misconfigured`: booting throws the bundle's `Exception\InvalidConfigurationException`.
- The controller is public in the real container
  (`self::$kernel->getContainer()`, not the test container).

Run only the integration suite:

```bash
composer test-integration
# or
vendor/bin/phpunit --testsuite integration
```

The `TestKernel` writes its cache/logs to the system temp directory, so no
project-level `var/` is required.

## Running a single test

```bash
vendor/bin/phpunit --testsuite unit --filter testPngHonorsCustomColors
```

## Coverage

Coverage needs Xdebug or PCOV. With one of them enabled:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --testsuite unit --coverage-text
```

The covered sources are restricted to `src/` (see the `<source>` block in
`phpunit.dist.xml`).

## Continuous integration

`.github/workflows/ci.yml` runs the quality gates (PHPStan on level `max` over
`src/` and `tests/`, `composer rector-check`, `composer cs-check`, …) on PHP 8.4,
and the suites on this matrix:

| PHP | unit, highest | unit, lowest | integration, highest | integration, lowest |
|---|---|---|---|---|
| 8.3 | ✓ | ✓ | ✓ | ✓ (Symfony 7.4) |
| 8.4 | ✓ | ✓ | ✓ | excluded |
| 8.5 | ✓ | ✓ | ✓ | excluded |

The kernel tests pull in packages whose lowest versions predate PHP 8.4
(`symfony/cache-contracts`, `symfony/var-dumper`, `symfony/property-access`,
`symfony/password-hasher`, …) and raise deprecations inside `vendor/` there,
which the strict PHPUnit config rightly fails on; PHP 8.3 + lowest still covers
the `^7.4` floor. `masterminds/html5: ^2.7.5` in `require-dev` keeps that run
deprecation-free (older versions arrive via `symfony/dom-crawler`). The `bc` job
compares the public API with the latest release tag
(`roave/backward-compatibility-check`) and fails on any break, unless
`CHANGELOG.md` announces the next major (`Next release: X.0.0`).

GitHub Actions are pinned to commit SHAs and the CI tools to exact versions;
Renovate keeps them current. A green pipeline is the release gate.

[Return to the index.](index.md)
