<?php
/**
 * Admin page renderers.
 *
 * @package LESC
 */

namespace LESC\Admin;

use LESC\Plugin;
use LESC\Capabilities;
use LESC\Asset_Repository;
use LESC\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prepares view data and renders each admin screen. Views are plain PHP
 * templates under admin/views/ and receive a $data array plus a $ui helper.
 */
final class Admin_Pages {

	/**
	 * Container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Shared UI component helper.
	 *
	 * @var Ui
	 */
	private $ui;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
		$this->ui     = new Ui();
	}

	/**
	 * Render a view template with data.
	 *
	 * @param string              $view View slug (file name without extension).
	 * @param array<string,mixed> $data Data passed to the view.
	 * @return void
	 */
	private function render( $view, array $data = array() ) {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'local-external-script-cacher' ) );
		}
		$ui   = $this->ui;
		$file = LESC_PLUGIN_DIR . 'admin/views/' . $view . '.php';
		if ( is_readable( $file ) ) {
			include $file;
		}
	}

	/**
	 * Overview dashboard.
	 *
	 * @return void
	 */
	public function render_overview() {
		$repo    = $this->plugin->repository();
		$counts  = $repo->counts_by_status();
		$storage = $this->plugin->storage();

		$data = array(
			'total'       => $repo->total(),
			'fonts'       => $repo->count_by_type( Asset_Repository::TYPE_FONT_CSS ) + $repo->count_by_type( Asset_Repository::TYPE_FONT ),
			'localized'   => isset( $counts[ Asset_Repository::STATUS_LOCALIZED ] ) ? $counts[ Asset_Repository::STATUS_LOCALIZED ] : 0,
			'attention'   => ( isset( $counts[ Asset_Repository::STATUS_FAILED ] ) ? $counts[ Asset_Repository::STATUS_FAILED ] : 0 ),
			'storage'     => $storage->usage_bytes(),
			'scan_state'  => $this->plugin->scanner()->state(),
			'counts'      => $counts,
			'recent_logs' => $this->plugin->logger()->query( array( 'per_page' => 8 ) )['items'],
			'settings'    => $this->plugin->settings(),
		);
		$this->render( 'overview', $data );
	}

	/**
	 * Scanner screen.
	 *
	 * @return void
	 */
	public function render_scanner() {
		$this->render(
			'scanner',
			array(
				'state'    => $this->plugin->scanner()->state(),
				'settings' => $this->plugin->settings(),
			)
		);
	}

	/**
	 * Asset inventory screen.
	 *
	 * @return void
	 */
	public function render_assets() {
		$repo = $this->plugin->repository();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$args = array(
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'type'     => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '',
			'origin'   => isset( $_GET['origin'] ) ? sanitize_text_field( wp_unslash( $_GET['origin'] ) ) : '',
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'page'     => isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1,
			'per_page' => 20,
		);
		// phpcs:enable

		$result = $repo->query( $args );
		$this->render(
			'assets',
			array(
				'result'  => $result,
				'filters' => $args,
				'origins' => $repo->distinct_origins(),
			)
		);
	}

	/**
	 * Rules & exclusions screen.
	 *
	 * @return void
	 */
	public function render_rules() {
		$this->render( 'rules', array( 'settings' => $this->plugin->settings() ) );
	}

	/**
	 * Activity logs screen.
	 *
	 * @return void
	 */
	public function render_logs() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$args = array(
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'severity' => isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '',
			'page'     => isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1,
			'per_page' => 25,
		);
		// phpcs:enable
		$this->render(
			'logs',
			array(
				'result'  => $this->plugin->logger()->query( $args ),
				'filters' => $args,
			)
		);
	}

	/**
	 * Settings screen.
	 *
	 * @return void
	 */
	public function render_settings() {
		$this->render( 'settings', array( 'settings' => $this->plugin->settings() ) );
	}

	/**
	 * Diagnostics screen.
	 *
	 * @return void
	 */
	public function render_diagnostics() {
		$this->render(
			'diagnostics',
			array(
				'checks'  => $this->plugin->get( 'diagnostics' )->run(),
				'storage' => array(
					'dir'   => $this->plugin->storage()->base_dir(),
					'usage' => $this->plugin->storage()->usage_bytes(),
				),
			)
		);
	}
}
