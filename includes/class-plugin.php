<?php
/**
 * Core plugin orchestrator / lightweight service container.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Main Plugin class.
 *
 * Wires together the service objects and registers WordPress hooks. Services
 * are lazily instantiated and cached so modules can depend on one another
 * without a heavyweight DI framework.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Resolved service cache.
	 *
	 * @var array<string,object>
	 */
	private $services = array();

	/**
	 * Whether run() has already executed.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Get the shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor (singleton).
	 */
	private function __construct() {}

	/**
	 * Resolve a service by key, instantiating it on first use.
	 *
	 * @param string $key Service key.
	 * @return object|null
	 */
	public function get( $key ) {
		if ( isset( $this->services[ $key ] ) ) {
			return $this->services[ $key ];
		}

		$map = array(
			'settings'     => Settings::class,
			'database'     => Database::class,
			'logger'       => Activity_Log::class,
			'repository'   => Asset_Repository::class,
			'validator'    => Url_Validator::class,
			'storage'      => Asset_Storage::class,
			'css_parser'   => Css_Parser::class,
			'script_policy' => Script_Policy::class,
			'diagnostics'  => Diagnostics::class,
		);

		if ( ! isset( $map[ $key ] ) ) {
			return null;
		}

		$class                    = $map[ $key ];
		$this->services[ $key ]   = new $class( $this );
		return $this->services[ $key ];
	}

	/**
	 * Convenience accessors.
	 */
	public function settings() {
		return $this->get( 'settings' );
	}

	public function logger() {
		return $this->get( 'logger' );
	}

	public function repository() {
		return $this->get( 'repository' );
	}

	public function validator() {
		return $this->get( 'validator' );
	}

	public function storage() {
		return $this->get( 'storage' );
	}

	public function css_parser() {
		return $this->get( 'css_parser' );
	}

	/**
	 * Build a configured remote downloader (not cached: cheap, stateless).
	 *
	 * @return Remote_Downloader
	 */
	public function downloader() {
		return new Remote_Downloader( $this->validator(), $this->settings() );
	}

	/**
	 * Build the font localizer.
	 *
	 * @return Font_Localizer
	 */
	public function font_localizer() {
		return new Font_Localizer( $this );
	}

	/**
	 * Build the reference rewriter.
	 *
	 * @return Reference_Rewriter
	 */
	public function rewriter() {
		return new Reference_Rewriter( $this );
	}

	/**
	 * Build the rollback manager.
	 *
	 * @return Rollback_Manager
	 */
	public function rollback() {
		return new Rollback_Manager( $this );
	}

	/**
	 * Build the scanner.
	 *
	 * @return Asset_Scanner
	 */
	public function scanner() {
		return new Asset_Scanner( $this );
	}

	/**
	 * Register all runtime hooks. Idempotent.
	 *
	 * @return void
	 */
	public function run() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Settings registration (admin + REST contexts).
		add_action( 'admin_init', array( $this->settings(), 'register' ) );

		// Front-end reference rewriting (reversible, policy-gated).
		$this->rewriter()->register();

		// Scheduled refresh.
		( new Refresh_Scheduler( $this ) )->register();

		// Admin UI.
		if ( is_admin() ) {
			( new Admin\Admin( $this ) )->register();
		}
	}

	/**
	 * Load the plugin text domain.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'local-external-script-cacher',
			false,
			dirname( LESC_PLUGIN_BASENAME ) . '/languages'
		);
	}
}
