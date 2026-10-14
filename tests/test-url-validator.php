<?php
/**
 * URL validator / SSRF tests.
 *
 * @package LESC
 */

use LESC\Url_Validator;

/**
 * @covers \LESC\Url_Validator
 */
class Test_Url_Validator extends WP_UnitTestCase {

	/**
	 * Public addresses are classified as public.
	 */
	public function test_public_ips_allowed() {
		foreach ( array( '8.8.8.8', '1.1.1.1', '93.184.216.34' ) as $ip ) {
			$this->assertTrue( Url_Validator::is_public_ip( $ip ), $ip );
		}
	}

	/**
	 * Private, reserved, loopback, link-local and metadata addresses are blocked.
	 */
	public function test_private_ips_blocked() {
		$blocked = array( '127.0.0.1', '10.0.0.1', '192.168.0.1', '172.16.0.1', '169.254.169.254', '::1', 'fc00::1', 'fe80::1', '::ffff:127.0.0.1' );
		foreach ( $blocked as $ip ) {
			$this->assertFalse( Url_Validator::is_public_ip( $ip ), $ip );
		}
	}

	/**
	 * Non-HTTP(S) schemes are rejected.
	 */
	public function test_rejects_bad_scheme() {
		$v = new Url_Validator();
		$this->assertWPError( $v->validate( 'ftp://example.com/x' ) );
		$this->assertWPError( $v->validate( 'file:///etc/passwd' ) );
		$this->assertWPError( $v->validate( 'gopher://example.com' ) );
	}

	/**
	 * Embedded credentials are rejected.
	 */
	public function test_rejects_credentials() {
		$v = new Url_Validator();
		$this->assertWPError( $v->validate( 'https://user:pass@example.com/x' ) );
	}

	/**
	 * Non-allowed ports are rejected.
	 */
	public function test_rejects_bad_port() {
		$v = new Url_Validator();
		$this->assertWPError( $v->validate( 'https://example.com:22/x' ) );
	}

	/**
	 * A host not on an explicit allowlist is rejected.
	 */
	public function test_allowlist_exact_match() {
		$v = new Url_Validator();
		// Substring of an allowed host must NOT pass.
		$result = $v->validate( 'https://evilfonts.googleapis.com.attacker.test/x', array( 'fonts.googleapis.com' ) );
		$this->assertWPError( $result );
	}
}
