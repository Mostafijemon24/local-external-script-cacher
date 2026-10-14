<?php
/**
 * Shared, reusable admin UI components.
 *
 * @package LESC
 */

namespace LESC\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Small, escape-safe helpers that render the plugin's reusable UI primitives
 * (page headers, status badges, metric cards, copyable fields, empty states).
 * All methods escape their own output.
 */
final class Ui {

	/**
	 * Map a status key to a badge CSS modifier and label.
	 *
	 * @param string $status Status key.
	 * @return array{0:string,1:string} [ modifier, label ]
	 */
	public function status_meta( $status ) {
		$map = array(
			'discovered'   => array( 'neutral', __( 'Discovered', 'local-external-script-cacher' ) ),
			'localizing'   => array( 'info', __( 'Localizing', 'local-external-script-cacher' ) ),
			'localized'    => array( 'success', __( 'Localized', 'local-external-script-cacher' ) ),
			'failed'       => array( 'error', __( 'Failed', 'local-external-script-cacher' ) ),
			'excluded'     => array( 'muted', __( 'Excluded', 'local-external-script-cacher' ) ),
			'rolled_back'  => array( 'warning', __( 'Rolled back', 'local-external-script-cacher' ) ),
			// Diagnostics statuses.
			'passed'       => array( 'success', __( 'Passed', 'local-external-script-cacher' ) ),
			'warning'      => array( 'warning', __( 'Warning', 'local-external-script-cacher' ) ),
			'error'        => array( 'error', __( 'Error', 'local-external-script-cacher' ) ),
			'not_checked'  => array( 'muted', __( 'Not checked', 'local-external-script-cacher' ) ),
			'info'         => array( 'info', __( 'Info', 'local-external-script-cacher' ) ),
			'debug'        => array( 'muted', __( 'Debug', 'local-external-script-cacher' ) ),
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : array( 'neutral', ucfirst( str_replace( '_', ' ', $status ) ) );
	}

	/**
	 * Render a status badge.
	 *
	 * @param string $status Status key.
	 * @param string $label  Optional label override.
	 * @return void
	 */
	public function badge( $status, $label = '' ) {
		list( $modifier, $default_label ) = $this->status_meta( $status );
		$text = '' !== $label ? $label : $default_label;
		printf(
			'<span class="lesc-badge lesc-badge--%1$s"><span class="lesc-badge__dot" aria-hidden="true"></span>%2$s</span>',
			esc_attr( $modifier ),
			esc_html( $text )
		);
	}

	/**
	 * Render a page header with title, description and optional actions HTML.
	 *
	 * @param string $title       Page title.
	 * @param string $description Short description.
	 * @param string $actions     Pre-escaped actions HTML.
	 * @return void
	 */
	public function header( $title, $description = '', $actions = '' ) {
		echo '<div class="lesc-header">';
		echo '<div class="lesc-header__text">';
		echo '<h1 class="lesc-header__title">' . esc_html( $title ) . '</h1>';
		if ( '' !== $description ) {
			echo '<p class="lesc-header__desc">' . esc_html( $description ) . '</p>';
		}
		echo '</div>';
		if ( '' !== $actions ) {
			echo '<div class="lesc-header__actions">' . $actions . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller supplies escaped HTML.
		}
		echo '</div>';
	}

	/**
	 * Render a metric card.
	 *
	 * @param string $label Metric label.
	 * @param string $value Metric value (already formatted).
	 * @param string $hint  Optional sub-text.
	 * @return void
	 */
	public function metric( $label, $value, $hint = '' ) {
		echo '<div class="lesc-metric">';
		echo '<div class="lesc-metric__value">' . esc_html( $value ) . '</div>';
		echo '<div class="lesc-metric__label">' . esc_html( $label ) . '</div>';
		if ( '' !== $hint ) {
			echo '<div class="lesc-metric__hint">' . esc_html( $hint ) . '</div>';
		}
		echo '</div>';
	}

	/**
	 * Render a copyable URL field (truncated, with a copy button).
	 *
	 * @param string $url URL.
	 * @return void
	 */
	public function copy_field( $url ) {
		if ( '' === $url ) {
			echo '<span class="lesc-muted">—</span>';
			return;
		}
		printf(
			'<span class="lesc-copy"><input type="text" readonly value="%1$s" class="lesc-copy__input" /><button type="button" class="button-link lesc-copy__btn" data-copy="%1$s" title="%2$s"><span class="dashicons dashicons-admin-page"></span></button></span>',
			esc_attr( $url ),
			esc_attr__( 'Copy', 'local-external-script-cacher' )
		);
	}

	/**
	 * Render an empty state block.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @param string $action  Optional pre-escaped action HTML.
	 * @return void
	 */
	public function empty_state( $title, $message, $action = '' ) {
		echo '<div class="lesc-empty">';
		echo '<span class="dashicons dashicons-search lesc-empty__icon" aria-hidden="true"></span>';
		echo '<h3 class="lesc-empty__title">' . esc_html( $title ) . '</h3>';
		echo '<p class="lesc-empty__msg">' . esc_html( $message ) . '</p>';
		if ( '' !== $action ) {
			echo '<div class="lesc-empty__action">' . $action . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller supplies escaped HTML.
		}
		echo '</div>';
	}

	/**
	 * Render a legal/scope notice distinguishing technical risk reduction from
	 * legal compliance.
	 *
	 * @return void
	 */
	public function compliance_notice() {
		echo '<div class="lesc-notice lesc-notice--info" role="note">';
		echo '<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>';
		echo '<p>' . esc_html__( 'This plugin reduces third-party requests as a technical measure. It does not provide a legal compliance guarantee. Legal requirements depend on your site, its processing activities, configuration and jurisdiction.', 'local-external-script-cacher' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Format a timestamp (MySQL datetime or epoch) as a localized string.
	 *
	 * @param string|int $time Time value.
	 * @return string
	 */
	public function time( $time ) {
		if ( empty( $time ) || '0000-00-00 00:00:00' === $time ) {
			return '—';
		}
		$ts = is_numeric( $time ) ? (int) $time : strtotime( $time . ' UTC' );
		if ( ! $ts ) {
			return '—';
		}
		return sprintf(
			/* translators: %s: human time difference. */
			__( '%s ago', 'local-external-script-cacher' ),
			human_time_diff( $ts, time() )
		);
	}

	/**
	 * Render simple pagination links for a list screen.
	 *
	 * @param int   $current Current page.
	 * @param int   $pages   Total pages.
	 * @param array $base    Base query args to preserve.
	 * @return void
	 */
	public function pagination( $current, $pages, array $base = array() ) {
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="lesc-pagination tablenav-pages">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$url = add_query_arg( array_merge( $base, array( 'paged' => $i ) ) );
			if ( $i === (int) $current ) {
				printf( '<span class="lesc-page current" aria-current="page">%d</span> ', (int) $i );
			} else {
				printf( '<a class="lesc-page" href="%1$s">%2$d</a> ', esc_url( $url ), (int) $i );
			}
		}
		echo '</div>';
	}
}
