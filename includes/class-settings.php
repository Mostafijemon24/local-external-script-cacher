<?php
/**
 * Plugin settings: registration, defaults, sanitization and typed accessors.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Stores all configuration in a single option array validated through the
 * WordPress Settings API. Typed getters provide safe defaults so callers never
 * see an unexpected type.
 */
final class Settings {

	/**
	 * Option name storing the settings array.
	 *
	 * @var string
	 */
	const OPTION = 'lesc_settings';

	/**
	 * Settings group for the Settings API.
	 *
	 * @var string
	 */
	const GROUP = 'lesc_settings_group';

	/**
	 * Container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Resolved settings cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private $cache = null;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			// General.
			'scanning_enabled'      => true,
			'default_scan_scope'    => 'home',      // home|front|list.
			'admin_notices'         => true,

			// Fonts.
			'font_localization'     => true,
			'approved_font_hosts'   => array( 'fonts.googleapis.com', 'fonts.gstatic.com' ),
			'font_formats'          => array( 'woff2', 'woff', 'ttf' ),

			// Scripts & styles.
			'script_policy'         => 'detect_only', // detect_only|allowlist.
			'script_allowed_hosts'  => array(),
			'style_localization'    => false,

			// Rules & exclusions.
			'excluded_origins'      => array(),
			'excluded_urls'         => array(),

			// Storage.
			'max_asset_bytes'       => 5 * 1024 * 1024, // 5 MB.
			'retain_rolled_back'    => true,

			// Refresh.
			'refresh_mode'          => 'manual',       // manual|scheduled.
			'refresh_interval'      => 'weekly',       // daily|weekly|monthly.
			'refresh_max_retries'   => 3,

			// Privacy & diagnostics.
			'log_level'             => 'info',         // error|warning|info|debug.
			'log_retention_days'    => 30,

			// Advanced.
			'request_timeout'       => 15,
			'scan_max_urls'         => 25,
			'debug_mode'            => false,
		);
	}

	/**
	 * Register settings, sections and fields.
	 *
	 * @return void
	 */
	public function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Retrieve merged settings (stored over defaults).
	 *
	 * @return array<string,mixed>
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			$this->cache = wp_parse_args( $stored, self::defaults() );
		}
		return $this->cache;
	}

	/**
	 * Get a single setting with type-safe fallback to its default.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public function get( $key ) {
		$all      = $this->all();
		$defaults = self::defaults();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
	}

	/**
	 * Boolean accessor.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public function get_bool( $key ) {
		return (bool) $this->get( $key );
	}

	/**
	 * Integer accessor.
	 *
	 * @param string $key Setting key.
	 * @return int
	 */
	public function get_int( $key ) {
		return (int) $this->get( $key );
	}

	/**
	 * Array accessor.
	 *
	 * @param string $key Setting key.
	 * @return array
	 */
	public function get_array( $key ) {
		$value = $this->get( $key );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Persist settings (used by activation defaults and programmatic updates).
	 *
	 * @param array<string,mixed> $values Raw values.
	 * @return void
	 */
	public function update( array $values ) {
		$clean       = $this->sanitize( $values );
		$this->cache = null;
		update_option( self::OPTION, $clean );
	}

	/**
	 * Sanitize and validate the full settings array.
	 *
	 * Each field is validated against an explicit allowed set / range rather
	 * than passing everything through a single generic sanitizer.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = $defaults;

		// Booleans.
		foreach ( array( 'scanning_enabled', 'admin_notices', 'font_localization', 'style_localization', 'retain_rolled_back', 'debug_mode' ) as $bk ) {
			$out[ $bk ] = ! empty( $input[ $bk ] );
		}

		// Enumerated values.
		$out['default_scan_scope'] = $this->enum( $input, 'default_scan_scope', array( 'home', 'front', 'list' ), $defaults['default_scan_scope'] );
		$out['script_policy']      = $this->enum( $input, 'script_policy', array( 'detect_only', 'allowlist' ), $defaults['script_policy'] );
		$out['refresh_mode']       = $this->enum( $input, 'refresh_mode', array( 'manual', 'scheduled' ), $defaults['refresh_mode'] );
		$out['refresh_interval']   = $this->enum( $input, 'refresh_interval', array( 'daily', 'weekly', 'monthly' ), $defaults['refresh_interval'] );
		$out['log_level']          = $this->enum( $input, 'log_level', array( 'error', 'warning', 'info', 'debug' ), $defaults['log_level'] );

		// Host lists (validate each hostname).
		$out['approved_font_hosts']  = $this->sanitize_host_list( isset( $input['approved_font_hosts'] ) ? $input['approved_font_hosts'] : $defaults['approved_font_hosts'] );
		$out['script_allowed_hosts'] = $this->sanitize_host_list( isset( $input['script_allowed_hosts'] ) ? $input['script_allowed_hosts'] : array() );
		$out['excluded_origins']     = $this->sanitize_host_list( isset( $input['excluded_origins'] ) ? $input['excluded_origins'] : array() );
		$out['excluded_urls']        = $this->sanitize_pattern_list( isset( $input['excluded_urls'] ) ? $input['excluded_urls'] : array() );

		// Font formats (allowed subset).
		$out['font_formats'] = $this->sanitize_choice_list(
			isset( $input['font_formats'] ) ? $input['font_formats'] : $defaults['font_formats'],
			array( 'woff2', 'woff', 'ttf', 'otf', 'eot' ),
			$defaults['font_formats']
		);

		// Bounded integers.
		$out['max_asset_bytes']    = $this->int_range( $input, 'max_asset_bytes', 1024, 100 * 1024 * 1024, $defaults['max_asset_bytes'] );
		$out['refresh_max_retries'] = $this->int_range( $input, 'refresh_max_retries', 0, 10, $defaults['refresh_max_retries'] );
		$out['log_retention_days'] = $this->int_range( $input, 'log_retention_days', 1, 365, $defaults['log_retention_days'] );
		$out['request_timeout']    = $this->int_range( $input, 'request_timeout', 3, 60, $defaults['request_timeout'] );
		$out['scan_max_urls']      = $this->int_range( $input, 'scan_max_urls', 1, 200, $defaults['scan_max_urls'] );

		return $out;
	}

	/**
	 * Validate an enumerated value.
	 *
	 * @param array  $input   Raw input.
	 * @param string $key     Key.
	 * @param array  $allowed Allowed values.
	 * @param string $default Default value.
	 * @return string
	 */
	private function enum( $input, $key, $allowed, $default ) {
		$value = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : $default;
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * Validate a bounded integer.
	 *
	 * @param array  $input   Raw input.
	 * @param string $key     Key.
	 * @param int    $min     Minimum.
	 * @param int    $max     Maximum.
	 * @param int    $default Default.
	 * @return int
	 */
	private function int_range( $input, $key, $min, $max, $default ) {
		if ( ! isset( $input[ $key ] ) || '' === $input[ $key ] ) {
			return (int) $default;
		}
		$value = (int) $input[ $key ];
		return max( $min, min( $max, $value ) );
	}

	/**
	 * Sanitize a list of hostnames, discarding invalid entries.
	 *
	 * @param mixed $value Raw list or newline/comma string.
	 * @return array<int,string>
	 */
	private function sanitize_host_list( $value ) {
		$items = $this->to_list( $value );
		$out   = array();
		foreach ( $items as $item ) {
			$host = Url_Validator::normalize_host( $item );
			if ( '' !== $host ) {
				$out[ $host ] = $host;
			}
		}
		return array_values( $out );
	}

	/**
	 * Sanitize a list constrained to an allowed choice set.
	 *
	 * @param mixed $value   Raw value.
	 * @param array $allowed Allowed items.
	 * @param array $default Default list.
	 * @return array<int,string>
	 */
	private function sanitize_choice_list( $value, $allowed, $default ) {
		$items = $this->to_list( $value );
		$out   = array();
		foreach ( $items as $item ) {
			$item = sanitize_key( $item );
			if ( in_array( $item, $allowed, true ) ) {
				$out[ $item ] = $item;
			}
		}
		return empty( $out ) ? $default : array_values( $out );
	}

	/**
	 * Sanitize a list of URL/host patterns (allowing a single trailing or
	 * embedded wildcard). Entries are length-limited and stripped of unsafe
	 * characters.
	 *
	 * @param mixed $value Raw list or delimited string.
	 * @return array<int,string>
	 */
	private function sanitize_pattern_list( $value ) {
		$items = $this->to_list( $value );
		$out   = array();
		foreach ( $items as $item ) {
			$item = sanitize_text_field( $item );
			// Allow only URL-ish characters and a wildcard.
			$item = preg_replace( '#[^a-z0-9\-\._~:/?\#\[\]@!$&\'()+,;=*%]#i', '', $item );
			$item = substr( $item, 0, 300 );
			if ( '' !== $item ) {
				$out[ $item ] = $item;
			}
		}
		return array_values( $out );
	}

	/**
	 * Determine whether a URL is excluded by origin or URL pattern.
	 *
	 * @param string $url URL to test.
	 * @return bool
	 */
	public function is_excluded( $url ) {
		$host = Url_Validator::normalize_host( $url );
		if ( '' !== $host && in_array( $host, $this->get_array( 'excluded_origins' ), true ) ) {
			return true;
		}
		foreach ( $this->get_array( 'excluded_urls' ) as $pattern ) {
			if ( '' === $pattern ) {
				continue;
			}
			if ( false !== strpos( $pattern, '*' ) ) {
				$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
				if ( preg_match( $regex, $url ) ) {
					return true;
				}
			} elseif ( $url === $pattern ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalize a value into a flat list of trimmed strings.
	 *
	 * @param mixed $value Array or delimited string.
	 * @return array<int,string>
	 */
	private function to_list( $value ) {
		if ( is_array( $value ) ) {
			$items = $value;
		} else {
			$items = preg_split( '/[\r\n,]+/', (string) $value );
		}
		$items = array_map( 'trim', (array) $items );
		return array_filter( $items, static function ( $v ) {
			return '' !== $v;
		} );
	}
}
