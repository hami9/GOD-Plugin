<?php
/**
 * GOD Security — Login Hardening, Anti-Brute Force, Custom Login Route & Dedicated Staff Panel Links.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Login {

	/**
	 * Active hidden wp-login request flag for this lifecycle.
	 *
	 * @var bool
	 */
	private static $serving_custom_login = false;

	/**
	 * Boot hooks for brute-force, login routes, XML-RPC, staff links and session enforcement.
	 */
	public static function boot() {
		$s = God_Seo_Security_Data::settings();

		// 1. Brute-force protection (authenticate priority 10 stops hashing before password check on locked IPs!).
		add_filter( 'authenticate', array( __CLASS__, 'check_brute_force_before_auth' ), 10, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'on_login_failed' ), 10, 2 );
		add_action( 'wp_login', array( __CLASS__, 'on_login_success' ), 10, 2 );
		add_filter( 'login_errors', array( __CLASS__, 'mask_login_error' ) );

		if ( ! empty( $s['login_honeypot'] ) || ! empty( $s['login_math_captcha'] ) || ( ! empty( $s['captcha_provider'] ) && 'off' !== $s['captcha_provider'] && ! empty( $s['captcha_on_login'] ) ) ) {
			add_action( 'login_form', array( __CLASS__, 'render_login_guards' ) );
		}

		if ( ! empty( $s['block_xmlrpc_auth'] ) ) {
			add_filter( 'xmlrpc_methods', array( __CLASS__, 'disable_risky_xmlrpc_methods' ) );
		}

		// WooCommerce Login & Register form protection.
		add_filter( 'woocommerce_process_login_errors', array( __CLASS__, 'check_wc_login_brute_force' ), 10, 3 );

		// 2. Custom Login Route & Dedicated Staff Portals / Magic Links.
		add_action( 'init', array( __CLASS__, 'intercept_security_routes' ), 1 );
		add_filter( 'site_url', array( __CLASS__, 'filter_login_site_url' ), 10, 3 );
		add_filter( 'wp_redirect', array( __CLASS__, 'filter_login_redirect_url' ), 10, 2 );

		// 3. Scope Enforcement for Staff Portal Sessions & Quick Menu Isolation.
		add_action( 'admin_init', array( __CLASS__, 'enforce_active_session_scope' ), 1 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'enforce_rest_session_scope' ), 10, 3 );

		// 4. GOD Rocket integration: never cache or speculatively prerender custom login / staff routes.
		add_filter( 'god_seo_rocket_speculation_exclusions', array( __CLASS__, 'exclude_from_speculation' ) );
	}

	/**
	 * Check whether current IP has an active brute-force lockout transient.
	 *
	 * @param string $ip Client IP.
	 * @return int Remaining seconds if locked, 0 otherwise.
	 */
	public static function lockout_remaining( $ip ) {
		if ( '' === (string) $ip ) {
			return 0;
		}
		$until = (int) get_transient( 'god_sec_lock_' . God_Seo_Security_Loader::ip_hash( $ip ) );
		return $until > time() ? ( $until - time() ) : 0;
	}

	/**
	 * Inspect login attempts before password verification runs (stops credential stuffing & hash DoS).
	 *
	 * @param mixed  $user     User object / WP_Error / null.
	 * @param string $username Login identifier.
	 * @param string $password Password.
	 * @return mixed
	 */
	public static function check_brute_force_before_auth( $user, $username, $password ) {
		if ( $user instanceof WP_User ) {
			return $user;
		}
		if ( God_Seo_Security_Loader::is_safe_mode() ) {
			return $user;
		}
		$s  = God_Seo_Security_Data::settings();
		$ip = God_Seo_Security_Loader::client_ip();

		if ( empty( $s['brute_force_enabled'] ) ) {
			return $user;
		}

		// 1. Check whitelist override.
		if ( '' !== $ip ) {
			foreach ( God_Seo_Security_Data::active_rules()['allow'] as $rule ) {
				if ( God_Seo_Security_Firewall::ip_in_cidr( $ip, $rule['ip_cidr'] ) ) {
					return $user;
				}
			}
		}

		// 2. Active lockout check.
		$rem = self::lockout_remaining( $ip );
		if ( $rem > 0 ) {
			$mins = max( 1, (int) ceil( $rem / 60 ) );
			return new WP_Error( 'god_sec_locked', sprintf( 'دسترسی ورود این IP به دلیل تلاش‌های ناموفق متعدد به مدت %d دقیقه مسدود شده است.', $mins ) );
		}

		// 3. Classic wp-login POST form challenge checks (Honeypot & Math Captcha). Never fires for REST/XML-RPC unless login POST.
		if ( '' !== (string) $username && ! defined( 'REST_REQUEST' ) && ! defined( 'XMLRPC_REQUEST' ) && isset( $_POST['log'], $_POST['pwd'] ) ) { // phpcs:ignore
			// phpcs:ignore WordPress.Security.NonceVerification
			if ( ! empty( $s['login_honeypot'] ) && isset( $_POST['god_sec_website_hp'] ) && '' !== trim( (string) $_POST['god_sec_website_hp'] ) ) {
				God_Seo_Security_Data::log_event( 'brute_honeypot', 'high', 'ربات تله مخفی (Honeypot) فرم ورود را پر کرد.', array( 'ip' => $ip, 'username' => $username ) );
				self::apply_lockout( $ip, 'پر شدن فیلد تله ربات' );
				return new WP_Error( 'god_sec_honeypot', 'تلاش خودکار ورود مسدود شد.' );
			}
			// phpcs:ignore WordPress.Security.NonceVerification
			if ( empty( $_POST['god_sec_staff_portal_submit'] ) && ( ! empty( $s['login_math_captcha'] ) || ( ! empty( $s['captcha_on_login'] ) && ! empty( $s['captcha_provider'] ) && 'off' !== $s['captcha_provider'] ) ) ) {
				$cap_res = class_exists( 'God_Seo_Security_Hardening_Pro' )
					? God_Seo_Security_Hardening_Pro::verify_captcha_submission( 'login' )
					: true;
				if ( is_wp_error( $cap_res ) ) {
					return $cap_res;
				}
			}
		}

		// 4. Honey username trap (ONLY triggers if the username genuinely does NOT exist in wp_users!).
		// Only on the bot surfaces (wp-login.php / XML-RPC): on the WooCommerce my-account form a
		// customer or staff member typing "user" or "test" would otherwise ban a shared office IP.
		$clean_user = strtolower( trim( (string) $username ) );
		if ( '' !== $clean_user && ! empty( $s['brute_honey_usernames'] ) && self::is_bot_login_surface() ) {
			$traps = array_filter( array_map( 'strtolower', array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $s['brute_honey_usernames'] ) ) ) );
			if ( in_array( $clean_user, $traps, true ) && ! get_user_by( 'login', $clean_user ) && ! get_user_by( 'email', $clean_user ) ) {
				God_Seo_Security_Data::log_event( 'honey_user', 'critical', 'تلاش برای ورود با نام کاربری تله ناموجود: ' . $clean_user, array( 'ip' => $ip, 'username' => $clean_user ) );
				self::apply_lockout( $ip, 'نام کاربری تله (' . $clean_user . ')' );
				return new WP_Error( 'god_sec_honey_user', 'دسترسی ورود برای این IP مسدود شد.' );
			}
		}

		return $user;
	}

	/**
	 * Handle failed login attempt, bump attempt counter and escalate lockout on threshold.
	 *
	 * @param string        $username Attempted username.
	 * @param WP_Error|null $error    Optional auth error.
	 */
	public static function on_login_failed( $username, $error = null ) {
		if ( $error instanceof WP_Error && 0 === strpos( $error->get_error_code(), 'god_sec_' ) ) {
			return;
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['brute_force_enabled'] ) ) {
			return;
		}
		$ip = God_Seo_Security_Loader::client_ip();
		if ( '' === $ip ) {
			return;
		}
		// Never track or ban whitelisted IPs.
		foreach ( God_Seo_Security_Data::active_rules()['allow'] as $rule ) {
			if ( God_Seo_Security_Firewall::ip_in_cidr( $ip, $rule['ip_cidr'] ) ) {
				return;
			}
		}

		$hash     = God_Seo_Security_Loader::ip_hash( $ip );
		$key      = 'god_sec_bf_' . $hash;
		$attempts = (int) get_transient( $key ) + 1;
		$window   = max( 1, (int) $s['brute_window_mins'] ) * MINUTE_IN_SECONDS;
		set_transient( $key, $attempts, $window );

		God_Seo_Security_Data::log_event(
			'login_fail',
			$attempts >= (int) $s['brute_max_attempts'] ? 'high' : 'medium',
			sprintf( 'تلاش ناموفق ورود (%d از %d)', $attempts, (int) $s['brute_max_attempts'] ),
			array( 'ip' => $ip, 'username' => (string) $username )
		);

		if ( $attempts >= (int) $s['brute_max_attempts'] ) {
			self::apply_lockout( $ip, 'تکرار ورود ناموفق (' . $username . ')' );
		}
	}

	/**
	 * Is this login coming from wp-login.php or XML-RPC (where bots probe), as opposed
	 * to a front-end form such as WooCommerce my-account?
	 *
	 * @return bool
	 */
	public static function is_bot_login_surface() {
		$is_bot_surface = ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || did_action( 'login_init' );
		return (bool) apply_filters( 'god_sec_is_bot_login_surface', $is_bot_surface );
	}

	/**
	 * Apply lockout transient + IP blocklist entry with escalating duration on repeat offenders.
	 *
	 * @param string $ip     Client IP.
	 * @param string $reason Lock reason.
	 * @return int Lock duration in minutes.
	 */
	public static function apply_lockout( $ip, $reason = '' ) {
		if ( '' === (string) $ip || '' !== God_Seo_Security_Loader::cdn_provider( $ip ) ) {
			return 0; // A CDN edge IP is shared by many visitors: never lock it.
		}
		$s         = God_Seo_Security_Data::settings();
		$hash      = God_Seo_Security_Loader::ip_hash( $ip );
		$base_mins = max( 1, (int) $s['brute_lockout_mins'] );
		$esc_key   = 'god_sec_esc_' . $hash;
		$strikes   = (int) get_transient( $esc_key );
		$mins      = ! empty( $s['brute_escalate'] ) ? min( 1440, $base_mins * (int) pow( 2, min( 6, $strikes ) ) ) : $base_mins;

		set_transient( $esc_key, $strikes + 1, DAY_IN_SECONDS );
		set_transient( 'god_sec_lock_' . $hash, time() + ( $mins * MINUTE_IN_SECONDS ), $mins * MINUTE_IN_SECONDS );
		delete_transient( 'god_sec_bf_' . $hash );

		God_Seo_Security_Data::add_rule( 'block', $ip, 'ضد بروت‌فورس (' . $mins . ' دقیقه): ' . $reason, 'bruteforce', $mins );
		God_Seo_Security_Data::log_event( 'lockout', 'critical', 'قفل خودکار ضد بروت‌فورس به مدت ' . $mins . ' دقیقه: ' . $reason, array( 'ip' => $ip ) );

		return $mins;
	}

	/**
	 * Clear failure counters and audit successful logins.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User.
	 */
	public static function on_login_success( $user_login, $user ) {
		$ip = God_Seo_Security_Loader::client_ip();
		if ( '' !== $ip ) {
			$hash = God_Seo_Security_Loader::ip_hash( $ip );
			delete_transient( 'god_sec_bf_' . $hash );
			delete_transient( 'god_sec_lock_' . $hash );
		}
		God_Seo_Security_Data::log_event(
			'login_ok',
			'low',
			'ورود موفق به پیشخوان وردپرس',
			array(
				'ip'       => $ip,
				'username' => $user_login,
				'meta'     => array( 'roles' => (array) $user->roles ),
			)
		);

		// Detect privileged admin/shop_manager login from an unseen IP (non-blocking audit + optional alert).
		if ( '' !== $ip && $user instanceof WP_User && ( user_can( $user, 'manage_options' ) || user_can( $user, 'manage_woocommerce' ) ) ) {
			$ip_h      = God_Seo_Security_Loader::ip_hash( $ip );
			$known_ips = get_user_meta( $user->ID, '_god_sec_known_ips', true );
			$known_ips = is_array( $known_ips ) ? array_values( array_filter( array_map( 'strval', $known_ips ) ) ) : array();
			if ( ! empty( $known_ips ) && ! in_array( $ip_h, $known_ips, true ) ) {
				$disp_ip = God_Seo_Security_Loader::format_ip_for_log( $ip );
				$msg     = sprintf( 'ورود حساب مدیر (%s) از IP جدید ثبت شد: %s', $user_login, $disp_ip );
				God_Seo_Security_Data::log_event( 'login_new_ip', 'medium', $msg, array( 'ip' => $ip, 'username' => $user_login ) );
				if ( class_exists( 'God_Seo_Security_Monitor' ) ) {
					God_Seo_Security_Monitor::maybe_send_alert( 'login_new_ip_' . $user->ID, 'medium', $msg, array( 'ip' => $ip ) );
				}
			}
			if ( ! in_array( $ip_h, $known_ips, true ) ) {
				$known_ips[] = $ip_h;
				$known_ips   = array_slice( $known_ips, -5 );
				update_user_meta( $user->ID, '_god_sec_known_ips', $known_ips );
			}
		}
	}

	/**
	 * Enforce generic login errors so attackers cannot probe valid usernames vs passwords.
	 *
	 * @param string $error Original error HTML.
	 * @return string
	 */
	public static function mask_login_error( $error ) {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['brute_force_enabled'] ) || God_Seo_Security_Loader::is_safe_mode() ) {
			return $error;
		}
		// Keep explicit GOD Security messages (lockout / captcha / staff restrictions).
		if ( false !== strpos( $error, 'مسدود' ) || false !== strpos( $error, 'امنیتی' ) || false !== strpos( $error, 'اختصاصی' ) ) {
			return $error;
		}
		return '<strong>خطا:</strong> نام کاربری یا رمز عبور نادرست است.';
	}

	/**
	 * Hook WooCommerce login process to respect brute-force lockouts cleanly.
	 *
	 * @param WP_Error $err      Error object.
	 * @param string   $username Username.
	 * @param string   $password Password.
	 * @return WP_Error
	 */
	public static function check_wc_login_brute_force( $err, $username, $password ) {
		$ip  = God_Seo_Security_Loader::client_ip();
		$rem = self::lockout_remaining( $ip );
		if ( $rem > 0 ) {
			return new WP_Error( 'god_sec_locked', 'دسترسی ورود شما به دلیل تلاش‌های مکرر موقتاً مسدود شده است.' );
		}
		$s = God_Seo_Security_Data::settings();
		if ( ! empty( $s['captcha_on_wc_login'] ) && class_exists( 'God_Seo_Security_Hardening_Pro' ) ) {
			$cap = God_Seo_Security_Hardening_Pro::verify_captcha_submission( 'wc_login' );
			if ( is_wp_error( $cap ) ) {
				return $cap;
			}
		}
		return $err;
	}

	/**
	 * Remove XML-RPC multicall and pingback methods used in amplification/brute-force attacks.
	 *
	 * @param array $methods Registered XML-RPC methods.
	 * @return array
	 */
	public static function disable_risky_xmlrpc_methods( $methods ) {
		unset( $methods['system.multicall'], $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}

	/**
	 * Render honeypot + optional math challenge inside standard WordPress login form.
	 */
	public static function render_login_guards() {
		$s = God_Seo_Security_Data::settings();
		if ( ! empty( $s['login_honeypot'] ) ) {
			echo '<p style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;" aria-hidden="true"><label>وب‌سایت<input type="text" name="god_sec_website_hp" value="" tabindex="-1" autocomplete="off" /></label></p>';
		}
		if ( ( ! empty( $s['login_math_captcha'] ) || ! empty( $s['captcha_on_login'] ) ) && class_exists( 'God_Seo_Security_Hardening_Pro' ) ) {
			God_Seo_Security_Hardening_Pro::render_captcha_widget( 'login' );
		}
	}

	/**
	 * Issue a short-lived signed math challenge stored server-side.
	 *
	 * @return array{question:string,token:string}
	 */
	public static function create_math_challenge() {
		$a     = wp_rand( 2, 9 );
		$b     = wp_rand( 1, 9 );
		$token = wp_generate_password( 20, false, false );
		set_transient( 'god_sec_math_' . $token, (string) ( $a + $b ), 10 * MINUTE_IN_SECONDS );
		return array(
			'question' => sprintf( '%d + %d = ؟', $a, $b ),
			'token'    => $token,
		);
	}

	/**
	 * Verify a single-use math challenge response.
	 *
	 * @param string $token Token.
	 * @param string $ans   User answer.
	 * @return bool
	 */
	public static function verify_math_challenge( $token, $ans ) {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		if ( '' === $token ) {
			return false;
		}
		$expected = get_transient( 'god_sec_math_' . $token );
		delete_transient( 'god_sec_math_' . $token );
		if ( false === $expected ) {
			return false;
		}
		// Convert Persian digits if typed cleanly.
		$norm = str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), trim( (string) $ans ) );
		return hash_equals( (string) $expected, $norm );
	}

	/* ==================================================================
	 * Custom Login Route & Dedicated Staff Panel Links
	 * ================================================================== */

	/**
	 * Exclude custom login & staff portal paths from GOD Rocket Speculation Rules API.
	 *
	 * @param array $paths Exclusion path patterns.
	 * @return array
	 */
	public static function exclude_from_speculation( $paths ) {
		$s = God_Seo_Security_Data::settings();
		if ( ! empty( $s['custom_login_slug'] ) ) {
			$paths[] = '/' . ltrim( $s['custom_login_slug'], '/' ) . '*';
		}
		if ( ! empty( $s['staff_portal_prefix'] ) ) {
			$paths[] = '/' . ltrim( $s['staff_portal_prefix'], '/' ) . '/*';
		}
		return $paths;
	}

	/**
	 * Intercept Custom Login Slug, Staff Login Portal & Staff Magic Links cleanly.
	 */
	public static function intercept_security_routes() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		if ( wp_doing_cron() || wp_doing_ajax() ) {
			return;
		}

		$s        = God_Seo_Security_Data::settings();
		$raw_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		$path     = trim( (string) wp_parse_url( $raw_uri, PHP_URL_PATH ), '/' );
		$home_sub = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_sub && 0 === strpos( $path, $home_sub . '/' ) ) {
			$path = substr( $path, strlen( $home_sub ) + 1 );
		} elseif ( '' !== $home_sub && $path === $home_sub ) {
			$path = '';
		}

		// 1. Dedicated Staff Portal / Magic Links (/{prefix}/{slug} or /{prefix}/access/{token}).
		if ( ! empty( $s['staff_portal_enabled'] ) ) {
			$prefix = trim( (string) $s['staff_portal_prefix'], '/' );
			if ( '' !== $prefix && 0 === strpos( $path, $prefix . '/' ) ) {
				$rest = substr( $path, strlen( $prefix ) + 1 );
				if ( 0 === strpos( $rest, 'access/' ) ) {
					$raw_token = substr( $rest, 7 );
					self::handle_http_magic_link( $raw_token );
					return;
				}
				self::handle_http_staff_portal( $rest );
				return;
			}
		}

		// 2. Hidden / Custom Login Slug (/{custom_login_slug}).
		if ( ! empty( $s['hide_wp_login'] ) && ! empty( $s['custom_login_slug'] ) && ! God_Seo_Security_Loader::is_safe_mode() ) {
			$custom = trim( (string) $s['custom_login_slug'], '/' );
			if ( $path === $custom ) {
				self::$serving_custom_login = true;
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true );
				}
				nocache_headers();
				header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
				global $user_login, $error, $interim_login, $action, $errors, $redirect_to;
				require_once ABSPATH . 'wp-login.php';
				exit;
			}

			// Block direct unauthenticated wp-login.php AND guest /wp-admin/ access before auth_redirect() leaks custom_login_slug!
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( (string) wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : ''; // phpcs:ignore
			$is_wpl = ( 'wp-login.php' === $script || 'wp-login.php' === $path );
			$is_adm = ( is_admin() || preg_match( '#^wp-admin(?:/|$)#i', $path ) ) && ! in_array( $script, array( 'admin-ajax.php', 'admin-post.php' ), true );
			if ( ( $is_wpl || $is_adm ) && ! is_user_logged_in() ) {
				// phpcs:ignore WordPress.Security.NonceVerification
				$action      = ( isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
				// phpcs:ignore WordPress.Security.NonceVerification
				$is_loggedout = $is_wpl && isset( $_GET['loggedout'] ) && 'true' === (string) $_GET['loggedout'];
				if ( ! $is_loggedout && ! in_array( $action, array( 'logout', 'postpass' ), true ) ) {
					God_Seo_Security_Data::log_event( 'hidden_login_hit', 'medium', 'تلاش مستقیم برای باز کردن مسیر مخفی‌شده ورود (' . ( $is_adm ? 'wp-admin' : 'wp-login' ) . ') مسدود شد.' );
					God_Seo_Security_Firewall::terminate_blocked_request( 404, '۴۰۴ — مسیر یافت نشد', 'این مسیر ورود غیرفعال یا منتقل شده است.' );
				}
			}
		}
	}

	/**
	 * Rewrite login form action URL only inside active hidden-login request or authenticated sessions (never leak custom slug to guests).
	 *
	 * @param string      $url    URL.
	 * @param string      $path   Path.
	 * @param string|null $scheme Scheme.
	 * @return string
	 */
	public static function filter_login_site_url( $url, $path, $scheme = null ) {
		if ( false === strpos( (string) $url, 'wp-login.php' ) ) {
			return $url;
		}
		if ( ! self::$serving_custom_login && ! is_user_logged_in() ) {
			return $url;
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['hide_wp_login'] ) || empty( $s['custom_login_slug'] ) || God_Seo_Security_Loader::is_safe_mode() ) {
			return $url;
		}
		// Keep logout/postpass links on wp-login.php so standard logouts still work reliably.
		if ( false !== strpos( $url, 'action=logout' ) || false !== strpos( $url, 'action=postpass' ) ) {
			return $url;
		}
		return str_replace( 'wp-login.php', sanitize_title( $s['custom_login_slug'] ), $url );
	}

	/**
	 * Preserve custom login redirect destination cleanly during custom-login POST responses without leaking to guests.
	 *
	 * @param string $location Location header.
	 * @param int    $status   HTTP status.
	 * @return string
	 */
	public static function filter_login_redirect_url( $location, $status ) {
		if ( ! self::$serving_custom_login && ! is_user_logged_in() ) {
			return $location;
		}
		$s = God_Seo_Security_Data::settings();
		if ( ! empty( $s['hide_wp_login'] ) && ! empty( $s['custom_login_slug'] ) && false !== strpos( (string) $location, 'wp-login.php' ) ) {
			if ( false === strpos( $location, 'action=logout' ) && false === strpos( $location, 'action=postpass' ) ) {
				return str_replace( 'wp-login.php', sanitize_title( $s['custom_login_slug'] ), $location );
			}
		}
		return $location;
	}

	/**
	 * List active WordPress user sessions across accounts for Security Audit & Session Termination.
	 *
	 * @param int $limit Max users to check.
	 * @return array
	 */
	public static function active_sessions_summary( $limit = 40 ) {
		$users = get_users(
			array(
				'fields'  => 'all_with_meta',
				'number'  => $limit,
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);
		$rows  = array();
		foreach ( $users as $u ) {
			$manager = WP_Session_Tokens::get_instance( $u->ID );
			$tokens  = $manager->get_all();
			if ( empty( $tokens ) ) {
				continue;
			}
			$roles  = implode( ', ', (array) $u->roles );
			$latest   = 0;
			$ip       = '';
			foreach ( $tokens as $meta ) {
				if ( ! empty( $meta['login'] ) && (int) $meta['login'] >= $latest ) {
					$latest = (int) $meta['login'];
					$ip     = isset( $meta['ip'] ) ? (string) $meta['ip'] : '';
				}
			}
			$rows[] = array(
				'user_id'   => (int) $u->ID,
				'login'     => $u->user_login,
				'roles'     => $roles,
				'count'     => count( $tokens ),
				'last_ip'   => God_Seo_Security_Loader::format_ip_for_log( $ip ),
				'last_seen' => $latest ? wp_date( 'Y-m-d H:i', $latest ) : '—',
			);
		}
		return $rows;
	}

	/**
	 * Force logout all sessions for a given user ID (or all users except current admin when $user_id === 0).
	 *
	 * @param int $user_id Target user ID (0 = all other users).
	 * @return array{ok:bool,message:string}
	 */
	public static function destroy_user_sessions( $user_id = 0 ) {
		$user_id = (int) $user_id;
		$me      = get_current_user_id();
		if ( $user_id > 0 ) {
			if ( $user_id === $me ) {
				WP_Session_Tokens::get_instance( $me )->destroy_others( wp_get_session_token() );
				return array( 'ok' => true, 'message' => 'سایر نشست‌های حساب شما خاتمه یافت.' );
			}
			WP_Session_Tokens::get_instance( $user_id )->destroy_all();
			delete_user_meta( $user_id, '_god_sec_session_scopes' );
			God_Seo_Security_Data::log_event( 'sessions_killed', 'medium', 'تمام نشست‌های کاربر شماره ' . $user_id . ' توسط مدیر قطع شد.' );
			return array( 'ok' => true, 'message' => 'تمام نشست‌های کاربر قطع شد.' );
		}

		$killed = 0;
		foreach ( get_users( array( 'fields' => 'ID', 'number' => 200 ) ) as $uid ) {
			$uid = (int) $uid;
			if ( $uid === $me ) {
				WP_Session_Tokens::get_instance( $uid )->destroy_others( wp_get_session_token() );
			} else {
				WP_Session_Tokens::get_instance( $uid )->destroy_all();
				delete_user_meta( $uid, '_god_sec_session_scopes' );
			}
			$killed++;
		}
		God_Seo_Security_Data::log_event( 'sessions_killed_all', 'high', 'قطع اضطراری نشست سایر کاربران انجام شد (' . $killed . ' حساب).' );
		return array( 'ok' => true, 'message' => 'نشست سایر کاربران (به‌جز نشست فعلی شما) قطع شد.' );
	}

	/* ==================================================================
	 * Dedicated Staff Links CRUD, Magic Consumption & Scope Guard
	 * ================================================================== */

	/**
	 * Create a new dedicated staff login portal OR time-limited magic access link.
	 *
	 * @param array $args Configuration options.
	 * @return array{ok:bool,message:string,url?:string,id?:int,mode?:string}
	 */
	public static function create_staff_link( $args ) {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();

		$mode  = isset( $args['link_mode'] ) && 'magic_access' === $args['link_mode'] ? 'magic_access' : 'login_portal';
		$label = trim( sanitize_text_field( (string) ( isset( $args['label'] ) ? $args['label'] : '' ) ) );
		if ( '' === $label ) {
			return array( 'ok' => false, 'message' => 'عنوان/برچسب لینک اختصاصی کارکنان الزامی است.' );
		}

		$user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : 0;
		if ( $user_id > 0 && ! get_user_by( 'id', $user_id ) ) {
			return array( 'ok' => false, 'message' => 'کاربر انتخاب‌شده وجود ندارد.' );
		}
		if ( 'magic_access' === $mode && $user_id <= 0 ) {
			return array( 'ok' => false, 'message' => 'برای لینک ورود یک‌کلیکی (Magic Access) انتخاب کاربر هدف الزامی است.' );
		}

		$roles_raw = isset( $args['allowed_roles'] ) ? $args['allowed_roles'] : array();
		if ( is_string( $roles_raw ) ) {
			$roles_raw = preg_split( '/[\s,،]+/', $roles_raw );
		}
		$allowed_roles = implode( ',', array_values( array_filter( array_map( 'sanitize_key', (array) $roles_raw ) ) ) );

		$pages_raw = isset( $args['allowed_pages'] ) ? $args['allowed_pages'] : array();
		if ( is_string( $pages_raw ) ) {
			$pages_raw = preg_split( '/[\s,،]+/', $pages_raw );
		}
		$allowed_pages = implode( ',', array_values( array_filter( array_map( 'sanitize_key', (array) $pages_raw ) ) ) );

		// Validate IP/CIDR restrictions line-by-line.
		$ips_raw = isset( $args['allowed_ips'] ) ? (string) $args['allowed_ips'] : '';
		$ips_arr = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $ips_raw ) ) );
		foreach ( $ips_arr as $ip_line ) {
			if ( ! God_Seo_Security_Data::is_valid_ip_or_cidr( $ip_line ) ) {
				return array( 'ok' => false, 'message' => 'آی‌پی یا رنج CIDR مجاز نامعتبر است: ' . $ip_line );
			}
		}

		// Validate internal admin redirect path (open-redirect safe!).
		$redirect = isset( $args['redirect_to'] ) ? trim( sanitize_text_field( (string) $args['redirect_to'] ) ) : '';
		if ( '' !== $redirect ) {
			if ( 0 === strpos( $redirect, '//' ) ) {
				$redirect = '';
			} elseif ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $redirect ) ) {
				$parsed   = wp_parse_url( $redirect );
				$redirect = '';
				if ( is_array( $parsed ) && in_array( strtolower( (string) ( $parsed['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
					$own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
					$dst_host = strtolower( (string) ( $parsed['host'] ?? '' ) );
					if ( '' === $dst_host || $dst_host === $own_host ) {
						$redirect = isset( $parsed['path'] ) ? basename( $parsed['path'] ) . ( isset( $parsed['query'] ) ? '?' . $parsed['query'] : '' ) : '';
					}
				}
			} else {
				$redirect = ltrim( $redirect, '/' );
				$redirect = preg_replace( '/^wp-admin\//i', '', $redirect );
			}
		}

		$hours      = isset( $args['expires_hours'] ) ? max( 0, (int) $args['expires_hours'] ) : 24;
		$expires_at = $hours > 0 ? gmdate( 'Y-m-d H:i:s', time() + ( $hours * HOUR_IN_SECONDS ) ) : null;
		$max_uses   = isset( $args['max_uses'] ) ? max( 0, (int) $args['max_uses'] ) : ( 'magic_access' === $mode ? 1 : 0 );

		$s      = God_Seo_Security_Data::settings();
		$prefix = trim( (string) $s['staff_portal_prefix'], '/' ) ?: 'god-staff';
		$table  = $wpdb->prefix . 'god_seo_staff_links';

		if ( 'magic_access' === $mode ) {
			$raw_secret = bin2hex( random_bytes( 20 ) );
			$token_hash = hash( 'sha256', $raw_secret );
			$token_hint = substr( $raw_secret, 0, 8 ) . '…';
			$slug       = '';
			$public_url = home_url( '/' . $prefix . '/access/' . $raw_secret );
		} else {
			$slug = isset( $args['slug'] ) ? sanitize_title( (string) $args['slug'] ) : '';
			if ( '' === $slug ) {
				$slug = 'team-' . strtolower( wp_generate_password( 8, false, false ) );
			}
			$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug ) );
			if ( $exists > 0 ) {
				return array( 'ok' => false, 'message' => 'این نامک (Slug) لینک قبلاً استفاده شده است.' );
			}
			$token_hash = hash( 'sha256', 'portal:' . $slug . ':' . wp_generate_password( 16, false, false ) );
			$token_hint = '/' . $prefix . '/' . $slug;
			$public_url = home_url( '/' . $prefix . '/' . $slug );
		}

		$ins = $wpdb->insert(
			$table,
			array(
				'label'         => mb_substr( $label, 0, 120, 'UTF-8' ),
				'link_mode'     => $mode,
				'slug'          => mb_substr( $slug, 0, 64, 'UTF-8' ),
				'token_hash'    => $token_hash,
				'token_hint'    => mb_substr( $token_hint, 0, 120, 'UTF-8' ),
				'user_id'       => $user_id,
				'allowed_roles' => $allowed_roles,
				'allowed_ips'   => implode( "\n", $ips_arr ),
				'allowed_pages' => $allowed_pages,
				'redirect_to'   => $redirect,
				'max_uses'      => $max_uses,
				'uses_count'    => 0,
				'status'        => 'active',
				'expires_at'    => $expires_at,
				'created_by'    => get_current_user_id(),
				'created_at'    => current_time( 'mysql', true ),
			)
		);

		$id = (int) $wpdb->insert_id;
		if ( false === $ins || $id <= 0 ) {
			return array( 'ok' => false, 'message' => 'خطا در ذخیره‌سازی لینک اختصاصی در پایگاه‌داده.' );
		}
		God_Seo_Security_Data::log_event(
			'staff_link_created',
			'low',
			sprintf( 'لینک اختصاصی کارکنان ساخته شد: %s (%s)', $label, $mode ),
			array( 'meta' => array( 'link_id' => $id, 'mode' => $mode ) )
		);

		return array(
			'ok'      => true,
			'id'      => $id,
			'mode'    => $mode,
			'url'     => $public_url,
			'message' => 'لینک اختصاصی کارکنان ایجاد شد (مخفی‌ماندن کلید امنیتی را حفظ کنید).',
		);
	}

	/**
	 * Pause/resume or permanently revoke a staff link.
	 *
	 * @param int    $id     Link row ID.
	 * @param string $action 'toggle'|'revoke'.
	 * @return array{ok:bool,message:string}
	 */
	public static function mutate_staff_link( $id, $action ) {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$table = $wpdb->prefix . 'god_seo_staff_links';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", (int) $id ), ARRAY_A );
		if ( ! $row ) {
			return array( 'ok' => false, 'message' => 'لینک مورد نظر پیدا نشد.' );
		}
		if ( 'revoke' === $action ) {
			$wpdb->update( $table, array( 'status' => 'revoked' ), array( 'id' => (int) $id ) );
			God_Seo_Security_Data::log_event( 'staff_link_revoked', 'medium', 'لینک اختصاصی لغو دائمی شد: ' . $row['label'] );
			return array( 'ok' => true, 'message' => 'لینک اختصاصی به صورت دائمی لغو شد.' );
		}
		if ( 'revoked' === $row['status'] ) {
			return array( 'ok' => false, 'message' => 'لینک لغوشده قابل فعال‌سازی مجدد نیست.' );
		}
		$next = ( 'active' === $row['status'] ) ? 'paused' : 'active';
		$wpdb->update( $table, array( 'status' => $next ), array( 'id' => (int) $id ) );
		return array( 'ok' => true, 'message' => 'active' === $next ? 'لینک فعال شد.' : 'لینک موقتاً متوقف شد.' );
	}

	/**
	 * Fetch a staff link by portal slug cleanly.
	 *
	 * @param string $slug Portal slug.
	 * @return array|null
	 */
	public static function get_portal_by_slug( $slug ) {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return null;
		}
		$table = $wpdb->prefix . 'god_seo_staff_links';
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE link_mode = 'login_portal' AND slug = %s LIMIT 1", $slug ), ARRAY_A );
	}

	/**
	 * Check common validity constraints on a staff link row (status, expiry, max_uses, IP CIDR).
	 *
	 * @param array  $link      Staff link DB row.
	 * @param string $client_ip Client IP.
	 * @return true|WP_Error
	 */
	public static function check_link_constraints( $link, $client_ip ) {
		if ( ! is_array( $link ) || empty( $link['id'] ) ) {
			return new WP_Error( 'god_sec_link_missing', 'این لینک اختصاصی نامعتبر است.' );
		}
		if ( 'active' !== $link['status'] ) {
			return new WP_Error( 'god_sec_link_inactive', 'این لینک اختصاصی غیرفعال یا لغو شده است.' );
		}
		if ( ! empty( $link['expires_at'] ) && strtotime( $link['expires_at'] . ' UTC' ) <= time() ) {
			return new WP_Error( 'god_sec_link_expired', 'اعتبار زمانی این لینک اختصاصی به پایان رسیده است.' );
		}
		if ( (int) $link['max_uses'] > 0 && (int) $link['uses_count'] >= (int) $link['max_uses'] ) {
			return new WP_Error( 'god_sec_link_exhausted', 'سقف مجاز استفاده از این لینک اختصاصی تکمیل شده است.' );
		}
		if ( ! empty( $link['allowed_ips'] ) ) {
			$allowed_list = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $link['allowed_ips'] ) ) );
			if ( ! empty( $allowed_list ) ) {
				$matched = false;
				foreach ( $allowed_list as $cidr ) {
					if ( God_Seo_Security_Firewall::ip_in_cidr( $client_ip, $cidr ) ) {
						$matched = true;
						break;
					}
				}
				if ( ! $matched ) {
					return new WP_Error( 'god_sec_link_ip', 'آی‌پی شما (' . $client_ip . ') مجاز به استفاده از این لینک اختصاصی نیست.' );
				}
			}
		}
		return true;
	}

	/**
	 * Validate credentials against a dedicated Staff Portal link's user/role restrictions.
	 *
	 * @param array   $link      Staff link row.
	 * @param WP_User $user      Authenticated WP_User.
	 * @param string  $client_ip Client IP.
	 * @return true|WP_Error
	 */
	public static function validate_staff_portal_user( $link, $user, $client_ip ) {
		$ok = self::check_link_constraints( $link, $client_ip );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'god_sec_user_invalid', 'کاربر معتبر نیست.' );
		}
		if ( (int) $link['user_id'] > 0 && (int) $user->ID !== (int) $link['user_id'] ) {
			return new WP_Error( 'god_sec_user_mismatch', 'این لینک اختصاصی فقط برای کاربر تعیین‌شده فعال است.' );
		}
		if ( ! empty( $link['allowed_roles'] ) ) {
			$allowed_roles = array_filter( array_map( 'trim', explode( ',', (string) $link['allowed_roles'] ) ) );
			if ( ! empty( $allowed_roles ) && ! array_intersect( (array) $user->roles, $allowed_roles ) ) {
				return new WP_Error( 'god_sec_role_mismatch', 'نقش کاربری شما اجازه ورود از طریق این لینک پنل کارکنان را ندارد.' );
			}
		}
		return true;
	}

	/**
	 * Atomically consume a Magic Staff Access token and log user in (or return details in test mode).
	 *
	 * @param string $raw_token       Plaintext URL token.
	 * @param string $client_ip       Client IP.
	 * @param bool   $set_auth_cookie Issue real auth cookies / set current user (set false only if inspecting externally).
	 * @return array|WP_Error
	 */
	public static function consume_magic_token( $raw_token, $client_ip, $set_auth_cookie = true ) {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();

		$raw_token = trim( (string) $raw_token );
		if ( '' === $raw_token || strlen( $raw_token ) < 24 ) {
			return new WP_Error( 'god_sec_magic_invalid', 'توکن لینک اختصاصی نامعتبر است.' );
		}

		$hash  = hash( 'sha256', $raw_token );
		$table = $wpdb->prefix . 'god_seo_staff_links';
		$link  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE link_mode = 'magic_access' AND token_hash = %s LIMIT 1", $hash ), ARRAY_A );
		if ( ! $link ) {
			God_Seo_Security_Data::log_event( 'staff_link_invalid', 'high', 'تلاش برای استفاده از لینک اختصاصی نامعتبر یا جعلی.', array( 'ip' => $client_ip ) );
			return new WP_Error( 'god_sec_magic_not_found', 'لینک اختصاصی یافت نشد یا منقضی شده است.' );
		}

		$ok = self::check_link_constraints( $link, $client_ip );
		if ( is_wp_error( $ok ) ) {
			God_Seo_Security_Data::log_event( 'staff_link_denied', 'high', $ok->get_error_message(), array( 'ip' => $client_ip, 'meta' => array( 'link_id' => $link['id'] ) ) );
			return $ok;
		}

		$user = get_user_by( 'id', (int) $link['user_id'] );
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'god_sec_user_missing', 'حساب کاربری متصل به این لینک پیدا نشد.' );
		}

		// Atomic consume: race-safe update guaranteeing max_uses cannot be exceeded concurrently.
		$now_utc  = gmdate( 'Y-m-d H:i:s' );
		$safe_ip  = God_Seo_Security_Loader::format_ip_for_log( $client_ip );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated  = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET uses_count = uses_count + 1, last_used_at = %s, last_ip = %s
				 WHERE id = %d AND status = 'active'
				 AND (expires_at IS NULL OR expires_at > %s)
				 AND (max_uses = 0 OR uses_count < max_uses)",
				$now_utc,
				$safe_ip,
				(int) $link['id'],
				$now_utc
			)
		);

		if ( 1 !== (int) $updated ) {
			return new WP_Error( 'god_sec_link_exhausted', 'این لینک اختصاصی قبلاً مصرف شده یا منقضی شده است.' );
		}

		$session_token = self::issue_staff_session( $user, $link, $client_ip, $set_auth_cookie );

		return array(
			'ok'            => true,
			'user'          => $user,
			'link'          => $link,
			'session_token' => $session_token,
			'redirect_to'   => self::resolve_staff_redirect( $link ),
		);
	}

	/**
	 * Consume portal login hit atomically, log audit event, bind session scope and optionally issue WP auth cookie.
	 *
	 * @param WP_User $user            Authenticated user.
	 * @param array   $link            Staff link row.
	 * @param string  $client_ip       Client IP.
	 * @param bool    $set_auth_cookie Issue HTTP cookies via wp_set_auth_cookie().
	 * @return string|WP_Error Created session token or WP_Error when portal max_uses/expiry is exhausted.
	 */
	public static function issue_staff_session( $user, $link, $client_ip, $set_auth_cookie = true ) {
		global $wpdb;

		// Atomically consume login_portal usage quota BEFORE issuing any session cookies.
		if ( 'login_portal' === $link['link_mode'] ) {
			$table   = $wpdb->prefix . 'god_seo_staff_links';
			$now_utc = gmdate( 'Y-m-d H:i:s' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET uses_count = uses_count + 1, last_used_at = %s, last_ip = %s
					 WHERE id = %d AND status = 'active'
					 AND (expires_at IS NULL OR expires_at > %s)
					 AND (max_uses = 0 OR uses_count < max_uses)",
					$now_utc,
					God_Seo_Security_Loader::format_ip_for_log( $client_ip ),
					(int) $link['id'],
					$now_utc
				)
			);
			if ( 1 !== (int) $updated ) {
				return new WP_Error( 'god_sec_link_exhausted', 'سقف مجاز استفاده یا اعتبار زمانی این لینک اختصاصی به پایان رسیده است.' );
			}
		}

		$session_token = '';

		// Record scoped page permissions on the newly generated WP session token cleanly.
		if ( $set_auth_cookie ) {
			$logged_hook = function ( $logged_in_cookie, $expire, $expiration, $user_id, $scheme, $token ) use ( &$session_token ) {
				$session_token = (string) $token;
			};
			add_action( 'set_logged_in_cookie', $logged_hook, 10, 6 );
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, false );
			remove_action( 'set_logged_in_cookie', $logged_hook, 10 );
			do_action( 'wp_login', $user->user_login, $user );
		} else {
			$session_token = wp_generate_password( 24, false, false );
		}

		if ( ! empty( $link['allowed_pages'] ) && '' !== $session_token ) {
			$scopes = get_user_meta( $user->ID, '_god_sec_session_scopes', true );
			$scopes = is_array( $scopes ) ? $scopes : array();
			// Prune old expired scopes before storing new one.
			$now = time();
			foreach ( $scopes as $k => $sc ) {
				if ( empty( $sc['expires'] ) || (int) $sc['expires'] < $now ) {
					unset( $scopes[ $k ] );
				}
			}
			$scopes[ hash( 'sha256', $session_token ) ] = array(
				'link_id' => (int) $link['id'],
				'pages'   => array_filter( array_map( 'trim', explode( ',', (string) $link['allowed_pages'] ) ) ),
				'expires' => time() + ( 2 * DAY_IN_SECONDS ),
			);
			update_user_meta( $user->ID, '_god_sec_session_scopes', array_slice( $scopes, -10, 10, true ) );
		}

		God_Seo_Security_Data::log_event(
			'staff_link',
			'low',
			sprintf( 'ورود پرسنل از لینک اختصاصی «%s»', $link['label'] ),
			array(
				'ip'       => $client_ip,
				'username' => $user->user_login,
				'meta'     => array( 'link_id' => (int) $link['id'], 'mode' => $link['link_mode'] ),
			)
		);

		return $session_token;
	}

	/**
	 * Build a validated internal wp-admin redirect target for a staff link.
	 *
	 * @param array $link Staff link row.
	 * @return string Safe wp-admin URL.
	 */
	public static function resolve_staff_redirect( $link ) {
		$raw = ! empty( $link['redirect_to'] ) ? trim( (string) $link['redirect_to'] ) : '';
		if ( '' === $raw ) {
			return admin_url();
		}
		// Reject scheme-bearing or protocol-relative external redirects BEFORE stripping slashes.
		if ( 0 === strpos( $raw, '//' ) || preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $raw ) || false !== strpos( $raw, '://' ) ) {
			return admin_url();
		}
		$target = ltrim( $raw, '/' );
		return '' === $target ? admin_url() : admin_url( $target );
	}

	/**
	 * Check whether an admin screen request fits a staff link's allowed workspace scopes.
	 *
	 * @param string[] $allowed_pages Scopes: posts|products|orders|seo|media|comments|profile.
	 * @param string   $pagenow       Current admin PHP file (e.g. edit.php, users.php).
	 * @param array    $get           Query parameters ($_GET).
	 * @return bool
	 */
	public static function is_admin_request_in_scope( $allowed_pages, $pagenow, $get = array() ) {
		if ( empty( $allowed_pages ) ) {
			return true;
		}
		$pagenow = (string) $pagenow;
		// Always allow core dashboard home, ajax (validated separately), and async-upload.
		if ( in_array( $pagenow, array( 'index.php', 'admin-ajax.php', 'async-upload.php' ), true ) ) {
			return true;
		}
		$pt = isset( $get['post_type'] ) ? sanitize_key( (string) $get['post_type'] ) : '';
		if ( '' === $pt && 'post.php' === $pagenow && ! empty( $get['post'] ) && function_exists( 'get_post_type' ) ) {
			$pt = (string) get_post_type( (int) $get['post'] );
		}
		if ( '' === $pt ) {
			$pt = 'post';
		}
		$page = isset( $get['page'] ) ? sanitize_key( (string) $get['page'] ) : '';

		foreach ( $allowed_pages as $scope ) {
			if ( 'posts' === $scope && in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php', 'edit-tags.php', 'term.php' ), true ) && 'product' !== $pt && 'shop_order' !== $pt ) {
				return true;
			}
			if ( 'products' === $scope && in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php', 'edit-tags.php', 'term.php' ), true ) && 'product' === $pt ) {
				return true;
			}
			if ( 'orders' === $scope && ( ( in_array( $pagenow, array( 'edit.php', 'post.php' ), true ) && 'shop_order' === $pt ) || ( 'admin.php' === $pagenow && 0 === strpos( $page, 'wc-' ) ) ) ) {
				return true;
			}
			if ( 'seo' === $scope && 'admin.php' === $pagenow && 0 === strpos( $page, 'god-seo' ) ) {
				return true;
			}
			if ( 'media' === $scope && in_array( $pagenow, array( 'upload.php', 'media-new.php' ), true ) ) {
				return true;
			}
			if ( 'comments' === $scope && in_array( $pagenow, array( 'edit-comments.php', 'comment.php' ), true ) ) {
				return true;
			}
			if ( 'profile' === $scope && 'profile.php' === $pagenow ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolve current user's active session allowed scopes (empty array if unrestricted).
	 *
	 * @return string[]
	 */
	private static function get_current_session_scopes() {
		if ( ! is_user_logged_in() || God_Seo_Security_Loader::is_safe_mode() ) {
			return array();
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['staff_enforce_page_scope'] ) ) {
			return array();
		}
		$token = wp_get_session_token();
		if ( '' === (string) $token ) {
			return array();
		}
		$scopes = get_user_meta( get_current_user_id(), '_god_sec_session_scopes', true );
		if ( ! is_array( $scopes ) ) {
			return array();
		}
		$hash = hash( 'sha256', $token );
		if ( empty( $scopes[ $hash ]['pages'] ) || ! is_array( $scopes[ $hash ]['pages'] ) ) {
			return array();
		}
		if ( ! empty( $scopes[ $hash ]['expires'] ) && (int) $scopes[ $hash ]['expires'] < time() ) {
			return array();
		}
		return $scopes[ $hash ]['pages'];
	}

	/**
	 * Enforce active session scope on wp-admin (and admin-ajax) requests signed in via a scoped staff link.
	 */
	public static function enforce_active_session_scope() {
		$pages = self::get_current_session_scopes();
		if ( empty( $pages ) ) {
			return;
		}
		if ( wp_doing_ajax() ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$action      = ( isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			$safe_common = array( 'heartbeat', 'closed-postboxes', 'hidden-columns', 'meta-box-order', 'wp-remove-post-lock', 'god_seo_collect' );
			$allowed     = in_array( $action, $safe_common, true )
				|| ( 0 === strpos( $action, 'god_seo_' ) && in_array( 'seo', $pages, true ) )
				|| ( in_array( $action, array( 'query-attachments', 'upload-attachment', 'image-editor' ), true ) && ( in_array( 'media', $pages, true ) || in_array( 'posts', $pages, true ) || in_array( 'products', $pages, true ) ) );
			if ( ! $allowed ) {
				wp_send_json_error( array( 'message' => 'دسترسی محدودشده پرسنل اجازه اجرای این اکشن AJAX را ندارد.' ), 403 );
			}
			return;
		}

		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::is_admin_request_in_scope( $pages, $pagenow, $_GET ) ) {
			God_Seo_Security_Data::log_event(
				'staff_scope_block',
				'medium',
				'نشست محدودشده لینک اختصاصی قصد دسترسی به صفحه غیرمجاز داشت: ' . $pagenow,
				array( 'username' => wp_get_current_user()->user_login )
			);
			wp_die( 'این نشست با لینک اختصاصی پنل کارکنان محدود شده است و اجازه دسترسی به این بخش از پیشخوان را ندارد.', 'دسترسی محدودشده', array( 'response' => 403 ) );
		}
	}

	/**
	 * Enforce active staff session scope on REST API routes so restricted staff tokens
	 * cannot bypass allowed_pages rules via /wp-json/.
	 *
	 * @param mixed           $result  Pre-dispatch result.
	 * @param WP_REST_Server  $server  REST server.
	 * @param WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public static function enforce_rest_session_scope( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}
		$pages = self::get_current_session_scopes();
		if ( empty( $pages ) || ! ( $request instanceof WP_REST_Request ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		if ( '/' === $route || '' === $route || 0 === strpos( $route, '/god-seo/v1/growth/collect' ) ) {
			return $result;
		}
		if ( 0 === strpos( $route, '/god-seo/' ) ) {
			if ( in_array( 'seo', $pages, true ) ) {
				return $result;
			}
			return new WP_Error( 'god_sec_scope_denied', 'نشست محدودشده اجازه دسترسی به مسیرهای REST این بخش را ندارد.', array( 'status' => 403 ) );
		}
		if ( preg_match( '#^/wp/v2/(?:settings|plugins|themes)(?:/|$)#', $route ) || preg_match( '#^/wp/v2/users(?!/me(?:$|\?))#', $route ) ) {
			return new WP_Error( 'god_sec_scope_denied', 'نشست محدودشده اجازه دسترسی به تنظیمات یا کاربران وردپرس را ندارد.', array( 'status' => 403 ) );
		}
		if ( 0 === strpos( $route, '/wp/v2/media' ) && ! ( in_array( 'media', $pages, true ) || in_array( 'posts', $pages, true ) || in_array( 'products', $pages, true ) ) ) {
			return new WP_Error( 'god_sec_scope_denied', 'دسترسی REST به رسانه در این نشست محدود شده است.', array( 'status' => 403 ) );
		}
		if ( 0 === strpos( $route, '/wp/v2/comments' ) && ! in_array( 'comments', $pages, true ) ) {
			return new WP_Error( 'god_sec_scope_denied', 'دسترسی REST به دیدگاه‌ها در این نشست محدود شده است.', array( 'status' => 403 ) );
		}
		if ( preg_match( '#^/wc/(?:v[1-3]|store)/products#', $route ) && ! in_array( 'products', $pages, true ) ) {
			return new WP_Error( 'god_sec_scope_denied', 'دسترسی REST به محصولات در این نشست محدود شده است.', array( 'status' => 403 ) );
		}
		if ( preg_match( '#^/wc/(?:v[1-3])/orders#', $route ) && ! in_array( 'orders', $pages, true ) ) {
			return new WP_Error( 'god_sec_scope_denied', 'دسترسی REST به سفارش‌ها در این نشست محدود شده است.', array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Handle HTTP GET request to a one-click Staff Magic Link (/god-staff/access/{token}).
	 *
	 * @param string $raw_token Plaintext token segment.
	 */
	private static function handle_http_magic_link( $raw_token ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );

		$ip  = God_Seo_Security_Loader::client_ip();
		$res = self::consume_magic_token( $raw_token, $ip, true );
		if ( is_wp_error( $res ) ) {
			God_Seo_Security_Firewall::terminate_blocked_request( 403, 'لینک اختصاصی نامعتبر یا منقضی', $res->get_error_message() );
		}
		wp_safe_redirect( $res['redirect_to'] );
		exit;
	}

	/**
	 * Render and authenticate dedicated RTL Staff Login Portal (/god-staff/{slug}).
	 *
	 * @param string $slug Portal slug.
	 */
	private static function handle_http_staff_portal( $slug ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		God_Seo_Security_Firewall::send_security_headers();

		$ip   = God_Seo_Security_Loader::client_ip();
		$link = self::get_portal_by_slug( $slug );
		$ok   = self::check_link_constraints( $link, $ip );
		if ( is_wp_error( $ok ) ) {
			God_Seo_Security_Firewall::terminate_blocked_request( 403, 'دسترسی به پنل اختصاصی مجاز نیست', $ok->get_error_message() );
		}

		$error_msg = '';
		$rem       = self::lockout_remaining( $ip );
		if ( $rem > 0 ) {
			$error_msg = sprintf( 'دسترسی ورود شما به دلیل تلاش‌های ناموفق به مدت %d دقیقه مسدود است.', max( 1, (int) ceil( $rem / 60 ) ) );
		} elseif ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET' ) ) { // phpcs:ignore
			// phpcs:ignore WordPress.Security.NonceVerification
			if ( isset( $_POST['god_sec_staff_hp'] ) && '' !== trim( (string) $_POST['god_sec_staff_hp'] ) ) {
				God_Seo_Security_Data::log_event( 'staff_honeypot', 'high', 'ربات تله مخفی پورتال کارکنان را پر کرد.', array( 'ip' => $ip ) );
				self::apply_lockout( $ip, 'ربات تله پورتال کارکنان' );
				$error_msg = 'تلاش خودکار مسدود شد.';
			} else {
				$nonce = isset( $_POST['god_sec_staff_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['god_sec_staff_nonce'] ) ) : '';
				if ( ! wp_verify_nonce( $nonce, 'god_sec_staff_login_' . $link['id'] ) ) {
					$error_msg = 'نشست امنیتی فرم منقضی شده است؛ لطفاً دوباره تلاش کنید.';
				} else {
					$user_input = isset( $_POST['staff_user'] ) ? sanitize_text_field( wp_unslash( $_POST['staff_user'] ) ) : '';
					$pass_input = isset( $_POST['staff_pass'] ) ? (string) wp_unslash( $_POST['staff_pass'] ) : ''; // phpcs:ignore
					$auth       = wp_authenticate( $user_input, $pass_input );
					if ( is_wp_error( $auth ) ) {
						$error_msg = wp_strip_all_tags( $auth->get_error_message() );
					} else {
						$allowed = self::validate_staff_portal_user( $link, $auth, $ip );
						if ( is_wp_error( $allowed ) ) {
							God_Seo_Security_Data::log_event( 'staff_portal_denied', 'high', $allowed->get_error_message(), array( 'ip' => $ip, 'username' => $auth->user_login ) );
							$error_msg = $allowed->get_error_message();
						} else {
							$issued = self::issue_staff_session( $auth, $link, $ip, true );
							if ( is_wp_error( $issued ) ) {
								$error_msg = $issued->get_error_message();
							} else {
								wp_safe_redirect( self::resolve_staff_redirect( $link ) );
								exit;
							}
						}
					}
				}
			}
		}

		self::render_staff_portal_html( $link, $error_msg );
		exit;
	}

	/**
	 * Output clean RTL branded HTML portal login screen for staff members.
	 *
	 * @param array  $link      Staff link record.
	 * @param string $error_msg Optional validation error message.
	 */
	private static function render_staff_portal_html( $link, $error_msg = '' ) {
		$s     = God_Seo_Security_Data::settings();
		$title = ! empty( $link['label'] ) ? $link['label'] : $s['staff_portal_title'];
		$icon  = God_Seo_Helper::brand( 'security', 'icon-64' );
		?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<meta name="robots" content="noindex,nofollow,noarchive" />
<title><?php echo esc_html( $title . ' — ' . get_bloginfo( 'name' ) ); ?></title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:radial-gradient(circle at top,#0c3523,#050c18);font-family:Vazirmatn,Tahoma,sans-serif;color:#0f172a}
.card{width:100%;max-width:420px;background:#fff;border-radius:16px;padding:28px;box-shadow:0 24px 60px rgba(0,0,0,.35);border:1px solid #d1fae5}
.head{display:flex;align-items:center;gap:14px;margin-bottom:18px}
.head img{width:48px;height:48px;border-radius:10px}
h1{margin:0;font-size:18px;line-height:1.5}
.sub{margin:2px 0 0;color:#475569;font-size:12px}
.err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:13px;line-height:1.7}
label{display:block;font-size:13px;font-weight:700;margin-bottom:6px;color:#1e293b}
input[type=text],input[type=password]{width:100%;box-sizing:border-box;min-height:44px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;margin-bottom:14px}
button{width:100%;min-height:46px;border:0;border-radius:9px;background:#167443;color:#fff;font-size:14px;font-weight:700;cursor:pointer}
button:hover{background:#125d36}
.meta{margin-top:16px;padding-top:12px;border-top:1px solid #e2e8f0;font-size:11.5px;color:#64748b;text-align:center}
</style>
</head>
<body>
<main class="card">
	<div class="head">
		<img src="<?php echo esc_url( $icon ); ?>" alt="GOD Security" width="48" height="48" />
		<div>
			<h1><?php echo esc_html( $title ); ?></h1>
			<p class="sub"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> — درگاه امن کارکنان</p>
		</div>
	</div>
	<?php if ( '' !== $error_msg ) : ?>
		<div class="err" role="alert"><?php echo esc_html( $error_msg ); ?></div>
	<?php endif; ?>
	<form method="post" action="">
		<?php wp_nonce_field( 'god_sec_staff_login_' . $link['id'], 'god_sec_staff_nonce' ); ?>
		<p style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;" aria-hidden="true"><label>وب‌سایت<input type="text" name="god_sec_staff_hp" value="" tabindex="-1" autocomplete="off" /></label></p>
		<label for="staff_user">نام کاربری یا ایمیل سازمانی</label>
		<input type="text" id="staff_user" name="staff_user" autocomplete="username" required dir="ltr" />
		<label for="staff_pass">رمز عبور</label>
		<input type="password" id="staff_pass" name="staff_pass" autocomplete="current-password" required dir="ltr" />
		<?php if ( class_exists( 'God_Seo_Security_Totp' ) && ! empty( $s['totp_enabled'] ) ) : ?>
			<label for="god_sec_totp">کد ۲مرحله‌ای (در صورت فعال‌بودن برای حساب)</label>
			<input type="text" id="god_sec_totp" name="god_sec_totp" inputmode="numeric" autocomplete="one-time-code" dir="ltr" placeholder="مثلاً 123456 یا کد پشتیبان" />
		<?php endif; ?>
		<button type="submit" name="god_sec_staff_portal_submit" value="1">ورود امن به پنل کارکنان</button>
	</form>
	<div class="meta">محافظت‌شده توسط <strong>GOD Security</strong> · نشست‌های مشکوک و آی‌پی‌ها پایش می‌شوند</div>
</main>
</body>
</html>
		<?php
	}
}
