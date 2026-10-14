<?php
/**
 * Rollback and managed-copy cleanup.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Reverses localization safely. Rolling back disables the rewrite mapping so
 * the original reference becomes active again; managed files are retained or
 * removed according to the retention setting. Deletes are always constrained
 * to plugin-owned storage.
 */
final class Rollback_Manager {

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
	 * Roll back a localized asset.
	 *
	 * @param int $asset_id Asset ID.
	 * @return true|\WP_Error
	 */
	public function rollback( $asset_id ) {
		$repo  = $this->plugin->repository();
		$asset = $repo->get( $asset_id );
		if ( ! $asset ) {
			return new \WP_Error( 'lesc_asset_missing', __( 'Asset not found.', 'local-external-script-cacher' ) );
		}

		$repo->update(
			$asset_id,
			array(
				'status'     => Asset_Repository::STATUS_ROLLED_BACK,
				'local_url'  => null,
				'local_path' => null,
			)
		);

		// Remove managed files unless retention is requested.
		if ( ! $this->plugin->settings()->get_bool( 'retain_rolled_back' ) ) {
			$this->delete_managed_files( $asset_id );
		}

		$this->plugin->rewriter()->rebuild_mappings();
		$this->plugin->logger()->info(
			'rollback',
			sprintf(
				/* translators: %s: origin host. */
				__( 'Rolled back localization for %s. The original reference is active again.', 'local-external-script-cacher' ),
				$asset->origin
			),
			$asset_id
		);

		return true;
	}

	/**
	 * Delete the managed copy for an asset and reset it to discovered.
	 *
	 * @param int $asset_id Asset ID.
	 * @return true|\WP_Error
	 */
	public function delete_managed_copy( $asset_id ) {
		$repo  = $this->plugin->repository();
		$asset = $repo->get( $asset_id );
		if ( ! $asset ) {
			return new \WP_Error( 'lesc_asset_missing', __( 'Asset not found.', 'local-external-script-cacher' ) );
		}

		$this->delete_managed_files( $asset_id );

		$repo->update(
			$asset_id,
			array(
				'status'     => Asset_Repository::STATUS_DISCOVERED,
				'local_url'  => null,
				'local_path' => null,
				'file_size'  => 0,
			)
		);

		$this->plugin->rewriter()->rebuild_mappings();
		$this->plugin->logger()->info( 'delete_copy', __( 'Deleted managed copy and reset asset to discovered.', 'local-external-script-cacher' ), $asset_id );

		return true;
	}

	/**
	 * Delete all managed files tracked for an asset.
	 *
	 * @param int $asset_id Asset ID.
	 * @return void
	 */
	private function delete_managed_files( $asset_id ) {
		$storage = $this->plugin->storage();
		$option  = Font_Localizer::FILES_OPTION_PREFIX . (int) $asset_id;
		$files   = get_option( $option, array() );

		if ( is_array( $files ) ) {
			foreach ( $files as $relative ) {
				$abs = $storage->resolve( $relative );
				if ( ! is_wp_error( $abs ) ) {
					$storage->delete( $abs );
				}
			}
		}
		delete_option( $option );
	}
}
