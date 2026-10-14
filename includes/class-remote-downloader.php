<?php
/**
 * Safe remote asset downloader.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches remote resources with SSRF-aware safeguards: every URL (including
 * every redirect hop) is validated through Url_Validator, timeouts and size
 * limits are enforced, and the response MIME/status are checked. Redirects are
 * followed manually so each hop can be re-validated rather than trusting the
 * HTTP transport to stay on a public host.
 */
final class Remote_Downloader {

	/**
	 * Maximum number of redirects to follow.
	 *
	 * @var int
	 */
	const MAX_REDIRECTS = 3;

	/**
	 * URL validator.
	 *
	 * @var Url_Validator
	 */
	private $validator;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Url_Validator $validator Validator.
	 * @param Settings      $settings  Settings.
	 */
	public function __construct( Url_Validator $validator, Settings $settings ) {
		$this->validator = $validator;
		$this->settings  = $settings;
	}

	/**
	 * Fetch a URL. Returns the body and metadata, or a WP_Error.
	 *
	 * @param string   $url           URL to fetch.
	 * @param string[] $allowed_hosts Optional host allowlist.
	 * @param array    $args          Optional overrides: max_bytes, timeout,
	 *                                expected_mime (string|array|''), accept.
	 * @return array|\WP_Error { body, mime, status, final_url, size } or error.
	 */
	public function fetch( $url, array $allowed_hosts = array(), array $args = array() ) {
		$max_bytes = isset( $args['max_bytes'] ) ? (int) $args['max_bytes'] : $this->settings->get_int( 'max_asset_bytes' );
		$timeout   = isset( $args['timeout'] ) ? (int) $args['timeout'] : $this->settings->get_int( 'request_timeout' );
		$accept    = isset( $args['accept'] ) ? (string) $args['accept'] : '*/*';

		$current   = $url;
		$redirects = 0;

		while ( true ) {
			$valid = $this->validator->validate( $current, $allowed_hosts );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$response = wp_safe_remote_get(
				$current,
				array(
					'timeout'             => max( 3, min( 60, $timeout ) ),
					'redirection'         => 0, // We follow manually to re-validate each hop.
					'limit_response_size' => $max_bytes + 1024,
					'headers'             => array(
						'Accept'     => $accept,
						// A realistic UA so font CDNs return the expected CSS.
						'User-Agent' => $this->user_agent(),
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			// Handle redirects manually.
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				if ( $redirects >= self::MAX_REDIRECTS ) {
					return new \WP_Error( 'lesc_too_many_redirects', __( 'Too many redirects.', 'local-external-script-cacher' ) );
				}
				$location = wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location ) {
					return new \WP_Error( 'lesc_redirect_no_location', __( 'Redirect without a location header.', 'local-external-script-cacher' ) );
				}
				// Resolve relative redirects against the current URL.
				$current = $this->resolve_redirect( $current, $location );
				++$redirects;
				continue;
			}

			if ( 200 !== $status ) {
				return new \WP_Error(
					'lesc_http_status',
					sprintf(
						/* translators: %d: HTTP status code. */
						__( 'Unexpected HTTP status %d.', 'local-external-script-cacher' ),
						$status
					),
					array( 'status' => $status )
				);
			}

			$body = (string) wp_remote_retrieve_body( $response );
			$size = strlen( $body );

			if ( $size > $max_bytes ) {
				return new \WP_Error(
					'lesc_too_large',
					sprintf(
						/* translators: %s: formatted size limit. */
						__( 'The resource exceeds the maximum allowed size (%s).', 'local-external-script-cacher' ),
						size_format( $max_bytes )
					)
				);
			}

			$mime = $this->detect_mime( wp_remote_retrieve_header( $response, 'content-type' ) );

			if ( ! empty( $args['expected_mime'] ) ) {
				$expected = (array) $args['expected_mime'];
				if ( ! $this->mime_matches( $mime, $expected ) ) {
					return new \WP_Error(
						'lesc_mime_mismatch',
						sprintf(
							/* translators: %s: detected MIME type. */
							__( 'The response MIME type (%s) is not an accepted type.', 'local-external-script-cacher' ),
							$mime
						)
					);
				}
			}

			return array(
				'body'      => $body,
				'mime'      => $mime,
				'status'    => $status,
				'final_url' => $current,
				'size'      => $size,
			);
		}
	}

	/**
	 * Check whether a detected MIME matches one of the expected families.
	 *
	 * Matches by exact type or by prefix family (e.g. "font/" matches
	 * "font/woff2"). Empty detected MIME is treated as acceptable for binary
	 * assets where servers omit the header (content is validated elsewhere).
	 *
	 * @param string $mime     Detected MIME.
	 * @param array  $expected Expected MIME types/families.
	 * @return bool
	 */
	private function mime_matches( $mime, array $expected ) {
		if ( '' === $mime ) {
			return true;
		}
		foreach ( $expected as $want ) {
			$want = strtolower( trim( $want ) );
			if ( '' === $want ) {
				continue;
			}
			if ( $mime === $want ) {
				return true;
			}
			// Family match: "font/" or "font/*".
			$prefix = rtrim( str_replace( '*', '', $want ), '/' ) . '/';
			if ( 0 === strpos( $mime, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Extract the bare MIME type from a Content-Type header.
	 *
	 * @param string $header Content-Type header value.
	 * @return string
	 */
	private function detect_mime( $header ) {
		$header = strtolower( trim( (string) $header ) );
		if ( '' === $header ) {
			return '';
		}
		$parts = explode( ';', $header );
		return trim( $parts[0] );
	}

	/**
	 * Resolve a possibly-relative redirect target against a base URL.
	 *
	 * @param string $base     Base URL.
	 * @param string $location Location header.
	 * @return string
	 */
	private function resolve_redirect( $base, $location ) {
		$location = trim( $location );
		if ( preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}

		$parts = wp_parse_url( $base );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $location;
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $location, '/' ) ) {
			return $origin . $this->normalize_path( $location );
		}
		$dir = isset( $parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $parts['path'] ) : '/';
		return $origin . $this->normalize_path( $dir . $location );
	}

	/**
	 * Collapse "." and ".." segments in a URL path.
	 *
	 * @param string $path Path beginning with "/".
	 * @return string
	 */
	private function normalize_path( $path ) {
		$segments = explode( '/', '/' . ltrim( $path, '/' ) );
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
		return '/' . implode( '/', $out );
	}

	/**
	 * User-agent string used for outbound requests.
	 *
	 * @return string
	 */
	private function user_agent() {
		return 'Mozilla/5.0 (compatible; LocalExternalScriptCacher/' . LESC_VERSION . '; +' . home_url( '/' ) . ')';
	}
}
