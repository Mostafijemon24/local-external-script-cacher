# Security Policy

## Reporting a vulnerability

Please report security issues **privately** using GitHub's "Report a
vulnerability" (Security Advisories) feature rather than opening a public issue.

Include:

- A description of the issue and its impact.
- Steps to reproduce (a minimal proof of concept if possible).
- Affected version(s) and environment.

We aim to acknowledge reports promptly and will coordinate a fix and disclosure
timeline with you.

## Scope

This plugin fetches remote assets and writes to managed storage. Areas of
particular interest: SSRF in the URL validator / downloader, path traversal in
storage, and authorization/nonce gaps in admin actions. See
[`docs/SECURITY.md`](../docs/SECURITY.md) for the threat model and existing
controls.
