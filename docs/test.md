Testing the bundle
==================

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

The suites are defined in `phpunit.dist.xml`.

### unit — `tests/PHPQRCode/`, `tests/DependencyInjection/` and `tests/Controller/`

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
  is case-insensitive, and an invalid level falls back to `L`.
- **Edge cases:** `margin = 0` still produces a decodable code; the ETag is
  deterministic for equal input and differs for different input.
- **SVG background:** one `<rect>` covering the viewBox below the modules, no
  light-module paths, and the markup size does not grow with the quiet zone.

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

### integration — `tests/PHPQRCodeControllerTest.php`

Functional tests that boot the minimal `tests/TestKernel.php` (FrameworkBundle
+ this bundle) and drive the HTTP routes with a `WebTestCase` client. The kernel
has four environments:

| Environment | Purpose |
|---|---|
| `test` | default config, routes imported from the controller |
| `custom` | non-default `phpqrcode.default` (H/7/0), routes imported via the bundle's `routing.yaml` |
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
  SVG); `?text=` missing, empty or whitespace-only → `400`; 1500 bytes render,
  1501 → `400`; text exceeding the QR capacity of the level (e.g. 1400 bytes at
  `H`) → `400`.
- Access role (`secured`): anonymous → `401` and user without the role → `403`
  on all four routes, user with the role → `200` with `Cache-Control: private`.
- `misconfigured`: booting throws an `InvalidConfigurationException`.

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

`.github/workflows/ci.yml` runs the quality gates (PHPStan,
`composer rector-check`, `composer cs-check`, …) on PHP 8.4, the unit tests on
PHP 8.3–8.5 with highest and lowest dependencies, and `composer test-integration`
on PHP 8.3 and 8.4. A green pipeline is the release gate.

[Return to the index.](index.md)
