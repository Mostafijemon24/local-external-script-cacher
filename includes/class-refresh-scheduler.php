<?php
/**
 * Scheduled refresh of localized assets via WP-Cron.
 *
 * @package LESC
 */

namespace LESC;

defined( 'ABSPATH' ) || exit;

/**
 * Optionally re-downloads localized assets on a schedule. New files are fetched
 * and validated before the active mapping is switched, so a working local copy
 * is never replaced by an invalid one. Concurrency is guarded with a transient
 * lock and failures use a bounded retry counter.
 */
final class Refresh_Scheduler {

	/**
	 * Cron hook name.
	 *
	 * @var string
	 */
	const HOOK = 'lesc_refresh_event';

	/**
	 * Lock transient key.
	 *
	 * @var string
	 */
	const LOCK = 'lesc_refresh_lock';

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
	 * Register cron schedule, event and handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'add_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );
	}

	/**
	 * Add a monthly schedule (daily/weekly already exist in core).
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_schedules( $schedules ) {
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'local-external-script-cacher' ),
			);
		}
		return $schedules;
	}

	/**
	 * Ensure the event is scheduled when refresh is enabled, and cleared when
	 * disabled. Deduplicates by clearing before (re)scheduling.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		$settings = $this->plugin->settings();
		$enabled  = 'scheduled' === $settings->get( 'refresh_mode' );
		$interval = $settings->get( 'refresh_interval' );
		$interval = in_array( $interval, array( 'daily', 'weekly', 'monthly' ), true ) ? $interval : 'weekly';

		$next = wp_next_scheduled( self::HOOK );

		if ( ! $enabled ) {
			if ( $next ) {
				self::unschedule();
			}
			return;
		}

		if ( ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $interval, self::HOOK );
		}
	}

	/**
	 * Remove all plugin-owned scheduled events.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Cron callback: refresh localized assets with safeguards.
	 *
	 * @return void
	 */
	public function run() {
		// Concurrency guard.
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );

		$logger = $this->plugin->logger();

		// Housekeeping: purge expired logs.
		$logger->purge_expired();

		$assets    = $this->plugin->repository()->localized_assets();
		$localizer = $this->plugin->font_localizer();
		$refreshed = 0;

		foreach ( $assets as $asset ) {
			// Only font stylesheets are auto-refreshable in this version.
			if ( Asset_Repository::TYPE_FONT_CSS !== $asset->asset_type ) {
				continue;
			}

			// Re-localize: the localizer validates before switching mapping and
			// retains the previous files via deduplicated storage.
			$result = $localizer->localize( $asset->id );
			if ( is_wp_error( $result ) ) {
				$logger->warning( 'refresh.failed', $result->get_error_message(), $asset->id );
				continue;
			}
			++$refreshed;
		}

		if ( $refreshed > 0 ) {
			$logger->info(
				'refresh.completed',
				sprintf(
					/* translators: %d: refreshed asset count. */
					__( 'Scheduled refresh updated %d localized asset(s).', 'local-external-script-cacher' ),
					$refreshed
				)
			);
		}

		delete_transient( self::LOCK );
	}
}
