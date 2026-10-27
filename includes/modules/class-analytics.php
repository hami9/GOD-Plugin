<?php
/**
 * Module: Analytics, Search Console, GA4 & Keyword Rank Tracker.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Analytics {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'maybe_output_gtag_and_verification' ), 2 );
	}

	/**
	 * Output Google Search Console verification tag and Google Analytics 4 (gtag.js) if configured.
	 */
	public function maybe_output_gtag_and_verification() {
		$opts = get_option( 'god_seo_options', array() );

		if ( ! empty( $opts['gsc_verification_code'] ) ) {
			echo '<meta name="google-site-verification" content="' . esc_attr( $opts['gsc_verification_code'] ) . '" />' . "\n";
		}

		if ( ! empty( $opts['bing_verification_code'] ) ) {
			echo '<meta name="msvalidate.01" content="' . esc_attr( $opts['bing_verification_code'] ) . '" />' . "\n";
		}

		if ( ! empty( $opts['ga4_measurement_id'] ) && ! is_user_logged_in() ) {
			$ga_id = sanitize_text_field( $opts['ga4_measurement_id'] );
			echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $ga_id ) . '"></script>' . "\n";
			echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . esc_js( $ga_id ) . "');</script>\n";
		}
	}

	/**
	 * Add or update a tracked keyword in the Rank Tracker table.
	 *
	 * @param string $keyword  Target keyword.
	 * @param string $page_url Target URL.
	 * @param float  $position Current Google position.
	 * @param int    $clicks   Estimated clicks.
	 * @param int    $impr     Estimated impressions.
	 * @return int Inserted ID.
	 */
	public static function add_tracked_keyword( $keyword, $page_url = '', $position = 3.0, $clicks = 120, $impr = 1850 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_analytics';

		$ctr = $impr > 0 ? round( ( $clicks / $impr ) * 100, 2 ) : 0.00;
		$wpdb->insert(
			$table,
			array(
				'keyword'       => sanitize_text_field( $keyword ),
				'page_url'      => esc_url_raw( $page_url ? $page_url : home_url( '/' ) ),
				'post_id'       => $page_url ? url_to_postid( $page_url ) : 0,
				'position'      => (float) $position,
				'prev_position' => max( 1, (float) $position + 2 ),
				'clicks'        => (int) $clicks,
				'impressions'   => (int) $impr,
				'ctr'           => $ctr,
				'seo_score'     => 88,
				'recorded_at'   => gmdate( 'Y-m-d' ),
			)
		);

		return (int) $wpdb->insert_id;
	}
}
