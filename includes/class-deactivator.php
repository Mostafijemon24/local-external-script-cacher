<?php
/**
 * Deactivation routine.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on deactivation. Deactivation is intentionally conservative: it clears
 * the plugin's scheduled events but never destroys user data or localized
 * assets. Full data removal is handled by uninstall.php.
 */
final class Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Clear plugin-owned scheduled events.
		Refresh_Scheduler::unschedule();

		flush_rewrite_rules();
	}
}
