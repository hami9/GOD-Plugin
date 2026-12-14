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
		add_filter( 'query', array( __CLASS__, 'maybe_flush_rules_cache_on_write' ) );
		add_action( 'template_redirect', array( $this, 'handle_request_redirect' ), 0 );
		add_action( 'pre_post_update', array( $this, 'capture_old_permalink' ), 10, 2 );
		add_action( 'post_updated', array( $this, 'maybe_auto_redirect_slug_change' ), 10, 3 );
	}

	const RULES_CACHE_KEY = 'god_seo_redirect_rules_v1';

	/**
	 * True while the plugin itself bumps a hit counter (must not invalidate the rules cache).
	 *
	 * @var bool
	 */
	private static $counting_hit = false;

	/**
	 * Active rules of this request with their decoded source path: a sitemap checks every post against them.
	 *
	 * @var array|null
	 */
	private static $prepared_rules = null;

	/**
	 * Active rules, each with its decoded source path in "path".
	 *
	 * @return array
	 */
	private static function get_prepared_rules() {
		if ( null === self::$prepared_rules ) {
			$rules = self::get_active_rules();
			foreach ( $rules as $i => $rule ) {
				$rules[ $i ]['path'] = '/' . ltrim( untrailingslashit( rawurldecode( (string) wp_parse_url( trim( (string) $rule['source_url'] ), PHP_URL_PATH ) ) ), '/' );
			}
			self::$prepared_rules = $rules;
		}
		return self::$prepared_rules;
	}

	/**
	 * Active rules, cached in a transient (invalidated on any write to the redirections table).
	 *
	 * @return array
	 */
	private static function get_active_rules() {
		$rules = get_transient( self::RULES_CACHE_KEY );
		if ( is_array( $rules ) ) {
			return $rules;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_redirections';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rules = $wpdb->get_results( "SELECT id, source_url, match_type, target_url, header_code FROM {$table} WHERE status = 'active' ORDER BY id DESC", ARRAY_A );
		$rules = is_array( $rules ) ? $rules : array();
		set_transient( self::RULES_CACHE_KEY, $rules, HOUR_IN_SECONDS );
		return $rules;
	}

	/**
	 * Drop the cached rule set.
	 */
	public static function flush_rules_cache() {
		self::$prepared_rules = null;
		delete_transient( self::RULES_CACHE_KEY );
	}

	/**
	 * Any INSERT/UPDATE/DELETE/REPLACE on the redirections table (from this class, REST, admin or
	 * other modules) invalidates the cached rules. Cheap prefix check; passes the query through.
	 *
	 * @param string $query SQL.
	 * @return string
	 */
	public static function maybe_flush_rules_cache_on_write( $query ) {
		if ( ! self::$counting_hit && preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b[^;]*?god_seo_redirections/i', $query ) ) {
			self::flush_rules_cache();
		}
		return $query;
	}

	/**
	 * Intercept incoming frontend requests and match against active redirection rules.
	 */
	public function handle_request_redirect() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = wp_parse_url( $raw_uri, PHP_URL_PATH );
		if ( empty( $path ) ) {
			return;
		}

		$full_url = home_url( $raw_uri );
		$match    = self::match_request( $path, $full_url );

		if ( null !== $match ) {
			list( $rule, $final_dest ) = $match;
			$code = (int) $rule['header_code'];

			// Atomic counter (the cached rule row has no live hit count).
			global $wpdb;
			$table              = $wpdb->prefix . 'god_seo_redirections';
			self::$counting_hit = true;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_accessed = %s WHERE id = %d", current_time( 'mysql' ), (int) $rule['id'] ) );
			self::$counting_hit = false;

			if ( in_array( $code, array( 410, 451 ), true ) ) {
				status_header( $code );
				nocache_headers();
				$msg = ( 410 === $code ) ? '۴۱۰ - این محتوا برای همیشه از سایت حذف شده است (410 Gone).' : '۴۵۱ - این محتوا به دلایل قانونی در دسترس نیست (451 Unavailable For Legal Reasons).';
				wp_die( esc_html( $msg ), esc_html( (string) $code ), array( 'response' => absint( $code ) ) );
			}

			// Prevent infinite self-redirect loop.
			if ( untrailingslashit( $final_dest ) === untrailingslashit( $full_url ) ) {
				return;
			}

			wp_redirect( esc_url_raw( $final_dest ), in_array( $code, array( 301, 302, 307, 308 ), true ) ? $code : 301, 'GOD SEO Redirection' );
			exit;
		}

		self::maybe_apply_404_fallback();
	}

	/**
	 * First active rule (newest first, schedule respected) that applies to a request.
	 *
	 * @param string $path     Request path, as sent.
	 * @param string $full_url Full request URL.
	 * @return array|null array( rule row, destination URL )
	 */
	private static function match_request( $path, $full_url ) {
		$rules = self::get_prepared_rules();
		if ( empty( $rules ) ) {
			return null;
		}
		$clean_path = '/' . ltrim( untrailingslashit( rawurldecode( $path ) ), '/' );
		$schedules  = get_option( 'god_seo_redirect_schedules', array() );
		$now_ts     = current_time( 'timestamp' );

		foreach ( $rules as $rule ) {
			$rid = isset( $rule['id'] ) ? (int) $rule['id'] : 0;
			if ( $rid > 0 && is_array( $schedules ) && ! empty( $schedules[ $rid ] ) ) {
				$sch = $schedules[ $rid ];
				if ( ! empty( $sch['from'] ) && strtotime( $sch['from'] ) > $now_ts ) {
					continue;
				}
				if ( ! empty( $sch['until'] ) && strtotime( $sch['until'] . ' 23:59:59' ) < $now_ts ) {
					continue;
				}
			}
			$source     = trim( (string) $rule['source_url'] );
			$match_type = $rule['match_type'];
			$target     = trim( (string) $rule['target_url'] );

			$norm_source = $rule['path'];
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
				$delim_pattern = '#' . preg_replace( '/(?<!\\\\)#/', '\\#', $source ) . '#i';
				if ( 1 === @preg_match( $delim_pattern, $clean_path ) ) {
					$matched    = true;
					$replaced   = @preg_replace( $delim_pattern, $target, $clean_path );
					$final_dest = is_string( $replaced ) ? $replaced : $target;
				}
			}

			if ( $matched ) {
				if ( empty( $final_dest ) ) {
					$final_dest = home_url( '/' );
				} elseif ( 0 === strpos( $final_dest, '/' ) ) {
					$final_dest = home_url( $final_dest );
				}
				return array( $rule, $final_dest );
			}
		}
		return null;
	}

	/**
	 * Does one of the active rules send visitors of this URL away (or answer 410/451)?
	 *
	 * @param string $url Full URL on this site.
	 * @return bool
	 */
	public static function url_is_redirected( $url ) {
		$path  = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$match = self::match_request( '' !== $path ? $path : '/', (string) $url );
		if ( null === $match ) {
			return false;
		}
		return in_array( (int) $match[0]['header_code'], array( 410, 451 ), true )
			|| untrailingslashit( $match[1] ) !== untrailingslashit( (string) $url );
	}

	/**
	 * Apply Rank Math PRO style 404 fallback redirect (`home` or `custom` URL) if enabled.
	 */
	private static function maybe_apply_404_fallback() {
		if ( ! is_404() || is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$mode = (string) God_Seo_Helper::get_opt( 'god_seo_options', 'redirect_fallback_mode', '404' );
		if ( 'home' === $mode ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
		if ( 'custom' === $mode ) {
			$custom = esc_url_raw( (string) God_Seo_Helper::get_opt( 'god_seo_options', 'redirect_fallback_url', '' ) );
			if ( '' !== $custom ) {
				wp_safe_redirect( $custom, 301 );
				exit;
			}
		}
	}

	/**
	 * Bulk-import redirections from CSV text (supports source,target,code,match_type or Rank Math headers).
	 *
	 * @param string $csv_text Raw CSV payload.
	 * @return array{ok:bool,imported:int,skipped:int,message:string}
	 */
	public static function import_csv( $csv_text ) {
		$lines    = preg_split( '/\r\n|\r|\n/', trim( (string) $csv_text ) );
		$imported = 0;
		$skipped  = 0;
		$first    = true;

		foreach ( (array) $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cols = str_getcsv( $line );
			if ( $first ) {
				$first = false;
				$h0    = strtolower( trim( (string) ( isset( $cols[0] ) ? $cols[0] : '' ) ) );
				if ( in_array( $h0, array( 'source', 'source_url', 'sources', 'from', 'id' ), true ) ) {
					continue;
				}
			}
			$src   = isset( $cols[0] ) ? trim( (string) $cols[0] ) : '';
			$dest  = isset( $cols[1] ) ? trim( (string) $cols[1] ) : '';
			$code  = isset( $cols[2] ) && is_numeric( $cols[2] ) ? (int) $cols[2] : 301;
			$match = isset( $cols[3] ) ? sanitize_key( (string) $cols[3] ) : 'exact';
			if ( '' === $src ) {
				$skipped++;
				continue;
			}
			if ( ! in_array( $code, array( 301, 302, 307, 308, 410, 451 ), true ) ) {
				$code = 301;
			}
			if ( ! in_array( $match, array( 'exact', 'contains', 'starts_with', 'ends_with', 'regex' ), true ) ) {
				$match = 'exact';
			}
			if ( self::create_redirect( $src, $dest, $code, $match ) > 0 ) {
				$imported++;
			} else {
				$skipped++;
			}
		}

		return array(
			'ok'       => $imported > 0,
			'imported' => $imported,
			'skipped'  => $skipped,
			'message'  => sprintf( 'تعداد %d قانون تغییر مسیر با موفقیت درون‌ریزی شد (%d رد شد).', $imported, $skipped ),
		);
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
		$clean_src   = trim( wp_strip_all_tags( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $source_url ) ) );
		$clean_match = sanitize_key( $match_type );
		$clean_code  = (int) $header_code;
		$clean_dest  = ( 410 === $clean_code || 451 === $clean_code ) ? '' : esc_url_raw( $target_url );

		// Prevent A <-> B redirect loops only for same-host exact internal destinations.
		if ( ! empty( $clean_dest ) ) {
			$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			$dest_host = strtolower( (string) wp_parse_url( $clean_dest, PHP_URL_HOST ) );
			$dest_path = wp_parse_url( $clean_dest, PHP_URL_PATH );
			if ( ( '' === $dest_host || $dest_host === $home_host ) && ! empty( $dest_path ) ) {
				$wpdb->delete( $table, array( 'source_url' => $dest_path, 'match_type' => 'exact' ), array( '%s', '%s' ) );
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

		self::after_rule_change();

		return $row_id;
	}

	/**
	 * Drop the cached rules and the page cache.
	 */
	private static function after_rule_change() {
		self::flush_rules_cache();

		if ( class_exists( 'God_Seo_Speed_Engine' ) ) {
			// Static purge: constructing the engine would register all of its hooks again.
			God_Seo_Speed_Engine::purge_all();
		} elseif ( class_exists( 'God_Seo_Integrations' ) ) {
			God_Seo_Integrations::purge_wp_rocket_cache();
		}
	}

	/**
	 * The active exact rule of a source path, or null.
	 *
	 * @param string $source_url Source path.
	 * @return array|null array( id, target_url, header_code )
	 */
	public static function active_exact_rule( $source_url ) {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_redirections';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, target_url, header_code FROM {$table} WHERE source_url = %s AND match_type = 'exact' AND status = 'active' LIMIT 1", $source_url ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Switch a rule off without deleting it.
	 *
	 * @param int $id Rule ID.
	 */
	public static function deactivate_rule( $id ) {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'god_seo_redirections', array( 'status' => 'inactive' ), array( 'id' => (int) $id ) );
		self::after_rule_change();
	}
}
