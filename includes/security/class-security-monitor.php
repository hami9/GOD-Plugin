<?php
/**
 * GOD Security — Activity Audit Log, Throttled Email Alerts, 404 Flood Limiter,
 * Malware/Backdoor Heuristic Scanner, Environment Surface Audit & Safe CSV Export.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Monitor {

	const SCAN_OPT = 'god_seo_security_malware_scan';

	/**
	 * Boot activity audit, 404 flood rate limiter, and optional XML-RPC / Application Password kill switches.
	 */
	public static function boot() {
		$s = God_Seo_Security_Data::settings();

		if ( ! empty( $s['activity_audit_enabled'] ) ) {
			add_action( 'user_register', array( __CLASS__, 'on_user_register' ), 10, 1 );
			add_action( 'set_user_role', array( __CLASS__, 'on_set_user_role' ), 10, 3 );
			add_action( 'add_user_role', array( __CLASS__, 'on_add_user_role' ), 10, 2 );
			add_action( 'delete_user', array( __CLASS__, 'on_delete_user' ), 10, 1 );
			add_action( 'activated_plugin', array( __CLASS__, 'on_activated_plugin' ), 10, 1 );
			add_action( 'deactivated_plugin', array( __CLASS__, 'on_deactivated_plugin' ), 10, 1 );
			add_action( 'switch_theme', array( __CLASS__, 'on_switch_theme' ), 10, 1 );
			add_action( 'retrieve_password', array( __CLASS__, 'on_retrieve_password' ), 10, 1 );
			add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrader_complete' ), 10, 2 );
			add_action( 'wp_create_application_password', array( __CLASS__, 'on_app_password_created' ), 10, 4 );
			add_action( 'after_password_reset', array( __CLASS__, 'on_password_reset' ), 10, 1 );
			add_action( 'profile_update', array( __CLASS__, 'on_profile_update' ), 10, 2 );

			foreach ( array( 'admin_email', 'default_role', 'users_can_register', 'siteurl', 'home' ) as $opt ) {
				add_action(
					'update_option_' . $opt,
					function ( $old_val, $new_val ) use ( $opt ) {
						self::on_critical_option_change( $opt, $old_val, $new_val );
					},
					10,
					2
				);
			}
		}

		add_action( 'template_redirect', array( __CLASS__, 'maybe_track_404_flood' ), 99 );

		if ( ! empty( $s['xmlrpc_disable_all'] ) && ! God_Seo_Security_Loader::is_safe_mode() ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_action( 'init', array( __CLASS__, 'block_full_xmlrpc_request' ), 0 );
		}

		if ( ! empty( $s['disable_app_passwords'] ) && ! God_Seo_Security_Loader::is_safe_mode() ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
	}

	/**
	 * Block direct xmlrpc.php requests with 403 when full XML-RPC kill switch is active.
	 */
	public static function block_full_xmlrpc_request() {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			God_Seo_Security_Data::log_event( 'xmlrpc_blocked', 'medium', 'درخواست به مسیر xmlrpc.php طبق تنظیم امنیتی مسدود شد.' );
			God_Seo_Security_Firewall::terminate_blocked_request( 403, 'XML-RPC غیرفعال است', 'سرویس XML-RPC توسط مدیر امنیت سایت غیرفعال شده است.' );
		}
	}

	/* ==================================================================
	 * 1. Activity Audit Log Hooks (ممیزی تغییرات حیاتی حساب و هسته)
	 * ================================================================== */

	/**
	 * Record new user registration.
	 *
	 * @param int $user_id Newly created user ID.
	 */
	public static function on_user_register( $user_id ) {
		$u     = get_user_by( 'id', (int) $user_id );
		$roles = $u ? implode( ',', (array) $u->roles ) : '';
		$sev   = ( $u && in_array( 'administrator', (array) $u->roles, true ) ) ? 'critical' : 'low';
		$msg   = sprintf( 'حساب کاربری جدید ایجاد شد: %s (نقش: %s)', $u ? $u->user_login : '#' . $user_id, $roles ?: 'none' );
		God_Seo_Security_Data::log_event( 'user_created', $sev, $msg, array( 'username' => $u ? $u->user_login : '' ) );
		if ( 'critical' === $sev ) {
			self::maybe_send_alert( 'user_created', 'critical', $msg );
		}
	}

	/**
	 * Record user role escalation/change cleanly (ignores initial assignment on user creation).
	 *
	 * @param int    $user_id   User ID.
	 * @param string $role      New role.
	 * @param array  $old_roles Prior roles.
	 */
	public static function on_set_user_role( $user_id, $role, $old_roles ) {
		if ( empty( $old_roles ) ) {
			return;
		}
		$u   = get_user_by( 'id', (int) $user_id );
		$sev = ( 'administrator' === $role ) ? 'critical' : 'medium';
		$msg = sprintf( 'نقش کاربر %s تغییر یافت (%s ← %s)', $u ? $u->user_login : '#' . $user_id, implode( ',', (array) $old_roles ), $role );
		God_Seo_Security_Data::log_event( 'role_changed', $sev, $msg, array( 'username' => $u ? $u->user_login : '' ) );
		if ( 'critical' === $sev ) {
			self::maybe_send_alert( 'role_changed', 'critical', $msg );
		}
	}

	/**
	 * Record secondary role addition (catches `$user->add_role('administrator')` which skips `set_user_role`).
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    Added role.
	 */
	public static function on_add_user_role( $user_id, $role ) {
		$u   = get_user_by( 'id', (int) $user_id );
		$sev = ( 'administrator' === $role ) ? 'critical' : 'medium';
		$msg = sprintf( 'نقش جدید به کاربر %s اضافه شد: %s', $u ? $u->user_login : '#' . $user_id, sanitize_key( (string) $role ) );
		God_Seo_Security_Data::log_event( 'role_changed', $sev, $msg, array( 'username' => $u ? $u->user_login : '' ) );
		if ( 'critical' === $sev ) {
			self::maybe_send_alert( 'role_changed', 'critical', $msg );
		}
	}

	/**
	 * Audit plugin or theme installations and updates via WordPress Upgrader.
	 *
	 * @param mixed $upgrader WP_Upgrader instance.
	 * @param array $options  Action/type/plugins/themes payload.
	 */
	public static function on_upgrader_complete( $upgrader, $options ) {
		if ( ! is_array( $options ) || empty( $options['type'] ) ) {
			return;
		}
		$type   = (string) $options['type'];
		$action = isset( $options['action'] ) ? (string) $options['action'] : 'update';
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) || ! in_array( $action, array( 'install', 'update' ), true ) ) {
			return;
		}
		$actor  = wp_get_current_user();
		$uname  = ( $actor && $actor->ID ) ? $actor->user_login : '';
		$items  = array();
		if ( 'plugin' === $type && ! empty( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
			$items = array_slice( array_map( 'sanitize_text_field', $options['plugins'] ), 0, 5 );
		} elseif ( 'theme' === $type && ! empty( $options['themes'] ) && is_array( $options['themes'] ) ) {
			$items = array_slice( array_map( 'sanitize_text_field', $options['themes'] ), 0, 5 );
		}
		$sev   = ( 'install' === $action ) ? 'high' : 'low';
		$etype = ( 'plugin' === $type ) ? 'plugin_installed' : 'theme_installed';
		$label = ( 'plugin' === $type ? 'افزونه' : 'قالب' ) . ( 'install' === $action ? ' نصب شد' : ' به‌روزرسانی شد' );
		$msg   = $label . ( ! empty( $items ) ? ': ' . implode( ', ', $items ) : '' );
		God_Seo_Security_Data::log_event( $etype, $sev, $msg, array( 'username' => $uname ) );
	}

	/**
	 * Audit WordPress Application Password creation (high-risk stealth persistence vector).
	 *
	 * @param int    $user_id  Target user ID.
	 * @param array  $new_item Created item metadata.
	 * @param string $password Plaintext password (never logged).
	 * @param array  $args     Creation args.
	 */
	public static function on_app_password_created( $user_id, $new_item, $password, $args ) {
		$u    = get_user_by( 'id', (int) $user_id );
		$name = is_array( $new_item ) && ! empty( $new_item['name'] ) ? sanitize_text_field( (string) $new_item['name'] ) : 'unnamed';
		$msg  = sprintf( 'رمز اپلیکیشن (Application Password) جدید ساخته شد برای %s (%s)', $u ? $u->user_login : '#' . $user_id, $name );
		God_Seo_Security_Data::log_event( 'app_password_created', 'high', $msg, array( 'username' => $u ? $u->user_login : '' ) );
		self::maybe_send_alert( 'app_password_created', 'high', $msg );
	}

	/**
	 * Audit completed password resets, escalating severity for privileged accounts.
	 *
	 * @param WP_User $user Reset target user.
	 */
	public static function on_password_reset( $user ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return;
		}
		$priv = user_can( $user, 'manage_options' ) || user_can( $user, 'manage_woocommerce' );
		$sev  = $priv ? 'high' : 'medium';
		$msg  = sprintf( 'رمز عبور حساب %s از طریق بازیابی تغییر کرد.', $user->user_login );
		God_Seo_Security_Data::log_event( 'admin_account_changed', $sev, $msg, array( 'username' => $user->user_login ) );
		if ( $priv ) {
			self::maybe_send_alert( 'admin_account_changed', 'high', $msg );
		}
	}

	/**
	 * Audit privileged account email or password modifications cleanly.
	 *
	 * @param int     $user_id       Updated user ID.
	 * @param WP_User $old_user_data Prior user object.
	 */
	public static function on_profile_update( $user_id, $old_user_data ) {
		$new_u = get_user_by( 'id', (int) $user_id );
		if ( ! ( $new_u instanceof WP_User ) || ! ( $old_user_data instanceof WP_User ) ) {
			return;
		}
		if ( ! user_can( $new_u, 'manage_options' ) && ! user_can( $new_u, 'manage_woocommerce' ) ) {
			return;
		}
		$changes = array();
		if ( (string) $old_user_data->user_email !== (string) $new_u->user_email ) {
			$changes[] = 'ایمیل (' . sanitize_email( $new_u->user_email ) . ')';
		}
		if ( (string) $old_user_data->user_pass !== (string) $new_u->user_pass ) {
			$changes[] = 'رمز عبور';
		}
		if ( ! empty( $changes ) ) {
			$msg = sprintf( 'اطلاعات حساس حساب مدیر %s تغییر کرد: %s', $new_u->user_login, implode( ' و ', $changes ) );
			God_Seo_Security_Data::log_event( 'admin_account_changed', 'high', $msg, array( 'username' => $new_u->user_login ) );
			self::maybe_send_alert( 'admin_account_changed', 'high', $msg );
		}
	}

	/**
	 * Record user deletion.
	 *
	 * @param int $user_id Deleted user ID.
	 */
	public static function on_delete_user( $user_id ) {
		$u = get_user_by( 'id', (int) $user_id );
		God_Seo_Security_Data::log_event(
			'user_deleted',
			'medium',
			'حساب کاربری حذف شد: ' . ( $u ? $u->user_login : '#' . $user_id ),
			array( 'username' => $u ? $u->user_login : '' )
		);
	}

	/**
	 * Record plugin activation.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function on_activated_plugin( $plugin ) {
		God_Seo_Security_Data::log_event( 'plugin_activated', 'medium', 'افزونه فعال شد: ' . sanitize_text_field( (string) $plugin ) );
	}

	/**
	 * Record plugin deactivation.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function on_deactivated_plugin( $plugin ) {
		God_Seo_Security_Data::log_event( 'plugin_deactivated', 'medium', 'افزونه غیرفعال شد: ' . sanitize_text_field( (string) $plugin ) );
	}

	/**
	 * Record theme switch.
	 *
	 * @param string $new_name Activated theme name.
	 */
	public static function on_switch_theme( $new_name ) {
		God_Seo_Security_Data::log_event( 'theme_switched', 'high', 'قالب سایت تغییر یافت: ' . sanitize_text_field( (string) $new_name ) );
	}

	/**
	 * Record password reset email request.
	 *
	 * @param string $user_login Account username.
	 */
	public static function on_retrieve_password( $user_login ) {
		God_Seo_Security_Data::log_event( 'password_reset_req', 'low', 'درخواست بازیابی رمز عبور ثبت شد برای: ' . sanitize_user( (string) $user_login ), array( 'username' => (string) $user_login ) );
	}

	/**
	 * Audit sensitive core WordPress option changes (`admin_email`, `default_role`, etc.).
	 *
	 * @param string $option  Option name.
	 * @param mixed  $old_val Previous value.
	 * @param mixed  $new_val New value.
	 */
	public static function on_critical_option_change( $option, $old_val, $new_val ) {
		if ( (string) $old_val === (string) $new_val ) {
			return;
		}
		$high_risk = ( 'default_role' === $option && 'administrator' === (string) $new_val ) || 'admin_email' === $option || 'siteurl' === $option || 'home' === $option || ( 'users_can_register' === $option && ! empty( $new_val ) );
		$sev       = $high_risk ? 'critical' : 'high';
		$msg       = sprintf( 'تنظیم حیاتی وردپرس (%s) تغییر کرد: %s', $option, mb_substr( sanitize_text_field( (string) $new_val ), 0, 80, 'UTF-8' ) );
		God_Seo_Security_Data::log_event( 'option_critical', $sev, $msg );
		if ( 'critical' === $sev ) {
			self::maybe_send_alert( 'option_critical_' . $option, 'critical', $msg );
		}
	}

	/* ==================================================================
	 * 2. Throttled Email Security Alerts (هشدار ایمیلی با کنترل کول‌داون)
	 * ================================================================== */

	/**
	 * Construct email recipient, subject and body for a security incident alert cleanly.
	 *
	 * @param string $event_type Event identifier.
	 * @param string $severity   low|medium|high|critical.
	 * @param string $summary    Human summary.
	 * @param array  $extra      Optional context (ip, uri).
	 * @return array{to:string,subject:string,body:string}
	 */
	public static function build_alert_email( $event_type, $severity, $summary, $extra = array() ) {
		$s         = God_Seo_Security_Data::settings();
		$to        = ! empty( $s['alerts_email'] ) ? $s['alerts_email'] : (string) get_option( 'admin_email', '' );
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$ip        = isset( $extra['ip'] ) ? (string) $extra['ip'] : God_Seo_Security_Loader::client_ip();

		$subject = sprintf( '[GOD Security - %s] %s (%s)', strtoupper( $severity ), $site_name, $event_type );
		$body    = implode(
			"\n",
			array(
				'هشدار امنیتی GOD Security روی وب‌سایت: ' . $site_name . ' (' . home_url() . ')',
				str_repeat( '-', 50 ),
				'رویداد: ' . $event_type,
				'شدت: ' . $severity,
				'توضیح: ' . $summary,
				'IP مبدا: ' . ( '' !== $ip ? God_Seo_Security_Loader::format_ip_for_log( $ip ) : '—' ),
				'زمان (UTC): ' . gmdate( 'Y-m-d H:i:s' ),
				'',
				'مشاهده جزئیات کامل در پیشخوان:',
				admin_url( 'admin.php?page=god-security&tab=security-audit' ),
			)
		);

		return array(
			'to'      => sanitize_email( $to ),
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Send a cooldown-throttled security email alert via `wp_mail()`.
	 *
	 * @param string $event_type Event key (also cooldown bucket).
	 * @param string $severity   Severity level.
	 * @param string $summary    Alert text.
	 * @param array  $extra      Optional extra metadata.
	 * @param bool   $force      Force send ignoring `alerts_enabled` and cooldown (for manual test email).
	 * @return array{sent:bool,reason:string}
	 */
	public static function maybe_send_alert( $event_type, $severity, $summary, $extra = array(), $force = false ) {
		$s = God_Seo_Security_Data::settings();
		if ( ! $force && empty( $s['alerts_enabled'] ) ) {
			return array( 'sent' => false, 'reason' => 'alerts_disabled' );
		}
		$cd_key = 'god_sec_alert_cd_' . md5( (string) $event_type );
		if ( ! $force && get_transient( $cd_key ) ) {
			return array( 'sent' => false, 'reason' => 'cooldown_active' );
		}
		$mail = self::build_alert_email( $event_type, $severity, $summary, $extra );
		if ( '' === $mail['to'] || ! is_email( $mail['to'] ) ) {
			return array( 'sent' => false, 'reason' => 'invalid_email' );
		}
		$mins = isset( $s['alerts_cooldown_mins'] ) ? max( 1, (int) $s['alerts_cooldown_mins'] ) : 15;
		set_transient( $cd_key, time(), $mins * MINUTE_IN_SECONDS );
		$ok = (bool) wp_mail( $mail['to'], $mail['subject'], $mail['body'] );
		return array(
			'sent'   => $ok,
			'reason' => $ok ? 'sent' : 'wp_mail_failed',
		);
	}

	/* ==================================================================
	 * 3. 404 Flood / Scanner Rate Limiter (ضد اسکنر مسیرهای ناموجود)
	 * ================================================================== */

	/**
	 * Identify verified search engine & AI GEO crawlers to exempt from 404 rate limiting.
	 *
	 * @param string $ua HTTP User-Agent string.
	 * @return bool
	 */
	public static function is_trusted_crawler( $ua ) {
		if ( '' === trim( (string) $ua ) ) {
			return false;
		}
		return (bool) preg_match( '/\b(Googlebot|Bingbot|YandexBot|DuckDuckBot|Applebot|OAI-SearchBot|GPTBot|ClaudeBot|PerplexityBot)\b/i', (string) $ua );
	}

	/**
	 * Record a 404 hit for an IP within a 5-minute sliding window and ban offenders automatically.
	 *
	 * @param string $ip Client IP.
	 * @param string $ua HTTP User-Agent.
	 * @return array{count:int,banned:bool,skipped:bool}
	 */
	public static function record_404_hit( $ip, $ua = '' ) {
		$s  = God_Seo_Security_Data::settings();
		$ip = trim( (string) $ip );
		if ( empty( $s['rate_limit_404_enabled'] ) || '' === $ip || self::is_trusted_crawler( $ua ) ) {
			return array( 'count' => 0, 'banned' => false, 'skipped' => true );
		}
		foreach ( God_Seo_Security_Data::active_rules()['allow'] as $rule ) {
			if ( God_Seo_Security_Firewall::ip_in_cidr( $ip, $rule['ip_cidr'] ) ) {
				return array( 'count' => 0, 'banned' => false, 'skipped' => true );
			}
		}

		$key   = 'god_sec_404_' . God_Seo_Security_Loader::ip_hash( $ip );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 5 * MINUTE_IN_SECONDS );

		$limit  = max( 5, (int) $s['rate_limit_404_max'] );
		$banned = false;
		if ( $count >= $limit ) {
			delete_transient( $key );
			$esc_key = 'god_sec_404_esc_' . God_Seo_Security_Loader::ip_hash( $ip );
			$strikes = (int) get_transient( $esc_key ) + 1;
			$ladder  = array( 1 => 30, 2 => 120, 3 => 480 );
			$mins    = isset( $ladder[ $strikes ] ) ? $ladder[ $strikes ] : 1440;
			set_transient( $esc_key, $strikes, 7 * DAY_IN_SECONDS );

			God_Seo_Security_Data::add_rule( 'block', $ip, sprintf( 'محدودیت نرخ ۴۰۴ (اسکنر مسیر: %d خطای ۴۰۴ | سابقه #%d | %d دقیقه)', $count, $strikes, $mins ), 'flood_404', $mins );
			God_Seo_Security_Data::log_event( 'flood_404', $strikes >= 2 ? 'critical' : 'high', sprintf( 'حمله اسکن مسیر ۴۰۴ شناسایی و IP به مدت %d دقیقه مسدود شد (%d خطا).', $mins, $count ), array( 'ip' => $ip ) );
			self::maybe_send_alert( 'flood_404', 'high', sprintf( 'مسدودسازی IP به مدت %d دقیقه به دلیل اسکن انبوه صفحات ۴۰۴', $mins ), array( 'ip' => $ip ) );
			$banned = true;
		}
		return array( 'count' => $count, 'banned' => $banned, 'skipped' => false );
	}

	/**
	 * Track live anonymous HTTP 404 hits cleanly without blocking admins/SEO crawlers.
	 */
	public static function maybe_track_404_flood() {
		if ( is_admin() || is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		// Our own link checker visits dead links on purpose: never ban this server for it.
		if ( ! is_404() || God_Seo_Link_Genius::is_own_audit_request() ) {
			return;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore
		self::record_404_hit( God_Seo_Security_Loader::client_ip(), $ua );
	}

	/* ==================================================================
	 * 4. Heuristic Malware Scanner & Environment Surface Audit
	 * ================================================================== */

	/**
	 * Analyze PHP source text against curated low-false-positive webshell & backdoor patterns.
	 *
	 * @param string $content    PHP source contents.
	 * @param string $rel_path   Relative path label for findings.
	 * @param bool   $in_uploads True when file resides in wp-content/uploads/.
	 * @return array List of matched suspicious signatures.
	 */
	public static function scan_file_content( $content, $rel_path, $in_uploads = false ) {
		$patterns = array(
			array(
				'rule'     => 'eval_obfuscated',
				'severity' => 'critical',
				'rx'       => '/\b(?:eval|assert)\s*\(\s*(?:@?\s*)?(?:base64_decode|gzinflate|gzuncompress|str_rot13|rawurldecode)\s*\(/i',
				'label'    => 'تزریق eval/assert روی رشته کدگذاری‌شده',
			),
			array(
				'rule'     => 'preg_replace_eval',
				'severity' => 'high',
				'rx'       => '/\bpreg_replace\s*\(\s*[\'"][^\'"]+\/[a-z]*e[a-z]*[\'"]/i',
				'label'    => 'اجرای کد با پرچم منسوخ /e در preg_replace',
			),
			array(
				'rule'     => 'hex_include',
				'severity' => 'critical',
				'rx'       => '/@?(?:include|require)(?:_once)?\s*\(?\s*[\'"][^\'"]*\\\\x[0-9a-f]{2}(?:\\\\x[0-9a-f]{2}){3,}/i',
				'label'    => 'لود فایل پنهان‌شده با بایت‌های هگز (\x..)',
			),
			array(
				'rule'     => 'known_webshell',
				'severity' => 'critical',
				'rx'       => '/\b(?:FilesMan|WSO\s*2\.|c99shell|r57shell|b374k|IndoXploit|Alfa-Team)\b/i',
				'label'    => 'امضای شناخته‌شده Webshell',
			),
			array(
				'rule'     => 'superglobal_exec',
				'severity' => 'critical',
				'rx'       => '/\b(?:shell_exec|passthru|system|proc_open|popen)\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)\b/i',
				'label'    => 'اجرای مستقیم دستور سیستمی از ورودی کاربر',
			),
			array(
				'rule'     => 'dynamic_superglobal_call',
				'severity' => 'critical',
				'rx'       => '/(?:\$_(?:GET|POST|REQUEST|COOKIE)\s*\[[^\]]+\]\s*\(|\bcall_user_func(?:_array)?\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)\b)/i',
				'label'    => 'فراخوانی داینامیک تابع از ورودی کاربر (Webshell Call)',
			),
			array(
				'rule'     => 'file_write_superglobal',
				'severity' => 'critical',
				'rx'       => '/\bfile_put_contents\s*\([^;]{0,120}\.php[\'"][^;]{0,120}(?:\$_(?:POST|GET|REQUEST)|php:\/\/input)/i',
				'label'    => 'نوشتن فایل PHP از ورودی مستقیم HTTP (Dropper)',
			),
			array(
				'rule'     => 'create_function_obfuscated',
				'severity' => 'critical',
				'rx'       => '/\bcreate_function\s*\([^;]{0,160}(?:base64_decode|gzinflate|str_rot13|\$_(?:POST|GET|REQUEST))/i',
				'label'    => 'بک‌دور create_function کدگذاری‌شده',
			),
			array(
				'rule'     => 'chr_concat_eval',
				'severity' => 'high',
				'rx'       => '/\beval\s*\(\s*(?:chr\s*\(\s*\d+\s*\)\s*\.){4,}/i',
				'label'    => 'اجرای eval با سرهم‌بندی کاراکتری chr()',
			),
		);
		if ( $in_uploads ) {
			$patterns[] = array(
				'rule'     => 'uploads_php_exec',
				'severity' => 'critical',
				'rx'       => '/\b(?:move_uploaded_file|eval|assert|base64_decode|shell_exec|system|passthru)\s*\(/i',
				'label'    => 'کد اجرایی مخرب درون پوشه آپلودها',
			);
		}

		$hits = array();
		foreach ( $patterns as $p ) {
			if ( preg_match( $p['rx'], (string) $content, $m, PREG_OFFSET_CAPTURE ) ) {
				$offset = isset( $m[0][1] ) ? (int) $m[0][1] : 0;
				$line   = substr_count( substr( (string) $content, 0, $offset ), "\n" ) + 1;
				$hits[] = array(
					'file'     => $rel_path,
					'rule'     => $p['rule'],
					'severity' => $p['severity'],
					'line'     => $line,
					'label'    => $p['label'],
				);
			}
		}
		return $hits;
	}

	/**
	 * Run bounded heuristic malware/backdoor scan across active theme, mu-plugins, uploads & wp-config.
	 *
	 * @param int $max_files Safety file limit to stay fast under admin/REST timeout.
	 * @return array{scanned:int,findings:array,saved:int}
	 */
	public static function scan_malware( $max_files = 400 ) {
		$targets  = array();
		$themes   = array_unique( array_filter( array( get_stylesheet_directory(), get_template_directory() ) ) );
		foreach ( $themes as $td ) {
			if ( is_dir( $td ) ) {
				$targets[] = array( 'dir' => $td, 'uploads' => false );
			}
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
			$targets[] = array( 'dir' => WPMU_PLUGIN_DIR, 'uploads' => false );
		}
		$up = wp_upload_dir();
		if ( ! empty( $up['basedir'] ) && is_dir( $up['basedir'] ) ) {
			$targets[] = array( 'dir' => $up['basedir'], 'uploads' => true );
		}

		$scanned  = 0;
		$findings = array();
		$root_ab  = untrailingslashit( ABSPATH );
		$sec_dir  = wp_normalize_path( untrailingslashit( __DIR__ ) );

		foreach ( $targets as $t ) {
			$real = realpath( $t['dir'] );
			if ( false === $real || ! is_readable( $real ) ) {
				continue;
			}
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ) );
			$it->setMaxDepth( 6 );
			foreach ( $it as $file ) {
				if ( $scanned >= $max_files || count( $findings ) >= 50 ) {
					break 2;
				}
				if ( ! $file->isFile() || ! preg_match( '/\.(?:php[0-9]?|phtml|phar|inc)$/i', $file->getFilename() ) ) {
					continue;
				}
				$norm = wp_normalize_path( $file->getPathname() );
				if ( false !== strpos( $norm, '/vendor/' ) || false !== strpos( $norm, '/node_modules/' ) || false !== strpos( $norm, '/.git/' ) || 0 === strpos( $norm, $sec_dir . '/' ) ) {
					continue;
				}
				if ( $file->getSize() > 512 * 1024 ) {
					continue;
				}
				$scanned++;
				$raw = is_readable( $norm ) ? (string) @file_get_contents( $norm ) : ''; // phpcs:ignore
				if ( '' !== $raw ) {
					$rel  = ltrim( str_replace( wp_normalize_path( $root_ab ), '', $norm ), '/' );
					$hits = self::scan_file_content( $raw, $rel, ! empty( $t['uploads'] ) );
					foreach ( $hits as $h ) {
						$findings[] = $h;
					}
				}
			}
		}

		if ( file_exists( ABSPATH . 'wp-config.php' ) && is_readable( ABSPATH . 'wp-config.php' ) ) {
			$scanned++;
			$cfg  = (string) @file_get_contents( ABSPATH . 'wp-config.php', false, null, 0, 262144 ); // phpcs:ignore
			$hits = self::scan_file_content( $cfg, 'wp-config.php', false );
			foreach ( $hits as $h ) {
				$findings[] = $h;
			}
		}

		// Also scan root ABSPATH/*.php files (non-recursive) to catch dropped webshells in webroot.
		$root_php = @glob( trailingslashit( ABSPATH ) . '*.php' ); // phpcs:ignore
		if ( is_array( $root_php ) ) {
			foreach ( $root_php as $rp ) {
				if ( $scanned >= $max_files + 40 || count( $findings ) >= 50 ) {
					break;
				}
				$base = basename( $rp );
				if ( 'wp-config.php' === $base || ! is_file( $rp ) || ! is_readable( $rp ) || filesize( $rp ) > 512 * 1024 ) {
					continue;
				}
				$scanned++;
				$raw = (string) @file_get_contents( $rp ); // phpcs:ignore
				if ( '' !== $raw ) {
					foreach ( self::scan_file_content( $raw, $base, false ) as $h ) {
						$findings[] = $h;
					}
				}
			}
		}

		$result = array(
			'scanned'  => $scanned,
			'findings' => $findings,
			'saved'    => time(),
		);
		update_option( self::SCAN_OPT, $result, false );
		if ( ! empty( $findings ) ) {
			God_Seo_Security_Data::log_event( 'malware_found', 'critical', sprintf( 'اسکن بدافزار %d مورد مشکوک شناسایی کرد.', count( $findings ) ) );
		}
		return $result;
	}

	/**
	 * Audit WordPress environment, database prefix, pending local update counts & dangerous config surfaces.
	 *
	 * @return array Structured surface checks + counters (zero outbound HTTP calls).
	 */
	public static function audit_environment() {
		global $wpdb;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$up_plugins = get_site_transient( 'update_plugins' );
		$up_themes  = get_site_transient( 'update_themes' );
		$up_core    = get_site_transient( 'update_core' );

		$plugin_updates = ( is_object( $up_plugins ) && ! empty( $up_plugins->response ) ) ? count( (array) $up_plugins->response ) : 0;
		$theme_updates  = ( is_object( $up_themes ) && ! empty( $up_themes->response ) ) ? count( (array) $up_themes->response ) : 0;
		$core_updates   = 0;
		if ( is_object( $up_core ) && ! empty( $up_core->updates ) && is_array( $up_core->updates ) ) {
			foreach ( $up_core->updates as $u ) {
				if ( isset( $u->response ) && 'upgrade' === $u->response ) {
					$core_updates++;
				}
			}
		}

		$all_plugins      = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$active_plugins   = (array) get_option( 'active_plugins', array() );
		$inactive_plugins = max( 0, count( $all_plugins ) - count( $active_plugins ) );

		$checks         = array();
		$debug_log_live = file_exists( WP_CONTENT_DIR . '/debug.log' );
		$checks[]       = array(
			'status' => $debug_log_live ? 'warn' : 'pass',
			'title'  => 'فایل debug.log در مسیر عمومی wp-content',
			'detail' => $debug_log_live ? 'فایل wp-content/debug.log روی دیسک موجود است (ممکن است مسیرهای سرور را افشا کند).' : 'فایل debug.log عمومی وجود ندارد.',
		);

		$weak_prefix = ( 'wp_' === $wpdb->prefix );
		$checks[]    = array(
			'status' => $weak_prefix ? 'info' : 'pass',
			'title'  => 'پیشوند جداول دیتابیس ($table_prefix)',
			'detail' => $weak_prefix ? 'پیشوند پیش‌فرض wp_ استفاده می‌شود (پیشوند اختصاصی ریسک SQLi خودکار را کاهش می‌دهد).' : 'پیشوند غیراستاندارد (' . $wpdb->prefix . ') فعال است.',
		);

		$readme_exists = file_exists( ABSPATH . 'readme.html' );
		$checks[]      = array(
			'status' => $readme_exists ? 'info' : 'pass',
			'title'  => 'فایل readme.html هسته وردپرس',
			'detail' => $readme_exists ? 'فایل readme.html موجود است (نسخه دقیق وردپرس را افشا می‌کند).' : 'فایل readme.html موجود نیست.',
		);

		$default_admin = get_user_by( 'login', 'admin' );
		$checks[]      = array(
			'status' => $default_admin ? 'warn' : 'pass',
			'title'  => 'حساب کاربری با نام کاربری پیش‌فرض admin',
			'detail' => $default_admin ? 'کاربر با نام کاربری admin در سایت وجود دارد (توصیه می‌شود نام کاربری اختصاصی بسازید).' : 'نام کاربری پیش‌فرض admin یافت نشد.',
		);

		$debug_display = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;
		$checks[]      = array(
			'status' => $debug_display ? 'warn' : 'pass',
			'title'  => 'نمایش عمومی خطاهای PHP (WP_DEBUG_DISPLAY)',
			'detail' => $debug_display ? 'WP_DEBUG_DISPLAY روشن است و خطاهای مسیر سرور ممکن است به بازدیدکنندگان نمایش داده شود.' : 'نمایش عمومی خطاهای PHP خاموش است.',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$matched_nick = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE LOWER(user_login) = LOWER(display_name) AND user_login <> ''" );
		$checks[]     = array(
			'status' => $matched_nick > 0 ? 'info' : 'pass',
			'title'  => 'یکسانی نام کاربری (user_login) و نام نمایشی عمومی',
			'detail' => $matched_nick > 0 ? sprintf( '%d حساب کاربری نام نمایشی یکسان با نام کاربری ورود دارد (توصیه: تنظیم Nickname متفاوت در پروفایل).', $matched_nick ) : 'نام نمایشی کاربران با نام کاربری ورود متفاوت است.',
		);

		$danger_reg = (bool) get_option( 'users_can_register', 0 ) && 'administrator' === (string) get_option( 'default_role', 'subscriber' );
		$checks[]   = array(
			'status' => $danger_reg ? 'fail' : 'pass',
			'title'  => 'ثبت‌نام عمومی با نقش پیش‌فرض مدیرکل',
			'detail' => $danger_reg ? 'بسیار بحرانی: عضویت عمومی باز و نقش پیش‌فرض Administrator تنظیم شده است!' : 'تنظیم عضویت عمومی و نقش پیش‌فرض ایمن است.',
		);

		$old_php  = version_compare( PHP_VERSION, '8.1', '<' );
		$checks[] = array(
			'status' => $old_php ? 'warn' : 'pass',
			'title'  => 'نسخه موتور PHP سرور (' . PHP_VERSION . ')',
			'detail' => $old_php ? 'نسخه PHP قدیمی‌تر از 8.1 است؛ ارتقا به 8.2 یا 8.3 توصیه می‌شود.' : 'نسخه PHP به‌روز و پشتیبانی‌شده است.',
		);

		$perm_warn = false;
		if ( DIRECTORY_SEPARATOR === '/' && file_exists( ABSPATH . 'wp-config.php' ) ) {
			$perms     = @fileperms( ABSPATH . 'wp-config.php' ); // phpcs:ignore
			$perm_warn = ( false !== $perms ) && ( ( $perms & 0x0002 ) || ( $perms & 0x0004 ) );
		}
		if ( $perm_warn ) {
			$checks[] = array(
				'status' => 'fail',
				'title'  => 'سطح دسترسی بیش از حد فایل wp-config.php',
				'detail' => 'فایل wp-config.php دسترسی خواندن/نوشتن جهانی دارد؛ به 0640 یا 0600 تغییر دهید.',
			);
		}

		return array(
			'total_updates'    => $plugin_updates + $theme_updates + $core_updates,
			'plugin_updates'   => $plugin_updates,
			'theme_updates'    => $theme_updates,
			'core_updates'     => $core_updates,
			'inactive_plugins' => $inactive_plugins,
			'checks'           => $checks,
		);
	}

	/* ==================================================================
	 * 5. Formula-Safe RFC-4180 CSV Export of Security Events
	 * ================================================================== */

	/**
	 * Sanitize CSV cell value against spreadsheet formula injection (`=`, `+`, `-`, `@`, Tab, CR).
	 *
	 * @param mixed $val Cell value.
	 * @return string Quoted RFC-4180 CSV cell.
	 */
	private static function csv_cell( $val ) {
		$s = str_replace( array( "\r\n", "\r", "\n" ), ' ', (string) $val );
		if ( '' !== $s && preg_match( '/^[=+\-@\t]/', $s ) ) {
			$s = "'" . $s;
		}
		return '"' . str_replace( '"', '""', $s ) . '"';
	}

	/**
	 * Build downloadable UTF-8 BOM CSV export of security & activity audit events.
	 *
	 * @param int $limit Max rows to export.
	 * @return string Complete CSV document.
	 */
	public static function export_events_csv( $limit = 1000 ) {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$tbl  = $wpdb->prefix . 'god_seo_security_events';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, event_type, severity, ip, username, method, uri, user_agent, reason, created_at FROM {$tbl} ORDER BY id DESC LIMIT %d", max( 1, min( 5000, (int) $limit ) ) ), ARRAY_A );

		$lines   = array( 'id,event_type,severity,ip,username,method,uri,user_agent,reason,created_at' );
		foreach ( (array) $rows as $r ) {
			$lines[] = implode(
				',',
				array(
					self::csv_cell( $r['id'] ),
					self::csv_cell( $r['event_type'] ),
					self::csv_cell( $r['severity'] ),
					self::csv_cell( $r['ip'] ),
					self::csv_cell( $r['username'] ),
					self::csv_cell( $r['method'] ),
					self::csv_cell( $r['uri'] ),
					self::csv_cell( isset( $r['user_agent'] ) ? $r['user_agent'] : '' ),
					self::csv_cell( $r['reason'] ),
					self::csv_cell( $r['created_at'] ),
				)
			);
		}
		return "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";
	}
}
