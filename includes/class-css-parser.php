<?php
/**
 * Lightweight CSS parser for asset discovery and font localization.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts font and asset references from CSS using targeted regular
 * expressions. This is deliberately a reference extractor, not a full CSS
 * tokenizer: it resolves url(), @import and @font-face references without
 * evaluating or executing anything.
 */
final class Css_Parser {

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
	 * Extract all url() references from a CSS string, resolved against a base.
	 *
	 * @param string $css      CSS source.
	 * @param string $base_url Base URL for relative resolution.
	 * @return array<int,array{url:string,raw:string}>
	 */
	public function extract_urls( $css, $base_url = '' ) {
		$out = array();
		if ( ! preg_match_all( '/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', (string) $css, $matches, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $matches as $m ) {
			$raw = trim( $m[2] );
			if ( '' === $raw || 0 === strpos( $raw, 'data:' ) ) {
				continue;
			}
			$out[] = array(
				'raw' => $raw,
				'url' => $this->resolve_url( $raw, $base_url ),
			);
		}
		return $out;
	}

	/**
	 * Extract @import references.
	 *
	 * @param string $css      CSS source.
	 * @param string $base_url Base URL.
	 * @return array<int,array{url:string,raw:string}>
	 */
	public function extract_imports( $css, $base_url = '' ) {
		$out = array();
		if ( ! preg_match_all( '/@import\s+(?:url\(\s*)?[\'"]?([^\'")\s;]+)[\'"]?\s*\)?[^;]*;/i', (string) $css, $matches, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $matches as $m ) {
			$raw = trim( $m[1] );
			if ( '' === $raw ) {
				continue;
			}
			$out[] = array(
				'raw' => $raw,
				'url' => $this->resolve_url( $raw, $base_url ),
			);
		}
		return $out;
	}

	/**
	 * Parse @font-face blocks into structured declarations.
	 *
	 * Each returned face preserves the properties required to rebuild an
	 * equivalent local @font-face rule (family, style, weight, display,
	 * unicode-range) and the list of src url() references.
	 *
	 * @param string $css      CSS source.
	 * @param string $base_url Base URL for relative src resolution.
	 * @return array<int,array<string,mixed>>
	 */
	public function parse_font_faces( $css, $base_url = '' ) {
		$faces = array();
		if ( ! preg_match_all( '/@font-face\s*\{([^}]*)\}/is', (string) $css, $blocks ) ) {
			return $faces;
		}

		foreach ( $blocks[1] as $block ) {
			$face = array(
				'family'        => $this->prop( $block, 'font-family' ),
				'style'         => $this->prop( $block, 'font-style' ),
				'weight'        => $this->prop( $block, 'font-weight' ),
				'display'       => $this->prop( $block, 'font-display' ),
				'unicode_range' => $this->prop( $block, 'unicode-range' ),
				'stretch'       => $this->prop( $block, 'font-stretch' ),
				'sources'       => array(),
				'raw'           => trim( $block ),
			);

			// Parse the src: declaration into individual url()/format() parts.
			if ( preg_match( '/src\s*:\s*([^;]+);?/i', $block, $src_match ) ) {
				$src = $src_match[1];
				if ( preg_match_all( '/url\(\s*([\'"]?)([^\'")]+)\1\s*\)(?:\s*format\(\s*[\'"]?([^\'")]+)[\'"]?\s*\))?/i', $src, $srcs, PREG_SET_ORDER ) ) {
					foreach ( $srcs as $s ) {
						$raw = trim( $s[2] );
						if ( '' === $raw || 0 === strpos( $raw, 'data:' ) ) {
							continue;
						}
						$face['sources'][] = array(
							'raw'    => $raw,
							'url'    => $this->resolve_url( $raw, $base_url ),
							'format' => isset( $s[3] ) ? strtolower( trim( $s[3] ) ) : '',
						);
					}
				}
			}

			$faces[] = $face;
		}

		return $faces;
	}

	/**
	 * Extract a single CSS property value from a declaration block.
	 *
	 * @param string $block Declaration block contents.
	 * @param string $name  Property name.
	 * @return string
	 */
	private function prop( $block, $name ) {
		if ( preg_match( '/' . preg_quote( $name, '/' ) . '\s*:\s*([^;]+);?/i', $block, $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	/**
	 * Resolve a (possibly relative/protocol-relative) URL against a base.
	 *
	 * @param string $url  Raw URL.
	 * @param string $base Base URL.
	 * @return string
	 */
	public function resolve_url( $url, $base ) {
		$url = trim( $url );

		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$scheme = ( $base && 0 === strpos( $base, 'http://' ) ) ? 'http:' : 'https:';
			return $scheme . $url;
		}
		if ( '' === $base ) {
			return $url;
		}

		$parts = wp_parse_url( $base );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $url;
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $url, '/' ) ) {
			return $origin . $this->normalize_path( $url );
		}

		$dir = isset( $parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $parts['path'] ) : '/';
		return $origin . $this->normalize_path( $dir . $url );
	}

	/**
	 * Collapse "." and ".." segments in a URL path.
	 *
	 * @param string $path Path (should begin with "/").
	 * @return string
	 */
	private function normalize_path( $path ) {
		$path     = '/' . ltrim( $path, '/' );
		$segments = explode( '/', $path );
		$out      = array();
		foreach ( $segments as $segment ) {
			if ( '.' === $segment || '' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $out );
				continue;
			}
			$out[] = $segment;
		}
		$normalized = '/' . implode( '/', $out );
		// Preserve a trailing slash if the original ended with one.
		if ( '/' !== substr( $path, -1 ) && '/' === substr( $normalized, -1 ) && '/' !== $normalized ) {
			$normalized = rtrim( $normalized, '/' );
		}
		return $normalized;
	}
}
