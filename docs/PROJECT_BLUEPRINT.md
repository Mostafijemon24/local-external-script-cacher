# Project Blueprint — Local External Script Cacher

Single source of truth for requirements, architecture, design decisions and
**honest implementation status**. Keep this synchronized with the code.

## 1. Product

A privacy-focused WordPress plugin that discovers external fonts and selected
static assets, localizes supported resources (Google Fonts first-class), serves
local copies, and keeps a reversible audit trail. It is a **technical
privacy-risk reduction tool**, not a legal compliance guarantee.

- Slug / text domain: `local-external-script-cacher`
- Namespace: `LESC`
- Prefix: `lesc_` / `LESC_`
- Min WordPress: 6.2 · Min PHP: 7.4

## 2. Core decisions

| Topic | Decision |
| --- | --- |
| Google Fonts | First-class, fully functional, reversible. |
| External JS | Detect-only by default; allowlist opt-in refuses dynamic scripts. |
| Reference replacement | Preview + reversible mapping + rollback mandatory. |
| GDPR positioning | Risk-reduction tool; never a compliance certificate. |
| Front-end mappings | Single autoloaded option (no DB query on the front-end). |
| Custom tables | Two (`lesc_assets`, `lesc_logs`), justified by filtering/pagination. |

## 3. Module ownership

| File | Responsibility |
| --- | --- |
| `includes/class-plugin.php` | Service container + hook registration |
| `includes/class-activator.php` / `class-deactivator.php` | Lifecycle |
| `includes/class-database.php` | Schema + migrations |
| `includes/class-settings.php` | Settings API, validation, exclusion rules |
| `includes/class-capabilities.php` | Authorization capability |
| `includes/class-url-validator.php` | SSRF URL/IP validation |
| `includes/class-remote-downloader.php` | Safe fetch + per-redirect revalidation |
| `includes/class-asset-storage.php` | Managed storage, atomic writes, traversal guard |
| `includes/class-css-parser.php` | `url()`/`@import`/`@font-face` extraction |
| `includes/class-asset-repository.php` | Inventory data access |
| `includes/class-asset-scanner.php` | Own-site HTML discovery |
| `includes/class-font-localizer.php` | Google Fonts localization |
| `includes/class-reference-rewriter.php` | Reversible front-end rewriting |
| `includes/class-script-policy.php` | JS policy + concern detection |
| `includes/class-rollback-manager.php` | Rollback + managed-copy cleanup |
| `includes/class-refresh-scheduler.php` | WP-Cron refresh |
| `includes/class-activity-log.php` | Sanitized logging |
| `includes/class-diagnostics.php` | Environment checks |
| `admin/*` | Menu, pages, actions, UI components, views, CSS/JS |

## 4. Data model

- `{prefix}lesc_assets` — inventory (unique `url_hash`, indexed `asset_type`,
  `origin`, `status`).
- `{prefix}lesc_logs` — activity log (indexed `event_type`, `severity`,
  `asset_id`, `created_at`).
- Options: `lesc_settings`, `lesc_db_version`, `lesc_scan_state`,
  `lesc_mappings` (autoloaded), `lesc_asset_files_{id}` (per-asset file lists).

## 5. Implementation status

Statuses: **Implemented & verified** (automated/standalone evidence),
**Implemented, not fully verified** (needs WP runtime/manual check),
**Partial**, **Not implemented**.

| Capability | Status | Evidence / notes |
| --- | --- | --- |
| SSRF IP classifier | Implemented & verified | `tests/standalone/run.php` (16 IP cases pass) |
| Host / URL normalization & dedup | Implemented & verified | standalone tests |
| CSS `@font-face`/`@import`/relative-URL parsing | Implemented & verified | standalone tests |
| Storage path-traversal guard | Implemented & verified | standalone tests (traversal, null byte, inside-dir) |
| Downloader MIME matching & redirect normalization | Implemented & verified | standalone tests |
| Script concern detection | Implemented & verified | standalone tests |
| Font extension mapping & CSS rebuild escaping | Implemented & verified | standalone tests |
| Activity-log secret redaction | Implemented & verified | standalone tests |
| Settings validation & exclusion rules | Implemented, not fully verified | PHPUnit `test-settings.php` (needs WP env) |
| Storage atomic writes & dedup | Implemented, not fully verified | PHPUnit `test-asset-storage.php` |
| Authorization/nonce on AJAX | Implemented, not fully verified | PHPUnit `test-authorization.php` |
| Scanner (own-site HTML) | Implemented, not fully verified | needs WP runtime |
| Google Fonts localize/preview/rollback | Implemented, not fully verified | needs WP runtime + network |
| Reference rewriting (front-end) | Implemented, not fully verified | needs WP runtime |
| Scheduled refresh (WP-Cron) | Implemented, not fully verified | needs WP runtime |
| Admin UI (7 screens) | Implemented, not fully verified | PHP-lint clean; needs browser check |
| Script localization (actual rewrite) | Not implemented (by design) | detect-only; returns clear "unsupported" |
| External CSS nested-dependency localization | Partial | setting exists; resolver not built |

## 6. Verified in this environment

- All PHP files pass `php -l` (PHP 8.5).
- `admin/js/admin.js` passes `node --check`.
- `php tests/standalone/run.php` → **56 passed, 0 failed** (SSRF IP classifier,
  host/URL normalization & dedup, CSS parsing, storage traversal guard,
  downloader MIME matching & redirect normalization, script concern detection,
  font extension mapping, CSS rebuild escaping, log redaction).

## 7. Not runnable in this environment

- PHPUnit (no Composer / WordPress test library installed).
- PHPCS (not installed).
- Browser verification of the admin UI (no WordPress runtime).

These are configured and ready to run in CI (`.github/workflows/tests.yml`).

## 8. Next steps

1. Run `composer install` + `bin/install-wp-tests.sh`, execute PHPUnit.
2. Run PHPCS and fix any reported nits.
3. Manual browser pass of all screens on a real WordPress install.
4. Capture genuine screenshots for `readme.txt` / `README.md`.
5. Run the WordPress Plugin Check tool before submission.
