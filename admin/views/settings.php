<?php
/**
 * Settings view (WordPress Settings API).
 *
 * @package LESC
 *
 * @var \LESC\Admin\Ui $ui
 * @var array          $data
 */

defined( 'ABSPATH' ) || exit;

$settings = $data['settings'];
$option   = \LESC\Settings::OPTION;
$name     = static function ( $key ) use ( $option ) {
	return esc_attr( $option . '[' . $key . ']' );
};
$formats  = $settings->get_array( 'font_formats' );
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Settings', 'local-external-script-cacher' ), __( 'Configure scanning, localization, storage, refresh and diagnostics.', 'local-external-script-cacher' ) ); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( \LESC\Settings::GROUP ); ?>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'General', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Scanning', 'local-external-script-cacher' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $name( 'scanning_enabled' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="1" <?php checked( $settings->get_bool( 'scanning_enabled' ) ); ?> /> <?php esc_html_e( 'Enable the asset scanner', 'local-external-script-cacher' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="lesc-scope"><?php esc_html_e( 'Default scan scope', 'local-external-script-cacher' ); ?></label></th>
					<td>
						<select id="lesc-scope" name="<?php echo $name( 'default_scan_scope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
							<option value="home" <?php selected( $settings->get( 'default_scan_scope' ), 'home' ); ?>><?php esc_html_e( 'Home page only', 'local-external-script-cacher' ); ?></option>
							<option value="front" <?php selected( $settings->get( 'default_scan_scope' ), 'front' ); ?>><?php esc_html_e( 'Home + front page', 'local-external-script-cacher' ); ?></option>
							<option value="list" <?php selected( $settings->get( 'default_scan_scope' ), 'list' ); ?>><?php esc_html_e( 'Sample of pages & posts', 'local-external-script-cacher' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Admin notices', 'local-external-script-cacher' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $name( 'admin_notices' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="1" <?php checked( $settings->get_bool( 'admin_notices' ) ); ?> /> <?php esc_html_e( 'Show admin notices', 'local-external-script-cacher' ); ?></label></td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Fonts', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Font localization', 'local-external-script-cacher' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $name( 'font_localization' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="1" <?php checked( $settings->get_bool( 'font_localization' ) ); ?> /> <?php esc_html_e( 'Allow localizing approved font stylesheets', 'local-external-script-cacher' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Supported formats', 'local-external-script-cacher' ); ?></th>
					<td>
						<?php foreach ( array( 'woff2', 'woff', 'ttf', 'otf', 'eot' ) as $fmt ) : ?>
							<label class="lesc-inline"><input type="checkbox" name="<?php echo esc_attr( $option . '[font_formats][]' ); ?>" value="<?php echo esc_attr( $fmt ); ?>" <?php checked( in_array( $fmt, $formats, true ) ); ?> /> <?php echo esc_html( strtoupper( $fmt ) ); ?></label>
						<?php endforeach; ?>
					</td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Scripts & Styles', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Script policy', 'local-external-script-cacher' ); ?></th>
					<td>
						<select name="<?php echo $name( 'script_policy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
							<option value="detect_only" <?php selected( $settings->get( 'script_policy' ), 'detect_only' ); ?>><?php esc_html_e( 'Detect only (recommended)', 'local-external-script-cacher' ); ?></option>
							<option value="allowlist" <?php selected( $settings->get( 'script_policy' ), 'allowlist' ); ?>><?php esc_html_e( 'Allowlist approved static scripts', 'local-external-script-cacher' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Executable scripts are never downloaded or localized automatically.', 'local-external-script-cacher' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Localize external stylesheets', 'local-external-script-cacher' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $name( 'style_localization' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="1" <?php checked( $settings->get_bool( 'style_localization' ) ); ?> /> <?php esc_html_e( 'Experimental — resolve supported CSS dependencies before localizing', 'local-external-script-cacher' ); ?></label></td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Storage', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="lesc-maxbytes"><?php esc_html_e( 'Maximum asset size (bytes)', 'local-external-script-cacher' ); ?></label></th>
					<td><input type="number" id="lesc-maxbytes" min="1024" step="1024" name="<?php echo $name( 'max_asset_bytes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $settings->get_int( 'max_asset_bytes' ) ); ?>" class="regular-text" /> <span class="description"><?php echo esc_html( size_format( $settings->get_int( 'max_asset_bytes' ) ) ); ?></span></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Rolled-back assets', 'local-external-script-cacher' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $name( 'retain_rolled_back' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="1" <?php checked( $settings->get_bool( 'retain_rolled_back' ) ); ?> /> <?php esc_html_e( 'Retain managed files after rollback', 'local-external-script-cacher' ); ?></label></td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Refresh', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Refresh mode', 'local-external-script-cacher' ); ?></th>
					<td>
						<select name="<?php echo $name( 'refresh_mode' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
							<option value="manual" <?php selected( $settings->get( 'refresh_mode' ), 'manual' ); ?>><?php esc_html_e( 'Manual', 'local-external-script-cacher' ); ?></option>
							<option value="scheduled" <?php selected( $settings->get( 'refresh_mode' ), 'scheduled' ); ?>><?php esc_html_e( 'Scheduled (WP-Cron)', 'local-external-script-cacher' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Interval', 'local-external-script-cacher' ); ?></th>
					<td>
						<select name="<?php echo $name( 'refresh_interval' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
							<option value="daily" <?php selected( $settings->get( 'refresh_interval' ), 'daily' ); ?>><?php esc_html_e( 'Daily', 'local-external-script-cacher' ); ?></option>
							<option value="weekly" <?php selected( $settings->get( 'refresh_interval' ), 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'local-external-script-cacher' ); ?></option>
							<option value="monthly" <?php selected( $settings->get( 'refresh_interval' ), 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'local-external-script-cacher' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lesc-retries"><?php esc_html_e( 'Max retries', 'local-external-script-cacher' ); ?></label></th>
					<td><input type="number" id="lesc-retries" min="0" max="10" name="<?php echo $name( 'refresh_max_retries' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $settings->get_int( 'refresh_max_retries' ) ); ?>" /></td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Privacy & Diagnostics', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Logging level', 'local-external-script-cacher' ); ?></th>
					<td>
						<select name="<?php echo $name( 'log_level' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
							<?php foreach ( array( 'error', 'warning', 'info', 'debug' ) as $level ) : ?>
								<option value="<?php echo esc_attr( $level ); ?>" <?php selected( $settings->get( 'log_level' ), $level ); ?>><?php echo esc_html( ucfirst( $level ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lesc-retention"><?php esc_html_e( 'Log retention (days)', 'local-external-script-cacher' ); ?></label></th>
					<td><input type="number" id="lesc-retention" min="1" max="365" name="<?php echo $name( 'log_retention_days' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $settings->get_int( 'log_retention_days' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Telemetry', 'local-external-script-cacher' ); ?></th>
					<td><p class="description"><?php esc_html_e( 'This plugin sends no telemetry and contacts no external service beyond the asset hosts you approve.', 'local-external-script-cacher' ); ?></p></td>
				</tr>
			</table>
		</div>

		<div class="lesc-card">
			<h2 class="lesc-card__title"><?php esc_html_e( 'Advanced', 'local-external-script-cacher' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="lesc-timeout"><?php esc_html_e( 'Request timeout (seconds)', 'local-external-script-cacher' ); ?></label></th>
					<td><input type="number" id="lesc-timeout" min="3" max="60" name="<?php echo $name( 'request_timeout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $settings->get_int( 'request_timeout' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="lesc-maxurls"><?php esc_html_e( 'Max pages per scan', 'local-external-script-cacher' ); ?></label></th>
					<td><input type="number" id="lesc-maxurls" min="1" max="200" name="<?php echo $name( 'scan_max_urls' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="<?php echo esc_attr( $settings->get_int( 'scan_max_urls' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Debug mode', 'local-external-script-cacher' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $name( 'debug_mode' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" value="1" <?php checked( $settings->get_bool( 'debug_mode' ) ); ?> /> <?php esc_html_e( 'Enable verbose diagnostics', 'local-external-script-cacher' ); ?></label></td>
				</tr>
			</table>
		</div>

		<?php submit_button( __( 'Save settings', 'local-external-script-cacher' ) ); ?>
	</form>
</div>
