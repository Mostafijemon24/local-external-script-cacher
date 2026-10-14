<?php
/**
 * Managed local asset storage.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the managed storage directory under wp-content/uploads.
 *
 * All writes are atomic (temp file + rename), filenames are deterministic and
 * collision resistant, and deletes are constrained to within the managed
 * directory so the plugin can never remove unrelated files.
 */
final class Asset_Storage {

	/**
	 * Managed directory name under the uploads base dir.
	 *
	 * @var string
	 */
	const DIR_NAME = 'local-external-script-cacher';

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
	 * Absolute path to the managed directory (no trailing slash).
	 *
	 * @return string
	 */
	public function base_dir() {
		$uploads = wp_get_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . self::DIR_NAME;
	}

	/**
	 * Public base URL for the managed directory (no trailing slash).
	 *
	 * @return string
	 */
	public function base_url() {
		$uploads = wp_get_upload_dir();
		return trailingslashit( $uploads['baseurl'] ) . self::DIR_NAME;
	}

	/**
	 * Create the managed directory and its protections if missing.
	 *
	 * @return bool True when the directory exists and is writable.
	 */
	public function ensure_directory() {
		$dir = $this->base_dir();

		if ( ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return false;
			}
		}

		// Directory protections. We never rely on these as the sole security
		// boundary, but they reduce exposure on common hosts.
		$this->write_protection_files( $dir );

		return is_dir( $dir ) && wp_is_writable( $dir );
	}

	/**
	 * Write .htaccess and index.php protection files.
	 *
	 * @param string $dir Managed directory.
	 * @return void
	 */
	private function write_protection_files( $dir ) {
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			$this->atomic_put( $index, "<?php\n// Silence is golden.\n" );
		}

		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules  = "# Local External Script Cacher managed assets.\n";
			$rules .= "Options -Indexes\n";
			// Deny execution of PHP in this directory.
			$rules .= "<FilesMatch \"\\.(php|php5|php7|phtml|phar)$\">\n";
			$rules .= "\tRequire all denied\n";
			$rules .= "</FilesMatch>\n";
			$this->atomic_put( $htaccess, $rules );
		}
	}

	/**
	 * Build a deterministic, collision-resistant relative path for an asset.
	 *
	 * Layout: <type>/<2-char shard>/<hash>.<ext>
	 *
	 * @param string $type    Asset type (font, css, js, image...).
	 * @param string $content Raw file contents (for content hashing).
	 * @param string $ext     File extension (validated, lowercase).
	 * @return string Relative path within the managed directory.
	 */
	public function build_relative_path( $type, $content, $ext ) {
		$type = preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $type ) );
		$type = '' === $type ? 'misc' : $type;
		$ext  = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $ext ) );
		$ext  = '' === $ext ? 'bin' : $ext;

		$hash  = hash( 'sha256', $content );
		$shard = substr( $hash, 0, 2 );

		return $type . '/' . $shard . '/' . $hash . '.' . $ext;
	}

	/**
	 * Store contents atomically at a relative path. Deduplicates by hash: if a
	 * file with identical contents already exists it is reused.
	 *
	 * @param string $relative Relative path (from build_relative_path()).
	 * @param string $content  File contents.
	 * @return array|\WP_Error { path, url, size, hash } or WP_Error.
	 */
	public function store( $relative, $content ) {
		if ( ! $this->ensure_directory() ) {
			return new \WP_Error( 'lesc_storage_unwritable', __( 'The managed storage directory is not writable.', 'local-external-script-cacher' ) );
		}

		$abs = $this->resolve( $relative );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}

		$sub = dirname( $abs );
		if ( ! is_dir( $sub ) && ! wp_mkdir_p( $sub ) ) {
			return new \WP_Error( 'lesc_storage_mkdir', __( 'Could not create the asset sub-directory.', 'local-external-script-cacher' ) );
		}

		// Deduplicate: identical content already present.
		if ( file_exists( $abs ) && md5_file( $abs ) === md5( $content ) ) {
			return $this->result( $abs, $relative, $content );
		}

		if ( ! $this->atomic_put( $abs, $content ) ) {
			return new \WP_Error( 'lesc_storage_write', __( 'Could not write the asset file.', 'local-external-script-cacher' ) );
		}

		return $this->result( $abs, $relative, $content );
	}

	/**
	 * Build the success result array.
	 *
	 * @param string $abs      Absolute path.
	 * @param string $relative Relative path.
	 * @param string $content  Contents.
	 * @return array
	 */
	private function result( $abs, $relative, $content ) {
		return array(
			'path' => $abs,
			'url'  => $this->base_url() . '/' . $relative,
			'size' => strlen( $content ),
			'hash' => hash( 'sha256', $content ),
		);
	}

	/**
	 * Resolve a relative path to an absolute path, guarding against traversal.
	 *
	 * @param string $relative Relative path.
	 * @return string|\WP_Error Absolute path or error.
	 */
	public function resolve( $relative ) {
		$relative = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );

		// Reject traversal sequences outright.
		if ( '' === $relative || false !== strpos( $relative, '..' ) || false !== strpos( $relative, "\0" ) ) {
			return new \WP_Error( 'lesc_storage_path', __( 'Invalid asset path.', 'local-external-script-cacher' ) );
		}

		$base = $this->base_dir();
		$abs  = trailingslashit( $base ) . $relative;

		// Ensure the resolved path stays within the managed directory.
		if ( 0 !== strpos( wp_normalize_path( $abs ), trailingslashit( wp_normalize_path( $base ) ) ) ) {
			return new \WP_Error( 'lesc_storage_escape', __( 'Asset path escapes managed storage.', 'local-external-script-cacher' ) );
		}

		return $abs;
	}

	/**
	 * Delete a managed file, constrained to within the managed directory.
	 *
	 * @param string $abs Absolute path (must be inside base_dir()).
	 * @return bool
	 */
	public function delete( $abs ) {
		$abs  = wp_normalize_path( (string) $abs );
		$base = trailingslashit( wp_normalize_path( $this->base_dir() ) );

		if ( '' === $abs || 0 !== strpos( $abs, $base ) ) {
			// Never delete anything outside managed storage.
			return false;
		}

		if ( ! file_exists( $abs ) ) {
			return true;
		}

		return (bool) wp_delete_file_from_directory( $abs, $this->base_dir() );
	}

	/**
	 * Atomic write: write to a temp file then rename over the target.
	 *
	 * @param string $target  Absolute target path.
	 * @param string $content Contents.
	 * @return bool
	 */
	public function atomic_put( $target, $content ) {
		$dir = dirname( $target );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$tmp = wp_tempnam( basename( $target ), $dir );
		if ( ! $tmp ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- atomic temp write.
		$written = file_put_contents( $tmp, $content, LOCK_EX );
		if ( false === $written ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace.
		if ( ! @rename( $tmp, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return false;
		}

		@chmod( $target, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.chmod_chmod
		return true;
	}

	/**
	 * Total bytes used by managed storage.
	 *
	 * @return int
	 */
	public function usage_bytes() {
		$dir = $this->base_dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		$total = 0;
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $it as $file ) {
			if ( $file->isFile() ) {
				$total += (int) $file->getSize();
			}
		}
		return $total;
	}
}
