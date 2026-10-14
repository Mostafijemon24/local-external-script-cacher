<?php
/**
 * Google Fonts (and compatible) stylesheet localizer.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * First-class localization for font stylesheets. Fetches the stylesheet,
 * resolves every referenced font file, downloads approved files into managed
 * storage, and rebuilds an equivalent local stylesheet that preserves
 * font-family/style/weight/display/unicode-range declarations.
 *
 * Nothing is applied to the site until the reference rewriter picks up the
 * localized mapping; localization is fully reversible.
 */
final class Font_Localizer {

	/**
	 * Option prefix for per-asset managed file lists (for clean deletion).
	 *
	 * @var string
	 */
	const FILES_OPTION_PREFIX = 'lesc_asset_files_';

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
	 * Preview what localizing a font stylesheet would do, without writing.
	 *
	 * @param int $asset_id Asset ID (must be a font stylesheet).
	 * @return array|\WP_Error { faces:int, files:array, family_count:int } or error.
	 */
	public function preview( $asset_id ) {
		$asset = $this->plugin->repository()->get( $asset_id );
		if ( ! $asset ) {
			return new \WP_Error( 'lesc_asset_missing', __( 'Asset not found.', 'local-external-script-cacher' ) );
		}

		$css = $this->fetch_stylesheet( $asset->original_url );
		if ( is_wp_error( $css ) ) {
			return $css;
		}

		$faces    = $this->plugin->css_parser()->parse_font_faces( $css, $asset->original_url );
		$families = array();
		$files    = array();
		foreach ( $faces as $face ) {
			if ( '' !== $face['family'] ) {
				$families[ trim( $face['family'], "'\" " ) ] = true;
			}
			foreach ( $face['sources'] as $src ) {
				$files[ $src['url'] ] = $src['format'];
			}
		}

		return array(
			'faces'        => count( $faces ),
			'family_count' => count( $families ),
			'families'     => array_keys( $families ),
			'files'        => array_keys( $files ),
		);
	}

	/**
	 * Localize a font stylesheet asset.
	 *
	 * @param int $asset_id Asset ID.
	 * @return array|\WP_Error { local_url, files:int } or error.
	 */
	public function localize( $asset_id ) {
		$repo   = $this->plugin->repository();
		$logger = $this->plugin->logger();
		$asset  = $repo->get( $asset_id );

		if ( ! $asset ) {
			return new \WP_Error( 'lesc_asset_missing', __( 'Asset not found.', 'local-external-script-cacher' ) );
		}

		if ( ! $this->plugin->settings()->get_bool( 'font_localization' ) ) {
			return new \WP_Error( 'lesc_font_disabled', __( 'Font localization is disabled in settings.', 'local-external-script-cacher' ) );
		}

		$repo->update( $asset_id, array( 'status' => Asset_Repository::STATUS_LOCALIZING, 'last_attempt' => current_time( 'mysql' ) ) );

		$css = $this->fetch_stylesheet( $asset->original_url );
		if ( is_wp_error( $css ) ) {
			return $this->fail( $asset_id, $css );
		}

		$faces = $this->plugin->css_parser()->parse_font_faces( $css, $asset->original_url );
		if ( empty( $faces ) ) {
			return $this->fail( $asset_id, new \WP_Error( 'lesc_no_faces', __( 'No @font-face rules were found in the stylesheet.', 'local-external-script-cacher' ) ) );
		}

		$downloader   = $this->plugin->downloader();
		$storage      = $this->plugin->storage();
		$font_hosts   = $this->plugin->settings()->get_array( 'approved_font_hosts' );
		$allowed_fmt  = $this->plugin->settings()->get_array( 'font_formats' );
		$managed      = array();
		$url_to_local = array();

		foreach ( $faces as $face ) {
			foreach ( $face['sources'] as $src ) {
				$remote_url = $src['url'];
				if ( isset( $url_to_local[ $remote_url ] ) ) {
					continue; // Already downloaded this file.
				}

				$ext = $this->extension_for( $remote_url, $src['format'] );
				if ( ! empty( $allowed_fmt ) && ! in_array( $ext, $allowed_fmt, true ) ) {
					// Skip variants whose format is excluded by policy.
					continue;
				}

				$result = $downloader->fetch(
					$remote_url,
					$font_hosts,
					array( 'expected_mime' => array( 'font/', 'application/font', 'application/octet-stream', 'application/vnd.ms-fontobject' ) )
				);
				if ( is_wp_error( $result ) ) {
					return $this->fail( $asset_id, $result );
				}

				$relative = $storage->build_relative_path( 'font', $result['body'], $ext );
				$stored   = $storage->store( $relative, $result['body'] );
				if ( is_wp_error( $stored ) ) {
					return $this->fail( $asset_id, $stored );
				}

				$url_to_local[ $remote_url ] = $stored['url'];
				$managed[]                   = $relative;
			}
		}

		if ( empty( $url_to_local ) ) {
			return $this->fail( $asset_id, new \WP_Error( 'lesc_no_files', __( 'No eligible font files could be localized with the current format policy.', 'local-external-script-cacher' ) ) );
		}

		// Rebuild the stylesheet with local URLs.
		$local_css = $this->rewrite_css_sources( $faces, $url_to_local );
		$css_rel   = $storage->build_relative_path( 'font-css', $local_css . $asset->original_url, 'css' );
		$css_store = $storage->store( $css_rel, $local_css );
		if ( is_wp_error( $css_store ) ) {
			return $this->fail( $asset_id, $css_store );
		}
		$managed[] = $css_rel;

		// Persist managed file list for later cleanup.
		update_option( self::FILES_OPTION_PREFIX . $asset_id, $managed, false );

		$repo->update(
			$asset_id,
			array(
				'status'       => Asset_Repository::STATUS_LOCALIZED,
				'local_path'   => $css_store['path'],
				'local_url'    => $css_store['url'],
				'file_size'    => $css_store['size'],
				'last_checked' => current_time( 'mysql' ),
				'last_error'   => '',
			)
		);

		$this->plugin->rewriter()->rebuild_mappings();

		$logger->info(
			'localize.font',
			sprintf(
				/* translators: 1: font file count, 2: origin host. */
				__( 'Localized %1$d font file(s) from %2$s.', 'local-external-script-cacher' ),
				count( $url_to_local ),
				$asset->origin
			),
			$asset_id
		);

		return array(
			'local_url' => $css_store['url'],
			'files'     => count( $url_to_local ),
		);
	}

	/**
	 * Fetch and validate a font stylesheet.
	 *
	 * @param string $url Stylesheet URL.
	 * @return string|\WP_Error CSS body or error.
	 */
	private function fetch_stylesheet( $url ) {
		$hosts  = $this->plugin->settings()->get_array( 'approved_font_hosts' );
		$result = $this->plugin->downloader()->fetch(
			$url,
			$hosts,
			array( 'expected_mime' => array( 'text/css', 'text/plain' ), 'accept' => 'text/css,*/*;q=0.1' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result['body'];
	}

	/**
	 * Rebuild CSS @font-face rules with local src URLs, preserving metadata.
	 *
	 * @param array<int,array<string,mixed>> $faces        Parsed faces.
	 * @param array<string,string>           $url_to_local Remote->local URL map.
	 * @return string Rebuilt CSS.
	 */
	private function rewrite_css_sources( array $faces, array $url_to_local ) {
		$out  = "/* Localized by Local External Script Cacher. */\n";
		foreach ( $faces as $face ) {
			$srcs = array();
			foreach ( $face['sources'] as $src ) {
				if ( ! isset( $url_to_local[ $src['url'] ] ) ) {
					continue;
				}
				$local  = $url_to_local[ $src['url'] ];
				$format = '' !== $src['format'] ? " format('" . $this->esc_css( $src['format'] ) . "')" : '';
				$srcs[] = "url('" . $this->esc_css( $local ) . "')" . $format;
			}
			if ( empty( $srcs ) ) {
				continue;
			}

			$out .= "@font-face {\n";
			if ( '' !== $face['family'] ) {
				$out .= '  font-family: ' . $this->esc_css_value( $face['family'] ) . ";\n";
			}
			if ( '' !== $face['style'] ) {
				$out .= '  font-style: ' . $this->esc_css_value( $face['style'] ) . ";\n";
			}
			if ( '' !== $face['weight'] ) {
				$out .= '  font-weight: ' . $this->esc_css_value( $face['weight'] ) . ";\n";
			}
			if ( '' !== $face['stretch'] ) {
				$out .= '  font-stretch: ' . $this->esc_css_value( $face['stretch'] ) . ";\n";
			}
			// Preserve font-display; default to swap only when absent.
			$display = '' !== $face['display'] ? $face['display'] : 'swap';
			$out    .= '  font-display: ' . $this->esc_css_value( $display ) . ";\n";
			$out    .= '  src: ' . implode( ",\n       ", $srcs ) . ";\n";
			if ( '' !== $face['unicode_range'] ) {
				$out .= '  unicode-range: ' . $this->esc_css_value( $face['unicode_range'] ) . ";\n";
			}
			$out .= "}\n";
		}
		return $out;
	}

	/**
	 * Determine the file extension for a font URL/format.
	 *
	 * @param string $url    Font file URL.
	 * @param string $format CSS format() hint.
	 * @return string
	 */
	private function extension_for( $url, $format ) {
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( preg_match( '/\.(woff2|woff|ttf|otf|eot)$/', $path, $m ) ) {
			return $m[1];
		}
		$map = array(
			'woff2'               => 'woff2',
			'woff'                => 'woff',
			'truetype'            => 'ttf',
			'opentype'            => 'otf',
			'embedded-opentype'   => 'eot',
		);
		$format = strtolower( $format );
		return isset( $map[ $format ] ) ? $map[ $format ] : 'woff2';
	}

	/**
	 * Mark the asset failed, cleaning up and recording a sanitized error.
	 *
	 * @param int       $asset_id Asset ID.
	 * @param \WP_Error $error    Error.
	 * @return \WP_Error The same error (for convenient return).
	 */
	private function fail( $asset_id, $error ) {
		$this->plugin->repository()->update(
			$asset_id,
			array(
				'status'     => Asset_Repository::STATUS_FAILED,
				'last_error' => substr( $error->get_error_message(), 0, 500 ),
			)
		);
		$this->plugin->logger()->error( 'localize.failed', $error->get_error_message(), $asset_id );
		return $error;
	}

	/**
	 * Escape a value for a CSS url()/format() string literal.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function esc_css( $value ) {
		return str_replace( array( '\\', "'", '"', "\n", "\r", '(', ')' ), '', (string) $value );
	}

	/**
	 * Escape a CSS declaration value (strip braces/semicolons).
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function esc_css_value( $value ) {
		return trim( str_replace( array( '{', '}', ';', "\n", "\r" ), '', (string) $value ) );
	}
}
