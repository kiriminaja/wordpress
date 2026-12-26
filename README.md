# KiriminAja Official — WooCommerce Plugin

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/kiriminaja-official)](https://wordpress.org/plugins/kiriminaja-official/)
[![WordPress Plugin Rating](https://img.shields.io/wordpress/plugin/stars/kiriminaja-official)](https://wordpress.org/plugins/kiriminaja-official/)
[![WordPress Plugin Downloads](https://img.shields.io/wordpress/plugin/dt/kiriminaja-official)](https://wordpress.org/plugins/kiriminaja-official/)
[![Tested up to](https://img.shields.io/wordpress/plugin/tested/kiriminaja-official)](https://wordpress.org/plugins/kiriminaja-official/)
[![License](https://img.shields.io/wordpress/plugin/license/kiriminaja-official)](https://www.gnu.org/licenses/gpl-3.0.html)

A WordPress/WooCommerce plugin that integrates [KiriminAja](https://kiriminaja.com) shipping services into your online store. Supports COD and non-COD delivery across multiple couriers in Indonesia.

## Features

### Simulate the welcome announcement

The “KiriminAja has a new look” announcement is dismissed locally per browser/origin,
not through WordPress user meta. To show it again, run this in the browser console
on the WordPress admin site, then refresh:

```js
localStorage.removeItem('kiriof:revamp-announcement:seen-version');
location.reload();
```

This resets only the welcome announcement, not onboarding completion or plugin updates.

- Live shipping rate calculation at checkout
- Multi-courier support (JNE, J&T, SiCepat, and more)
- Shipping discounts via WooCommerce coupons (fixed/percentage shipping) with courier/area restrictions
- COD (Cash on Delivery) with daily fund disbursement
- Package pickup scheduling from your location
- AWB printing and shipment tracking
- Webhook-based status updates

## Requirements

- WordPress 7.0+
- WooCommerce 8.5+ (checkout fixtures cover 11.2)
- PHP 8.3.0+ (PHP 8.2 and earlier are no longer supported; CI runs on PHP 8.3.0)

## Installation

1. Download the latest release zip
2. Go to **Plugins → Add New → Upload Plugin** in WordPress admin
3. Upload the zip and activate
4. Navigate to **KiriminAja → Integration** and enter your setup key
5. Configure shipping preferences under **KiriminAja → Shipping**

Get your setup key from the [KiriminAja Dashboard](https://app.kiriminaja.com) under **Settings → App Integration → WooCommerce**.

## API Reference

https://developer.kiriminaja.com/docs

## SDK response diagnostics

SDK response diagnostics are **always enabled** for infrastructure testing, regardless
of `KIRIOF_SDK_DEBUG`. Reproduce the operation, then inspect the plugin logs
(source `kiriminaja_sdk`, including WooCommerce → Status → Logs when available).
Captures run before response validation/formatting for utility envelopes, generic
GET/POST SDK requests, typed repository SDK calls, direct COD fee calculation,
and the bounded Instant transport. Typed calls identify the repository adapter
class and `call_sdk` boundary (or a fixed SDK-layer label), without inspecting the
call stack; known static endpoint labels are retained,
while dynamic path identifiers, queries, request bodies, headers,
caller arguments, and caller-provided log context are not recorded.

Response objects are recursively reduced to public properties without invoking
serializers or getters, then privacy-redacted. Personal/contact/address fields,
credentials, PINs, payment identifiers, QR values, and financial amounts are
removed. Unknown field names are replaced by numbered placeholders. Arbitrary
text is omitted rather than assumed safe; JSON-encoded object/array text is
recursively redacted. Only narrowly recognized status strings and status/code
numbers are retained. This is a redacted schema/status diagnostic, not a complete
wire dump. Traversal has depth/item limits shared across decoded text during
redaction; depth-truncated nodes still consume the normalization budget. Numeric
map/object keys are anonymized, while list indices are retained. Encoded text parsing is limited
to 2048 bytes. Private object properties and unsupported values are not captured.

HTTP status and recognized transport error codes are recorded when available.
Transport failures use the error level; successful transport captures use info.
The Technical Log download includes the `kiriminaja_sdk` source and its rotated files.
Typed SDK service envelopes do not expose the underlying HTTP metadata, and
HTTP-error bodies discarded by the upstream SDK cannot be recovered here.
Bounded Instant transport captures only already-decoded responses within its
existing 2 MiB body limit, including decoded HTTP failures; invalid/oversized or
unreadable bodies are not captured. No extra reads, requests, or retries are
introduced. Exceptions record origin and a redacted-message marker, not remote
exception text. Logging failures are isolated from operation results. Remove
infrastructure-testing logs when no longer needed and share them cautiously;
older logs and other diagnostic sources may have different privacy guarantees.

## Contributing

### Setup

Install Composer 2 first. PHP dependencies, PSR-4 autoloading, and scripts are managed by `composer.json` and the committed `composer.lock`. A nonempty tracked lockfile is mandatory; install from it rather than resolving dependencies in CI.

```bash
git clone git@github.com:kiriminaja/plugin-wp.git
cd plugin-wp
composer install --prefer-dist --no-interaction --no-progress --no-scripts
bun install --frozen-lockfile
```

When switching an existing developer checkout from Phast, move the old `vendor/` directory aside before the first Composer install. Composer cannot reliably update Phast's installation metadata in place. This applies only to source checkouts; WordPress users install the complete built ZIP and do not run Composer on the server.

### Running Tests

Use `composer run --list` to list PHP scripts, `composer run phpstan` for static analysis, and `composer update` to intentionally update dependencies locally. Review and commit `composer.lock` changes when upgrading. CI uses Composer 2 supplied by `shivammathur/setup-php`, caches Composer downloads, installs with `--prefer-dist --no-interaction --no-progress --no-scripts`, and rejects lockfile changes during installation. Install and packaging never run tests automatically.

```bash
make zip                     # required before source/package parity checks
make test
```

This runs the PHP unit/runtime tests and repository validation checks through ParaTest, with test files parallelized using `paratest.xml`. `make test` and `composer run test` reuse an unchanged successful suite; cache hits are explicitly printed instead of pretending to execute tests.

```bash
make test-force                         # fresh PHP execution, no result reuse
composer run test:force                 # same fresh ParaTest suite
bun run test:js                         # cached JS test groups
bun run test:js:force                   # rerun every JS group
KIRIOF_TEST_FORCE=1 make test            # environment equivalent
KIRIOF_TEST_FORCE=1 bun run test:instant # force one JS group
```

PHP receipts live under `.paratest.cache/kiriof-tests`; JS receipts live under `node_modules/.cache/kiriof/tests`. Keys include source/test/config/lock bytes, exact command arguments, relevant generated assets, installed dependency contents, runtime binaries/configuration, and environment. PHP also tracks the staged package used by parity checks; JS tracks PHP's runtime because some tests call PHP fixtures. Failures, unreadable inputs, and edits during execution cannot publish success. Coverage/report/watch/update and nondeterministic modes execute normally rather than reusing success. These are local optimizations, not proof of a new execution or compatibility with live external services; use force for a fresh run.

For PHP behavior tests, call the production method and use Mockery at repository, API, and WooCommerce boundaries. Use `MockeryPHPUnitIntegration` so expectations are verified and mocks are closed after each test. Assert returned values and side effects, not PHP source snippets or private implementation details. Keep static checks for packaging and repository-wide standards, and test independent input rules separately instead of multiplying unrelated permutations.

```bash
vendor/bin/paratest --configuration paratest.xml --filter SettingServiceDependencyInjectionRuntimeTest
```

The required unit/runtime suites run from the plugin root without a WordPress server or network API. PHP needs the curl, SQLite3 and PDO SQLite extensions for runtime fixtures. Frontend checks require Bun 1.5.0 and Node 20.19+ or 22.12+ (Vite 8); CI uses Node 22. Locked React, React DOM and Happy DOM development dependencies are required: DOM suites fail rather than skip when dependencies are missing. These VM/DOM and compiled Svelte tests execute production code with fixture transport/UI boundaries; they are not live-browser E2E coverage.

`make zip` builds admin and buyer assets and packages the plugin; it does not run tests, formatting, lint, Svelte checks, style checks or PHP literal validation. Run `bun run frontend:check` explicitly for frontend validation, and `php scripts/check-php-literal-escapes.php` for PHP literal validation. PR CI runs both checks explicitly before packaging, then runs PHP tests and WordPress smoke/Plugin Check jobs.

Successful frontend checks and buyer builds are reused only when content-matched inputs and generated output hashes agree. Run `KIRIOF_TEST_FORCE=1 bun run frontend:check` to rerun frontend validation, or set `KIRIOF_BUILD_FORCE=1` to bypass build and validation receipts. Buyer-build receipts track installed dependency manifests rather than every dependency source file; reinstall with `bun install --frozen-lockfile` after manual dependency edits and force a rebuild. Test/validation receipts check dependency file contents.

Commits do not run repository-managed tests. `bun install` retains the hook setup command but installs no hooks and preserves unrelated hooks. The legacy `scripts/frontend-pre-commit.sh` is a no-op for existing installations that still reference it. Tests remain available through the manual commands above and PR CI.

### Logging

The plugin uses WooCommerce's native logger through `kiriof_log()` and `KiriminAjaOfficial\Utils\Logger`.

Technical settings exports plugin-only file logs for today and the previous two UTC dates, including rotations. Exports use bounded memory, include at most 64 MiB of recent log input, and omit individual lines over 1 MiB rather than emit partially redacted records. Failed Express pickup requests include a privacy-redacted copy of their post-mapping JSON under `request_payload_json`: operational fields and numeric types remain, while contact details, addresses, coordinates, descriptive text and PINs are redacted. Authorization headers are never included. Historical logs can still contain personal details, so share exports only with the merchant's consent. No diagnostic export is sent automatically.

Current source identifiers:

- `kiriminaja_api` for external API transport and profile/cache failures
- `kiriminaja_import` for region cache warmups and bundled-data refresh fallbacks
- `kiriminaja_shipping` for shipping-rate, courier, tracking, and pickup API requests
- `kiriminaja_payment` for COD fee and COD adjustment flows
- `kiriminaja_request_pickup` for failed Express booking payload diagnostics
- `kiriminaja_settings` for setup key, callback, COD, and insurance configuration changes
- `kiriminaja_database` for failed plugin database operations
- `kiriminaja_transaction` for pickup, origin change, and order cancellation sync failures
- `kiriminaja_webhook` for inbound webhook validation and transaction sync events
- `kiriminaja_debug` for legacy local-only debug instrumentation

Available filters:

- `kiriof_logger_threshold` to set a plugin-level minimum level such as `error`, `warning`, `info`, `debug`, or `none`
- `kiriof_log_directory` to override the WooCommerce log directory
- `kiriof_logger_suppressed_messages` to suppress recurring noisy KiriminAja log messages through `woocommerce_logger_log_message`
- `kiriof_api_debug_logging` to enable success-level API debug logs during development

### Building

```bash
make zip
```

Produces `kiriminaja-official.zip` ready for distribution (`make zip dev` and `make zip stg` use versioned environment-specific names).

Packaging does not copy the development `vendor/` tree. It caches a separate production-only `composer install --no-dev --no-scripts --prefer-dist --optimize-autoloader` under `build/composer-vendor-cache`, keyed by the Composer manifest/lock, PHP/platform/Composer identity, and packaging helper. Every reuse verifies the complete vendor file inventory and runtime SDK autoloading; an SDK archive missing its API client source is rejected. A changed lockfile also fails packaging rather than silently updating dependencies. `make clean` removes this cache as well as the staged build. The first build installs production dependencies; unchanged subsequent builds reuse them. Packaging verifies its files but does not run test or validation suites.

On a test cache miss, deterministic fixture results are reused inside a worker and heavy UI matrices are batched with fresh case state. Forced test runs skip fingerprinting and receipt publication entirely; they invalidate any old success and execute immediately. Compiled Svelte suites build once per test process, then evaluate those bytes at a unique module path for each fresh DOM Window; production module state and native DOM caches are never shared between fixtures. Fixture teardown is also checked after failed setup.

Self-contained PHP fixtures use `tests/helpers/fixture-php.php` to avoid unrelated php.ini startup while preserving the parent's `ctype`/`mbstring` availability, including shared-extension installations. Unresolvable profiles fall back to normal PHP startup. Fixtures using real SQLite/curl keep their configured runtime; PHP syntax lint needs no extensions. Keep performance measurements on `make test-force` / `bun run test:js:force` so cached success cannot mask cold-run regressions.

### Releasing

`make release` tags the latest commit on `origin/main` and pushes the tag. It does not change your files or branch, and it works from any branch.

```bash
make release                  # auto-bump patch (e.g. 2.1.8 -> 2.1.9)
make release BUMP=minor       # auto-bump minor
make release BUMP=major       # auto-bump major
make release V=2.5.0          # explicit version
make release 2.5.0            # shorthand (positional)
make release v2.5.0           # shorthand with leading "v"
make release V=2.5.0-beta.1   # explicit prerelease
make release DRY_RUN=1        # show the version and commit without tagging

# --- Local helpers, not needed for a release ---
make changelog                # preview: update readme.txt + KIRIOF_VERSION in your working tree
make zip                      # build distributable zip
```

`BUMP` rules: `patch` auto-rolls to `minor` at `.99`; `minor` auto-rolls to `major` at `.99`.

Pushing the tag publishes the release. There is no further confirmation. The Publish workflow then:

1. Generates the changelog from the pull requests merged since the previous release, and updates `readme.txt`, `kiriminaja.php` and the translation headers.
2. Builds the official ZIP.
3. Commits `chore: release vX.Y.Z` to `main` as `github-actions[bot]`.
4. Creates the GitHub release with the same notes.
5. Deploys to WordPress.org, unless the version has a suffix such as `-beta.1`.

The tag points to the commit before the release commit, so the ZIP attached to the GitHub release has the new version, but GitHub's automatic source archives still have the old one. If the workflow fails, fix the cause and rerun it from GitHub Actions; it does not commit the same release twice.

To write a changelog entry yourself, merge a pull request with the output of `make changelog`, then tag that commit manually. The workflow keeps an entry that already exists for the tagged version.

Tag publishing does not require an existing validation run for the tagged commit. Tests remain available manually and in PR CI; publishing does not start tests on a tag push. Maintainers can publish hotfixes without waiting for validation.

#### One-time setup

`main` only accepts reviewed pull requests, which also blocks the workflow's default token. Add a deploy key for the release commit:

1. Create a key pair without a passphrase: `ssh-keygen -t ed25519 -N "" -C "release" -f release_key`
2. Add `release_key.pub` under **Settings → Deploy keys** with **Allow write access**.
3. Add the content of `release_key` as the Actions secret `RELEASE_DEPLOY_KEY`.
4. Delete both local files.

Without the key, the workflow stops at the commit step and publishes nothing.

### Branching

- `main` — stable release branch
- `sa/AB#*` — feature/fix branches
- Submit pull requests against `main`

### Code Standards

- Follow [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- Prefix all globals with `kiriof_` (functions, hooks, meta keys) or `KIRIOF_` (constants)
- Namespace PHP classes under `KiriminAjaOfficial\`
- Text domain: `kiriminaja-official`
- Sanitize all inputs, escape all outputs
- Use `$wpdb->prepare()` for database queries

### Pull Request Checklist

- [ ] All tests pass (`make test`)
- [ ] Build succeeds (`make zip`)
- [ ] No unprefixed globals introduced
- [ ] Inputs sanitized, outputs escaped
- [ ] Nonce verification on all form/AJAX handlers

## License

GPL-3.0-or-later — see [LICENSE](https://www.gnu.org/licenses/gpl-3.0.html)
