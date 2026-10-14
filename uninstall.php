<?php
/**
 * Uninstall routine. Runs when the plugin is deleted from the WordPress admin.
 *
 * Removes plugin data: custom tables, options, scheduled events and the managed
 * storage directory. Never touches unrelated files or data.
 *
 * @package LESC
 */

// Only run in a genuine uninstall context.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Load constants and the autoloader from the main plugin file is unnecessary:
// uninstall runs standalone. Inline the minimal cleanup instead.

global $wpdb;

// 1. Drop custom tables.
$assets = $wpdb->prefix . 'lesc_assets';
$logs   = $wpdb->prefix . 'lesc_logs';
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$assets}" );
$wpdb->query( "DROP TABLE IF EXISTS {$logs}" );
// phpcs:enable

// 2. Delete options (including per-asset managed file lists).
delete_option( 'lesc_settings' );
delete_option( 'lesc_db_version' );
delete_option( 'lesc_scan_state' );
delete_option( 'lesc_mappings' );
delete_option( 'lesc_activated_at' );

// Per-asset file-list options use a known prefix.
// phpcs:disable WordPress.DB.DirectDatabaseQuery
$like = $wpdb->esc_like( 'lesc_asset_files_' ) . '%';
$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
// phpcs:enable
if ( is_array( $keys ) ) {
	foreach ( $keys as $key ) {
		delete_option( $key );
	}
}

// 3. Clear scheduled events.
wp_clear_scheduled_hook( 'lesc_refresh_event' );

// 4. Remove the managed storage directory (within uploads only).
$uploads = wp_get_upload_dir();
$dir     = trailingslashit( $uploads['basedir'] ) . 'local-external-script-cacher';
if ( is_dir( $dir ) ) {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $iterator as $file ) {
		if ( $file->isDir() ) {
			@rmdir( $file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rmdir_rmdir
		} else {
			wp_delete_file( $file->getPathname() );
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rmdir_rmdir
}
