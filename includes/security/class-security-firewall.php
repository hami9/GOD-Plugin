<?php
/**
 * GOD Security — Firewall (IP Allow/Blocklist, CIDR Engine, WAF, Security Headers, WP Hardening & Panic Lockdown).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Firewall {

	/**
	 * Boot runtime hooks.
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'enforce_request_policy' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'send_security_headers' ), 20 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'filter_file_edit_caps' ), 10, 4 );
		add_action( 'template_redirect', array( __CLASS__, 'block_author_enumeration' ), 0 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_rest_endpoints' ), 10, 3 );
		add_filter( 'god_seo_snippets_safe_mode', array( __CLASS__, 'maybe_safe_snippets_on_lockdown' ) );

		$s = God_Seo_Security_Data::settings();
		if ( ! empty( $s['hide_wp_version'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
	}

	/**
	 * Is this a payment gateway callback (WooCommerce `wc-api`)? Banks POST the payment result
	 * there; blocking it during a lockdown leaves paid orders unverified.
	 *
	 * @param array $ctx Request context (path, query).
	 * @return bool
	 */
	public static function is_payment_callback( $ctx ) {
		$path  = isset( $ctx['path'] ) ? (string) $ctx['path'] : '';
		$query = isset( $ctx['query'] ) ? (string) $ctx['query'] : '';
		if ( preg_match( '#/wc-api/[A-Za-z0-9_\-]+#', $path ) ) {
			return true;
		}
		if ( '' !== $query ) {
			parse_str( ltrim( $query, '?' ), $q );
			if ( ! empty( $q['wc-api'] ) && is_string( $q['wc-api'] ) ) {
				return true;
			}
		}
		return (bool) apply_filters( 'god_sec_is_payment_callback', false, $ctx );
	}

	/**
	 * Binary IPv4 / IPv6 CIDR matcher.
	 *
	 * @param string $ip   Candidate IP.
	 * @param string $cidr IP or IP/prefixlen.
	 * @return bool
	 */
	public static function ip_in_cidr( $ip, $cidr ) {
		$ip   = trim( (string) $ip );
		$cidr = trim( (string) $cidr );
		if ( '' === $ip || '' === $cidr || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( false === strpos( $cidr, '/' ) ) {
			$bin_ip   = @inet_pton( $ip ); // phpcs:ignore
			$bin_cidr = @inet_pton( $cidr ); // phpcs:ignore
			return false !== $bin_ip && $bin_ip === $bin_cidr;
		}

		list( $subnet, $bits ) = explode( '/', $cidr, 2 );
		if ( ! is_numeric( $bits ) ) {
			return false;
		}
		$bits    = (int) $bits;
		$ip_bin  = @inet_pton( $ip ); // phpcs:ignore
		$net_bin = @inet_pton( $subnet ); // phpcs:ignore
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false;
		}
		$max_bits = strlen( $ip_bin ) * 8;
		if ( $bits < 0 || $bits > $max_bits ) {
			return false;
		}
		if ( 0 === $bits ) {
			return true;
		}
		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;
		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $bytes ] ) & $mask ) !== ( ord( $net_bin[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Evaluate an incoming HTTP request cleanly without terminating (testable core).
	 *
	 * @param array|null $ctx Optional override: ip, uri, query, method, ua, is_admin_path, is_login_path, is_user_admin, safe_mode.
	 * @return array{allow:bool,status?:int,code?:string,reason?:string,severity?:string,rule_id?:int,score_weight?:int}
	 */
	public static function evaluate_request( $ctx = null ) {
		if ( null === $ctx ) {
			$uri      = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
			$query    = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore
			$method   = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET'; // phpcs:ignore
			$ua       = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore
			$post_raw = '';
			// Capture bounded guest POST body string solely when unauthenticated (never reads large binary uploads or editor content).
			if ( 'POST' === $method && ! empty( $_POST ) && ! is_user_logged_in() ) { // phpcs:ignore
				$post_raw = substr( wp_json_encode( wp_unslash( $_POST ) ), 0, 8192 ); // phpcs:ignore
			}
			$req_path = (string) wp_parse_url( preg_replace( '#^/+#', '/', $uri ), PHP_URL_PATH );
			$script   = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( (string) wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : ''; // phpcs:ignore
			$ctx      = array(
				'ip'            => God_Seo_Security_Loader::client_ip(),
				'uri'           => $uri,
				'path'          => $req_path,
				'query'         => $query,
				'method'        => $method,
				'ua'            => $ua,
				'post_raw'      => (string) $post_raw,
				'is_admin_path' => is_admin() && ! wp_doing_ajax(),
				'is_login_path' => ( 'wp-login.php' === $script || 1 === preg_match( '#^/wp-login\.php(?:/|$)#i', $req_path ) ),
				'is_user_admin' => current_user_can( 'manage_options' ),
				'is_shop_mgr'   => current_user_can( 'manage_woocommerce' ),
				'is_editor'     => current_user_can( 'edit_posts' ),
				'safe_mode'     => God_Seo_Security_Loader::is_safe_mode(),
			);
		}

		if ( ! empty( $ctx['safe_mode'] ) ) {
			return array( 'allow' => true, 'code' => 'safe_mode' );
		}

		$s        = God_Seo_Security_Data::settings();
		$rules    = God_Seo_Security_Data::active_rules();
		$ip       = isset( $ctx['ip'] ) ? (string) $ctx['ip'] : '';
		$raw_uri  = isset( $ctx['uri'] ) ? (string) $ctx['uri'] : '/';
		$req_path = isset( $ctx['path'] ) ? (string) $ctx['path'] : (string) wp_parse_url( preg_replace( '#^/+#', '/', $raw_uri ), PHP_URL_PATH );
		if ( '' === $req_path ) {
			$req_path = '/';
		}

		// 1. Whitelist always wins over bans/WAF.
		$whitelisted = false;
		if ( '' !== $ip ) {
			foreach ( $rules['allow'] as $rule ) {
				if ( self::ip_in_cidr( $ip, $rule['ip_cidr'] ) ) {
					$whitelisted = true;
					break;
				}
			}
		}
		if ( $whitelisted ) {
			return array( 'allow' => true, 'code' => 'allowlisted' );
		}

		// 2. IP Blocklist check.
		if ( '' !== $ip ) {
			foreach ( $rules['block'] as $rule ) {
				if ( self::ip_in_cidr( $ip, $rule['ip_cidr'] ) ) {
					return array(
						'allow'    => false,
						'status'   => 403,
						'code'     => 'ip_blocked',
						'severity' => 'high',
						'rule_id'  => (int) $rule['id'],
						'reason'   => 'مسدودسازی IP بر اساس لیست سیاه (' . $rule['ip_cidr'] . '): ' . ( $rule['note'] ? $rule['note'] : 'بدون توضیح' ),
					);
				}
			}
		}

		// 3. Admin / Login / Custom Login / Staff Portal IP Allowlist Lock (only active when >= 1 allow rule exists).
		$custom_slug   = ! empty( $s['hide_wp_login'] ) && ! empty( $s['custom_login_slug'] ) ? trim( (string) $s['custom_login_slug'], '/' ) : '';
		$staff_prefix  = trim( (string) $s['staff_portal_prefix'], '/' ) ?: 'god-staff';
		$trimmed_path  = trim( $req_path, '/' );
		$is_auth_route = ! empty( $ctx['is_admin_path'] ) || ! empty( $ctx['is_login_path'] )
			|| ( '' !== $custom_slug && $trimmed_path === $custom_slug )
			|| ( '' !== $staff_prefix && ( $trimmed_path === $staff_prefix || 0 === strpos( $trimmed_path, $staff_prefix . '/' ) ) );
		if ( ! empty( $s['admin_ip_allowlist_only'] ) && ! empty( $rules['allow'] ) && $is_auth_route ) {
			return array(
				'allow'    => false,
				'status'   => 403,
				'code'     => 'admin_allowlist_only',
				'severity' => 'high',
				'reason'   => 'دسترسی به پیشخوان فقط برای IPهای لیست سفید مجاز است.',
			);
		}

		// 4. Panic Lockdown Mode (blocks unauthenticated write requests / XML-RPC / sensitive mutations while admins keep working).
		if ( ! empty( $s['panic_lockdown'] ) && empty( $ctx['is_user_admin'] ) && empty( $ctx['is_shop_mgr'] ) && ! self::is_payment_callback( $ctx ) ) {
			$method          = isset( $ctx['method'] ) ? strtoupper( $ctx['method'] ) : 'GET';
			$is_log          = ! empty( $ctx['is_login_path'] );
			$is_collect_rest = (bool) preg_match( '#/(?:wp-json/)?god-seo/v1/growth/collect/?$#i', $req_path );
			// phpcs:ignore WordPress.Security.NonceVerification
			$ajax_action     = ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			$is_collect_req  = $is_collect_rest || ( wp_doing_ajax() && 'god_seo_collect' === $ajax_action );
			if ( $is_log || ( in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) && ! $is_collect_req ) ) {
				return array(
					'allow'    => false,
					'status'   => 503,
					'code'     => 'panic_lockdown',
					'severity' => 'high',
					'reason'   => 'حالت قفل اضطراری (Panic Lockdown) فعال است؛ عملیات نوشتن و ورود موقتاً متوقف شده است.',
				);
			}
		}

		// 5. WAF Inspection.
		if ( ! empty( $s['waf_enabled'] ) && empty( $ctx['is_user_admin'] ) ) {
			$waf = self::detect_waf_threat( $ctx, $s );
			if ( ! $waf['allow'] ) {
				return $waf;
			}
		}

		return array( 'allow' => true, 'code' => 'ok' );
	}

	/**
	 * Inspect request URI/Query/UA against WAF signatures without hurting authenticated post/editor workflows.
	 *
	 * @param array $ctx Request context.
	 * @param array $s   Security settings.
	 * @return array
	 */
	public static function detect_waf_threat( $ctx, $s ) {
		$raw_uri  = (string) ( isset( $ctx['uri'] ) ? $ctx['uri'] : '' );
		$uri      = rawurldecode( rawurldecode( $raw_uri ) );
		$uri_norm = (string) preg_replace( '#^/+#', '/', $uri );
		$raw_q    = (string) ( isset( $ctx['query'] ) ? $ctx['query'] : '' );
		$query    = urldecode( urldecode( $raw_q ) );
		$ua       = (string) ( isset( $ctx['ua'] ) ? $ctx['ua'] : '' );
		$parsed   = wp_parse_url( $uri_norm, PHP_URL_PATH );
		$path     = is_string( $parsed ) && '' !== $parsed ? $parsed : (string) strtok( $uri_norm, '?' );

		// Exempt standard ACME / Let's Encrypt verification paths cleanly.
		$is_well_known = ( 0 === stripos( $path, '/.well-known/' ) );

		if ( ! empty( $s['waf_block_probes'] ) && ! $is_well_known ) {
			// Direct execution attempt on PHP/PHTML/PHAR script inside wp-content/uploads/ (protects Nginx & Apache alike).
			if ( preg_match( '#/wp-content/uploads/.*\.ph(?:p[0-9]?|tml|ar)(?:/|$)#i', $path ) ) {
				return array(
					'allow'        => false,
					'status'       => 403,
					'code'         => 'waf_uploads_php',
					'severity'     => 'critical',
					'score_weight' => 4,
					'reason'       => 'تلاش برای اجرای مستقیم فایل PHP در پوشه آپلودها: ' . mb_substr( $path, 0, 80, 'UTF-8' ),
				);
			}

			$probe_patterns = array(
				'/(?:^|\/)\.(?:env|git|svn|hg|aws|docker|npmrc|pypirc|netrc|DS_Store|htpasswd|htaccess)(?:\/|$|\.)/i',
				'/(?:^|\/)(?:\.composer\/auth\.json|\.config\/gh\/hosts\.yml|docker-compose\.ya?ml|firebase-adminsdk\.json|serviceAccountKey\.json|service-account\.json|appsettings(?:\.[a-z0-9_-]+)?\.json|app\/etc\/env\.php|storage\/logs\/laravel\.log|actuator\/(?:env|heapdump|threaddump|sessions|configprops)|_profiler\/phpinfo)(?:\/|$)/i',
				'/(?:^|\/)[a-z0-9_.-]+\.env(?:\.[a-z0-9_-]+)?$/i',
				'/(?:wp-config(?:\.php)?(?:~|\.bak|\.old|\.orig|\.swp|\.swo|\.save|\.txt|\.dist)|wp-content\/debug\.log|phpinfo\.php|\/info\.php$|eval-stdin\.php)/i',
				'/\.(?:sql|sql\.gz|tar\.gz|tgz|bak|dump|swp|save)$/i',
			);
			foreach ( $probe_patterns as $rx ) {
				if ( preg_match( $rx, $path ) || preg_match( $rx, $query ) ) {
					return array(
						'allow'        => false,
						'status'       => 403,
						'code'         => 'waf_probe',
						'severity'     => 'high',
						'score_weight' => 3,
						'reason'       => 'تلاش برای دسترسی به فایل حساس سرور یا بکاپ: ' . mb_substr( $path, 0, 80, 'UTF-8' ),
					);
				}
			}
		}

		if ( ! empty( $s['waf_block_sqli_xss'] ) ) {
			// Path traversal, null-byte injection, Log4Shell JNDI & dangerous PHP stream wrappers.
			$traversal = '/(?:\.\.\/|\.\.\\\\|%00|\x00|\/etc\/passwd|\/proc\/self\/environ|php:\/\/(?:input|filter)|data:\/\/text\/|expect:\/\/|\$\{jndi:)/i';
			if ( preg_match( $traversal, $uri ) || preg_match( $traversal, $query ) || preg_match( $traversal, $raw_uri ) || preg_match( $traversal, $raw_q ) ) {
				return array(
					'allow'        => false,
					'status'       => 403,
					'code'         => 'waf_traversal',
					'severity'     => 'critical',
					'score_weight' => 4,
					'reason'       => 'حمله Path Traversal / LFI / Wrapper در مسیر یا پارامتر شناسایی و مسدود شد.',
				);
			}

			// SQLi / XSS signatures inside query string (never scans authenticated editor POST bodies).
			$target_qs = $query;
			if ( '' !== $target_qs ) {
				$sqli_xss = array(
					'/(?:\bunion\b[\s\/\*]+\ball\b[\s\/\*]+\bselect\b|\binformation_schema\b|\bbenchmark\s*\(|\bsleep\s*\(\s*\d+\s*\)|\bpg_sleep\s*\(|\bwaitfor\s+delay\b|\bload_file\s*\(|\binto\s+(?:out|dump)file\b|\b(?:extractvalue|updatexml)\s*\(|\/\*!50000)/i',
					'/(?:<\s*script\b[^>]*>|\bon(?:error|load|mouseover|focus)\s*=|javascript\s*:(?:alert|eval|document|fetch))/i',
				);
				foreach ( $sqli_xss as $rx ) {
					if ( preg_match( $rx, $target_qs ) ) {
						return array(
							'allow'        => false,
							'status'       => 403,
							'code'         => 'waf_payload',
							'severity'     => 'critical',
							'score_weight' => 3,
							'reason'       => 'الگوی SQL Injection یا XSS در پارامترهای آدرس (Query String) مسدود شد.',
						);
					}
				}
			}

			// Inspect unauthenticated non-login POST values for PHP Object Injection or encoded eval webshells.
			$method   = isset( $ctx['method'] ) ? strtoupper( (string) $ctx['method'] ) : 'GET';
			$post_raw = isset( $ctx['post_raw'] ) ? (string) $ctx['post_raw'] : '';
			if ( 'POST' === $method && '' !== $post_raw && empty( $ctx['is_user_admin'] ) && empty( $ctx['is_editor'] ) && empty( $ctx['is_login_path'] ) ) {
				if ( preg_match( '/(?:^|[^a-zA-Z])O:\d+:(?:\\\\"|")[a-zA-Z0-9_\\\\]+(?:\\\\"|"):\d+:\{/', $post_raw ) || preg_match( '/\beval\s*\(\s*(?:base64_decode|gzinflate)\s*\(/i', $post_raw ) ) {
					return array(
						'allow'        => false,
						'status'       => 403,
						'code'         => 'waf_post_payload',
						'severity'     => 'critical',
						'score_weight' => 4,
						'reason'       => 'پیلود مشکوک PHP Object Injection یا بک‌دور eval در بدنه POST مسدود شد.',
					);
				}
			}
		}

		// Bad vulnerability scanner user-agents (verified SEO/AI crawlers excluded).
		if ( ! empty( $s['seo_block_scanners'] ) && '' !== $ua ) {
			if ( preg_match( '/\b(sqlmap|nikto|wpscan|acunetix|nessus|masscan|havij|dirbuster|gobuster|nuclei|zgrab|feroxbuster|ffuf|jaeles|dalfox|commix|hydra|medusa|openvas|netsparker|burpsuite|w3af|arachni|skipfish|whatweb|metasploit|leakix)\b/i', $ua ) ) {
				return array(
					'allow'        => false,
					'status'       => 403,
					'code'         => 'waf_scanner',
					'severity'     => 'high',
					'score_weight' => 5,
					'reason'       => 'اسکنر آسیب‌پذیری شناسایی و مسدود شد: ' . mb_substr( $ua, 0, 80, 'UTF-8' ),
				);
			}
		}

		// AIOS 6G PHP-level bad HTTP method / long-query / referer spam filter (nginx & Apache friendly).
		if ( ! empty( $s['waf_6g_php_filter'] ) ) {
			$req_method = isset( $ctx['method'] ) ? strtoupper( (string) $ctx['method'] ) : 'GET';
			if ( in_array( $req_method, array( 'TRACE', 'TRACK', 'DEBUG' ), true ) ) {
				return array(
					'allow'        => false,
					'status'       => 405,
					'code'         => 'waf_6g_method',
					'severity'     => 'medium',
					'score_weight' => 2,
					'reason'       => 'متد HTTP پرریسک 6G مسدود شد: ' . $req_method,
				);
			}
			if ( '' !== $query && preg_match( '/(?:globals\[|_request\[|mosconfig|localhost\/|127\.0\.0\.1\/|eval\s*\(|base64_decode\s*\()/i', $query ) ) {
				return array(
					'allow'        => false,
					'status'       => 403,
					'code'         => 'waf_6g_query',
					'severity'     => 'high',
					'score_weight' => 3,
					'reason'       => 'پارامتر مخرب 6G در Query String مسدود شد.',
				);
			}
		}

		// Geo-IP blocklist via verified CDN CF-IPCountry header (when empty no traffic blocked).
		if ( ! empty( $s['geo_blocked_countries'] ) && empty( $ctx['is_user_admin'] ) ) {
			$cf_country = isset( $ctx['country'] ) ? strtoupper( trim( (string) $ctx['country'] ) ) : ( isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? strtoupper( trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) ) ) : '' );
			if ( preg_match( '/^[A-Z]{2}$/', $cf_country ) ) {
				$blocked_cc = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) $s['geo_blocked_countries'] ) ) ) );
				if ( in_array( $cf_country, $blocked_cc, true ) ) {
					return array(
						'allow'        => false,
						'status'       => 403,
						'code'         => 'waf_geo_block',
						'severity'     => 'medium',
						'score_weight' => 0,
						'reason'       => 'دسترسی از کشور ' . $cf_country . ' توسط فایروال جغرافیایی مسدود شده است.',
					);
				}
			}
		}

		return array( 'allow' => true, 'code' => 'ok' );
	}

	/**
	 * Enforce firewall policy on live WordPress HTTP requests (skipped in CLI/Cron).
	 */
	public static function enforce_request_policy() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		if ( wp_doing_cron() ) {
			return;
		}

		// Capture recovery token early if presented on valid recovery link.
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['god_sec_recovery'] ) && is_string( $_GET['god_sec_recovery'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$token = trim( sanitize_text_field( wp_unslash( $_GET['god_sec_recovery'] ) ) );
			if ( God_Seo_Security_Loader::verify_recovery_token( $token ) ) {
				God_Seo_Security_Loader::activate_recovery_session( $token );
				God_Seo_Security_Data::log_event( 'recovery', 'medium', 'حالت بازیابی اضطراری (Recovery Token) توسط ادمین فعال شد.' );
				return;
			}
		}

		$decision = self::evaluate_request();
		if ( ! $decision['allow'] ) {
			$ip   = God_Seo_Security_Loader::client_ip();
			$code = isset( $decision['code'] ) ? $decision['code'] : 'waf_block';
			if ( ! empty( $decision['rule_id'] ) ) {
				God_Seo_Security_Data::hit_rule( (int) $decision['rule_id'] );
			}

			$should_log = true;
			$reason_txt = isset( $decision['reason'] ) ? $decision['reason'] : 'درخواست مشکوک توسط دیوار آتش مسدود شد.';
			if ( 'ip_blocked' === $code && '' !== $ip ) {
				$throttle   = self::check_blocked_log_throttle( $ip );
				$should_log = $throttle['log'];
				if ( $should_log && $throttle['suppressed'] > 0 ) {
					$reason_txt .= sprintf( ' (+%d تلاش تکراری مسدودشده)', (int) $throttle['suppressed'] );
				}
			}

			if ( $should_log ) {
				God_Seo_Security_Data::log_event(
					$code,
					isset( $decision['severity'] ) ? $decision['severity'] : 'high',
					$reason_txt,
					array( 'ip' => $ip )
				);
			}
			if ( ! empty( $decision['score_weight'] ) && '' !== $ip ) {
				self::record_suspicious_hit( $ip, (int) $decision['score_weight'], $decision['reason'] );
			}
			self::terminate_blocked_request(
				isset( $decision['status'] ) ? (int) $decision['status'] : 403,
				'دسترسی مسدود شد — GOD Security',
				isset( $decision['reason'] ) ? $decision['reason'] : 'درخواست شما توسط سیستم امنیتی سایت متوقف شد.'
			);
		}
	}

	/**
	 * Throttle duplicate `ip_blocked` event rows per IP to at most 1 row per 60 seconds
	 * while tracking suppressed hit counts cleanly (rule `hits` counter always increments).
	 *
	 * @param string $ip Client IP.
	 * @return array{log:bool,suppressed:int}
	 */
	public static function check_blocked_log_throttle( $ip ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip ) {
			return array( 'log' => true, 'suppressed' => 0 );
		}
		$hash  = God_Seo_Security_Loader::ip_hash( $ip );
		$key   = 'god_sec_blklog_' . $hash;
		$state = get_transient( $key );
		$now   = time();

		if ( is_array( $state ) && isset( $state['logged_at'] ) && ( $now - (int) $state['logged_at'] ) < 60 ) {
			$state['suppressed'] = isset( $state['suppressed'] ) ? ( (int) $state['suppressed'] + 1 ) : 1;
			set_transient( $key, $state, 5 * MINUTE_IN_SECONDS );
			return array( 'log' => false, 'suppressed' => (int) $state['suppressed'] );
		}

		$prev_suppressed = ( is_array( $state ) && ! empty( $state['suppressed'] ) ) ? (int) $state['suppressed'] : 0;
		set_transient(
			$key,
			array(
				'logged_at'  => $now,
				'suppressed' => 0,
			),
			5 * MINUTE_IN_SECONDS
		);
		return array( 'log' => true, 'suppressed' => $prev_suppressed );
	}

	/**
	 * Track suspicious IP threat score and auto-ban with progressive strike escalation.
	 *
	 * @param string $ip     Client IP.
	 * @param int    $weight Threat points to add.
	 * @param string $reason Last trigger reason.
	 * @return array{score:int,banned:bool,duration_mins?:int,strikes?:int}
	 */
	public static function record_suspicious_hit( $ip, $weight, $reason = '' ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip ) {
			return array( 'score' => 0, 'banned' => false );
		}
		foreach ( God_Seo_Security_Data::active_rules()['allow'] as $rule ) {
			if ( self::ip_in_cidr( $ip, $rule['ip_cidr'] ) ) {
				return array( 'score' => 0, 'banned' => false );
			}
		}
		$s         = God_Seo_Security_Data::settings();
		$threshold = max( 2, (int) $s['waf_auto_ban_score'] );
		$hash      = God_Seo_Security_Loader::ip_hash( $ip );
		$key       = 'god_sec_score_' . $hash;
		$score     = (int) get_transient( $key ) + max( 1, (int) $weight );
		set_transient( $key, $score, HOUR_IN_SECONDS );

		$banned        = false;
		$duration_mins = 0;
		$strikes       = 0;
		if ( $score >= $threshold ) {
			$esc_key       = 'god_sec_waf_esc_' . $hash;
			$strikes       = (int) get_transient( $esc_key ) + 1;
			$ladder        = array( 1 => 60, 2 => 360, 3 => 1440 );
			$duration_mins = isset( $ladder[ $strikes ] ) ? $ladder[ $strikes ] : 10080;
			set_transient( $esc_key, $strikes, 7 * DAY_IN_SECONDS );

			$note = sprintf( 'مسدودسازی خودکار مشکوک (%d امتیاز | سابقه #%d | %d دقیقه): %s', $score, $strikes, $duration_mins, $reason );
			God_Seo_Security_Data::add_rule( 'block', $ip, $note, 'waf', $duration_mins );
			delete_transient( $key );
			if ( class_exists( 'God_Seo_Security_Monitor' ) ) {
				God_Seo_Security_Monitor::maybe_send_alert( 'waf_autoban', $strikes >= 2 ? 'critical' : 'high', $note, array( 'ip' => $ip ) );
			}
			$banned = true;
		}
		return array(
			'score'         => $score,
			'banned'        => $banned,
			'duration_mins' => $duration_mins,
			'strikes'       => $strikes,
		);
	}

	/**
	 * Terminate HTTP request cleanly with security headers + noindex.
	 *
	 * @param int    $status  HTTP status code (403/503/404).
	 * @param string $title   Heading text.
	 * @param string $message Explanation text.
	 */
	public static function terminate_blocked_request( $status, $title, $message ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			status_header( $status );
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
			self::emit_header_list( self::build_security_headers( is_ssl() ) );
		}
		wp_die(
			'<div dir="rtl" style="font-family:tahoma,sans-serif;line-height:1.8;"><h2 style="margin-top:0;color:#991b1b;">' . esc_html( $title ) . '</h2><p>' . esc_html( $message ) . '</p></div>',
			esc_html( $title ),
			array( 'response' => absint( $status ) )
		);
	}

	/**
	 * Build the effective HTTP Security Headers map (pure & testable).
	 *
	 * @param bool|null $is_ssl HTTPS indicator (defaults to is_ssl()).
	 * @return array header_name => header_value
	 */
	public static function build_security_headers( $is_ssl = null ) {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['headers_enabled'] ) ) {
			return array();
		}
		if ( null === $is_ssl ) {
			$is_ssl = is_ssl();
		}

		$headers = array();
		if ( ! empty( $s['header_xfo'] ) ) {
			$headers['X-Frame-Options'] = God_Seo_Security_Data::clean_header_value( $s['header_xfo'] );
		}
		if ( ! empty( $s['header_nosniff'] ) ) {
			$headers['X-Content-Type-Options'] = 'nosniff';
		}
		if ( ! empty( $s['header_referrer'] ) ) {
			$headers['Referrer-Policy'] = God_Seo_Security_Data::clean_header_value( $s['header_referrer'] );
		}
		if ( ! empty( $s['header_permissions'] ) ) {
			$val = God_Seo_Security_Data::clean_header_value( $s['header_permissions'] );
			if ( '' !== $val ) {
				$headers['Permissions-Policy'] = $val;
			}
		}
		if ( ! empty( $s['header_coop'] ) ) {
			$headers['Cross-Origin-Opener-Policy'] = God_Seo_Security_Data::clean_header_value( $s['header_coop'] );
		}
		if ( ! empty( $s['header_corp'] ) ) {
			$headers['Cross-Origin-Resource-Policy'] = God_Seo_Security_Data::clean_header_value( $s['header_corp'] );
		}
		if ( $is_ssl && ! empty( $s['header_hsts'] ) ) {
			$headers['Strict-Transport-Security'] = 'max-age=31536000' . ( ! empty( $s['header_hsts_subdomains'] ) ? '; includeSubDomains' : '' );
		}
		$csp = isset( $s['header_csp_policy'] ) ? God_Seo_Security_Data::clean_header_value( $s['header_csp_policy'] ) : '';
		if ( '' !== $csp && ! empty( $s['header_csp_mode'] ) && 'off' !== $s['header_csp_mode'] ) {
			$hdr_name             = ( 'enforce' === $s['header_csp_mode'] ) ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
			$headers[ $hdr_name ] = $csp;
		}
		return $headers;
	}

	/**
	 * Send security headers on WordPress responses.
	 */
	public static function send_security_headers() {
		if ( headers_sent() ) {
			return;
		}
		$s = God_Seo_Security_Data::settings();
		if ( ! empty( $s['hide_wp_version'] ) && function_exists( 'header_remove' ) ) {
			@header_remove( 'X-Powered-By' ); // phpcs:ignore
		}
		self::emit_header_list( self::build_security_headers( is_ssl() ) );
	}

	/**
	 * Emit sanitized header map cleanly.
	 *
	 * @param array $headers Header key => val.
	 */
	private static function emit_header_list( $headers ) {
		foreach ( $headers as $name => $val ) {
			$clean_name = God_Seo_Security_Data::clean_header_value( $name );
			$clean_val  = God_Seo_Security_Data::clean_header_value( $val );
			if ( '' !== $clean_name && '' !== $clean_val ) {
				header( $clean_name . ': ' . $clean_val, true );
			}
		}
	}

	/**
	 * Enforce DISALLOW_FILE_EDIT via capabilities when configured (safe runtime lock).
	 *
	 * @param array  $caps    Primitive caps.
	 * @param string $cap     Checked cap.
	 * @param int    $user_id User ID.
	 * @param array  $args    Args.
	 * @return array
	 */
	public static function filter_file_edit_caps( $caps, $cap, $user_id, $args ) {
		if ( in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ) {
			$s = God_Seo_Security_Data::settings();
			if ( ! empty( $s['disallow_file_edit'] ) ) {
				return array( 'do_not_allow' );
			}
		}
		return $caps;
	}

	/**
	 * Block unauthenticated ?author=N numeric enumeration probes.
	 */
	public static function block_author_enumeration() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['disable_user_enumeration'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['author'] ) && is_numeric( $_GET['author'] ) ) {
			$ip = God_Seo_Security_Loader::client_ip();
			God_Seo_Security_Data::log_event( 'enum_block', 'medium', 'تلاش برای شناسایی نام کاربری مدیران از طریق ?author=' . (int) $_GET['author'], array( 'ip' => $ip ) ); // phpcs:ignore
			self::record_suspicious_hit( $ip, 2, 'Author ID Enumeration' );
			self::terminate_blocked_request( 403, 'دسترسی مسدود شد', 'شمارش نام کاربری کاربران از این مسیر مجاز نیست.' );
		}
	}

	/**
	 * Protect unauthenticated /wp/v2/users and enforce Quarantined REST Route Prefixes.
	 *
	 * @param mixed           $result  Pre-dispatch result.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function guard_rest_endpoints( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}
		$route = (string) $request->get_route();
		$s     = God_Seo_Security_Data::settings();

		// 1. Protect /wp/v2/users against anonymous enumeration.
		if ( ! empty( $s['seo_block_rest_users'] ) && ! is_user_logged_in() ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				$ip = God_Seo_Security_Loader::client_ip();
				God_Seo_Security_Data::log_event( 'rest_enum_block', 'medium', 'درخواست ناشناس به مسیر کاربران REST API (/wp/v2/users) مسدود شد.', array( 'ip' => $ip, 'uri' => $route ) );
				if ( '' !== $ip ) {
					self::record_suspicious_hit( $ip, 2, 'REST API Users Enumeration' );
				}
				return new WP_Error( 'god_sec_rest_forbidden', 'دسترسی عمومی به لیست کاربران مسدود است.', array( 'status' => 401 ) );
			}
		}

		// 2. Quarantined REST prefixes (flagged via New Routes Security Auditor).
		if ( ! empty( $s['quarantined_rest_prefixes'] ) && ! current_user_can( 'manage_options' ) && ! God_Seo_Security_Loader::is_safe_mode() ) {
			$prefixes = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['quarantined_rest_prefixes'] ) ) );
			foreach ( $prefixes as $pref ) {
				$norm = '/' . ltrim( $pref, '/' );
				if ( '' !== $pref && 0 === stripos( $route, $norm ) ) {
					God_Seo_Security_Data::log_event( 'route_quarantine', 'high', 'درخواست به مسیر REST قرنطینه‌شده مسدود شد: ' . $route );
					return new WP_Error( 'god_sec_route_quarantined', 'این مسیر REST موقتاً قرنطینه شده است.', array( 'status' => 403 ) );
				}
			}
		}

		// 3. Panic Lockdown REST mutation protection.
		if ( ! empty( $s['panic_lockdown'] ) && ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) && ! God_Seo_Security_Loader::is_safe_mode() ) {
			if ( in_array( strtoupper( $request->get_method() ), array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
				return new WP_Error( 'god_sec_lockdown', 'حالت قفل اضطراری فعال است.', array( 'status' => 503 ) );
			}
		}

		return $result;
	}

	/**
	 * Switch GOD Coder PHP snippets into safe pause while Panic Lockdown is active.
	 *
	 * @param bool $safe Existing state.
	 * @return bool
	 */
	public static function maybe_safe_snippets_on_lockdown( $safe ) {
		if ( $safe ) {
			return true;
		}
		$s = God_Seo_Security_Data::settings();
		return ! empty( $s['panic_lockdown'] );
	}
}
