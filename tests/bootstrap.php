<?php
/**
 * PHPUnit bootstrap for the WordPress test environment.
 *
 * Expects the WordPress test library. Point WP_TESTS_DIR at your checkout, or
 * use wp-env / the install-wp-tests.sh script referenced in docs/TESTING.md.
 *
 * @package LESC
 */

$tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $tests_dir ) {
	$tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find the WordPress test library at {$tests_dir}.\n" );
	fwrite( STDERR, "See docs/TESTING.md for setup instructions.\n" );
	exit( 1 );
}

require_once $tests_dir . '/includes/functions.php';

/**
 * Load the plugin before the test suite runs.
 */
tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/local-external-script-cacher.php';
	}
);

require $tests_dir . '/includes/bootstrap.php';
