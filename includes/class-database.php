<?php
/**
 * Database schema management.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the plugin's custom tables and their versioned migrations.
 *
 * Two custom tables are justified by querying/filtering/pagination needs that
 * would be inefficient as post meta or a single serialized option:
 *  - {prefix}lesc_assets: the discovered asset inventory.
 *  - {prefix}lesc_logs:   the structured activity log.
 *
 * Active front-end rewrite mappings are intentionally NOT a table: they are a
 * small autoloaded option so the front-end never queries the DB (see
 * Reference_Rewriter).
 */
final class Database {

	/**
	 * Option key storing the installed schema version.
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'lesc_db_version';

	/**
	 * Plugin container.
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
	 * Fully-qualified assets table name.
	 *
	 * @return string
	 */
	public static function assets_table() {
		global $wpdb;
		return $wpdb->prefix . 'lesc_assets';
	}

	/**
	 * Fully-qualified logs table name.
	 *
	 * @return string
	 */
	public static function logs_table() {
		global $wpdb;
		return $wpdb->prefix . 'lesc_logs';
	}

	/**
	 * Create or migrate the schema if the stored version differs.
	 *
	 * Safe to call repeatedly; dbDelta only applies deltas.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = get_option( self::VERSION_OPTION );
		if ( (string) $installed === (string) LESC_DB_VERSION ) {
			return;
		}
		self::install();
		update_option( self::VERSION_OPTION, LESC_DB_VERSION, false );
	}

	/**
	 * Install/upgrade tables via dbDelta.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$assets          = self::assets_table();
		$logs            = self::logs_table();

		// Note: dbDelta is whitespace- and format-sensitive. Keep two spaces
		// after PRIMARY KEY and field definitions on their own lines.
		$sql_assets = "CREATE TABLE {$assets} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(64) NOT NULL,
			original_url text NOT NULL,
			origin varchar(255) NOT NULL DEFAULT '',
			asset_type varchar(32) NOT NULL DEFAULT 'unknown',
			source varchar(64) NOT NULL DEFAULT '',
			referencing_page text NULL,
			mime varchar(128) NOT NULL DEFAULT '',
			http_status smallint(5) unsigned NOT NULL DEFAULT 0,
			file_size bigint(20) unsigned NOT NULL DEFAULT 0,
			local_path text NULL,
			local_url text NULL,
			status varchar(32) NOT NULL DEFAULT 'discovered',
			policy varchar(32) NOT NULL DEFAULT 'default',
			exclusion_reason varchar(255) NOT NULL DEFAULT '',
			is_dynamic tinyint(1) NOT NULL DEFAULT 0,
			last_discovered datetime NULL,
			last_checked datetime NULL,
			last_attempt datetime NULL,
			last_error text NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY asset_type (asset_type),
			KEY origin (origin),
			KEY status (status)
		) {$charset_collate};";

		$sql_logs = "CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			event_type varchar(64) NOT NULL DEFAULT '',
			severity varchar(16) NOT NULL DEFAULT 'info',
			asset_id bigint(20) unsigned NOT NULL DEFAULT 0,
			message text NULL,
			context longtext NULL,
			PRIMARY KEY  (id),
			KEY event_type (event_type),
			KEY severity (severity),
			KEY asset_id (asset_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql_assets );
		dbDelta( $sql_logs );
	}

	/**
	 * Drop plugin tables. Used by uninstall only.
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		$assets = self::assets_table();
		$logs   = self::logs_table();
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- table names are internal constants.
		$wpdb->query( "DROP TABLE IF EXISTS {$assets}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$logs}" );
		// phpcs:enable
		delete_option( self::VERSION_OPTION );
	}
}
