# Roadmap

## Implemented (0.1.0)

- Own-site HTML scanner and asset inventory.
- Google Fonts localization with preview, verify and rollback.
- Reversible front-end rewriting.
- SSRF-hardened downloader and managed storage.
- Detect-only script policy with concern detection.
- Scheduled refresh, activity log, diagnostics, settings, rules.

## Deferred / partial

- External stylesheet nested-dependency resolution (setting present; resolver
  not built).
- Recorded-fixture end-to-end localization tests.
- Multisite support.

## Future

- Additional font providers (Bunny Fonts, Adobe where redistribution permits).
- Per-asset refresh policies and change detection via ETag/Last-Modified.
- WP-CLI commands for scan/localize/rollback.
- Import/export of rules and exclusions.
- Optional REST API for headless workflows.
