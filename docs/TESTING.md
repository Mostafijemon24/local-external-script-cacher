# Testing

## Standalone logic tests (no WordPress required)

The security-critical pure logic (SSRF IP classifier, host/URL normalization,
CSS font-face parsing) runs without a WordPress install:

```bash
php tests/standalone/run.php
```

Expected: `PASSED: 32   FAILED: 0`. This is wired into CI as a smoke gate and is
the evidence behind the "Implemented & verified" items in the blueprint.

## PHPUnit (WordPress integration)

Requires the WordPress test library and a MySQL/MariaDB database.

```bash
composer install
bash bin/install-wp-tests.sh wordpress_test <db-user> <db-pass> 127.0.0.1 latest
composer test   # or vendor/bin/phpunit
```

Suites:

| File | Covers |
| --- | --- |
| `test-url-validator.php` | scheme/credential/port/allowlist + IP classification |
| `test-css-parser.php` | `@font-face`, relative URLs, `@import`, data-URL skip |
| `test-asset-storage.php` | traversal rejection, atomic store/dedup, delete guard |
| `test-settings.php` | enum fallback, int clamping, host sanitization, exclusions |
| `test-authorization.php` | AJAX denied without capability / with bad nonce |

## Coding standards

```bash
composer lint        # phpcs
composer lint:fix    # phpcbf
```

## Static syntax check

```bash
find . -path ./vendor -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
```

## Manual testing (browser-dependent)

1. Activate the plugin; confirm the managed directory is created and protected.
2. Add a Google Fonts `<link>` to your theme header; run a scan.
3. Localize the font stylesheet; confirm the front-end `<link>` now points to a
   local URL (view source) and fonts still render.
4. Roll back; confirm the original URL returns.
5. Toggle scheduled refresh; confirm a `lesc_refresh_event` cron is scheduled.

## Known coverage gaps

- End-to-end localization against live font CDNs is not part of the automated
  suite (unit tests mock HTTP). Validate manually or with recorded fixtures.
- Multisite behavior is untested.
