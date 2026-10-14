# Asset Localization

How the plugin discovers, downloads, validates, maps, serves, refreshes and
rolls back assets. Google Fonts is the first-class, fully implemented path.

## Discovery

`Asset_Scanner` fetches a bounded set of the site's own pages and extracts:

- `<link rel="stylesheet">`, preloads and `as="font"`/`as="style"` links
- `<script src>`
- inline `<style>` `@import` and `@font-face` `src url()`

External references (host ≠ site host) are recorded, deduped by normalized-URL
hash. **JavaScript is not executed**, so runtime-injected assets are out of
scope (surfaced as a scan limitation).

## Google Fonts localization

1. **Fetch** the stylesheet with a browser-like UA (so the CDN returns `woff2`),
   constrained to approved font hosts, expecting `text/css`.
2. **Parse** `@font-face` rules, preserving `font-family`, `font-style`,
   `font-weight`, `font-stretch`, `font-display` and `unicode-range`.
3. **Validate & download** each referenced font file through the SSRF-hardened
   downloader (approved hosts only, font MIME families), skipping formats
   excluded by policy.
4. **Store** files under `uploads/local-external-script-cacher/font/<shard>/`
   with content-hash filenames (dedup + atomic writes).
5. **Rebuild** an equivalent local stylesheet pointing at the local files,
   escaping all values; `font-display` defaults to `swap` only when absent.
6. **Map** the original stylesheet URL → local stylesheet URL and set the asset
   `localized`.

### Preview

`Font_Localizer::preview()` fetches and parses without writing, returning the
face count, family list and file list.

## Serving (reversible rewriting)

`Reference_Rewriter` applies two narrow, reversible mechanisms:

- `style_loader_src` / `script_loader_src` filters for enqueued assets.
- An output-buffer pass that replaces **only exact, known original URLs**
  (raw and HTML-ampersand-encoded forms) — no pattern rewriting.

Active mappings are a single autoloaded option; the front-end never queries the
DB.

## Refresh

`Refresh_Scheduler` (opt-in, WP-Cron) re-localizes font stylesheets on a
daily/weekly/monthly schedule, guarded by a transient lock. Validation happens
before the mapping switches; deduplicated storage keeps prior content available.

## Rollback

- **Roll back** — clears the mapping; the original reference becomes active
  again. Managed files are retained or removed per the retention setting.
- **Delete managed copy** — removes the files and resets the asset to
  `discovered`.

## Unsupported / unsafe cases

- External JavaScript: detect-only by default; allowlist refuses dynamic,
  signed or dependency-bearing scripts.
- If a stylesheet yields no `@font-face` rules or no eligible files, the asset is
  marked `failed` with an explanation and the original is preserved.
