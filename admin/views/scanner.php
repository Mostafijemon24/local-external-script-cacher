<?php
/**
 * Asset scanner view.
 *
 * @package LESC
 *
 * @var \LESC\Admin\Ui $ui
 * @var array          $data
 */

defined( 'ABSPATH' ) || exit;

$state = $data['state'];
$scope = $data['settings']->get( 'default_scan_scope' );
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Asset Scanner', 'local-external-script-cacher' ), __( 'Fetch your site’s rendered pages and discover external references.', 'local-external-script-cacher' ) ); ?>

	<div class="lesc-js-feedback" role="status" aria-live="polite"></div>

	<div class="lesc-card">
		<h2 class="lesc-card__title"><?php esc_html_e( 'Run a scan', 'local-external-script-cacher' ); ?></h2>
		<div class="lesc-scan-controls">
			<label for="lesc-scan-scope"><?php esc_html_e( 'Scope', 'local-external-script-cacher' ); ?></label>
			<select id="lesc-scan-scope">
				<option value="home" <?php selected( $scope, 'home' ); ?>><?php esc_html_e( 'Home page only', 'local-external-script-cacher' ); ?></option>
				<option value="front" <?php selected( $scope, 'front' ); ?>><?php esc_html_e( 'Home + front page', 'local-external-script-cacher' ); ?></option>
				<option value="list" <?php selected( $scope, 'list' ); ?>><?php esc_html_e( 'Sample of pages & posts', 'local-external-script-cacher' ); ?></option>
			</select>
			<button type="button" class="button button-primary lesc-js-scan" id="lesc-run-scan"><?php esc_html_e( 'Start scan', 'local-external-script-cacher' ); ?></button>
			<span class="spinner lesc-scan-spinner"></span>
		</div>
		<p class="description">
			<?php esc_html_e( 'The scanner does not execute JavaScript, so assets injected at runtime by scripts cannot be discovered here. Only a bounded set of your own pages is fetched.', 'local-external-script-cacher' ); ?>
		</p>
	</div>

	<div class="lesc-card">
		<h2 class="lesc-card__title"><?php esc_html_e( 'Last scan', 'local-external-script-cacher' ); ?></h2>
		<table class="lesc-kv">
			<tr>
				<th><?php esc_html_e( 'Status', 'local-external-script-cacher' ); ?></th>
				<td class="lesc-js-scan-status"><?php echo esc_html( ucwords( str_replace( '_', ' ', $state['status'] ) ) ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Finished', 'local-external-script-cacher' ); ?></th>
				<td><?php echo esc_html( $state['finished'] ? $ui->time( $state['finished'] ) : '—' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Duration', 'local-external-script-cacher' ); ?></th>
				<td><?php echo esc_html( $state['duration'] ? $state['duration'] . 's' : '—' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Pages scanned', 'local-external-script-cacher' ); ?></th>
				<td class="lesc-js-scan-scanned"><?php echo esc_html( number_format_i18n( (int) $state['scanned'] ) ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'References discovered', 'local-external-script-cacher' ); ?></th>
				<td class="lesc-js-scan-discovered"><?php echo esc_html( number_format_i18n( (int) $state['discovered'] ) ); ?></td>
			</tr>
		</table>

		<?php if ( ! empty( $state['limitations'] ) ) : ?>
			<div class="lesc-notice lesc-notice--warning" role="note">
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<div>
					<strong><?php esc_html_e( 'Scan limitations', 'local-external-script-cacher' ); ?></strong>
					<ul class="lesc-bullets">
						<?php foreach ( $state['limitations'] as $limit ) : ?>
							<li><?php echo esc_html( $limit ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>
		<?php endif; ?>

		<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=lesc-assets' ) ); ?>"><?php esc_html_e( 'View discovered assets', 'local-external-script-cacher' ); ?></a></p>
	</div>
</div>
