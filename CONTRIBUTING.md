# Contributing

This bundle follows the shared jonasarts package conventions. The **gold standard**
lives in one place, the `CONTRIBUTING.md` of
[registry2-bundle](https://github.com/jonasarts/registry2-bundle/blob/main/CONTRIBUTING.md#gold-standard-all-active-bundles),
and `registry2-bundle/tools/drift-lint.sh` checks every package against it. This file
lists only what is specific to this bundle and where it deviates.

This file and `CLAUDE.md` are `export-ignore`d — they live in the repository, not in the
Composer dist.

## Requirements

- PHP 8.3+ with the `gd` extension (QR rendering and the unit tests need it);
  the CI matrix runs 8.3, 8.4 and 8.5
- Composer 2

No external services are needed for the test suites.

## Local workflow

```bash
composer install
composer hooks                  # once per clone: activate .githooks/pre-commit
composer cs-check               # PHP-CS-Fixer (report)
composer rector-check           # Rector (report)
composer phpstan                # PHPStan
composer test                   # unit suite
composer test-integration       # integration suite (boots a test kernel, HTTP routes)
```

Apply all autofixes with `composer fix` (Rector, then PHP-CS-Fixer; or
individually with `composer rector` / `composer cs`), review them with
`git diff`, and run `composer check` before committing. CI only reports — it
never pushes fixes back. The pre-commit hook (`.githooks/pre-commit`) blocks
commits that fail `cs-check`, `rector-check` or `phpstan`. Always run
`composer normalize` after editing `composer.json`. Details: [docs/test.md](docs/test.md).

## Specific to this bundle

- **composer.json**: `require` lists `php`, `ext-gd`, `chillerlan/php-qrcode` and the
  `symfony/*` runtime components. `ext-gd` is used through chillerlan/php-qrcode (PNG
  rendering), so `composer-unused.php` filters it. `symfony/security-bundle` is optional
  (`suggest` + `require-dev`): `phpqrcode.access.role` needs it, and a compiler pass
  fails the build without it. `masterminds/html5: ^2.7.5` in `require-dev` keeps the
  lowest-deps run on PHP 8.3 deprecation-free (older versions come in via
  `symfony/dom-crawler`). `symfony/yaml` is a dev dependency only, for the test of the
  deprecated `routing.yaml`.
- **Config**: `config/services.php` (the `PHPQRCode` service, the `PHPQRCodeInterface`
  alias, the public controller) and `config/routes.php` (the routes, imported by the
  application). `src/Resources/config/routing.yaml` is deprecated since 8.3 and removed
  in 9.0; it forwards to `config/routes.php`, and an integration test checks that both
  imports register the same routes. The bundle keeps the config alias `phpqrcode` and
  the package root as its path.
- **Finality**: `PHPQRCode` and `PHPQRCodeController` are `@final` since 8.2 and become
  `final` in 9.0.
- **Docs**: no separate configuration page; the options are in `docs/01-install.md`, so
  `docs/02-basic-usage.md` follows. No upgrade guide yet (9.0 will need
  `UPGRADE-9.0.md`).
- **CI**: the `gd` extension is enabled in every job. The integration suite runs lowest
  dependencies only on PHP 8.3 (old contracts and components raise PHP 8.4 deprecations
  in `vendor/`).

## Releasing

As in the gold standard: move the `CHANGELOG.md` `Unreleased` section to the new
version, make sure CI is green (including the backward-compatibility job), then create
and push the annotated tag (no GitHub release):
`git tag -a vX.Y.Z -m "Release X.Y.Z" <commit> && git push origin vX.Y.Z`. Spot-check
`composer archive` — no `tests/`, `docs/`, CI/tooling configs, `CONTRIBUTING.md` or
`CLAUDE.md`.
