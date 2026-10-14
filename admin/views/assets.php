<?php
/**
 * Asset inventory view.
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
$base    = admin_url( 'admin.php' );

$type_options = array(
	''         => __( 'All types', 'local-external-script-cacher' ),
	'font_css' => __( 'Font stylesheet', 'local-external-script-cacher' ),
	'font'     => __( 'Font file', 'local-external-script-cacher' ),
	'css'      => __( 'Stylesheet', 'local-external-script-cacher' ),
	'js'       => __( 'Script', 'local-external-script-cacher' ),
	'image'    => __( 'Image', 'local-external-script-cacher' ),
	'unknown'  => __( 'Other', 'local-external-script-cacher' ),
);
$status_options = array(
	''            => __( 'All statuses', 'local-external-script-cacher' ),
	'discovered'  => __( 'Discovered', 'local-external-script-cacher' ),
	'localized'   => __( 'Localized', 'local-external-script-cacher' ),
	'failed'      => __( 'Failed', 'local-external-script-cacher' ),
	'excluded'    => __( 'Excluded', 'local-external-script-cacher' ),
	'rolled_back' => __( 'Rolled back', 'local-external-script-cacher' ),
);
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Assets', 'local-external-script-cacher' ), __( 'Review discovered external resources and manage localization.', 'local-external-script-cacher' ) ); ?>

	<div class="lesc-js-feedback" role="status" aria-live="polite"></div>

	<form method="get" class="lesc-filter-bar">
		<input type="hidden" name="page" value="lesc-assets" />
		<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search URL or host…', 'local-external-script-cacher' ); ?>" />
		<select name="type">
			<?php foreach ( $type_options as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="status">
			<?php foreach ( $status_options as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="origin">
			<option value=""><?php esc_html_e( 'All origins', 'local-external-script-cacher' ); ?></option>
			<?php foreach ( $data['origins'] as $origin ) : ?>
				<option value="<?php echo esc_attr( $origin ); ?>" <?php selected( $filters['origin'], $origin ); ?>><?php echo esc_html( $origin ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'local-external-script-cacher' ); ?></button>
	</form>

	<?php if ( empty( $items ) ) : ?>
		<div class="lesc-card">
			<?php
			$ui->empty_state(
				__( 'No assets found', 'local-external-script-cacher' ),
				__( 'Run a scan to discover external resources, or adjust your filters.', 'local-external-script-cacher' ),
				'<button type="button" class="button button-primary lesc-js-scan">' . esc_html__( 'Scan Website', 'local-external-script-cacher' ) . '</button>'
			);
			?>
		</div>
	<?php else : ?>
		<div class="lesc-bulk-bar">
			<select class="lesc-js-bulk-action">
				<option value=""><?php esc_html_e( 'Bulk actions', 'local-external-script-cacher' ); ?></option>
				<option value="localize"><?php esc_html_e( 'Localize', 'local-external-script-cacher' ); ?></option>
				<option value="exclude"><?php esc_html_e( 'Exclude', 'local-external-script-cacher' ); ?></option>
				<option value="rollback"><?php esc_html_e( 'Roll back', 'local-external-script-cacher' ); ?></option>
				<option value="delete"><?php esc_html_e( 'Delete', 'local-external-script-cacher' ); ?></option>
			</select>
			<button type="button" class="button lesc-js-bulk-apply"><?php esc_html_e( 'Apply', 'local-external-script-cacher' ); ?></button>
			<span class="lesc-count"><?php echo esc_html( sprintf( /* translators: %s: total. */ __( '%s items', 'local-external-script-cacher' ), number_format_i18n( $result['total'] ) ) ); ?></span>
		</div>

		<table class="widefat striped lesc-table lesc-assets-table">
			<thead>
				<tr>
					<td class="check-column"><input type="checkbox" class="lesc-js-check-all" aria-label="<?php esc_attr_e( 'Select all', 'local-external-script-cacher' ); ?>" /></td>
					<th><?php esc_html_e( 'Resource', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Type', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Source', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Status', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Size', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Last checked', 'local-external-script-cacher' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'local-external-script-cacher' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $asset ) : ?>
					<tr data-asset-id="<?php echo esc_attr( $asset->id ); ?>">
						<th scope="row" class="check-column"><input type="checkbox" class="lesc-js-check" value="<?php echo esc_attr( $asset->id ); ?>" /></th>
						<td>
							<strong class="lesc-asset-host"><?php echo esc_html( $asset->origin ); ?></strong>
							<div class="lesc-asset-path"><?php echo esc_html( wp_parse_url( $asset->original_url, PHP_URL_PATH ) ); ?></div>
						</td>
						<td><?php echo esc_html( isset( $type_options[ $asset->asset_type ] ) ? $type_options[ $asset->asset_type ] : $asset->asset_type ); ?></td>
						<td><code><?php echo esc_html( $asset->source ); ?></code></td>
						<td><?php $ui->badge( $asset->status ); ?></td>
						<td><?php echo esc_html( $asset->file_size ? size_format( $asset->file_size ) : '—' ); ?></td>
						<td><?php echo esc_html( $ui->time( $asset->last_checked ) ); ?></td>
						<td class="lesc-row-actions">
							<button type="button" class="button-link lesc-js-details"><?php esc_html_e( 'Details', 'local-external-script-cacher' ); ?></button>
							<?php if ( 'font_css' === $asset->asset_type && in_array( $asset->status, array( 'discovered', 'failed', 'rolled_back' ), true ) ) : ?>
								<button type="button" class="button-link lesc-js-localize"><?php esc_html_e( 'Localize', 'local-external-script-cacher' ); ?></button>
							<?php endif; ?>
							<?php if ( 'localized' === $asset->status ) : ?>
								<button type="button" class="button-link lesc-js-test"><?php esc_html_e( 'Test', 'local-external-script-cacher' ); ?></button>
								<button type="button" class="button-link lesc-js-rollback"><?php esc_html_e( 'Roll back', 'local-external-script-cacher' ); ?></button>
							<?php endif; ?>
							<?php if ( 'excluded' === $asset->status ) : ?>
								<button type="button" class="button-link lesc-js-include"><?php esc_html_e( 'Re-include', 'local-external-script-cacher' ); ?></button>
							<?php else : ?>
								<button type="button" class="button-link lesc-js-exclude"><?php esc_html_e( 'Exclude', 'local-external-script-cacher' ); ?></button>
							<?php endif; ?>
							<button type="button" class="button-link lesc-danger lesc-js-delete"><?php esc_html_e( 'Delete', 'local-external-script-cacher' ); ?></button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php
		$ui->pagination(
			$result['page'],
			$result['pages'],
			array(
				'page'   => 'lesc-assets',
				's'      => $filters['search'],
				'type'   => $filters['type'],
				'status' => $filters['status'],
				'origin' => $filters['origin'],
			)
		);
		?>
	<?php endif; ?>

	<div class="lesc-inspector" id="lesc-inspector" hidden aria-hidden="true">
		<div class="lesc-inspector__panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Asset details', 'local-external-script-cacher' ); ?>">
			<div class="lesc-inspector__head">
				<h2><?php esc_html_e( 'Asset details', 'local-external-script-cacher' ); ?></h2>
				<button type="button" class="button-link lesc-js-inspector-close" aria-label="<?php esc_attr_e( 'Close', 'local-external-script-cacher' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
			</div>
			<div class="lesc-inspector__body lesc-js-inspector-body"></div>
		</div>
	</div>
</div>
