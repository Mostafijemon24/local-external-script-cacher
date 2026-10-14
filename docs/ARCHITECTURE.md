# Architecture

## Overview

`LESC\Plugin` is a lightweight service container/orchestrator. The main plugin
file registers constants, a PSR-4-style autoloader, lifecycle hooks and boots
`Plugin::instance()->run()` on `plugins_loaded`.

```
local-external-script-cacher.php   bootstrap, constants, autoloader
includes/                          domain logic (namespace LESC\)
admin/                             admin controllers, UI helper, views, assets
tests/                             PHPUnit suite + standalone harness
docs/                              documentation
```

## Module boundaries

Discovery, analysis, downloading, rewriting, delivery and reporting are cleanly
separated:

```
Scanner ──► Repository ──► (admin review) ──► Font_Localizer
                                                  │
                           Url_Validator ◄────────┤ (per URL)
                           Remote_Downloader ◄─────┤
                           Asset_Storage ◄─────────┘
                                                  │
                                           Reference_Rewriter (front-end)
                                                  │
                                           Rollback_Manager / Refresh_Scheduler
Activity_Log and Diagnostics observe all stages.
```

## Asset lifecycle

1. **Discover** — `Asset_Scanner` fetches own-site HTML, extracts external
   references, and `Asset_Repository::upsert()` records them (deduped by
   normalized-URL hash) with status `discovered`.
2. **Review** — admin inspects the inventory; exclusions set status `excluded`.
3. **Localize** — `Font_Localizer` validates (`Url_Validator`), downloads
   (`Remote_Downloader`), stores (`Asset_Storage`), rebuilds a local stylesheet,
   sets status `localized` and local URL, then `Reference_Rewriter::rebuild_mappings()`.
4. **Serve** — on the front-end, `Reference_Rewriter` swaps mapped URLs via
   enqueue filters and a narrow output-buffer pass (reads one autoloaded option).
5. **Maintain** — `Refresh_Scheduler` re-localizes on a schedule, validating
   before switching the active mapping.
6. **Reverse** — `Rollback_Manager` clears the mapping (status `rolled_back`) or
   deletes the managed copy (status back to `discovered`).

## Data flow for front-end delivery

Active mappings live in the autoloaded `lesc_mappings` option
(`normalized original URL → local URL`). The front-end therefore performs **no
database query**: `style_loader_src`/`script_loader_src` and the buffer pass read
only this option.

## Failure handling

- Every localization failure preserves the original resource, cleans up partial
  files, records a sanitized error and sets status `failed`.
- The downloader fails safely (WP_Error) on any SSRF/size/MIME/status violation.
- Scheduled refresh never replaces a working file with an invalid one —
  deduplicated storage retains prior content until validation succeeds.

## Dependencies

No runtime third-party dependencies. Dev-only: PHPUnit, WPCS, PHPCompatibility.
