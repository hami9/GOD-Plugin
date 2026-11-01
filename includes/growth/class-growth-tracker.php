<?php
/**
 * GOD Statistics — collector & aggregator.
 *
 * - External deferred script (assets/js/god-statistics.js, ~3.6 KB gzip, browser-cached),
 *   no third-party requests, works on fully cached pages.
 * - Beacons are appended to a buffer file during plugin load (no DB write, no theme boot);
 *   a 5-minute cron folds them into compact daily tables.
 * - Nothing personal is stored: no IP, no user ID, no fingerprint. Visitor/session flags
 *   come from first-party localStorage; the optional attribution cookie is only used
 *   to credit WooCommerce orders to SEO and can be disabled (strict cookieless mode).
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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_filter( 'script_loader_tag', array( $this, 'tag_attributes' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'attribute_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'attribute_order' ) );
		// Server-side e-commerce funnel steps (these pages are never page-cached).
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'on_add_to_cart' ), 10, 2 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'on_checkout_view' ) );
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
	 * Should the current visitor be tracked?
	 *
	 * @return bool
	 */
	public static function should_track() {
		if ( is_admin() || is_feed() || is_customize_preview() || is_robots() || is_preview() ) {
			return false;
		}
		if ( ! is_user_logged_in() ) {
			return true;
		}
		$s = God_Seo_Growth_Data::settings();
		if ( empty( $s['track_logged_in'] ) ) {
			return false;
		}
		$user     = wp_get_current_user();
		$excluded = array_filter( array_map( 'trim', explode( ',', (string) $s['stats_exclude_roles'] ) ) );
		return ! array_intersect( (array) $user->roles, $excluded );
	}

	/**
	 * Enqueue the deferred stats script with its tiny config.
	 */
	public function enqueue() {
		if ( ! self::should_track() ) {
			return;
		}
		$s     = God_Seo_Growth_Data::settings();
		$goals = array();
		foreach ( God_Seo_Growth_Statistics::goals() as $g ) {
			$goals[] = array(
				'i' => $g['id'],
				't' => $g['type'],
				'x' => $g['target'],
			);
		}
		$cfg = array(
			'u' => esc_url_raw( add_query_arg( 'god_seo_collect', '1', home_url( '/' ) ) ),
			's' => (int) $s['track_sample'],
			'v' => (int) $s['vitals_sample'],
			'a' => empty( $s['stats_cookieless'] ) ? 1 : 0,
			'g' => $goals,
		);
		wp_enqueue_script( 'god-statistics', GOD_SEO_URL . 'assets/js/god-statistics.js', array(), GOD_SEO_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'god-statistics', 'window.godStats=' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/**
	 * Keep GOD Rocket's Delay-JS from delaying analytics.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public function tag_attributes( $tag, $handle ) {
		if ( 'god-statistics' === $handle && false === strpos( $tag, 'data-god-rocket-no-delay' ) ) {
			$tag = str_replace( '<script ', '<script data-god-rocket-no-delay="1" ', $tag );
		}
		return $tag;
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

		// Excluded IPs (office, developers). The IP is only compared, never stored.
		$growth = get_option( 'god_seo_growth', array() );
		if ( ! empty( $growth['stats_exclude_ips'] ) && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = (string) $_SERVER['REMOTE_ADDR']; // phpcs:ignore
			foreach ( preg_split( '/[\s,]+/', (string) $growth['stats_exclude_ips'] ) as $rule ) {
				if ( '' !== $rule && 0 === strpos( $ip, $rule ) ) {
					self::end_beacon();
				}
			}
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
	 * Clean a short token.
	 *
	 * @param mixed $v   Value.
	 * @param int   $max Max length.
	 * @return string
	 */
	private static function token( $v, $max ) {
		return substr( preg_replace( '/[^\p{L}\p{N}.\-_\/: ]/u', '', (string) $v ), 0, $max );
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
		if ( ! in_array( $type, array( 'pv', 'v', 'x', 'e', 'g' ), true ) || '' === $path || '/' !== $path[0] || strlen( $path ) > 190 ) {
			return null;
		}
		if ( preg_match( '#^/(wp-admin|wp-json|wp-login|xmlrpc)#', $path ) ) {
			return null;
		}
		$path     = preg_replace( '/[\x00-\x20\x7F<>"\'\\\\]/', '', $path );
		$channels = array( 'organic', 'ai', 'social', 'referral', 'paid', 'email', 'direct', 'internal' );
		$row      = array(
			't'   => $type,
			'day' => current_time( 'Y-m-d' ),
			'ts'  => time(),
			'p'   => $path,
			'd'   => isset( $d['d'] ) && in_array( $d['d'], array( 'm', 't', 'd' ), true ) ? $d['d'] : 'd',
			'c'   => isset( $d['c'] ) && in_array( $d['c'], $channels, true ) ? $d['c'] : 'direct',
			's'   => isset( $d['s'] ) ? substr( preg_replace( '/[^a-z0-9.\-_]/', '', strtolower( (string) $d['s'] ) ), 0, 24 ) : '',
			'sid' => isset( $d['sid'] ) ? substr( preg_replace( '/[^a-z0-9]/', '', (string) $d['sid'] ), 0, 12 ) : '',
		);
		switch ( $type ) {
			case 'pv':
				$row['l']  = empty( $d['l'] ) ? 0 : 1;
				$row['nv'] = empty( $d['nv'] ) ? 0 : 1;
				$row['u']  = empty( $d['u'] ) ? 0 : 1;
				$row['ns'] = empty( $d['ns'] ) ? 0 : 1;
				if ( ! empty( $d['ub'] ) && is_string( $d['ub'] ) && '/' === $d['ub'][0] ) {
					$row['ub'] = substr( preg_replace( '/[\x00-\x20\x7F<>"\'\\\\]/', '', $d['ub'] ), 0, 190 );
				}
				foreach ( array( 'br' => 16, 'os' => 16, 'lg' => 5, 'tz' => 40, 'uc' => 60, 'rh' => 60 ) as $k => $max ) {
					if ( ! empty( $d[ $k ] ) ) {
						$row[ $k ] = self::token( $d[ $k ], $max );
					}
				}
				return $row;
			case 'e':
				$kinds = array( 'outbound', 'tel', 'mailto', 'whatsapp', 'telegram', 'messenger', 'download', 'form' );
				if ( empty( $d['k'] ) || ! in_array( $d['k'], $kinds, true ) ) {
					return null;
				}
				$row['k'] = $d['k'];
				$row['v'] = isset( $d['v'] ) ? self::token( $d['v'], 60 ) : '';
				return $row;
			case 'g':
				$row['g'] = isset( $d['g'] ) ? substr( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $d['g'] ) ), 0, 32 ) : '';
				return '' === $row['g'] ? null : $row;
		}
		// 'x' (exit / engagement, optionally with vitals) and legacy 'v'.
		$row['dur'] = isset( $d['dur'] ) ? max( 0, min( 1800000, (int) $d['dur'] ) ) : 0;
		$row['b']   = empty( $d['b'] ) ? 0 : 1;
		$row['ex']  = ( 'v' === $type || ! isset( $d['ex'] ) || ! empty( $d['ex'] ) ) ? 1 : 0;
		$row['vv']  = ( 'v' === $type || ! empty( $d['vv'] ) ) ? 1 : 0;
		$limits     = array(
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
		if ( 'v' === $type ) {
			$row['t']   = 'x';
			$row['dur'] = 0;
			$row['ex']  = 0;
		}
		return $row;
	}

	/**
	 * Append a row to the buffer file.
	 *
	 * @param array $row Row.
	 */
	public static function append_buffer( $row ) {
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
	 * Server-side funnel: add to cart.
	 *
	 * @param string $key        Cart item key.
	 * @param int    $product_id Product ID.
	 */
	public static function on_add_to_cart( $key, $product_id ) {
		self::server_goal( 'wc_add_to_cart', (int) $product_id );
	}

	/**
	 * Server-side funnel: checkout page view.
	 */
	public static function on_checkout_view() {
		self::server_goal( 'wc_checkout', 0 );
	}

	/**
	 * Record a server-side goal into the buffer.
	 *
	 * @param string $goal    Goal ID.
	 * @param int    $post_id Related post ID.
	 */
	private static function server_goal( $goal, $post_id ) {
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return;
		}
		$path = $post_id ? God_Seo_Growth_Data::url_path( get_permalink( $post_id ) ) : '/checkout/';
		self::append_buffer(
			array(
				't'   => 'g',
				'day' => current_time( 'Y-m-d' ),
				'ts'  => time(),
				'p'   => substr( $path, 0, 190 ),
				'd'   => wp_is_mobile() ? 'm' : 'd',
				'c'   => 'direct',
				's'   => '',
				'sid' => '',
				'g'   => $goal,
			)
		);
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

		$traffic = array();
		$dims    = array();
		$goals   = array();
		$vitals  = array();
		$per_key = array();
		$count   = 0;
		$tkey    = function ( $row ) use ( &$traffic ) {
			$source = '' !== $row['s'] ? $row['s'] : $row['c'];
			$device = self::device_name( $row['d'] );
			$key    = $row['day'] . '|' . $row['p'] . '|' . $source . '|' . $device;
			if ( ! isset( $traffic[ $key ] ) ) {
				$traffic[ $key ] = array(
					'day'      => $row['day'],
					'path'     => $row['p'],
					'source'   => $source,
					'channel'  => $row['c'],
					'device'   => $device,
					'views'    => 0,
					'entries'  => 0,
					'visitors' => 0,
					'sessions' => 0,
					'bounces'  => 0,
					'exits'    => 0,
					'time_ms'  => 0,
				);
			}
			return $key;
		};
		$dim = function ( $day, $name, $val, $n = 1 ) use ( &$dims ) {
			if ( '' === (string) $val ) {
				return;
			}
			$k          = $day . '|' . $name . '|' . $val;
			$dims[ $k ] = isset( $dims[ $k ] ) ? $dims[ $k ] + $n : $n;
		};
		// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $line = fgets( $handle ) ) ) {
			$row = json_decode( trim( $line ), true );
			if ( ! is_array( $row ) || empty( $row['t'] ) ) {
				continue;
			}
			$row = array_merge(
				array(
					'c' => 'direct',
					's' => '',
					'd' => 'd',
				),
				$row
			);
			$count++;
			$day = $row['day'];
			switch ( $row['t'] ) {
				case 'pv':
					$k                         = $tkey( $row );
					$traffic[ $k ]['views']++;
					$traffic[ $k ]['entries']  += (int) $row['l'];
					$traffic[ $k ]['visitors'] += isset( $row['u'] ) ? (int) $row['u'] : 0;
					$traffic[ $k ]['sessions'] += isset( $row['ns'] ) ? (int) $row['ns'] : 0;
					if ( ! empty( $row['nv'] ) ) {
						$dim( $day, 'site', 'visitors' );
					}
					if ( ! empty( $row['ns'] ) ) {
						$dim( $day, 'site', 'sessions' );
						$dim( $day, 'channel', $row['c'] );
						foreach ( array( 'br' => 'browser', 'os' => 'os', 'lg' => 'lang', 'tz' => 'tz', 'uc' => 'campaign', 'rh' => 'referrer' ) as $short => $name ) {
							if ( ! empty( $row[ $short ] ) ) {
								$dim( $day, $name, $row[ $short ] );
							}
						}
						$dim( $day, 'device', self::device_name( $row['d'] ) );
					}
					if ( ! empty( $row['ub'] ) ) {
						$dim( $day, 'unbounce', $row['ub'] );
					}
					break;
				case 'x':
					$k                        = $tkey( $row );
					$traffic[ $k ]['time_ms'] += (int) $row['dur'];
					$traffic[ $k ]['exits']   += (int) $row['ex'];
					$traffic[ $k ]['bounces'] += (int) $row['b'];
					if ( ! empty( $row['vv'] ) ) {
						$vk             = $day . '|' . $row['p'] . '|' . $row['d'];
						$per_key[ $vk ] = isset( $per_key[ $vk ] ) ? $per_key[ $vk ] + 1 : 1;
						if ( $per_key[ $vk ] <= 40 ) {
							$vitals[] = $row;
						}
					}
					break;
				case 'e':
					$dim( $day, 'event', $row['k'] . ( '' !== $row['v'] ? ':' . $row['v'] : '' ) );
					break;
				case 'g':
					$gk           = $day . '|' . $row['g'] . '|' . $row['p'];
					$goals[ $gk ] = isset( $goals[ $gk ] ) ? $goals[ $gk ] + 1 : 1;
					break;
			}
		}
		fclose( $handle ); // phpcs:ignore
		@unlink( $work ); // phpcs:ignore

		$t_traffic = $wpdb->prefix . 'god_seo_traffic';
		foreach ( $traffic as $v ) {
			$exists = $wpdb->get_var(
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
						"UPDATE {$t_traffic} SET views = views + %d, entries = entries + %d, visitors = visitors + %d, sessions = sessions + %d, bounces = bounces + %d, exits = exits + %d, time_ms = time_ms + %d WHERE id = %d", // phpcs:ignore
						$v['views'],
						$v['entries'],
						$v['visitors'],
						$v['sessions'],
						$v['bounces'],
						$v['exits'],
						$v['time_ms'],
						$exists
					)
				);
			} else {
				$v['post_id'] = God_Seo_Growth_Data::path_to_post_id( $v['path'] );
				$wpdb->insert( $t_traffic, $v );
			}
		}

		// "Unbounce": the landing page got a second pageview in the same session.
		foreach ( $dims as $k => $n ) {
			list( $day, $name, $val ) = explode( '|', $k, 3 );
			if ( 'unbounce' === $name ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$t_traffic} SET bounces = GREATEST(bounces - %d, 0) WHERE day = %s AND path = %s AND bounces > 0 ORDER BY bounces DESC LIMIT 1", $n, $day, $val ) ); // phpcs:ignore
				unset( $dims[ $k ] );
			}
		}

		self::upsert_counts( $wpdb->prefix . 'god_seo_stats_dims', array( 'day', 'dim', 'val' ), $dims );
		self::upsert_counts( $wpdb->prefix . 'god_seo_stats_goals', array( 'day', 'goal', 'path' ), $goals );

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
	 * Increment "hits" rows keyed by the given columns.
	 *
	 * @param string $table  Table.
	 * @param array  $cols   Key column names (3).
	 * @param array  $counts "a|b|c" => n.
	 */
	private static function upsert_counts( $table, $cols, $counts ) {
		global $wpdb;
		if ( ! $counts ) {
			return;
		}
		foreach ( $counts as $k => $n ) {
			$vals  = explode( '|', $k, 3 );
			$where = array_combine( $cols, $vals );
			$id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE {$cols[0]} = %s AND {$cols[1]} = %s AND {$cols[2]} = %s", $vals[0], $vals[1], $vals[2] ) ); // phpcs:ignore
			if ( $id ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + %d WHERE id = %d", $n, $id ) ); // phpcs:ignore
			} else {
				$wpdb->insert( $table, array_merge( $where, array( 'hits' => $n ) ) );
			}
		}
	}

	/**
	 * Realtime: active sessions in the last 5 minutes (read straight from the buffer).
	 *
	 * @return array{visitors:int,pages:array}
	 */
	public static function realtime() {
		$out   = array(
			'visitors' => 0,
			'pages'    => array(),
		);
		$files = array_merge( (array) glob( self::buffer_dir() . 'processing-*.php' ), array( self::buffer_dir() . 'buffer.php' ) );
		$since = time() - 300;
		$sids  = array();
		$pages = array();
		foreach ( $files as $f ) {
			if ( ! $f || ! file_exists( $f ) ) {
				continue;
			}
			$size = filesize( $f );
			$fh   = @fopen( $f, 'r' ); // phpcs:ignore
			if ( ! $fh ) {
				continue;
			}
			if ( $size > 262144 ) {
				fseek( $fh, -262144, SEEK_END );
				fgets( $fh );
			}
			// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			while ( false !== ( $line = fgets( $fh ) ) ) {
				$row = json_decode( $line, true );
				if ( ! is_array( $row ) || empty( $row['ts'] ) || $row['ts'] < $since || empty( $row['sid'] ) ) {
					continue;
				}
				// Any beacon keeps the session "online"; only pageviews move it to a new page.
				if ( ! isset( $sids[ $row['sid'] ] ) || 'pv' === $row['t'] ) {
					$sids[ $row['sid'] ] = $row['p'];
				}
			}
			fclose( $fh ); // phpcs:ignore
		}
		foreach ( $sids as $path ) {
			$pages[ $path ] = isset( $pages[ $path ] ) ? $pages[ $path ] + 1 : 1;
		}
		arsort( $pages );
		$out['visitors'] = count( $sids );
		$out['pages']    = array_slice( $pages, 0, 10, true );
		return $out;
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
