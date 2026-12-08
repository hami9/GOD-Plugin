<?php
/**
 * GOD Security — Two-Factor Authentication (RFC 6238 TOTP), Backup Recovery Codes,
 * Strong Password Policy Enforcement & Session Idle/Concurrency Hardening.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Totp {

	const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/**
	 * Boot 2FA, password policy, and session hardening hooks.
	 */
	public static function boot() {
		add_action( 'login_form', array( __CLASS__, 'render_login_totp_field' ) );
		// WooCommerce my-account login also runs `authenticate`; without the field 2FA users could never log in there.
		add_action( 'woocommerce_login_form', array( __CLASS__, 'render_login_totp_field' ) );
		add_filter( 'authenticate', array( __CLASS__, 'verify_login_totp' ), 35, 3 );
		add_action( 'show_user_profile', array( __CLASS__, 'render_profile_2fa_section' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_profile_2fa_section' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile_2fa' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile_2fa' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_2fa_nudge' ) );

		add_action( 'user_profile_update_errors', array( __CLASS__, 'filter_profile_password' ), 10, 3 );
		add_action( 'validate_password_reset', array( __CLASS__, 'filter_reset_password' ), 10, 2 );

		add_action( 'init', array( __CLASS__, 'enforce_session_idle_timeout' ), 15 );
		add_action( 'wp_login', array( __CLASS__, 'enforce_concurrent_sessions' ), 20, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'render_profile_2fa_notice' ) );
	}

	/* ==================================================================
	 * Pure PHP 7.4+ RFC 6238 TOTP Cryptography & Backup Recovery Codes
	 * ================================================================== */

	/**
	 * Encode raw binary bytes to uppercase Base32 cleanly.
	 *
	 * @param string $raw Raw binary bytes.
	 * @return string
	 */
	public static function base32_encode( $raw ) {
		$raw = (string) $raw;
		if ( '' === $raw ) {
			return '';
		}
		$binary = '';
		$len    = strlen( $raw );
		for ( $i = 0; $i < $len; $i++ ) {
			$binary .= str_pad( decbin( ord( $raw[ $i ] ) ), 8, '0', STR_PAD_LEFT );
		}
		$out      = '';
		$alphabet = self::BASE32_ALPHABET;
		$chunks   = str_split( $binary, 5 );
		foreach ( $chunks as $chunk ) {
			if ( strlen( $chunk ) < 5 ) {
				$chunk = str_pad( $chunk, 5, '0', STR_PAD_RIGHT );
			}
			$out .= $alphabet[ bindec( $chunk ) ];
		}
		return $out;
	}

	/**
	 * Decode Base32 string into raw binary bytes.
	 *
	 * @param string $b32 Base32 string.
	 * @return string Binary bytes or '' on invalid characters.
	 */
	public static function base32_decode( $b32 ) {
		$clean = strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', (string) $b32 ) );
		if ( '' === $clean ) {
			return '';
		}
		$alphabet = self::BASE32_ALPHABET;
		$binary   = '';
		$len      = strlen( $clean );
		for ( $i = 0; $i < $len; $i++ ) {
			$idx = strpos( $alphabet, $clean[ $i ] );
			if ( false === $idx ) {
				return '';
			}
			$binary .= str_pad( decbin( $idx ), 5, '0', STR_PAD_LEFT );
		}
		$out     = '';
		$octets  = str_split( $binary, 8 );
		foreach ( $octets as $oct ) {
			if ( 8 === strlen( $oct ) ) {
				$out .= chr( bindec( $oct ) );
			}
		}
		return $out;
	}

	/**
	 * Generate cryptographically secure Base32 TOTP secret.
	 *
	 * @param int $bytes Entropy length in bytes (default 20 = 160-bit).
	 * @return string Base32 secret.
	 */
	public static function generate_secret( $bytes = 20 ) {
		return self::base32_encode( random_bytes( max( 16, (int) $bytes ) ) );
	}

	/**
	 * Compute 6-digit RFC 6238 TOTP code for a given Base32 secret & Unix timestamp.
	 *
	 * @param string   $secret    Base32 TOTP secret.
	 * @param int|null $timestamp Unix time (null = current time()).
	 * @param int      $period    Step size in seconds (default 30).
	 * @param int      $digits    OTP length (default 6).
	 * @return string Zero-padded code or '' on invalid secret.
	 */
	public static function get_code( $secret, $timestamp = null, $period = 30, $digits = 6 ) {
		$key = self::base32_decode( $secret );
		if ( '' === $key ) {
			return '';
		}
		$ts    = null === $timestamp ? time() : (int) $timestamp;
		$slice = (int) floor( $ts / max( 1, (int) $period ) );

		// 8-byte big-endian unsigned 64-bit time slice (PHP 7.4 compatible via high/low 32-bit pack).
		$hi      = ( $slice >> 32 ) & 0xFFFFFFFF;
		$lo      = $slice & 0xFFFFFFFF;
		$counter = pack( 'NN', $hi, $lo );

		$hmac   = hash_hmac( 'sha1', $counter, $key, true );
		$offset = ord( substr( $hmac, -1 ) ) & 0x0F;
		$part   = substr( $hmac, $offset, 4 );
		$val    = unpack( 'N', $part );
		$bin    = ( $val[1] & 0x7FFFFFFF ) % (int) pow( 10, $digits );

		return str_pad( (string) $bin, $digits, '0', STR_PAD_LEFT );
	}

	/**
	 * Convert Persian/Arabic numerals to ASCII digits cleanly.
	 *
	 * @param string $raw Raw input.
	 * @return string
	 */
	public static function normalize_digits( $raw ) {
		return str_replace(
			array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ),
			array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
			trim( (string) $raw )
		);
	}

	/**
	 * Verify a submitted TOTP code with clock-drift window AND single-use slice replay protection.
	 *
	 * @param string   $secret    Base32 secret.
	 * @param string   $code      Submitted 6-digit token.
	 * @param int      $window    Allowed +/- 30s drift steps (default 1 = +/-30s).
	 * @param int|null $timestamp Reference timestamp (defaults to time()).
	 * @param int      $user_id   Optional WP user ID for anti-replay slice tracking.
	 * @return bool
	 */
	public static function verify_code( $secret, $code, $window = 1, $timestamp = null, $user_id = 0 ) {
		$clean = preg_replace( '/\D+/', '', self::normalize_digits( $code ) );
		if ( 6 !== strlen( $clean ) || '' === trim( (string) $secret ) ) {
			return false;
		}
		$ts         = null === $timestamp ? time() : (int) $timestamp;
		$base_slice = (int) floor( $ts / 30 );
		$last_used  = $user_id > 0 ? (int) get_user_meta( $user_id, '_god_sec_totp_last_slice', true ) : 0;

		for ( $i = -$window; $i <= $window; $i++ ) {
			$check_slice = $base_slice + $i;
			$expected    = self::get_code( $secret, $check_slice * 30, 30, 6 );
			if ( '' !== $expected && hash_equals( $expected, $clean ) ) {
				if ( $user_id > 0 && $last_used >= $check_slice ) {
					return false; // Replay attack on already-consumed OTP time window.
				}
				if ( $user_id > 0 ) {
					update_user_meta( $user_id, '_god_sec_totp_last_slice', $check_slice );
				}
				return true;
			}
		}
		return false;
	}

	/**
	 * Build standard otpauth:// provisioning URI compatible with Google Authenticator, Authy & Bitwarden.
	 *
	 * @param WP_User $user   Target user.
	 * @param string  $secret Base32 secret.
	 * @return string
	 */
	public static function provisioning_uri( $user, $secret ) {
		$issuer = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'WordPress';
		$label  = rawurlencode( $issuer . ':' . $user->user_login );
		return sprintf(
			'otpauth://totp/%s?secret=%s&issuer=%s&digits=6&period=30',
			$label,
			rawurlencode( $secret ),
			rawurlencode( $issuer )
		);
	}

	/**
	 * Encrypt stored TOTP secret with OpenSSL AES-256-CBC when available.
	 *
	 * @param string $plaintext Base32 secret.
	 * @return string
	 */
	private static function encrypt_secret( $plaintext ) {
		if ( function_exists( 'openssl_encrypt' ) ) {
			$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'god-sec-totp' );
			$key  = hash( 'sha256', $salt, true );
			$iv   = random_bytes( 16 );
			$enc  = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			if ( false !== $enc ) {
				return 'enc:' . base64_encode( $iv . $enc );
			}
		}
		return 'b32:' . base64_encode( $plaintext );
	}

	/**
	 * Decrypt stored TOTP secret safely.
	 *
	 * @param string $stored Stored cipher payload.
	 * @return string Plaintext Base32 secret or ''.
	 */
	private static function decrypt_secret( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'enc:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $stored, 4 ), true );
			if ( false !== $raw && strlen( $raw ) > 16 ) {
				$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'god-sec-totp' );
				$key  = hash( 'sha256', $salt, true );
				$iv   = substr( $raw, 0, 16 );
				$dec  = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
				return false !== $dec ? $dec : '';
			}
		}
		if ( 0 === strpos( $stored, 'b32:' ) ) {
			$dec = base64_decode( substr( $stored, 4 ), true );
			return false !== $dec ? $dec : '';
		}
		return '';
	}

	/**
	 * Check whether TOTP 2FA is active for a user ID.
	 *
	 * @param int $user_id WP user ID.
	 * @return bool
	 */
	public static function is_user_enabled( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return false;
		}
		return '1' === (string) get_user_meta( $user_id, '_god_sec_totp_enabled', true )
			&& '' !== self::decrypt_secret( (string) get_user_meta( $user_id, '_god_sec_totp_secret', true ) );
	}

	/**
	 * Start a pending TOTP enrollment for a user and persist temporary secret in a transient.
	 *
	 * @param int $user_id WP user ID.
	 * @return array{ok:bool,secret?:string,uri?:string,message?:string}
	 */
	public static function begin_setup( $user_id ) {
		$user = get_user_by( 'id', (int) $user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return array( 'ok' => false, 'message' => 'کاربر یافت نشد.' );
		}
		$secret = self::generate_secret();
		set_transient( 'god_sec_totp_pending_' . (int) $user_id, $secret, 20 * MINUTE_IN_SECONDS );
		return array(
			'ok'     => true,
			'secret' => $secret,
			'uri'    => self::provisioning_uri( $user, $secret ),
		);
	}

	/**
	 * Verify initial OTP code and activate 2FA + generate 8 single-use hashed backup recovery codes.
	 *
	 * @param int    $user_id WP user ID.
	 * @param string $secret  Base32 secret (from pending setup).
	 * @param string $code    6-digit authenticator verification code.
	 * @return array{ok:bool,message:string,backup_codes?:string[]}
	 */
	public static function enable_for_user( $user_id, $secret, $code ) {
		$user_id = (int) $user_id;
		$secret  = strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', (string) $secret ) );
		if ( strlen( $secret ) < 16 || ! self::verify_code( $secret, $code, 1, null, 0 ) ) {
			return array( 'ok' => false, 'message' => 'کد تایید ۶ رقمی نامعتبر است؛ ابتدا ساعت گوشی را همگام کنید و دوباره بزنید.' );
		}

		// Generate 8 unambiguous XXXX-XXXX recovery codes; store ONLY HMAC-SHA256 digests in usermeta.
		$chars  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$plain  = array();
		$hashed = array();
		$salt   = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'god-sec-bak';
		for ( $i = 0; $i < 8; $i++ ) {
			$raw = '';
			for ( $j = 0; $j < 8; $j++ ) {
				$raw .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
			}
			$plain[]  = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 4 );
			$hashed[] = hash_hmac( 'sha256', $raw, $salt );
		}

		update_user_meta( $user_id, '_god_sec_totp_secret', self::encrypt_secret( $secret ) );
		update_user_meta( $user_id, '_god_sec_totp_enabled', '1' );
		update_user_meta( $user_id, '_god_sec_totp_backups', $hashed );
		update_user_meta( $user_id, '_god_sec_totp_last_slice', (int) floor( time() / 30 ) );
		delete_transient( 'god_sec_totp_pending_' . $user_id );

		$u = get_user_by( 'id', $user_id );
		God_Seo_Security_Data::log_event(
			'totp_enabled',
			'low',
			'احراز هویت دومرحله‌ای (TOTP) برای حساب فعال شد.',
			array( 'username' => $u ? $u->user_login : '' )
		);

		return array(
			'ok'           => true,
			'message'      => 'ورود دومرحله‌ای (2FA TOTP) با موفقیت فعال شد. کدهای پشتیبان را در جای امن نگهداری کنید.',
			'backup_codes' => $plain,
		);
	}

	/**
	 * Disable 2FA for a given user ID and remove secret/backup hashes.
	 *
	 * @param int $user_id WP user ID.
	 * @return array{ok:bool,message:string}
	 */
	public static function disable_for_user( $user_id ) {
		$user_id = (int) $user_id;
		delete_user_meta( $user_id, '_god_sec_totp_enabled' );
		delete_user_meta( $user_id, '_god_sec_totp_secret' );
		delete_user_meta( $user_id, '_god_sec_totp_backups' );
		delete_user_meta( $user_id, '_god_sec_totp_last_slice' );
		delete_transient( 'god_sec_totp_pending_' . $user_id );

		$u = get_user_by( 'id', $user_id );
		God_Seo_Security_Data::log_event(
			'totp_disabled',
			'medium',
			'ورود دومرحله‌ای (2FA) برای حساب غیرفعال شد.',
			array( 'username' => $u ? $u->user_login : '' )
		);

		return array( 'ok' => true, 'message' => 'ورود دومرحله‌ای برای این حساب غیرفعال شد.' );
	}

	/**
	 * Verify and atomically burn one single-use backup recovery code for a user.
	 *
	 * @param int    $user_id  WP user ID.
	 * @param string $raw_code Submitted recovery code (with or without hyphen).
	 * @return bool
	 */
	public static function consume_backup_code( $user_id, $raw_code ) {
		$clean = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', self::normalize_digits( $raw_code ) ) );
		if ( strlen( $clean ) < 6 ) {
			return false;
		}
		$hashes = get_user_meta( (int) $user_id, '_god_sec_totp_backups', true );
		if ( ! is_array( $hashes ) || empty( $hashes ) ) {
			return false;
		}
		$salt   = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'god-sec-bak';
		$digest = hash_hmac( 'sha256', $clean, $salt );
		foreach ( $hashes as $idx => $stored_hash ) {
			if ( is_string( $stored_hash ) && hash_equals( $stored_hash, $digest ) ) {
				unset( $hashes[ $idx ] );
				update_user_meta( (int) $user_id, '_god_sec_totp_backups', array_values( $hashes ) );
				$u = get_user_by( 'id', (int) $user_id );
				God_Seo_Security_Data::log_event(
					'totp_backup_used',
					'medium',
					'ورود با یکی از کدهای پشتیبان یکبارمصرف 2FA انجام شد (باقی‌مانده: ' . count( $hashes ) . ').',
					array( 'username' => $u ? $u->user_login : '' )
				);
				return true;
			}
		}
		return false;
	}

	/**
	 * Render 2FA field inside standard wp-login.php form cleanly.
	 */
	public static function render_login_totp_field() {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['totp_enabled'] ) ) {
			return;
		}
		echo '<p><label for="god_sec_totp">کد تایید دومرحله‌ای (در صورت فعال‌بودن برای حساب)<br />';
		echo '<input type="text" name="god_sec_totp" id="god_sec_totp" class="input" value="" size="20" inputmode="numeric" autocomplete="one-time-code" dir="ltr" placeholder="6-digit یا کد پشتیبان" /></label></p>';
	}

	/**
	 * Enforce TOTP / Backup Recovery code after WordPress verifies password (priority 35).
	 *
	 * @param mixed  $user     WP_User / WP_Error / null.
	 * @param string $username Login name.
	 * @param string $password Password.
	 * @return mixed
	 */
	public static function verify_login_totp( $user, $username, $password ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return $user;
		}
		if ( God_Seo_Security_Loader::is_safe_mode() || did_action( 'application_password_did_authenticate' ) ) {
			return $user;
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['totp_enabled'] ) || ! self::is_user_enabled( $user->ID ) ) {
			return $user;
		}

		// Skip CLI/cron automated programmatic auth calls unless a login form submission is present.
		if ( defined( 'WP_CLI' ) && WP_CLI && ! isset( $_POST['god_sec_totp'] ) && ! isset( $_POST['log'] ) && ! isset( $_POST['staff_user'] ) ) { // phpcs:ignore
			return $user;
		}

		// phpcs:ignore WordPress.Security.NonceVerification
		$submitted = isset( $_POST['god_sec_totp'] ) ? sanitize_text_field( wp_unslash( $_POST['god_sec_totp'] ) ) : '';
		$secret    = self::decrypt_secret( (string) get_user_meta( $user->ID, '_god_sec_totp_secret', true ) );
		if ( '' === $secret ) {
			return $user;
		}

		if ( '' !== $submitted && ( self::verify_code( $secret, $submitted, 1, null, $user->ID ) || self::consume_backup_code( $user->ID, $submitted ) ) ) {
			return $user;
		}

		$ip = God_Seo_Security_Loader::client_ip();
		God_Seo_Security_Data::log_event(
			'totp_fail',
			'high',
			'' === $submitted ? 'تلاش برای ورود بدون وارد کردن کد دومرحله‌ای 2FA.' : 'کد احراز هویت دومرحله‌ای (2FA) نادرست وارد شد.',
			array( 'ip' => $ip, 'username' => $user->user_login )
		);
		God_Seo_Security_Firewall::record_suspicious_hit( $ip, 1, 'Failed 2FA verification' );

		return new WP_Error( 'god_sec_totp_required', 'کد احراز هویت دومرحله‌ای (یا یکی از کدهای پشتیبان) مورد نیاز یا نادرست است.' );
	}

	/**
	 * Display personal TOTP 2FA setup / disable controls inside WordPress User Profile.
	 *
	 * @param WP_User $profileuser Profile user.
	 */
	public static function render_profile_2fa_section( $profileuser ) {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['totp_enabled'] ) ) {
			return;
		}
		$uid     = (int) $profileuser->ID;
		$can_edit = ( $uid === get_current_user_id() ) || current_user_can( 'edit_user', $uid );
		if ( ! $can_edit ) {
			return;
		}
		$enabled = self::is_user_enabled( $uid );
		$backups = get_user_meta( $uid, '_god_sec_totp_backups', true );
		$rem_bak = is_array( $backups ) ? count( $backups ) : 0;

		echo '<h2>احراز هویت دومرحله‌ای (GOD Security 2FA)</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		if ( $enabled ) {
			echo '<tr><th>وضعیت فعلی</th><td><strong style="color:#167443;">فعال</strong> — کدهای پشتیبان باقی‌مانده: <code>' . esc_html( (string) $rem_bak ) . '</code>';
			echo '<br /><label style="margin-top:8px;display:inline-block;"><input type="checkbox" name="god_sec_2fa_disable" value="1" /> غیرفعال‌سازی ورود دومرحله‌ای هنگام ذخیره پروفایل</label></td></tr>';
		} elseif ( $uid === get_current_user_id() ) {
			$pending = (string) get_transient( 'god_sec_totp_pending_' . $uid );
			if ( '' === $pending ) {
				$prep    = self::begin_setup( $uid );
				$pending = isset( $prep['secret'] ) ? $prep['secret'] : '';
			}
			echo '<tr><th>راه‌اندازی Authenticator</th><td>';
			echo '<p>کلید مخفی زیر را در برنامه Google Authenticator یا Authy وارد کنید و سپس کد ۶ رقمی تولیدشده را ثبت نمایید:</p>';
			echo '<p><code dir="ltr" style="font-size:15px;padding:4px 8px;">' . esc_html( $pending ) . '</code></p>';
			echo '<input type="text" name="god_sec_2fa_verify" value="" class="regular-text" dir="ltr" placeholder="کد ۶ رقمی تایید را برای فعال‌سازی وارد کنید" />';
			echo '</td></tr>';
		} else {
			echo '<tr><th>وضعیت فعلی</th><td>غیرفعال (هر کاربر باید 2FA را از پروفایل خودش فعال کند).</td></tr>';
		}
		wp_nonce_field( 'god_sec_profile_2fa_' . $uid, 'god_sec_profile_2fa_nonce' );
		echo '</tbody></table>';
	}

	/**
	 * Display backup codes or 2FA activation errors once after profile update redirect.
	 */
	public static function render_profile_2fa_notice() {
		$uid = get_current_user_id();
		if ( $uid <= 0 ) {
			return;
		}
		$flash = get_transient( 'god_sec_2fa_flash_' . $uid );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( 'god_sec_2fa_flash_' . $uid );
		if ( ! empty( $flash['error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p><strong>GOD Security 2FA:</strong> ' . esc_html( (string) $flash['error'] ) . '</p></div>';
			return;
		}
		if ( ! empty( $flash['backup_codes'] ) && is_array( $flash['backup_codes'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p><strong>GOD Security 2FA فعال شد.</strong> کدهای پشتیبان یکبارمصرف زیر را در جای امن نگهداری کنید (تنها همین یک‌بار نمایش داده می‌شوند):</p>';
			echo '<p dir="ltr" style="font-family:monospace;">' . implode( ' &nbsp;|&nbsp; ', array_map( 'esc_html', $flash['backup_codes'] ) ) . '</p></div>';
		}
	}

	/**
	 * Handle profile form submission to enable or disable 2FA cleanly.
	 *
	 * @param int $user_id Target user ID.
	 */
	public static function save_profile_2fa( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$nonce = isset( $_POST['god_sec_profile_2fa_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['god_sec_profile_2fa_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'god_sec_profile_2fa_' . (int) $user_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! empty( $_POST['god_sec_2fa_disable'] ) ) {
			self::disable_for_user( $user_id );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$code = isset( $_POST['god_sec_2fa_verify'] ) ? sanitize_text_field( wp_unslash( $_POST['god_sec_2fa_verify'] ) ) : '';
		if ( '' !== $code && (int) $user_id === get_current_user_id() ) {
			$secret = (string) get_transient( 'god_sec_totp_pending_' . (int) $user_id );
			$res    = self::enable_for_user( $user_id, $secret, $code );
			if ( ! empty( $res['ok'] ) ) {
				set_transient( 'god_sec_2fa_flash_' . (int) $user_id, array( 'backup_codes' => $res['backup_codes'] ), 5 * MINUTE_IN_SECONDS );
			} else {
				set_transient( 'god_sec_2fa_flash_' . (int) $user_id, array( 'error' => isset( $res['message'] ) ? (string) $res['message'] : 'کد 2FA نامعتبر است.' ), MINUTE_IN_SECONDS );
			}
		}
	}

	/**
	 * Show non-blocking admin security nudge when an administrator has not enabled 2FA yet.
	 */
	public static function render_admin_2fa_nudge() {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['totp_enabled'] ) || empty( $s['totp_nudge_admins'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( $uid <= 0 || self::is_user_enabled( $uid ) ) {
			return;
		}
		$url = admin_url( 'admin.php?page=god-security&tab=security-login' );
		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo '<strong>GOD Security:</strong> برای محافظت کامل در برابر نفوذ به حساب مدیریت، ورود دومرحله‌ای (2FA TOTP) را از <a href="' . esc_url( $url ) . '">بخش مسیر ورود و امنیت</a> یا پروفایل کاربری خود فعال کنید.';
		echo '</p></div>';
	}

	/* ==================================================================
	 * Strong Password Policy & Session Hardening (Idle + Concurrency)
	 * ================================================================== */

	/**
	 * Evaluate a candidate password against strong complexity & common-password rules.
	 *
	 * @param string $password Plaintext candidate password.
	 * @param string $username Account login to forbid inside password.
	 * @param int    $min_len  Minimum character length (default 10).
	 * @return true|WP_Error
	 */
	public static function check_password_policy( $password, $username = '', $min_len = 10 ) {
		$password = (string) $password;
		$min_len  = max( 8, min( 64, (int) $min_len ) );
		if ( mb_strlen( $password, 'UTF-8' ) < $min_len ) {
			return new WP_Error( 'god_sec_weak_password', sprintf( 'رمز عبور باید حداقل %d کاراکتر داشته باشد.', $min_len ) );
		}
		if ( ! preg_match( '/[a-z]/', $password ) || ! preg_match( '/[A-Z]/', $password ) || ! preg_match( '/\d/', $password ) ) {
			return new WP_Error( 'god_sec_weak_password', 'رمز عبور باید ترکیبی از حروف کوچک انگلیسی، حروف بزرگ و عدد باشد.' );
		}
		$clean_user = strtolower( trim( (string) $username ) );
		if ( strlen( $clean_user ) >= 3 && false !== strpos( strtolower( $password ), $clean_user ) ) {
			return new WP_Error( 'god_sec_weak_password', 'رمز عبور نباید شامل نام کاربری باشد.' );
		}
		$common = array( '1234567890', 'password123', 'admin12345', 'qwerty12345', 'wordpress123', 'welcome123', '123456789a', 'p@ssw0rd123', 'password1234', 'admin123456', 'Aa12345678' );
		if ( in_array( strtolower( $password ), array_map( 'strtolower', $common ), true ) ) {
			return new WP_Error( 'god_sec_weak_password', 'این رمز عبور در فهرست رمزهای رایج ناامن قرار دارد؛ عبارت پیچیده‌تری انتخاب کنید.' );
		}
		return true;
	}

	/**
	 * Determine whether a user/role falls under configured password policy scope.
	 *
	 * @param WP_User|stdClass $user  Target user object.
	 * @param string           $scope 'privileged'|'all'.
	 * @return bool
	 */
	private static function is_user_in_password_scope( $user, $scope ) {
		if ( 'all' === $scope ) {
			return true;
		}
		$roles = isset( $user->roles ) ? (array) $user->roles : array();
		if ( isset( $user->role ) && is_string( $user->role ) && '' !== $user->role ) {
			$roles[] = $user->role;
		}
		$privileged = array( 'administrator', 'editor', 'shop_manager' );
		if ( array_intersect( $roles, $privileged ) ) {
			return true;
		}
		if ( isset( $user->ID ) && (int) $user->ID > 0 ) {
			return user_can( (int) $user->ID, 'manage_options' ) || user_can( (int) $user->ID, 'edit_others_posts' ) || user_can( (int) $user->ID, 'promote_users' );
		}
		return false;
	}

	/**
	 * Enforce password policy on WP user create / profile password update.
	 *
	 * @param WP_Error $errors Validation errors.
	 * @param bool     $update Whether updating existing user.
	 * @param stdClass $user   Submitted user data.
	 */
	public static function filter_profile_password( $errors, $update, $user ) {
		if ( empty( $user->user_pass ) ) {
			return;
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['password_policy_enabled'] ) ) {
			return;
		}
		$target   = ( $update && ! empty( $user->ID ) ) ? get_user_by( 'id', (int) $user->ID ) : $user;
		$in_scope = ( $target && self::is_user_in_password_scope( $target, (string) $s['password_policy_scope'] ) )
			|| self::is_user_in_password_scope( $user, (string) $s['password_policy_scope'] );
		if ( $in_scope ) {
			$res = self::check_password_policy( $user->user_pass, isset( $user->user_login ) ? $user->user_login : '', (int) $s['password_min_length'] );
			if ( is_wp_error( $res ) ) {
				$errors->add( 'god_sec_weak_password', $res->get_error_message() );
			}
		}
	}

	/**
	 * Enforce password policy on wp-login.php?action=rp password reset.
	 *
	 * @param WP_Error         $errors Errors object.
	 * @param WP_User|WP_Error $user   User object.
	 */
	public static function filter_reset_password( $errors, $user ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return;
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['password_policy_enabled'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$pass = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : '';
		if ( '' !== $pass && self::is_user_in_password_scope( $user, (string) $s['password_policy_scope'] ) ) {
			$res = self::check_password_policy( $pass, $user->user_login, (int) $s['password_min_length'] );
			if ( is_wp_error( $res ) ) {
				$errors->add( 'god_sec_weak_password', $res->get_error_message() );
			}
		}
	}

	/**
	 * Pure check whether a session idle timestamp has exceeded configured timeout minutes.
	 *
	 * @param int      $last_seen Last seen Unix timestamp.
	 * @param int      $idle_mins Configured idle timeout minutes (0 = disabled).
	 * @param int|null $now       Optional current Unix timestamp for testing.
	 * @return bool
	 */
	public static function is_session_idle_expired( $last_seen, $idle_mins, $now = null ) {
		$idle_mins = (int) $idle_mins;
		if ( $idle_mins <= 0 || (int) $last_seen <= 0 ) {
			return false;
		}
		$cur = null === $now ? time() : (int) $now;
		return ( $cur - (int) $last_seen ) > ( $idle_mins * MINUTE_IN_SECONDS );
	}

	/**
	 * Track activity and expire idle wp-admin sessions when `session_idle_mins > 0`.
	 */
	public static function enforce_session_idle_timeout() {
		if ( ! is_user_logged_in() || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		$s         = God_Seo_Security_Data::settings();
		$idle_mins = isset( $s['session_idle_mins'] ) ? (int) $s['session_idle_mins'] : 0;
		if ( $idle_mins <= 0 ) {
			return;
		}
		$token = wp_get_session_token();
		if ( '' === (string) $token ) {
			return;
		}
		$uid  = get_current_user_id();
		$hash = hash( 'sha256', $token );
		$map  = get_user_meta( $uid, '_god_sec_session_seen', true );
		$map  = is_array( $map ) ? $map : array();
		$now  = time();

		if ( isset( $map[ $hash ] ) && self::is_session_idle_expired( (int) $map[ $hash ], $idle_mins, $now ) ) {
			$expired_user = wp_get_current_user()->user_login;
			unset( $map[ $hash ] );
			update_user_meta( $uid, '_god_sec_session_seen', array_slice( $map, -10, 10, true ) );
			WP_Session_Tokens::get_instance( $uid )->destroy( $token );
			wp_clear_auth_cookie();
			wp_set_current_user( 0 );
			God_Seo_Security_Data::log_event(
				'session_idle_expired',
				'low',
				'نشست کاربری پس از بی‌فعالی طولانی‌مدت به صورت امن بسته شد.',
				array( 'username' => $expired_user )
			);
			if ( wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => 'نشست کاربری منقضی شده است؛ لطفاً دوباره وارد شوید.' ), 401 );
			}
			if ( ! headers_sent() && is_admin() ) {
				wp_safe_redirect( wp_login_url() );
				exit;
			}
			return;
		}

		// Throttle usermeta writes to at most once every 60 seconds per session.
		if ( ! isset( $map[ $hash ] ) || ( $now - (int) $map[ $hash ] ) >= 60 ) {
			$map[ $hash ] = $now;
			update_user_meta( $uid, '_god_sec_session_seen', array_slice( $map, -10, 10, true ) );
		}
	}

	/**
	 * Trim excess concurrent active sessions on login when `max_concurrent_sessions > 0`.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       Authenticated user.
	 */
	public static function enforce_concurrent_sessions( $user_login, $user ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return;
		}
		$s   = God_Seo_Security_Data::settings();
		$max = isset( $s['max_concurrent_sessions'] ) ? (int) $s['max_concurrent_sessions'] : 0;
		if ( $max <= 0 ) {
			return;
		}
		$tokens = get_user_meta( $user->ID, 'session_tokens', true );
		if ( ! is_array( $tokens ) || count( $tokens ) <= $max ) {
			return;
		}
		uasort(
			$tokens,
			function ( $a, $b ) {
				$la = isset( $a['login'] ) ? (int) $a['login'] : 0;
				$lb = isset( $b['login'] ) ? (int) $b['login'] : 0;
				return $lb - $la;
			}
		);
		$kept = array_slice( $tokens, 0, $max, true );
		update_user_meta( $user->ID, 'session_tokens', $kept );
		God_Seo_Security_Data::log_event(
			'session_trimmed',
			'low',
			sprintf( 'نشست‌های اضافی هم‌زمان برای کاربر %s محدود و قدیمی‌ترین نشست بسته شد (سقف: %d).', $user_login, $max ),
			array( 'username' => $user_login )
		);
	}
}
