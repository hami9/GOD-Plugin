<?php
/**
 * Lightweight first-party tracker.
 *
 * - ~3 KB inline script (~1.3 KB gzipped), no external requests, works on cached pages.
 * - Classifies each visit: organic search / AI search / social / referral / paid / direct.
 * - Samples real-user Core Web Vitals (LCP, CLS, INP, TTFB, FCP).
 * - Beacons are appended to a buffer file (no DB write, no full WP request);
 *   a 5-minute cron folds them into aggregated daily tables.
 * - Stores the landing source in a first-party cookie so WooCommerce orders
 *   can be attributed to SEO (organic revenue).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Tracker {

	const MAX_BUFFER_BYTES = 8388608; // 8 MB safety cap.

	/**
	 * Constructor: front-end hooks only.
	 */
	public function __construct() {
		add_action( 'wp_footer', array( $this, 'print_script' ), 99 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'attribute_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'attribute_order' ) );
	}

	/**
	 * Buffer directory.
	 *
	 * @return string
	 */
	public static function buffer_dir() {
		return WP_CONTENT_DIR . '/cache/god-seo-growth/';
	}

	/**
	 * Print the tiny tracker.
	 */
	public function print_script() {
		if ( is_admin() || is_feed() || is_customize_preview() || is_robots() ) {
			return;
		}
		$s = God_Seo_Growth_Data::settings();
		if ( is_user_logged_in() && ( empty( $s['track_logged_in'] ) || current_user_can( 'manage_options' ) ) ) {
			return;
		}
		$cfg = array(
			'u' => esc_url_raw( add_query_arg( 'god_seo_collect', '1', home_url( '/' ) ) ),
			's' => (int) $s['track_sample'],
			'v' => (int) $s['vitals_sample'],
		);
		$js  = 'window.godSeoT=' . wp_json_encode( $cfg ) . ';' . self::script_body();
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag(
				$js,
				array(
					'id'                       => 'god-seo-growth-t',
					'data-god-rocket-no-delay' => '1',
				)
			);
		} else {
			echo '<script id="god-seo-growth-t" data-god-rocket-no-delay="1">' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Tracker JS body (kept compact on purpose).
	 *
	 * @return string
	 */
	public static function script_body() {
		return <<<'JS'
(function(){var C=window.godSeoT;if(!C||!navigator.sendBeacon)return;
var AI=/(chatgpt\.com|chat\.openai\.com|perplexity\.ai|gemini\.google\.com|bard\.google\.com|copilot\.microsoft\.com|claude\.ai|deepseek\.com|you\.com|meta\.ai|grok\.com|poe\.com)/,
SE=/((^|\.)google\.|googlequicksearchbox|bing\.com|yandex\.|duckduckgo\.com|yahoo\.|ecosia\.org|baidu\.com|naver\.com|startpage\.com|search\.brave\.com|qwant\.com|zarebin\.ir|parsijoo\.ir)/,
SO=/(instagram\.com|t\.me|telegram\.|facebook\.com|(^|\.)x\.com|t\.co$|twitter\.com|linkedin\.com|lnkd\.in|youtube\.com|aparat\.com|pinterest\.|reddit\.com|eitaa\.com|rubika\.ir|bale\.ai)/;
function lab(h){var m=h.match(AI)||h.match(SE)||h.match(SO);if(!m)return h.slice(0,24);var s=m[0].replace(/^\.|\.$/g,'').split('.');return(s[0]==='chat'||s[0]==='search'||s[0]==='l'?s[1]:s[0]).slice(0,24)}
var r=document.referrer,h='',own=location.hostname.replace(/^www\./,''),ch='direct',src='',land=1,q;
try{if(r)h=new URL(r).hostname.replace(/^www\./,'')}catch(e){}
try{q=new URLSearchParams(location.search)}catch(e){q={get:function(){return null}}}
var us=(q.get('utm_source')||'').toLowerCase(),um=(q.get('utm_medium')||'').toLowerCase();
if(h&&h===own){ch='internal';land=0}
else if(q.get('gclid')||/cpc|ppc|paid|ads/.test(um)){ch='paid';src=us||'ads'}
else if(us&&AI.test(us)){ch='ai';src=lab(us)}
else if(/email|newsletter/.test(um)){ch='email';src=us||'email'}
else if(h){if(AI.test(h)){ch='ai'}else if(SE.test(h)){ch='organic'}else if(SO.test(h)){ch='social'}else{ch='referral'}src=lab(h)}
else if(us){ch='referral';src=us.slice(0,24)}
var w=window.innerWidth||0,dev=w<768?'m':(w<1025?'t':'d'),p=location.pathname.slice(0,190);
function send(o){o.p=p;o.d=dev;try{navigator.sendBeacon(C.u,JSON.stringify(o))}catch(e){}}
if(Math.random()*100<C.s)send({t:'pv',c:ch,s:src,l:land});
if(land&&ch!=='internal'&&(ch!=='direct'||document.cookie.indexOf('god_seo_src=')<0)){document.cookie='god_seo_src='+encodeURIComponent(ch+'|'+src+'|'+p.slice(0,150))+';path=/;max-age=2592000;SameSite=Lax'}
if(!(Math.random()*100<C.v)||!('PerformanceObserver' in window))return;
var v={t:'v',lcp:0,cls:0,inp:0,ttfb:0,fcp:0},cv=0,cm=0,ce=[],sent=0;
try{var n=performance.getEntriesByType('navigation')[0];if(n)v.ttfb=Math.round(n.responseStart)}catch(e){}
function ob(t,f,x){try{var o={type:t,buffered:true};if(x)o.durationThreshold=x;new PerformanceObserver(function(l){l.getEntries().forEach(f)}).observe(o)}catch(e){}}
ob('largest-contentful-paint',function(e){v.lcp=Math.round(e.startTime)});
ob('paint',function(e){if(e.name==='first-contentful-paint')v.fcp=Math.round(e.startTime)});
ob('layout-shift',function(e){if(e.hadRecentInput)return;var f=ce[0],l=ce[ce.length-1];if(cv&&e.startTime-l.startTime<1000&&e.startTime-f.startTime<5000){cv+=e.value;ce.push(e)}else{cv=e.value;ce=[e]}if(cv>cm)cm=cv});
ob('event',function(e){if(e.interactionId&&e.duration>v.inp)v.inp=Math.round(e.duration)},40);
function fl(){if(sent)return;sent=1;v.cls=Math.round(cm*1000);if(v.lcp||v.ttfb)send(v)}
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')fl()});addEventListener('pagehide',fl);
})();
JS;
	}

	/**
	 * Handle the raw beacon request very early (runs while plugins are loading).
	 */
	public static function maybe_handle_collect() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( empty( $_GET['god_seo_collect'] ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		// phpcs:enable

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore
		if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview|GODSEO/i', $ua ) ) {
			self::end_beacon();
		}

		$states = get_option( 'god_seo_modules', array() );
		if ( is_array( $states ) && isset( $states['growth-tracker'] ) && empty( $states['growth-tracker'] ) ) {
			self::end_beacon();
		}

		$raw  = file_get_contents( 'php://input', false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$data = json_decode( (string) $raw, true );
		$line = is_array( $data ) ? self::sanitize_beacon( $data ) : null;
		if ( $line ) {
			self::append_buffer( $line );
		}
		self::end_beacon();
	}

	/**
	 * Validate a beacon payload into a compact row.
	 *
	 * @param array $d Decoded payload.
	 * @return array|null
	 */
	public static function sanitize_beacon( $d ) {
		$type = isset( $d['t'] ) ? (string) $d['t'] : '';
		$path = isset( $d['p'] ) ? (string) $d['p'] : '';
		if ( ! in_array( $type, array( 'pv', 'v' ), true ) || '' === $path || '/' !== $path[0] || strlen( $path ) > 190 ) {
			return null;
		}
		// Drop obviously non-page paths.
		if ( preg_match( '#^/(wp-admin|wp-json|wp-login|xmlrpc)#', $path ) ) {
			return null;
		}
		$path   = preg_replace( '/[\x00-\x20\x7F<>"\'\\\\]/', '', $path );
		$device = isset( $d['d'] ) && in_array( $d['d'], array( 'm', 't', 'd' ), true ) ? $d['d'] : 'd';
		$row    = array(
			't'   => $type,
			'day' => current_time( 'Y-m-d' ),
			'p'   => $path,
			'd'   => $device,
		);
		if ( 'pv' === $type ) {
			$channels = array( 'organic', 'ai', 'social', 'referral', 'paid', 'email', 'direct', 'internal' );
			$row['c'] = isset( $d['c'] ) && in_array( $d['c'], $channels, true ) ? $d['c'] : 'direct';
			$row['s'] = isset( $d['s'] ) ? substr( preg_replace( '/[^a-z0-9.\-_]/', '', strtolower( (string) $d['s'] ) ), 0, 24 ) : '';
			$row['l'] = empty( $d['l'] ) ? 0 : 1;
			return $row;
		}
		$limits = array(
			'lcp'  => 60000,
			'cls'  => 5000,
			'inp'  => 20000,
			'ttfb' => 30000,
			'fcp'  => 60000,
		);
		foreach ( $limits as $k => $max ) {
			$val       = isset( $d[ $k ] ) ? (int) $d[ $k ] : 0;
			$row[ $k ] = ( $val >= 0 && $val <= $max ) ? $val : 0;
		}
		return $row;
	}

	/**
	 * Append a row to the buffer file.
	 *
	 * @param array $row Row.
	 */
	private static function append_buffer( $row ) {
		$dir = self::buffer_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// phpcs:disable WordPress.WP.AlternativeFunctions
			@file_put_contents( $dir . 'index.php', "<?php // Silence.\n" );
			@file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" );
			// phpcs:enable
		}
		$file = $dir . 'buffer.php';
		if ( file_exists( $file ) && filesize( $file ) > self::MAX_BUFFER_BYTES ) {
			return;
		}
		$prefix = file_exists( $file ) ? '' : "<?php exit; ?>\n";
		@file_put_contents( $file, $prefix . wp_json_encode( $row ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore
	}

	/**
	 * Close the beacon request with an empty 204.
	 */
	private static function end_beacon() {
		if ( ! headers_sent() ) {
			status_header( 204 );
			header( 'Cache-Control: no-store' );
		}
		exit;
	}

	/**
	 * Cron: fold the buffer into aggregated tables.
	 *
	 * @return int Rows processed.
	 */
	public static function aggregate_buffer() {
		global $wpdb;
		$file = self::buffer_dir() . 'buffer.php';
		if ( ! file_exists( $file ) || ! God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
			return 0;
		}
		$work = self::buffer_dir() . 'processing-' . time() . '.php';
		if ( ! @rename( $file, $work ) ) { // phpcs:ignore
			return 0;
		}
		$handle = @fopen( $work, 'r' ); // phpcs:ignore
		if ( ! $handle ) {
			return 0;
		}

		$views   = array();
		$vitals  = array();
		$per_key = array();
		$count   = 0;
		// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $line = fgets( $handle ) ) ) {
			$row = json_decode( trim( $line ), true );
			if ( ! is_array( $row ) || empty( $row['t'] ) ) {
				continue;
			}
			$count++;
			if ( 'pv' === $row['t'] ) {
				$key = $row['day'] . '|' . $row['p'] . '|' . $row['s'] . '|' . $row['d'];
				if ( ! isset( $views[ $key ] ) ) {
					$views[ $key ] = array(
						'day'     => $row['day'],
						'path'    => $row['p'],
						'source'  => '' !== $row['s'] ? $row['s'] : $row['c'],
						'channel' => $row['c'],
						'device'  => self::device_name( $row['d'] ),
						'views'   => 0,
						'entries' => 0,
					);
				}
				$views[ $key ]['views']++;
				$views[ $key ]['entries'] += (int) $row['l'];
			} else {
				$k = $row['day'] . '|' . $row['p'] . '|' . $row['d'];
				$per_key[ $k ] = isset( $per_key[ $k ] ) ? $per_key[ $k ] + 1 : 1;
				if ( $per_key[ $k ] > 40 ) {
					continue; // Cap samples per page/day/device to keep the table small.
				}
				$vitals[] = $row;
			}
		}
		fclose( $handle ); // phpcs:ignore
		@unlink( $work ); // phpcs:ignore

		$t_traffic = $wpdb->prefix . 'god_seo_traffic';
		foreach ( $views as $v ) {
			$post_id = God_Seo_Growth_Data::path_to_post_id( $v['path'] );
			$exists  = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$t_traffic} WHERE day = %s AND path = %s AND source = %s AND device = %s", // phpcs:ignore
					$v['day'],
					$v['path'],
					$v['source'],
					$v['device']
				)
			);
			if ( $exists ) {
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$t_traffic} SET views = views + %d, entries = entries + %d WHERE id = %d", // phpcs:ignore
						$v['views'],
						$v['entries'],
						$exists
					)
				);
			} else {
				$wpdb->insert(
					$t_traffic,
					array(
						'day'     => $v['day'],
						'path'    => $v['path'],
						'post_id' => $post_id,
						'channel' => $v['channel'],
						'source'  => $v['source'],
						'device'  => $v['device'],
						'views'   => $v['views'],
						'entries' => $v['entries'],
					)
				);
			}
		}

		$t_vitals = $wpdb->prefix . 'god_seo_vitals';
		foreach ( $vitals as $r ) {
			$wpdb->insert(
				$t_vitals,
				array(
					'day'    => $r['day'],
					'path'   => $r['p'],
					'device' => self::device_name( $r['d'] ),
					'lcp'    => (int) $r['lcp'],
					'cls'    => (int) $r['cls'],
					'inp'    => (int) $r['inp'],
					'ttfb'   => (int) $r['ttfb'],
					'fcp'    => (int) $r['fcp'],
				)
			);
		}
		return $count;
	}

	/**
	 * Map short device code.
	 *
	 * @param string $d Code.
	 * @return string
	 */
	private static function device_name( $d ) {
		return 'm' === $d ? 'mobile' : ( 't' === $d ? 'tablet' : 'desktop' );
	}

	/**
	 * Save SEO attribution on a new WooCommerce order (HPOS compatible).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function attribute_order( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}
		if ( empty( $_COOKIE['god_seo_src'] ) ) {
			return;
		}
		$parts = explode( '|', sanitize_text_field( rawurldecode( wp_unslash( $_COOKIE['god_seo_src'] ) ) ) ); // phpcs:ignore
		if ( count( $parts ) < 3 ) {
			return;
		}
		$order->update_meta_data( '_god_seo_channel', sanitize_key( $parts[0] ) );
		$order->update_meta_data( '_god_seo_source', substr( sanitize_key( $parts[1] ), 0, 24 ) );
		$order->update_meta_data( '_god_seo_landing', substr( $parts[2], 0, 190 ) );
		$order->save_meta_data();
	}

	/* ------------------------------------------------------------------
	 * Read helpers used by dashboards.
	 * ------------------------------------------------------------------ */

	/**
	 * Daily entries by channel for the last N days.
	 *
	 * @param int $days Days.
	 * @return array day => channel => entries
	 */
	public static function daily_channels( $days = 28 ) {
		global $wpdb;
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
			return array();
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT day, channel, SUM(entries) AS e, SUM(views) AS v FROM {$wpdb->prefix}god_seo_traffic WHERE day >= %s GROUP BY day, channel ORDER BY day ASC",
				gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS )
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['day'] ][ $r['channel'] ] = array(
				'entries' => (int) $r['e'],
				'views'   => (int) $r['v'],
			);
		}
		return $out;
	}

	/**
	 * Totals per channel between two dates.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array channel => entries
	 */
	public static function channel_totals( $from, $to ) {
		global $wpdb;
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
			return array();
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT channel, SUM(entries) AS e, SUM(views) AS v FROM {$wpdb->prefix}god_seo_traffic WHERE day BETWEEN %s AND %s GROUP BY channel",
				$from,
				$to
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['channel'] ] = array(
				'entries' => (int) $r['e'],
				'views'   => (int) $r['v'],
			);
		}
		return $out;
	}

	/**
	 * Per-page trend: entries (or views) in the last 7 days vs. the previous 7.
	 *
	 * @param string $channel Channel filter ('' = all external entries).
	 * @param int    $limit   Rows.
	 * @return array
	 */
	public static function page_trends( $channel = 'organic', $limit = 200 ) {
		global $wpdb;
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
			return array();
		}
		$d7  = gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS );
		$d14 = gmdate( 'Y-m-d', time() - 14 * DAY_IN_SECONDS );
		$where_channel = '' === $channel ? "channel NOT IN ('internal')" : $wpdb->prepare( 'channel = %s', $channel );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT path, MAX(post_id) AS post_id,
					SUM(CASE WHEN day >= %s THEN entries ELSE 0 END) AS cur,
					SUM(CASE WHEN day < %s THEN entries ELSE 0 END) AS prev,
					SUM(views) AS views
				 FROM {$wpdb->prefix}god_seo_traffic
				 WHERE day >= %s AND {$where_channel}
				 GROUP BY path ORDER BY cur DESC LIMIT %d",
				$d7,
				$d7,
				$d14,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable
		return (array) $rows;
	}

	/**
	 * Core Web Vitals p75 per page (or site-wide when $path is null).
	 *
	 * @param int    $days   Days.
	 * @param string $device mobile|desktop|'' (all).
	 * @return array{site:array,pages:array}
	 */
	public static function vitals_p75( $days = 28, $device = '' ) {
		global $wpdb;
		$out = array(
			'site'  => array(),
			'pages' => array(),
		);
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_vitals' ) ) {
			return $out;
		}
		$sql  = "SELECT path, lcp, cls, inp, ttfb, fcp FROM {$wpdb->prefix}god_seo_vitals WHERE day >= %s";
		$args = array( gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) );
		if ( '' !== $device ) {
			$sql   .= ' AND device = %s';
			$args[] = $device;
		}
		$sql .= ' ORDER BY id DESC LIMIT 20000';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore

		$site  = array(
			'lcp'  => array(),
			'cls'  => array(),
			'inp'  => array(),
			'ttfb' => array(),
			'fcp'  => array(),
		);
		$pages = array();
		foreach ( (array) $rows as $r ) {
			foreach ( $site as $m => $_ ) {
				$val = (int) $r[ $m ];
				// Zero LCP/INP means "not measured" (e.g. no interaction); CLS 0 is a real value.
				if ( 0 === $val && 'cls' !== $m ) {
					continue;
				}
				$site[ $m ][]                 = $val;
				$pages[ $r['path'] ][ $m ][] = $val;
			}
			$pages[ $r['path'] ]['n'] = isset( $pages[ $r['path'] ]['n'] ) ? $pages[ $r['path'] ]['n'] + 1 : 1;
		}
		foreach ( $site as $m => $vals ) {
			$out['site'][ $m ] = self::p75( $vals );
		}
		$out['site']['n'] = count( (array) $rows );
		foreach ( $pages as $path => $metrics ) {
			$row = array(
				'path' => $path,
				'n'    => $metrics['n'],
			);
			foreach ( array( 'lcp', 'cls', 'inp', 'ttfb', 'fcp' ) as $m ) {
				$row[ $m ] = isset( $metrics[ $m ] ) ? self::p75( $metrics[ $m ] ) : null;
			}
			$out['pages'][] = $row;
		}
		usort(
			$out['pages'],
			function ( $a, $b ) {
				return $b['n'] - $a['n'];
			}
		);
		return $out;
	}

	/**
	 * 75th percentile.
	 *
	 * @param array $vals Values.
	 * @return int|null
	 */
	public static function p75( $vals ) {
		if ( empty( $vals ) ) {
			return null;
		}
		sort( $vals );
		$idx = (int) ceil( 0.75 * count( $vals ) ) - 1;
		return (int) $vals[ max( 0, $idx ) ];
	}

	/**
	 * Rate a metric against Google thresholds.
	 *
	 * @param string   $metric lcp|cls|inp|ttfb|fcp.
	 * @param int|null $value  Value (cls ×1000).
	 * @return string good|warn|bad|neutral
	 */
	public static function rate( $metric, $value ) {
		if ( null === $value ) {
			return 'neutral';
		}
		$t = array(
			'lcp'  => array( 2500, 4000 ),
			'cls'  => array( 100, 250 ),
			'inp'  => array( 200, 500 ),
			'ttfb' => array( 800, 1800 ),
			'fcp'  => array( 1800, 3000 ),
		);
		if ( ! isset( $t[ $metric ] ) ) {
			return 'neutral';
		}
		return $value <= $t[ $metric ][0] ? 'good' : ( $value <= $t[ $metric ][1] ? 'warn' : 'bad' );
	}

	/**
	 * Human format a vitals value.
	 *
	 * @param string   $metric Metric.
	 * @param int|null $value  Value.
	 * @return string
	 */
	public static function fmt( $metric, $value ) {
		if ( null === $value ) {
			return '—';
		}
		if ( 'cls' === $metric ) {
			return number_format( $value / 1000, 2 );
		}
		return $value >= 1000 ? number_format( $value / 1000, 2 ) . 's' : $value . 'ms';
	}
}
