<?php
/**
 * Plugin Name:       Local External Script Cacher
 * Plugin URI:        https://github.com/Mostafijemon24/local-external-script-cacher
 * Description:       GDPR-friendly font & script localizer. Discover external fonts and selected static assets, safely localize supported resources, serve local copies, and keep a reversible audit trail. Reduces third-party requests as a technical privacy-risk measure; it does not provide a legal compliance guarantee.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Mostafijemon
 * Author URI:        https://github.com/Mostafijemon24
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       local-external-script-cacher
 * Domain Path:       /languages
 *
 * @package LESC
 */

namespace LESC;

// Prevent direct access.
defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Plugin constants.
// ---------------------------------------------------------------------------
define( 'LESC_VERSION', '0.1.0' );
define( 'LESC_DB_VERSION', '1' );
define( 'LESC_PLUGIN_FILE', __FILE__ );
define( 'LESC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LESC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LESC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'LESC_SLUG', 'local-external-script-cacher' );
define( 'LESC_MIN_PHP', '7.4' );
define( 'LESC_MIN_WP', '6.2' );

// ---------------------------------------------------------------------------
// PSR-4-style autoloader for the LESC namespace.
//
// LESC\Url_Validator        -> includes/class-url-validator.php
// LESC\Admin\Admin_Pages    -> admin/class-admin-pages.php
// ---------------------------------------------------------------------------
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'LESC\\' ) ) {
			return;
		}

		$relative = substr( $class, strlen( 'LESC\\' ) );
		$parts    = explode( '\\', $relative );
		$class_nm = array_pop( $parts );

		// Namespace sub-segment -> directory. Default to includes/.
		$sub = strtolower( implode( '/', $parts ) );
		$dir = '' === $sub ? 'includes' : $sub;

		$file = 'class-' . str_replace( '_', '-', strtolower( $class_nm ) ) . '.php';
		$path = LESC_PLUGIN_DIR . $dir . '/' . $file;

		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

/**
 * Minimum-environment guard. Shows an admin notice instead of fataling on
 * unsupported PHP versions.
 *
 * @return bool True when the environment is supported.
 */
function lesc_environment_supported() {
	if ( version_compare( PHP_VERSION, LESC_MIN_PHP, '<' ) ) {
		add_action(
			'admin_notices',
			static function () {
				printf(
					'<div class="notice notice-error"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: 1: required PHP version, 2: current PHP version. */
							__( 'Local External Script Cacher requires PHP %1$s or higher. You are running PHP %2$s.', 'local-external-script-cacher' ),
							LESC_MIN_PHP,
							PHP_VERSION
						)
					)
				);
			}
		);
		return false;
	}
	return true;
}

// ---------------------------------------------------------------------------
// Activation / deactivation / uninstall hooks.
// ---------------------------------------------------------------------------
register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Deactivator::class, 'deactivate' ) );

/**
 * Boot the plugin once all plugins are loaded.
 */
function lesc_bootstrap() {
	if ( ! lesc_environment_supported() ) {
		return;
	}
	Plugin::instance()->run();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\lesc_bootstrap' );
