<?php
/**
 * GOD Coder PRO (WPCode+ Flagship Parity):
 * Universal & Text snippets, Auto-Insert Paragraph # / CSS Selector / WooCommerce hooks,
 * Revisions, Test Mode, Virtual Files (ads.txt, app-ads.txt, service-worker.js),
 * Conversion Pixels (Meta Pixel + CAPI, GA4, TikTok) & 3rd-party Importer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Coder_Pro {

	const REVISIONS_OPT     = 'god_seo_snippet_revisions';
	const VIRTUAL_FILES_OPT = 'god_seo_virtual_files';
	const PIXELS_OPT        = 'god_seo_conversion_pixels';

	/**
	 * Boot Virtual Files & Conversion Pixels runtime hooks.
	 */
	public static function boot_runtime() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_virtual_file' ), 0 );
		self::boot_conversion_pixels();
	}

	/**
	 * WooCommerce & paragraph / CSS selector hook locations added beyond core locations.
	 *
	 * @return array<string,string>
	 */
	public static function extra_locations() {
		return array(
			'before_paragraph'         => 'قبل از پاراگراف شماره N نوشته',
			'after_paragraph'          => 'بعد از پاراگراف شماره N نوشته',
			'before_selector'          => 'قبل از سلکتور CSS دلخواه',
			'after_selector'           => 'بعد از سلکتور CSS دلخواه',
			'wc_before_cart'           => 'ووکامرس — بالای سبد خرید',
			'wc_after_cart'            => 'ووکامرس — پایین سبد خرید',
			'wc_before_checkout'       => 'ووکامرس — بالای صفحه تسویه‌حساب',
			'wc_before_single_product' => 'ووکامرس — بالای صفحه محصول',
			'wc_after_add_to_cart'     => 'ووکامرس — بعد از دکمه افزودن به سبد',
			'wc_thankyou'              => 'ووکامرس — صفحه تشکر / تکمیل سفارش',
		);
	}

	/**
	 * Evaluate WPCode+ extended conditional logic (roles, schedule dates, URL pattern, Woo cart total).
	 *
	 * @param array $sn Snippet config.
	 * @return bool
	 */
	public static function advanced_conditions_ok( $sn ) {
		// Test Mode: only execute snippets with test_mode=1 for logged-in administrators if inactive.
		if ( empty( $sn['active'] ) && ( empty( $sn['test_mode'] ) || ! current_user_can( 'manage_options' ) ) ) {
			return false;
		}

		$c = isset( $sn['conditions'] ) && is_array( $sn['conditions'] ) ? $sn['conditions'] : array();

		// User Roles.
		if ( ! empty( $c['roles'] ) ) {
			$allowed = array_filter( array_map( 'trim', is_array( $c['roles'] ) ? $c['roles'] : explode( ',', (string) $c['roles'] ) ) );
			if ( ! empty( $allowed ) ) {
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$user = wp_get_current_user();
				if ( ! array_intersect( $allowed, (array) $user->roles ) ) {
					return false;
				}
			}
		}

		// Date Schedule.
		$now_ts = current_time( 'timestamp' );
		if ( ! empty( $c['schedule_from'] ) && strtotime( (string) $c['schedule_from'] ) > $now_ts ) {
			return false;
		}
		if ( ! empty( $c['schedule_until'] ) && strtotime( (string) $c['schedule_until'] . ' 23:59:59' ) < $now_ts ) {
			return false;
		}

		// URL contains pattern.
		if ( ! empty( $c['url_pattern'] ) ) {
			$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
			if ( false === stripos( $req_uri, (string) $c['url_pattern'] ) ) {
				return false;
			}
		}

		// WooCommerce Cart Total Minimum.
		if ( ! empty( $c['wc_min_cart'] ) && (float) $c['wc_min_cart'] > 0 && function_exists( 'WC' ) && WC()->cart ) {
			if ( (float) WC()->cart->get_subtotal() < (float) $c['wc_min_cart'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Render mixed PHP/HTML (`universal`), `text` (shortcodes), CSS, JS, or HTML snippet cleanly.
	 *
	 * @param array $sn Snippet row.
	 * @return string
	 */
	public static function render_extended( $sn ) {
		$type = isset( $sn['type'] ) ? (string) $sn['type'] : 'html';
		$code = (string) ( isset( $sn['code'] ) ? $sn['code'] : '' );

		if ( 'universal' === $type ) {
			if ( ! God_Seo_Growth_Snippets::php_allowed() || God_Seo_Growth_Snippets::safe_mode() ) {
				return '';
			}
			ob_start();
			try {
				eval( '?>' . $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Admin-authored universal snippet with PHP token lint check.
			} catch ( Throwable $e ) {
				God_Seo_Growth_Snippets::deactivate( $sn['id'], $e->getMessage() . ' (خط ' . $e->getLine() . ')' );
			}
			return (string) ob_get_clean();
		}

		if ( 'text' === $type ) {
			return do_shortcode( wp_kses_post( $code ) ) . "\n";
		}

		if ( 'js' === $type && false === stripos( $code, '<script' ) ) {
			return "<script>\n" . $code . "\n</script>\n";
		}
		if ( 'css' === $type && false === stripos( $code, '<style' ) ) {
			return "<style>\n" . $code . "\n</style>\n";
		}
		return $code . "\n";
	}

	/**
	 * Register WooCommerce, Paragraph #, and CSS Selector runtime hooks for a snippet.
	 *
	 * @param array $sn Snippet config.
	 */
	public static function attach_extended_location( $sn ) {
		$loc      = isset( $sn['location'] ) ? (string) $sn['location'] : '';
		$priority = isset( $sn['priority'] ) ? (int) $sn['priority'] : 10;

		// Paragraph Auto-Insert.
		if ( 'before_paragraph' === $loc || 'after_paragraph' === $loc ) {
			add_filter(
				'the_content',
				function ( $content ) use ( $sn, $loc ) {
					if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || ! God_Seo_Growth_Snippets::conditions_ok( $sn ) ) {
						return $content;
					}
					$html = 'php' === $sn['type'] ? '' : self::render_extended( $sn );
					if ( '' === $html ) {
						return $content;
					}
					$n = max( 1, (int) ( isset( $sn['conditions']['paragraph_num'] ) ? $sn['conditions']['paragraph_num'] : 2 ) );
					return self::inject_at_paragraph( $content, $html, $n, 'before_paragraph' === $loc );
				},
				$priority
			);
			return;
		}

		// CSS Selector DOM Insertion.
		if ( 'before_selector' === $loc || 'after_selector' === $loc ) {
			add_action(
				'wp_footer',
				function () use ( $sn, $loc ) {
					if ( ! God_Seo_Growth_Snippets::conditions_ok( $sn ) ) {
						return;
					}
					$sel = isset( $sn['conditions']['css_selector'] ) ? trim( (string) $sn['conditions']['css_selector'] ) : '';
					if ( '' === $sel || 'php' === $sn['type'] ) {
						return;
					}
					$html = self::render_extended( $sn );
					$pos  = 'before_selector' === $loc ? 'beforebegin' : 'afterend';
					echo '<script>(function(){try{var el=document.querySelector(' . wp_json_encode( $sel ) . ');if(el){el.insertAdjacentHTML(' . wp_json_encode( $pos ) . ',' . wp_json_encode( $html ) . ');}}catch(e){}})();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				},
				99
			);
			return;
		}

		// WooCommerce Hook Locations.
		$wc_map = array(
			'wc_before_cart'           => 'woocommerce_before_cart',
			'wc_after_cart'            => 'woocommerce_after_cart',
			'wc_before_checkout'       => 'woocommerce_before_checkout_form',
			'wc_before_single_product' => 'woocommerce_before_single_product',
			'wc_after_add_to_cart'     => 'woocommerce_after_add_to_cart_form',
			'wc_thankyou'              => 'woocommerce_thankyou',
		);
		if ( isset( $wc_map[ $loc ] ) ) {
			add_action(
				$wc_map[ $loc ],
				function () use ( $sn ) {
					if ( ! God_Seo_Growth_Snippets::conditions_ok( $sn ) ) {
						return;
					}
					if ( 'php' === $sn['type'] ) {
						God_Seo_Growth_Snippets::execute_php_snippet( $sn );
					} else {
						echo self::render_extended( $sn ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
				},
				$priority
			);
		}
	}

	/**
	 * Insert snippet HTML before or after paragraph N inside post content.
	 *
	 * @param string $content Post content HTML.
	 * @param string $insert  HTML to insert.
	 * @param int    $target  1-based paragraph index.
	 * @param bool   $before  Insert before `<p` or after `</p>`.
	 * @return string
	 */
	public static function inject_at_paragraph( $content, $insert, $target = 2, $before = false ) {
		if ( $before ) {
			$parts = preg_split( '/(?=<p\b[^>]*>)/i', $content, -1, PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $parts ) || empty( $parts ) ) {
				return $content . $insert;
			}
			$idx = min( count( $parts ) - 1, max( 0, $target - 1 ) );
			$out = '';
			foreach ( $parts as $i => $chunk ) {
				if ( $i === $idx ) {
					$out .= $insert;
				}
				$out .= $chunk;
			}
			return $out;
		}

		$closing = '</p>';
		$segs    = explode( $closing, $content );
		if ( count( $segs ) <= 1 ) {
			return $content . $insert;
		}
		$done = false;
		foreach ( $segs as $i => $seg ) {
			if ( trim( $seg ) ) {
				$segs[ $i ] .= $closing;
			}
			if ( ! $done && ( $i + 1 ) === $target ) {
				$segs[ $i ] .= $insert;
				$done        = true;
			}
		}
		if ( ! $done ) {
			$segs[] = $insert;
		}
		return implode( '', $segs );
	}

	/* ==================================================================
	 * 2. Snippet Revisions & Test Mode Publishing
	 * ================================================================== */

	/**
	 * Record a historical snapshot of a snippet prior to update.
	 *
	 * @param array $prev Previous snippet record.
	 */
	public static function record_revision( $prev ) {
		if ( empty( $prev['id'] ) || empty( $prev['code'] ) ) {
			return;
		}
		$revs = get_option( self::REVISIONS_OPT, array() );
		if ( ! is_array( $revs ) ) {
			$revs = array();
		}
		$id = (string) $prev['id'];
		if ( ! isset( $revs[ $id ] ) || ! is_array( $revs[ $id ] ) ) {
			$revs[ $id ] = array();
		}
		$user = wp_get_current_user();
		array_unshift(
			$revs[ $id ],
			array(
				'saved_at' => gmdate( 'Y-m-d H:i:s' ),
				'author'   => $user && $user->user_login ? $user->user_login : 'admin',
				'title'    => isset( $prev['title'] ) ? $prev['title'] : '',
				'type'     => isset( $prev['type'] ) ? $prev['type'] : 'html',
				'location' => isset( $prev['location'] ) ? $prev['location'] : 'footer',
				'code'     => (string) $prev['code'],
			)
		);
		$revs[ $id ] = array_slice( $revs[ $id ], 0, 10 );
		update_option( self::REVISIONS_OPT, $revs, false );
	}

	/**
	 * Restore a saved revision back into `god_seo_snippets`.
	 *
	 * @param string $snippet_id Snippet ID.
	 * @param int    $rev_index  0-based revision index.
	 * @return array{ok:bool,message:string}
	 */
	public static function restore_revision( $snippet_id, $rev_index = 0 ) {
		$revs = get_option( self::REVISIONS_OPT, array() );
		$all  = God_Seo_Growth_Snippets::all();
		if ( empty( $all[ $snippet_id ] ) || empty( $revs[ $snippet_id ][ (int) $rev_index ] ) ) {
			return array( 'ok' => false, 'message' => 'نسخه آرشیو موردنظر یافت نشد.' );
		}
		$rev  = $revs[ $snippet_id ][ (int) $rev_index ];
		$cur  = $all[ $snippet_id ];
		$cond = isset( $cur['conditions'] ) && is_array( $cur['conditions'] ) ? $cur['conditions'] : array();
		// Restore the code only: the snippet keeps its current conditions, priority and test mode
		// (they are not part of a revision; dropping them made the code run site-wide).
		// Restored PHP code stays off until the admin re-enables it.
		$is_code = in_array( (string) $rev['type'], array( 'php', 'universal' ), true );
		$args    = array(
			'id'        => $snippet_id,
			'title'     => $rev['title'],
			'type'      => $rev['type'],
			'location'  => $rev['location'],
			'code'      => $rev['code'],
			'priority'  => isset( $cur['priority'] ) ? (int) $cur['priority'] : 10,
			'test_mode' => ! empty( $cur['test_mode'] ) ? 1 : 0,
			'active'    => ( ! $is_code && ! empty( $cur['active'] ) ) ? 1 : 0,
		);
		foreach ( array( 'device', 'users', 'paragraph_num', 'css_selector', 'roles', 'schedule_from', 'schedule_until', 'url_pattern', 'wc_min_cart' ) as $k ) {
			if ( isset( $cond[ $k ] ) ) {
				$args[ $k ] = $cond[ $k ];
			}
		}
		$args['post_types'] = isset( $cond['post_types'] ) ? (array) $cond['post_types'] : array();
		$args['ids']        = isset( $cond['ids'] ) ? implode( ',', array_map( 'intval', (array) $cond['ids'] ) ) : '';
		$res                = God_Seo_Growth_Snippets::save( $args );
		if ( ! empty( $res['ok'] ) && $is_code && ! empty( $cur['active'] ) ) {
			$res['message'] = 'نسخه قبلی بازگردانی شد. برای امنیت، اسنیپت PHP غیرفعال ماند؛ بعد از بررسی دوباره فعالش کنید.';
		}
		return $res;
	}

	/* ==================================================================
	 * 3. Virtual Files Manager (ads.txt, app-ads.txt, service-worker.js)
	 * ================================================================== */

	/**
	 * Load virtual files option map.
	 *
	 * @return array{ads_txt:string,app_ads_txt:string,service_worker_js:string}
	 */
	public static function get_virtual_files() {
		$v = get_option( self::VIRTUAL_FILES_OPT, array() );
		return wp_parse_args(
			is_array( $v ) ? $v : array(),
			array(
				'ads_txt'           => '',
				'app_ads_txt'       => '',
				'service_worker_js' => '',
			)
		);
	}

	/**
	 * Save Virtual Files cleanly.
	 *
	 * @param array $args Request args.
	 * @return array{ok:bool,message:string}
	 */
	public static function save_virtual_files( $args ) {
		$cur = self::get_virtual_files();
		foreach ( array( 'ads_txt', 'app_ads_txt', 'service_worker_js' ) as $k ) {
			if ( isset( $args[ $k ] ) ) {
				$cur[ $k ] = trim( (string) $args[ $k ] );
			}
		}
		update_option( self::VIRTUAL_FILES_OPT, $cur, false );
		return array( 'ok' => true, 'message' => 'فایل‌های مجازی سایت (ads.txt / app-ads.txt / Service Worker) ذخیره شد.' );
	}

	/**
	 * Dynamically serve configured virtual files with strict headers before WP 404.
	 */
	public static function maybe_serve_virtual_file() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = strtolower( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$vf   = self::get_virtual_files();

		$map = array(
			'/ads.txt'           => array( 'key' => 'ads_txt', 'mime' => 'text/plain; charset=utf-8' ),
			'/app-ads.txt'       => array( 'key' => 'app_ads_txt', 'mime' => 'text/plain; charset=utf-8' ),
			'/service-worker.js' => array( 'key' => 'service_worker_js', 'mime' => 'application/javascript; charset=utf-8' ),
		);

		foreach ( $map as $suffix => $cfg ) {
			if ( substr( $path, -strlen( $suffix ) ) === $suffix && '' !== $vf[ $cfg['key'] ] ) {
				status_header( 200 );
				header( 'Content-Type: ' . $cfg['mime'] );
				header( 'X-Content-Type-Options: nosniff' );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $vf[ $cfg['key'] ];
				exit;
			}
		}
	}

	/* ==================================================================
	 * 4. Conversion Pixels & Meta Conversions API (CAPI)
	 * ================================================================== */

	/**
	 * Load Conversion Pixels config cleanly.
	 *
	 * @return array
	 */
	public static function get_pixels() {
		$p = get_option( self::PIXELS_OPT, array() );
		return wp_parse_args(
			is_array( $p ) ? $p : array(),
			array(
				'meta_pixel_id'   => '',
				'meta_capi_token' => '',
				'ga4_pixel_id'    => '',
				'tiktok_pixel_id' => '',
				'track_wc_events' => 1,
			)
		);
	}

	/**
	 * Save sanitized Conversion Pixels config (`autoload=false` due to CAPI token).
	 *
	 * @param array $args Request args.
	 * @return array{ok:bool,message:string}
	 */
	public static function save_pixels( $args ) {
		$cur = self::get_pixels();
		if ( isset( $args['meta_pixel_id'] ) ) {
			$cur['meta_pixel_id'] = preg_replace( '/[^0-9]/', '', (string) $args['meta_pixel_id'] );
		}
		if ( isset( $args['meta_capi_token'] ) && '' !== trim( (string) $args['meta_capi_token'] ) ) {
			$cur['meta_capi_token'] = trim( sanitize_text_field( (string) $args['meta_capi_token'] ) );
		}
		if ( isset( $args['ga4_pixel_id'] ) ) {
			$cur['ga4_pixel_id'] = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $args['ga4_pixel_id'] ) );
		}
		if ( isset( $args['tiktok_pixel_id'] ) ) {
			$cur['tiktok_pixel_id'] = preg_replace( '/[^A-Za-z0-9]/', '', (string) $args['tiktok_pixel_id'] );
		}
		if ( array_key_exists( 'track_wc_events', $args ) ) {
			$cur['track_wc_events'] = ! empty( $args['track_wc_events'] ) ? 1 : 0;
		}
		delete_option( self::PIXELS_OPT );
		add_option( self::PIXELS_OPT, $cur, '', false );
		return array( 'ok' => true, 'message' => 'تنظیمات پیکسل‌های تبدیل (Meta / GA4 / TikTok / CAPI) ذخیره شد.' );
	}

	/**
	 * Attach Conversion Pixels in `<head>` and WooCommerce server-side Purchase CAPI events.
	 */
	private static function boot_conversion_pixels() {
		$p = self::get_pixels();
		if ( '' === $p['meta_pixel_id'] && '' === $p['ga4_pixel_id'] && '' === $p['tiktok_pixel_id'] ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'output_pixel_scripts' ), 30 );
		if ( ! empty( $p['track_wc_events'] ) ) {
			add_action( 'woocommerce_thankyou', array( __CLASS__, 'fire_wc_purchase_event' ), 10, 1 );
		}
	}

	/**
	 * Output Meta, GA4, and TikTok conversion pixel tags for non-admin public visitors.
	 */
	public static function output_pixel_scripts() {
		if ( is_admin() || current_user_can( 'manage_options' ) ) {
			return;
		}
		$p = self::get_pixels();

		if ( '' !== $p['meta_pixel_id'] ) {
			$mid = esc_js( $p['meta_pixel_id'] );
			echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{$mid}');fbq('track','PageView');</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( '' !== $p['ga4_pixel_id'] ) {
			$gtag_url = add_query_arg( 'id', rawurlencode( $p['ga4_pixel_id'] ), 'https://www.googletagmanager.com/gtag/js' );
			wp_enqueue_script( 'god-coder-ga4', $gtag_url, array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'god-coder-ga4', 'strategy', 'async' );
			}
			wp_add_inline_script(
				'god-coder-ga4',
				"window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config'," . wp_json_encode( $p['ga4_pixel_id'] ) . ');'
			);
		}
		if ( '' !== $p['tiktok_pixel_id'] ) {
			$tid = esc_js( $p['tiktok_pixel_id'] );
			echo "<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e){var i='https://analytics.tiktok.com/i18n/pixel/events.js';ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;var o=d.createElement('script');o.type='text/javascript';o.async=!0;o.src=i+'?sdkid='+e+'&lib='+t;var a=d.getElementsByTagName('script')[0];a.parentNode.insertBefore(o,a)};ttq.load('{$tid}');ttq.page();}(window,document,'ttq');</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Fire browser & server-side Meta Conversions API (CAPI) Purchase event on WooCommerce Thankyou.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function fire_wc_purchase_event( $order_id ) {
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		// Failed, cancelled and pending orders also reach the thank-you page: only paid orders are purchases.
		if ( ! (bool) apply_filters( 'god_seo_pixel_order_is_purchase', $order->is_paid(), $order ) ) {
			return;
		}
		$p        = self::get_pixels();
		$event_id = 'order_' . $order_id; // Shared by browser pixel and CAPI so Meta counts it once.
		$total    = (float) $order->get_total();
		$currency = (string) $order->get_currency();

		if ( '' !== $p['meta_pixel_id'] ) {
			echo '<script>if(typeof fbq==="function"){fbq("track","Purchase",{value:' . (float) $total . ',currency:' . wp_json_encode( $currency ) . '},{eventID:' . wp_json_encode( $event_id ) . '});}</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( '' !== $p['ga4_pixel_id'] ) {
			echo '<script>if(typeof gtag==="function"){gtag("event","purchase",{transaction_id:' . wp_json_encode( (string) $order_id ) . ',value:' . (float) $total . ',currency:' . wp_json_encode( $currency ) . '});}</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		// Server-side Meta Conversions API.
		if ( '' !== $p['meta_pixel_id'] && '' !== $p['meta_capi_token'] && ! $order->get_meta( '_god_seo_capi_sent' ) ) {
			$endpoint = 'https://graph.facebook.com/v19.0/' . rawurlencode( $p['meta_pixel_id'] ) . '/events';
			$resp = God_Seo_Http_Policy::request(
				$endpoint,
				array(
					'method'  => 'POST',
					'timeout' => 5,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'access_token' => $p['meta_capi_token'],
							'data'         => array(
								array(
									'event_name'       => 'Purchase',
									'event_time'       => time(),
									'event_id'         => $event_id,
									'action_source'    => 'website',
									'event_source_url' => $order->get_checkout_order_received_url(),
									'user_data'        => array(
										'em' => $order->get_billing_email() ? array( hash( 'sha256', strtolower( trim( $order->get_billing_email() ) ) ) ) : array(),
									),
									'custom_data'      => array(
										'currency' => $currency,
										'value'    => $total,
									),
								),
							),
						)
					),
				)
			);
			// Mark as sent only when Meta accepted it, so a failed send is retried on the next view.
			$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			if ( $code >= 200 && $code < 300 ) {
				$order->update_meta_data( '_god_seo_capi_sent', 1 );
				$order->save();
			}
		}
	}

	/* ==================================================================
	 * 5. WPCode / Code Snippets One-Click Importer
	 * ================================================================== */

	/**
	 * Import snippets cleanly from installed WPCode or Code Snippets plugin data (disabled until reviewed).
	 *
	 * @return array{ok:bool,imported:int,message:string}
	 */
	public static function import_third_party_snippets() {
		global $wpdb;
		$imported = 0;

		// 1. WPCode (`wpcode` custom post type).
		$wpcode_posts = get_posts(
			array(
				'post_type'      => 'wpcode',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
			)
		);
		foreach ( $wpcode_posts as $wp_p ) {
			$code_type = (string) get_post_meta( $wp_p->ID, '_wpcode_code_type', true );
			$type      = in_array( $code_type, array( 'php', 'js', 'css', 'html', 'universal', 'text' ), true ) ? $code_type : 'html';
			if ( '' !== trim( (string) $wp_p->post_content ) ) {
				$res = God_Seo_Growth_Snippets::save(
					array(
						'title'    => '[WPCode] ' . $wp_p->post_title,
						'type'     => $type,
						'location' => 'php' === $type ? 'php_everywhere' : 'footer',
						'code'     => $wp_p->post_content,
						'active'   => 0,
					)
				);
				if ( ! empty( $res['ok'] ) ) {
					$imported++;
				}
			}
		}

		// 2. Code Snippets plugin (`{$wpdb->prefix}snippets`).
		$cs_table = $wpdb->prefix . 'snippets';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cs_table ) ) === $cs_table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT name, code, scope FROM {$cs_table} LIMIT 100", ARRAY_A );
			foreach ( (array) $rows as $row ) {
				if ( empty( $row['code'] ) ) {
					continue;
				}
				$scope = isset( $row['scope'] ) ? (string) $row['scope'] : 'global';
				$type  = false !== strpos( $scope, 'css' ) ? 'css' : ( false !== strpos( $scope, 'js' ) ? 'js' : 'php' );
				$res   = God_Seo_Growth_Snippets::save(
					array(
						'title'    => '[CodeSnippets] ' . $row['name'],
						'type'     => $type,
						'location' => 'php' === $type ? 'php_everywhere' : 'footer',
						'code'     => $row['code'],
						'active'   => 0,
					)
				);
				if ( ! empty( $res['ok'] ) ) {
					$imported++;
				}
			}
		}

		return array(
			'ok'       => $imported > 0,
			'imported' => $imported,
			'message'  => $imported > 0 ? sprintf( '%d اسنیپت از WPCode / Code Snippets با موفقیت منتقل شد (غیرفعال برای بازبینی امن).', $imported ) : 'اسنیپتی از WPCode یا Code Snippets در دیتابیس یافت نشد.',
		);
	}
}
