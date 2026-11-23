<?php
/**
 * GOD Statistics — collector & aggregator.
 *
 * - External deferred script (assets/js/god-statistics.js, ~3.6 KB gzip, browser-cached),
 *   no third-party requests, works on fully cached pages.
 * - Beacons are appended to a buffer file during plugin load (no DB write, no theme boot);
 *   a 5-minute cron folds them into compact daily tables.
 * - No IP, user ID or fingerprint is stored in the statistics. Visitor/session state is kept in
 *   first-party localStorage; the optional attribution cookie (HTTPS: Secure, SameSite=Lax) only
 *   credits WooCommerce orders to SEO and is neither set nor read in strict cookieless mode.
 *   Buffered events carry a short random session id; the public collector keeps only a
 *   salted-hash rate-limit counter per IP for about one minute.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Tracker {

	const MAX_BUFFER_BYTES = 8388608; // 8 MB safety cap.
	const BUFFER_HEADER    = "<?php exit; ?>\n";
	const VITALS_PER_KEY   = 40;      // Reservoir size per day/path/device per batch.
	const LIVE_MAX         = 500;     // Sessions kept in the realtime activity window.
	const RATE_MAP_MAX     = 5000;    // Max distinct IP hashes per minute window (bounds the counter file).
	const RATE_LIMIT       = 120;    // Beacons per IP per minute (shared CDN/NAT IPs need headroom).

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
		wp_add_inline_script( 'god-statistics', 'window.godStats=' . God_Seo_Helper::json_for_script( $cfg ) . ';', 'before' );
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

		if ( ! self::origin_allowed() || self::rate_limited() ) {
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
	 * Same-site check for the public collector: when an Origin (or, failing that, Referer) header is
	 * present its host must be this site's host. Requests without either header are allowed.
	 *
	 * @param string|null $origin  Origin header (null = read from the request).
	 * @param string|null $referer Referer header (null = read from the request).
	 * @return bool
	 */
	public static function origin_allowed( $origin = null, $referer = null ) {
		if ( null === $origin ) {
			$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) $_SERVER['HTTP_ORIGIN'] : ''; // phpcs:ignore
		}
		if ( null === $referer ) {
			$referer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : ''; // phpcs:ignore
		}
		$from = ( '' !== $origin ) ? $origin : $referer;
		if ( '' === $from ) {
			return true;
		}
		$host  = strtolower( (string) wp_parse_url( $from, PHP_URL_HOST ) ); // "Origin: null" has no host and is rejected.
		$own   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$strip = function ( $h ) {
			return preg_replace( '/^www\./', '', $h );
		};
		return '' !== $host && $strip( $host ) === $strip( $own );
	}

	/**
	 * Per-IP flood limit for the public collector. The IP is only used to derive a salted hash that
	 * keys a counter transient living for about one minute; it is never stored.
	 *
	 * @param string|null $ip Client IP (null = REMOTE_ADDR).
	 * @return bool True when the limit is exceeded.
	 */
	public static function rate_limited( $ip = null ) {
		if ( null === $ip ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
		}
		if ( '' === $ip ) {
			return false;
		}
		// wp_salt() is not available this early in the load; use the config constants directly.
		$salt   = ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' ) . ( defined( 'NONCE_SALT' ) ? NONCE_SALT : '' ) . ( defined( 'DB_NAME' ) ? DB_NAME : '' );
		$window = gmdate( 'YmdHi' );
		$hash   = hash( 'sha256', $ip . $salt . $window );
		$max    = (int) apply_filters( 'god_seo_collect_rate_limit', self::RATE_LIMIT );
		if ( wp_using_ext_object_cache() ) {
			$key = 'god_seo_rl_' . substr( $hash, 0, 20 );
			$n   = (int) wp_cache_get( $key, 'god_seo_rl' );
			if ( $n >= $max ) {
				return true;
			}
			if ( ! wp_cache_add( $key, 1, 'god_seo_rl', 90 ) ) {
				wp_cache_incr( $key, 1, 'god_seo_rl' );
			}
			return false;
		}
		return self::file_rate_limited( substr( $hash, 0, 16 ), $window, $max );
	}

	/**
	 * File-based fixed-window counter: one JSON map (hash => count) per minute, guarded by flock.
	 * No DB write per beacon. Fails open on any I/O problem. Counter files older than two minutes
	 * are deleted opportunistically when a new window file is created.
	 *
	 * @param string $id     Salted IP hash (truncated).
	 * @param string $window Minute window (YmdHi).
	 * @param int    $max    Limit per window.
	 * @return bool True when the limit is exceeded.
	 */
	private static function file_rate_limited( $id, $window, $max ) {
		$dir = self::ensure_dir();
		$fh  = @fopen( $dir . 'rl-' . $window . '.php', 'c+' ); // phpcs:ignore
		if ( ! $fh ) {
			return false;
		}
		$limited = false;
		$fresh   = false;
		if ( flock( $fh, LOCK_EX ) ) {
			$stat = fstat( $fh );
			$size = $stat ? (int) $stat['size'] : 0;
			$map  = array();
			$hl   = strlen( self::BUFFER_HEADER );
			if ( $size > $hl ) {
				fseek( $fh, $hl );
				$map = json_decode( (string) fread( $fh, $size - $hl ), true );
				$map = is_array( $map ) ? $map : array();
			} else {
				$fresh = true;
			}
			$n = isset( $map[ $id ] ) ? (int) $map[ $id ] : 0;
			if ( $n >= $max ) {
				$limited = true;
			} elseif ( isset( $map[ $id ] ) || count( $map ) < self::RATE_MAP_MAX ) {
				$map[ $id ] = $n + 1;
				ftruncate( $fh, 0 );
				rewind( $fh );
				fwrite( $fh, self::BUFFER_HEADER . wp_json_encode( $map ) ); // phpcs:ignore
				fflush( $fh );
			}
			flock( $fh, LOCK_UN );
		}
		fclose( $fh ); // phpcs:ignore
		if ( $fresh ) {
			$cut = time() - 120;
			foreach ( (array) glob( $dir . 'rl-*.php' ) as $old ) {
				if ( @filemtime( $old ) < $cut ) { // phpcs:ignore
					@unlink( $old ); // phpcs:ignore
				}
			}
		}
		return $limited;
	}

	/**
	 * Clean a short token.
	 *
	 * @param mixed $v   Value.
	 * @param int   $max Max length.
	 * @return string
	 */
	private static function token( $v, $max ) {
		return mb_substr( (string) preg_replace( '/[^\p{L}\p{N}.\-_\/: ]/u', '', (string) $v ), 0, (int) $max, 'UTF-8' );
	}

	/**
	 * IDs of the goals configured by the site owner.
	 *
	 * @return array
	 */
	private static function goal_ids() {
		$ids = array();
		foreach ( God_Seo_Growth_Statistics::goals() as $g ) {
			if ( is_array( $g ) && ! empty( $g['id'] ) ) {
				$ids[] = strtolower( (string) $g['id'] );
			}
		}
		return $ids;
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
		$sid      = isset( $d['sid'] ) && is_string( $d['sid'] ) ? strtolower( $d['sid'] ) : '';
		if ( ! preg_match( '/^[a-z0-9]{4,12}$/', $sid ) ) {
			return null;
		}
		$channels = array( 'organic', 'ai', 'social', 'referral', 'paid', 'email', 'direct', 'internal' );
		$row      = array(
			't'   => $type,
			'day' => current_time( 'Y-m-d' ),
			'ts'  => time(),
			'p'   => $path,
			'd'   => isset( $d['d'] ) && in_array( $d['d'], array( 'm', 't', 'd' ), true ) ? $d['d'] : 'd',
			'c'   => isset( $d['c'] ) && in_array( $d['c'], $channels, true ) ? $d['c'] : 'direct',
			's'   => isset( $d['s'] ) ? substr( preg_replace( '/[^a-z0-9.\-_]/', '', strtolower( (string) $d['s'] ) ), 0, 24 ) : '',
			'sid' => $sid,
		);
		switch ( $type ) {
			case 'pv':
				$row['l']  = empty( $d['l'] ) ? 0 : 1;
				$row['nv'] = empty( $d['nv'] ) ? 0 : 1;
				$row['u']  = empty( $d['u'] ) ? 0 : 1;
				$row['ns'] = empty( $d['ns'] ) ? 0 : 1;
				if ( ! empty( $d['ub'] ) && is_string( $d['ub'] ) && '/' === $d['ub'][0] ) {
					$row['ub'] = mb_substr( (string) preg_replace( '/[\x00-\x20\x7F<>"\'\\\\]/', '', $d['ub'] ), 0, 190, 'UTF-8' );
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
				$row['g'] = isset( $d['g'] ) && is_string( $d['g'] ) ? substr( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $d['g'] ) ), 0, 32 ) : '';
				// Only configured goals are accepted from the browser (server-side commerce goals never are).
				if ( '' === $row['g'] || ! in_array( $row['g'], self::goal_ids(), true ) ) {
					return null;
				}
				return $row;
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
			$num = isset( $d[ $k ] ) && is_numeric( $d[ $k ] );
			$val = $num ? (int) $d[ $k ] : 0;
			if ( 'cls' === $k ) {
				// Unsupported/unmeasured CLS stays null (missing); a real 0 is kept.
				$row[ $k ] = ( $num && $val >= 0 && $val <= $max ) ? $val : null;
				continue;
			}
			$row[ $k ] = ( $val >= 0 && $val <= $max ) ? $val : 0;
		}
		if ( $row['vv'] && isset( $d['pid'] ) && is_string( $d['pid'] ) && preg_match( '/^[a-z0-9]{4,12}$/', $d['pid'] ) ) {
			$row['pid'] = $d['pid'];
			$row['fin'] = empty( $d['fin'] ) ? 0 : 1;
		}
		if ( 'v' === $type ) {
			$row['t']   = 'x';
			$row['dur'] = 0;
			$row['ex']  = 0;
		}
		return $row;
	}

	/**
	 * Create the buffer directory (with deny rules) if needed.
	 *
	 * @return string Directory path with trailing slash.
	 */
	private static function ensure_dir() {
		$dir = self::buffer_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// phpcs:disable WordPress.WP.AlternativeFunctions
			@file_put_contents( $dir . 'index.php', "<?php // Silence.\n" );
			@file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" );
			// phpcs:enable
		}
		return $dir;
	}

	/**
	 * Append a row to the buffer file (size cap checked inside the append lock). The aggregator
	 * rotates the buffer by renaming it, so after taking the lock the handle is verified to still be
	 * the file at the buffer path; otherwise the path is reopened (bounded retries).
	 *
	 * @param array $row Row.
	 */
	public static function append_buffer( $row ) {
		$dir  = self::ensure_dir();
		$path = $dir . 'buffer.php';
		// Appenders and rotation serialize on a separate lock file. The buffer is
		// opened and closed while the lock is held, so no handle to it is open when
		// rotation renames it (Windows cannot rename a file with open handles).
		$lock = self::buffer_lock( $dir );
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$fh = @fopen( $path, 'ab' ); // phpcs:ignore
			if ( ! $fh ) {
				break;
			}
			$done = self::write_locked( $fh, $path, $row );
			fclose( $fh ); // phpcs:ignore
			if ( null !== $done ) {
				break;
			}
		}
		self::buffer_unlock( $lock );
	}

	/**
	 * Take the exclusive buffer lock (lock file next to the buffer).
	 *
	 * @param string $dir Buffer directory.
	 * @return resource|null Lock handle, or null when locking is unavailable.
	 */
	private static function buffer_lock( $dir ) {
		$lock = @fopen( $dir . 'buffer.lock', 'c' ); // phpcs:ignore
		if ( ! $lock ) {
			return null;
		}
		if ( ! flock( $lock, LOCK_EX ) ) {
			fclose( $lock ); // phpcs:ignore
			return null;
		}
		return $lock;
	}

	/**
	 * Release the buffer lock.
	 *
	 * @param resource|null $lock Lock handle.
	 */
	private static function buffer_unlock( $lock ) {
		if ( $lock ) {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore
		}
	}

	/**
	 * Lock an open buffer handle, make sure it is still the file at $path, and append the row.
	 *
	 * @param resource $fh   Handle opened in append mode.
	 * @param string   $path Buffer path.
	 * @param array    $row  Row.
	 * @return bool|null True when written, false when skipped (size cap / lock failure), null when the
	 *                   handle is stale (file rotated away) and the caller must reopen.
	 */
	public static function write_locked( $fh, $path, $row ) {
		if ( ! flock( $fh, LOCK_EX ) ) {
			return false;
		}
		clearstatcache( true, $path );
		$stat = fstat( $fh );
		$disk = @stat( $path ); // phpcs:ignore
		if ( ! $disk || ! $stat || ( ! empty( $stat['ino'] ) && ( $stat['ino'] !== $disk['ino'] || $stat['dev'] !== $disk['dev'] ) ) ) {
			flock( $fh, LOCK_UN );
			return null;
		}
		$size    = (int) $stat['size'];
		$written = false;
		if ( $size <= self::MAX_BUFFER_BYTES ) {
			fwrite( $fh, ( 0 === $size ? self::BUFFER_HEADER : '' ) . wp_json_encode( $row ) . "\n" ); // phpcs:ignore
			fflush( $fh );
			$written = true;
		}
		flock( $fh, LOCK_UN );
		return $written;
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
				'p'   => mb_substr( (string) $path, 0, 190, 'UTF-8' ),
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
	 * One worker at a time (flock on a lock file, released automatically if the process dies).
	 * The live buffer is rotated into a uniquely named processing file by an atomic rename under the
	 * same LOCK_EX the appenders use; processing files left over by crashed runs are recovered first. Each file is
	 * written in ONE DB transaction with atomic upserts and deleted only after COMMIT; on any
	 * failure it is kept and retried on the next run.
	 *
	 * @return int Rows processed.
	 */
	public static function aggregate_buffer() {
		$dir = self::buffer_dir();
		if ( ! is_dir( $dir ) || ! God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
			return 0;
		}
		$lock = @fopen( $dir . 'aggregate.lock', 'c' ); // phpcs:ignore
		if ( ! $lock ) {
			return 0;
		}
		if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			fclose( $lock ); // phpcs:ignore
			return 0;
		}
		$count = 0;
		try {
			self::rotate_buffer();
			$files = (array) glob( $dir . 'processing-*.php' );
			sort( $files );
			foreach ( $files as $work ) {
				$n = self::process_file( $work );
				if ( false === $n ) {
					break; // Keep this file and the remaining ones for the next run.
				}
				$count += $n;
			}
			self::prune_ledger();
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore
		}
		return $count;
	}

	/**
	 * Move the live buffer to a uniquely named processing file with an atomic rename() while holding
	 * the appenders' lock. Nothing is copied or truncated, so a crash can neither duplicate nor lose
	 * events: before the rename they are in the buffer, after it in the processing file. Appenders
	 * holding a handle to the old file detect the rotation and reopen the buffer path.
	 *
	 * @return string|null Processing file path, or null when nothing was rotated.
	 */
	public static function rotate_buffer() {
		$dir  = self::buffer_dir();
		$file = $dir . 'buffer.php';
		if ( ! file_exists( $file ) ) {
			return null;
		}
		$lock = self::buffer_lock( $dir );
		if ( ! $lock ) {
			return null; // Never rotate without the lock: an appender could be mid-write.
		}
		$work = null;
		clearstatcache( true, $file );
		// No buffer handle is open here (appenders close it before releasing the
		// lock), so rename() also works on Windows.
		if ( file_exists( $file ) && (int) filesize( $file ) > strlen( self::BUFFER_HEADER ) ) {
			$target = $dir . 'processing-' . time() . '-' . str_replace( '.', '', uniqid( '', true ) ) . '.php';
			if ( @rename( $file, $target ) ) { // phpcs:ignore
				$work = $target;
			}
		}
		self::buffer_unlock( $lock );
		return $work;
	}

	/**
	 * Parse one processing file and persist it atomically.
	 *
	 * @param string $work Processing file path.
	 * @return int|false Rows processed, or false when it must be retried.
	 */
	private static function process_file( $work ) {
		global $wpdb;
		$ledger = 'god_seo_growth_done_' . md5( basename( $work ) );
		// Committed by an earlier run that died before deleting the file: just acknowledge it.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $ledger ) ) ) {
			@unlink( $work ); // phpcs:ignore
			return 0;
		}
		$handle = @fopen( $work, 'r' ); // phpcs:ignore
		if ( ! $handle ) {
			return false;
		}
		$b = self::parse_batch( $handle );
		fclose( $handle ); // phpcs:ignore
		self::touch_live( $b['live'] );

		if ( ! self::persist_batch( $b, $ledger ) ) {
			return false;
		}
		@unlink( $work ); // phpcs:ignore
		return $b['count'];
	}

	/**
	 * Aggregate a processing file in memory.
	 *
	 * @param resource $handle Open file.
	 * @return array
	 */
	private static function parse_batch( $handle ) {
		$traffic = array();
		$dims    = array();
		$goals   = array();
		$vit     = array();
		$live    = array();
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
			if ( ! is_array( $row ) || empty( $row['t'] ) || empty( $row['day'] ) ) {
				continue;
			}
			$row = array_merge(
				array(
					'c'   => 'direct',
					's'   => '',
					'd'   => 'd',
					'p'   => '/',
					'l'   => 0,
					'ts'  => 0,
					'sid' => '',
				),
				$row
			);
			$count++;
			$day = $row['day'];
			if ( '' !== $row['sid'] && ( ! isset( $live[ $row['sid'] ] ) || 'pv' === $row['t'] ) ) {
				$live[ $row['sid'] ] = array( (int) $row['ts'], (string) $row['p'] );
			}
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
					$traffic[ $k ]['time_ms'] += isset( $row['dur'] ) ? (int) $row['dur'] : 0;
					$traffic[ $k ]['exits']   += isset( $row['ex'] ) ? (int) $row['ex'] : 0;
					$traffic[ $k ]['bounces'] += isset( $row['b'] ) ? (int) $row['b'] : 0;
					if ( ! empty( $row['vv'] ) ) {
						// One sample per page view: a later or final beacon of the same page view replaces earlier ones.
						$pk = ! empty( $row['pid'] ) ? $row['sid'] . '.' . $row['pid'] : '#' . $count;
						if ( ! isset( $vit[ $pk ] ) || ! empty( $row['fin'] ) || empty( $vit[ $pk ]['fin'] ) ) {
							$vit[ $pk ] = $row;
						}
					}
					break;
				case 'e':
					$v = isset( $row['v'] ) ? (string) $row['v'] : '';
					$dim( $day, 'event', $row['k'] . ( '' !== $v ? ':' . $v : '' ) );
					break;
				case 'g':
					if ( isset( $row['g'] ) && '' !== $row['g'] ) {
						$gk           = $day . '|' . $row['g'] . '|' . $row['p'];
						$goals[ $gk ] = isset( $goals[ $gk ] ) ? $goals[ $gk ] + 1 : 1;
					}
					break;
			}
		}

		// Uniform reservoir sample (max VITALS_PER_KEY per day/path/device) so busy pages are not biased to their first hits.
		$vitals = array();
		$seen   = array();
		foreach ( $vit as $row ) {
			$vk          = $row['day'] . '|' . $row['p'] . '|' . $row['d'];
			$n           = isset( $seen[ $vk ] ) ? $seen[ $vk ] + 1 : 1;
			$seen[ $vk ] = $n;
			if ( $n <= self::VITALS_PER_KEY ) {
				$vitals[ $vk ][] = $row;
			} else {
				$j = mt_rand( 1, $n );
				if ( $j <= self::VITALS_PER_KEY ) {
					$vitals[ $vk ][ $j - 1 ] = $row;
				}
			}
		}

		foreach ( $traffic as $k => $v ) {
			$traffic[ $k ]['post_id'] = God_Seo_Growth_Data::path_to_post_id( $v['path'] );
		}
		return array(
			'traffic' => $traffic,
			'dims'    => $dims,
			'goals'   => $goals,
			'vitals'  => $vitals,
			'live'    => $live,
			'count'   => $count,
		);
	}

	/**
	 * Run one write statement; false on any DB error.
	 *
	 * @param string $sql Prepared SQL.
	 * @return bool
	 */
	private static function exec( $sql ) {
		global $wpdb;
		$r = $wpdb->query( $sql ); // phpcs:ignore
		return false !== $r && '' === (string) $wpdb->last_error;
	}

	/**
	 * Write a parsed batch inside one transaction. A ledger row committed together with the data makes
	 * a retry after a lost acknowledgement idempotent.
	 *
	 * @param array  $b      Batch.
	 * @param string $ledger Ledger option name.
	 * @return bool True after COMMIT.
	 */
	private static function persist_batch( $b, $ledger ) {
		global $wpdb;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return false;
		}
		$ok = true;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$t = $wpdb->prefix . 'god_seo_traffic';
		foreach ( $b['traffic'] as $v ) {
			$ok = self::exec(
				$wpdb->prepare(
					"INSERT INTO {$t} (day, path, post_id, channel, source, device, views, entries, visitors, sessions, bounces, exits, time_ms) VALUES (%s, %s, %d, %s, %s, %s, %d, %d, %d, %d, %d, %d, %d)
					 ON DUPLICATE KEY UPDATE views = views + VALUES(views), entries = entries + VALUES(entries), visitors = visitors + VALUES(visitors), sessions = sessions + VALUES(sessions), bounces = bounces + VALUES(bounces), exits = exits + VALUES(exits), time_ms = time_ms + VALUES(time_ms), post_id = IF(post_id = 0, VALUES(post_id), post_id)",
					$v['day'],
					$v['path'],
					$v['post_id'],
					$v['channel'],
					$v['source'],
					$v['device'],
					$v['views'],
					$v['entries'],
					$v['visitors'],
					$v['sessions'],
					$v['bounces'],
					$v['exits'],
					$v['time_ms']
				)
			);
			if ( ! $ok ) {
				break;
			}
		}

		// "Unbounce": the landing page got a second pageview in the same session.
		$dims = $b['dims'];
		if ( $ok ) {
			foreach ( $dims as $k => $n ) {
				list( $day, $name, $val ) = explode( '|', $k, 3 );
				if ( 'unbounce' === $name ) {
					unset( $dims[ $k ] );
					$ok = self::exec( $wpdb->prepare( "UPDATE {$t} SET bounces = GREATEST(bounces - %d, 0) WHERE day = %s AND path = %s AND bounces > 0 ORDER BY bounces DESC LIMIT 1", $n, $day, $val ) );
					if ( ! $ok ) {
						break;
					}
				}
			}
		}
		if ( $ok ) {
			$ok = self::upsert_counts( $wpdb->prefix . 'god_seo_stats_dims', array( 'day', 'dim', 'val' ), $dims );
		}
		if ( $ok ) {
			$ok = self::upsert_counts( $wpdb->prefix . 'god_seo_stats_goals', array( 'day', 'goal', 'path' ), $b['goals'] );
		}

		if ( $ok ) {
			$tv = $wpdb->prefix . 'god_seo_vitals';
			foreach ( $b['vitals'] as $rows ) {
				foreach ( $rows as $r ) {
					$has_pid = ! empty( $r['pid'] );
					$has_cls = isset( $r['cls'] ) && null !== $r['cls'];
					$args    = array( $r['day'], $r['p'], self::device_name( $r['d'] ), (int) $r['lcp'] );
					if ( $has_cls ) {
						$args[] = (int) $r['cls'];
					}
					array_push( $args, (int) $r['inp'], (int) $r['ttfb'], (int) $r['fcp'] );
					if ( $has_pid ) {
						$args[] = substr( $r['sid'] . '.' . $r['pid'], 0, 24 );
					}
					$ok = self::exec(
						$wpdb->prepare(
							"INSERT INTO {$tv} (day, path, device, lcp, cls, inp, ttfb, fcp, pid) VALUES (%s, %s, %s, %d, " . ( $has_cls ? '%d' : 'NULL' ) . ', %d, %d, %d, ' . ( $has_pid ? '%s' : 'NULL' ) . ')
							 ON DUPLICATE KEY UPDATE lcp = VALUES(lcp), cls = VALUES(cls), inp = VALUES(inp), ttfb = VALUES(ttfb), fcp = VALUES(fcp)',
							$args
						)
					);
					if ( ! $ok ) {
						break 2;
					}
				}
			}
		}

		if ( $ok ) {
			$ok = self::exec( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $ledger, (string) time() ) );
		}
		// phpcs:enable

		if ( $ok ) {
			$ok = false !== $wpdb->query( 'COMMIT' ) && '' === (string) $wpdb->last_error;
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		return true;
	}

	/**
	 * Forget commit-ledger rows older than a week (a processing file never survives that long).
	 */
	private static function prune_ledger() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $wpdb->esc_like( 'god_seo_growth_done_' ) . '%', time() - WEEK_IN_SECONDS ) );
	}

	/**
	 * Atomically add counts to "hits" rows keyed by the given columns (needs the matching UNIQUE key).
	 *
	 * @param string $table  Table.
	 * @param array  $cols   Key column names (3).
	 * @param array  $counts "a|b|c" => n.
	 * @return bool False on a DB error.
	 */
	private static function upsert_counts( $table, $cols, $counts ) {
		global $wpdb;
		foreach ( (array) $counts as $k => $n ) {
			$vals = explode( '|', $k, 3 );
			$ok   = self::exec(
				$wpdb->prepare(
					"INSERT INTO {$table} ({$cols[0]}, {$cols[1]}, {$cols[2]}, hits) VALUES (%s, %s, %s, %d) ON DUPLICATE KEY UPDATE hits = hits + VALUES(hits)", // phpcs:ignore
					$vals[0],
					$vals[1],
					$vals[2],
					$n
				)
			);
			if ( ! $ok ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Merge a batch's last-seen sessions into the bounded 5-minute activity window.
	 *
	 * @param array $live sid => [ts, path].
	 */
	private static function touch_live( $live ) {
		$cut = time() - 300;
		$cur = get_option( 'god_seo_growth_live', array() );
		$cur = is_array( $cur ) ? $cur : array();
		foreach ( $live as $sid => $a ) {
			if ( ! is_array( $a ) || ! isset( $a[0] ) ) {
				continue;
			}
			$cur_ts = ( isset( $cur[ $sid ] ) && is_array( $cur[ $sid ] ) && isset( $cur[ $sid ][0] ) ) ? (int) $cur[ $sid ][0] : 0;
			if ( (int) $a[0] >= $cut && ( ! isset( $cur[ $sid ] ) || (int) $a[0] >= $cur_ts ) ) {
				$cur[ $sid ] = $a;
			}
		}
		foreach ( $cur as $sid => $a ) {
			if ( ! is_array( $a ) || ! isset( $a[0] ) || (int) $a[0] < $cut ) {
				unset( $cur[ $sid ] );
			}
		}
		if ( count( $cur ) > self::LIVE_MAX ) {
			uasort(
				$cur,
				function ( $x, $y ) {
					return (int) $y[0] - (int) $x[0];
				}
			);
			$cur = array_slice( $cur, 0, self::LIVE_MAX, true );
		}
		update_option( 'god_seo_growth_live', $cur, false );
	}

	/**
	 * Realtime: active sessions in the last 5 minutes. Reads the bounded activity window (kept by the
	 * aggregator, independent of processed buffers) plus the tail of the not-yet-aggregated buffer.
	 *
	 * @return array{visitors:int,pages:array}
	 */
	public static function realtime() {
		$out   = array(
			'visitors' => 0,
			'pages'    => array(),
		);
		$since = time() - 300;
		$sids  = array();
		$live  = get_option( 'god_seo_growth_live', array() );
		foreach ( is_array( $live ) ? $live : array() as $sid => $a ) {
			if ( is_array( $a ) && isset( $a[0], $a[1] ) && $a[0] >= $since ) {
				$sids[ $sid ] = $a[1];
			}
		}
		$f  = self::buffer_dir() . 'buffer.php';
		$fh = file_exists( $f ) ? @fopen( $f, 'r' ) : false; // phpcs:ignore
		if ( $fh ) {
			$size = filesize( $f );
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
		$pages = array();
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
		$settings = God_Seo_Growth_Data::settings();
		if ( ! empty( $settings['stats_cookieless'] ) || empty( $_COOKIE['god_seo_src'] ) || ! is_string( $_COOKIE['god_seo_src'] ) ) {
			return;
		}
		$parts = explode( '|', sanitize_text_field( rawurldecode( wp_unslash( $_COOKIE['god_seo_src'] ) ) ) ); // phpcs:ignore
		if ( count( $parts ) < 3 ) {
			return;
		}
		$order->update_meta_data( '_god_seo_channel', sanitize_key( $parts[0] ) );
		$order->update_meta_data( '_god_seo_source', substr( sanitize_key( $parts[1] ), 0, 24 ) );
		$order->update_meta_data( '_god_seo_landing', mb_substr( (string) $parts[2], 0, 190, 'UTF-8' ) );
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
				if ( null === $r[ $m ] ) {
					continue; // Unmeasured/unsupported (NULL CLS).
				}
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
