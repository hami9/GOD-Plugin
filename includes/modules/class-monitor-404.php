<?php
/**
 * Module: 404 Monitor (مانیتور خطاهای ۴۰۴ با قابلیت تبدیل ۱ کلیکی به ریدایرکت ۳۰۱).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Monitor_404 {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'log_404_request' ), 99 );
	}

	/**
	 * Log 404 error requests into {$wpdb->prefix}god_seo_404_logs.
	 */
	public function log_404_request() {
		if ( ! is_404() || is_admin() ) {
			return;
		}

		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( empty( $raw_uri ) ) {
			return;
		}

		// Ignore static asset noise like browser favicon or source maps.
		if ( preg_match( '/\.(?:map|ico|woff2?)$/i', $raw_uri ) ) {
			return;
		}

		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_hash = ! empty( $ip ) ? substr( hash( 'sha256', $ip . wp_salt() ), 0, 16 ) : '';

		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_404_logs';

		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, hits FROM {$table} WHERE uri = %s LIMIT 1", $raw_uri ),
			ARRAY_A
		);

		if ( $existing ) {
			$wpdb->update(
				$table,
				array(
					'hits'        => ( (int) $existing['hits'] ) + 1,
					'referer'     => ! empty( $referer ) ? mb_substr( $referer, 0, 250, 'UTF-8' ) : '',
					'user_agent'  => mb_substr( $ua, 0, 250, 'UTF-8' ),
					'accessed_at' => current_time( 'mysql' ),
				),
				array( 'id' => (int) $existing['id'] )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'uri'         => mb_substr( $raw_uri, 0, 250, 'UTF-8' ),
					'hits'        => 1,
					'referer'     => mb_substr( $referer, 0, 250, 'UTF-8' ),
					'user_agent'  => mb_substr( $ua, 0, 250, 'UTF-8' ),
					'ip_hash'     => $ip_hash,
					'created_at'  => current_time( 'mysql' ),
					'accessed_at' => current_time( 'mysql' ),
				)
			);
		}
	}
}
