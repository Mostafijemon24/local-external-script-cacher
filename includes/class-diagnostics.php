<?php
/**
 * Environment and configuration diagnostics.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Produces a list of environment checks for the Diagnostics screen. Each check
 * has a status of passed, warning, failed or not_checked and an actionable
 * recommendation. No secrets or sensitive server details are exposed.
 */
final class Diagnostics {

	const PASSED      = 'passed';
	const WARNING     = 'warning';
	const FAILED      = 'failed';
	const NOT_CHECKED = 'not_checked';

	/**
	 * Container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Run all diagnostic checks.
	 *
	 * @return array<int,array{label:string,status:string,value:string,hint:string}>
	 */
	public function run() {
		global $wp_version;
		$checks = array();

		$checks[] = array(
			'label'  => __( 'WordPress version', 'local-external-script-cacher' ),
			'status' => version_compare( $wp_version, LESC_MIN_WP, '>=' ) ? self::PASSED : self::WARNING,
			'value'  => $wp_version,
			'hint'   => sprintf(
				/* translators: %s: minimum WordPress version. */
				__( 'Minimum tested: %s.', 'local-external-script-cacher' ),
				LESC_MIN_WP
			),
		);

		$checks[] = array(
			'label'  => __( 'PHP version', 'local-external-script-cacher' ),
			'status' => version_compare( PHP_VERSION, LESC_MIN_PHP, '>=' ) ? self::PASSED : self::FAILED,
			'value'  => PHP_VERSION,
			'hint'   => sprintf(
				/* translators: %s: minimum PHP version. */
				__( 'Minimum required: %s.', 'local-external-script-cacher' ),
				LESC_MIN_PHP
			),
		);

		$checks[] = array(
			'label'  => __( 'Plugin version', 'local-external-script-cacher' ),
			'status' => self::PASSED,
			'value'  => LESC_VERSION,
			'hint'   => '',
		);

		// Storage writability.
		$storage  = $this->plugin->storage();
		$writable = $storage->ensure_directory();
		$checks[] = array(
			'label'  => __( 'Managed storage writable', 'local-external-script-cacher' ),
			'status' => $writable ? self::PASSED : self::FAILED,
			'value'  => $writable ? __( 'Yes', 'local-external-script-cacher' ) : __( 'No', 'local-external-script-cacher' ),
			'hint'   => $writable ? '' : __( 'Make the uploads directory writable by the web server.', 'local-external-script-cacher' ),
		);

		// Disk free space (best effort).
		$free = @disk_free_space( wp_get_upload_dir()['basedir'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$checks[] = array(
			'label'  => __( 'Available disk space', 'local-external-script-cacher' ),
			'status' => false === $free ? self::NOT_CHECKED : ( $free > 50 * MB_IN_BYTES ? self::PASSED : self::WARNING ),
			'value'  => false === $free ? __( 'Unknown', 'local-external-script-cacher' ) : size_format( $free ),
			'hint'   => '',
		);

		// WP-Cron.
		$cron_disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$checks[]      = array(
			'label'  => __( 'WP-Cron', 'local-external-script-cacher' ),
			'status' => $cron_disabled ? self::WARNING : self::PASSED,
			'value'  => $cron_disabled ? __( 'Disabled', 'local-external-script-cacher' ) : __( 'Enabled', 'local-external-script-cacher' ),
			'hint'   => $cron_disabled ? __( 'Scheduled refresh requires WP-Cron or a server cron calling wp-cron.php.', 'local-external-script-cacher' ) : '',
		);

		// HTTP transport.
		$has_http = function_exists( 'curl_version' ) || ini_get( 'allow_url_fopen' );
		$checks[] = array(
			'label'  => __( 'Outbound HTTP transport', 'local-external-script-cacher' ),
			'status' => $has_http ? self::PASSED : self::FAILED,
			'value'  => function_exists( 'curl_version' ) ? 'cURL' : ( $has_http ? 'streams' : __( 'None', 'local-external-script-cacher' ) ),
			'hint'   => $has_http ? '' : __( 'No HTTP transport is available; downloading is not possible.', 'local-external-script-cacher' ),
		);

		// Required extensions.
		foreach ( array( 'mbstring' => false, 'intl' => true ) as $ext => $optional ) {
			$loaded   = extension_loaded( $ext );
			$checks[] = array(
				'label'  => sprintf(
					/* translators: %s: PHP extension name. */
					__( 'PHP extension: %s', 'local-external-script-cacher' ),
					$ext
				),
				'status' => $loaded ? self::PASSED : ( $optional ? self::WARNING : self::FAILED ),
				'value'  => $loaded ? __( 'Loaded', 'local-external-script-cacher' ) : __( 'Missing', 'local-external-script-cacher' ),
				'hint'   => $loaded ? '' : ( $optional
					? __( 'Optional. Improves internationalized domain handling.', 'local-external-script-cacher' )
					: __( 'Recommended for reliable string handling.', 'local-external-script-cacher' ) ),
			);
		}

		// Last errors.
		$scan = $this->plugin->scanner()->state();
		if ( in_array( $scan['status'], array( 'scan_failed', 'partial_results' ), true ) ) {
			$checks[] = array(
				'label'  => __( 'Last scan result', 'local-external-script-cacher' ),
				'status' => self::WARNING,
				'value'  => $scan['status'],
				'hint'   => __( 'Review the Activity Logs for scan limitations.', 'local-external-script-cacher' ),
			);
		}

		return $checks;
	}
}
