<?php
/**
 * Admin AJAX and form action handlers.
 *
 * @package LESC
 */

namespace LESC\Admin;

use LESC\Plugin;
use LESC\Capabilities;
use LESC\Asset_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Handles all privileged state-changing requests. Every handler enforces both
 * a capability check and nonce verification before doing any work.
 */
final class Admin_Actions {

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
	 * Register AJAX and admin-post handlers.
	 *
	 * @return void
	 */
	public function register() {
		$ajax = array(
			'scan'        => 'handle_scan',
			'localize'    => 'handle_localize',
			'preview'     => 'handle_preview',
			'rollback'    => 'handle_rollback',
			'exclude'     => 'handle_exclude',
			'include'     => 'handle_include',
			'delete_copy' => 'handle_delete_copy',
			'delete'      => 'handle_delete',
			'test_url'    => 'handle_test_url',
			'bulk'        => 'handle_bulk',
			'details'     => 'handle_details',
		);
		foreach ( $ajax as $task => $method ) {
			add_action( 'wp_ajax_lesc_' . $task, array( $this, $method ) );
		}

		// Rules form (admin-post).
		add_action( 'admin_post_lesc_save_rules', array( $this, 'handle_save_rules' ) );
	}

	/**
	 * Shared guard: verify capability and nonce for AJAX requests.
	 *
	 * @return void Dies via wp_send_json_error on failure.
	 */
	private function guard_ajax() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'local-external-script-cacher' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'lesc_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload the page.', 'local-external-script-cacher' ) ), 400 );
		}
	}

	/**
	 * Read and validate an asset ID from the request.
	 *
	 * @return int
	 */
	private function request_asset_id() {
		return isset( $_POST['asset_id'] ) ? absint( wp_unslash( $_POST['asset_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard_ajax().
	}

	/**
	 * AJAX: run a scan.
	 *
	 * @return void
	 */
	public function handle_scan() {
		$this->guard_ajax();
		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$state = $this->plugin->scanner()->scan( $scope );
		wp_send_json_success( $state );
	}

	/**
	 * AJAX: localize a single asset (fonts only in this version).
	 *
	 * @return void
	 */
	public function handle_localize() {
		$this->guard_ajax();
		$id    = $this->request_asset_id();
		$asset = $this->plugin->repository()->get( $id );
		if ( ! $asset ) {
			wp_send_json_error( array( 'message' => __( 'Asset not found.', 'local-external-script-cacher' ) ) );
		}

		if ( $this->plugin->settings()->is_excluded( $asset->original_url ) ) {
			wp_send_json_error( array( 'message' => __( 'This asset is excluded by your rules.', 'local-external-script-cacher' ) ) );
		}

		$result = $this->localize_asset( $asset );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Localize an asset according to its type and policy.
	 *
	 * @param object $asset Asset record.
	 * @return array|\WP_Error
	 */
	private function localize_asset( $asset ) {
		switch ( $asset->asset_type ) {
			case Asset_Repository::TYPE_FONT_CSS:
				return $this->plugin->font_localizer()->localize( $asset->id );
			case Asset_Repository::TYPE_JS:
				$policy = ( new \LESC\Script_Policy( $this->plugin ) )->can_localize( $asset );
				if ( is_wp_error( $policy ) ) {
					return $policy;
				}
				return new \WP_Error( 'lesc_unsupported', __( 'Script localization is not supported in this version.', 'local-external-script-cacher' ) );
			default:
				return new \WP_Error(
					'lesc_unsupported_type',
					__( 'Only Google Fonts stylesheets can be localized in this version. Other asset types are detected only.', 'local-external-script-cacher' )
				);
		}
	}

	/**
	 * AJAX: preview a font localization.
	 *
	 * @return void
	 */
	public function handle_preview() {
		$this->guard_ajax();
		$id      = $this->request_asset_id();
		$preview = $this->plugin->font_localizer()->preview( $id );
		if ( is_wp_error( $preview ) ) {
			wp_send_json_error( array( 'message' => $preview->get_error_message() ) );
		}
		wp_send_json_success( $preview );
	}

	/**
	 * AJAX: roll back an asset.
	 *
	 * @return void
	 */
	public function handle_rollback() {
		$this->guard_ajax();
		$result = $this->plugin->rollback()->rollback( $this->request_asset_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Localization rolled back.', 'local-external-script-cacher' ) ) );
	}

	/**
	 * AJAX: exclude an asset.
	 *
	 * @return void
	 */
	public function handle_exclude() {
		$this->guard_ajax();
		$id     = $this->request_asset_id();
		$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ok     = $this->plugin->repository()->update(
			$id,
			array(
				'status'           => Asset_Repository::STATUS_EXCLUDED,
				'exclusion_reason' => '' !== $reason ? $reason : __( 'Excluded by administrator.', 'local-external-script-cacher' ),
			)
		);
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'Could not exclude the asset.', 'local-external-script-cacher' ) ) );
		}
		$this->plugin->logger()->info( 'exclude', __( 'Asset excluded.', 'local-external-script-cacher' ), $id );
		wp_send_json_success( array( 'message' => __( 'Asset excluded.', 'local-external-script-cacher' ) ) );
	}

	/**
	 * AJAX: re-include a previously excluded asset.
	 *
	 * @return void
	 */
	public function handle_include() {
		$this->guard_ajax();
		$id = $this->request_asset_id();
		$this->plugin->repository()->update(
			$id,
			array(
				'status'           => Asset_Repository::STATUS_DISCOVERED,
				'exclusion_reason' => '',
			)
		);
		wp_send_json_success( array( 'message' => __( 'Asset re-included.', 'local-external-script-cacher' ) ) );
	}

	/**
	 * AJAX: delete a managed local copy.
	 *
	 * @return void
	 */
	public function handle_delete_copy() {
		$this->guard_ajax();
		$result = $this->plugin->rollback()->delete_managed_copy( $this->request_asset_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Managed copy deleted.', 'local-external-script-cacher' ) ) );
	}

	/**
	 * AJAX: delete an asset record entirely.
	 *
	 * @return void
	 */
	public function handle_delete() {
		$this->guard_ajax();
		$id = $this->request_asset_id();
		// Clean up any managed files first.
		$this->plugin->rollback()->delete_managed_copy( $id );
		$this->plugin->repository()->delete( $id );
		wp_send_json_success( array( 'message' => __( 'Asset removed from the inventory.', 'local-external-script-cacher' ) ) );
	}

	/**
	 * AJAX: test whether an asset's local URL is reachable.
	 *
	 * @return void
	 */
	public function handle_test_url() {
		$this->guard_ajax();
		$asset = $this->plugin->repository()->get( $this->request_asset_id() );
		if ( ! $asset || empty( $asset->local_url ) ) {
			wp_send_json_error( array( 'message' => __( 'This asset has no local URL to test.', 'local-external-script-cacher' ) ) );
		}
		$response = wp_remote_head( $asset->local_url, array( 'timeout' => 8 ) );
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 400 ) {
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %d: HTTP status code. */
						__( 'Local URL is reachable (HTTP %d).', 'local-external-script-cacher' ),
						$code
					),
				)
			);
		}
		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Local URL returned HTTP %d.', 'local-external-script-cacher' ),
					$code
				),
			)
		);
	}

	/**
	 * AJAX: asset details (for the inspector panel).
	 *
	 * @return void
	 */
	public function handle_details() {
		$this->guard_ajax();
		$asset = $this->plugin->repository()->get( $this->request_asset_id() );
		if ( ! $asset ) {
			wp_send_json_error( array( 'message' => __( 'Asset not found.', 'local-external-script-cacher' ) ) );
		}
		$concerns = array();
		if ( Asset_Repository::TYPE_JS === $asset->asset_type ) {
			$concerns = ( new \LESC\Script_Policy( $this->plugin ) )->detect_concerns( $asset->original_url );
		}
		wp_send_json_success(
			array(
				'asset'    => $asset,
				'concerns' => $concerns,
			)
		);
	}

	/**
	 * AJAX: bulk action over multiple asset IDs.
	 *
	 * @return void
	 */
	public function handle_bulk() {
		$this->guard_ajax();
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ids    = array_filter( $ids );

		if ( empty( $ids ) || ! in_array( $action, array( 'localize', 'exclude', 'delete', 'rollback' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Select an action and at least one asset.', 'local-external-script-cacher' ) ) );
		}

		$ok     = 0;
		$failed = 0;
		foreach ( $ids as $id ) {
			$asset = $this->plugin->repository()->get( $id );
			if ( ! $asset ) {
				++$failed;
				continue;
			}
			$result = $this->run_bulk_one( $action, $asset );
			if ( is_wp_error( $result ) || false === $result ) {
				++$failed;
			} else {
				++$ok;
			}
		}

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: success count, 2: failure count. */
					__( 'Completed: %1$d succeeded, %2$d failed.', 'local-external-script-cacher' ),
					$ok,
					$failed
				),
				'ok'      => $ok,
				'failed'  => $failed,
			)
		);
	}

	/**
	 * Execute a single bulk action for one asset.
	 *
	 * @param string $action Action.
	 * @param object $asset  Asset.
	 * @return mixed
	 */
	private function run_bulk_one( $action, $asset ) {
		switch ( $action ) {
			case 'localize':
				if ( $this->plugin->settings()->is_excluded( $asset->original_url ) ) {
					return new \WP_Error( 'excluded', 'excluded' );
				}
				return $this->localize_asset( $asset );
			case 'exclude':
				return $this->plugin->repository()->update(
					$asset->id,
					array( 'status' => Asset_Repository::STATUS_EXCLUDED, 'exclusion_reason' => __( 'Bulk exclusion.', 'local-external-script-cacher' ) )
				);
			case 'rollback':
				return $this->plugin->rollback()->rollback( $asset->id );
			case 'delete':
				$this->plugin->rollback()->delete_managed_copy( $asset->id );
				return $this->plugin->repository()->delete( $asset->id );
		}
		return false;
	}

	/**
	 * Admin-post: save the Rules & Exclusions form.
	 *
	 * @return void
	 */
	public function handle_save_rules() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'local-external-script-cacher' ), 403 );
		}
		check_admin_referer( 'lesc_save_rules' );

		$settings = $this->plugin->settings();
		$current  = $settings->all();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$current['script_policy']        = isset( $_POST['script_policy'] ) ? sanitize_key( wp_unslash( $_POST['script_policy'] ) ) : $current['script_policy'];
		$current['approved_font_hosts']  = isset( $_POST['approved_font_hosts'] ) ? wp_unslash( $_POST['approved_font_hosts'] ) : $current['approved_font_hosts'];
		$current['script_allowed_hosts'] = isset( $_POST['script_allowed_hosts'] ) ? wp_unslash( $_POST['script_allowed_hosts'] ) : $current['script_allowed_hosts'];
		$current['excluded_origins']     = isset( $_POST['excluded_origins'] ) ? wp_unslash( $_POST['excluded_origins'] ) : $current['excluded_origins'];
		$current['excluded_urls']        = isset( $_POST['excluded_urls'] ) ? wp_unslash( $_POST['excluded_urls'] ) : $current['excluded_urls'];
		// phpcs:enable

		$settings->update( $current );

		wp_safe_redirect( add_query_arg( array( 'page' => 'lesc-rules', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
