<?php
/**
 * External JavaScript / CSS localization policy.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Governs whether an external script or stylesheet may be localized.
 *
 * Executable JavaScript is treated conservatively. The default policy is
 * detect-only: scripts are inventoried and inspected but never localized
 * automatically, because a successful download does not prove a script will
 * behave identically when served from a different origin.
 */
final class Script_Policy {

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
	 * The current script policy.
	 *
	 * @return string detect_only|allowlist
	 */
	public function policy() {
		return (string) $this->plugin->settings()->get( 'script_policy' );
	}

	/**
	 * Evaluate whether a script asset may be localized under current policy.
	 *
	 * Returns true when permitted, or a WP_Error explaining why not. Even under
	 * an allowlist policy, scripts exhibiting dynamic characteristics are
	 * refused.
	 *
	 * @param object $asset Asset record.
	 * @return true|\WP_Error
	 */
	public function can_localize( $asset ) {
		if ( 'detect_only' === $this->policy() ) {
			return new \WP_Error(
				'lesc_policy_detect_only',
				__( 'The script policy is set to detect-only. Scripts are inspected but not localized.', 'local-external-script-cacher' )
			);
		}

		// Allowlist policy: host must be explicitly approved.
		$allowed = $this->plugin->settings()->get_array( 'script_allowed_hosts' );
		$host    = Url_Validator::normalize_host( $asset->original_url );
		if ( empty( $allowed ) || ! in_array( $host, $allowed, true ) ) {
			return new \WP_Error(
				'lesc_policy_not_allowlisted',
				__( 'This script host is not on the approved allowlist.', 'local-external-script-cacher' )
			);
		}

		// Refuse scripts that look dynamic / dependency-bearing.
		$concerns = $this->detect_concerns( $asset->original_url );
		if ( ! empty( $concerns ) ) {
			return new \WP_Error(
				'lesc_policy_dynamic',
				sprintf(
					/* translators: %s: comma-separated concern list. */
					__( 'This script cannot be safely localized: %s.', 'local-external-script-cacher' ),
					implode( ', ', $concerns )
				)
			);
		}

		return true;
	}

	/**
	 * Heuristically detect characteristics that make a script unsafe to
	 * localize (dynamic endpoints, query-driven configuration, signed URLs).
	 *
	 * This is advisory: it never auto-localizes, it only flags concerns.
	 *
	 * @param string $url Script URL.
	 * @return string[] Human-readable concerns.
	 */
	public function detect_concerns( $url ) {
		$concerns = array();
		$query    = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$path     = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );

		if ( '' !== $query ) {
			if ( preg_match( '/(token|key|sig|signature|expires|auth|session)/i', $query ) ) {
				$concerns[] = __( 'signed or authenticated URL', 'local-external-script-cacher' );
			} else {
				$concerns[] = __( 'query-string configuration', 'local-external-script-cacher' );
			}
		}
		if ( preg_match( '#/(api|graphql|embed|widget|loader|gtag|gtm|analytics|collect)\b#i', $path ) ) {
			$concerns[] = __( 'dynamic endpoint or analytics loader', 'local-external-script-cacher' );
		}
		if ( preg_match( '#/(sdk|bootstrap|init)[^/]*\.js$#i', $path ) ) {
			$concerns[] = __( 'bootstrap SDK with runtime dependencies', 'local-external-script-cacher' );
		}

		return array_values( array_unique( $concerns ) );
	}
}
