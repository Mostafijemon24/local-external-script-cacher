<p align="center">
  <img src=".github/assets/banner.svg" alt="Local External Script Cacher — GDPR-friendly font and script localizer for WordPress." width="100%">
</p>

<h1 align="center">Local External Script Cacher</h1>

<p align="center">
  <b>GDPR-friendly font and script localizer for WordPress.</b>
</p>

<p align="center">
  <a href="https://github.com/Mostafijemon24/local-external-script-cacher/actions/workflows/tests.yml"><img src="https://github.com/Mostafijemon24/local-external-script-cacher/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/version-0.1.0-0B63F6" alt="Version 0.1.0">
  <img src="https://img.shields.io/badge/WordPress-6.2%2B-21759B?logo=wordpress&logoColor=white" alt="Requires WordPress 6.2 or newer">
  <img src="https://img.shields.io/badge/tested%20up%20to-6.6-21759B" alt="Tested up to 6.6">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white" alt="Requires PHP 7.4 or newer">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-green" alt="GPL-2.0-or-later"></a>
</p>

<p align="center">
  <a href="#features">Features</a> ·
  <a href="#requirements">Requirements</a> ·
  <a href="#installation">Installation</a> ·
  <a href="#quick-start">Quick start</a> ·
  <a href="#security">Security</a> ·
  <a href="#development--testing">Development</a>
</p>

---

Discover external fonts and selected static assets loaded from third-party
origins, safely localize supported resources into your own WordPress
installation, serve local copies, and keep a reversible audit trail.

> **Important:** This plugin reduces third-party requests as a *technical*
> measure. It does **not** provide a legal compliance guarantee. Legal
> requirements depend on your site, its processing activities, configuration and
> jurisdiction.

## Features

- **External asset scanner** — fetches your own rendered front-end HTML and
  extracts external stylesheet, script, font, `@import` and `@font-face`
  references. Does **not** execute JavaScript (runtime-injected assets are not
  discoverable, and this is surfaced honestly in the UI).
- **Google Fonts localization (first-class)** — fetch the stylesheet, resolve
  every referenced font file, download approved files into protected storage,
  and rebuild an equivalent local stylesheet preserving `font-family`,
  `font-weight`, `font-style`, `font-display` and `unicode-range`.
- **Reversible reference rewriting** — via `style_loader_src`/`script_loader_src`
  filters plus a narrowly-scoped output-buffer pass that replaces only exact,
  known original URLs. Fully reversible.
- **Detect-only script policy by default** — executable JavaScript is never
  downloaded, rewritten or executed automatically.
- **Rollback & managed-copy cleanup** — restore the original reference at any
  time; deletes are constrained to plugin-owned storage.
- **SSRF-hardened downloader** — scheme/port/credential policy, per-redirect
  re-validation, private/reserved/metadata IP blocking, size & timeout limits,
  MIME checks.
- **Sanitized activity log** — never stores secrets, auth headers, cookies or
  response bodies.
- **Diagnostics, settings, rules & exclusions** — WordPress-native admin UI.

## Requirements

- WordPress 6.2+
- PHP 7.4+

## Installation

```bash
# From the plugins directory
git clone https://github.com/Mostafijemon24/local-external-script-cacher.git \
  wp-content/plugins/local-external-script-cacher
```

Activate **Local External Script Cacher** from the Plugins screen, then open
**Script Cacher** in the admin menu.

## Quick start

1. Open **Script Cacher → Overview** and click **Scan Website**.
2. Review discovered assets under **Assets**.
3. For a Google Fonts stylesheet, use **Localize** (or preview first).
4. Verify with **Test** and roll back any time with **Roll back**.

## Supported vs unsupported assets

| Asset | Support |
| --- | --- |
| Google Fonts / compatible font stylesheets | Full localization |
| External font files referenced via `@font-face` | Downloaded as part of a stylesheet |
| External JavaScript | Detect-only (default); allowlist is opt-in and refuses dynamic scripts |
| External stylesheets with nested dependencies | Experimental |
| Runtime-injected / dynamic assets | Not discoverable by the scanner |

## Security

See [`docs/SECURITY.md`](docs/SECURITY.md) for the threat model and SSRF
protections.

## Development & testing

```bash
composer install

# Standalone security/logic tests (no WordPress required)
composer test:standalone
# or: php tests/standalone/run.php

# Full PHPUnit suite (requires the WordPress test library)
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
composer test

# Coding standards
composer lint
```

## Documentation

- [`docs/PROJECT_BLUEPRINT.md`](docs/PROJECT_BLUEPRINT.md) — source of truth & status
- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)
- [`docs/SECURITY.md`](docs/SECURITY.md)
- [`docs/TESTING.md`](docs/TESTING.md)
- [`docs/ASSET_LOCALIZATION.md`](docs/ASSET_LOCALIZATION.md)

## License

GPL-2.0-or-later. See [`LICENSE`](LICENSE).

---

<div align="center">

### Author

**Md Mostafijur Rahman (Mostafij Emon)**<br>
Lead Website Designer &amp; full-stack developer · Dhaka, Bangladesh

[![Portfolio](https://img.shields.io/badge/Portfolio-mostafijemon.com-0D152C?style=flat-square)](https://mostafijemon.com)
[![GitHub](https://img.shields.io/badge/GitHub-Mostafijemon24-181717?style=flat-square&logo=github)](https://github.com/Mostafijemon24)
[![Email](https://img.shields.io/badge/Email-hello%40mostafijemon.com-EA4335?style=flat-square&logo=gmail&logoColor=white)](mailto:hello@mostafijemon.com)

If this project is useful to you, please give it a ⭐. It helps other people find it.

</div>
