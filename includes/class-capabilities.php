<?php
/**
 * Capability constants and helpers.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Centralises the capability required to manage the plugin.
 *
 * We map all plugin actions onto a single meta capability so the requirement
 * is easy to audit and can be filtered by site owners who use custom roles.
 */
final class Capabilities {

	/**
	 * Capability required to view and manage the plugin.
	 *
	 * @var string
	 */
	const MANAGE = 'manage_options';

	/**
	 * Return the capability required to manage the plugin.
	 *
	 * Filterable so multisite / role-manager setups can delegate access.
	 *
	 * @return string
	 */
	public static function manage() {
		/**
		 * Filter the capability required to manage Local External Script Cacher.
		 *
		 * @param string $capability Default capability.
		 */
		return (string) apply_filters( 'lesc_manage_capability', self::MANAGE );
	}

	/**
	 * Whether the current user may manage the plugin.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::manage() );
	}
}
