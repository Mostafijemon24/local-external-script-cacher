<?php
/**
 * Reversible front-end reference rewriting.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Swaps localized asset references on the front-end. Two narrowly-scoped
 * mechanisms are used, both fully reversible:
 *
 *  1. The style_loader_src / script_loader_src filters, which cover assets
 *     registered through the WordPress enqueue APIs.
 *  2. An output-buffer pass that replaces ONLY the exact, known original URLs
 *     (e.g. theme-hardcoded <link> tags) with their local equivalents.
 *
 * The active mapping is stored as a single autoloaded option so the front-end
 * never queries the database.
 */
final class Reference_Rewriter {

	/**
	 * Autoloaded option holding active mappings (normalized URL => local URL).
	 *
	 * @var string
	 */
	const MAP_OPTION = 'lesc_mappings';

	/**
	 * Container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Resolved mapping cache.
	 *
	 * @var array<string,string>|null
	 */
	private $map = null;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register front-end hooks (only when mappings exist).
	 *
	 * @return void
	 */
	public function register() {
		if ( is_admin() ) {
			return;
		}
		$map = $this->mappings();
		if ( empty( $map ) ) {
			return;
		}

		add_filter( 'style_loader_src', array( $this, 'filter_src' ), 20 );
		add_filter( 'script_loader_src', array( $this, 'filter_src' ), 20 );
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 1 );
	}

	/**
	 * Get active mappings.
	 *
	 * @return array<string,string>
	 */
	public function mappings() {
		if ( null === $this->map ) {
			$stored    = get_option( self::MAP_OPTION, array() );
			$this->map = is_array( $stored ) ? $stored : array();
		}
		return $this->map;
	}

	/**
	 * Rebuild the mapping option from localized assets.
	 *
	 * The option is self-sufficient (keyed by normalized URL, storing both the
	 * original and local URL) so the front-end never needs a database query.
	 *
	 * @return void
	 */
	public function rebuild_mappings() {
		$map = array();
		foreach ( $this->plugin->repository()->localized_assets() as $asset ) {
			if ( empty( $asset->local_url ) ) {
				continue;
			}
			$map[ Asset_Repository::normalize_url( $asset->original_url ) ] = array(
				'o' => $asset->original_url,
				'l' => $asset->local_url,
			);
		}
		$this->map = $map;
		update_option( self::MAP_OPTION, $map, true );
	}

	/**
	 * Filter an enqueued style/script src, replacing mapped URLs.
	 *
	 * @param string $src Source URL.
	 * @return string
	 */
	public function filter_src( $src ) {
		$normalized = Asset_Repository::normalize_url( $src );
		$map        = $this->mappings();
		return isset( $map[ $normalized ]['l'] ) ? $map[ $normalized ]['l'] : $src;
	}

	/**
	 * Begin buffering the front-end response to rewrite hardcoded references.
	 *
	 * @return void
	 */
	public function start_buffer() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		ob_start( array( $this, 'rewrite_buffer' ) );
	}

	/**
	 * Rewrite exact known original URLs in the buffered HTML.
	 *
	 * Only exact, mapped URLs are replaced (raw and HTML-ampersand-encoded
	 * forms). No pattern matching or broad URL rewriting is performed.
	 *
	 * @param string $html Buffered HTML.
	 * @return string
	 */
	public function rewrite_buffer( $html ) {
		$map = $this->mappings();
		if ( empty( $map ) || '' === $html ) {
			return $html;
		}

		$search  = array();
		$replace = array();
		foreach ( $map as $entry ) {
			if ( empty( $entry['o'] ) || empty( $entry['l'] ) ) {
				continue;
			}
			$orig  = $entry['o'];
			$local = $entry['l'];

			// Raw form.
			$search[]  = $orig;
			$replace[] = $local;
			// HTML entity-encoded ampersands (common in printed <link> tags).
			$enc = str_replace( '&', '&#038;', $orig );
			if ( $enc !== $orig ) {
				$search[]  = $enc;
				$replace[] = $local;
			}
			$enc2 = str_replace( '&', '&amp;', $orig );
			if ( $enc2 !== $orig ) {
				$search[]  = $enc2;
				$replace[] = $local;
			}
		}

		if ( empty( $search ) ) {
			return $html;
		}
		return str_replace( $search, $replace, $html );
	}
}
