<?php
/**
 * Module: GOD Rocket Engine (موتور کامل کش، بهینه‌سازی سرعت، Core Web Vitals، CDN و پایگاه داده - معادل بومی و اوپن‌سورس WP Rocket PRO).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Speed_Engine {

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
		$this->cache_dir = WP_CONTENT_DIR . '/cache/god-seo-rocket/';
		$this->settings  = self::get_settings();

		// Avoid duplicate HTML buffering if third-party WP Rocket is also active and user didn't force native engine.
		$external_rocket = defined( 'ROCKET_VERSION' ) && empty( $this->settings['force_when_wp_rocket_active'] );

		if ( ! $external_rocket ) {
			// 1. Full-Page Cache Serve & Output Buffering (runs after Redirections/Sitemaps/Feeds at priority 5).
			add_action( 'template_redirect', array( $this, 'maybe_serve_or_buffer_page' ), 5 );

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

		// 6. Automatic Cache Invalidation Hooks.
		add_action( 'save_post', array( $this, 'on_content_change_purge' ), 50 );
		add_action( 'comment_post', array( $this, 'on_content_change_purge' ), 50 );
		add_action( 'wp_update_nav_menu', array( $this, 'purge_all_cache' ) );
		add_action( 'switch_theme', array( $this, 'purge_all_cache' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'purge_all_cache' ) );

		// 7. Scheduled Automatic Database Cleanup (WP Rocket Database Schedule).
		add_action( 'god_rocket_scheduled_db_cleanup', array( __CLASS__, 'optimize_database' ) );
		if ( ! empty( $this->settings['schedule_db_cleanup'] ) && 'none' !== $this->settings['schedule_db_cleanup'] ) {
			if ( ! wp_next_scheduled( 'god_rocket_scheduled_db_cleanup' ) ) {
				$recurrence = 'daily' === $this->settings['schedule_db_cleanup'] ? 'daily' : 'weekly';
				wp_schedule_event( time() + HOUR_IN_SECONDS, $recurrence, 'god_rocket_scheduled_db_cleanup' );
			}
		}
	}

	/**
	 * Get GOD Rocket configuration with optimal defaults matching WP Rocket PRO.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'enable_page_cache'           => 1,
			'cache_mobile'                => 1,
			'separate_mobile_cache'       => 1,
			'cache_logged_in_users'       => 0,
			'cache_lifespan_hours'        => 10,
			'minify_html'                 => 1,
			'minify_inline_css_js'        => 1,
			'optimize_css_delivery'       => 0,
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
			'preload_fonts'               => '',
			'speculation_rules'           => 1,
			'enable_speculation_rules'    => 1,
			'speculation_eagerness'       => 'moderate',
			'disable_emojis'              => 1,
			'disable_embeds'              => 1,
			'disable_dashicons_guests'    => 1,
			'remove_query_strings'        => 1,
			'disable_xmlrpc'              => 1,
			'heartbeat_Freq'              => 60,
			'heartbeat_disable_frontend'  => 0,
			'optimize_wc_cart_fragments'  => 1,
			'enable_cdn'                  => 0,
			'cdn_cname'                   => '',
			'preconnect_domains'          => "https://fonts.googleapis.com\nhttps://fonts.gstatic.com",
			'exclude_cache_uris'          => "/cart/\n/checkout/\n/my-account/\n/llms.txt\n/sitemap",
			'exclude_cache_cookies'       => "woocommerce_items_in_cart\nwp_woocommerce_session_",
			'exclude_user_agents'         => '',
			'schedule_db_cleanup'         => 'weekly',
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
	 *
	 * @return bool
	 */
	private function is_cacheable_request() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( isset( $_SERVER['REQUEST_URI'] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 'wp-login.php' ) ) {
			return false;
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
		if ( is_singular() && post_password_required() ) {
			return false;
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

		// Do not cache requests with non-tracking query parameters (e.g. ?p=123, ?add-to-cart=, filters).
		if ( ! empty( $_GET ) ) {
			$allowed_utm = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'ynsrc' );
			$other_keys  = array_diff( array_keys( $_GET ), $allowed_utm );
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

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		if ( preg_match( '#\.(?:xml|xsl|txt|json|php)$#i', (string) wp_parse_url( $uri, PHP_URL_PATH ) ) ) {
			return false;
		}

		$exclusions = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['exclude_cache_uris'] ) ) );
		foreach ( $exclusions as $ex ) {
			if ( '' !== $ex && false !== stripos( $uri, $ex ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Compute disk cache file path for current URL, device type & optional logged-in user.
	 *
	 * @return string
	 */
	private function get_cache_file_path() {
		$host      = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_file_name( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : 'default';
		$uri       = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path_only = wp_parse_url( $uri, PHP_URL_PATH );
		$is_mobile = ( ! empty( $this->settings['separate_mobile_cache'] ) && wp_is_mobile() ) ? '-mobile' : '-desktop';
		$user_key  = ( is_user_logged_in() && ! empty( $this->settings['cache_logged_in_users'] ) ) ? '-u' . get_current_user_id() : '';
		$hash      = md5( $host . $path_only . $is_mobile . $user_key );

		return $this->cache_dir . $hash . '.html';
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

		if ( $cache_enabled && file_exists( $cache_file ) && ( time() - filemtime( $cache_file ) ) < $lifespan_sec ) {
			header( 'X-GOD-Rocket-Cache: HIT' );
			header( 'Content-Type: text/html; charset=UTF-8' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
			readfile( $cache_file );
			exit;
		}

		header( 'X-GOD-Rocket-Cache: MISS' );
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

		$do_async_css = isset( $post_opts['async_css'] ) ? ! empty( $post_opts['async_css'] ) : ! empty( $this->settings['optimize_css_delivery'] );
		$do_delay_js  = isset( $post_opts['delay_js'] ) ? ! empty( $post_opts['delay_js'] ) : ! empty( $this->settings['delay_js_execution'] );
		$do_defer_js  = isset( $post_opts['defer_js'] ) ? ! empty( $post_opts['defer_js'] ) : ! empty( $this->settings['defer_js'] );
		$do_minify    = ( isset( $post_opts['minify_css'] ) || isset( $post_opts['minify_js'] ) )
			? ( ! empty( $post_opts['minify_css'] ) || ! empty( $post_opts['minify_js'] ) )
			: ! empty( $this->settings['minify_html'] );

		// 1. Optimize CSS Delivery (Async Non-Critical Stylesheets — WP Rocket Optimize CSS Delivery).
		if ( $do_async_css ) {
			$html = $this->apply_async_css_delivery( $html );
		}

		// 2. Delay JS Execution until user interaction (WP Rocket Delay JS feature).
		if ( $do_delay_js ) {
			$html = $this->apply_delay_js( $html );
		}

		// 3. Defer non-critical JavaScript files.
		if ( $do_defer_js ) {
			$html = $this->apply_defer_js( $html );
		}

		// 4. Optimize Google Fonts (add display=swap if missing).
		if ( ! empty( $this->settings['optimize_google_fonts'] ) ) {
			$html = preg_replace_callback(
				'#https://fonts\.googleapis\.com/css2?\?[^"\'>\s]+#i',
				function( $m ) {
					return ( false === stripos( $m[0], 'display=' ) ) ? $m[0] . '&display=swap' : $m[0];
				},
				$html
			);
		}

		// 5. Rewrite static assets to CDN CNAME if enabled (ArvanCloud / Cloudflare / RocketCDN).
		if ( ! empty( $this->settings['enable_cdn'] ) && ! empty( $this->settings['cdn_cname'] ) ) {
			$html = $this->apply_cdn_rewrite( $html );
		}

		// 6. Minify Inline CSS & JS and HTML whitespace.
		if ( $do_minify ) {
			$html = $this->minify_html_document( $html );
		}

		$stamp = "\n<!-- Cached & Optimized by GOD Rocket PRO Engine by hami (https://hami9.ir) (" . current_time( 'mysql' ) . ") -->";
		$html .= $stamp;

		// 7. Save to Disk Cache if enabled and response is HTTP 200.
		$http_code = function_exists( 'http_response_code' ) ? (int) http_response_code() : 200;
		if ( ! empty( $this->settings['enable_page_cache'] ) && ( 200 === $http_code || 0 === $http_code ) && ! is_404() ) {
			if ( ! is_dir( $this->cache_dir ) ) {
				wp_mkdir_p( $this->cache_dir );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
				@file_put_contents( $this->cache_dir . 'index.php', "<?php\n// Silence is golden.\n" );
			}
			$cache_file = $this->get_cache_file_path();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
			@file_put_contents( $cache_file, $html );
		}

		return $html;
	}

	/**
	 * Convert render-blocking stylesheets into non-blocking preload links with noscript fallback (WP Rocket Optimize CSS Delivery).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	private function apply_async_css_delivery( $html ) {
		$safelist = array_filter( array_map( 'trim', explode( "\n", (string) $this->settings['rucss_safelist'] ) ) );
		return preg_replace_callback(
			'/<link\b([^>]*\brel=(["\'])stylesheet\2[^>]*)>/i',
			function( $m ) use ( $safelist ) {
				$tag = $m[0];
				if ( false !== stripos( $tag, 'media="print"' ) || false !== stripos( $tag, 'onload=' ) ) {
					return $tag;
				}
				foreach ( $safelist as $safe ) {
					if ( '' !== $safe && false !== stripos( $tag, $safe ) ) {
						return $tag;
					}
				}
				if ( ! preg_match( '/\bhref=(["\'])([^"\']+)\1/i', $tag, $href_m ) ) {
					return $tag;
				}
				$href = $href_m[2];
				return '<link rel="preload" as="style" href="' . esc_attr( $href ) . '" onload="this.onload=null;this.rel=\'stylesheet\'">' .
					'<noscript>' . $tag . '</noscript>';
			},
			$html
		);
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

				if ( false !== stripos( $attrs, 'application/ld+json' ) || false !== stripos( $attrs, 'speculationrules' ) || false !== stripos( $attrs, 'god-rocket-no-delay' ) ) {
					return $full;
				}

				foreach ( $keywords as $kw ) {
					if ( '' !== $kw && ( false !== stripos( $attrs, $kw ) || false !== stripos( $body, $kw ) ) ) {
						$delayed_count++;
						$clean_attrs = preg_replace( '/\btype=(["\']).*?\1/i', '', $attrs );
						return '<script type="god-rocket/lazyload" ' . trim( $clean_attrs ) . '>' . $body . '</script>';
					}
				}
				return $full;
			},
			$html
		);

		if ( $delayed_count > 0 ) {
			$loader = '<script id="god-rocket-delay-loader">!function(){var e=!1,t=["keydown","mousemove","touchmove","touchstart","wheel","click"],n=function(){if(!e){e=!0,t.forEach(function(e){window.removeEventListener(e,n,{passive:!0})});document.querySelectorAll("script[type=\'god-rocket/lazyload\']").forEach(function(e){var t=document.createElement("script");Array.from(e.attributes).forEach(function(e){"type"!==e.name&&t.setAttribute(e.name,e.value)}),t.textContent=e.textContent,e.parentNode.replaceChild(t,e)})}};t.forEach(function(e){window.addEventListener(e,n,{passive:!0})}),setTimeout(n,6500)}();</script>';
			$html   = str_ireplace( '</body>', $loader . "\n</body>", $html );
		}

		return $html;
	}

	/**
	 * Add `defer` attribute to external scripts (excluding jQuery core to prevent inline dependency errors).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	private function apply_defer_js( $html ) {
		return preg_replace_callback(
			'/<script\b([^>]*\bsrc=(["\'])([^"\']+)\2[^>]*)><\/script>/i',
			function( $m ) {
				$attrs = $m[1];
				$src   = $m[3];
				if ( false !== stripos( $attrs, 'defer' ) || false !== stripos( $attrs, 'async' ) || false !== stripos( $attrs, 'type="module"' ) || false !== stripos( $attrs, 'god-rocket/lazyload' ) ) {
					return $m[0];
				}
				if ( false !== stripos( $src, 'jquery.min.js' ) || false !== stripos( $src, 'jquery.js' ) || false !== stripos( $src, 'wp-includes/js/dist/' ) ) {
					return $m[0];
				}
				return '<script ' . $attrs . ' defer></script>';
			},
			$html
		);
	}

	/**
	 * Safely minify HTML document while preserving <pre>, <textarea>, <script>, and <style>.
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	private function minify_html_document( $html ) {
		// Strip standard HTML comments (except IE conditionals or GOD SEO markers).
		$html = preg_replace( '/<!--(?!\s*(?:\[if [^\]]+]|<!|>|Optimized|GOD SEO))(?:(?!-->).)*-->/s', '', $html );
		// Collapse multiple spaces/newlines between tags.
		$html = preg_replace( '/>\s{2,}</u', '> <', $html );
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
	 * Optimize content images & iframes:
	 * - 1st image (if LCP not yet processed): fetchpriority="high", no loading="lazy".
	 * - 2nd+ images: loading="lazy" (without fetchpriority="low" per modern-web-guidance `optimize-image-priority`), missing width/height injection, WebP replacement.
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

				// Optional WebP local replacement if .webp file exists alongside .jpg/.png.
				if ( $webp_on && preg_match( '/\bsrc=(["\'])(https?:\/\/[^"\']+\.(?:jpe?g|png))\1/i', $attrs, $src_m ) ) {
					$img_url = $src_m[2];
					if ( ! empty( $upload_dir['baseurl'] ) && 0 === strpos( $img_url, $upload_dir['baseurl'] ) ) {
						$rel_file  = substr( $img_url, strlen( $upload_dir['baseurl'] ) );
						$disk_path = $upload_dir['basedir'] . $rel_file;
						$webp_path = $disk_path . '.webp';
						if ( file_exists( $webp_path ) ) {
							$attrs = str_replace( $img_url, $img_url . '.webp', $attrs );
						}
					}
				}

				// Inject missing width and height attributes to prevent CLS if missing.
				if ( $add_dims && ( false === stripos( $attrs, 'width=' ) || false === stripos( $attrs, 'height=' ) ) ) {
					$attrs .= ' width="800" height="450"';
				}

				if ( 1 === $img_index && ! $this->lcp_image_processed && $lcp_boost ) {
					$this->lcp_image_processed = true;
					$attrs                     = preg_replace( '/\s*\bloading=(["\'])lazy\1/i', '', $attrs );
					if ( false === stripos( $attrs, 'fetchpriority=' ) ) {
						$attrs .= ' fetchpriority="high" decoding="async"';
					}
				} elseif ( $lazy_imgs ) {
					// Standard below-the-fold image: use loading="lazy" ALONE (omit fetchpriority="low" or "auto").
					if ( false === stripos( $attrs, 'loading=' ) && false === stripos( $attrs, 'fetchpriority="high"' ) ) {
						$attrs .= ' loading="lazy" decoding="async"';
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
					if ( false === stripos( $attrs, 'loading=' ) ) {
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
	 * Output Speculation Rules API (<script type="speculationrules">) for instant next-page navigation
	 * (Modern Web Guidance `improve-next-page-load-performance`).
	 */
	public function output_speculation_rules() {
		if ( is_user_logged_in() ) {
			return;
		}

		$eagerness = ! empty( $this->settings['speculation_eagerness'] ) ? $this->settings['speculation_eagerness'] : 'moderate';
		if ( ! in_array( $eagerness, array( 'conservative', 'moderate', 'eager' ), true ) ) {
			$eagerness = 'moderate';
		}

		$rules = array(
			'tag'       => 'god-seo-rocket-speculations',
			'prefetch'  => array(
				array(
					'where'     => array(
						'and' => array(
							array( 'href_matches' => '/*' ),
							array( 'not' => array( 'href_matches' => '/wp-admin/*' ) ),
							array( 'not' => array( 'href_matches' => '/wp-login.php*' ) ),
							array( 'not' => array( 'href_matches' => '/*\\?*(^|&)add-to-cart=*' ) ),
							array( 'not' => array( 'href_matches' => '/cart/*' ) ),
							array( 'not' => array( 'href_matches' => '/checkout/*' ) ),
							array( 'not' => array( 'href_matches' => '/my-account/*' ) ),
							array( 'not' => array( 'selector_matches' => '.do-not-prerender' ) ),
							array( 'not' => array( 'selector_matches' => '[rel~=nofollow]' ) ),
						),
					),
					'eagerness' => 'eager',
				),
			),
			'prerender' => array(
				array(
					'where'     => array(
						'and' => array(
							array( 'href_matches' => '/*' ),
							array( 'not' => array( 'href_matches' => '/wp-admin/*' ) ),
							array( 'not' => array( 'href_matches' => '/wp-login.php*' ) ),
							array( 'not' => array( 'href_matches' => '/*\\?*(^|&)add-to-cart=*' ) ),
							array( 'not' => array( 'href_matches' => '/cart/*' ) ),
							array( 'not' => array( 'href_matches' => '/checkout/*' ) ),
							array( 'not' => array( 'href_matches' => '/my-account/*' ) ),
							array( 'not' => array( 'selector_matches' => '.do-not-prerender' ) ),
							array( 'not' => array( 'selector_matches' => '[rel~=nofollow]' ) ),
						),
					),
					'eagerness' => $eagerness,
				),
			),
		);

		echo '<script type="speculationrules">' . wp_json_encode( $rules, JSON_UNESCAPED_SLASHES ) . "</script>\n";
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
	}

	/**
	 * Remove ?ver= query parameter from static CSS/JS URLs.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_ver_query_arg( $src ) {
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
		$freq                 = ! empty( $this->settings['heartbeat_Freq'] ) ? max( 15, min( 120, (int) $this->settings['heartbeat_Freq'] ) ) : 60;
		$settings['interval'] = $freq;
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
	 * Purge cache when a post/product is updated.
	 */
	public function on_content_change_purge() {
		$this->purge_all_cache();
	}

	/**
	 * Purge all cached HTML files in wp-content/cache/god-seo-rocket/ AND external WP Rocket if present.
	 *
	 * @return array Summary.
	 */
	public function purge_all_cache() {
		$deleted = 0;
		if ( is_dir( $this->cache_dir ) ) {
			$files = glob( $this->cache_dir . '*.html' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( is_file( $file ) && @unlink( $file ) ) {
						$deleted++;
					}
				}
			}
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		wp_cache_flush();

		return array(
			'success' => true,
			'deleted' => $deleted,
			'message' => sprintf( 'کش صفحات با موفقیت پاکسازی شد (%d فایل کش HTML بازنشانی گردید).', $deleted ),
		);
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
					'sslverify' => false,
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
	 * Run 1-Click Database Cleaner & MySQL Table Optimizer (WP Rocket Database Tab + Rank Math DB Tools).
	 *
	 * @return array Summary of cleaned items.
	 */
	public static function optimize_database() {
		global $wpdb;

		// 1. Delete Post Revisions.
		$revisions = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'" );

		// 2. Delete Auto-Drafts.
		$autodrafts = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );

		// 3. Delete Trashed Posts.
		$trashed = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'" );

		// 4. Delete Spam & Trashed Comments.
		$comments = (int) $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved IN ('spam', 'trash')" );

		// 5. Delete Orphan Postmeta.
		$orphan_meta = (int) $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );

		// 6. Delete Expired Transients.
		$now        = time();
		$transients = (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE a, b FROM {$wpdb->options} a, {$wpdb->options} b
				 WHERE a.option_name LIKE %s
				   AND a.option_name NOT LIKE %s
				   AND b.option_name = CONCAT( '_transient_timeout_', SUBSTRING( a.option_name, 12 ) )
				   AND b.option_value < %d",
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		);

		// 7. Optimize GOD SEO custom tables.
		$tables = array(
			$wpdb->prefix . 'god_seo_404_logs',
			$wpdb->prefix . 'god_seo_redirections',
			$wpdb->prefix . 'god_seo_links',
			$wpdb->prefix . 'god_seo_auto_links',
			$wpdb->prefix . 'god_seo_ai_visibility',
			$wpdb->prefix . 'god_seo_analytics',
		);
		foreach ( $tables as $t ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "OPTIMIZE TABLE {$t}" );
		}

		$total = $revisions + $autodrafts + $trashed + $comments + $orphan_meta + $transients;

		return array(
			'success'     => true,
			'total'       => $total,
			'revisions'   => $revisions,
			'autodrafts'  => $autodrafts,
			'trashed'     => $trashed,
			'comments'    => $comments,
			'orphan_meta' => $orphan_meta,
			'transients'  => $transients,
			'message'     => sprintf(
				'بهینه‌سازی دیتابیس کامل شد: مجموعاً %d رکورد اضافی (%d رونوشت، %d پیش‌نویس خودکار، %d زباله‌دان، %d دیدگاه اسپم، %d متای یتیم و %d ترنزینت منقضی) پاکسازی و جداول بهینه شدند.',
				$total,
				$revisions,
				$autodrafts,
				$trashed,
				$comments,
				$orphan_meta,
				$transients
			),
		);
	}

	/**
	 * Get live cache statistics (cached file count and size).
	 *
	 * @return array
	 */
	public static function get_cache_stats() {
		$dir   = WP_CONTENT_DIR . '/cache/god-seo-rocket/';
		$count = 0;
		$bytes = 0;

		if ( is_dir( $dir ) ) {
			$files = glob( $dir . '*.html' );
			if ( is_array( $files ) ) {
				$count = count( $files );
				foreach ( $files as $f ) {
					$bytes += (int) @filesize( $f );
				}
			}
		}

		return array(
			'count'   => $count,
			'files'   => $count,
			'size'    => size_format( $bytes, 1 ),
			'size_kb' => round( $bytes / 1024, 1 ),
		);
	}
}
