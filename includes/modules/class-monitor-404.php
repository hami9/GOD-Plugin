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

		$raw_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) )
			? trim( wp_strip_all_tags( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) )
			: '';
		if ( '' === $raw_uri ) {
			return;
		}
		$uri = mb_substr( $raw_uri, 0, 250, 'UTF-8' );

		// Ignore static asset noise like browser favicon or source maps.
		if ( preg_match( '/\.(?:map|ico|woff2?)$/i', $uri ) ) {
			return;
		}

		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_hash = ! empty( $ip ) ? substr( hash( 'sha256', $ip . wp_salt() ), 0, 16 ) : '';
		$now_gmt = gmdate( 'Y-m-d H:i:s' );

		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_404_logs';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, hits FROM {$wpdb->prefix}god_seo_404_logs WHERE uri = %s LIMIT 1", $uri ),
			ARRAY_A
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'hits'        => ( (int) $existing['hits'] ) + 1,
					'referer'     => ! empty( $referer ) ? mb_substr( $referer, 0, 250, 'UTF-8' ) : '',
					'user_agent'  => mb_substr( $ua, 0, 250, 'UTF-8' ),
					'accessed_at' => $now_gmt,
				),
				array( 'id' => (int) $existing['id'] )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$table,
				array(
					'uri'         => $uri,
					'hits'        => 1,
					'referer'     => mb_substr( $referer, 0, 250, 'UTF-8' ),
					'user_agent'  => mb_substr( $ua, 0, 250, 'UTF-8' ),
					'ip_hash'     => $ip_hash,
					'created_at'  => $now_gmt,
					'accessed_at' => $now_gmt,
				)
			);

			// Cap 404 logs table at 1000 rows and drop rows older than the retention window (default 90 days).
			if ( 1 === wp_rand( 1, 20 ) ) {
				self::prune_old();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_404_logs" );
				if ( $total > 1000 ) {
					$excess = $total - 1000;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_404_logs ORDER BY accessed_at ASC LIMIT %d", $excess ) );
				}
			}
		}
	}

	/**
	 * Time-based retention for the 404 log (IP hashes, referrers, user agents).
	 *
	 * @param string $table Unused legacy parameter kept for backward compatibility.
	 * @return int|false Rows deleted.
	 */
	public static function prune_old( $table = '' ) {
		global $wpdb;
		$days = (int) apply_filters( 'god_seo_404_retention_days', 90 );
		if ( $days < 1 ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_404_logs WHERE accessed_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
}
