# Compatibility

## Supported versions

- WordPress: 6.2+ (tested target noted in `readme.txt`).
- PHP: 7.4 – 8.x. Developed/syntax-checked on PHP 8.5.

## Themes & plugins

- Works with fonts enqueued via `wp_enqueue_style` (covered by
  `style_loader_src`) and with theme-hardcoded `<link>` tags (covered by the
  output-buffer pass).
- Caching/optimization plugins that rewrite or combine assets may bypass the
  rewriter; localize before aggressive combination, or exclude the asset.

## Known limitations

- Runtime/JS-injected assets are not discoverable (no JS execution).
- External JavaScript is detect-only by default.
- Multisite is untested in this release.
- Full-page output buffering has a small overhead; it only runs when at least
  one localized mapping exists.

## Unsupported configurations

- Hosts without an outbound HTTP transport cannot download assets (flagged in
  Diagnostics).
- Hosts where the uploads directory is not writable cannot localize (flagged in
  Diagnostics).
