<?php
/**
 * Overview dashboard view.
 *
 * @package LESC
 *
 * @var \LESC\Admin\Ui $ui
 * @var array          $data
 */

defined( 'ABSPATH' ) || exit;

$scan_url      = admin_url( 'admin.php?page=lesc-scanner' );
$assets_url    = admin_url( 'admin.php?page=lesc-assets' );
$scan_state    = $data['scan_state'];
$last_scan     = ! empty( $scan_state['finished'] ) ? $ui->time( $scan_state['finished'] ) : __( 'Never', 'local-external-script-cacher' );
$header_action = sprintf(
	'<button type="button" class="button button-primary lesc-js-scan" data-scope="%1$s">%2$s</button> <a href="%3$s" class="button">%4$s</a>',
	esc_attr( $data['settings']->get( 'default_scan_scope' ) ),
	esc_html__( 'Scan Website', 'local-external-script-cacher' ),
	esc_url( $assets_url ),
	esc_html__( 'View Assets', 'local-external-script-cacher' )
);
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Local External Script Cacher', 'local-external-script-cacher' ), __( 'GDPR-friendly font & script localizer — discover, localize and monitor external assets.', 'local-external-script-cacher' ), $header_action ); ?>

	<?php $ui->compliance_notice(); ?>

	<div class="lesc-js-feedback" role="status" aria-live="polite"></div>

	<div class="lesc-metrics">
		<?php
		$ui->metric( __( 'External resources', 'local-external-script-cacher' ), number_format_i18n( $data['total'] ) );
		$ui->metric( __( 'Fonts detected', 'local-external-script-cacher' ), number_format_i18n( $data['fonts'] ) );
		$ui->metric( __( 'Localized', 'local-external-script-cacher' ), number_format_i18n( $data['localized'] ) );
		$ui->metric( __( 'Need attention', 'local-external-script-cacher' ), number_format_i18n( $data['attention'] ) );
		$ui->metric( __( 'Storage used', 'local-external-script-cacher' ), size_format( $data['storage'], 1 ) );
		?>
	</div>

	<div class="lesc-grid lesc-grid--2">
		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Privacy & localization status', 'local-external-script-cacher' ); ?></h2>
			<table class="lesc-kv">
				<tr>
					<th><?php esc_html_e( 'Scanner status', 'local-external-script-cacher' ); ?></th>
					<td><?php $ui->badge( 'success' === $scan_state['status'] ? 'passed' : ( 'scan_failed' === $scan_state['status'] ? 'error' : 'info' ), ucwords( str_replace( '_', ' ', $scan_state['status'] ) ) ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Font localization', 'local-external-script-cacher' ); ?></th>
					<td><?php $ui->badge( $data['settings']->get_bool( 'font_localization' ) ? 'success' : 'muted', $data['settings']->get_bool( 'font_localization' ) ? __( 'Enabled', 'local-external-script-cacher' ) : __( 'Disabled', 'local-external-script-cacher' ) ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Script policy', 'local-external-script-cacher' ); ?></th>
					<td><?php echo esc_html( 'detect_only' === $data['settings']->get( 'script_policy' ) ? __( 'Detect only', 'local-external-script-cacher' ) : __( 'Allowlist', 'local-external-script-cacher' ) ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Last successful scan', 'local-external-script-cacher' ); ?></th>
					<td><?php echo esc_html( $last_scan ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Excluded by policy', 'local-external-script-cacher' ); ?></th>
					<td><?php echo esc_html( number_format_i18n( isset( $data['counts']['excluded'] ) ? $data['counts']['excluded'] : 0 ) ); ?></td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Quick actions', 'local-external-script-cacher' ); ?></h2>
			<ul class="lesc-actions-list">
				<li><button type="button" class="button lesc-js-scan" data-scope="<?php echo esc_attr( $data['settings']->get( 'default_scan_scope' ) ); ?>"><?php esc_html_e( 'Start a scan', 'local-external-script-cacher' ); ?></button></li>
				<li><a class="button" href="<?php echo esc_url( $assets_url ); ?>"><?php esc_html_e( 'Review discovered assets', 'local-external-script-cacher' ); ?></a></li>
				<li><a class="button" href="<?php echo esc_url( add_query_arg( 'status', 'failed', $assets_url ) ); ?>"><?php esc_html_e( 'Review failed resources', 'local-external-script-cacher' ); ?></a></li>
				<li><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=lesc-settings' ) ); ?>"><?php esc_html_e( 'Open configuration', 'local-external-script-cacher' ); ?></a></li>
			</ul>
		</div>
	</div>

	<div class="lesc-card">
		<h2 class="lesc-card__title"><?php esc_html_e( 'Recent activity', 'local-external-script-cacher' ); ?></h2>
		<?php if ( empty( $data['recent_logs'] ) ) : ?>
			<?php $ui->empty_state( __( 'No activity yet', 'local-external-script-cacher' ), __( 'Run a scan to begin discovering external assets.', 'local-external-script-cacher' ) ); ?>
		<?php else : ?>
			<table class="widefat striped lesc-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'When', 'local-external-script-cacher' ); ?></th>
						<th><?php esc_html_e( 'Event', 'local-external-script-cacher' ); ?></th>
						<th><?php esc_html_e( 'Severity', 'local-external-script-cacher' ); ?></th>
						<th><?php esc_html_e( 'Message', 'local-external-script-cacher' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['recent_logs'] as $log ) : ?>
						<tr>
							<td><?php echo esc_html( $ui->time( $log->created_at ) ); ?></td>
							<td><code><?php echo esc_html( $log->event_type ); ?></code></td>
							<td><?php $ui->badge( $log->severity ); ?></td>
							<td><?php echo esc_html( $log->message ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=lesc-logs' ) ); ?>"><?php esc_html_e( 'View all activity logs', 'local-external-script-cacher' ); ?></a></p>
		<?php endif; ?>
	</div>
</div>
