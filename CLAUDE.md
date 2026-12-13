# CLAUDE.md — rules for AI changes to this bundle

This is a jonasarts Symfony bundle. **`registry2-bundle` is the canonical
template**; keep this bundle aligned (checked by `registry2-bundle/tools/drift-lint.sh`).
This file and `CONTRIBUTING.md` are `export-ignore`d.

## Always

- After editing `composer.json`, run `composer normalize` and
  `composer validate --strict`. `composer normalize` owns field order/format.
- Keep `require` minimal and correct: `php`, `ext-gd`, `chillerlan/php-qrcode`
  and the `symfony/*` components used at runtime, at `^7.4 || ^8.0`.
  Services are configured in `config/services.php`, the routes in
  `config/routes.php` (never YAML/XML for the bundle's own config).
  `src/Resources/config/routing.yaml` is only a deprecated forwarder for
  existing application imports (removed in 9.0); `symfony/yaml` is a dev
  dependency for its test.
- PHP floor is **8.3** (as in the registry2 template). Keep `php: >=8.3`,
  Rector `withPhpSets(php83: true)` plus `withDowngradeSets(php83: true)`,
  PHPStan `phpVersion.min: 80300` and the PHP 8.3 CI jobs; no 8.4-only syntax
  (new-without-parentheses, property hooks, asymmetric visibility,
  `array_find`…). Rector/PHPStan on a newer PHP do not reject such syntax
  reliably — verify with a real PHP 8.3 `php -l`.
- Optional integrations go in `suggest` (+ `require-dev` for tests), never in
  `require` (here: `symfony/security-bundle` for `phpqrcode.access.role`).
- Before claiming done, all gates must pass: `composer validate --strict`,
  `composer normalize --dry-run`, `composer cs-check`, `composer rector-check`,
  `composer phpstan`, `composer test`, `composer test-integration`,
  `composer audit`, plus `composer-require-checker check` and `composer-unused`.
- `gd` must be available locally and in CI.

## Never

- Never add a `version` field (Packagist uses the VCS tag).
- Never use `symfony/symfony`; depend on individual components.
- Never commit `composer.lock` (git-ignored; libraries don't ship a lock).
- Never rename the test dir away from lowercase `tests/`, or the config away from
  `phpunit.dist.xml`.
- Never delete user docs. Process docs (`MODERNIZATION.md`, `EXECUTION_PLAN.md`,
  `HANDOFF-*.md`, `docs/changes.md`) must not exist here.
- Never weaken a CI gate to make it pass; fix the cause.

## Conventions

- Tests: `tests/Unit`, `tests/Integration` (boots the test kernel and drives
  the HTTP routes) and `tests/Support` (kernel, spy, deprecation helper); the
  suites `unit` and `integration` select their directory. `composer test` =
  unit; `composer test-integration` = integration.
- `composer-unused.php` ignores `ext-gd` (a real but undetectable runtime dep).
  Extend it only for genuine false positives.
- Docs: `docs/index.md`, numbered topics (contiguous), `docs/test.md`; every
  heading in ATX (`#`). Upgrade guides are `UPGRADE-X.0.md` at the root.
  Changelog is the root `CHANGELOG.md` (Keep a Changelog + SemVer); top section
  is `Unreleased` until tagged; a planned major adds `Next release: X.0.0`.
- Every PHP file starts with the shared file header, kept by PHP-CS-Fixer's
  `header_comment`. The tool configs run on PHP 8.3 too: `(new X())->` keeps its
  parentheses. Rector skips `RenameMethodRector` in `tests/`.
- New dev/test/doc artifacts must be added to `.gitattributes` as `export-ignore`.
- CI: GitHub Actions are pinned to commit SHAs (`uses: owner/action@<sha> # vX.Y.Z`),
  CI tools to exact versions, Composer included (`tools: composer:X.Y.Z`, never
  `composer:v2`; setup-php installs Composer in every job); Renovate keeps them
  current (`helpers:pinGitHubActionDigests` for actions, one regex
  `customManagers` entry per setup-php tool) with a 3-day `minimumReleaseAge`
  before auto-merge. Never switch back to floating tags.
- CI: every `actions/checkout` step has `with: { persist-credentials: false }`
  (`composer update` runs third-party plugin code after the checkout; it must
  not find the `GITHUB_TOKEN` in `.git/config`).
- `SECURITY.md` (supported versions, reporting route) is user documentation:
  shipped in the dist, never `export-ignore`d.
- Class finality: new classes are `final` unless built for extension (abstract
  bases, documented extension points). DTOs / value objects are
  `final readonly`. An existing non-final public class is never made `final` in
  a minor: mark it `@final` (docblock; Symfony's DebugClassLoader reports
  extensions as deprecations) and make it `final` in the next major — here
  `PHPQRCode` and `PHPQRCodeController` (`@final` since 8.2, `final` in 9.0).
  Give a service an interface (and a service alias) before it becomes final, so
  users can still mock it. Never enable Rector's
  `FinalizeClassesWithoutChildrenRector`: it finalizes public API without a
  deprecation period. The bundle class is exempt. `tests/Unit/FinalityConventionTest.php`
  sweeps `src/` and fails on a concrete class that is neither final, `@final`
  nor a listed exception.
- A test kernel must override `getProjectDir()` (plus `getCacheDir()` /
  `getLogDir()`) to a `sys_get_temp_dir()` path, so nothing (e.g. FrameworkBundle's
  debug dump `config/reference.php`) is written into the bundle root. The path is
  unique per checkout, PHP version and dependency set
  (`sys_get_temp_dir().'/phpqrcode-bundle/'.hash('xxh128', root|PHP_VERSION|mtime(installed.json))`),
  so no checkout loads a container compiled by another.
- `phpunit.dist.xml` fails on warnings, deprecations and risky tests. Never relax
  that (e.g. `ignoreIndirectDeprecations` also hides deprecations of the
  bundle's own API); instead run lowest-deps jobs only where the old
  dependencies are deprecation-free (PHP 8.3). `require-dev` pins
  `masterminds/html5: ^2.7.5` for that reason: older versions (pulled in by
  `symfony/dom-crawler` with lowest deps) raise a deprecation on PHP 8.3.
- PHPStan runs on `level: max` over `src` and `tests`. Never add a baseline or
  lower the level; fix findings. An `ignoreErrors` entry is allowed only for a
  finding that is correct by design, scoped by `identifier` and `path`, with
  the reason as a comment.
- Exceptions: the bundle throws only its own exceptions, all under one base
  interface (`Exception\PHPQRCodeException extends Throwable`). Each concrete
  class is `final` and extends the SPL or Symfony exception it replaces, with
  the same short name (`Exception\BadRequestHttpException extends` Symfony's,
  so the class still carries the HTTP status); keep the message of an existing
  exception in a minor. HTTP exceptions only in the controller, never in the
  service; configuration errors at container build
  (`Exception\InvalidConfigurationException` in a compiler pass).
  `tests/Unit/ExceptionContractTest.php` sweeps every `throw` in `src/` by tokens
  (only `throw new` of an own exception; no rethrow, helper or factory) and the
  `@throws` of the public API; never throw `\Exception`, a bare SPL or a
  framework exception. chillerlan/php-qrcode is an implementation detail, but
  its exceptions pass through the service unwrapped in 8.x (its
  `QRCodeDataException` is final, so a wrapper would break existing `catch`
  blocks); document them with `@throws`; 9.0 wraps them with `$previous`. PHPStan
  checks `@throws` (`missingCheckedExceptionInThrows`, `tooWideThrowType`) for
  `PHPQRCodeException` and `chillerlan\QRCode\QRCodeException`; fix a finding
  by documenting the exception. Only a checked exception that cannot occur by
  construction gets a scoped `ignoreErrors` entry (identifier
  `missingType.checkedException`, message, path) with the reason as a comment;
  tests are exempt as a whole (`path: tests/*`). drift-lint checks both flags.
  No silent fallback: an input the service normalizes (unknown level,
  size/margin/colors out of range) raises a silenced `E_USER_DEPRECATED`
  ("Since jonasarts/phpqrcode-bundle X.Y: …"; a caller's string is quoted
  bounded and escaped) and throws in the next major;
  the controller never passes such an input.
- CI: unit tests on PHP 8.3–8.5 with highest and lowest dependencies;
  integration tests on 8.3–8.5 with highest and on 8.3 with lowest (their lowest
  cache-contracts / var-dumper / property-access / password-hasher raise vendor
  deprecations on 8.4+). The `bc` job (verbatim from registry2) checks backward
  compatibility against the latest `vX.Y.Z` tag; never silence a finding -
  restore compatibility or plan the major. `.editorconfig`, `.gitignore`,
  `renovate.json`, `.claude/settings.json` and `.githooks/pre-commit` are
  byte-identical to registry2's copies.
- Public services: the controller is public (fetchable by id); an integration
  test checks it against the real container (`self::$kernel->getContainer()`),
  not `self::getContainer()` (the test container also exposes private
  services). `PHPQRCode` is private — use `PHPQRCodeInterface` via DI.
- Local workflow: Composer scripts `fix` (Rector, then PHP-CS-Fixer), `check`
  (all local gates, report only) and `hooks` (`git config core.hooksPath
  .githooks`), plus a versioned, executable `.githooks/pre-commit` (POSIX sh) that
  runs cs-check, rector-check and phpstan for staged PHP / composer.json /
  phpstan.dist.neon changes, never modifies files, and aborts with
  "composer fix → git diff → commit again". `.githooks` is export-ignored.

## Releasing

- Release tags are always `vX.Y.Z` (annotated). Never create a bare `X.Y.Z` tag.
- Before tagging, run `git fetch --tags origin` and check both the remote tags
  and the Packagist version list: Packagist treats `X.Y.Z` and `vX.Y.Z` as the
  same version, so an existing tag in either form means the version is taken.
- Published stable versions are immutable on Packagist. Never move or re-create
  a published tag on a different commit; new code always gets a new version.
- Before tagging, move the `Unreleased` changelog section to `## [X.Y.Z] - <date>`
  and start a new, empty `## [Unreleased]` above it (checked by drift-lint).
- A release is the pushed annotated tag only, with the message `Release X.Y.Z`
  (`git tag -a vX.Y.Z -m "Release X.Y.Z" <commit>`); Packagist syncs via webhook.
  No GitHub release is created (no `gh` CLI / API token).

## Drift

When changing a shared convention, update the registry2 template first, then this
bundle, and confirm with `registry2-bundle/tools/drift-lint.sh`.
