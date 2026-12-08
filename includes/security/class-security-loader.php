<?php
/**
 * GOD Security — Bootstrapper, Autoloader, Trusted Client IP Resolver & Emergency Recovery.
 *
 * Designed for early load inside `God_Seo_Main::includes()` while remaining lightweight
 * when security protections pass cleanly. Every enforcement point respects admin recovery
 * safeguards (`GOD_SECURITY_SAFE_MODE` constant or signed recovery token) and CLI/Cron.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Loader {

	const RECOVERY_OPTION = 'god_seo_security_recovery_hash';
	const RECOVERY_COOKIE = 'god_sec_recovery_pass';
	const DAILY_HOOK      = 'god_seo_security_daily';

	/**
	 * Class => file map for autoloading.
	 *
	 * @var array
	 */
	private static $classes = array(
		'God_Seo_Security_Data'      => 'class-security-data.php',
		'God_Seo_Security_Firewall'  => 'class-security-firewall.php',
		'God_Seo_Security_Login'     => 'class-security-login.php',
		'God_Seo_Security_Integrity' => 'class-security-integrity.php',
		'God_Seo_Security_Seo'       => 'class-security-seo.php',
		'God_Seo_Security_Totp'      => 'class-security-totp.php',
		'God_Seo_Security_Monitor'       => 'class-security-monitor.php',
		'God_Seo_Security_Hardening_Pro' => 'class-security-captcha-hardening.php',
		'God_Seo_Security_Reports'       => 'class-security-reports.php',
	);

	/**
	 * Cached client IP for this request.
	 *
	 * @var string|null
	 */
	private static $resolved_ip = null;

	/**
	 * Register autoloader and boot security runtime once WordPress loads plugins.
	 */
	public static function init() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 5 );
	}

	/**
	 * Autoloader for GOD Security classes.
	 *
	 * @param string $class Class name.
	 */
	public static function autoload( $class ) {
		if ( isset( self::$classes[ $class ] ) ) {
			require_once __DIR__ . '/' . self::$classes[ $class ];
		}
	}

	/**
	 * Boot security subsystems when the `god-security` module is active.
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 4 );
		add_action( 'init', array( __CLASS__, 'schedule_events' ), 20 );
		add_action( self::DAILY_HOOK, array( __CLASS__, 'run_daily' ) );

		if ( ! self::is_module_enabled() ) {
			return;
		}

		// Clear cached IP if proxy configuration changes during a test or admin save.
		add_action( 'update_option_god_seo_security', array( __CLASS__, 'reset_ip_cache' ) );

		God_Seo_Security_Firewall::boot();
		God_Seo_Security_Login::boot();
		God_Seo_Security_Seo::boot();
		God_Seo_Security_Integrity::boot();
		God_Seo_Security_Totp::boot();
		God_Seo_Security_Monitor::boot();
		God_Seo_Security_Hardening_Pro::boot();
	}

	/**
	 * Check module state without requiring the full Module Manager earlier than boot.
	 *
	 * @return bool
	 */
	public static function is_module_enabled() {
		$states = get_option( 'god_seo_modules', array() );
		if ( is_array( $states ) && isset( $states['god-security'] ) ) {
			return ! empty( $states['god-security'] );
		}
		return true;
	}

	/**
	 * Ensure security DB tables exist and stay up to date.
	 */
	public static function maybe_upgrade() {
		if ( God_Seo_Security_Data::DB_VERSION !== get_option( 'god_seo_security_db', '' ) ) {
			if ( get_transient( 'god_seo_security_db_retry' ) ) {
				return;
			}
			if ( God_Seo_Security_Data::create_tables() ) {
				update_option( 'god_seo_security_db', God_Seo_Security_Data::DB_VERSION );
				delete_transient( 'god_seo_security_db_retry' );
			} else {
				set_transient( 'god_seo_security_db_retry', 1, HOUR_IN_SECONDS );
			}
		}
		// Ensure an initial hashed recovery token exists on first upgrade/install.
		if ( '' === (string) get_option( self::RECOVERY_OPTION, '' ) ) {
			self::rotate_recovery_token();
		}
	}

	/**
	 * Ensure daily maintenance cron is scheduled.
	 */
	public static function schedule_events() {
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK );
		}
	}

	/**
	 * Unschedule cron hooks on plugin deactivation.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::DAILY_HOOK );
	}

	/**
	 * Daily security housekeeping: prune old logs, expired bans & automated integrity watchdog.
	 */
	public static function run_daily() {
		God_Seo_Security_Data::prune();

		if ( ! self::is_module_enabled() ) {
			return;
		}
		$integrity = God_Seo_Security_Integrity::scan_integrity();
		$issues    = array();
		if ( ! empty( $integrity['rogue_uploads_php'] ) ) {
			$issues[] = sprintf( '%d فایل PHP مشکوک در uploads (%s)', count( $integrity['rogue_uploads_php'] ), implode( ', ', array_slice( $integrity['rogue_uploads_php'], 0, 5 ) ) );
		}
		if ( ! empty( $integrity['has_baseline'] ) && ( ! empty( $integrity['modified_files'] ) || ! empty( $integrity['added_files'] ) ) ) {
			$issues[] = sprintf( '%d فایل تغییر‌یافته و %d فایل جدید نسبت به امضای SHA-256', count( $integrity['modified_files'] ), count( $integrity['added_files'] ) );
		}
		if ( ! empty( $issues ) ) {
			$msg = 'پایش روزانه یکپارچگی هشدار ثبت کرد: ' . implode( ' | ', $issues );
			God_Seo_Security_Data::log_event( 'integrity_alert', 'critical', $msg, array( 'ip' => '127.0.0.1', 'uri' => 'cron:daily' ) );
			if ( class_exists( 'God_Seo_Security_Monitor' ) ) {
				God_Seo_Security_Monitor::maybe_send_alert( 'integrity_alert', 'critical', $msg, array( 'ip' => '127.0.0.1' ) );
			}
		}
	}

	/**
	 * Official edge ranges (https://www.cloudflare.com/ips/ and https://www.arvancloud.ir/fa/ips.txt, 2026-12).
	 */
	const CDN_RANGES = array(
		'cloudflare' => array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
			'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
			'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
			'2a06:98c0::/29', '2c0f:f248::/32',
		),
		'arvancloud' => array(
			'185.143.232.0/22', '188.229.116.16/30', '94.101.182.0/27', '2.144.3.128/28', '37.32.16.0/27',
			'37.32.17.0/27', '37.32.18.0/27', '37.32.19.0/27', '185.215.232.0/22', '178.131.120.48/28',
			'94.101.183.0/28', '78.157.36.112/28', '95.38.61.80/28', '193.24.119.0/29',
		),
	);

	/**
	 * Which CDN an IP (or a CIDR's base address) belongs to.
	 *
	 * @param string $ip IP or CIDR.
	 * @return string 'cloudflare'|'arvancloud'|''.
	 */
	public static function cdn_provider( $ip ) {
		$ip = trim( (string) $ip );
		if ( false !== strpos( $ip, '/' ) ) {
			$ip = substr( $ip, 0, strpos( $ip, '/' ) );
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$ranges = (array) apply_filters( 'god_sec_cdn_ranges', self::CDN_RANGES );
		foreach ( $ranges as $provider => $list ) {
			foreach ( (array) $list as $cidr ) {
				if ( God_Seo_Security_Firewall::ip_in_cidr( $ip, $cidr ) ) {
					return (string) $provider;
				}
			}
		}
		return '';
	}

	/**
	 * Reset resolved IP cache (for settings changes or tests).
	 */
	public static function reset_ip_cache() {
		self::$resolved_ip = null;
	}

	/**
	 * Determine client IP safely without trusting spoofable X-Forwarded-For headers
	 * unless REMOTE_ADDR matches an administrator-configured trusted proxy IP/CIDR.
	 *
	 * @param array|null $server Optional $_SERVER override (used in tests).
	 * @return string Valid IPv4/IPv6 string or ''.
	 */
	public static function client_ip( $server = null ) {
		if ( null === $server && null !== self::$resolved_ip ) {
			return self::$resolved_ip;
		}
		$srv    = is_array( $server ) ? $server : $_SERVER;
		$remote = isset( $srv['REMOTE_ADDR'] ) ? trim( (string) $srv['REMOTE_ADDR'] ) : '';
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			$remote = '';
		}

		$resolved = $remote;
		$settings = God_Seo_Security_Data::settings();

		// Known CDN edge (official Cloudflare / ArvanCloud ranges): read only that provider's header.
		$cdn = ( '' !== $remote && ! empty( $settings['cdn_auto_detect'] ) ) ? self::cdn_provider( $remote ) : '';
		if ( '' !== $cdn ) {
			$hdr  = 'cloudflare' === $cdn ? 'HTTP_CF_CONNECTING_IP' : 'HTTP_AR_REAL_IP';
			$real = isset( $srv[ $hdr ] ) ? trim( (string) $srv[ $hdr ] ) : '';
			if ( filter_var( $real, FILTER_VALIDATE_IP ) && '' === self::cdn_provider( $real ) ) {
				$resolved = $real;
			}
		} elseif ( '' !== $remote && ! empty( $settings['trust_proxy_headers'] ) ) {
			$trusted_raw = (string) $settings['trusted_proxies'];
			$trusted     = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $trusted_raw ) ) );
			$is_proxy    = false;
			foreach ( $trusted as $cidr ) {
				if ( God_Seo_Security_Firewall::ip_in_cidr( $remote, $cidr ) ) {
					$is_proxy = true;
					break;
				}
			}
			if ( $is_proxy ) {
				foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_AR_REAL_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $hdr ) {
					if ( empty( $srv[ $hdr ] ) ) {
						continue;
					}
					$raw = (string) $srv[ $hdr ];
					// For X-Forwarded-For ("client, proxy1, proxy2"), take the first valid non-trusted hop from right or leftmost valid IP.
					$parts = array_reverse( array_map( 'trim', explode( ',', $raw ) ) );
					$pick  = '';
					foreach ( $parts as $cand ) {
						if ( ! filter_var( $cand, FILTER_VALIDATE_IP ) ) {
							continue;
						}
						$in_trusted = false;
						foreach ( $trusted as $cidr ) {
							if ( God_Seo_Security_Firewall::ip_in_cidr( $cand, $cidr ) ) {
								$in_trusted = true;
								break;
							}
						}
						$pick = $cand;
						if ( ! $in_trusted ) {
							break;
						}
					}
					if ( '' !== $pick ) {
						$resolved = $pick;
						break;
					}
				}
			}
		}

		if ( null === $server ) {
			self::$resolved_ip = $resolved;
		}
		return $resolved;
	}

	/**
	 * Mask or hash an IP for display when mask_logged_ips privacy option is enabled.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	public static function format_ip_for_log( $ip ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$settings = God_Seo_Security_Data::settings();
		if ( empty( $settings['mask_logged_ips'] ) ) {
			return $ip;
		}
		if ( false !== strpos( $ip, ':' ) ) {
			$parts = explode( ':', $ip );
			return implode( ':', array_slice( $parts, 0, 3 ) ) . ':****';
		}
		$oct = explode( '.', $ip );
		return 4 === count( $oct ) ? $oct[0] . '.' . $oct[1] . '.' . $oct[2] . '.***' : $ip;
	}

	/**
	 * Stable salted IP hash for indexing and lockouts without exposing raw key material.
	 *
	 * @param string $ip IP address.
	 * @return string 16-char hex digest.
	 */
	public static function ip_hash( $ip ) {
		$salt = ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' ) . ( defined( 'NONCE_SALT' ) ? NONCE_SALT : '' ) . ( defined( 'DB_NAME' ) ? DB_NAME : '' );
		return substr( hash( 'sha256', (string) $ip . '|' . $salt ), 0, 16 );
	}

	/**
	 * Rotate the emergency anti-lockout recovery token; returns the plaintext token once.
	 *
	 * @return string
	 */
	public static function rotate_recovery_token() {
		$raw  = wp_generate_password( 40, false, false );
		$hash = hash( 'sha256', $raw );
		// Non-autoloaded secret hash + display hint only; invalidates prior recovery cookies.
		update_option( self::RECOVERY_OPTION, $hash, false );
		update_option( 'god_seo_security_recovery_hint', substr( $raw, 0, 6 ) . '…', false );
		delete_transient( 'god_sec_recovery_pass_sig' );
		return $raw;
	}

	/**
	 * Verify an emergency recovery token in constant time.
	 *
	 * @param string $token Candidate token.
	 * @return bool
	 */
	public static function verify_recovery_token( $token ) {
		$token  = trim( (string) $token );
		$stored = (string) get_option( self::RECOVERY_OPTION, '' );
		if ( '' === $token || strlen( $token ) < 24 || '' === $stored || 64 !== strlen( $stored ) ) {
			return false;
		}
		return hash_equals( $stored, hash( 'sha256', $token ) );
	}

	/**
	 * Is emergency safe mode active for the current request?
	 * Active ONLY when `GOD_SECURITY_SAFE_MODE` constant is true OR a valid recovery token is verified.
	 * Never activated by bare flags like `?god_sec_recovery=1`!
	 *
	 * @return bool
	 */
	public static function is_safe_mode() {
		static $logged_bad = false;
		if ( defined( 'GOD_SECURITY_SAFE_MODE' ) && GOD_SECURITY_SAFE_MODE ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['god_sec_recovery'] ) && is_string( $_GET['god_sec_recovery'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$token = trim( sanitize_text_field( wp_unslash( $_GET['god_sec_recovery'] ) ) );
			if ( self::verify_recovery_token( $token ) ) {
				self::activate_recovery_session( $token );
				return true;
			}
			if ( '' !== $token && ! $logged_bad ) {
				$logged_bad = true;
				$ip         = self::client_ip();
				God_Seo_Security_Data::log_event( 'recovery_invalid', 'critical', 'تلاش برای استفاده از توکن بازیابی اضطراری نامعتبر.', array( 'ip' => $ip ) );
				God_Seo_Security_Firewall::record_suspicious_hit( $ip, 3, 'Invalid recovery token probe' );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! empty( $_COOKIE[ self::RECOVERY_COOKIE ] ) && is_string( $_COOKIE[ self::RECOVERY_COOKIE ] ) ) {
			$stored = (string) get_option( self::RECOVERY_OPTION, '' );
			// Recovery cookie validates against the transient-backed HMAC issued by activate_recovery_session().
			$cookie_val = sanitize_text_field( wp_unslash( $_COOKIE[ self::RECOVERY_COOKIE ] ) );
			if ( '' !== $stored && '' !== $cookie_val ) {
				$active_sig = (string) get_transient( 'god_sec_recovery_pass_sig' );
				if ( '' !== $active_sig && hash_equals( $active_sig, $cookie_val ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Issue short-lived recovery cookie signature (15 min) when valid ?god_sec_recovery=token hits wp-login/admin.
	 *
	 * @param string $token Validated token.
	 */
	public static function activate_recovery_session( $token ) {
		static $issued_for_token = '';
		if ( '' !== $issued_for_token && hash_equals( $issued_for_token, (string) $token ) ) {
			$existing = (string) get_transient( 'god_sec_recovery_pass_sig' );
			if ( '' !== $existing ) {
				return;
			}
		}
		$issued_for_token = (string) $token;
		$salt             = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'god-sec' );
		$sig              = hash_hmac( 'sha256', $token . '|' . time(), $salt );
		set_transient( 'god_sec_recovery_pass_sig', $sig, 15 * MINUTE_IN_SECONDS );
		if ( ! headers_sent() && ! defined( 'WP_CLI' ) ) {
			$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
			$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
			setcookie( self::RECOVERY_COOKIE, $sig, time() + 900, $path, $domain, is_ssl(), true );
		}
	}
}
