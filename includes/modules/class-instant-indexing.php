<?php
/**
 * Module: Instant Indexing (اطلاع‌رسانی IndexNow برای Bing، Yandex و موتورهای همکار).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Instant_Indexing {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_serve_indexnow_key_file' ), 1 );
		add_action( 'transition_post_status', array( $this, 'on_post_publish_or_update' ), 20, 3 );
	}

	/**
	 * Serve virtual /{api_key}.txt verification file at domain root for IndexNow.
	 */
	public function maybe_serve_indexnow_key_file() {
		$cfg = get_option( 'god_seo_instant_indexing', array() );
		$key = ! empty( $cfg['api_key'] ) ? trim( $cfg['api_key'] ) : '';
		if ( empty( $key ) ) {
			return;
		}

		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path     = wp_parse_url( $uri, PHP_URL_PATH );
		$base_sub = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		if ( is_string( $path ) && $path === $base_sub . $key . '.txt' ) {
			global $wp_query;
			if ( $wp_query instanceof WP_Query ) {
				$wp_query->is_404 = false;
			}
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo $key; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text IndexNow verification key.
			exit;
		}
	}

	/**
	 * Automatically submit published or updated Post/Page/Product URL to IndexNow API.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 */
	public function on_post_publish_or_update( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || wp_is_post_revision( $post->ID ) ) {
			return;
		}

		$cfg = get_option( 'god_seo_instant_indexing', array() );
		if ( in_array( $post->post_type, array( 'post', 'page' ), true ) && ! empty( $cfg['auto_submit_post'] ) ) {
			self::submit_urls( array( get_permalink( $post ) ), false );
		} elseif ( 'product' === $post->post_type && ! empty( $cfg['auto_submit_prod'] ) ) {
			self::submit_urls( array( get_permalink( $post ) ), false );
		}
	}

	/**
	 * Submit an array of URLs to IndexNow API (api.indexnow.org).
	 *
	 * @param array $urls     Array of full URLs.
	 * @param bool  $blocking Whether to wait for HTTP response (false on post save hook to avoid slowing editor).
	 * @return array Result summary.
	 */
	public static function submit_urls( $urls, $blocking = true ) {
		$urls = array_values( array_filter( array_map( 'esc_url_raw', (array) $urls ) ) );
		if ( empty( $urls ) ) {
			return array( 'success' => false, 'message' => 'هیچ آدرس معتبری برای ارسال وارد نشده است.' );
		}

		$cfg = get_option( 'god_seo_instant_indexing', array() );
		$cfg = is_array( $cfg ) ? $cfg : array();
		if ( empty( $cfg['api_key'] ) ) {
			$cfg['api_key'] = wp_generate_password( 32, false, false );
			update_option( 'god_seo_instant_indexing', $cfg, false );
		}
		$key = trim( (string) $cfg['api_key'] );

		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$key_loc  = home_url( '/' . $key . '.txt' );
		$payload  = array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => $key_loc,
			'urlList'     => $urls,
		);

		$response = wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout'  => $blocking ? 10 : 3,
				'blocking' => (bool) $blocking,
				'headers'  => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'     => wp_json_encode( $payload ),
			)
		);

		// Real outcome: accepted (HTTP 200/202), failed (other HTTP code or transport error),
		// or sent (non-blocking: the request was dispatched, the response is unknown).
		$code      = 0;
		$state     = 'sent';
		$error_msg = '';
		if ( $blocking ) {
			if ( is_wp_error( $response ) ) {
				$state     = 'failed';
				$error_msg = $response->get_error_message();
			} else {
				$code  = (int) wp_remote_retrieve_response_code( $response );
				$state = in_array( $code, array( 200, 202 ), true ) ? 'accepted' : 'failed';
				if ( 'failed' === $state ) {
					$error_msg = trim( wp_remote_retrieve_response_message( $response ) );
				}
			}
		} elseif ( is_wp_error( $response ) ) {
			$state     = 'failed';
			$error_msg = $response->get_error_message();
		}

		$history = isset( $cfg['history'] ) && is_array( $cfg['history'] ) ? $cfg['history'] : array();
		array_unshift(
			$history,
			array(
				'urls'   => $urls,
				'count'  => count( $urls ),
				'code'   => $code,
				'status' => $state,
				'error'  => $error_msg,
				'time'   => current_time( 'mysql' ),
			)
		);
		$cfg['history'] = array_slice( $history, 0, 25 );
		$cfg['api_key'] = $key; // Persist so the verification file is actually served.
		update_option( 'god_seo_instant_indexing', $cfg, false );

		if ( 'accepted' === $state ) {
			$message = sprintf( 'اطلاع‌رسانی %d آدرس به IndexNow ارسال و توسط سرویس پذیرفته شد (کد پاسخ: %d). پذیرش درخواست به معنی نمایه‌شدن یا رتبه گرفتن آدرس‌ها نیست.', count( $urls ), $code );
		} elseif ( 'sent' === $state ) {
			$message = sprintf( 'درخواست اطلاع‌رسانی %d آدرس به IndexNow ارسال شد؛ پاسخ سرویس در حالت پس‌زمینه بررسی نمی‌شود و نتیجه نامشخص است.', count( $urls ) );
		} else {
			$message = sprintf( 'اطلاع‌رسانی به IndexNow ناموفق بود (کد: %d): %s', $code, $error_msg ? $error_msg : 'پاسخ نامعتبر' );
		}

		return array(
			'success' => 'failed' !== $state,
			'status'  => $state,
			'code'    => $code,
			'count'   => count( $urls ),
			'message' => $message,
			'history' => $cfg['history'],
		);
	}
}
