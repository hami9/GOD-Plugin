<?php
/**
 * GOD Security — Multi-Provider CAPTCHA, AIOS 6G .htaccess, User Enum, Copy Protection, Maintenance & DB Hardening.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Hardening_Pro {

	const HTACCESS_MARKER = 'GOD-SEO-SECURITY';
	const HTACCESS_BACKUP = 'god_seo_sec_htaccess_backup';

	/**
	 * Track verified CAPTCHA tokens within the current request lifecycle to prevent double-verification.
	 *
	 * @var array<string,bool>
	 */
	private static $verified_contexts = array();

	/**
	 * Boot all AIOS+ parity hardening hooks.
	 */
	public static function boot() {
		$s = God_Seo_Security_Data::settings();

		// 1. Multi-provider CAPTCHA across WP & WooCommerce forms.
		self::boot_captcha_hooks( $s );

		// 2. User enumeration protection (oEmbed author leak; ?author=N is enforced with threat scoring in God_Seo_Security_Firewall).
		if ( ! empty( $s['disable_user_enumeration'] ) ) {
			add_filter( 'oembed_response_data', array( __CLASS__, 'strip_oembed_author' ), 10, 4 );
		}

		// 3. Comment SPAM protection & auto-ban.
		if ( ! empty( $s['comment_spam_shield'] ) ) {
			add_action( 'comment_form_after_fields', array( __CLASS__, 'render_comment_honeypot' ) );
			add_filter( 'preprocess_comment', array( __CLASS__, 'inspect_comment_submission' ), 1 );
		}

		// 4. Cookie-Based Brute-Force gate.
		if ( ! empty( $s['cookie_brute_force_enabled'] ) && '' !== (string) $s['cookie_brute_force_secret'] ) {
			add_action( 'init', array( __CLASS__, 'enforce_cookie_brute_force' ), 0 );
		}

		// 5. Maintenance Mode (HTTP 503).
		if ( ! empty( $s['maintenance_mode_enabled'] ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'serve_maintenance_page' ), 0 );
		}

		// 6. Frontend Copy Protection.
		if ( ! empty( $s['copy_protection_enabled'] ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'render_copy_protection_js' ), 99 );
		}

		// 7. Auto-delete readme.html / license.txt on WP core/plugin updates.
		if ( ! empty( $s['auto_delete_readme'] ) ) {
			add_action( 'upgrader_process_complete', array( __CLASS__, 'delete_wp_meta_files' ) );
		}

		// 8. Reject unsafe outbound URLs cleanly via HTTP API.
		if ( ! empty( $s['upgrade_unsafe_http'] ) ) {
			add_filter( 'http_request_args', array( __CLASS__, 'harden_http_request_args' ), 10, 2 );
		}
	}

	/* ==================================================================
	 * 1. Multi-Provider CAPTCHA (Math / Cloudflare Turnstile / reCAPTCHA)
	 * ================================================================== */

	/**
	 * Register form + verification hooks for selected CAPTCHA provider and placements.
	 *
	 * @param array $s Security settings.
	 */
	private static function boot_captcha_hooks( $s ) {
		$provider = isset( $s['captcha_provider'] ) ? (string) $s['captcha_provider'] : 'off';
		if ( 'off' === $provider && empty( $s['login_math_captcha'] ) ) {
			return;
		}
		if ( 'off' === $provider && ! empty( $s['login_math_captcha'] ) ) {
			$provider = 'math';
		}

		// Register form.
		if ( ! empty( $s['captcha_on_register'] ) ) {
			add_action( 'register_form', array( __CLASS__, 'render_register_captcha' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'verify_register_captcha' ), 10, 3 );
		}

		// Lost password form.
		if ( ! empty( $s['captcha_on_lostpassword'] ) ) {
			add_action( 'lostpassword_form', array( __CLASS__, 'render_lostpassword_captcha' ) );
			add_action( 'lostpassword_post', array( __CLASS__, 'verify_lostpassword_captcha' ), 10, 1 );
		}

		// Comments form.
		if ( ! empty( $s['captcha_on_comments'] ) ) {
			add_action( 'comment_form_after_fields', array( __CLASS__, 'render_comment_captcha' ) );
			add_filter( 'preprocess_comment', array( __CLASS__, 'verify_comment_captcha' ), 2 );
		}

		// WooCommerce Login / Register / Lost Password / Checkout.
		if ( ! empty( $s['captcha_on_wc_login'] ) ) {
			add_action( 'woocommerce_login_form', array( __CLASS__, 'render_wc_login_captcha' ) );
		}
		if ( ! empty( $s['captcha_on_wc_register'] ) ) {
			add_action( 'woocommerce_register_form', array( __CLASS__, 'render_wc_register_captcha' ) );
			add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'verify_wc_register_captcha' ), 10, 4 );
		}
		if ( ! empty( $s['captcha_on_wc_checkout'] ) ) {
			add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render_wc_checkout_captcha' ) );
			add_action( 'woocommerce_checkout_process', array( __CLASS__, 'verify_wc_checkout_captcha' ) );
		}
	}

	/**
	 * Effective CAPTCHA provider key ('off' | 'math' | 'turnstile' | 'recaptcha').
	 *
	 * @return string
	 */
	public static function active_provider() {
		$s        = God_Seo_Security_Data::settings();
		$provider = isset( $s['captcha_provider'] ) ? (string) $s['captcha_provider'] : 'off';
		if ( 'off' === $provider && ! empty( $s['login_math_captcha'] ) ) {
			return 'math';
		}
		if ( 'turnstile' === $provider && ( '' === trim( (string) $s['turnstile_site_key'] ) || '' === trim( (string) $s['turnstile_secret_key'] ) ) ) {
			return 'off';
		}
		if ( 'recaptcha' === $provider && ( '' === trim( (string) $s['recaptcha_site_key'] ) || '' === trim( (string) $s['recaptcha_secret_key'] ) ) ) {
			return 'off';
		}
		return in_array( $provider, array( 'math', 'turnstile', 'recaptcha' ), true ) ? $provider : 'off';
	}

	/**
	 * Render CAPTCHA field/widget for a specific form context.
	 *
	 * @param string $context Form identifier (login|register|lostpassword|comment|wc_login|wc_register|wc_checkout).
	 */
	public static function render_captcha_widget( $context = 'login' ) {
		$provider = self::active_provider();
		if ( 'off' === $provider || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		$s = God_Seo_Security_Data::settings();

		if ( 'math' === $provider ) {
			$pair = God_Seo_Security_Login::create_math_challenge();
			$id   = 'god-sec-math-' . esc_attr( $context );
			echo '<p class="god-sec-captcha-wrap"><label for="' . esc_attr( $id ) . '">پاسخ امنیتی: <strong>' . esc_html( $pair['question'] ) . '</strong><br /><input type="text" name="god_sec_math_ans" id="' . esc_attr( $id ) . '" class="input input-text" value="" size="16" dir="ltr" autocomplete="off" required /></label><input type="hidden" name="god_sec_math_token" value="' . esc_attr( $pair['token'] ) . '" /></p>';
			return;
		}

		if ( 'turnstile' === $provider ) {
			wp_enqueue_script( 'god-sec-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true ); // phpcs:ignore
			echo '<div class="god-sec-captcha-wrap" style="margin:10px 0;"><div class="cf-turnstile" data-sitekey="' . esc_attr( $s['turnstile_site_key'] ) . '" data-language="fa"></div></div>';
			if ( did_action( 'login_head' ) || 'login' === $context || 'register' === $context || 'lostpassword' === $context ) {
				echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'; // phpcs:ignore
			}
			return;
		}

		if ( 'recaptcha' === $provider ) {
			wp_enqueue_script( 'god-sec-recaptcha', 'https://www.google.com/recaptcha/api.js?hl=fa', array(), null, true ); // phpcs:ignore
			echo '<div class="god-sec-captcha-wrap" style="margin:10px 0;"><div class="g-recaptcha" data-sitekey="' . esc_attr( $s['recaptcha_site_key'] ) . '"></div></div>';
			if ( did_action( 'login_head' ) || 'login' === $context || 'register' === $context || 'lostpassword' === $context ) {
				echo '<script src="https://www.google.com/recaptcha/api.js?hl=fa" async defer></script>'; // phpcs:ignore
			}
		}
	}

	/**
	 * Verify current request's CAPTCHA submission cleanly.
	 *
	 * @param string $context Context identifier.
	 * @return true|WP_Error
	 */
	public static function verify_captcha_submission( $context = 'login' ) {
		if ( God_Seo_Security_Loader::is_safe_mode() || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return true;
		}
		if ( isset( self::$verified_contexts[ $context ] ) ) {
			return true === self::$verified_contexts[ $context ]
				? true
				: new WP_Error( 'god_sec_captcha_fail', 'تایید کپچای امنیتی ناموفق بود. لطفاً دوباره تلاش کنید.' );
		}

		$provider = self::active_provider();
		if ( 'off' === $provider ) {
			return true;
		}
		$s  = God_Seo_Security_Data::settings();
		$ip = God_Seo_Security_Loader::client_ip();

		if ( 'math' === $provider ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$ans   = isset( $_POST['god_sec_math_ans'] ) ? trim( (string) $_POST['god_sec_math_ans'] ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification
			$token = isset( $_POST['god_sec_math_token'] ) ? sanitize_text_field( wp_unslash( $_POST['god_sec_math_token'] ) ) : '';
			$ok    = God_Seo_Security_Login::verify_math_challenge( $token, $ans );
			self::$verified_contexts[ $context ] = $ok;
			return $ok ? true : new WP_Error( 'god_sec_math', 'پاسخ سوال امنیتی ریاضی اشتباه یا منقضی شده است.' );
		}

		if ( 'turnstile' === $provider ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$resp = isset( $_POST['cf-turnstile-response'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) ) : '';
			if ( '' === $resp ) {
				self::$verified_contexts[ $context ] = false;
				return new WP_Error( 'god_sec_turnstile_missing', 'لطفاً تأییدیه امنیتی کلودفلر (Turnstile) را تکمیل کنید.' );
			}
			$ok = self::verify_remote_captcha(
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				(string) $s['turnstile_secret_key'],
				$resp,
				$ip
			);
			self::$verified_contexts[ $context ] = $ok;
			if ( ! $ok ) {
				God_Seo_Security_Data::log_event( 'captcha_fail', 'medium', 'شکست اعتبارسنجی Cloudflare Turnstile در فرم ' . $context, array( 'ip' => $ip ) );
				return new WP_Error( 'god_sec_turnstile_fail', 'اعتبارسنجی Cloudflare Turnstile ناموفق بود. لطفاً دوباره امتحان کنید.' );
			}
			return true;
		}

		if ( 'recaptcha' === $provider ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$resp = isset( $_POST['g-recaptcha-response'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) ) : '';
			if ( '' === $resp ) {
				self::$verified_contexts[ $context ] = false;
				return new WP_Error( 'god_sec_recaptcha_missing', 'لطفاً تأییدیه امنیتی reCAPTCHA را علامت بزنید.' );
			}
			$ok = self::verify_remote_captcha(
				'https://www.google.com/recaptcha/api/siteverify',
				(string) $s['recaptcha_secret_key'],
				$resp,
				$ip
			);
			self::$verified_contexts[ $context ] = $ok;
			if ( ! $ok ) {
				God_Seo_Security_Data::log_event( 'captcha_fail', 'medium', 'شکست اعتبارسنجی Google reCAPTCHA در فرم ' . $context, array( 'ip' => $ip ) );
				return new WP_Error( 'god_sec_recaptcha_fail', 'اعتبارسنجی reCAPTCHA ناموفق بود. لطفاً دوباره امتحان کنید.' );
			}
			return true;
		}

		return true;
	}

	/**
	 * Verify Turnstile or reCAPTCHA token against official endpoint via God_Seo_Http_Policy.
	 *
	 * @param string $endpoint Verify URL.
	 * @param string $secret   Secret key.
	 * @param string $token    Client response token.
	 * @param string $ip       Client IP.
	 * @return bool
	 */
	private static function verify_remote_captcha( $endpoint, $secret, $token, $ip ) {
		if ( class_exists( 'God_Seo_Http_Policy' ) ) {
			$res = God_Seo_Http_Policy::request(
				$endpoint,
				array(
					'method'  => 'POST',
					'timeout' => 8,
					'body'    => array(
						'secret'   => $secret,
						'response' => $token,
						'remoteip' => $ip,
					),
				)
			);
		} else {
			$res = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 8,
					'body'    => array(
						'secret'   => $secret,
						'response' => $token,
						'remoteip' => $ip,
					),
				)
			);
		}
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return is_array( $json ) && ! empty( $json['success'] );
	}

	public static function render_register_captcha() {
		self::render_captcha_widget( 'register' );
	}

	public static function verify_register_captcha( $errors, $sanitized_user_login, $user_email ) {
		$v = self::verify_captcha_submission( 'register' );
		if ( is_wp_error( $v ) ) {
			$errors->add( $v->get_error_code(), $v->get_error_message() );
		}
		return $errors;
	}

	public static function render_lostpassword_captcha() {
		self::render_captcha_widget( 'lostpassword' );
	}

	public static function verify_lostpassword_captcha( $errors ) {
		if ( ! ( $errors instanceof WP_Error ) ) {
			return;
		}
		$v = self::verify_captcha_submission( 'lostpassword' );
		if ( is_wp_error( $v ) ) {
			$errors->add( $v->get_error_code(), $v->get_error_message() );
		}
	}

	public static function render_comment_captcha() {
		if ( ! is_user_logged_in() ) {
			self::render_captcha_widget( 'comment' );
		}
	}

	public static function verify_comment_captcha( $commentdata ) {
		if ( is_admin() || is_user_logged_in() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $commentdata;
		}
		$v = self::verify_captcha_submission( 'comment' );
		if ( is_wp_error( $v ) ) {
			wp_die( esc_html( $v->get_error_message() ), 'خطای امنیتی دیدگاه', array( 'response' => 403, 'back_link' => true ) );
		}
		return $commentdata;
	}

	public static function render_wc_login_captcha() {
		self::render_captcha_widget( 'wc_login' );
	}

	public static function render_wc_register_captcha() {
		self::render_captcha_widget( 'wc_register' );
	}

	public static function verify_wc_register_captcha( $validation_error, $username, $password, $email ) {
		$v = self::verify_captcha_submission( 'wc_register' );
		if ( is_wp_error( $v ) ) {
			$validation_error->add( $v->get_error_code(), $v->get_error_message() );
		}
		return $validation_error;
	}

	public static function render_wc_checkout_captcha() {
		if ( ! is_user_logged_in() || apply_filters( 'god_seo_sec_checkout_captcha_logged_in', true ) ) {
			self::render_captcha_widget( 'wc_checkout' );
		}
	}

	public static function verify_wc_checkout_captcha() {
		$v = self::verify_captcha_submission( 'wc_checkout' );
		if ( is_wp_error( $v ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $v->get_error_message(), 'error' );
		}
	}

	/* ==================================================================
	 * 2. User Enumeration Protection & Comment SPAM Shield
	 * ================================================================== */

	/**
	 * Block `/?author=N` author-archive probing used to discover admin usernames.
	 *
	 * @param WP $wp WordPress query object.
	 */
	public static function block_user_enumeration_query( $wp ) {
		if ( is_admin() || current_user_can( 'edit_posts' ) || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$author_q = isset( $_GET['author'] ) ? trim( (string) $_GET['author'] ) : '';
		if ( '' !== $author_q && ctype_digit( $author_q ) ) {
			$ip = God_Seo_Security_Loader::client_ip();
			God_Seo_Security_Data::log_event( 'user_enum', 'medium', 'تلاش برای شناسایی نام کاربری از طریق ?author=' . $author_q . ' متوقف شد.', array( 'ip' => $ip ) );
			if ( headers_sent() ) {
				return;
			}
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Remove author name/url fields from oEmbed JSON payloads when enumeration protection is on.
	 *
	 * @param array   $data   oEmbed data.
	 * @param WP_Post $post   Post object.
	 * @param int     $width  Width.
	 * @param int     $height Height.
	 * @return array
	 */
	public static function strip_oembed_author( $data, $post, $width, $height ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/**
	 * Render invisible comment honeypot input for bot detection.
	 */
	public static function render_comment_honeypot() {
		echo '<p style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;" aria-hidden="true"><label>وب‌سایت اضافی<input type="text" name="god_sec_comment_hp" value="" tabindex="-1" autocomplete="off" /></label></p>';
	}

	/**
	 * Reject bot/spam comments cleanly & auto-ban repeat flooders.
	 *
	 * @param array $commentdata Submitted comment fields.
	 * @return array
	 */
	public static function inspect_comment_submission( $commentdata ) {
		if ( is_admin() || current_user_can( 'moderate_comments' ) || God_Seo_Security_Loader::is_safe_mode() ) {
			return $commentdata;
		}
		$ip = God_Seo_Security_Loader::client_ip();
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_POST['god_sec_comment_hp'] ) && '' !== trim( (string) $_POST['god_sec_comment_hp'] ) ) {
			God_Seo_Security_Data::log_event( 'comment_spam', 'high', 'ربات اسپمر در فرم دیدگاه (Honeypot) شناسایی شد.', array( 'ip' => $ip ) );
			self::bump_spam_ban_counter( $ip, 'اسپم تله دیدگاه' );
			wp_die( 'ارسال خودکار اسپم مجاز نیست.', 'مسدودسازی اسپم', array( 'response' => 403, 'back_link' => true ) );
		}

		// Link flood check (> 4 external URLs in a guest comment body).
		$body = isset( $commentdata['comment_content'] ) ? (string) $commentdata['comment_content'] : '';
		if ( ! is_user_logged_in() && preg_match_all( '/https?:\/\/[^\s<>"\']+/i', $body ) > 4 ) {
			God_Seo_Security_Data::log_event( 'comment_spam', 'medium', 'دیدگاه با تعداد بیش از حد لینک تبلیغاتی متوقف شد.', array( 'ip' => $ip ) );
			self::bump_spam_ban_counter( $ip, 'لینک بمباران دیدگاه' );
			wp_die( 'تعداد لینک‌های موجود در دیدگاه بیش از حد مجاز است.', 'فیلتر اسپم', array( 'response' => 403, 'back_link' => true ) );
		}

		return $commentdata;
	}

	/**
	 * Track repeat spam comments per IP and auto-ban if threshold exceeded.
	 *
	 * @param string $ip     Client IP.
	 * @param string $reason Reason label.
	 */
	private static function bump_spam_ban_counter( $ip, $reason ) {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['comment_spam_auto_ban'] ) || '' === $ip ) {
			return;
		}
		$key   = 'god_sec_cspam_' . God_Seo_Security_Loader::ip_hash( $ip );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, HOUR_IN_SECONDS );
		if ( $count >= 3 ) {
			God_Seo_Security_Data::add_rule( 'block', $ip, 'بن خودکار ارسال مکرر اسپم دیدگاه (' . $reason . ')', 'spam', 180 );
			delete_transient( $key );
		}
	}

	/* ==================================================================
	 * 3. Cookie-Based Brute Force, Maintenance Mode & Copy Protection
	 * ================================================================== */

	/**
	 * Require a signed site-specific cookie before accessing wp-login.php.
	 */
	public static function enforce_cookie_brute_force() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || wp_doing_ajax() || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		$s      = God_Seo_Security_Data::settings();
		$secret = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s['cookie_brute_force_secret'] );
		if ( strlen( $secret ) < 6 ) {
			return;
		}

		$cookie_name  = 'god_sec_cbf_' . substr( hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) ), 0, 12 );
		$cookie_token = hash_hmac( 'sha256', $secret . '|ok', wp_salt( 'logged_in' ) );

		// Issue cookie if user visits `/?<secret>=1`.
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET[ $secret ] ) ) {
			setcookie(
				$cookie_name,
				$cookie_token,
				array(
					'expires'  => time() + DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			wp_safe_redirect( wp_login_url(), 302 );
			exit;
		}

		if ( is_user_logged_in() ) {
			return;
		}

		$req_path   = strtolower( (string) strtok( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', '?' ) );
		$is_wp_login = ( false !== strpos( $req_path, 'wp-login.php' ) ) || ( defined( 'GOD_SEC_CUSTOM_LOGIN_SERVED' ) && GOD_SEC_CUSTOM_LOGIN_SERVED );
		if ( ! $is_wp_login ) {
			return;
		}

		$has_cookie = isset( $_COOKIE[ $cookie_name ] ) && hash_equals( $cookie_token, (string) wp_unslash( $_COOKIE[ $cookie_name ] ) );
		if ( ! $has_cookie ) {
			$redirect_to = ! empty( $s['cookie_brute_force_redirect'] ) ? esc_url_raw( $s['cookie_brute_force_redirect'] ) : home_url( '/' );
			God_Seo_Security_Data::log_event( 'cookie_gate', 'medium', 'درخواست ورود بدون کوکی مخفی متوقف و هدایت شد.', array( 'ip' => God_Seo_Security_Loader::client_ip() ) );
			wp_safe_redirect( $redirect_to ?: home_url( '/' ), 302 );
			exit;
		}
	}

	/**
	 * Serve clean Persian HTTP 503 Maintenance page for non-admin traffic when enabled.
	 */
	public static function serve_maintenance_page() {
		if ( is_admin() || current_user_can( 'manage_options' ) || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) || defined( 'DOING_CRON' ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$s   = God_Seo_Security_Data::settings();
		$msg = trim( (string) $s['maintenance_message'] );
		if ( '' === $msg ) {
			$msg = 'سایت موقتاً در حال به‌روزرسانی و نگهداری فنی است. لطفاً دقایقی دیگر مجدداً مراجعه فرمایید.';
		}

		status_header( 503 );
		nocache_headers();
		header( 'Retry-After: 3600' );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>در حال به‌روزرسانی — ' . esc_html( get_bloginfo( 'name' ) ) . '</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f4f7fb;font-family:tahoma,sans-serif;color:#1e293b;padding:24px}.card{max-width:520px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;box-shadow:0 12px 30px rgba(15,23,42,.08);text-align:center}.badge{display:inline-block;background:#eff6ff;color:#1d4ed8;padding:4px 12px;border-radius:99px;font-size:12px;font-weight:700;margin-bottom:12px}h1{font-size:21px;margin:0 0 12px}p{font-size:14px;line-height:1.8;color:#475569;margin:0}</style></head><body><div class="card"><span class="badge">حالت تعمیر و نگهداری</span><h1>' . esc_html( get_bloginfo( 'name' ) ) . '</h1><p>' . esc_html( $msg ) . '</p></div></body></html>';
		exit;
	}

	/**
	 * Render lightweight client-side Copy Protection JS on public pages (exempts admins/inputs).
	 */
	public static function render_copy_protection_js() {
		if ( is_admin() || current_user_can( 'edit_posts' ) ) {
			return;
		}
		?>
		<script id="god-sec-copy-guard">
		(function(){
			var isInput = function(el){
				return el && /^(INPUT|TEXTAREA|SELECT|OPTION)$/i.test(el.tagName || '') || (el && el.isContentEditable);
			};
			document.addEventListener('contextmenu', function(e){ if (!isInput(e.target)) { e.preventDefault(); } });
			document.addEventListener('copy', function(e){ if (!isInput(e.target)) { e.preventDefault(); } });
			document.addEventListener('selectstart', function(e){ if (!isInput(e.target)) { e.preventDefault(); } });
			document.addEventListener('keydown', function(e){
				if ((e.ctrlKey || e.metaKey) && !isInput(e.target)) {
					var k = (e.key || '').toLowerCase();
					if (k === 'c' || k === 'u' || k === 's' || k === 'a') { e.preventDefault(); }
				}
			});
		})();
		</script>
		<?php
	}

	/* ==================================================================
	 * 4. Root .htaccess 6G Firewall Writer, Cleanup & HTTP Hardening
	 * ================================================================== */

	/**
	 * Build Apache .htaccess rules block for enabled AIOS+ features.
	 *
	 * @param array|null $settings Optional settings override.
	 * @return string
	 */
	public static function build_root_htaccess_rules( $settings = null ) {
		$s     = is_array( $settings ) ? $settings : God_Seo_Security_Data::settings();
		$lines = array(
			'# GOD Security — Automated Hardening & 6G Firewall Rules',
		);

		if ( ! empty( $s['htaccess_disable_indexes'] ) ) {
			$lines[] = 'Options -Indexes';
		}

		if ( ! empty( $s['htaccess_protect_sys_files'] ) ) {
			$lines[] = '<FilesMatch "^(wp-config\.php|wp-config-sample\.php|readme\.html|license\.txt|\.htaccess|\.htpasswd)$">';
			$lines[] = '  <IfModule mod_authz_core.c>';
			$lines[] = '    Require all denied';
			$lines[] = '  </IfModule>';
			$lines[] = '  <IfModule !mod_authz_core.c>';
			$lines[] = '    Order allow,deny';
			$lines[] = '    Deny from all';
			$lines[] = '  </IfModule>';
			$lines[] = '</FilesMatch>';
		}

		if ( ! empty( $s['htaccess_block_debug_log'] ) ) {
			$lines[] = '<Files "debug.log">';
			$lines[] = '  <IfModule mod_authz_core.c>';
			$lines[] = '    Require all denied';
			$lines[] = '  </IfModule>';
			$lines[] = '  <IfModule !mod_authz_core.c>';
			$lines[] = '    Order allow,deny';
			$lines[] = '    Deny from all';
			$lines[] = '  </IfModule>';
			$lines[] = '</Files>';
		}

		if ( ! empty( $s['htaccess_6g_rules'] ) ) {
			$lines[] = '<IfModule mod_rewrite.c>';
			$lines[] = '  RewriteEngine On';
			$lines[] = '  # 6G Bad Query Strings';
			$lines[] = '  RewriteCond %{QUERY_STRING} (eval\(|base64_|union.*select|concat.*\(|GLOBALS\[|_REQUEST\[) [NC]';
			$lines[] = '  RewriteRule .* - [F,L]';
			$lines[] = '  # 6G Dangerous HTTP Methods';
			$lines[] = '  RewriteCond %{REQUEST_METHOD} ^(TRACE|TRACK|DEBUG) [NC]';
			$lines[] = '  RewriteRule .* - [F,L]';
			$lines[] = '  # 6G Sensitive File Probes';
			$lines[] = '  RewriteCond %{REQUEST_URI} (\.env|\.git|\.svn|\.aws|\.sql|\.bak|\.save|wp-config\.php~|phpinfo\.php|debug\.log)$ [NC]';
			$lines[] = '  RewriteRule .* - [F,L]';
			$lines[] = '</IfModule>';
		}

		if ( ! empty( $s['htaccess_prevent_hotlinking'] ) ) {
			$host = preg_quote( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '/' );
			if ( '' !== $host ) {
				$lines[] = '<IfModule mod_rewrite.c>';
				$lines[] = '  RewriteEngine On';
				$lines[] = '  RewriteCond %{HTTP_REFERER} !^$';
				$lines[] = '  RewriteCond %{HTTP_REFERER} !^https?://(www\.)?' . $host . ' [NC]';
				$lines[] = '  RewriteRule \.(jpg|jpeg|png|gif|webp)$ - [F,NC,L]';
				$lines[] = '</IfModule>';
			}
		}

		if ( count( $lines ) <= 1 ) {
			return '';
		}
		return implode( "\n", $lines );
	}

	/**
	 * Safely apply marker-delimited GOD Security rules to ABSPATH .htaccess with backup snapshot.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function apply_root_htaccess() {
		$path = ABSPATH . '.htaccess';
		if ( file_exists( $path ) && ! is_writable( $path ) ) {
			@chmod( $path, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache( true, $path );
		}
		if ( file_exists( $path ) && ! is_writable( $path ) ) {
			return array( 'ok' => false, 'message' => 'فایل .htaccess قابل نوشتن نیست (سطح دسترسی را بررسی کنید).' );
		}
		if ( ! file_exists( $path ) && ! is_writable( ABSPATH ) ) {
			return array( 'ok' => false, 'message' => 'ریشه سایت برای ساخت فایل .htaccess قابل نوشتن نیست.' );
		}

		$existing = file_exists( $path ) ? (string) @file_get_contents( $path ) : ''; // phpcs:ignore
		if ( false === get_option( self::HTACCESS_BACKUP, false ) ) {
			update_option( self::HTACCESS_BACKUP, $existing, false );
		}

		$rules = self::build_root_htaccess_rules();
		$begin = '# BEGIN ' . self::HTACCESS_MARKER;
		$end   = '# END ' . self::HTACCESS_MARKER;

		$cleaned = preg_replace( '/\R*' . preg_quote( $begin, '/' ) . '.*?' . preg_quote( $end, '/' ) . '\R*/s', "\n", $existing );
		$cleaned = ltrim( (string) $cleaned );
		if ( '' === $rules ) {
			$final = $cleaned;
		} else {
			$final = $begin . "\n" . $rules . "\n" . $end . "\n\n" . $cleaned;
		}

		$ok = class_exists( 'God_Seo_Rocket_Optimizer' )
			? God_Seo_Rocket_Optimizer::write_atomic( $path, $final )
			: ( false !== @file_put_contents( $path, $final, LOCK_EX ) ); // phpcs:ignore

		if ( $ok ) {
			God_Seo_Security_Data::log_event( 'htaccess_updated', 'low', 'قوانین امنیتی .htaccess با موفقیت به‌روزرسانی شد.' );
		}
		return array(
			'ok'      => $ok,
			'message' => $ok ? 'قوانین امنیتی 6G و سخت‌سازی فایل .htaccess با بکاپ ایمن اعمال شد.' : 'نوشتن در فایل .htaccess ناموفق بود.',
		);
	}

	/**
	 * Restore pre-GOD-Security .htaccess snapshot cleanly.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function restore_root_htaccess() {
		$path   = ABSPATH . '.htaccess';
		if ( file_exists( $path ) && ! is_writable( $path ) ) {
			@chmod( $path, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache( true, $path );
		}
		$backup = get_option( self::HTACCESS_BACKUP, null );
		if ( null !== $backup ) {
			$ok = class_exists( 'God_Seo_Rocket_Optimizer' )
				? God_Seo_Rocket_Optimizer::write_atomic( $path, (string) $backup )
				: ( false !== @file_put_contents( $path, (string) $backup, LOCK_EX ) ); // phpcs:ignore
			if ( $ok ) {
				delete_option( self::HTACCESS_BACKUP );
				return array( 'ok' => true, 'message' => 'نسخه پشتیبان قبلی .htaccess با موفقیت بازیابی شد.' );
			}
			return array( 'ok' => false, 'message' => 'بازیابی فایل .htaccess ناموفق بود.' );
		}

		if ( ! file_exists( $path ) ) {
			return array( 'ok' => true, 'message' => 'بلاک GOD Security در .htaccess وجود نداشت.' );
		}
		$cur   = (string) @file_get_contents( $path ); // phpcs:ignore
		$begin = '# BEGIN ' . self::HTACCESS_MARKER;
		$end   = '# END ' . self::HTACCESS_MARKER;
		$clean = ltrim( (string) preg_replace( '/\R*' . preg_quote( $begin, '/' ) . '.*?' . preg_quote( $end, '/' ) . '\R*/s', "\n", $cur ) );
		$ok    = false !== @file_put_contents( $path, $clean, LOCK_EX ); // phpcs:ignore
		return array(
			'ok'      => $ok,
			'message' => $ok ? 'قوانین GOD Security از فایل .htaccess حذف شد.' : 'امکان ویرایش .htaccess وجود ندارد.',
		);
	}

	/**
	 * Remove readme.html, license.txt & wp-config-sample.php when present.
	 *
	 * @return array{deleted:array,failed:array}
	 */
	public static function delete_wp_meta_files() {
		$targets = array( 'readme.html', 'license.txt', 'wp-config-sample.php' );
		$deleted = array();
		$failed  = array();
		foreach ( $targets as $file ) {
			$full = ABSPATH . $file;
			if ( file_exists( $full ) && is_file( $full ) ) {
				if ( @unlink( $full ) ) { // phpcs:ignore
					$deleted[] = $file;
				} else {
					$failed[] = $file;
				}
			}
		}
		if ( ! empty( $deleted ) ) {
			God_Seo_Security_Data::log_event( 'meta_files_deleted', 'low', 'فایل‌های افشاگر هسته حذف شدند: ' . implode( ', ', $deleted ) );
		}
		return array( 'deleted' => $deleted, 'failed' => $failed );
	}

	/**
	 * Enforce reject_unsafe_urls on outbound WordPress HTTP API calls.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Target URL.
	 * @return array
	 */
	public static function harden_http_request_args( $args, $url ) {
		if ( is_array( $args ) && ! isset( $args['reject_unsafe_urls'] ) ) {
			$args['reject_unsafe_urls'] = true;
		}
		return $args;
	}

	/* ==================================================================
	 * 5. Database Backup Export, Table Prefix Renamer & Error Log Tail
	 * ================================================================== */

	/**
	 * Generate a pure-PHP SQL backup dump across core & plugin WordPress tables.
	 *
	 * @return string SQL dump text.
	 */
	public static function export_database_sql() {
		global $wpdb;
		$tables = $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out    = "-- GOD Security SQL Backup\n-- Generated: " . gmdate( 'Y-m-d H:i:s' ) . " UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

		foreach ( (array) $tables as $table ) {
			$safe_table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $table );
			if ( '' === $safe_table ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$create = $wpdb->get_row( "SHOW CREATE TABLE `{$safe_table}`", ARRAY_N );
			if ( empty( $create[1] ) ) {
				continue;
			}
			$out .= "DROP TABLE IF EXISTS `{$safe_table}`;\n" . $create[1] . ";\n\n";

			$offset = 0;
			$limit  = 250;
			while ( true ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$safe_table}` LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
				if ( empty( $rows ) ) {
					break;
				}
				foreach ( $rows as $row ) {
					$vals = array();
					foreach ( $row as $val ) {
						if ( null === $val ) {
							$vals[] = 'NULL';
						} elseif ( is_numeric( $val ) && ! preg_match( '/^0\d+/', (string) $val ) ) {
							$vals[] = (string) $val;
						} else {
							$vals[] = "'" . esc_sql( (string) $val ) . "'";
						}
					}
					$out .= "INSERT INTO `{$safe_table}` VALUES (" . implode( ',', $vals ) . ");\n";
				}
				$offset += $limit;
				if ( count( $rows ) < $limit ) {
					break;
				}
			}
			$out .= "\n";
		}

		$out .= "SET FOREIGN_KEY_CHECKS=1;\n";
		return $out;
	}

	/**
	 * Safely read the trailing lines of wp-content/debug.log or PHP error_log (admins only).
	 *
	 * @param int $lines Max trailing lines.
	 * @return array{path:string,exists:bool,lines:array}
	 */
	public static function read_error_log( $lines = 60 ) {
		$candidates = array();
		if ( file_exists( WP_CONTENT_DIR . '/debug.log' ) ) {
			$candidates[] = WP_CONTENT_DIR . '/debug.log';
		}
		$php_log = ini_get( 'error_log' );
		if ( is_string( $php_log ) && '' !== $php_log && file_exists( $php_log ) ) {
			$candidates[] = $php_log;
		}
		if ( empty( $candidates ) ) {
			return array( 'path' => WP_CONTENT_DIR . '/debug.log', 'exists' => false, 'lines' => array() );
		}
		$path = $candidates[0];
		$size = (int) @filesize( $path ); // phpcs:ignore
		$fh   = @fopen( $path, 'rb' ); // phpcs:ignore
		if ( ! $fh ) {
			return array( 'path' => $path, 'exists' => true, 'lines' => array( 'فایل لاگ یافت شد اما قابل خواندن نیست.' ) );
		}
		$read_bytes = min( 65536, max( 0, $size ) );
		if ( $size > $read_bytes ) {
			fseek( $fh, $size - $read_bytes );
		}
		$chunk = (string) fread( $fh, $read_bytes ); // phpcs:ignore
		fclose( $fh );

		$all = preg_split( '/\r\n|\r|\n/', trim( $chunk ) );
		$all = array_slice( (array) $all, -max( 10, min( 200, (int) $lines ) ) );
		return array(
			'path'   => $path,
			'exists' => true,
			'lines'  => $all,
		);
	}

	/**
	 * Safely rename WordPress table prefix in DB & wp-config.php atomically (rolls back on wp-config error).
	 *
	 * @param string $new_prefix New prefix ending in `_` (e.g. `gds7_`).
	 * @return array{ok:bool,message:string}
	 */
	public static function rename_db_prefix( $new_prefix ) {
		global $wpdb;
		$new_prefix = trim( (string) $new_prefix );
		if ( '' !== $new_prefix && '_' !== substr( $new_prefix, -1 ) ) {
			$new_prefix .= '_';
		}
		if ( ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_]{1,10}_$/', $new_prefix ) ) {
			return array( 'ok' => false, 'message' => 'پیشوند جدید نامعتبر است (فقط حروف انگلیسی/عدد بین ۲ تا ۱۱ کاراکتر باشد).' );
		}
		$old_prefix = (string) $wpdb->prefix;
		if ( $new_prefix === $old_prefix ) {
			return array( 'ok' => false, 'message' => 'پیشوند جدید با پیشوند فعلی یکسان است.' );
		}
		$wp_config = ABSPATH . 'wp-config.php';
		if ( ! file_exists( $wp_config ) || ! is_writable( $wp_config ) ) {
			return array( 'ok' => false, 'message' => 'فایل wp-config.php یافت نشد یا قابل نوشتن نیست؛ برای جلوگیری از خطای سایت تغییر پیشوند لغو شد.' );
		}
		$cfg = (string) @file_get_contents( $wp_config ); // phpcs:ignore
		if ( ! preg_match( '/\$table_prefix\s*=\s*[\'"]' . preg_quote( $old_prefix, '/' ) . '[\'"]\s*;/', $cfg ) ) {
			return array( 'ok' => false, 'message' => 'الگوی استاندارد $table_prefix در wp-config.php یافت نشد.' );
		}

		$tables   = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old_prefix ) . '%' ) ); // phpcs:ignore
		$renamed  = array();
		foreach ( (array) $tables as $old_tbl ) {
			$suffix  = substr( (string) $old_tbl, strlen( $old_prefix ) );
			$new_tbl = $new_prefix . $suffix;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$res = $wpdb->query( "RENAME TABLE `{$old_tbl}` TO `{$new_tbl}`" );
			if ( false === $res ) {
				foreach ( array_reverse( $renamed ) as $pair ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$wpdb->query( "RENAME TABLE `{$pair[1]}` TO `{$pair[0]}`" );
				}
				return array( 'ok' => false, 'message' => 'خطا در تغییر نام جدول ' . $old_tbl . ' — تمام تغییرات بازگردانی شدند.' );
			}
			$renamed[] = array( $old_tbl, $new_tbl );
		}

		$updated_cfg = preg_replace(
			'/(\$table_prefix\s*=\s*[\'"])' . preg_quote( $old_prefix, '/' ) . '([\'"]\s*;)/',
			'${1}' . $new_prefix . '${2}',
			$cfg,
			1
		);
		$wrote = false !== @file_put_contents( $wp_config, $updated_cfg, LOCK_EX ); // phpcs:ignore
		if ( ! $wrote ) {
			foreach ( array_reverse( $renamed ) as $pair ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "RENAME TABLE `{$pair[1]}` TO `{$pair[0]}`" );
			}
			return array( 'ok' => false, 'message' => 'نوشتن پیشوند جدید در wp-config.php ناموفق بود؛ جداول بازگردانی شدند.' );
		}

		// Update option_name & meta_key references containing old prefix.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE `{$new_prefix}options` SET option_name = %s WHERE option_name = %s", $new_prefix . 'user_roles', $old_prefix . 'user_roles' ) );
		$meta_rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, meta_key FROM `{$new_prefix}usermeta` WHERE meta_key LIKE %s", $wpdb->esc_like( $old_prefix ) . '%' ), ARRAY_A );
		foreach ( (array) $meta_rows as $mr ) {
			$nk = $new_prefix . substr( (string) $mr['meta_key'], strlen( $old_prefix ) );
			$wpdb->update( $new_prefix . 'usermeta', array( 'meta_key' => $nk ), array( 'umeta_id' => (int) $mr['umeta_id'] ) );
		}
		// phpcs:enable

		$wpdb->set_prefix( $new_prefix );
		God_Seo_Security_Data::log_event( 'db_prefix_changed', 'high', 'پیشوند جداول دیتابیس از ' . $old_prefix . ' به ' . $new_prefix . ' تغییر یافت (' . count( $renamed ) . ' جدول).' );

		return array(
			'ok'      => true,
			'message' => sprintf( 'پیشوند %d جدول دیتابیس و wp-config.php با موفقیت به %s تغییر یافت.', count( $renamed ), $new_prefix ),
		);
	}
}
