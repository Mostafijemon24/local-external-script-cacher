<?php
/**
 * Diagnostics view.
 *
 * @package LESC
 *
 * @var \LESC\Admin\Ui $ui
 * @var array          $data
 */

defined( 'ABSPATH' ) || exit;

$checks  = $data['checks'];
$storage = $data['storage'];

// Build a sanitized diagnostic export (no secrets).
$export = array();
foreach ( $checks as $c ) {
	$export[ $c['label'] ] = $c['status'] . ' — ' . $c['value'];
}
$export_text = wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Diagnostics', 'local-external-script-cacher' ), __( 'Environment and configuration checks. No secrets are exposed.', 'local-external-script-cacher' ) ); ?>

	<div class="lesc-card">
		<table class="widefat striped lesc-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Check', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Status', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Value', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Recommendation', 'local-external-script-cacher' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $checks as $check ) : ?>
					<tr>
						<td><?php echo esc_html( $check['label'] ); ?></td>
						<td><?php $ui->badge( $check['status'] ); ?></td>
						<td><?php echo esc_html( $check['value'] ); ?></td>
						<td><?php echo '' !== $check['hint'] ? esc_html( $check['hint'] ) : '<span class="lesc-muted">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="lesc-card">
		<h2 class="lesc-card__title"><?php esc_html_e( 'Managed storage', 'local-external-script-cacher' ); ?></h2>
		<table class="lesc-kv">
			<tr>
				<th><?php esc_html_e( 'Directory (path)', 'local-external-script-cacher' ); ?></th>
				<td><code><?php echo esc_html( $storage['dir'] ); ?></code></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Usage', 'local-external-script-cacher' ); ?></th>
				<td><?php echo esc_html( size_format( $storage['usage'], 1 ) ); ?></td>
			</tr>
		</table>
	</div>

	<div class="lesc-card">
		<h2 class="lesc-card__title"><?php esc_html_e( 'Sanitized diagnostic export', 'local-external-script-cacher' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Copy this when reporting an issue. It contains no secrets or server internals.', 'local-external-script-cacher' ); ?></p>
		<textarea readonly rows="10" class="large-text code"><?php echo esc_textarea( $export_text ); ?></textarea>
	</div>
</div>
