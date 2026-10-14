<?php
/**
 * Activation routine.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin activation: creates the schema, seeds default settings and
 * prepares the managed storage directory. Designed to be safe and repeatable.
 */
final class Activator {

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		// Schema.
		Database::install();
		update_option( Database::VERSION_OPTION, LESC_DB_VERSION, false );

		// Seed default settings only if not present (preserve existing config).
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}

		// Prepare managed storage directory and its protections.
		$storage = new Asset_Storage( Plugin::instance() );
		$storage->ensure_directory();

		// Record activation time.
		if ( false === get_option( 'lesc_activated_at', false ) ) {
			add_option( 'lesc_activated_at', time(), '', false );
		}

		flush_rewrite_rules();
	}
}
