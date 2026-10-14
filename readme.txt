=== Local External Script Cacher ===
Contributors: mostafijemon
Tags: gdpr, privacy, google fonts, localize, performance
Requires at least: 6.2
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

GDPR-friendly font & script localizer. Discover external fonts and selected static assets, safely localize supported resources, and serve local copies.

== Description ==

Local External Script Cacher helps website owners and agencies discover external
font requests and selected static assets loaded from third-party origins, and
selectively serve supported assets from their own WordPress installation.

It is a **technical privacy-risk reduction tool**. It does **not** provide a legal
compliance guarantee. Legal requirements depend on your site, its processing
activities, configuration and jurisdiction.

**What it does**

* Discovers external references by scanning your own rendered front-end HTML
  (fonts, stylesheets, scripts, @import and @font-face references).
* Localizes Google Fonts (and compatible font providers) end to end: fetch the
  stylesheet, download the referenced font files into protected local storage,
  and rebuild an equivalent local stylesheet preserving font-family, weight,
  style, display and unicode-range.
* Rewrites references on the front-end through reversible mechanisms.
* Keeps a sanitized audit trail of scans, downloads, localizations and rollbacks.
* Lets you exclude incompatible, dynamic or prohibited resources.
* Restores the original references on rollback.

**What it deliberately does not do**

* It does not execute your site's JavaScript, so assets injected at runtime by
  scripts are not discoverable by the scanner.
* It does not automatically download, rewrite or execute external JavaScript.
  The default script policy is detect-only.
* It does not claim that localizing assets alone guarantees GDPR compliance.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the ZIP from
   the Plugins screen.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Open **Script Cacher** in the admin menu and run your first scan.

== Frequently Asked Questions ==

= Does this make my site GDPR compliant? =

No. It reduces third-party requests as a technical measure. Compliance depends on
your full processing activities, configuration and jurisdiction, and may require
legal advice.

= Will it break my fonts? =

Font localization preserves the original @font-face metadata and is fully
reversible. If a resource cannot be localized safely it is marked unsupported and
the original reference is kept.

= Can it localize any external script? =

No. Executable JavaScript is treated conservatively. The default policy is
detect-only; scripts are inventoried and inspected but not localized.

== Screenshots ==

1. Overview dashboard with real metrics.
2. Asset inventory with filters and bulk actions.
3. Asset scanner.
4. Rules & exclusions.
5. Diagnostics.

== Changelog ==

= 0.1.0 =
* Initial release: scanner, Google Fonts localization, reversible rewriting,
  rollback, activity log, diagnostics, settings and rules.

== Upgrade Notice ==

= 0.1.0 =
Initial release.
