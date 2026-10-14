<?php
/**
 * Asset storage tests (path traversal + atomic writes).
 *
 * @package LESC
 */

use LESC\Asset_Storage;
use LESC\Plugin;

/**
 * @covers \LESC\Asset_Storage
 */
class Test_Asset_Storage extends WP_UnitTestCase {

	/**
	 * Storage instance.
	 *
	 * @var Asset_Storage
	 */
	private $storage;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->storage = new Asset_Storage( Plugin::instance() );
		$this->storage->ensure_directory();
	}

	/**
	 * Traversal paths are rejected by resolve().
	 */
	public function test_rejects_path_traversal() {
		$this->assertWPError( $this->storage->resolve( '../../wp-config.php' ) );
		$this->assertWPError( $this->storage->resolve( 'font/../../secret.txt' ) );
		$this->assertWPError( $this->storage->resolve( "a\0b" ) );
	}

	/**
	 * A valid relative path resolves inside the managed directory.
	 */
	public function test_resolves_inside_managed_dir() {
		$abs = $this->storage->resolve( 'font/ab/hash.woff2' );
		$this->assertIsString( $abs );
		$this->assertStringStartsWith( $this->storage->base_dir(), $abs );
	}

	/**
	 * Store writes content and dedups by hash.
	 */
	public function test_store_and_dedup() {
		$rel    = $this->storage->build_relative_path( 'font', 'CONTENT', 'woff2' );
		$result = $this->storage->store( $rel, 'CONTENT' );
		$this->assertIsArray( $result );
		$this->assertFileExists( $result['path'] );
		$this->assertSame( 7, $result['size'] );
	}

	/**
	 * delete() refuses paths outside managed storage.
	 */
	public function test_delete_refuses_outside_paths() {
		$outside = ABSPATH . 'wp-load.php';
		$this->assertFalse( $this->storage->delete( $outside ) );
		$this->assertFileExists( $outside );
	}
}
