# Security

## Threat model

The highest-risk component is the **remote asset downloader**: it fetches
attacker-influenceable URLs (discovered references, admin-entered hosts). The
primary threats are **SSRF** (reaching internal services or cloud metadata),
**path traversal** (writing/deleting outside managed storage), and
**unauthorized actions** (missing capability/nonce checks).

## SSRF defenses (`Url_Validator` + `Remote_Downloader`)

- Only `http`/`https` schemes; only ports 80/443.
- Embedded credentials rejected.
- Hostname resolved to **all** A/AAAA addresses; every address must be public.
- Blocked ranges: loopback, private (RFC 1918), CGNAT (100.64/10), link-local
  **including the cloud metadata endpoint 169.254.169.254**, multicast,
  reserved/broadcast, IPv6 ULA (`fc00::/7`), IPv6 link-local (`fe80::/10`),
  `::1`, `::`, and IPv4-mapped IPv6 (validated against the embedded IPv4).
- Redirects are followed **manually**, re-validating every hop (guards DNS
  rebinding / redirect-to-internal).
- Strict timeouts and download-size limits; MIME/status validation.
- Explicit host **allowlist** uses exact matching — never substring matching.

> Verified: `tests/standalone/run.php` exercises 16 public/private IP cases and
> host normalization. The allowlist substring-bypass case is covered by
> `tests/test-url-validator.php`.

### Note on scanning your own site

The scanner fetches the site's **own** pages. Because a site's own host may
legitimately resolve to a private address (local/staging), the scanner uses the
standard HTTP API and refuses any off-host URL, rather than the SSRF-restricted
downloader used for third-party assets.

## Filesystem (`Asset_Storage`)

- All paths resolve under `wp-content/uploads/local-external-script-cacher/`.
- `resolve()` rejects `..`, null bytes and any path escaping the base dir.
- Atomic writes (temp file + `rename`), deterministic hashed filenames.
- `.htaccess` + `index.php` deny directory listing and PHP execution (defense in
  depth — never the sole boundary).
- `delete()` refuses any path outside managed storage.

> Verified by `tests/test-asset-storage.php` (traversal, inside-dir resolution,
> refusal to delete outside paths).

## Authorization

- Every privileged AJAX handler calls `guard_ajax()`:
  `current_user_can()` **and** `check_ajax_referer()` before any work.
- The Rules form uses `check_admin_referer()` + capability check.
- Settings use the Settings API with a sanitize callback.

> Verified by `tests/test-authorization.php` (subscriber denied; bad nonce
> denied).

## Scripts

- No downloaded code is executed on the server or evaluated in the admin.
- Default policy is detect-only; even the allowlist refuses dynamic/signed/
  dependency-bearing scripts.
- Integrity and CSP attributes are never stripped to force a rewrite.

## Logging

`Activity_Log` redacts credential query parameters and URL userinfo, drops
banned context keys (authorization, cookie, token, secret, …), and never stores
response bodies.

## Reporting

Please report vulnerabilities privately via a GitHub security advisory rather
than a public issue.
