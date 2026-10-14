# Product Requirements

## Goal

Help website owners and agencies reduce third-party asset requests by
discovering external fonts/assets and safely localizing supported resources,
without breaking the site and without over-claiming legal compliance.

## Scope (in)

- Discover external references from the site's own rendered HTML.
- Localize Google Fonts / compatible font stylesheets end to end.
- Reversible reference replacement with preview and rollback.
- Exclusions, policies, audit log, diagnostics.

## Scope (out / non-goals)

- Executing site JavaScript to discover assets.
- Automatically localizing arbitrary external JavaScript.
- Guaranteeing legal/GDPR compliance.
- Cloud services, telemetry, licensing servers, mandatory third-party deps.

## Target users

WordPress developers, EU agencies, maintenance providers, privacy-conscious site
owners, performance professionals, privacy consultants.

## Acceptance criteria (abridged)

- Every nav item works; screens show real data; no dead controls or fabricated
  metrics.
- Supported Google Fonts localize, verify and roll back.
- Unsupported resources are handled safely (original preserved).
- Privileged actions enforce capability + nonce.
- Remote requests have SSRF defenses; file ops stay in managed storage.
- Strings are translation-ready; migrations are safe; CI is configured.
