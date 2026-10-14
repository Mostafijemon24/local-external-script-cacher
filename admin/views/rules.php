<?php
/**
 * Rules & exclusions view.
 *
 * @package LESC
 *
 * @var \LESC\Admin\Ui      $ui
 * @var array               $data
 */

defined( 'ABSPATH' ) || exit;

$settings = $data['settings'];
$to_lines = static function ( $list ) {
	return esc_textarea( implode( "\n", (array) $list ) );
};
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
$updated = isset( $_GET['updated'] );
?>
<div class="wrap lesc-wrap">
	<?php $ui->header( __( 'Rules & Exclusions', 'local-external-script-cacher' ), __( 'Control which origins are approved and which resources are excluded from localization.', 'local-external-script-cacher' ) ); ?>

	<?php if ( $updated ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rules saved.', 'local-external-script-cacher' ); ?></p></div>
	<?php endif; ?>

	<div class="lesc-notice lesc-notice--info" role="note">
		<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
		<p><?php esc_html_e( 'Precedence: an explicit exclusion always wins. A resource is eligible only when its host is approved for its type AND it is not matched by any exclusion. Host matching is exact — substrings are never treated as a match.', 'local-external-script-cacher' ); ?></p>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lesc-card">
		<?php wp_nonce_field( 'lesc_save_rules' ); ?>
		<input type="hidden" name="action" value="lesc_save_rules" />

		<h2 class="lesc-card__title"><?php esc_html_e( 'Font providers', 'local-external-script-cacher' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Approved hosts whose font stylesheets and files may be downloaded. One host per line.', 'local-external-script-cacher' ); ?></p>
		<textarea name="approved_font_hosts" rows="4" class="large-text code" placeholder="fonts.googleapis.com"><?php echo $to_lines( $settings->get_array( 'approved_font_hosts' ) ); ?></textarea>

		<h2 class="lesc-card__title"><?php esc_html_e( 'Script policy', 'local-external-script-cacher' ); ?></h2>
		<fieldset>
			<label><input type="radio" name="script_policy" value="detect_only" <?php checked( $settings->get( 'script_policy' ), 'detect_only' ); ?> /> <?php esc_html_e( 'Detect only (recommended) — inventory scripts but never localize them.', 'local-external-script-cacher' ); ?></label><br />
			<label><input type="radio" name="script_policy" value="allowlist" <?php checked( $settings->get( 'script_policy' ), 'allowlist' ); ?> /> <?php esc_html_e( 'Allowlist — permit evaluation of approved static script hosts only.', 'local-external-script-cacher' ); ?></label>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Approved script hosts (used only under the allowlist policy). One host per line.', 'local-external-script-cacher' ); ?></p>
		<textarea name="script_allowed_hosts" rows="3" class="large-text code"><?php echo $to_lines( $settings->get_array( 'script_allowed_hosts' ) ); ?></textarea>

		<h2 class="lesc-card__title"><?php esc_html_e( 'Exclusions', 'local-external-script-cacher' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Excluded origins (hosts). Resources from these hosts are never localized. One host per line.', 'local-external-script-cacher' ); ?></p>
		<textarea name="excluded_origins" rows="3" class="large-text code"><?php echo $to_lines( $settings->get_array( 'excluded_origins' ) ); ?></textarea>

		<p class="description"><?php esc_html_e( 'Excluded URLs or patterns. Use * as a wildcard. One entry per line.', 'local-external-script-cacher' ); ?></p>
		<textarea name="excluded_urls" rows="3" class="large-text code" placeholder="https://example.com/dynamic/*"><?php echo $to_lines( $settings->get_array( 'excluded_urls' ) ); ?></textarea>

		<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save rules', 'local-external-script-cacher' ); ?></button></p>
	</form>
</div>
