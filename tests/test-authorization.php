<?php
/**
 * Authorization / nonce tests for AJAX handlers.
 *
 * @package LESC
 */

use LESC\Plugin;
use LESC\Admin\Admin_Actions;

/**
 * @covers \LESC\Admin\Admin_Actions
 */
class Test_Authorization extends WP_Ajax_UnitTestCase {

	/**
	 * Register the AJAX handlers once.
	 */
	public function set_up() {
		parent::set_up();
		( new Admin_Actions( Plugin::instance() ) )->register();
	}

	/**
	 * A subscriber (no manage capability) is denied.
	 */
	public function test_scan_denied_for_subscriber() {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user );
		$_POST['nonce'] = wp_create_nonce( 'lesc_ajax' );

		$this->expectException( WPAjaxDieStopException::class );
		try {
			$this->_handleAjax( 'lesc_scan' );
		} catch ( WPAjaxDieStopException $e ) {
			$response = json_decode( $this->_last_response, true );
			$this->assertFalse( $response['success'] );
			throw $e;
		}
	}

	/**
	 * An administrator with a bad nonce is denied.
	 */
	public function test_scan_denied_with_bad_nonce() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$_POST['nonce'] = 'invalid';

		$this->expectException( WPAjaxDieStopException::class );
		try {
			$this->_handleAjax( 'lesc_scan' );
		} catch ( WPAjaxDieStopException $e ) {
			$response = json_decode( $this->_last_response, true );
			$this->assertFalse( $response['success'] );
			throw $e;
		}
	}
}
