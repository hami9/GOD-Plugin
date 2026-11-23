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
			$ga_id = strtoupper( trim( sanitize_text_field( (string) $opts['ga4_measurement_id'] ) ) );
			if ( preg_match( '/^(?:G|GT|AW|DC)-[A-Z0-9]{4,20}$/', $ga_id ) ) {
				$gtag_url = add_query_arg( 'id', $ga_id, 'https://www.googletagmanager.com/gtag/js' );
				echo '<script async src="' . esc_url( $gtag_url ) . '"></script>' . "\n";
				echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . esc_js( $ga_id ) . "');</script>\n";
			}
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
	public static function add_tracked_keyword( $keyword, $page_url = '', $position = 0.0, $clicks = 0, $impr = 0 ) {
		global $wpdb;
		$kw = trim( sanitize_text_field( (string) $keyword ) );
		if ( '' === $kw ) {
			return 0;
		}
		$table    = $wpdb->prefix . 'god_seo_analytics';
		$clean    = esc_url_raw( $page_url ? $page_url : home_url( '/' ) );
		$post_id  = $page_url ? url_to_postid( $clean ) : 0;
		$seo_sc   = $post_id > 0 ? (int) get_post_meta( $post_id, '_god_seo_score', true ) : 0;
		$clicks   = max( 0, (int) $clicks );
		$impr     = max( 0, (int) $impr );
		$ctr      = $impr > 0 ? round( ( $clicks / $impr ) * 100, 2 ) : 0.00;
		$pos_f    = max( 0.0, (float) $position );

		$wpdb->insert(
			$table,
			array(
				'keyword'       => $kw,
				'page_url'      => $clean,
				'post_id'       => $post_id,
				'position'      => $pos_f,
				'prev_position' => $pos_f,
				'clicks'        => $clicks,
				'impressions'   => $impr,
				'ctr'           => $ctr,
				'seo_score'     => $seo_sc,
				'recorded_at'   => gmdate( 'Y-m-d' ),
			)
		);

		return (int) $wpdb->insert_id;
	}
}
