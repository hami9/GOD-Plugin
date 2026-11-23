<?php
/**
 * Growth Hub data layer: tables, pruning and shared lookups.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Data {

	/**
	 * Date range (days) requested by the current report call.
	 *
	 * @var int
	 */
	public static $range = 30;

	/**
	 * Settings defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$defaults = array(
			'track_sample'       => 100,  // % of pageviews recorded.
			'vitals_sample'      => 25,   // % of pageviews that report Core Web Vitals.
			'track_logged_in'    => 0,
			'retention_days'     => 120,
			'gsc_service_json'   => '',
			'gsc_property'       => '',
			'psi_api_key'        => '',
			'ctr_min_impr'       => 50,
			'brand_terms'        => '',
			'content_ai_context' => '',
			'stats_exclude_roles' => 'administrator,editor,shop_manager',
			'stats_exclude_ips'  => '',
			'stats_cookieless'   => 0,
			'stats_email'        => 0,
			'ai_mode'            => '',     // off | economy | full ('' = auto: economy when a key exists).
			'ai_daily_cap'       => 40,     // Max AI requests per day (0 = unlimited).
			'tax_auto_noindex'   => 1,
			'tax_thin_threshold' => 3,
		);
		$saved = get_option( 'god_seo_growth', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Save settings (merging).
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function save_settings( $values ) {
		$current = self::settings();
		$clean   = array(
			'track_sample'       => isset( $values['track_sample'] ) ? max( 1, min( 100, (int) $values['track_sample'] ) ) : $current['track_sample'],
			'vitals_sample'      => isset( $values['vitals_sample'] ) ? max( 0, min( 100, (int) $values['vitals_sample'] ) ) : $current['vitals_sample'],
			'track_logged_in'    => isset( $values['track_logged_in'] ) ? (int) ! empty( $values['track_logged_in'] ) : $current['track_logged_in'],
			'retention_days'     => isset( $values['retention_days'] ) ? max( 30, min( 730, (int) $values['retention_days'] ) ) : $current['retention_days'],
			'gsc_property'       => isset( $values['gsc_property'] ) ? esc_url_raw( trim( (string) $values['gsc_property'] ) ) : $current['gsc_property'],
			'psi_api_key'        => isset( $values['psi_api_key'] ) ? sanitize_text_field( $values['psi_api_key'] ) : $current['psi_api_key'],
			'ctr_min_impr'       => isset( $values['ctr_min_impr'] ) ? max( 1, (int) $values['ctr_min_impr'] ) : $current['ctr_min_impr'],
			'brand_terms'        => isset( $values['brand_terms'] ) ? sanitize_textarea_field( $values['brand_terms'] ) : $current['brand_terms'],
			'content_ai_context' => isset( $values['content_ai_context'] ) ? sanitize_textarea_field( $values['content_ai_context'] ) : $current['content_ai_context'],
			'gsc_service_json'   => $current['gsc_service_json'],
			'stats_exclude_roles' => isset( $values['stats_exclude_roles'] ) ? sanitize_text_field( is_array( $values['stats_exclude_roles'] ) ? implode( ',', $values['stats_exclude_roles'] ) : $values['stats_exclude_roles'] ) : $current['stats_exclude_roles'],
			'stats_exclude_ips'  => isset( $values['stats_exclude_ips'] ) ? sanitize_textarea_field( $values['stats_exclude_ips'] ) : $current['stats_exclude_ips'],
			'stats_cookieless'   => isset( $values['stats_cookieless'] ) ? (int) ! empty( $values['stats_cookieless'] ) : $current['stats_cookieless'],
			'stats_email'        => isset( $values['stats_email'] ) ? (int) ! empty( $values['stats_email'] ) : $current['stats_email'],
			'ai_mode'            => isset( $values['ai_mode'] ) && in_array( $values['ai_mode'], array( 'off', 'economy', 'full' ), true ) ? $values['ai_mode'] : $current['ai_mode'],
			'tax_auto_noindex'   => isset( $values['tax_auto_noindex'] ) ? (int) ! empty( $values['tax_auto_noindex'] ) : $current['tax_auto_noindex'],
			'tax_thin_threshold' => isset( $values['tax_thin_threshold'] ) ? max( 1, min( 50, (int) $values['tax_thin_threshold'] ) ) : $current['tax_thin_threshold'],
			'ai_daily_cap'       => isset( $values['ai_daily_cap'] ) ? max( 0, min( 1000, (int) $values['ai_daily_cap'] ) ) : $current['ai_daily_cap'],
		);
		// sc-domain: properties are not URLs; keep them verbatim.
		if ( isset( $values['gsc_property'] ) && 0 === strpos( trim( (string) $values['gsc_property'] ), 'sc-domain:' ) ) {
			$clean['gsc_property'] = sanitize_text_field( trim( (string) $values['gsc_property'] ) );
		}
		if ( isset( $values['gsc_service_json'] ) && '' !== trim( (string) $values['gsc_service_json'] ) ) {
			$decoded = json_decode( (string) $values['gsc_service_json'], true );
			if ( is_array( $decoded ) && ! empty( $decoded['client_email'] ) && ! empty( $decoded['private_key'] ) ) {
				// Only Google's own token endpoints: the signed JWT must never be sent elsewhere.
				$token_uri = ! empty( $decoded['token_uri'] ) ? (string) $decoded['token_uri'] : '';
				if ( ! class_exists( 'God_Seo_Growth_Search' ) || ! God_Seo_Growth_Search::valid_token_uri( $token_uri ) ) {
					$token_uri = 'https://oauth2.googleapis.com/token';
				}
				$clean['gsc_service_json'] = wp_json_encode(
					array(
						'client_email' => $decoded['client_email'],
						'private_key'  => $decoded['private_key'],
						'token_uri'    => $token_uri,
					)
				);
			}
		}
		update_option( 'god_seo_growth', $clean, false );
		return $clean;
	}

	/**
	 * Create / migrate Growth tables.
	 *
	 * @return bool True only when the schema (incl. the unique aggregate keys) is verified in place.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();

		// Existing sites may hold duplicate aggregate rows: merge them before the UNIQUE keys are added.
		$locked = (int) $wpdb->get_var( "SELECT GET_LOCK('god_seo_growth_migrate', 5)" );
		if ( ! $locked ) {
			return false;
		}
		self::dedupe_counts( $wpdb->prefix . 'god_seo_stats_dims', array( 'day', 'dim', 'val' ) );
		self::dedupe_counts( $wpdb->prefix . 'god_seo_stats_goals', array( 'day', 'goal', 'path' ) );

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_traffic (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			path varchar(191) NOT NULL DEFAULT '/',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			channel varchar(12) NOT NULL DEFAULT 'direct',
			source varchar(24) NOT NULL DEFAULT '',
			device varchar(8) NOT NULL DEFAULT 'desktop',
			views int(11) unsigned NOT NULL DEFAULT 0,
			entries int(11) unsigned NOT NULL DEFAULT 0,
			visitors int(11) unsigned NOT NULL DEFAULT 0,
			sessions int(11) unsigned NOT NULL DEFAULT 0,
			bounces int(11) unsigned NOT NULL DEFAULT 0,
			exits int(11) unsigned NOT NULL DEFAULT 0,
			time_ms bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_row (day,path,source,device),
			KEY post_id (post_id),
			KEY channel_day (channel,day)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_vitals (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			path varchar(191) NOT NULL DEFAULT '/',
			device varchar(8) NOT NULL DEFAULT 'desktop',
			lcp int(11) unsigned NOT NULL DEFAULT 0,
			cls int(11) unsigned DEFAULT NULL,
			inp int(11) unsigned NOT NULL DEFAULT 0,
			ttfb int(11) unsigned NOT NULL DEFAULT 0,
			fcp int(11) unsigned NOT NULL DEFAULT 0,
			pid varchar(24) DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_pid (pid),
			KEY day_path (day,path),
			KEY device (device)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_gsc (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			query varchar(255) NOT NULL DEFAULT '',
			page varchar(500) NOT NULL DEFAULT '',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			clicks int(11) unsigned NOT NULL DEFAULT 0,
			impressions int(11) unsigned NOT NULL DEFAULT 0,
			ctr decimal(7,4) NOT NULL DEFAULT 0.0000,
			position decimal(6,2) NOT NULL DEFAULT 0.00,
			source varchar(10) NOT NULL DEFAULT 'csv',
			imported_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY query (query(100)),
			KEY post_id (post_id)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_stats_dims (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			dim varchar(16) NOT NULL DEFAULT '',
			val varchar(120) NOT NULL DEFAULT '',
			hits int(11) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_dim (day,dim,val),
			KEY day_dim (day,dim)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_stats_goals (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			goal varchar(32) NOT NULL DEFAULT '',
			path varchar(191) NOT NULL DEFAULT '/',
			hits int(11) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_goal (day,goal,path),
			KEY day_goal (day,goal)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_backlinks (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_url varchar(500) NOT NULL,
			target_url varchar(500) NOT NULL DEFAULT '',
			anchor varchar(255) NOT NULL DEFAULT '',
			rel varchar(32) NOT NULL DEFAULT 'follow',
			link_type varchar(32) NOT NULL DEFAULT 'other',
			authority smallint(4) unsigned NOT NULL DEFAULT 0,
			cost bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(16) NOT NULL DEFAULT 'pending',
			notes varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			checked_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) $cc;"
		);

		// dbDelta does not report failures: verify, and add a missing unique key explicitly.
		$ok = true;
		foreach ( array(
			array( 'god_seo_stats_dims', 'uniq_dim', 'day, dim, val' ),
			array( 'god_seo_stats_goals', 'uniq_goal', 'day, goal, path' ),
			array( 'god_seo_vitals', 'uniq_pid', 'pid' ),
		) as $ix ) {
			$ok = self::ensure_unique_key( $wpdb->prefix . $ix[0], $ix[1], $ix[2] ) && $ok;
		}
		// dbDelta does not relax NOT NULL: CLS must be nullable so "unsupported" differs from a real 0.
		$vt  = $wpdb->prefix . 'god_seo_vitals';
		$col = $wpdb->get_row( "SHOW COLUMNS FROM {$vt} LIKE 'cls'", ARRAY_A ); // phpcs:ignore
		if ( $col && 'NO' === $col['Null'] ) {
			$wpdb->query( "ALTER TABLE {$vt} MODIFY cls int(11) unsigned DEFAULT NULL" ); // phpcs:ignore
			$col = $wpdb->get_row( "SHOW COLUMNS FROM {$vt} LIKE 'cls'", ARRAY_A ); // phpcs:ignore
		}
		$ok = ( $col && 'YES' === $col['Null'] ) && $ok;
		$wpdb->query( "SELECT RELEASE_LOCK('god_seo_growth_migrate')" );
		return $ok;
	}

	/**
	 * Merge duplicate rows of a counter table (sum of hits kept on the lowest id).
	 *
	 * @param string $table Table.
	 * @param array  $cols  Key columns.
	 */
	private static function dedupe_counts( $table, $cols ) {
		global $wpdb;
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return;
		}
		$list = implode( ', ', $cols );
		$join = "a.{$cols[0]} = d.{$cols[0]} AND a.{$cols[1]} = d.{$cols[1]} AND a.{$cols[2]} = d.{$cols[2]}";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'START TRANSACTION' );
		$a = $wpdb->query( "UPDATE {$table} a JOIN (SELECT MIN(id) AS mid, SUM(hits) AS h, {$list} FROM {$table} GROUP BY {$list} HAVING COUNT(*) > 1) d ON {$join} AND a.id = d.mid SET a.hits = d.h" );
		$b = $wpdb->query( "DELETE a FROM {$table} a JOIN (SELECT MIN(id) AS mid, {$list} FROM {$table} GROUP BY {$list} HAVING COUNT(*) > 1) d ON {$join} AND a.id <> d.mid" );
		if ( false === $a || false === $b ) {
			$wpdb->query( 'ROLLBACK' );
		} else {
			$wpdb->query( 'COMMIT' );
		}
		// phpcs:enable
	}

	/**
	 * Make sure a UNIQUE key exists; true when it is present afterwards.
	 *
	 * @param string $table Table.
	 * @param string $name  Key name.
	 * @param string $cols  Column list.
	 * @return bool
	 */
	private static function ensure_unique_key( $table, $name, $cols ) {
		global $wpdb;
		$has = function () use ( $wpdb, $table, $name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s AND Non_unique = 0", $name ) );
		};
		if ( $has() ) {
			return true;
		}
		$wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY {$name} ({$cols})" ); // phpcs:ignore
		return $has();
	}

	/**
	 * Delete rows older than retention.
	 */
	public static function prune() {
		global $wpdb;
		$s    = self::settings();
		$days = (int) $s['retention_days'];
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_traffic WHERE day < %s", gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_vitals WHERE day < %s", gmdate( 'Y-m-d', time() - 45 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_stats_dims WHERE day < %s", gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}god_seo_stats_goals WHERE day < %s", gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Does a table exist (guards dashboards before the first upgrade run)?
	 *
	 * @param string $name Table suffix.
	 * @return bool
	 */
	public static function table_ready( $name ) {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Public post types worth auditing.
	 *
	 * @return array
	 */
	public static function post_types() {
		$types = array( 'post', 'page' );
		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		return apply_filters( 'god_seo_growth_post_types', $types );
	}

	/**
	 * SQL IN() list for post types (already sanitized keys).
	 *
	 * @return string
	 */
	public static function post_types_sql() {
		return "'" . implode( "','", array_map( 'esc_sql', array_map( 'sanitize_key', self::post_types() ) ) ) . "'";
	}

	/**
	 * Is a post set to noindex (meta, legacy meta, or post-type default)?
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function is_noindex( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}
		$rules = get_post_meta( $post->ID, '_god_seo_robots_rules', true );
		if ( is_array( $rules ) && in_array( 'noindex', $rules, true ) ) {
			return true;
		}
		$legacy = (string) get_post_meta( $post->ID, '_god_seo_robots', true );
		if ( false !== strpos( $legacy, 'noindex' ) ) {
			return true;
		}
		$default = (string) God_Seo_Helper::get_opt( 'god_seo_titles', $post->post_type . '_robots', 'index,follow' );
		return ( empty( $rules ) && false !== strpos( $default, 'noindex' ) );
	}

	/**
	 * Focus keywords of a post (first item is the primary).
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function focus_keywords( $post_id ) {
		$raw = (string) get_post_meta( $post_id, '_god_seo_keywords', true );
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$parts = preg_split( '/[,،\n]+/u', $raw );
		return array_values( array_filter( array_map( 'trim', $parts ) ) );
	}

	/**
	 * Normalize a phrase for comparisons.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function norm( $text ) {
		return mb_strtolower( God_Seo_Helper::normalize_persian( (string) $text, true ), 'UTF-8' );
	}

	/**
	 * Convert a full URL to a site-relative path.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function url_path( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		$path = $path ? $path : '/';
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( $home && '/' !== $home ) {
			$home_trim = rtrim( $home, '/' );
			if ( $path === $home_trim || 0 === strpos( $path, $home_trim . '/' ) ) {
				$path = substr( $path, strlen( $home_trim ) );
				$path = $path ? $path : '/';
			}
		}
		return '/' . ltrim( $path, '/' );
	}

	/**
	 * Resolve a path to a post ID (cached per request).
	 *
	 * @param string $path Path or URL.
	 * @return int
	 */
	public static function path_to_post_id( $path ) {
		static $cache = array();
		$key = (string) $path;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$url           = ( 0 === strpos( $key, 'http' ) ) ? $key : home_url( $key );
		$id            = (int) url_to_postid( $url );
		if ( ! $id && ( '/' === self::url_path( $url ) ) ) {
			$id = (int) get_option( 'page_on_front' );
		}
		$cache[ $key ] = $id;
		return $id;
	}

	/**
	 * "Important" URLs: pillar content, products, pages in menus, top traffic pages.
	 *
	 * @param int $limit Max posts.
	 * @return array Post IDs.
	 */
	public static function important_post_ids( $limit = 150 ) {
		global $wpdb;
		$types = self::post_types_sql();
		$ids   = array();

		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			$ids[] = $front;
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$pillar = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_god_seo_pillar_content' AND meta_value = '1' LIMIT 100" );
		$menu   = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object_id' AND post_id IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_type' AND meta_value = 'post_type') LIMIT 200" );
		$recent = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) ORDER BY post_modified_gmt DESC LIMIT %d", $limit ) );
		// phpcs:enable

		$traffic = array();
		if ( self::table_ready( 'god_seo_traffic' ) ) {
			$traffic = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->prefix}god_seo_traffic WHERE post_id > 0 AND day >= %s GROUP BY post_id ORDER BY SUM(entries) DESC LIMIT 50",
					gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS )
				)
			);
		}

		$ids = array_merge( $ids, $pillar, $menu, $traffic, $recent );
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Count of incoming internal links per post (from Link Genius table).
	 *
	 * @return array post_id => count
	 */
	public static function incoming_link_counts() {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_links';
		if ( ! self::table_ready( 'god_seo_links' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT target_post_id AS id, COUNT(DISTINCT post_id) AS c FROM {$table} WHERE link_type = 'internal' AND target_post_id > 0 GROUP BY target_post_id", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['id'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Small cache wrapper for reports.
	 *
	 * @param string   $key      Key.
	 * @param callable $callback Builder.
	 * @param bool     $refresh  Force rebuild.
	 * @param int      $ttl      Seconds.
	 * @return mixed
	 */
	public static function cached( $key, $callback, $refresh = false, $ttl = 21600 ) {
		$tkey = 'god_seo_gr_' . md5( $key . '|' . (int) get_option( 'god_seo_gr_ver', 1 ) );
		if ( ! $refresh ) {
			$hit = get_transient( $tkey );
			if ( false !== $hit ) {
				return $hit;
			}
		}
		$value = call_user_func( $callback );
		set_transient( $tkey, $value, $ttl );
		return $value;
	}

	/**
	 * Clear all report caches.
	 */
	public static function flush_cache() {
		global $wpdb;
		update_option( 'god_seo_gr_ver', (int) get_option( 'god_seo_gr_ver', 1 ) + 1, false );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_god\\_seo\\_gr\\_%' OR option_name LIKE '\\_transient\\_timeout\\_god\\_seo\\_gr\\_%'" );
	}
}
