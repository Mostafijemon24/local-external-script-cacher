# Deployment

## Install

1. Copy the plugin folder to `wp-content/plugins/local-external-script-cacher`
   (or upload the ZIP via the Plugins screen).
2. Activate. On activation the plugin creates its tables, seeds default settings
   and prepares `wp-content/uploads/local-external-script-cacher/` with
   `.htaccess` + `index.php` protection.

## Permissions

- The uploads directory must be writable by the web server for localization.
- Diagnostics reports writability, disk space, HTTP transport and cron status.

## Updates

- Schema migrations run automatically via `Database::maybe_upgrade()` on
  `admin_init` (no reactivation needed).

## Backup precautions

- Localized files live under managed storage; mappings live in the
  `lesc_mappings` option. Back up the database and uploads directory as usual.

## Rollback / uninstall

- Per-asset rollback is available in the UI at any time.
- Deleting the plugin runs `uninstall.php`, which drops the custom tables,
  deletes plugin options, clears the `lesc_refresh_event` cron and removes the
  managed storage directory. Nothing outside plugin-owned data is touched.
