<?php
/**
 * Settings sanitization and exclusion-rule tests.
 *
 * @package LESC
 */

use LESC\Settings;
use LESC\Plugin;

/**
 * @covers \LESC\Settings
 */
class Test_Settings extends WP_UnitTestCase {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->settings = new Settings( Plugin::instance() );
	}

	/**
	 * Enumerated values fall back to the default when invalid.
	 */
	public function test_enum_fallback() {
		$clean = $this->settings->sanitize( array( 'script_policy' => 'wide_open' ) );
		$this->assertSame( 'detect_only', $clean['script_policy'] );
	}

	/**
	 * Integer ranges are clamped.
	 */
	public function test_int_clamping() {
		$clean = $this->settings->sanitize( array( 'request_timeout' => 9999 ) );
		$this->assertSame( 60, $clean['request_timeout'] );
		$clean = $this->settings->sanitize( array( 'request_timeout' => -5 ) );
		$this->assertSame( 3, $clean['request_timeout'] );
	}

	/**
	 * Invalid hostnames are dropped from host lists.
	 */
	public function test_host_list_sanitization() {
		$clean = $this->settings->sanitize( array( 'approved_font_hosts' => array( 'fonts.googleapis.com', 'not a host!', 'EXAMPLE.com' ) ) );
		$this->assertContains( 'fonts.googleapis.com', $clean['approved_font_hosts'] );
		$this->assertContains( 'example.com', $clean['approved_font_hosts'] );
		$this->assertNotContains( 'not a host!', $clean['approved_font_hosts'] );
	}

	/**
	 * Exclusion by origin and by wildcard pattern works.
	 */
	public function test_is_excluded() {
		$this->settings->update(
			array(
				'excluded_origins' => array( 'bad.example' ),
				'excluded_urls'    => array( 'https://cdn.test/dynamic/*' ),
			)
		);
		$this->assertTrue( $this->settings->is_excluded( 'https://bad.example/a.css' ) );
		$this->assertTrue( $this->settings->is_excluded( 'https://cdn.test/dynamic/app.js' ) );
		$this->assertFalse( $this->settings->is_excluded( 'https://cdn.test/static/app.js' ) );
	}
}
