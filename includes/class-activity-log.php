<?php
/**
 * Structured activity log.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Records sanitized operational events. Deliberately never stores secrets,
 * authorization headers, cookies, sensitive query parameters or full remote
 * response bodies.
 */
final class Activity_Log {

	const SEVERITY_ERROR   = 'error';
	const SEVERITY_WARNING = 'warning';
	const SEVERITY_INFO    = 'info';
	const SEVERITY_DEBUG   = 'debug';

	/**
	 * Severity rank for log-level filtering.
	 *
	 * @var array<string,int>
	 */
	private static $rank = array(
		'error'   => 40,
		'warning' => 30,
		'info'    => 20,
		'debug'   => 10,
	);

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
	 * Record an event, honouring the configured log level.
	 *
	 * @param string              $event_type Machine event type (e.g. scan.completed).
	 * @param string              $message    Human-readable message.
	 * @param string              $severity   Severity constant.
	 * @param int                 $asset_id   Related asset ID (0 for none).
	 * @param array<string,mixed> $context    Extra sanitized context.
	 * @return void
	 */
	public function log( $event_type, $message, $severity = self::SEVERITY_INFO, $asset_id = 0, array $context = array() ) {
		global $wpdb;

		$configured = $this->plugin->settings()->get( 'log_level' );
		$min        = isset( self::$rank[ $configured ] ) ? self::$rank[ $configured ] : self::$rank['info'];
		$this_rank  = isset( self::$rank[ $severity ] ) ? self::$rank[ $severity ] : self::$rank['info'];

		if ( $this_rank < $min ) {
			return;
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::logs_table(),
			array(
				'created_at' => current_time( 'mysql' ),
				'event_type' => substr( sanitize_key( $event_type ), 0, 64 ),
				'severity'   => isset( self::$rank[ $severity ] ) ? $severity : self::SEVERITY_INFO,
				'asset_id'   => (int) $asset_id,
				'message'    => $this->redact( (string) $message ),
				'context'    => wp_json_encode( $this->sanitize_context( $context ) ),
			)
		);
	}

	/**
	 * Convenience: info.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param int    $asset_id   Asset ID.
	 * @param array  $context    Context.
	 * @return void
	 */
	public function info( $event_type, $message, $asset_id = 0, array $context = array() ) {
		$this->log( $event_type, $message, self::SEVERITY_INFO, $asset_id, $context );
	}

	/**
	 * Convenience: warning.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param int    $asset_id   Asset ID.
	 * @param array  $context    Context.
	 * @return void
	 */
	public function warning( $event_type, $message, $asset_id = 0, array $context = array() ) {
		$this->log( $event_type, $message, self::SEVERITY_WARNING, $asset_id, $context );
	}

	/**
	 * Convenience: error.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param int    $asset_id   Asset ID.
	 * @param array  $context    Context.
	 * @return void
	 */
	public function error( $event_type, $message, $asset_id = 0, array $context = array() ) {
		$this->log( $event_type, $message, self::SEVERITY_ERROR, $asset_id, $context );
	}

	/**
	 * Query log entries with filters and pagination.
	 *
	 * @param array<string,mixed> $args { search, severity, event_type, per_page, page }.
	 * @return array{items:object[],total:int,pages:int,page:int}
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$table = Database::logs_table();

		$defaults = array(
			'search'     => '',
			'severity'   => '',
			'event_type' => '',
			'per_page'   => 25,
			'page'       => 1,
		);
		$args = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(message LIKE %s OR event_type LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( '' !== $args['severity'] ) {
			$where[]  = 'severity = %s';
			$params[] = sanitize_key( $args['severity'] );
		}
		if ( '' !== $args['event_type'] ) {
			$where[]  = 'event_type = %s';
			$params[] = sanitize_key( $args['event_type'] );
		}

		$where_sql = implode( ' AND ', $where );
		$per_page  = max( 1, min( 200, (int) $args['per_page'] ) );
		$page      = max( 1, (int) $args['page'] );
		$offset    = ( $page - 1 ) * $per_page;

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$total = (int) ( empty( $params ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) );

		$sql        = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$all_params = array_merge( $params, array( $per_page, $offset ) );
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
	 * Delete entries older than the configured retention period.
	 *
	 * @return int Rows deleted.
	 */
	public function purge_expired() {
		global $wpdb;
		$days   = $this->plugin->settings()->get_int( 'log_retention_days' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table  = Database::logs_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Sanitize a context array for safe storage (shallow, redacting values).
	 *
	 * @param array<string,mixed> $context Context.
	 * @return array<string,mixed>
	 */
	private function sanitize_context( array $context ) {
		$out    = array();
		$banned = array( 'authorization', 'cookie', 'cookies', 'password', 'secret', 'token', 'api_key', 'apikey', 'set-cookie' );
		foreach ( $context as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( in_array( $key, $banned, true ) ) {
				continue;
			}
			if ( is_scalar( $value ) ) {
				$out[ $key ] = $this->redact( (string) $value );
			} elseif ( is_array( $value ) ) {
				$out[ $key ] = array_map(
					function ( $v ) {
						return is_scalar( $v ) ? $this->redact( (string) $v ) : '';
					},
					$value
				);
			}
		}
		return $out;
	}

	/**
	 * Redact obvious secrets from a free-text string (query credentials, etc.).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function redact( $text ) {
		$text = substr( $text, 0, 2000 );
		// Redact common credential query params.
		$text = preg_replace( '/([?&](?:access_token|token|key|api_key|apikey|signature|sig|password|secret)=)[^&\s]+/i', '$1[redacted]', $text );
		// Redact userinfo in URLs.
		$text = preg_replace( '#(https?://)[^/@\s]+:[^/@\s]+@#i', '$1[redacted]@', $text );
		return (string) $text;
	}
}
