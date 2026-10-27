<?php
/**
 * Module: Redirections Manager (تغییر مسیرهای پیشرفته PRO - 301/302/307/410/451 + Regex + Auto-Slug).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Redirections {

	/**
	 * Store old post permalinks before update to detect slug changes.
	 *
	 * @var array
	 */
	private $old_permalinks = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'handle_request_redirect' ), 0 );
		add_action( 'pre_post_update', array( $this, 'capture_old_permalink' ), 10, 2 );
		add_action( 'post_updated', array( $this, 'maybe_auto_redirect_slug_change' ), 10, 3 );
	}

	/**
	 * Intercept incoming frontend requests and match against active redirection rules.
	 */
	public function handle_request_redirect() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = wp_parse_url( $raw_uri, PHP_URL_PATH );
		if ( empty( $path ) ) {
			return;
		}

		$clean_path = '/' . ltrim( untrailingslashit( rawurldecode( $path ) ), '/' );
		$full_url   = home_url( $raw_uri );

		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_redirections';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rules = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'active' ORDER BY id DESC", ARRAY_A );

		if ( empty( $rules ) ) {
			return;
		}

		foreach ( $rules as $rule ) {
			$source     = trim( (string) $rule['source_url'] );
			$match_type = $rule['match_type'];
			$target     = trim( (string) $rule['target_url'] );
			$code       = (int) $rule['header_code'];

			$norm_source = '/' . ltrim( untrailingslashit( rawurldecode( (string) wp_parse_url( $source, PHP_URL_PATH ) ) ), '/' );
			$matched     = false;
			$final_dest  = $target;

			if ( 'exact' === $match_type ) {
				if ( strcasecmp( $clean_path, $norm_source ) === 0 || strcasecmp( $full_url, $source ) === 0 ) {
					$matched = true;
				}
			} elseif ( 'contains' === $match_type ) {
				$needle = trim( $source, '/' );
				if ( '' !== $needle && false !== stripos( $clean_path, $needle ) ) {
					$matched = true;
				}
			} elseif ( 'starts_with' === $match_type ) {
				if ( 0 === stripos( $clean_path, $norm_source ) ) {
					$matched = true;
				}
			} elseif ( 'ends_with' === $match_type ) {
				$len = strlen( $norm_source );
				if ( $len > 0 && substr( strtolower( $clean_path ), -$len ) === strtolower( $norm_source ) ) {
					$matched = true;
				}
			} elseif ( 'regex' === $match_type ) {
				$delim_pattern = '#' . str_replace( '#', '\#', $source ) . '#i';
				if ( @preg_match( $delim_pattern, $clean_path ) ) {
					$matched    = true;
					$final_dest = @preg_replace( $delim_pattern, $target, $clean_path );
				}
			}

			if ( $matched ) {
				$wpdb->update(
					$table,
					array(
						'hits'          => ( (int) $rule['hits'] ) + 1,
						'last_accessed' => current_time( 'mysql' ),
					),
					array( 'id' => (int) $rule['id'] )
				);

				if ( in_array( $code, array( 410, 451 ), true ) ) {
					status_header( $code );
					nocache_headers();
					$msg = ( 410 === $code ) ? '۴۱۰ - این محتوا برای همیشه از سایت حذف شده است (410 Gone).' : '۴۵۱ - این محتوا به دلایل قانونی در دسترس نیست (451 Unavailable For Legal Reasons).';
					wp_die( esc_html( $msg ), esc_html( (string) $code ), array( 'response' => $code ) );
				}

				if ( empty( $final_dest ) ) {
					$final_dest = home_url( '/' );
				} elseif ( 0 === strpos( $final_dest, '/' ) ) {
					$final_dest = home_url( $final_dest );
				}

				// Prevent infinite self-redirect loop.
				if ( untrailingslashit( $final_dest ) === untrailingslashit( $full_url ) ) {
					return;
				}

				wp_redirect( esc_url_raw( $final_dest ), in_array( $code, array( 301, 302, 307, 308 ), true ) ? $code : 301, 'GOD SEO Redirection' );
				exit;
			}
		}
	}

	/**
	 * Capture post permalink prior to slug update.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    Unescaped post data.
	 */
	public function capture_old_permalink( $post_id, $data ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status && in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) {
			$this->old_permalinks[ $post_id ] = wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH );
		}
	}

	/**
	 * Automatically create a 301 redirect when a published post/product slug changes.
	 *
	 * @param int     $post_id     Post ID.
	 * @param WP_Post $post_after  Post object after update.
	 * @param WP_Post $post_before Post object before update.
	 */
	public function maybe_auto_redirect_slug_change( $post_id, $post_after, $post_before ) {
		if ( ! God_Seo_Helper::get_opt( 'god_seo_options', 'auto_redirect_slug_change', 1 ) ) {
			return;
		}
		if ( 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status ) {
			return;
		}
		if ( $post_before->post_name === $post_after->post_name ) {
			return;
		}

		$old_path = isset( $this->old_permalinks[ $post_id ] ) ? $this->old_permalinks[ $post_id ] : '';
		$new_url  = get_permalink( $post_id );
		$new_path = wp_parse_url( $new_url, PHP_URL_PATH );

		if ( ! empty( $old_path ) && $old_path !== $new_path ) {
			self::create_redirect( $old_path, $new_url, 301, 'exact' );
		}
	}

	/**
	 * Insert a new redirection rule into DB and flush WP Rocket cache if enabled.
	 *
	 * @param string $source_url  Source path or pattern.
	 * @param string $target_url  Destination URL.
	 * @param int    $header_code HTTP status code (301, 302, 307, 410, 451).
	 * @param string $match_type  'exact'|'contains'|'starts_with'|'ends_with'|'regex'.
	 * @return int Inserted row ID.
	 */
	public static function create_redirect( $source_url, $target_url, $header_code = 301, $match_type = 'exact' ) {
		global $wpdb;
		$table       = $wpdb->prefix . 'god_seo_redirections';
		$clean_src   = sanitize_text_field( $source_url );
		$clean_match = sanitize_key( $match_type );
		$clean_code  = (int) $header_code;
		$clean_dest  = ( 410 === $clean_code || 451 === $clean_code ) ? '' : esc_url_raw( $target_url );

		// Prevent A <-> B redirect loops if a reverse redirect exists.
		if ( ! empty( $clean_dest ) ) {
			$dest_path = wp_parse_url( $clean_dest, PHP_URL_PATH );
			if ( ! empty( $dest_path ) ) {
				$wpdb->delete( $table, array( 'source_url' => $dest_path ), array( '%s' ) );
			}
		}

		// Update existing rule if the same source_url and match_type already exist.
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE source_url = %s AND match_type = %s LIMIT 1",
				$clean_src,
				$clean_match
			)
		);

		if ( $existing_id > 0 ) {
			$wpdb->update(
				$table,
				array(
					'target_url'  => $clean_dest,
					'header_code' => $clean_code,
					'status'      => 'active',
				),
				array( 'id' => $existing_id )
			);
			$row_id = $existing_id;
		} else {
			$wpdb->insert(
				$table,
				array(
					'source_url'  => $clean_src,
					'match_type'  => $clean_match,
					'target_url'  => $clean_dest,
					'header_code' => $clean_code,
					'hits'        => 0,
					'status'      => 'active',
					'created_at'  => current_time( 'mysql' ),
				)
			);
			$row_id = (int) $wpdb->insert_id;
		}

		if ( class_exists( 'God_Seo_Speed_Engine' ) ) {
			$speed = new God_Seo_Speed_Engine();
			$speed->purge_all_cache();
		} elseif ( class_exists( 'God_Seo_Integrations' ) ) {
			God_Seo_Integrations::purge_wp_rocket_cache();
		}

		return $row_id;
	}
}
