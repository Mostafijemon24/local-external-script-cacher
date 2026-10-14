<?php
/**
 * Activity logs view.
 *
 * @package LESC
 *
 * @var \LESC\Admin\Ui $ui
 * @var array          $data
 */

defined( 'ABSPATH' ) || exit;

$result  = $data['result'];
$filters = $data['filters'];
$items   = $result['items'];

$severities = array(
	''        => __( 'All severities', 'local-external-script-cacher' ),
	'error'   => __( 'Error', 'local-external-script-cacher' ),
	'warning' => __( 'Warning', 'local-external-script-cacher' ),
	'info'    => __( 'Info', 'local-external-script-cacher' ),
	'debug'   => __( 'Debug', 'local-external-script-cacher' ),
);
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Activity Logs', 'local-external-script-cacher' ), __( 'Sanitized operational events. Secrets and response bodies are never logged.', 'local-external-script-cacher' ) ); ?>

	<form method="get" class="lesc-filter-bar">
		<input type="hidden" name="page" value="lesc-logs" />
		<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search messages…', 'local-external-script-cacher' ); ?>" />
		<select name="severity">
			<?php foreach ( $severities as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['severity'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'local-external-script-cacher' ); ?></button>
	</form>

	<?php if ( empty( $items ) ) : ?>
		<div class="lesc-card">
			<?php $ui->empty_state( __( 'No log entries', 'local-external-script-cacher' ), __( 'Operational events will appear here as you scan and localize assets.', 'local-external-script-cacher' ) ); ?>
		</div>
	<?php else : ?>
		<table class="widefat striped lesc-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Timestamp', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Event', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Severity', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Asset', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Message', 'local-external-script-cacher' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $log ) : ?>
					<tr>
						<td title="<?php echo esc_attr( $log->created_at ); ?>"><?php echo esc_html( $ui->time( $log->created_at ) ); ?></td>
						<td><code><?php echo esc_html( $log->event_type ); ?></code></td>
						<td><?php $ui->badge( $log->severity ); ?></td>
						<td><?php echo $log->asset_id ? esc_html( '#' . $log->asset_id ) : '<span class="lesc-muted">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td><?php echo esc_html( $log->message ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php $ui->pagination( $result['page'], $result['pages'], array( 'page' => 'lesc-logs', 's' => $filters['search'], 'severity' => $filters['severity'] ) ); ?>
	<?php endif; ?>
</div>
