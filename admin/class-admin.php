<?php
/**
 * Admin controller: menus, asset enqueueing and screen wiring.
 *
 * @package LESC
 */

namespace LESC\Admin;

use LESC\Plugin;
use LESC\Capabilities;
use LESC\Database;
use LESC\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin menu, enqueues page-scoped assets and delegates
 * rendering and request handling to the page and action controllers.
 */
final class Admin {

	/**
	 * Top-level menu/page slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'lesc';

	/**
	 * Container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Page renderer.
	 *
	 * @var Admin_Pages
	 */
	private $pages;

	/**
	 * Action handler.
	 *
	 * @var Admin_Actions
	 */
	private $actions;

	/**
	 * Registered hook suffixes keyed by page slug.
	 *
	 * @var array<string,string>
	 */
	private $hook_suffixes = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin  = $plugin;
		$this->pages   = new Admin_Pages( $plugin );
		$this->actions = new Admin_Actions( $plugin );
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_init', array( $this, 'self_heal' ) );
		add_filter( 'plugin_action_links_' . LESC_PLUGIN_BASENAME, array( $this, 'action_links' ) );

		$this->actions->register();
	}

	/**
	 * Keep the schema in sync after updates without requiring reactivation.
	 *
	 * @return void
	 */
	public function self_heal() {
		Database::maybe_upgrade();
	}

	/**
	 * Add a Settings shortcut to the plugins list row.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url      = admin_url( 'admin.php?page=' . self::MENU_SLUG . '-settings' );
		$settings = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'local-external-script-cacher' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * Register the plugin menu and sub-pages.
	 *
	 * @return void
	 */
	public function register_menu() {
		$cap = Capabilities::manage();

		$this->hook_suffixes['overview'] = add_menu_page(
			__( 'Local External Script Cacher', 'local-external-script-cacher' ),
			__( 'Script Cacher', 'local-external-script-cacher' ),
			$cap,
			self::MENU_SLUG,
			array( $this->pages, 'render_overview' ),
			'dashicons-shield-alt',
			80
		);

		$subpages = array(
			array( 'overview', __( 'Overview', 'local-external-script-cacher' ), self::MENU_SLUG, 'render_overview' ),
			array( 'scanner', __( 'Asset Scanner', 'local-external-script-cacher' ), self::MENU_SLUG . '-scanner', 'render_scanner' ),
			array( 'assets', __( 'Assets', 'local-external-script-cacher' ), self::MENU_SLUG . '-assets', 'render_assets' ),
			array( 'rules', __( 'Rules & Exclusions', 'local-external-script-cacher' ), self::MENU_SLUG . '-rules', 'render_rules' ),
			array( 'logs', __( 'Activity Logs', 'local-external-script-cacher' ), self::MENU_SLUG . '-logs', 'render_logs' ),
			array( 'settings', __( 'Settings', 'local-external-script-cacher' ), self::MENU_SLUG . '-settings', 'render_settings' ),
			array( 'diagnostics', __( 'Diagnostics', 'local-external-script-cacher' ), self::MENU_SLUG . '-diagnostics', 'render_diagnostics' ),
		);

		foreach ( $subpages as $sub ) {
			list( $key, $title, $slug, $callback ) = $sub;
			$this->hook_suffixes[ $key ] = add_submenu_page(
				self::MENU_SLUG,
				$title,
				$title,
				$cap,
				$slug,
				array( $this->pages, $callback )
			);
		}
	}

	/**
	 * Enqueue admin CSS/JS only on this plugin's screens.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, $this->hook_suffixes, true ) ) {
			return;
		}

		wp_enqueue_style(
			'lesc-admin',
			LESC_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			LESC_VERSION
		);

		wp_enqueue_script(
			'lesc-admin',
			LESC_PLUGIN_URL . 'admin/js/admin.js',
			array( 'wp-i18n' ),
			LESC_VERSION,
			true
		);

		wp_localize_script(
			'lesc-admin',
			'lescAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'lesc_ajax' ),
				'i18n'    => array(
					'confirmLocalize' => __( 'Localize this asset now? A local copy will be created and the reference will be rewritten.', 'local-external-script-cacher' ),
					'confirmRollback' => __( 'Roll back this asset? The original external reference will become active again.', 'local-external-script-cacher' ),
					'confirmDelete'   => __( 'Delete the managed local copy for this asset? This cannot be undone.', 'local-external-script-cacher' ),
					'confirmExclude'  => __( 'Exclude this asset from localization?', 'local-external-script-cacher' ),
					'working'         => __( 'Working…', 'local-external-script-cacher' ),
					'genericError'    => __( 'The request could not be completed. Please try again.', 'local-external-script-cacher' ),
					'scanning'        => __( 'Scanning…', 'local-external-script-cacher' ),
				),
			)
		);
	}
}
