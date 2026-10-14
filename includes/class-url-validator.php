<?php
/**
 * Remote URL validation (SSRF defense).
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Validates remote URLs before any outbound request is made.
 *
 * This is an SSRF-sensitive component. It enforces scheme/port/credential
 * policy, resolves the hostname and rejects any address that falls in a
 * private, reserved, loopback, link-local or cloud-metadata range. Every
 * redirect hop must be re-validated by the caller (see Remote_Downloader).
 */
final class Url_Validator {

	/**
	 * Allowed URL schemes.
	 *
	 * @var string[]
	 */
	const ALLOWED_SCHEMES = array( 'http', 'https' );

	/**
	 * Allowed destination ports.
	 *
	 * @var int[]
	 */
	const ALLOWED_PORTS = array( 80, 443 );

	/**
	 * Container.
	 *
	 * @var Plugin|null
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin|null $plugin Container (optional; validator is stateless).
	 */
	public function __construct( $plugin = null ) {
		$this->plugin = $plugin;
	}

	/**
	 * Normalize a hostname. Returns '' when the input is not a valid host.
	 *
	 * Accepts a bare hostname or a URL. IDN hosts are converted to ASCII when
	 * the intl extension is available.
	 *
	 * @param string $input Hostname or URL.
	 * @return string Lowercased ASCII hostname, or '' when invalid.
	 */
	public static function normalize_host( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return '';
		}

		// If a scheme/path is present, extract the host component.
		if ( false !== strpos( $input, '/' ) || false !== strpos( $input, ':' ) ) {
			$parsed = wp_parse_url( false === strpos( $input, '://' ) ? 'https://' . $input : $input );
			$host   = isset( $parsed['host'] ) ? $parsed['host'] : '';
		} else {
			$host = $input;
		}

		$host = strtolower( trim( $host ) );
		if ( '' === $host ) {
			return '';
		}

		// Convert IDN to ASCII when possible.
		if ( function_exists( 'idn_to_ascii' ) && preg_match( '/[^\x20-\x7f]/', $host ) ) {
			$ascii = idn_to_ascii( $host, 0, INTL_IDNA_VARIANT_UTS46 );
			if ( is_string( $ascii ) && '' !== $ascii ) {
				$host = $ascii;
			}
		}

		// Bracketed IPv6.
		$unbracketed = trim( $host, '[]' );
		if ( filter_var( $unbracketed, FILTER_VALIDATE_IP ) ) {
			return $unbracketed;
		}

		// Validate hostname characters (labels, hyphens, dots).
		if ( ! preg_match( '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host ) ) {
			return '';
		}

		return $host;
	}

	/**
	 * Validate a URL for outbound fetching.
	 *
	 * @param string   $url           URL to validate.
	 * @param string[] $allowed_hosts Optional explicit host allowlist. When
	 *                                non-empty, the host must match exactly.
	 * @return array|\WP_Error Parsed context array on success, WP_Error on failure.
	 */
	public function validate( $url, array $allowed_hosts = array() ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return new \WP_Error( 'lesc_url_empty', __( 'The URL is empty.', 'local-external-script-cacher' ) );
		}

		if ( strlen( $url ) > 2048 ) {
			return new \WP_Error( 'lesc_url_too_long', __( 'The URL is too long.', 'local-external-script-cacher' ) );
		}

		$parts = wp_parse_url( $url );
		if ( false === $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new \WP_Error( 'lesc_url_malformed', __( 'The URL is malformed.', 'local-external-script-cacher' ) );
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, self::ALLOWED_SCHEMES, true ) ) {
			return new \WP_Error( 'lesc_url_scheme', __( 'Only HTTP and HTTPS URLs are allowed.', 'local-external-script-cacher' ) );
		}

		// Reject embedded credentials.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new \WP_Error( 'lesc_url_credentials', __( 'URLs with embedded credentials are not allowed.', 'local-external-script-cacher' ) );
		}

		// Port policy.
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $port, self::ALLOWED_PORTS, true ) ) {
			return new \WP_Error( 'lesc_url_port', __( 'The URL uses a port that is not allowed.', 'local-external-script-cacher' ) );
		}

		$host = self::normalize_host( $parts['host'] );
		if ( '' === $host ) {
			return new \WP_Error( 'lesc_url_host', __( 'The URL hostname is invalid.', 'local-external-script-cacher' ) );
		}

		// Explicit host allowlist (exact match, never substring).
		if ( ! empty( $allowed_hosts ) && ! in_array( $host, $allowed_hosts, true ) ) {
			return new \WP_Error(
				'lesc_url_not_allowed',
				__( 'The URL host is not on the approved list.', 'local-external-script-cacher' )
			);
		}

		// Resolve and validate every resulting IP address.
		$ips = $this->resolve( $host );
		if ( empty( $ips ) ) {
			return new \WP_Error( 'lesc_url_dns', __( 'The hostname could not be resolved.', 'local-external-script-cacher' ) );
		}

		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new \WP_Error(
					'lesc_url_private',
					__( 'The URL resolves to a private, reserved or internal address.', 'local-external-script-cacher' )
				);
			}
		}

		return array(
			'url'    => $url,
			'scheme' => $scheme,
			'host'   => $host,
			'port'   => $port,
			'ips'    => $ips,
		);
	}

	/**
	 * Resolve a hostname to a list of IP addresses (v4 and v6).
	 *
	 * @param string $host Hostname (or literal IP).
	 * @return string[]
	 */
	public function resolve( $host ) {
		// Literal IP.
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		$ips = array();

		$v4 = gethostbynamel( $host );
		if ( is_array( $v4 ) ) {
			$ips = array_merge( $ips, $v4 );
		}

		if ( function_exists( 'dns_get_record' ) ) {
			// AAAA records (best effort; suppressed because lookups can warn).
			$aaaa = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $aaaa ) ) {
				foreach ( $aaaa as $rec ) {
					if ( ! empty( $rec['ipv6'] ) ) {
						$ips[] = $rec['ipv6'];
					}
				}
			}
		}

		return array_values( array_unique( array_filter( $ips ) ) );
	}

	/**
	 * Determine whether an IP address is a routable public address.
	 *
	 * Rejects private, reserved, loopback, link-local (incl. the cloud
	 * metadata endpoint 169.254.169.254) and IPv6 unique-local/mapped ranges.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		// PHP's own private/reserved filters cover most IPv4/IPv6 ranges.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}

		// Explicit extra guards.
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			if ( false === $long ) {
				return false;
			}
			$blocked = array(
				array( '0.0.0.0', '0.255.255.255' ),       // "This" network.
				array( '10.0.0.0', '10.255.255.255' ),     // Private.
				array( '100.64.0.0', '100.127.255.255' ),  // CGNAT.
				array( '127.0.0.0', '127.255.255.255' ),   // Loopback.
				array( '169.254.0.0', '169.254.255.255' ), // Link-local + metadata.
				array( '172.16.0.0', '172.31.255.255' ),   // Private.
				array( '192.0.0.0', '192.0.0.255' ),       // IETF protocol.
				array( '192.168.0.0', '192.168.255.255' ), // Private.
				array( '198.18.0.0', '198.19.255.255' ),   // Benchmarking.
				array( '224.0.0.0', '239.255.255.255' ),   // Multicast.
				array( '240.0.0.0', '255.255.255.255' ),   // Reserved/broadcast.
			);
			foreach ( $blocked as $range ) {
				$start = ip2long( $range[0] );
				$end   = ip2long( $range[1] );
				if ( $long >= $start && $long <= $end ) {
					return false;
				}
			}
			return true;
		}

		// IPv6 extra guards.
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $packed ) {
			return false;
		}
		$hex = bin2hex( $packed );

		// ::1 loopback, :: unspecified.
		if ( '00000000000000000000000000000001' === $hex || '00000000000000000000000000000000' === $hex ) {
			return false;
		}
		// fc00::/7 unique local.
		$first = hexdec( substr( $hex, 0, 2 ) );
		if ( ( $first & 0xfe ) === 0xfc ) {
			return false;
		}
		// fe80::/10 link local.
		$firsttwo = hexdec( substr( $hex, 0, 4 ) );
		if ( ( $firsttwo & 0xffc0 ) === 0xfe80 ) {
			return false;
		}
		// IPv4-mapped ::ffff:0:0/96 — validate the embedded IPv4.
		if ( 0 === strpos( $hex, '00000000000000000000ffff' ) ) {
			$v4 = long2ip( hexdec( substr( $hex, 24, 8 ) ) );
			return self::is_public_ip( $v4 );
		}

		return true;
	}
}
