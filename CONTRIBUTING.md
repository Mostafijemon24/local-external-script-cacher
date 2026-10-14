# Contributing

Thanks for your interest in improving Local External Script Cacher.

## Development setup

```bash
composer install
php tests/standalone/run.php                 # fast logic smoke test
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test                                # PHPUnit
composer lint                                # PHPCS (WordPress standards)
```

## Guidelines

- Follow the WordPress Coding Standards (`phpcs.xml.dist`).
- Keep modules single-responsibility; prefer small, testable units.
- All user-facing strings use the `local-external-script-cacher` text domain and
  are escaped at output.
- Privileged actions must enforce `current_user_can()` **and** nonce checks.
- Never weaken SSRF or filesystem safeguards to make a feature work; if a
  resource cannot be handled safely, fail safely and explain why.
- Add/extend tests for new logic (standalone harness for pure logic, PHPUnit for
  WordPress integration).

## Translations

Generate/update the POT with WP-CLI:

```bash
wp i18n make-pot . languages/local-external-script-cacher.pot
```

## Pull requests

Describe the change, link related issues, and note any new tests. CI runs
syntax, standalone tests, PHPCS and PHPUnit.
