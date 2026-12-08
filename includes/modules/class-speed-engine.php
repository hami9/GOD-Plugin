<?php
/**
 * Module: GOD Rocket Engine (موتور کامل کش، بهینه‌سازی سرعت، Core Web Vitals، CDN و پایگاه داده - معادل بومی و اوپن‌سورس WP Rocket PRO).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Speed_Engine {

	/**
	 * Cron hook of the optional scheduled database cleanup.
	 */
	const CLEANUP_HOOK = 'god_rocket_scheduled_db_cleanup';

	/**
	 * Disk cache base directory.
	 *
	 * @var string
	 */
	private $cache_dir;

	/**
	 * Speed settings array.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Track whether the first content image (LCP candidate) has been processed.
	 *
	 * @var bool
	 */
	private $lcp_image_processed = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->cache_dir = self::cache_base_dir();
		$this->settings  = self::get_settings();

		// Avoid duplicate HTML buffering if third-party WP Rocket is also active and user didn't force native engine.
		$external_rocket = defined( 'ROCKET_VERSION' ) && empty( $this->settings['force_when_wp_rocket_active'] );

		if ( ! $external_rocket ) {
			// 1. Full-Page Cache Serve & Output Buffering.
			// Priority 11 on purpose: WordPress canonical redirection runs at template_redirect:10 and plugin
			// access-control / redirect hooks normally run at <= 10, so a cache hit (which exits) must not
			// pre-empt them. The GOD SEO redirections module runs at priority 0 and is unaffected.
			add_action( 'template_redirect', array( $this, 'maybe_serve_or_buffer_page' ), 11 );

			// 2. Media, LCP fetchpriority="high" & LazyLoad filters.
			if ( ! empty( $this->settings['optimize_lcp_and_lazyload'] ) || ! empty( $this->settings['lcp_fetchpriority_high'] ) || ! empty( $this->settings['lazyload_images'] ) ) {
				add_filter( 'the_content', array( $this, 'optimize_content_media_and_lcp' ), 99 );
				if ( ! empty( $this->settings['lcp_fetchpriority_high'] ) ) {
					add_filter( 'post_thumbnail_html', array( $this, 'elevate_featured_image_lcp' ), 20, 1 );
					add_filter( 'woocommerce_single_product_image_thumbnail_html', array( $this, 'elevate_featured_image_lcp' ), 20, 1 );
				}
			}

			// 3. Speculation Rules API (Prerender / Prefetch next page on hover).
			if ( ! empty( $this->settings['speculation_rules'] ) ) {
				add_action( 'wp_head', array( $this, 'output_speculation_rules' ), 3 );
			}

			// 4. Critical CSS, content-visibility: auto & DNS Prefetch/Preconnect.
			add_action( 'wp_head', array( $this, 'output_resource_hints_and_critical_css' ), 2 );
		}

		// 5. WordPress & WooCommerce Bloat Remover + Heartbeat Control.
		add_action( 'init', array( $this, 'apply_bloat_removals' ) );
		add_filter( 'heartbeat_settings', array( $this, 'filter_heartbeat_frequency' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'optimize_frontend_assets_and_wc_fragments' ), 999 );

		// 6. Automatic (targeted) Cache Invalidation Hooks.
		add_action( 'save_post', array( $this, 'on_content_change_purge' ), 50, 2 );
		add_action( 'before_delete_post', array( $this, 'on_content_change_purge' ), 50, 2 );
		add_action( 'deleted_post', array( $this, 'on_content_change_purge' ), 50, 2 );
		add_action( 'comment_post', array( $this, 'on_comment_change_purge' ), 50 );
		add_action( 'wp_update_nav_menu', array( $this, 'purge_all_cache' ) );
		add_action( 'switch_theme', array( $this, 'purge_all_cache' ) );
		add_action( 'edited_term', array( $this, 'purge_all_cache' ) );
		add_action( 'delete_term', array( $this, 'purge_all_cache' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_stock_change_purge' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'on_stock_change_purge' ) );
		// CRUD saves (REST, CSV import, bulk edit, scheduled sales) can change price or stock
		// status without save_post, which left the old price cached.
		add_action( 'woocommerce_update_product', array( $this, 'on_product_id_change_purge' ), 50 );
		add_action( 'woocommerce_update_product_variation', array( $this, 'on_product_id_change_purge' ), 50 );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'on_product_id_change_purge' ), 50 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'on_product_id_change_purge' ), 50 );

		// 7. Optional scheduled database cleanup (OFF by default). The cron event always follows the saved setting.
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'optimize_database' ) );
		add_action( 'update_option_god_seo_speed', array( __CLASS__, 'on_settings_updated_sync' ), 10, 2 );
		add_action( 'add_option_god_seo_speed', array( __CLASS__, 'on_settings_updated_sync' ) );
		add_action( 'init', array( __CLASS__, 'reconcile_cleanup_schedule' ), 20 );
	}

	/**
	 * Per-post overrides the engine honours: post option key => global setting key.
	 *
	 * @return array
	 */
	public static function post_override_keys() {
		return array(
			'minify'    => 'minify_html',
			'async_css' => 'optimize_css_delivery',
			'defer_js'  => 'defer_js',
			'delay_js'  => 'delay_js_execution',
		);
	}

	/**
	 * Normalise stored per-post options to the honoured keys (0/1). Pre-2.7.7 meta used
	 * minify_css/minify_js for the HTML minifier; other old keys had no effect and are dropped.
	 *
	 * @param mixed $raw Stored meta.
	 * @return array
	 */
	public static function normalize_post_opts( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		if ( ! isset( $raw['minify'] ) && ( isset( $raw['minify_css'] ) || isset( $raw['minify_js'] ) ) ) {
			$raw['minify'] = ( ! empty( $raw['minify_css'] ) || ! empty( $raw['minify_js'] ) ) ? 1 : 0;
		}
		foreach ( array_keys( self::post_override_keys() ) as $k ) {
			if ( isset( $raw[ $k ] ) && '' !== $raw[ $k ] ) {
				$out[ $k ] = ! empty( $raw[ $k ] ) ? 1 : 0;
			}
		}
		return $out;
	}

	/**
	 * 2.7.7 migration: saves before 2.7.7 wrote every option into the post meta, so those posts
	 * stopped following later global changes. Values equal to the current global setting become
	 * "follow global"; values that differ are kept as deliberate overrides.
	 *
	 * @return int Posts updated.
	 */
	public static function migrate_post_opts() {
		global $wpdb;
		$global = self::get_settings();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_god_rocket_post_opts' ), ARRAY_A );
		$done   = 0;
		foreach ( (array) $rows as $row ) {
			$raw  = maybe_unserialize( $row['meta_value'] );
			$opts = self::normalize_post_opts( $raw );
			foreach ( self::post_override_keys() as $k => $g ) {
				if ( isset( $opts[ $k ] ) && (int) $opts[ $k ] === ( ! empty( $global[ $g ] ) ? 1 : 0 ) ) {
					unset( $opts[ $k ] );
				}
			}
			if ( $opts === $raw ) {
				continue;
			}
			if ( empty( $opts ) ) {
				delete_post_meta( (int) $row['post_id'], '_god_rocket_post_opts' );
			} else {
				update_post_meta( (int) $row['post_id'], '_god_rocket_post_opts', $opts );
			}
			$done++;
		}
		return $done;
	}

	/**
	 * Sync scheduled DB cleanup and standalone advanced-cache.php config when Rocket settings change.
	 */
	public static function on_settings_updated_sync( $old = null, $new = null ) {
		self::reconcile_cleanup_schedule();
		if ( class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			God_Seo_Rocket_Optimizer::sync_advanced_cache( self::get_settings() );
		}
		// Cached pages hold markup built with the old settings (e.g. Delay JS that broke the
		// cart button): drop them so the change shows immediately.
		if ( is_array( $old ) && is_array( $new ) && $old !== $new ) {
			self::purge_all();
		}
	}

	/**
	 * Absolute cache base directory (with trailing slash).
	 *
	 * @return string
	 */
	public static function cache_base_dir() {
		return WP_CONTENT_DIR . '/cache/god-seo-rocket/';
	}

	/**
	 * Make the cron event match the saved schedule_db_cleanup setting:
	 * 'none' clears it, a changed recurrence reschedules it. Cheap enough to run on init.
	 */
	public static function reconcile_cleanup_schedule() {
		$settings = self::get_settings();
		$wanted   = isset( $settings['schedule_db_cleanup'] ) ? (string) $settings['schedule_db_cleanup'] : 'none';
		$wanted   = in_array( $wanted, array( 'daily', 'weekly' ), true ) ? $wanted : 'none';
		$event    = wp_get_scheduled_event( self::CLEANUP_HOOK );

		if ( 'none' === $wanted ) {
			if ( $event ) {
				wp_clear_scheduled_hook( self::CLEANUP_HOOK );
			}
			return;
		}
		if ( $event && $event->schedule === $wanted ) {
			return;
		}
		if ( $event ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		}
		wp_schedule_event( time() + HOUR_IN_SECONDS, $wanted, self::CLEANUP_HOOK );
	}

	/**
	 * Get GOD Rocket configuration with optimal defaults matching WP Rocket PRO.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'enable_page_cache'           => 1,
			'enable_advanced_cache'       => 1,
			'cache_mobile'                => 1,
			'separate_mobile_cache'       => 1,
			'cache_logged_in_users'       => 0,
			'cache_lifespan_hours'        => 10,
			'minify_html'                 => 1,
			'minify_inline_css_js'        => 1,
			'minify_css_files'            => 0,
			'combine_css_files'           => 0,
			'exclude_css_files'           => '',
			'minify_js_files'             => 0,
			'combine_js_files'            => 0,
			'exclude_js_files'            => '',
			'optimize_css_delivery'       => 0,
			'remove_unused_css'           => 0,
			'rucss_safelist'              => "dashicons\nadmin-bar\nwoocommerce",
			'defer_js'                    => 1,
			'exclude_defer_js'            => "jquery.min.js\njquery.js",
			'delay_js_execution'          => 1,
			'delay_js_patterns'           => "gtag(\ngoogletagmanager.com\ngoogle-analytics.com\ncrisp.chat\nraychat.io\ngoftino.com\nyektanet.com\ntapsell.ir\nhotjar.com\nclarity.ms",
			'delay_js_keywords'           => "gtag(\ngoogletagmanager.com\ngoogle-analytics.com\ncrisp.chat\nraychat.io\ngoftino.com\nyektanet.com\ntapsell.ir\nhotjar.com\nclarity.ms",
			'content_visibility_auto'     => 1,
			'defer_offscreen_rendering'   => 1,
			'critical_css'                => '',
			'optimize_lcp_and_lazyload'   => 1,
			'lcp_fetchpriority_high'      => 1,
			'lazyload_images'             => 1,
			'lazyload_bg_images'          => 1,
			'lazyload_iframes'            => 1,
			'youtube_aparat_facade'       => 1,
			'add_missing_dims'            => 1,
			'add_missing_image_dims'      => 1,
			'webp_replace'                => 1,
			'optimize_google_fonts'       => 1,
			'host_google_fonts_locally'   => 0,
			'preload_fonts'               => '',
			'speculation_rules'           => 1,
			'enable_speculation_rules'    => 1,
			'speculation_eagerness'       => 'moderate',
			'preload_links_hover'         => 1,
			'disable_emojis'              => 1,
			'disable_embeds'              => 1,
			'disable_dashicons_guests'    => 1,
			'remove_query_strings'        => 0,
			'disable_xmlrpc'              => 1,
			'heartbeat_Freq'              => 60,
			'heartbeat_disable_frontend'  => 0,
			'heartbeat_backend'           => 'reduce',
			'heartbeat_editor'            => 'default',
			'heartbeat_frontend'          => 'reduce',
			'optimize_wc_cart_fragments'  => 1,
			'enable_cdn'                  => 0,
			'cdn_cname'                   => '',
			'cloudflare_zone_id'          => '',
			'cloudflare_api_token'        => '',
			'varnish_purge'               => 0,
			'varnish_purge_url'           => '',
			'preconnect_domains'          => "https://fonts.googleapis.com\nhttps://fonts.gstatic.com",
			'exclude_cache_uris'          => "/cart/\n/checkout/\n/my-account/\n/llms.txt\n/sitemap",
			'exclude_cache_cookies'       => "woocommerce_items_in_cart\nwp_woocommerce_session_",
			'exclude_user_agents'         => '',
			'cache_query_strings'         => '',
			'always_purge_urls'           => '',
			'schedule_db_cleanup'         => 'none',
			'force_when_wp_rocket_active' => 0,
		);

		$saved  = get_option( 'god_seo_speed', array() );
		$merged = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

		// Sync aliased keys between UI form fields and engine internals.
		if ( isset( $saved['cache_mobile'] ) ) {
			$merged['separate_mobile_cache'] = $saved['cache_mobile'];
		}
		if ( isset( $saved['delay_js_patterns'] ) ) {
			$merged['delay_js_keywords'] = $saved['delay_js_patterns'];
		}
		if ( isset( $saved['content_visibility_auto'] ) ) {
			$merged['defer_offscreen_rendering'] = $saved['content_visibility_auto'];
		}
		if ( isset( $saved['add_missing_dims'] ) ) {
			$merged['add_missing_image_dims'] = $saved['add_missing_dims'];
		}
		if ( isset( $saved['speculation_rules'] ) ) {
			$merged['enable_speculation_rules'] = $saved['speculation_rules'];
		}

		return $merged;
	}

	/**
	 * Determine if current request is eligible for Full-Page Caching / HTML Optimization.
	 * Evaluated both before serving a hit and again before writing a new entry.
	 *
	 * @return bool
	 */
	private function is_cacheable_request() {
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( isset( $_SERVER['REQUEST_URI'] ) && false !== stripos( self::raw_request_uri(), 'wp-login.php' ) ) {
			return false;
		}
		if ( class_exists( 'God_Seo_Security_Data' ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			$sec_cfg  = God_Seo_Security_Data::settings();
			$raw_uri  = self::raw_request_uri();
			$req_path = trim( (string) wp_parse_url( $raw_uri, PHP_URL_PATH ), '/' );
			$home_sub = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			if ( '' !== $home_sub && 0 === strpos( $req_path, $home_sub . '/' ) ) {
				$req_path = substr( $req_path, strlen( $home_sub ) + 1 );
			} elseif ( '' !== $home_sub && $req_path === $home_sub ) {
				$req_path = '';
			}
			$custom_slug = trim( (string) $sec_cfg['custom_login_slug'], '/' );
			if ( '' !== $custom_slug && ( 0 === strcasecmp( $req_path, $custom_slug ) || 0 === stripos( $req_path, $custom_slug . '/' ) ) ) {
				return false;
			}
			$staff_pref = trim( (string) $sec_cfg['staff_portal_prefix'], '/' );
			if ( '' !== $staff_pref && ( 0 === strcasecmp( $req_path, $staff_pref ) || 0 === stripos( $req_path, $staff_pref . '/' ) ) ) {
				return false;
			}
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			return false;
		}
		if ( is_404() || is_search() || is_feed() || is_preview() || is_robots() || is_trackback() || is_embed() ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			if ( empty( $this->settings['cache_logged_in_users'] ) || current_user_can( 'manage_options' ) ) {
				return false;
			}
		}
		// Never cache password-protected posts: once a visitor unlocks one,
		// post_password_required() is false and the full text would be cached for everyone.
		if ( is_singular() && ( post_password_required() || '' !== (string) get_post_field( 'post_password', get_queried_object_id() ) ) ) {
			return false;
		}

		// Only cache this site's own host, so arbitrary Host headers cannot create
		// entries that are never purged.
		$req_host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( preg_replace( '/:\d+$/', '', sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) ) : '';
		if ( '' === $req_host || ! God_Seo_Http_Policy::is_own_host( $req_host ) ) {
			return false;
		}

		// Personalized responses: commenter details/unapproved comments, unlocked
		// password posts, WooCommerce sessions, stale login cookies.
		if ( ! empty( $_COOKIE ) ) {
			$private_prefixes = array( 'comment_author_', 'wp-postpass_', 'wp_woocommerce_session_', 'woocommerce_cart_hash' );
			if ( ! is_user_logged_in() ) {
				$private_prefixes[] = 'wordpress_logged_in_';
			}
			foreach ( array_keys( $_COOKIE ) as $c_name ) {
				foreach ( $private_prefixes as $prefix ) {
					if ( 0 === strpos( (string) $c_name, $prefix ) ) {
						return false;
					}
				}
			}
		}
		if ( is_singular() ) {
			$queried_id = get_queried_object_id();
			if ( $queried_id && '1' === (string) get_post_meta( $queried_id, '_god_rocket_never_cache', true ) ) {
				return false;
			}
		}
		if ( get_query_var( 'god_seo_sitemap' ) || get_query_var( 'god_seo_llms' ) ) {
			return false;
		}

		// Do not cache requests with non-tracking query parameters unless allowlisted in cache_query_strings.
		if ( ! empty( $_GET ) ) {
			$allowed_utm   = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'ynsrc' );
			$allowed_extra = ! empty( $this->settings['cache_query_strings'] )
				? array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['cache_query_strings'] ) ) )
				: array();
			$other_keys    = array_diff( array_keys( $_GET ), $allowed_utm, $allowed_extra );
			if ( ! empty( $other_keys ) ) {
				return false;
			}
		}

		// Bypass WooCommerce dynamic pages or active cart sessions.
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		if ( ! empty( $_COOKIE['woocommerce_items_in_cart'] ) && '0' !== (string) $_COOKIE['woocommerce_items_in_cart'] ) {
			return false;
		}

		// Custom excluded cookies (WP Rocket Never Cache Cookies).
		if ( ! empty( $this->settings['exclude_cache_cookies'] ) && ! empty( $_COOKIE ) ) {
			$cookie_rules = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['exclude_cache_cookies'] ) ) );
			foreach ( array_keys( $_COOKIE ) as $c_name ) {
				foreach ( $cookie_rules as $c_rule ) {
					if ( 'woocommerce_items_in_cart' === $c_rule ) {
						continue;
					}
					if ( '' !== $c_rule && false !== stripos( (string) $c_name, $c_rule ) ) {
						return false;
					}
				}
			}
		}

		// Custom excluded User Agents (WP Rocket Never Cache User Agents).
		if ( ! empty( $this->settings['exclude_user_agents'] ) && ! empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$ua       = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
			$ua_rules = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['exclude_user_agents'] ) ) );
			foreach ( $ua_rules as $ua_rule ) {
				if ( '' !== $ua_rule && false !== stripos( $ua, $ua_rule ) ) {
					return false;
				}
			}
		}

		$uri = self::raw_request_uri();
		if ( preg_match( '#\.(?:xml|xsl|txt|json|php)$#i', (string) wp_parse_url( $uri, PHP_URL_PATH ) ) ) {
			return false;
		}

		$exclusions = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['exclude_cache_uris'] ) ) );
		foreach ( $exclusions as $ex ) {
			if ( '' !== $ex && false !== stripos( $uri, $ex ) ) {
				return false;
			}
		}

		/**
		 * Last word on request-level cache eligibility (return false to bypass the page cache).
		 *
		 * @param bool   $can_cache Whether this request may be served from / written to the cache.
		 * @param string $uri       Request URI.
		 */
		return (bool) apply_filters( 'god_seo_rocket_can_cache', true, $uri );
	}

	/**
	 * Response-level cache policy: may a rendered response with these headers/status be stored?
	 * Rejects DONOTCACHEPAGE, non-200 statuses, Set-Cookie and Cache-Control private/no-store/no-cache.
	 *
	 * @param int        $status     HTTP status (0/false = unknown, treated as 200 for CLI).
	 * @param array|null $headers    Raw "Name: value" header lines (default headers_list()).
	 * @param bool|null  $donotcache Override for the DONOTCACHEPAGE constant (null = read the constant).
	 * @return bool
	 */
	public static function response_allows_cache( $status = 200, $headers = null, $donotcache = null ) {
		if ( null === $donotcache ) {
			$donotcache = defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE;
		}
		if ( $donotcache ) {
			return false;
		}
		$status = (int) $status;
		if ( 0 !== $status && 200 !== $status ) {
			return false;
		}
		if ( null === $headers ) {
			$headers = function_exists( 'headers_list' ) ? headers_list() : array();
		}
		foreach ( (array) $headers as $line ) {
			$line = (string) $line;
			if ( 0 === stripos( $line, 'Set-Cookie:' ) ) {
				return false;
			}
			if ( 0 === stripos( $line, 'Cache-Control:' ) && preg_match( '/\b(?:private|no-store|no-cache)\b/i', $line ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Normalize a host for cache keys.
	 *
	 * @param string $host Host (optionally with port).
	 * @return string
	 */
	private static function normalize_host( $host ) {
		$host = strtolower( sanitize_file_name( (string) $host ) );
		return '' === $host ? 'default' : $host;
	}

	/**
	 * Normalize a URL path for cache keys (stable percent-encoding case).
	 *
	 * @param string|null $path Path.
	 * @return string
	 */
	private static function normalize_path( $path ) {
		$path = '/' . ltrim( (string) $path, '/' );
		return preg_replace_callback(
			'/%[0-9a-f]{2}/i',
			function( $m ) {
				return strtoupper( $m[0] );
			},
			$path
		);
	}

	/**
	 * Hash identifying one URL (all device/variant/user copies share it, which makes targeted purge possible).
	 *
	 * @param string $host Normalized host.
	 * @param string $path Normalized path.
	 * @return string
	 */
	private static function url_hash( $host, $path ) {
		return md5( $host . '|' . $path );
	}

	/**
	 * Non-guessable per-user cache sub-directory name.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function user_dir_name( $user_id ) {
		return substr( hash_hmac( 'sha256', 'god-seo-rocket-user-' . (int) $user_id, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Cache file for a set of key parts.
	 *
	 * @param array $parts   Key parts: host, path, device (+ any extra variant parts).
	 * @param int   $user_id Logged-in user ID or 0.
	 * @return string
	 */
	public static function cache_file_for_parts( array $parts, $user_id = 0 ) {
		$host   = isset( $parts['host'] ) ? (string) $parts['host'] : 'default';
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$device = isset( $parts['device'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $parts['device'] ) ) : 'desktop';
		$extra  = array_diff_key( $parts, array_flip( array( 'host', 'path', 'device' ) ) );
		ksort( $extra );
		$variant = $extra ? '-' . substr( md5( wp_json_encode( $extra ) ), 0, 12 ) : '';
		$dir     = self::cache_base_dir();
		if ( $user_id ) {
			$dir .= 'users/' . self::user_dir_name( $user_id ) . '/';
		}
		return $dir . self::url_hash( $host, $path ) . '-' . $device . $variant . '.html';
	}

	/**
	 * Read REQUEST_URI without stripping percent-encoded octets (%XX) for Persian/UTF-8 paths.
	 *
	 * @return string
	 */
	private static function raw_request_uri() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '/';
		}
		$clean = preg_replace( '/[\x00-\x1F\x7F]/', '', (string) wp_unslash( $_SERVER['REQUEST_URI'] ) );
		return is_string( $clean ) && '' !== $clean ? $clean : '/';
	}

	/**
	 * Compute disk cache file path for current URL, device type & optional logged-in user.
	 *
	 * @return string
	 */
	private function get_cache_file_path() {
		// The gate only admits this site's own host, so key on the canonical host:
		// purge builds keys the same way and always finds the entry.
		$host      = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$uri       = self::raw_request_uri();
		$path_only = wp_parse_url( $uri, PHP_URL_PATH );

		$parts = array(
			'host'   => self::normalize_host( $host ),
			'path'   => self::normalize_path( $path_only ),
			'device' => ( ! empty( $this->settings['separate_mobile_cache'] ) && wp_is_mobile() ) ? 'mobile' : 'desktop',
		);

		if ( ! empty( $_GET ) && ! empty( $this->settings['cache_query_strings'] ) ) {
			$allowed_extra = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['cache_query_strings'] ) ) );
			foreach ( $allowed_extra as $qs_key ) {
				if ( '' !== $qs_key && isset( $_GET[ $qs_key ] ) && is_scalar( $_GET[ $qs_key ] ) ) {
					$parts[ 'qs_' . $qs_key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $qs_key ] ) );
				}
			}
		}

		/**
		 * Vary the page cache (language, currency, consent...). Add scalar parts to the array; requests
		 * with different extra parts are cached separately. Unsupported contexts should bypass via
		 * 'god_seo_rocket_can_cache' instead.
		 *
		 * @param array $parts    Key parts (host, path, device).
		 * @param array $settings Speed settings.
		 */
		$filtered = apply_filters( 'god_seo_rocket_cache_key_parts', $parts, $this->settings );
		if ( is_array( $filtered ) ) {
			$parts = $filtered;
		}

		$user_id = ( is_user_logged_in() && ! empty( $this->settings['cache_logged_in_users'] ) ) ? get_current_user_id() : 0;
		return self::cache_file_for_parts( $parts, $user_id );
	}

	/**
	 * Create a cache directory and deny direct HTTP access to it.
	 *
	 * @param string $dir Directory.
	 */
	private static function prepare_cache_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
		if ( ! file_exists( $dir . 'index.php' ) ) {
			@file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			@file_put_contents(
				$dir . '.htaccess',
				"# Cached pages are served by PHP only; never directly over HTTP.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n"
			);
		}
		// phpcs:enable
	}

	/**
	 * Atomically publish a cache file (temp file in the same directory + rename).
	 *
	 * @param string $file Final path.
	 * @param string $html Content.
	 * @return bool
	 */
	private static function write_cache_file( $file, $html ) {
		$dir = trailingslashit( dirname( $file ) );
		self::prepare_cache_dir( self::cache_base_dir() );
		if ( $dir !== self::cache_base_dir() ) {
			self::prepare_cache_dir( self::cache_base_dir() . 'users/' );
			self::prepare_cache_dir( $dir );
		}
		if ( ! is_dir( $dir ) ) {
			return false;
		}
		$tmp = $dir . '.' . wp_generate_password( 12, false ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
		if ( false === @file_put_contents( $tmp, $html ) ) {
			wp_delete_file( $tmp );
			return false;
		}
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}

	/**
	 * Read a fresh, complete cache entry or null (missing, stale, unreadable or truncated).
	 *
	 * @param string $file     Cache file.
	 * @param int    $lifespan Seconds.
	 * @return string|null
	 */
	private static function read_cache_file( $file, $lifespan ) {
		$mtime = @filemtime( $file );
		if ( ! $mtime || ( time() - $mtime ) >= $lifespan ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$html = @file_get_contents( $file );
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '</html>' ) ) {
			return null;
		}
		return $html;
	}

	/**
	 * Serve cached HTML file if fresh, otherwise start output buffer to optimize & cache page.
	 */
	public function maybe_serve_or_buffer_page() {
		if ( ! $this->is_cacheable_request() ) {
			return;
		}

		$cache_enabled = ! empty( $this->settings['enable_page_cache'] );
		$cache_file    = $this->get_cache_file_path();
		$lifespan_sec  = max( 1, (int) $this->settings['cache_lifespan_hours'] ) * HOUR_IN_SECONDS;

		if ( $cache_enabled ) {
			$cached = self::read_cache_file( $cache_file, $lifespan_sec );
			if ( null !== $cached ) {
				if ( ! headers_sent() ) {
					header( 'X-GOD-Rocket-Cache: HIT' );
					header( 'Content-Type: text/html; charset=UTF-8' );
				}
				echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stored full-page HTML.
				exit;
			}
		}

		if ( ! headers_sent() ) {
			header( 'X-GOD-Rocket-Cache: MISS' );
		}
		ob_start( array( $this, 'process_html_output_buffer' ) );
	}

	/**
	 * Output Buffer Callback: Optimizes HTML, CSS, JS, LCP, CDN, and writes to disk cache.
	 *
	 * @param string $html Raw page HTML.
	 * @return string Optimized HTML.
	 */
	public function process_html_output_buffer( $html ) {
		if ( strlen( $html ) < 250 || false === stripos( $html, '<html' ) || false === stripos( $html, '</html>' ) ) {
			return $html;
		}

		// Per-Post / Per-Product GOD Rocket Overrides (Screenshot 2: تنظیمات GOD Rocket)
		$post_opts = array();
		if ( is_singular() ) {
			$qid = get_queried_object_id();
			if ( $qid ) {
				$raw_opts = get_post_meta( $qid, '_god_rocket_post_opts', true );
				if ( is_array( $raw_opts ) ) {
					$post_opts = $raw_opts;
				}
			}
		}

		// A key present in the post meta is an explicit override; a missing key follows the global setting.
		$post_opts    = self::normalize_post_opts( $post_opts );
		$do_async_css = isset( $post_opts['async_css'] ) ? ! empty( $post_opts['async_css'] ) : ! empty( $this->settings['optimize_css_delivery'] );
		$do_delay_js  = isset( $post_opts['delay_js'] ) ? ! empty( $post_opts['delay_js'] ) : ! empty( $this->settings['delay_js_execution'] );
		$do_defer_js  = isset( $post_opts['defer_js'] ) ? ! empty( $post_opts['defer_js'] ) : ! empty( $this->settings['defer_js'] );
		$do_minify    = isset( $post_opts['minify'] ) ? ! empty( $post_opts['minify'] ) : ! empty( $this->settings['minify_html'] );

		// 0. Host Google Fonts Locally (.woff2), or fallback to display=swap.
		if ( ! empty( $this->settings['host_google_fonts_locally'] ) && class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			$html = God_Seo_Rocket_Optimizer::localize_google_fonts( $html );
		}

		// 1. Minify / Combine CSS & JS files on disk, plus optional DOM-guided Unused CSS pruning.
		if ( class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			$html = God_Seo_Rocket_Optimizer::optimize_css_and_js_files( $html, $this->settings );
			if ( ! empty( $this->settings['remove_unused_css'] ) ) {
				$html = God_Seo_Rocket_Optimizer::apply_remove_unused_css( $html, $this->settings );
			}
		}

		// 2. Optimize CSS Delivery (Async Non-Critical Stylesheets — WP Rocket Optimize CSS Delivery).
		if ( $do_async_css ) {
			$html = $this->apply_async_css_delivery( $html );
		}

		// 3. Delay JS Execution until user interaction (WP Rocket Delay JS feature).
		if ( $do_delay_js ) {
			$html = $this->apply_delay_js( $html );
		}

		// 4. Defer non-critical JavaScript files.
		if ( $do_defer_js ) {
			$html = $this->apply_defer_js( $html );
		}

		// 5. Optimize remaining Google Fonts URLs (add display=swap if missing).
		if ( ! empty( $this->settings['optimize_google_fonts'] ) ) {
			$html = preg_replace_callback(
				'#https://fonts\.googleapis\.com/css2?\?[^"\'>\s]+#i',
				function( $m ) {
					return ( false === stripos( $m[0], 'display=' ) ) ? $m[0] . '&display=swap' : $m[0];
				},
				$html
			);
		}

		// 6. CSS Background LazyLoad + Hover Link Prefetch fallback.
		if ( class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			$html = God_Seo_Rocket_Optimizer::apply_bg_lazyload_and_hover_preload( $html, $this->settings );
		}

		// 7. Rewrite static assets to CDN CNAME if enabled (ArvanCloud / Cloudflare / RocketCDN).
		if ( ! empty( $this->settings['enable_cdn'] ) && ! empty( $this->settings['cdn_cname'] ) ) {
			$html = $this->apply_cdn_rewrite( $html );
		}

		// 8. Minify Inline CSS & JS and HTML whitespace.
		if ( $do_minify ) {
			$html = $this->minify_html_document( $html );
		}

		$stamp = "\n<!-- Cached & Optimized by GOD Rocket PRO Engine by hami (https://hami9.ir) (" . current_time( 'mysql' ) . ") -->";
		$html .= $stamp;

		// 7. Save to Disk Cache only when the *final* response is cacheable: request gate re-evaluated
		// (DONOTCACHEPAGE may have been set during rendering), HTTP 200, no Set-Cookie, no private/no-store.
		if ( ! empty( $this->settings['enable_page_cache'] ) && $this->is_cacheable_request() ) {
			$http_code = function_exists( 'http_response_code' ) ? (int) http_response_code() : 200;
			if ( self::response_allows_cache( $http_code ) ) {
				if ( self::write_cache_file( $this->get_cache_file_path(), $html ) ) {
					$req_uri = self::raw_request_uri();
					self::register_paginated_path( self::normalize_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), self::normalize_path( wp_parse_url( $req_uri, PHP_URL_PATH ) ) );
				}
			}
		}

		return $html;
	}

	/**
	 * Convert render-blocking stylesheets into non-blocking preload links with noscript fallback (WP Rocket Optimize CSS Delivery).
	 * Every original attribute (media, integrity, crossorigin, referrerpolicy, id, nonce, data-*) is kept.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function apply_async_css_delivery( $html ) {
		$safelist = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['rucss_safelist'] ) ) );
		$blocks   = array();
		$salt     = substr( md5( (string) wp_rand() ), 0, 8 );
		$masked   = preg_replace_callback(
			'#<(noscript|script|textarea)\b[^>]*>.*?</\1\s*>|<!--.*?-->#is',
			function ( $m ) use ( &$blocks, $salt ) {
				$key            = '@@GODRACSS' . $salt . count( $blocks ) . '@@';
				$blocks[ $key ] = $m[0];
				return $key;
			},
			$html
		);
		if ( ! is_string( $masked ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'/<link\b[^>]*>/i',
			function( $m ) use ( $safelist ) {
				$tag = $m[0];
				if ( ! preg_match( '/(?<![\w-])rel\s*=\s*(["\'])stylesheet\1/i', $tag ) ) {
					return $tag;
				}
				if ( preg_match( '/(?<![\w-])media\s*=\s*(["\'])print\1/i', $tag ) || preg_match( '/(?<![\w-])(?:onload|as)\s*=/i', $tag ) ) {
					return $tag;
				}
				foreach ( $safelist as $safe ) {
					if ( '' !== $safe && false !== stripos( $tag, $safe ) ) {
						return $tag;
					}
				}
				if ( ! preg_match( '/(?<![\w-])href\s*=\s*(["\'])[^"\']+\1/i', $tag ) ) {
					return $tag;
				}
				$async = preg_replace( '/(?<![\w-])rel\s*=\s*(["\'])stylesheet\1/i', 'rel="preload" as="style"', $tag, 1 );
				$async = preg_replace( '/\s*(\/?)>$/', ' onload="this.onload=null;this.rel=\'stylesheet\'"$1>', $async, 1 );
				return $async . '<noscript>' . $tag . '</noscript>';
			},
			$masked
		);
		if ( ! is_string( $out ) ) {
			return $html;
		}
		return $blocks ? strtr( $out, $blocks ) : $out;
	}

	/**
	 * Rewrite static wp-content/wp-includes URLs to the configured CDN CNAME.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	private function apply_cdn_rewrite( $html ) {
		$cdn_url  = rtrim( trim( (string) $this->settings['cdn_cname'] ), '/' );
		$site_url = rtrim( site_url(), '/' );
		if ( empty( $cdn_url ) || 0 !== strpos( $cdn_url, 'http' ) || $cdn_url === $site_url ) {
			return $html;
		}
		$escaped_site = preg_quote( $site_url, '#' );
		return preg_replace(
			'#' . $escaped_site . '(/(?:wp-content|wp-includes)/[^"\'\s\)>]+\.(?:css|js|jpe?g|png|gif|webp|avif|svg|woff2?|ttf|eot))#i',
			$cdn_url . '$1',
			$html
		);
	}

	/**
	 * Delay specified third-party or heavy scripts until first user interaction (scroll, mousemove, touchstart, keydown).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	private function apply_delay_js( $html ) {
		$keywords = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['delay_js_keywords'] ) ) );
		if ( empty( $keywords ) ) {
			return $html;
		}

		$delayed_count = 0;
		$html          = preg_replace_callback(
			'/<script\b([^>]*)>(.*?)<\/script>/is',
			function( $m ) use ( $keywords, &$delayed_count ) {
				$attrs = $m[1];
				$body  = $m[2];
				$full  = $m[0];

				if ( preg_match( '/(?<![\w-])type\s*=\s*(["\']?)\s*(?:application\/(?:ld\+)?json|text\/(?:template|html)|importmap|speculationrules|god-rocket\/lazyload)\b/i', $attrs ) || false !== stripos( $attrs, 'god-rocket-no-delay' ) ) {
					return $full;
				}

				foreach ( $keywords as $kw ) {
					if ( '' !== $kw && ( false !== stripos( $attrs, $kw ) || false !== stripos( $body, $kw ) ) ) {
						$delayed_count++;
						$clean_attrs = preg_replace( '/(?<![\w-])type\s*=\s*(?:(["\']).*?\1|[^\s>]+)/i', '', $attrs );
						return '<script type="god-rocket/lazyload" ' . trim( (string) $clean_attrs ) . '>' . $body . '</script>';
					}
				}
				return $full;
			},
			$html
		);

		if ( $delayed_count > 0 ) {
			$loader = '<script id="god-rocket-delay-loader">!function(){var e=!1,t=["keydown","mousemove","touchmove","touchstart","wheel","click"],n=function(){if(!e){e=!0,t.forEach(function(e){window.removeEventListener(e,n,{passive:!0})});document.querySelectorAll("script[type=\'god-rocket/lazyload\']").forEach(function(e){var t=document.createElement("script");t.async=!1,Array.from(e.attributes).forEach(function(e){"type"!==e.name&&t.setAttribute(e.name,e.value)}),t.textContent=e.textContent,e.parentNode.replaceChild(t,e)})}};t.forEach(function(e){window.addEventListener(e,n,{passive:!0})}),setTimeout(n,6500)}();</script>';
			$html   = str_ireplace( '</body>', $loader . "\n</body>", $html );
		}

		return $html;
	}

	/**
	 * Does an attribute string contain the named attribute (not merely a substring such as data-src)?
	 *
	 * @param string $attrs Attribute string.
	 * @param string $name  Attribute name.
	 * @return bool
	 */
	private static function has_attr( $attrs, $name ) {
		return (bool) preg_match( '/(?<![\w-])' . preg_quote( $name, '/' ) . '(?=[\s=\/>]|$)/i', $attrs );
	}

	/**
	 * Add `defer` attribute to external classic scripts. Honors the exclude_defer_js setting and skips
	 * scripts that are already async/defer, ES modules / nomodule, delayed scripts and jQuery core.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function apply_defer_js( $html ) {
		$excluded = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['exclude_defer_js'] ) ) );
		return preg_replace_callback(
			'/<script\b([^>]*(?<![\w-])src=(["\'])([^"\']+)\2[^>]*)><\/script>/i',
			function( $m ) use ( $excluded ) {
				$attrs = $m[1];
				$src   = $m[3];
				if ( self::has_attr( $attrs, 'defer' ) || self::has_attr( $attrs, 'async' ) || self::has_attr( $attrs, 'nomodule' ) ) {
					return $m[0];
				}
				if ( preg_match( '/(?<![\w-])type\s*=\s*["\']?\s*(?:module|god-rocket\/lazyload)/i', $attrs ) ) {
					return $m[0];
				}
				if ( preg_match( '#/jquery(?:\.min)?\.js(?:\?|$)#i', $src ) || false !== stripos( $src, 'wp-includes/js/dist/' ) ) {
					return $m[0];
				}
				foreach ( $excluded as $ex ) {
					if ( '' !== $ex && ( false !== stripos( $src, $ex ) || false !== stripos( $attrs, $ex ) ) ) {
						return $m[0];
					}
				}
				return '<script' . $attrs . ' defer></script>';
			},
			$html
		);
	}

	/**
	 * Safely minify HTML document. <script>, <style>, <pre> and <textarea> blocks are lifted out
	 * behind placeholders first and restored byte-for-byte afterwards.
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	public function minify_html_document( $html ) {
		$blocks = array();
		$salt   = wp_generate_password( 10, false );
		$res    = preg_replace_callback(
			'#<(script|style|pre|textarea)\b[^>]*>.*?</\1\s*>#is',
			function( $m ) use ( &$blocks, $salt ) {
				$key            = '@@GODRKEEP' . $salt . count( $blocks ) . '@@';
				$blocks[ $key ] = $m[0];
				return $key;
			},
			$html
		);
		if ( is_string( $res ) ) {
			$html = $res;
		}

		// Strip standard HTML comments (except IE conditionals or GOD SEO markers).
		$stripped = preg_replace( '/<!--(?!\s*(?:\[if [^\]]+]|<!|>|Optimized|GOD SEO))(?:(?!-->).)*-->/s', '', $html );
		if ( is_string( $stripped ) ) {
			$html = $stripped;
		}
		// Collapse multiple spaces/newlines between tags.
		$collapsed = preg_replace( '/>\s{2,}</u', '> <', $html );
		if ( is_string( $collapsed ) ) {
			$html = $collapsed;
		}

		if ( $blocks ) {
			$html = strtr( $html, $blocks );
		}
		return trim( $html );
	}

	/**
	 * Elevate featured / WooCommerce main product image with fetchpriority="high" and remove loading="lazy" (Modern Web Guidance `optimize-image-priority`).
	 *
	 * @param string $html Image HTML tag.
	 * @return string
	 */
	public function elevate_featured_image_lcp( $html ) {
		if ( empty( $html ) || $this->lcp_image_processed ) {
			return $html;
		}
		$this->lcp_image_processed = true;

		// MANDATORY per modern-web-guidance `optimize-image-priority`: DO NOT combine fetchpriority="high" with loading="lazy".
		$html = preg_replace( '/\s*\bloading=(["\'])lazy\1/i', '', $html );
		if ( false === stripos( $html, 'fetchpriority=' ) ) {
			$html = preg_replace( '/<img\b/i', '<img fetchpriority="high" decoding="async"', $html, 1 );
		}
		return $html;
	}

	/**
	 * Real intrinsic dimensions for an <img> that is a WordPress attachment (wp-image-ID class), or null.
	 * Never invents a size.
	 *
	 * @param string $attrs Attribute string of the img tag.
	 * @return array|null array( width, height ).
	 */
	private static function attachment_dimensions( $attrs ) {
		if ( ! preg_match( '/\bwp-image-(\d+)\b/', $attrs, $id_m ) || ! preg_match( '/(?<![\w-])src=(["\'])([^"\']+)\1/i', $attrs, $src_m ) ) {
			return null;
		}
		$attachment_id = (int) $id_m[1];
		if ( ! function_exists( 'wp_image_src_get_dimensions' ) || ! function_exists( 'wp_get_attachment_metadata' ) ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) ) {
			return null;
		}
		$dims = wp_image_src_get_dimensions( $src_m[2], $meta, $attachment_id );
		if ( is_array( $dims ) && ! empty( $dims[0] ) && ! empty( $dims[1] ) ) {
			return array( (int) $dims[0], (int) $dims[1] );
		}
		return null;
	}

	/**
	 * Optimize content images & iframes:
	 * - 1st image (if LCP not yet processed): fetchpriority="high", no loading="lazy".
	 * - 2nd+ images: loading="lazy" (without fetchpriority="low" per modern-web-guidance `optimize-image-priority`), WebP replacement.
	 * - width/height are only added from real attachment metadata, never invented.
	 * - iframes: loading="lazy".
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	public function optimize_content_media_and_lcp( $content ) {
		if ( is_admin() || empty( $content ) ) {
			return $content;
		}

		$img_index   = 0;
		$add_dims    = ! empty( $this->settings['add_missing_image_dims'] );
		$webp_on     = ! empty( $this->settings['webp_replace'] );
		$lcp_boost   = ! empty( $this->settings['lcp_fetchpriority_high'] );
		$lazy_imgs   = ! empty( $this->settings['lazyload_images'] );
		$lazy_iframe = ! empty( $this->settings['lazyload_iframes'] );
		$upload_dir  = wp_upload_dir();

		$content = preg_replace_callback(
			'/<img\s([^>]+)>/i',
			function( $m ) use ( &$img_index, $add_dims, $webp_on, $lcp_boost, $lazy_imgs, $upload_dir ) {
				$attrs = rtrim( trim( $m[1] ), '/' );
				$img_index++;

				// Optional WebP local replacement if .webp file exists alongside .jpg/.png (supports src & srcset).
				if ( $webp_on && ! empty( $upload_dir['baseurl'] ) && preg_match( '/(?<![\w-])src=(["\'])(https?:\/\/[^"\']+\.(?:jpe?g|png))\1/i', $attrs, $src_m ) ) {
					$replace_if_webp = function ( $img_url ) use ( $upload_dir ) {
						if ( 0 !== strpos( $img_url, $upload_dir['baseurl'] ) ) {
							return $img_url;
						}
						$rel_file  = substr( $img_url, strlen( $upload_dir['baseurl'] ) );
						$disk_path = $upload_dir['basedir'] . $rel_file;
						return file_exists( $disk_path . '.webp' ) ? $img_url . '.webp' : $img_url;
					};
					$img_url = $src_m[2];
					$new_url = $replace_if_webp( $img_url );
					if ( $new_url !== $img_url ) {
						$attrs = str_replace( $img_url, $new_url, $attrs );
					}
					if ( self::has_attr( $attrs, 'srcset' ) ) {
						$attrs = preg_replace_callback(
							'/(?<![\w-])srcset=(["\'])([^"\']+)\1/i',
							function ( $sm ) use ( $replace_if_webp ) {
								$parts = array_map( 'trim', explode( ',', $sm[2] ) );
								foreach ( $parts as &$part ) {
									if ( preg_match( '/^(https?:\/\/\S+\.(?:jpe?g|png))(\s+.*)?$/i', $part, $pm ) ) {
										$part = $replace_if_webp( $pm[1] ) . ( isset( $pm[2] ) ? $pm[2] : '' );
									}
								}
								return 'srcset=' . $sm[1] . implode( ', ', $parts ) . $sm[1];
							},
							$attrs
						);
					}
				}

				// Add width/height (CLS) only from real attachment metadata, and only when BOTH are absent.
				if ( $add_dims && ! self::has_attr( $attrs, 'width' ) && ! self::has_attr( $attrs, 'height' ) ) {
					$dims = self::attachment_dimensions( $attrs );
					if ( $dims ) {
						$attrs .= ' width="' . $dims[0] . '" height="' . $dims[1] . '"';
					}
				}

				if ( 1 === $img_index && ! $this->lcp_image_processed && $lcp_boost ) {
					$this->lcp_image_processed = true;
					$attrs                     = preg_replace( '/\s*\bloading=(["\'])lazy\1/i', '', $attrs );
					if ( ! self::has_attr( $attrs, 'fetchpriority' ) ) {
						$attrs .= ' fetchpriority="high"';
					}
					if ( ! self::has_attr( $attrs, 'decoding' ) ) {
						$attrs .= ' decoding="async"';
					}
				} elseif ( $lazy_imgs ) {
					// Standard below-the-fold image: use loading="lazy" ALONE (omit fetchpriority="low" or "auto").
					if ( ! self::has_attr( $attrs, 'loading' ) && ! preg_match( '/fetchpriority=(["\'])high\1/i', $attrs ) ) {
						$attrs .= ' loading="lazy"';
						if ( ! self::has_attr( $attrs, 'decoding' ) ) {
							$attrs .= ' decoding="async"';
						}
					}
				}

				return '<img ' . trim( $attrs ) . '>';
			},
			$content
		);

		// Native lazy-loading for iframes (Aparat, YouTube, Maps).
		if ( $lazy_iframe ) {
			$content = preg_replace_callback(
				'/<iframe\s([^>]+)>/i',
				function( $m ) {
					$attrs = rtrim( trim( $m[1] ), '/' );
					if ( ! self::has_attr( $attrs, 'loading' ) ) {
						$attrs .= ' loading="lazy"';
					}
					return '<iframe ' . trim( $attrs ) . '>';
				},
				$content
			);
		}

		return $content;
	}

	/**
	 * Build the speculation rules array (public for tests). Excludes admin/login/logout, any URL with a
	 * query string, and cart/checkout/account pages (the site's real WooCommerce permalinks plus defaults).
	 *
	 * @return array
	 */
	public function build_speculation_rules() {
		$eagerness = ! empty( $this->settings['speculation_eagerness'] ) ? $this->settings['speculation_eagerness'] : 'moderate';
		if ( ! in_array( $eagerness, array( 'conservative', 'moderate', 'eager' ), true ) ) {
			$eagerness = 'moderate';
		}

		$paths = array( '/wp-admin/*', '/wp-login.php*', '/*logout*', '/cart/*', '/checkout/*', '/my-account/*' );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$link = wc_get_page_permalink( $page );
				$path = $link ? (string) wp_parse_url( $link, PHP_URL_PATH ) : '';
				$path = rtrim( $path, '/' );
				if ( '' !== $path ) {
					$paths[] = $path;
					$paths[] = $path . '/*';
				}
			}
		}
		/**
		 * Extra href_matches patterns that must never be speculated.
		 *
		 * @param string[] $paths URL-pattern paths.
		 */
		$paths = array_values( array_unique( (array) apply_filters( 'god_seo_rocket_speculation_exclusions', $paths ) ) );

		$and = array(
			array( 'href_matches' => '/*' ),
			array( 'not' => array( 'href_matches' => '/*\\?*' ) ),
		);
		foreach ( $paths as $p ) {
			$and[] = array( 'not' => array( 'href_matches' => (string) $p ) );
		}
		$and[] = array( 'not' => array( 'selector_matches' => '.do-not-prerender' ) );
		$and[] = array( 'not' => array( 'selector_matches' => '[rel~=nofollow]' ) );

		$rule = array(
			'where'     => array( 'and' => $and ),
			'eagerness' => $eagerness,
		);

		return array(
			'tag'       => 'god-seo-rocket-speculations',
			'prefetch'  => array( $rule ),
			'prerender' => array( $rule ),
		);
	}

	/**
	 * Output Speculation Rules API (<script type="speculationrules">) for instant next-page navigation
	 * (Modern Web Guidance `improve-next-page-load-performance`).
	 */
	public function output_speculation_rules() {
		if ( is_user_logged_in() ) {
			return;
		}
		echo God_Seo_Helper::json_script_tag( $this->build_speculation_rules(), 'speculationrules' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- script-safe JSON.
	}

	/**
	 * Output DNS Prefetch, Preconnect, Critical CSS, and `content-visibility: auto` with `contain-intrinsic-size`
	 * for below-the-fold sections (Modern Web Guidance `defer-rendering-heavy-content`).
	 */
	public function output_resource_hints_and_critical_css() {
		$domains = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['preconnect_domains'] ) ) );
		foreach ( $domains as $domain ) {
			if ( 0 === strpos( $domain, 'http' ) ) {
				echo '<link rel="preconnect" href="' . esc_url( $domain ) . '" crossorigin />' . "\n";
				echo '<link rel="dns-prefetch" href="' . esc_url( $domain ) . '" />' . "\n";
			}
		}

		// Preload Fonts (WP Rocket Preload Fonts — ideal for IRANSansX, Vazirmatn, YekanBakh .woff2).
		if ( ! empty( $this->settings['preload_fonts'] ) ) {
			$font_urls = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['preload_fonts'] ) ) );
			foreach ( $font_urls as $furl ) {
				if ( '' !== $furl ) {
					$full_furl = ( 0 === strpos( $furl, '/' ) && 0 !== strpos( $furl, '//' ) ) ? home_url( $furl ) : $furl;
					echo '<link rel="preload" href="' . esc_url( $full_furl ) . '" as="font" type="font/woff2" crossorigin />' . "\n";
				}
			}
		}

		if ( ! empty( $this->settings['defer_offscreen_rendering'] ) ) {
			echo '<style id="god-rocket-cwv-css">' .
				'/* Modern Web Guidance defer-rendering-heavy-content: pair content-visibility:auto with contain-intrinsic-size on offscreen sections */' .
				'.comments-area, .related.products, .upsells.products, .site-footer, footer.footer, .god-seo-offscreen {' .
				'content-visibility: auto; contain-intrinsic-size: auto 500px;' .
				'}' .
				"</style>\n";
		}

		$post_cpcss = '';
		if ( is_singular() ) {
			$qid = get_queried_object_id();
			if ( $qid ) {
				$post_cpcss = (string) get_post_meta( $qid, '_god_rocket_post_cpcss', true );
			}
		}

		if ( '' !== trim( $post_cpcss ) ) {
			echo '<style id="god-rocket-post-cpcss">' . wp_strip_all_tags( $post_cpcss ) . "</style>\n";
		} elseif ( ! empty( $this->settings['critical_css'] ) ) {
			echo '<style id="god-rocket-critical-css">' . wp_strip_all_tags( $this->settings['critical_css'] ) . "</style>\n";
		}
	}

	/**
	 * Remove WordPress Frontend Bloat (Emojis, oEmbeds, XML-RPC, Query Strings).
	 */
	public function apply_bloat_removals() {
		if ( ! empty( $this->settings['disable_emojis'] ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}

		if ( ! empty( $this->settings['disable_embeds'] ) && ! is_admin() ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		}

		if ( ! empty( $this->settings['disable_xmlrpc'] ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_generator' );
		}

		if ( ! empty( $this->settings['remove_query_strings'] ) && ! is_admin() ) {
			add_filter( 'script_loader_src', array( $this, 'strip_ver_query_arg' ), 15 );
			add_filter( 'style_loader_src', array( $this, 'strip_ver_query_arg' ), 15 );
		}

		// Independent Heartbeat API disabling per area (Backend / Post Editor / Frontend).
		$hb_front = isset( $this->settings['heartbeat_frontend'] ) ? $this->settings['heartbeat_frontend'] : 'reduce';
		$hb_back  = isset( $this->settings['heartbeat_backend'] ) ? $this->settings['heartbeat_backend'] : 'reduce';
		$hb_edit  = isset( $this->settings['heartbeat_editor'] ) ? $this->settings['heartbeat_editor'] : 'default';
		if ( ! empty( $this->settings['heartbeat_disable_frontend'] ) || 'disable' === $hb_front ) {
			add_action( 'wp_enqueue_scripts', function () { wp_deregister_script( 'heartbeat' ); }, 1 );
		}
		if ( is_admin() ) {
			add_action(
				'admin_enqueue_scripts',
				function ( $hook ) use ( $hb_back, $hb_edit ) {
					$is_editor = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
					if ( ( $is_editor && 'disable' === $hb_edit ) || ( ! $is_editor && 'disable' === $hb_back ) ) {
						wp_deregister_script( 'heartbeat' );
					}
				},
				1
			);
		}
	}

	/**
	 * Remove ?ver= query parameter from static CSS/JS URLs. Only when the (default-off) setting is enabled:
	 * stripping versions defeats cache busting after plugin/theme updates.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_ver_query_arg( $src ) {
		if ( empty( $this->settings['remove_query_strings'] ) || ! is_string( $src ) || '' === $src ) {
			return $src;
		}
		if ( false !== strpos( $src, '?ver=' ) || false !== strpos( $src, '&ver=' ) ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	/**
	 * Control WordPress Heartbeat API frequency to reduce server CPU & admin-ajax load.
	 *
	 * @param array $settings Heartbeat settings.
	 * @return array
	 */
	public function filter_heartbeat_frequency( $settings ) {
		global $pagenow;
		$is_editor = is_admin() && in_array( (string) $pagenow, array( 'post.php', 'post-new.php' ), true );
		$mode      = is_admin()
			? ( $is_editor ? ( $this->settings['heartbeat_editor'] ?? 'default' ) : ( $this->settings['heartbeat_backend'] ?? 'reduce' ) )
			: ( $this->settings['heartbeat_frontend'] ?? 'reduce' );
		$freq      = ! empty( $this->settings['heartbeat_Freq'] ) ? max( 15, min( 120, (int) $this->settings['heartbeat_Freq'] ) ) : 60;
		if ( 'reduce' === $mode ) {
			$settings['interval'] = max( 60, $freq );
		} else {
			$settings['interval'] = $freq;
		}
		return $settings;
	}

	/**
	 * Disable Dashicons for logged-out visitors and optimize WooCommerce Cart Fragments when cart is empty.
	 */
	public function optimize_frontend_assets_and_wc_fragments() {
		if ( is_admin() ) {
			return;
		}

		if ( ! empty( $this->settings['disable_dashicons_guests'] ) && ! is_user_logged_in() ) {
			wp_deregister_style( 'dashicons' );
		}

		if ( ! empty( $this->settings['optimize_wc_cart_fragments'] ) && class_exists( 'WooCommerce' ) ) {
			$has_cart_items = ! empty( $_COOKIE['woocommerce_items_in_cart'] ) && '0' !== (string) $_COOKIE['woocommerce_items_in_cart'];
			if ( ! $has_cart_items && function_exists( 'is_cart' ) && ! is_cart() && ! is_checkout() ) {
				wp_dequeue_script( 'wc-cart-fragments' );
			}
		}
	}

	/**
	 * Targeted purge when a post/product changes: its URL, home, post type archive, posts page,
	 * author archive and term archives. Deliberately does not flush the object cache.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post (optional).
	 */
	public function on_content_change_purge( $post_id = 0, $post = null ) {
		$post = ( $post instanceof WP_Post ) ? $post : get_post( $post_id );
		if ( ! $post || wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::purge_post_urls( $post );
	}

	/**
	 * Purge the page a new comment belongs to.
	 *
	 * @param int $comment_id Comment ID.
	 */
	public function on_comment_change_purge( $comment_id ) {
		$comment = get_comment( $comment_id );
		if ( $comment && $comment->comment_post_ID ) {
			self::purge_post_urls( get_post( $comment->comment_post_ID ) );
		}
	}

	/**
	 * Purge a product (or the parent of a variation) and the shop page when stock changes.
	 *
	 * @param object $product WC_Product or WC_Product_Variation.
	 */
	public function on_stock_change_purge( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$id = ( method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ) ? $product->get_parent_id() : $product->get_id();
		self::purge_post_urls( get_post( $id ) );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			self::purge_urls( array( wc_get_page_permalink( 'shop' ) ) );
		}
	}

	/**
	 * Purge a product's pages from a WooCommerce hook that passes a product/variation ID.
	 * Runs once per product per request.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public function on_product_id_change_purge( $product_id ) {
		static $done = array();
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return;
		}
		$post = get_post( $product_id );
		if ( $post instanceof WP_Post && 'product_variation' === $post->post_type && $post->post_parent ) {
			$post = get_post( (int) $post->post_parent );
		}
		if ( ! $post instanceof WP_Post || isset( $done[ $post->ID ] ) ) {
			return;
		}
		$done[ $post->ID ] = true;
		self::purge_post_urls( $post );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			self::purge_urls( array( wc_get_page_permalink( 'shop' ) ) );
		}
	}

	/**
	 * Purge the cache entries related to one post.
	 *
	 * @param WP_Post|null $post Post.
	 * @return int Files deleted.
	 */
	public static function purge_post_urls( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return 0;
		}
		$urls = array( home_url( '/' ), get_permalink( $post ) );

		$archive = get_post_type_archive_link( $post->post_type );
		if ( $archive ) {
			$urls[] = $archive;
		}
		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page ) {
			$urls[] = get_permalink( $posts_page );
		}
		$urls[] = get_author_posts_url( (int) $post->post_author );

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$urls[] = $link;
				}
			}
		}

		$settings = self::get_settings();
		if ( ! empty( $settings['always_purge_urls'] ) ) {
			foreach ( preg_split( '/[\r\n]+/', (string) $settings['always_purge_urls'] ) as $extra_u ) {
				$extra_u = trim( $extra_u );
				if ( '' !== $extra_u ) {
					$urls[] = ( 0 === strpos( $extra_u, '/' ) ) ? home_url( $extra_u ) : $extra_u;
				}
			}
		}

		/**
		 * URLs whose cached copies are removed when this post changes.
		 *
		 * @param string[] $urls URLs.
		 * @param WP_Post  $post Post.
		 */
		$urls = apply_filters( 'god_seo_rocket_purge_urls', $urls, $post );
		return self::purge_urls( (array) $urls );
	}

	/**
	 * Delete the cached copies (all devices, variants and users) of specific URLs.
	 *
	 * @param string[] $urls Absolute URLs.
	 * @return int Files deleted.
	 */
	public static function purge_urls( array $urls ) {
		$dir       = self::cache_base_dir();
		$deleted   = 0;
		$purged_ls = array();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		foreach ( array_unique( array_filter( $urls ) ) as $url ) {
			$purged_ls[] = $url;
			$p           = wp_parse_url( (string) $url );
			if ( empty( $p['host'] ) ) {
				continue;
			}
			// Same key as the writer (get_cache_file_path): host without port.
			$host     = self::normalize_host( $p['host'] );
			$path     = self::normalize_path( isset( $p['path'] ) ? $p['path'] : '/' );
			$deleted += self::delete_path_files( $host, $path );
			$deleted += self::purge_paginated( $host, $path );
		}
		if ( ! empty( $purged_ls ) && class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			God_Seo_Rocket_Optimizer::purge_upstream_caches( self::get_settings(), $purged_ls );
		}
		return $deleted;
	}

	/**
	 * Split a paginated path (/x/page/2/, /x/comment-page-3/) into its base path.
	 *
	 * @param string $path Normalized path.
	 * @return string|null Base path with trailing slash, or null when not paginated.
	 */
	private static function pagination_base( $path ) {
		if ( preg_match( '#^(.*?)/(?:page/\d+|comment-page-\d+)/?$#', (string) $path, $m ) ) {
			return trailingslashit( '' === $m[1] ? '/' : $m[1] );
		}
		return null;
	}

	/**
	 * Index file listing the cached paginated paths of one base path. Cache file names are hashes,
	 * so purge cannot glob /page/N/ by prefix; this small per-base index makes it exact and cheap
	 * (no page-count guessing, so shrinking/growing archives are both handled).
	 *
	 * @param string $host Normalized host.
	 * @param string $base Base path with trailing slash.
	 * @return string
	 */
	private static function pages_index_file( $host, $base ) {
		return self::cache_base_dir() . self::url_hash( $host, $base ) . '.pages';
	}

	/**
	 * Remember that a paginated path was cached, so purging its base path purges it too.
	 *
	 * @param string $host Normalized host.
	 * @param string $path Normalized request path.
	 */
	private static function register_paginated_path( $host, $path ) {
		$base = self::pagination_base( $path );
		if ( null === $base ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions
		$fh = @fopen( self::pages_index_file( $host, $base ), 'c+' );
		if ( ! $fh ) {
			return;
		}
		if ( flock( $fh, LOCK_EX ) ) {
			$lines = array_filter( array_map( 'trim', explode( "\n", (string) stream_get_contents( $fh ) ) ) );
			if ( ! in_array( $path, $lines, true ) ) {
				$lines[] = $path;
				$lines   = array_slice( $lines, -500 ); // Hard cap keeps the index small.
				ftruncate( $fh, 0 );
				rewind( $fh );
				fwrite( $fh, implode( "\n", $lines ) . "\n" );
			}
			flock( $fh, LOCK_UN );
		}
		fclose( $fh );
		// phpcs:enable
	}

	/**
	 * Delete all cached copies (guest, user, device/variant) of one path.
	 *
	 * @param string $host Normalized host.
	 * @param string $path Normalized path.
	 * @return int Files deleted.
	 */
	private static function delete_path_files( $host, $path ) {
		$dir     = self::cache_base_dir();
		$deleted = 0;
		foreach ( array_unique( array( $path, trailingslashit( $path ), untrailingslashit( $path ) ?: '/' ) ) as $variant ) {
			$hash  = self::url_hash( $host, $variant );
			$files = array_merge(
				(array) glob( $dir . $hash . '-*.html' ),
				(array) glob( $dir . 'users/*/' . $hash . '-*.html' )
			);
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					wp_delete_file( $file );
					if ( ! file_exists( $file ) ) {
						$deleted++;
					}
				}
			}
		}
		return $deleted;
	}

	/**
	 * Purge every indexed paginated page under a base path, then drop the index.
	 *
	 * @param string $host Normalized host.
	 * @param string $path Normalized base path.
	 * @return int Files deleted.
	 */
	private static function purge_paginated( $host, $path ) {
		$file = self::pages_index_file( $host, trailingslashit( $path ) );
		if ( ! is_file( $file ) ) {
			return 0;
		}
		$deleted = 0;
		// phpcs:disable WordPress.WP.AlternativeFunctions
		$fh = @fopen( $file, 'c+' );
		if ( ! $fh ) {
			return 0;
		}
		if ( flock( $fh, LOCK_EX ) ) {
			foreach ( array_filter( array_map( 'trim', explode( "\n", (string) stream_get_contents( $fh ) ) ) ) as $p ) {
				$deleted += self::delete_path_files( $host, self::normalize_path( $p ) );
			}
			ftruncate( $fh, 0 );
			flock( $fh, LOCK_UN );
		}
		fclose( $fh );
		wp_delete_file( $file );
		// phpcs:enable
		return $deleted;
	}

	/**
	 * All cached HTML files (guest and per-user).
	 *
	 * @return string[]
	 */
	private static function cache_files() {
		$dir = self::cache_base_dir();
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		return array_merge( (array) glob( $dir . '*.html' ), (array) glob( $dir . 'users/*/*.html' ) );
	}

	/**
	 * Static full purge: no hooks are registered, safe to call from any module. Does not touch the
	 * object cache.
	 *
	 * @return array Summary.
	 */
	public static function purge_all() {
		$deleted = 0;
		foreach ( (array) glob( self::cache_base_dir() . '*.pages' ) as $idx ) {
			wp_delete_file( $idx );
		}
		foreach ( self::cache_files() as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
				if ( ! file_exists( $file ) ) {
					$deleted++;
				}
			}
		}

		if ( class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			God_Seo_Rocket_Optimizer::purge_min_dir();
			God_Seo_Rocket_Optimizer::purge_upstream_caches( self::get_settings(), array() );
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		return array(
			'success' => true,
			'deleted' => $deleted,
			'message' => sprintf( 'کش صفحات با موفقیت پاکسازی شد (%d فایل کش HTML بازنشانی گردید).', $deleted ),
		);
	}

	/**
	 * Purge all cached HTML files in wp-content/cache/god-seo-rocket/ AND external WP Rocket if present.
	 *
	 * @return array Summary.
	 */
	public function purge_all_cache() {
		return self::purge_all();
	}

	/**
	 * Preload (warm up) the Full-Page Cache by visiting key URLs from the site.
	 *
	 * @return array Summary of preloaded URLs.
	 */
	public function preload_sitemap_cache() {
		$urls   = array( home_url( '/' ) );
		$recent = get_posts(
			array(
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 15,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		foreach ( $recent as $p ) {
			$urls[] = get_permalink( $p );
		}

		$urls      = array_unique( array_filter( $urls ) );
		$preloaded = 0;

		foreach ( $urls as $u ) {
			wp_remote_get(
				$u,
				array(
					'timeout'   => 4,
					'blocking'  => false,
					'sslverify' => class_exists( 'God_Seo_Http_Policy' ) ? God_Seo_Http_Policy::ssl_verify( $u ) : true,
					'headers'   => array(
						'User-Agent' => 'GOD-SEO-Rocket-Preloader/2.0',
					),
				)
			);
			$preloaded++;
		}

		if ( function_exists( 'run_rocket_sitemap_preload' ) ) {
			run_rocket_sitemap_preload();
		}

		return array(
			'success'   => true,
			'preloaded' => $preloaded,
			'message'   => sprintf( 'پیش‌بارگذاری (Preload) خودکار کش برای %d صفحه کلیدی سایت آغاز شد.', $preloaded ),
		);
	}

	/**
	 * Delete rows selected by an ID query through a WordPress deletion API.
	 *
	 * @param string   $label    Category label for error messages.
	 * @param string   $query    Prepared SELECT returning IDs.
	 * @param callable $deleter  Receives the ID, returns truthy on success.
	 * @param array    $errors   Error accumulator.
	 * @return int Deleted count.
	 */
	private static function delete_selected( $label, $query, $deleter, array &$errors ) {
		global $wpdb;
		$ids = $wpdb->get_col( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( '' !== $wpdb->last_error ) {
			$errors[] = $label . ': ' . $wpdb->last_error;
			return 0;
		}
		$ok     = 0;
		$failed = 0;
		foreach ( (array) $ids as $id ) {
			$res = call_user_func( $deleter, (int) $id );
			if ( $res && ! is_wp_error( $res ) ) {
				$ok++;
			} else {
				$failed++;
			}
		}
		if ( $failed ) {
			$errors[] = sprintf( '%s: %d مورد حذف نشد.', $label, $failed );
		}
		return $ok;
	}

	/**
	 * Run 1-Click Database Cleaner & MySQL Table Optimizer (WP Rocket Database Tab + Rank Math DB Tools).
	 * Only items older than the retention window (filter 'god_seo_rocket_cleanup_retention_days', default 30)
	 * are removed, through WordPress deletion APIs, in bounded batches
	 * (filter 'god_seo_rocket_cleanup_batch_size', default 200 per category per run).
	 *
	 * @return array Per-category counts, 'errors' list and overall 'success'.
	 */
	public static function optimize_database() {
		global $wpdb;

		$days   = max( 0, (int) apply_filters( 'god_seo_rocket_cleanup_retention_days', 30 ) );
		$limit  = max( 10, (int) apply_filters( 'god_seo_rocket_cleanup_batch_size', 200 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$errors = array();

		// 1. Old post revisions.
		$revisions = self::delete_selected(
			'رونوشت‌ها',
			$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_modified_gmt < %s ORDER BY ID ASC LIMIT %d", $cutoff, $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'wp_delete_post_revision',
			$errors
		);

		// 2. Old auto-drafts.
		$autodrafts = self::delete_selected(
			'پیش‌نویس‌های خودکار',
			$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified_gmt < %s ORDER BY ID ASC LIMIT %d", $cutoff, $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			function( $id ) {
				return wp_delete_post( $id, true );
			},
			$errors
		);

		// 3. Posts that have been in the trash longer than the retention window.
		$trashed = self::delete_selected(
			'زباله‌دان',
			$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_type <> 'revision' AND post_modified_gmt < %s ORDER BY ID ASC LIMIT %d", $cutoff, $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			function( $id ) {
				return wp_delete_post( $id, true );
			},
			$errors
		);

		// 4. Old spam & trashed comments.
		$comments = self::delete_selected(
			'دیدگاه‌های اسپم/زباله',
			$wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved IN ('spam', 'trash') AND comment_date_gmt < %s ORDER BY comment_ID ASC LIMIT %d", $cutoff, $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			function( $id ) {
				return wp_delete_comment( $id, true );
			},
			$errors
		);

		// 5. Orphan postmeta (rows pointing at posts that no longer exist), bounded.
		$orphan_meta = 0;
		$meta_ids    = $wpdb->get_col( $wpdb->prepare( "SELECT pm.meta_id FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== $wpdb->last_error ) {
			$errors[] = 'متای یتیم: ' . $wpdb->last_error;
		} elseif ( $meta_ids ) {
			$in  = implode( ',', array_map( 'intval', $meta_ids ) );
			$res = $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( false === $res ) {
				$errors[] = 'متای یتیم: ' . $wpdb->last_error;
			} else {
				$orphan_meta = (int) $res;
			}
		}

		// 6. Expired transients.
		$transients = 0;
		$res        = $wpdb->query(
			$wpdb->prepare(
				"DELETE a, b FROM {$wpdb->options} a, {$wpdb->options} b
				 WHERE a.option_name LIKE %s
				   AND a.option_name NOT LIKE %s
				   AND b.option_name = CONCAT( '_transient_timeout_', SUBSTRING( a.option_name, 12 ) )
				   AND b.option_value < %d",
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);
		if ( false === $res ) {
			$errors[] = 'ترنزینت‌ها: ' . $wpdb->last_error;
		} else {
			$transients = (int) $res;
		}

		// 7. Optimize GOD SEO custom tables (existing ones only).
		$tables = array(
			$wpdb->prefix . 'god_seo_404_logs',
			$wpdb->prefix . 'god_seo_redirections',
			$wpdb->prefix . 'god_seo_links',
			$wpdb->prefix . 'god_seo_auto_links',
			$wpdb->prefix . 'god_seo_ai_visibility',
			$wpdb->prefix . 'god_seo_analytics',
		);
		foreach ( $tables as $t ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( false === $wpdb->query( "OPTIMIZE TABLE {$t}" ) ) {
				$errors[] = 'OPTIMIZE ' . $t . ': ' . $wpdb->last_error;
			}
		}

		$total = $revisions + $autodrafts + $trashed + $comments + $orphan_meta + $transients;

		$message = sprintf(
			'بهینه‌سازی دیتابیس انجام شد (فقط موارد قدیمی‌تر از %d روز): مجموعاً %d رکورد (%d رونوشت، %d پیش‌نویس خودکار، %d زباله‌دان، %d دیدگاه اسپم، %d متای یتیم و %d ترنزینت منقضی) پاکسازی شد.',
			$days,
			$total,
			$revisions,
			$autodrafts,
			$trashed,
			$comments,
			$orphan_meta,
			$transients
		);
		if ( $errors ) {
			$message .= ' خطاها: ' . implode( ' | ', $errors );
		}

		return array(
			'success'     => empty( $errors ),
			'total'       => $total,
			'revisions'   => $revisions,
			'autodrafts'  => $autodrafts,
			'trashed'     => $trashed,
			'comments'    => $comments,
			'orphan_meta' => $orphan_meta,
			'transients'  => $transients,
			'errors'      => $errors,
			'message'     => $message,
		);
	}

	/**
	 * Get live cache statistics (cached file count and size).
	 *
	 * @return array
	 */
	public static function get_cache_stats() {
		$files = self::cache_files();
		$count = count( $files );
		$bytes = 0;
		foreach ( $files as $f ) {
			$bytes += (int) @filesize( $f );
		}

		return array(
			'count'   => $count,
			'files'   => $count,
			'size'    => size_format( $bytes, 1 ),
			'size_kb' => round( $bytes / 1024, 1 ),
		);
	}
}
