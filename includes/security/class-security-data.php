<?php
/**
 * GOD Security — Data Layer (Settings, Custom Tables, Rules, Staff Links, Event Logs & Pruning).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Data {

	const DB_VERSION    = '1.0.1';
	const OPTION_KEY    = 'god_seo_security';
	const BASELINE_OPT  = 'god_seo_security_route_baseline';
	const FILE_BASE_OPT = 'god_seo_security_file_baseline';
	const HTA_BAK_OPT   = 'god_seo_security_htaccess_bak';

	/**
	 * Default GOD Security settings (safe by default; UX-changing protections are opt-in).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Hardening & Anti-Corruption.
			'panic_lockdown'            => 0,
			'disallow_file_edit'        => 1,
			'disable_user_enumeration'  => 1,
			'hide_wp_version'           => 1,
			'block_xmlrpc_auth'         => 1,
			'block_uploads_php'         => 1,
			'mask_logged_ips'           => 0,

			// Security Headers.
			'headers_enabled'           => 1,
			'header_xfo'                => 'SAMEORIGIN',
			'header_nosniff'            => 1,
			'header_referrer'           => 'strict-origin-when-cross-origin',
			'header_hsts'               => 0,
			'header_hsts_subdomains'    => 0,
			'header_coop'               => 'same-origin-allow-popups',
			'header_corp'               => 'same-site',
			'header_permissions'        => 'camera=(), microphone=(), geolocation=()',
			'header_csp_mode'           => 'off', // off | report_only | enforce
			'header_csp_policy'         => "default-src 'self' https: data: blob:; script-src 'self' 'unsafe-inline' 'unsafe-eval' https:; style-src 'self' 'unsafe-inline' https:; img-src 'self' data: https:; frame-ancestors 'self';",

			// Brute-Force & Login Path Protection.
			'brute_force_enabled'       => 1,
			'brute_max_attempts'        => 5,
			'brute_window_mins'         => 15,
			'brute_lockout_mins'        => 30,
			'brute_escalate'            => 1,
			'brute_honey_usernames'     => "root\ntest\nuser\nadministrator",
			'login_honeypot'            => 1,
			'login_math_captcha'        => 0,
			'hide_wp_login'             => 0,
			'custom_login_slug'         => '',
			'admin_ip_allowlist_only'   => 0,

			// Staff Portal & Dedicated Access Links.
			'staff_portal_enabled'      => 1,
			'staff_portal_prefix'       => 'god-staff',
			'staff_portal_title'        => 'پنل اختصاصی همکاران و کارکنان',
			'staff_enforce_page_scope'  => 1,

			// WAF & Suspicious IPs.
			'waf_enabled'               => 1,
			'waf_block_probes'          => 1,
			'waf_block_sqli_xss'        => 1,
			'waf_auto_ban_score'        => 5,
			'trust_proxy_headers'       => 0,
			'cdn_auto_detect'           => 1,
			'trusted_proxies'           => '',
			'quarantined_rest_prefixes' => '',
			'quarantined_ajax_actions'  => '',

			// SEO Security Shield.
			'seo_block_search_spam'     => 1,
			'seo_block_scanners'        => 1,
			'seo_block_rest_users'      => 1,
			'seo_guard_monitors'        => 1,

			// 2FA (TOTP), Password Policy & Session Hardening.
			'totp_enabled'              => 1,
			'totp_nudge_admins'         => 1,
			'password_policy_enabled'   => 1,
			'password_min_length'       => 10,
			'password_policy_scope'     => 'privileged', // privileged | all
			'session_idle_mins'         => 0,
			'max_concurrent_sessions'   => 0,

			// Rate Limiting, Surface Kill Switches, Activity Audit & Email Alerts.
			'rate_limit_404_enabled'    => 1,
			'rate_limit_404_max'        => 25,
			'xmlrpc_disable_all'        => 0,
			'disable_app_passwords'     => 0,
			'activity_audit_enabled'    => 1,
			'alerts_enabled'            => 0,
			'alerts_email'              => '',
			'alerts_cooldown_mins'      => 15,

			// AIOS+ Flagship Parity Hardening, Multi-Provider CAPTCHA & .htaccess.
			'captcha_provider'            => 'off', // off | math | turnstile | recaptcha
			'captcha_on_login'            => 0,
			'captcha_on_register'         => 0,
			'captcha_on_lostpassword'     => 0,
			'captcha_on_comments'         => 0,
			'captcha_on_wc_login'         => 0,
			'captcha_on_wc_register'      => 0,
			'captcha_on_wc_checkout'      => 0,
			'turnstile_site_key'          => '',
			'turnstile_secret_key'        => '',
			'recaptcha_site_key'          => '',
			'recaptcha_secret_key'        => '',
			'comment_spam_shield'         => 1,
			'comment_spam_auto_ban'       => 1,
			'cookie_brute_force_enabled'  => 0,
			'cookie_brute_force_secret'   => '',
			'cookie_brute_force_redirect' => '',
			'copy_protection_enabled'     => 0,
			'maintenance_mode_enabled'    => 0,
			'maintenance_message'         => '',
			'auto_delete_readme'          => 0,
			'upgrade_unsafe_http'         => 1,
			'htaccess_6g_rules'           => 0,
			'htaccess_block_debug_log'    => 1,
			'htaccess_disable_indexes'    => 1,
			'htaccess_protect_sys_files'  => 1,
			'htaccess_prevent_hotlinking' => 0,
			'waf_6g_php_filter'           => 1,
			'geo_blocked_countries'       => '',
		);
	}

	/**
	 * Load merged security settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Save merged and strictly sanitized security settings.
	 *
	 * @param array $values Partial or full settings array.
	 * @return array Updated settings.
	 */
	public static function save_settings( $values ) {
		$cur = self::settings();
		$v   = is_array( $values ) ? $values : array();

		$bools = array(
			'panic_lockdown',
			'disallow_file_edit',
			'disable_user_enumeration',
			'hide_wp_version',
			'block_xmlrpc_auth',
			'block_uploads_php',
			'mask_logged_ips',
			'headers_enabled',
			'header_nosniff',
			'header_hsts',
			'header_hsts_subdomains',
			'brute_force_enabled',
			'brute_escalate',
			'login_honeypot',
			'login_math_captcha',
			'hide_wp_login',
			'admin_ip_allowlist_only',
			'staff_portal_enabled',
			'staff_enforce_page_scope',
			'waf_enabled',
			'waf_block_probes',
			'waf_block_sqli_xss',
			'trust_proxy_headers',
			'cdn_auto_detect',
			'seo_block_search_spam',
			'seo_block_scanners',
			'seo_block_rest_users',
			'seo_guard_monitors',
			'totp_enabled',
			'totp_nudge_admins',
			'password_policy_enabled',
			'rate_limit_404_enabled',
			'xmlrpc_disable_all',
			'disable_app_passwords',
			'activity_audit_enabled',
			'alerts_enabled',
			'captcha_on_login',
			'captcha_on_register',
			'captcha_on_lostpassword',
			'captcha_on_comments',
			'captcha_on_wc_login',
			'captcha_on_wc_register',
			'captcha_on_wc_checkout',
			'comment_spam_shield',
			'comment_spam_auto_ban',
			'cookie_brute_force_enabled',
			'copy_protection_enabled',
			'maintenance_mode_enabled',
			'auto_delete_readme',
			'upgrade_unsafe_http',
			'htaccess_6g_rules',
			'htaccess_block_debug_log',
			'htaccess_disable_indexes',
			'htaccess_protect_sys_files',
			'htaccess_prevent_hotlinking',
			'waf_6g_php_filter',
		);
		foreach ( $bools as $bk ) {
			if ( array_key_exists( $bk, $v ) ) {
				$cur[ $bk ] = ! empty( $v[ $bk ] ) ? 1 : 0;
			}
		}

		// Clamp integers cleanly.
		if ( isset( $v['brute_max_attempts'] ) ) {
			$cur['brute_max_attempts'] = max( 2, min( 50, (int) $v['brute_max_attempts'] ) );
		}
		if ( isset( $v['brute_window_mins'] ) ) {
			$cur['brute_window_mins'] = max( 1, min( 1440, (int) $v['brute_window_mins'] ) );
		}
		if ( isset( $v['brute_lockout_mins'] ) ) {
			$cur['brute_lockout_mins'] = max( 1, min( 10080, (int) $v['brute_lockout_mins'] ) );
		}
		if ( isset( $v['waf_auto_ban_score'] ) ) {
			$cur['waf_auto_ban_score'] = max( 2, min( 100, (int) $v['waf_auto_ban_score'] ) );
		}
		if ( isset( $v['password_min_length'] ) ) {
			$cur['password_min_length'] = max( 8, min( 64, (int) $v['password_min_length'] ) );
		}
		if ( isset( $v['session_idle_mins'] ) ) {
			$cur['session_idle_mins'] = max( 0, min( 1440, (int) $v['session_idle_mins'] ) );
		}
		if ( isset( $v['max_concurrent_sessions'] ) ) {
			$cur['max_concurrent_sessions'] = max( 0, min( 20, (int) $v['max_concurrent_sessions'] ) );
		}
		if ( isset( $v['rate_limit_404_max'] ) ) {
			$cur['rate_limit_404_max'] = max( 5, min( 500, (int) $v['rate_limit_404_max'] ) );
		}
		if ( isset( $v['alerts_cooldown_mins'] ) ) {
			$cur['alerts_cooldown_mins'] = max( 1, min( 1440, (int) $v['alerts_cooldown_mins'] ) );
		}

		// Enumerated selects.
		if ( isset( $v['password_policy_scope'] ) && in_array( $v['password_policy_scope'], array( 'privileged', 'all' ), true ) ) {
			$cur['password_policy_scope'] = $v['password_policy_scope'];
		}
		if ( isset( $v['alerts_email'] ) ) {
			$cur['alerts_email'] = sanitize_email( (string) $v['alerts_email'] );
		}
		if ( isset( $v['header_xfo'] ) && in_array( $v['header_xfo'], array( 'SAMEORIGIN', 'DENY', '' ), true ) ) {
			$cur['header_xfo'] = $v['header_xfo'];
		}
		if ( isset( $v['header_referrer'] ) && in_array( $v['header_referrer'], array( 'strict-origin-when-cross-origin', 'no-referrer', 'same-origin', 'no-referrer-when-downgrade', '' ), true ) ) {
			$cur['header_referrer'] = $v['header_referrer'];
		}
		if ( isset( $v['header_coop'] ) && in_array( $v['header_coop'], array( 'same-origin-allow-popups', 'same-origin', '' ), true ) ) {
			$cur['header_coop'] = $v['header_coop'];
		}
		if ( isset( $v['header_corp'] ) && in_array( $v['header_corp'], array( 'same-site', 'same-origin', 'cross-origin', '' ), true ) ) {
			$cur['header_corp'] = $v['header_corp'];
		}
		if ( isset( $v['header_csp_mode'] ) && in_array( $v['header_csp_mode'], array( 'off', 'report_only', 'enforce' ), true ) ) {
			$cur['header_csp_mode'] = $v['header_csp_mode'];
		}
		if ( isset( $v['captcha_provider'] ) && in_array( $v['captcha_provider'], array( 'off', 'math', 'turnstile', 'recaptcha' ), true ) ) {
			$cur['captcha_provider'] = $v['captcha_provider'];
		}
		foreach ( array( 'turnstile_site_key', 'turnstile_secret_key', 'recaptcha_site_key', 'recaptcha_secret_key', 'maintenance_message' ) as $plain_k ) {
			if ( isset( $v[ $plain_k ] ) ) {
				$cur[ $plain_k ] = sanitize_text_field( (string) $v[ $plain_k ] );
			}
		}
		if ( isset( $v['cookie_brute_force_secret'] ) ) {
			$cur['cookie_brute_force_secret'] = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $v['cookie_brute_force_secret'] );
		}
		if ( isset( $v['cookie_brute_force_redirect'] ) ) {
			$cur['cookie_brute_force_redirect'] = esc_url_raw( trim( (string) $v['cookie_brute_force_redirect'] ) );
		}
		if ( isset( $v['geo_blocked_countries'] ) ) {
			$codes = array_filter(
				array_map(
					function ( $c ) {
						$c = strtoupper( trim( (string) $c ) );
						return preg_match( '/^[A-Z]{2}$/', $c ) ? $c : '';
					},
					preg_split( '/[\s,]+/', (string) $v['geo_blocked_countries'] )
				)
			);
			$cur['geo_blocked_countries'] = implode( ',', array_unique( $codes ) );
		}

		// Free-text headers (always strip CR/LF to prevent HTTP header injection).
		if ( isset( $v['header_permissions'] ) ) {
			$cur['header_permissions'] = self::clean_header_value( $v['header_permissions'] );
		}
		if ( isset( $v['header_csp_policy'] ) ) {
			$cur['header_csp_policy'] = self::clean_header_value( $v['header_csp_policy'] );
		}

		// Slugs: enforce safe lowercase path segment without reserved WP system names.
		$reserved = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'index', 'feed', 'sitemap_index', 'robots', 'llms' );
		if ( isset( $v['custom_login_slug'] ) ) {
			$slug = sanitize_title( (string) $v['custom_login_slug'] );
			if ( '' !== $slug && ( strlen( $slug ) < 3 || in_array( $slug, $reserved, true ) ) ) {
				$slug = '';
			}
			$cur['custom_login_slug'] = $slug;
		}
		if ( isset( $v['staff_portal_prefix'] ) ) {
			$prefix = sanitize_title( (string) $v['staff_portal_prefix'] );
			if ( '' === $prefix || strlen( $prefix ) < 3 || in_array( $prefix, $reserved, true ) ) {
				$prefix = 'god-staff';
			}
			$cur['staff_portal_prefix'] = $prefix;
		}
		if ( isset( $v['staff_portal_title'] ) ) {
			$cur['staff_portal_title'] = sanitize_text_field( (string) $v['staff_portal_title'] );
		}

		// Multiline text configs.
		foreach ( array( 'brute_honey_usernames', 'trusted_proxies', 'quarantined_rest_prefixes', 'quarantined_ajax_actions' ) as $tk ) {
			if ( isset( $v[ $tk ] ) ) {
				$lines      = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', sanitize_textarea_field( (string) $v[ $tk ] ) ) ) );
				$cur[ $tk ] = implode( "\n", array_slice( $lines, 0, 100 ) );
			}
		}

		// Safety interlock: never allow enabling hide_wp_login with an empty custom_login_slug!
		if ( empty( $cur['custom_login_slug'] ) ) {
			$cur['hide_wp_login'] = 0;
		}

		update_option( self::OPTION_KEY, $cur, true );
		God_Seo_Security_Loader::reset_ip_cache();
		return $cur;
	}

	/**
	 * Strip CR/LF and NUL bytes from HTTP header values cleanly.
	 *
	 * @param string $value Raw header text.
	 * @return string
	 */
	public static function clean_header_value( $value ) {
		return trim( str_replace( array( "\r", "\n", "\0" ), '', wp_strip_all_tags( (string) $value ) ) );
	}

	/**
	 * Create database tables and verify schema keys.
	 *
	 * @return bool
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_security_events (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_type varchar(32) NOT NULL DEFAULT '',
			severity varchar(12) NOT NULL DEFAULT 'low',
			ip varchar(45) NOT NULL DEFAULT '',
			ip_hash char(16) NOT NULL DEFAULT '',
			username varchar(100) NOT NULL DEFAULT '',
			uri varchar(255) NOT NULL DEFAULT '',
			method varchar(10) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			reason varchar(255) NOT NULL DEFAULT '',
			meta_json text DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY event_type (event_type, created_at),
			KEY ip_hash (ip_hash, created_at),
			KEY created_at (created_at)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_security_rules (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rule_type varchar(16) NOT NULL DEFAULT 'block',
			ip_cidr varchar(64) NOT NULL DEFAULT '',
			note varchar(255) NOT NULL DEFAULT '',
			source varchar(24) NOT NULL DEFAULT 'manual',
			hits int(11) unsigned NOT NULL DEFAULT 0,
			expires_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_rule (rule_type, ip_cidr),
			KEY expires_at (expires_at)
		) $cc;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}god_seo_staff_links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			label varchar(120) NOT NULL DEFAULT '',
			link_mode varchar(20) NOT NULL DEFAULT 'login_portal',
			slug varchar(64) NOT NULL DEFAULT '',
			token_hash char(64) NOT NULL DEFAULT '',
			token_hint varchar(120) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			allowed_roles varchar(255) NOT NULL DEFAULT '',
			allowed_ips text DEFAULT NULL,
			allowed_pages varchar(500) NOT NULL DEFAULT '',
			redirect_to varchar(255) NOT NULL DEFAULT '',
			max_uses int(11) unsigned NOT NULL DEFAULT 0,
			uses_count int(11) unsigned NOT NULL DEFAULT 0,
			status varchar(16) NOT NULL DEFAULT 'active',
			expires_at datetime DEFAULT NULL,
			last_used_at datetime DEFAULT NULL,
			last_ip varchar(45) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_token_hash (token_hash),
			KEY slug (slug),
			KEY status (status)
		) $cc;"
		);

		// Verify all 3 tables exist before marking DB_VERSION complete.
		foreach ( array( 'god_seo_security_events', 'god_seo_security_rules', 'god_seo_staff_links' ) as $t ) {
			$name = $wpdb->prefix . $t;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) !== $name ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Ensure tables exist when tests or direct admin calls run before init:4.
	 */
	public static function ensure_tables() {
		if ( self::DB_VERSION !== get_option( 'god_seo_security_db', '' ) ) {
			if ( self::create_tables() ) {
				update_option( 'god_seo_security_db', self::DB_VERSION );
			}
		}
	}

	/**
	 * Insert a security event into the audit log cleanly.
	 *
	 * @param string $event_type Event key.
	 * @param string $severity   low|medium|high|critical.
	 * @param string $reason     Short Persian/technical summary.
	 * @param array  $extra      Optional: ip, username, uri, method, user_agent, meta.
	 * @return int Inserted row ID or 0.
	 */
	public static function log_event( $event_type, $severity, $reason, $extra = array() ) {
		global $wpdb;
		self::ensure_tables();

		$ip     = isset( $extra['ip'] ) ? (string) $extra['ip'] : God_Seo_Security_Loader::client_ip();
		$raw_ua = isset( $extra['user_agent'] ) ? (string) $extra['user_agent'] : ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' );
		$raw_u  = isset( $extra['uri'] ) ? (string) $extra['uri'] : ( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		$method = isset( $extra['method'] ) ? (string) $extra['method'] : ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' );

		$sev = in_array( $severity, array( 'low', 'medium', 'high', 'critical' ), true ) ? $severity : 'low';
		$wpdb->insert(
			$wpdb->prefix . 'god_seo_security_events',
			array(
				'event_type' => sanitize_key( $event_type ),
				'severity'   => $sev,
				'ip'         => mb_substr( God_Seo_Security_Loader::format_ip_for_log( $ip ), 0, 45, 'UTF-8' ),
				'ip_hash'    => '' !== $ip ? God_Seo_Security_Loader::ip_hash( $ip ) : '',
				'username'   => mb_substr( sanitize_text_field( isset( $extra['username'] ) ? (string) $extra['username'] : '' ), 0, 100, 'UTF-8' ),
				'uri'        => mb_substr( $raw_u, 0, 255, 'UTF-8' ),
				'method'     => mb_substr( strtoupper( $method ), 0, 10, 'UTF-8' ),
				'user_agent' => mb_substr( $raw_ua, 0, 255, 'UTF-8' ),
				'reason'     => mb_substr( sanitize_text_field( (string) $reason ), 0, 255, 'UTF-8' ),
				'meta_json'  => isset( $extra['meta'] ) ? wp_json_encode( $extra['meta'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : null,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Insert or update an IP/CIDR allow or block rule.
	 *
	 * @param string $rule_type   'allow'|'block'.
	 * @param string $ip_cidr     Valid IP or CIDR.
	 * @param string $note        Reason/note.
	 * @param string $source      'manual'|'bruteforce'|'waf'|'seo_shield'.
	 * @param int    $ttl_minutes 0 for permanent, >0 for expiry in minutes.
	 * @return array{ok:bool,message:string,id?:int}
	 */
	public static function add_rule( $rule_type, $ip_cidr, $note = '', $source = 'manual', $ttl_minutes = 0 ) {
		global $wpdb;
		self::ensure_tables();

		$rule_type = ( 'allow' === $rule_type ) ? 'allow' : 'block';
		$ip_cidr   = trim( sanitize_text_field( (string) $ip_cidr ) );
		if ( ! self::is_valid_ip_or_cidr( $ip_cidr ) ) {
			return array(
				'ok'      => false,
				'message' => 'آدرس IP یا رنج CIDR معتبر نیست (مثال: 192.0.2.1 یا 192.0.2.0/24).',
			);
		}

		// Never auto-ban a Cloudflare / ArvanCloud edge server: behind a CDN that IP is shared by
		// many real visitors (happens when the real-IP header is missing).
		if ( 'block' === $rule_type && 'manual' !== $source && '' !== God_Seo_Security_Loader::cdn_provider( $ip_cidr ) ) {
			return array(
				'ok'      => false,
				'message' => 'IP سرور CDN مسدود نمی‌شود؛ IP واقعی کاربر در هدر CDN نبود.',
			);
		}

		// Protect the current administrator's own IP from accidental self-ban unless force=true.
		if ( 'block' === $rule_type && 'manual' === $source ) {
			$my_ip = God_Seo_Security_Loader::client_ip();
			if ( '' !== $my_ip && God_Seo_Security_Firewall::ip_in_cidr( $my_ip, $ip_cidr ) && ! defined( 'GOD_TEST_ALLOW_SELF_BAN' ) ) {
				return array(
					'ok'      => false,
					'message' => 'امکان مسدود کردن IP فعلی خودتان (' . $my_ip . ') برای جلوگیری از قفل شدن دسترسی وجود ندارد.',
				);
			}
		}

		$expires = $ttl_minutes > 0 ? gmdate( 'Y-m-d H:i:s', time() + ( (int) $ttl_minutes * MINUTE_IN_SECONDS ) ) : null;
		$table   = $wpdb->prefix . 'god_seo_security_rules';
		$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE rule_type = %s AND ip_cidr = %s LIMIT 1", $rule_type, $ip_cidr ) );

		$row = array(
			'rule_type'  => $rule_type,
			'ip_cidr'    => $ip_cidr,
			'note'       => mb_substr( sanitize_text_field( (string) $note ), 0, 255, 'UTF-8' ),
			'source'     => sanitize_key( $source ),
			'expires_at' => $expires,
		);
		if ( $existing > 0 ) {
			$wpdb->update( $table, $row, array( 'id' => $existing ) );
			$id = $existing;
		} else {
			$row['created_at'] = current_time( 'mysql', true );
			$row['created_by'] = get_current_user_id();
			$wpdb->insert( $table, $row );
			$id = (int) $wpdb->insert_id;
		}

		delete_transient( 'god_seo_sec_active_rules' );

		return array(
			'ok'      => true,
			'id'      => $id,
			'message' => ( 'allow' === $rule_type ? 'آی‌پی/رنج به لیست سفید اضافه شد: ' : 'آی‌پی/رنج مسدود شد: ' ) . $ip_cidr,
		);
	}

	/**
	 * Delete an IP rule by ID.
	 *
	 * @param int $id Rule ID.
	 * @return array{ok:bool,message:string}
	 */
	public static function delete_rule( $id ) {
		global $wpdb;
		self::ensure_tables();
		$rule = self::get_rule( (int) $id );
		$wpdb->delete( $wpdb->prefix . 'god_seo_security_rules', array( 'id' => (int) $id ), array( '%d' ) );
		delete_transient( 'god_seo_sec_active_rules' );
		// A deleted block rule must not leave the login lockout / strike ladder behind.
		if ( $rule && 'block' === $rule['rule_type'] && false === strpos( (string) $rule['ip_cidr'], '/' ) ) {
			self::clear_ip_counters( (string) $rule['ip_cidr'] );
		}
		return array(
			'ok'      => true,
			'message' => 'قانون آی‌پی حذف شد.',
		);
	}

	/**
	 * Fetch one IP rule row by ID (any type, expired or not).
	 *
	 * @param int $id Rule ID.
	 * @return array|null
	 */
	public static function get_rule( $id ) {
		global $wpdb;
		self::ensure_tables();
		$table = $wpdb->prefix . 'god_seo_security_rules';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, rule_type, ip_cidr, note, source, hits, expires_at, created_at, created_by FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Active (non-expired) rules of one type with full detail columns, newest first (uncached).
	 *
	 * @param string $rule_type 'block'|'allow'.
	 * @param int    $limit     Max rows.
	 * @return array
	 */
	public static function rules_detailed( $rule_type = 'block', $limit = 300 ) {
		global $wpdb;
		self::ensure_tables();
		$table = $wpdb->prefix . 'god_seo_security_rules';
		$type  = ( 'allow' === $rule_type ) ? 'allow' : 'block';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, rule_type, ip_cidr, note, source, hits, expires_at, created_at, created_by FROM {$table} WHERE rule_type = %s AND ( expires_at IS NULL OR expires_at > %s ) ORDER BY id DESC LIMIT %d", $type, gmdate( 'Y-m-d H:i:s' ), max( 1, (int) $limit ) ), ARRAY_A );
		return (array) $rows;
	}

	/**
	 * Forget every per-IP counter that can lock or escalate an IP (login lockout, brute-force
	 * attempts, strike ladders, WAF score, 404 flood, comment spam, log throttle).
	 *
	 * @param string $ip Exact IP address.
	 */
	public static function clear_ip_counters( $ip ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return;
		}
		$hash = God_Seo_Security_Loader::ip_hash( $ip );
		foreach ( array( 'god_sec_lock_', 'god_sec_bf_', 'god_sec_esc_', 'god_sec_waf_esc_', 'god_sec_score_', 'god_sec_404_', 'god_sec_404_esc_', 'god_sec_cspam_', 'god_sec_blklog_' ) as $prefix ) {
			delete_transient( $prefix . $hash );
		}
	}

	/**
	 * Explain exactly why (or whether) an IP is blocked right now.
	 *
	 * @param string $ip Exact IP address.
	 * @return array{valid:bool,ip:string,blocked:bool,whitelisted:bool,allow_rules:array,block_rules:array,lockout_secs:int,waf_score:int,strikes:int}
	 */
	public static function ip_status( $ip ) {
		$ip  = trim( (string) $ip );
		$out = array(
			'valid'        => (bool) filter_var( $ip, FILTER_VALIDATE_IP ),
			'ip'           => $ip,
			'blocked'      => false,
			'whitelisted'  => false,
			'allow_rules'  => array(),
			'block_rules'  => array(),
			'lockout_secs' => 0,
			'waf_score'    => 0,
			'strikes'      => 0,
		);
		if ( ! $out['valid'] ) {
			return $out;
		}
		foreach ( self::rules_detailed( 'allow' ) as $r ) {
			if ( God_Seo_Security_Firewall::ip_in_cidr( $ip, $r['ip_cidr'] ) ) {
				$out['allow_rules'][] = $r;
			}
		}
		foreach ( self::rules_detailed( 'block' ) as $r ) {
			if ( God_Seo_Security_Firewall::ip_in_cidr( $ip, $r['ip_cidr'] ) ) {
				$out['block_rules'][] = $r;
			}
		}
		$hash                = God_Seo_Security_Loader::ip_hash( $ip );
		$until               = (int) get_transient( 'god_sec_lock_' . $hash );
		$out['lockout_secs'] = $until > time() ? $until - time() : 0;
		$out['waf_score']    = (int) get_transient( 'god_sec_score_' . $hash );
		$out['strikes']      = max( (int) get_transient( 'god_sec_esc_' . $hash ), (int) get_transient( 'god_sec_waf_esc_' . $hash ), (int) get_transient( 'god_sec_404_esc_' . $hash ) );
		$out['whitelisted']  = ! empty( $out['allow_rules'] );
		$out['blocked']      = ! $out['whitelisted'] && ( ! empty( $out['block_rules'] ) || $out['lockout_secs'] > 0 );
		return $out;
	}

	/**
	 * Unblock an IP completely: delete its block rule(s), clear lockout/escalation counters and
	 * optionally add it to the whitelist so it is never auto-banned again (e.g. staff office IP).
	 *
	 * @param int|string $target     Block rule ID (int) or exact IP address (string).
	 * @param bool       $also_allow Add the IP to the whitelist after unblocking.
	 * @param string     $note       Optional whitelist note.
	 * @return array{ok:bool,message:string,ip?:string,removed?:int}
	 */
	public static function unblock_ip( $target, $also_allow = false, $note = '' ) {
		global $wpdb;
		self::ensure_tables();
		$table = $wpdb->prefix . 'god_seo_security_rules';

		if ( is_int( $target ) || ( is_string( $target ) && ctype_digit( $target ) ) ) {
			$rule = self::get_rule( (int) $target );
			if ( ! $rule || 'block' !== $rule['rule_type'] ) {
				return array( 'ok' => false, 'message' => 'قانون مسدودسازی پیدا نشد (ممکن است منقضی یا قبلاً حذف شده باشد).' );
			}
			$value = (string) $rule['ip_cidr'];
		} else {
			$value = trim( sanitize_text_field( (string) $target ) );
		}

		if ( ! self::is_valid_ip_or_cidr( $value ) ) {
			return array( 'ok' => false, 'message' => 'آدرس IP معتبر نیست (اگر IPها در گزارش ماسک شده‌اند، از جدول «IPهای مسدود فعال» استفاده کنید).' );
		}
		$is_range = false !== strpos( $value, '/' );
		if ( $also_allow && $is_range ) {
			return array( 'ok' => false, 'message' => 'برای امنیت، یک رنج کامل (' . $value . ') به لیست سفید اضافه نمی‌شود. فقط «رفع مسدودی» را بزنید و IP دقیق کارمند را جداگانه در لیست سفید ثبت کنید.' );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$removed = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE rule_type = 'block' AND ip_cidr = %s", $value ) );
		if ( ! $is_range ) {
			self::clear_ip_counters( $value );
		}
		delete_transient( 'god_seo_sec_active_rules' );

		$msg = 'رفع مسدودی انجام شد: ' . $value;
		if ( $also_allow ) {
			$allow = self::add_rule( 'allow', $value, '' !== trim( (string) $note ) ? $note : 'رفع مسدودی و افزودن به لیست سفید توسط مدیر (IP مطمئن / کارمند)', 'manual', 0 );
			if ( empty( $allow['ok'] ) ) {
				return $allow;
			}
			$msg = 'رفع مسدودی شد و به لیست سفید اضافه شد (دیگر هرگز خودکار بلاک نمی‌شود): ' . $value;
		} elseif ( ! $is_range ) {
			// Warn when a wider manual range still covers this IP.
			$still = self::ip_status( $value );
			if ( ! empty( $still['block_rules'] ) ) {
				$msg .= ' — توجه: این IP هنوز داخل رنج مسدود ' . $still['block_rules'][0]['ip_cidr'] . ' است؛ برای دسترسی کامل «رفع مسدودی + لیست سفید» را بزنید.';
			}
		}

		self::log_event( 'ip_unblocked', 'low', ( $also_allow ? 'رفع مسدودی + لیست سفید: ' : 'رفع مسدودی دستی: ' ) . $value, array( 'ip' => $is_range ? '' : $value ) );

		return array(
			'ok'      => true,
			'ip'      => $value,
			'removed' => $removed,
			'message' => $msg,
		);
	}

	/**
	 * Return all non-expired active IP rules grouped by allow/block. Cached cleanly.
	 *
	 * @param bool $fresh Bypass transient cache.
	 * @return array{allow:array,block:array}
	 */
	public static function active_rules( $fresh = false ) {
		global $wpdb;
		if ( ! $fresh ) {
			$cached = get_transient( 'god_seo_sec_active_rules' );
			if ( is_array( $cached ) && isset( $cached['allow'], $cached['block'] ) ) {
				return $cached;
			}
		}
		self::ensure_tables();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$table = $wpdb->prefix . 'god_seo_security_rules';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, rule_type, ip_cidr, note, source, hits, expires_at FROM {$table} WHERE expires_at IS NULL OR expires_at > %s ORDER BY id DESC", $now ), ARRAY_A );
		$out   = array(
			'allow' => array(),
			'block' => array(),
		);
		foreach ( (array) $rows as $r ) {
			$t = ( 'allow' === $r['rule_type'] ) ? 'allow' : 'block';
			$out[ $t ][] = $r;
		}
		set_transient( 'god_seo_sec_active_rules', $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Bump rule hit count without invalidating cache.
	 *
	 * @param int $rule_id Rule ID.
	 */
	public static function hit_rule( $rule_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_security_rules';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1 WHERE id = %d", (int) $rule_id ) );
	}

	/**
	 * Validate an IPv4/IPv6 address or CIDR string.
	 *
	 * @param string $value IP or CIDR.
	 * @return bool
	 */
	public static function is_valid_ip_or_cidr( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return false;
		}
		if ( false === strpos( $value, '/' ) ) {
			return false !== filter_var( $value, FILTER_VALIDATE_IP );
		}
		$parts = explode( '/', $value, 2 );
		$ip    = $parts[0];
		$bits  = $parts[1];
		if ( ! is_numeric( $bits ) ) {
			return false;
		}
		$bits = (int) $bits;
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $bits >= 0 && $bits <= 32;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $bits >= 0 && $bits <= 128;
		}
		return false;
	}

	/**
	 * Prune expired IP rules and aged security events (>90 days). Also caps events table at 10,000 rows.
	 */
	public static function prune() {
		global $wpdb;
		self::ensure_tables();
		$now        = gmdate( 'Y-m-d H:i:s' );
		$cutoff     = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
		$events_tbl = $wpdb->prefix . 'god_seo_security_events';
		$rules_tbl  = $wpdb->prefix . 'god_seo_security_rules';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$rules_tbl} WHERE expires_at IS NOT NULL AND expires_at < %s", $now ) );
		delete_transient( 'god_seo_sec_active_rules' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$events_tbl} WHERE created_at < %s", $cutoff ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_tbl}" );
		if ( $count > 10000 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$events_tbl} ORDER BY id ASC LIMIT %d", $count - 10000 ) );
		}
	}
}
