<?php
/**
 * External asset discovery scanner.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Discovers external references by fetching the site's own rendered front-end
 * HTML and extracting stylesheet, script, font and selected asset references.
 *
 * Important honesty constraints, surfaced in the UI:
 *  - The scanner does NOT execute the site's JavaScript, so assets injected at
 *    runtime by scripts are not discoverable here.
 *  - Only a bounded set of the site's own pages is fetched.
 */
final class Asset_Scanner {

	/**
	 * Option storing the last scan state.
	 *
	 * @var string
	 */
	const STATE_OPTION = 'lesc_scan_state';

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
	 * Current scan state.
	 *
	 * @return array<string,mixed>
	 */
	public function state() {
		$default = array(
			'status'      => 'not_scanned',
			'started'     => 0,
			'finished'    => 0,
			'duration'    => 0,
			'scope'       => '',
			'scanned'     => 0,
			'discovered'  => 0,
			'limitations' => array(),
		);
		$state = get_option( self::STATE_OPTION, array() );
		return wp_parse_args( is_array( $state ) ? $state : array(), $default );
	}

	/**
	 * Run a scan over the configured scope.
	 *
	 * @param string $scope Scope: home|front|list (falls back to setting).
	 * @return array<string,mixed> Scan result summary.
	 */
	public function scan( $scope = '' ) {
		if ( ! $this->plugin->settings()->get_bool( 'scanning_enabled' ) ) {
			return array(
				'status'  => 'scan_failed',
				'message' => __( 'Scanning is disabled in settings.', 'local-external-script-cacher' ),
			);
		}

		$scope  = $scope ? $scope : $this->plugin->settings()->get( 'default_scan_scope' );
		$scope  = in_array( $scope, array( 'home', 'front', 'list' ), true ) ? $scope : 'home';
		$start  = microtime( true );
		$logger = $this->plugin->logger();

		$this->save_state( array(
			'status'  => 'scanning',
			'started' => time(),
			'scope'   => $scope,
		) );

		$targets     = $this->build_targets( $scope );
		$discovered  = 0;
		$scanned     = 0;
		$limitations = array(
			__( 'JavaScript is not executed; runtime-injected assets are not discovered.', 'local-external-script-cacher' ),
		);
		$partial = false;

		$site_host = Url_Validator::normalize_host( home_url() );

		foreach ( $targets as $target ) {
			$html = $this->fetch_own_page( $target );
			if ( is_wp_error( $html ) ) {
				$partial       = true;
				$limitations[] = sprintf(
					/* translators: %s: page URL. */
					__( 'Could not fetch %s.', 'local-external-script-cacher' ),
					esc_url_raw( $target )
				);
				continue;
			}
			++$scanned;
			$discovered += $this->extract_from_html( $html, $target, $site_host );
		}

		$duration = round( microtime( true ) - $start, 2 );
		$status   = 'scan_completed';
		if ( 0 === $scanned ) {
			$status = 'scan_failed';
		} elseif ( $partial ) {
			$status = 'partial_results';
		}

		$state = array(
			'status'      => $status,
			'started'     => $this->state()['started'],
			'finished'    => time(),
			'duration'    => $duration,
			'scope'       => $scope,
			'scanned'     => $scanned,
			'discovered'  => $discovered,
			'limitations' => array_values( array_unique( $limitations ) ),
		);
		$this->save_state( $state );

		$logger->info(
			'scan.completed',
			sprintf(
				/* translators: 1: discovered count, 2: pages scanned. */
				__( 'Scan finished: %1$d references across %2$d page(s).', 'local-external-script-cacher' ),
				$discovered,
				$scanned
			)
		);

		return $state;
	}

	/**
	 * Build the list of own-site URLs to scan for the given scope.
	 *
	 * @param string $scope Scope.
	 * @return string[]
	 */
	private function build_targets( $scope ) {
		$max     = $this->plugin->settings()->get_int( 'scan_max_urls' );
		$targets = array( home_url( '/' ) );

		if ( 'home' === $scope ) {
			return array_slice( array_unique( $targets ), 0, $max );
		}

		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			$targets[] = get_permalink( $front );
		}

		if ( 'list' === $scope ) {
			$posts = get_posts(
				array(
					'numberposts'      => min( 10, $max ),
					'post_status'      => 'publish',
					'post_type'        => array( 'post', 'page' ),
					'suppress_filters' => true,
				)
			);
			foreach ( $posts as $post ) {
				$targets[] = get_permalink( $post );
			}
		}

		$targets = array_values( array_unique( array_filter( $targets ) ) );
		return array_slice( $targets, 0, $max );
	}

	/**
	 * Fetch the site's own page HTML.
	 *
	 * The SSRF validator intentionally blocks private addresses, which a site's
	 * own host may legitimately use (local/staging). Scanning is limited to the
	 * site's own origin, so we use the standard HTTP API here rather than the
	 * SSRF-restricted downloader used for third-party assets.
	 *
	 * @param string $url Own-site URL.
	 * @return string|\WP_Error HTML body or error.
	 */
	private function fetch_own_page( $url ) {
		// Only ever fetch our own host.
		$own  = Url_Validator::normalize_host( home_url() );
		$host = Url_Validator::normalize_host( $url );
		if ( $host !== $own ) {
			return new \WP_Error( 'lesc_scan_offsite', __( 'Refusing to scan an off-site URL.', 'local-external-script-cacher' ) );
		}

		$response = wp_remote_get(
			add_query_arg( 'lesc_scan', '1', $url ),
			array(
				'timeout'     => $this->plugin->settings()->get_int( 'request_timeout' ),
				'redirection' => 2,
				'sslverify'   => true,
				'headers'     => array( 'Accept' => 'text/html' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'lesc_scan_status', __( 'Non-200 response while scanning.', 'local-external-script-cacher' ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Extract external references from an HTML document and store them.
	 *
	 * @param string $html      HTML source.
	 * @param string $page_url  URL of the scanned page.
	 * @param string $site_host Site host (to decide external vs internal).
	 * @return int Number of external references discovered on this page.
	 */
	private function extract_from_html( $html, $page_url, $site_host ) {
		$repo  = $this->plugin->repository();
		$found = array();

		// <link ... href="...">  (stylesheets, preloads).
		if ( preg_match_all( '/<link\b[^>]*>/i', $html, $links ) ) {
			foreach ( $links[0] as $tag ) {
				$href = $this->attr( $tag, 'href' );
				if ( '' === $href ) {
					continue;
				}
				$rel = strtolower( $this->attr( $tag, 'rel' ) );
				$as  = strtolower( $this->attr( $tag, 'as' ) );
				if ( false !== strpos( $rel, 'stylesheet' ) || 'style' === $as || 'font' === $as || false !== strpos( $rel, 'preload' ) ) {
					$found[] = array( 'url' => $href, 'source' => 'html_link' );
				}
			}
		}

		// <script src="...">.
		if ( preg_match_all( '/<script\b[^>]*\bsrc\s*=\s*([\'"])(.*?)\1[^>]*>/i', $html, $scripts, PREG_SET_ORDER ) ) {
			foreach ( $scripts as $s ) {
				$found[] = array( 'url' => $s[2], 'source' => 'html_script' );
			}
		}

		// Inline <style> blocks: @import, @font-face src, url().
		if ( preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $html, $styles ) ) {
			$parser = $this->plugin->css_parser();
			foreach ( $styles[1] as $css ) {
				foreach ( $parser->extract_imports( $css, $page_url ) as $imp ) {
					$found[] = array( 'url' => $imp['url'], 'source' => 'inline_import' );
				}
				foreach ( $parser->parse_font_faces( $css, $page_url ) as $face ) {
					foreach ( $face['sources'] as $src ) {
						$found[] = array( 'url' => $src['url'], 'source' => 'inline_font_face' );
					}
				}
			}
		}

		$count = 0;
		$seen  = array();
		foreach ( $found as $item ) {
			$url = $this->absolutize( $item['url'], $page_url );
			if ( '' === $url ) {
				continue;
			}
			$host = Url_Validator::normalize_host( $url );
			if ( '' === $host || $host === $site_host ) {
				continue; // Internal or invalid — not an external reference.
			}
			$key = Asset_Repository::normalize_url( $url );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$repo->upsert(
				array(
					'original_url'     => $url,
					'asset_type'       => $this->classify( $url, $host ),
					'source'           => $item['source'],
					'referencing_page' => $page_url,
				)
			);
			++$count;
		}

		return $count;
	}

	/**
	 * Classify an asset by URL and host.
	 *
	 * @param string $url  Absolute URL.
	 * @param string $host Normalized host.
	 * @return string Asset type constant.
	 */
	private function classify( $url, $host ) {
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );

		if ( 'fonts.googleapis.com' === $host || 'fonts.gstatic.com' === $host ) {
			return ( false !== strpos( $path, '.css' ) || false === strpos( $path, '.' ) )
				? Asset_Repository::TYPE_FONT_CSS
				: Asset_Repository::TYPE_FONT;
		}
		if ( preg_match( '/\.(woff2?|ttf|otf|eot)$/', $path ) ) {
			return Asset_Repository::TYPE_FONT;
		}
		if ( preg_match( '/\.css$/', $path ) ) {
			return Asset_Repository::TYPE_CSS;
		}
		if ( preg_match( '/\.js$/', $path ) ) {
			return Asset_Repository::TYPE_JS;
		}
		if ( preg_match( '/\.(png|jpe?g|gif|webp|svg|avif)$/', $path ) ) {
			return Asset_Repository::TYPE_IMAGE;
		}
		return Asset_Repository::TYPE_UNKNOWN;
	}

	/**
	 * Resolve a reference to an absolute URL against the page URL.
	 *
	 * @param string $url  Reference.
	 * @param string $base Page URL.
	 * @return string
	 */
	private function absolutize( $url, $base ) {
		$url = trim( html_entity_decode( $url ) );
		if ( '' === $url || 0 === strpos( $url, 'data:' ) || 0 === strpos( $url, '#' ) ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}
		return $this->plugin->css_parser()->resolve_url( $url, $base );
	}

	/**
	 * Read an attribute value from a single HTML tag string.
	 *
	 * @param string $tag  Tag string.
	 * @param string $name Attribute name.
	 * @return string
	 */
	private function attr( $tag, $name ) {
		if ( preg_match( '/\b' . preg_quote( $name, '/' ) . '\s*=\s*([\'"])(.*?)\1/i', $tag, $m ) ) {
			return trim( $m[2] );
		}
		return '';
	}

	/**
	 * Persist scan state.
	 *
	 * @param array<string,mixed> $state Partial state to merge.
	 * @return void
	 */
	private function save_state( array $state ) {
		update_option( self::STATE_OPTION, wp_parse_args( $state, $this->state() ), false );
	}
}
