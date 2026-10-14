<?php
/**
 * Asset inventory data-access layer.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Repository for the discovered-asset inventory. All SQL uses $wpdb->prepare()
 * for dynamic values; identifiers come from internal constants only.
 */
final class Asset_Repository {

	// Status constants.
	const STATUS_DISCOVERED  = 'discovered';
	const STATUS_EXCLUDED    = 'excluded';
	const STATUS_LOCALIZING  = 'localizing';
	const STATUS_LOCALIZED   = 'localized';
	const STATUS_FAILED      = 'failed';
	const STATUS_ROLLED_BACK = 'rolled_back';

	// Asset type constants.
	const TYPE_FONT_CSS = 'font_css';
	const TYPE_FONT     = 'font';
	const TYPE_CSS      = 'css';
	const TYPE_JS       = 'js';
	const TYPE_IMAGE    = 'image';
	const TYPE_UNKNOWN  = 'unknown';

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
	 * Compute the stable hash used to deduplicate equivalent URLs.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function url_hash( $url ) {
		return hash( 'sha256', self::normalize_url( $url ) );
	}

	/**
	 * Normalize a URL for deduplication (strip fragment, lowercase host).
	 *
	 * Query strings are preserved because font CDNs encode variants there, but
	 * the fragment is dropped and the host is lowercased.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$url   = trim( (string) $url );
		$parts = wp_parse_url( $url );
		if ( false === $parts || empty( $parts['host'] ) ) {
			return $url;
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
		$host   = strtolower( $parts['host'] );
		$port   = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$path   = isset( $parts['path'] ) ? $parts['path'] : '';
		$query  = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		return $scheme . '://' . $host . $port . $path . $query;
	}

	/**
	 * Insert or update an asset record keyed by URL hash.
	 *
	 * @param array<string,mixed> $data Asset fields. Must include original_url.
	 * @return int Asset ID (0 on failure).
	 */
	public function upsert( array $data ) {
		global $wpdb;

		if ( empty( $data['original_url'] ) ) {
			return 0;
		}

		$url  = (string) $data['original_url'];
		$hash = self::url_hash( $url );
		$now  = current_time( 'mysql' );

		$existing = $this->find_by_hash( $hash );

		$origin = Url_Validator::normalize_host( $url );

		$fields = array(
			'original_url'     => $url,
			'origin'           => $origin,
			'asset_type'       => isset( $data['asset_type'] ) ? sanitize_key( $data['asset_type'] ) : self::TYPE_UNKNOWN,
			'source'           => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : '',
			'referencing_page' => isset( $data['referencing_page'] ) ? esc_url_raw( $data['referencing_page'] ) : null,
			'mime'             => isset( $data['mime'] ) ? substr( sanitize_text_field( $data['mime'] ), 0, 128 ) : '',
			'is_dynamic'       => ! empty( $data['is_dynamic'] ) ? 1 : 0,
			'last_discovered'  => $now,
			'updated_at'       => $now,
		);

		if ( $existing ) {
			// Preserve localization-related fields; refresh discovery metadata.
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Database::assets_table(),
				$fields,
				array( 'id' => $existing->id ),
				null,
				array( '%d' )
			);
			return (int) $existing->id;
		}

		$fields['url_hash']   = $hash;
		$fields['status']     = self::STATUS_DISCOVERED;
		$fields['created_at'] = $now;

		$wpdb->insert( Database::assets_table(), $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update arbitrary columns on an asset by ID.
	 *
	 * @param int                 $id   Asset ID.
	 * @param array<string,mixed> $data Columns to set.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql' );
		$result             = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::assets_table(),
			$data,
			array( 'id' => (int) $id )
		);
		return false !== $result;
	}

	/**
	 * Find an asset by its URL hash.
	 *
	 * @param string $hash URL hash.
	 * @return object|null
	 */
	public function find_by_hash( $hash ) {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE url_hash = %s", $hash ) );
	}

	/**
	 * Find an asset by URL.
	 *
	 * @param string $url URL.
	 * @return object|null
	 */
	public function find_by_url( $url ) {
		return $this->find_by_hash( self::url_hash( $url ) );
	}

	/**
	 * Get an asset by ID.
	 *
	 * @param int $id Asset ID.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) );
	}

	/**
	 * Delete an asset record by ID.
	 *
	 * @param int $id Asset ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->delete( Database::assets_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Query assets with filters and pagination.
	 *
	 * @param array<string,mixed> $args { search, type, origin, status, per_page, page, orderby, order }.
	 * @return array{items:object[],total:int,pages:int,page:int}
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$table = Database::assets_table();

		$defaults = array(
			'search'   => '',
			'type'     => '',
			'origin'   => '',
			'status'   => '',
			'per_page' => 20,
			'page'     => 1,
			'orderby'  => 'last_discovered',
			'order'    => 'DESC',
		);
		$args = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(original_url LIKE %s OR origin LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( '' !== $args['type'] ) {
			$where[]  = 'asset_type = %s';
			$params[] = sanitize_key( $args['type'] );
		}
		if ( '' !== $args['origin'] ) {
			$where[]  = 'origin = %s';
			$params[] = Url_Validator::normalize_host( $args['origin'] );
		}
		if ( '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		$where_sql = implode( ' AND ', $where );

		// Whitelist orderby/order to prevent injection via identifiers.
		$allowed_orderby = array( 'id', 'origin', 'asset_type', 'status', 'file_size', 'last_discovered', 'last_checked' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'last_discovered';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$page     = max( 1, (int) $args['page'] );
		$offset   = ( $page - 1 ) * $per_page;

		// Total count.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$total = (int) ( empty( $params ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) );

		// Page of results.
		$sql         = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$all_params  = array_merge( $params, array( $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$items = $wpdb->get_results( $wpdb->prepare( $sql, $all_params ) );

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
			'page'  => $page,
		);
	}

	/**
	 * Count assets grouped by status.
	 *
	 * @return array<string,int>
	 */
	public function counts_by_status() {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$table} GROUP BY status", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Count assets of a given type.
	 *
	 * @param string $type Asset type.
	 * @return int
	 */
	public function count_by_type( $type ) {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE asset_type = %s", sanitize_key( $type ) ) );
	}

	/**
	 * Total number of assets.
	 *
	 * @return int
	 */
	public function total() {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Distinct origins present in the inventory.
	 *
	 * @return string[]
	 */
	public function distinct_origins() {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_col( "SELECT DISTINCT origin FROM {$table} WHERE origin <> '' ORDER BY origin ASC" );
		return array_map( 'strval', (array) $rows );
	}

	/**
	 * Fetch all localized assets (used to rebuild front-end mappings).
	 *
	 * @return object[]
	 */
	public function localized_assets() {
		global $wpdb;
		$table = Database::assets_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s", self::STATUS_LOCALIZED ) );
		return is_array( $rows ) ? $rows : array();
	}
}
