# Changelog

All notable changes to this project are documented here. This project adheres to
[Semantic Versioning](https://semver.org/).

## [0.1.0] - Unreleased

### Added
- Plugin bootstrap with namespaced architecture and PSR-4-style autoloader.
- Custom database schema (`lesc_assets`, `lesc_logs`) with versioned migrations.
- Settings (WordPress Settings API) with explicit per-field validation.
- SSRF-hardened URL validator and safe remote downloader with per-redirect
  re-validation.
- Managed asset storage with atomic writes, content hashing, directory
  protection and traversal-safe path resolution.
- External asset scanner (own-site HTML discovery; no JS execution).
- Asset inventory repository with search, filter and pagination.
- CSS parser for `url()`, `@import` and `@font-face` with relative-path
  resolution.
- First-class Google Fonts localization (fetch, download, rebuild, verify).
- Reversible reference rewriting (enqueue filters + narrow output buffering).
- Detect-only script policy with concern detection.
- Rollback manager and managed-copy cleanup.
- Optional scheduled refresh via WP-Cron with concurrency guard.
- Activity log with secret redaction and retention.
- Diagnostics screen.
- WordPress-native admin UI: Overview, Scanner, Assets, Rules, Logs, Settings,
  Diagnostics.
- Standalone test harness and PHPUnit test suite; PHPCS and CI configuration.

### Security
- Private/reserved/loopback/link-local and cloud-metadata IP blocking.
- Capability + nonce enforcement on all privileged AJAX and form actions.
- Sanitized logging (no secrets, headers, cookies or response bodies).

### Fixed
- `Remote_Downloader::resolve_redirect()` now collapses `.`/`..` path segments
  in relative redirects, matching the CSS parser's resolution behavior.

### Tests
- Expanded the standalone harness to 56 assertions covering storage traversal
  guards, downloader MIME/redirect logic, script concern detection, font
  extension mapping, CSS rebuild escaping and log redaction.
