<?php
/**
 * GOD Security — Growth Hub Dashboards (6 Screens) & REST Action Router.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Reports {

	/**
	 * Route report slug to its builder callback.
	 *
	 * @param string $id Report key (`security`, `security-login`, ...).
	 * @return array|null
	 */
	public static function build_report( $id ) {
		switch ( $id ) {
			case 'security':
				return self::report_overview();
			case 'security-login':
				return self::report_login();
			case 'security-staff':
				return self::report_staff();
			case 'security-ips':
				return self::report_ips();
			case 'security-headers':
				return self::report_headers();
			case 'security-seo':
				return self::report_seo();
			case 'security-audit':
				return self::report_audit();
		}
		return null;
	}

	/**
	 * Overview & Anti-Corruption Dashboard (`security`).
	 *
	 * @return array
	 */
	public static function report_overview() {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$s         = God_Seo_Security_Data::settings();
		$integrity = God_Seo_Security_Integrity::scan_integrity();
		$routes    = God_Seo_Security_Integrity::audit_routes();
		$seo_scan  = God_Seo_Security_Seo::scan_seo_integrity( 80 );
		$rules     = God_Seo_Security_Data::active_rules();
		$links_tbl = $wpdb->prefix . 'god_seo_staff_links';
		$ev_tbl    = $wpdb->prefix . 'god_seo_security_events';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$staff_active = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$links_tbl} WHERE status = 'active'" );
		$threats_24h  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev_tbl} WHERE severity IN ('high','critical') AND created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$recent_ev    = $wpdb->get_results( "SELECT id, event_type, severity, ip, username, method, uri, reason, created_at FROM {$ev_tbl} ORDER BY id DESC LIMIT 20", ARRAY_A );
		// phpcs:enable

		$r = new God_Seo_Growth_Report(
			'GOD Security — امنیت جامع، فایروال، ضد خرابی و پنل کارکنان',
			'پایش لحظه‌ای مسیرهای ورود، آی‌پی‌های مشکوک، ضد بروت‌فورس، هدرهای امنیتی، امنیت سئو و لینک‌های اختصاصی همکاران.'
		);

		$checks = array();
		$checks[] = God_Seo_Growth_Report::check(
			! empty( $s['brute_force_enabled'] ) ? 'pass' : 'fail',
			'محافظت ضد بروت‌فورس و مسدودسازی خودکار',
			! empty( $s['brute_force_enabled'] ) ? sprintf( 'فعال (حداکثر %d تلاش ناموفق در %d دقیقه ← قفل %d دقیقه‌ای)', $s['brute_max_attempts'], $s['brute_window_mins'], $s['brute_lockout_mins'] ) : 'محافظت ضد بروت‌فورس خاموش است!',
			'در تب «مسیر ورود و ضد بروت‌فورس» فعال کنید.',
			array( 'priority' => 'very_high', 'tab' => 'security-login' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			! empty( $s['waf_enabled'] ) ? 'pass' : 'fail',
			'فایروال WAF و شناسایی آی‌پی‌های مشکوک',
			! empty( $s['waf_enabled'] ) ? 'درخواست‌های .env / .git / SQLi / XSS و اسکنرها مسدود می‌شوند.' : 'فایروال وب (WAF) غیرفعال است.',
			'در تب «آی‌پی‌های مشکوک و فایروال» روشن کنید.',
			array( 'priority' => 'very_high', 'tab' => 'security-ips' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			! empty( $s['headers_enabled'] ) ? 'pass' : 'warn',
			'هدرهای امنیتی HTTP (X-Frame / Nosniff / Referrer / COOP)',
			! empty( $s['headers_enabled'] ) ? count( God_Seo_Security_Firewall::build_security_headers() ) . ' هدر امنیتی فعال روی خروجی سایت ارسال می‌شود.' : 'ارسال هدرهای امنیتی غیرفعال است.',
			'در تب «هدرهای امنیتی» تنظیم کنید.',
			array( 'priority' => 'high', 'tab' => 'security-headers' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			empty( $integrity['rogue_uploads_php'] ) ? 'pass' : 'fail',
			'اسکن فایل‌های PHP مخرب در پوشه آپلودها (ضد خرابی)',
			empty( $integrity['rogue_uploads_php'] ) ? "هیچ فایل اجرایی PHP مشکوکی در \u{2066}wp-content/uploads\u{2069} یافت نشد." : count( $integrity['rogue_uploads_php'] ) . ' فایل PHP مشکوک در uploads پیدا شد!',
			"فایل‌های مشکوک را بررسی و دیوار دفاعی \u{2066}.htaccess\u{2069} آپلودها را فعال کنید.",
			array( 'priority' => 'very_high' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			$integrity['uploads_protected'] ? 'pass' : 'warn',
			"قفل اجرای PHP در پوشه \u{2066}wp-content/uploads (.htaccess)\u{2069}",
			$integrity['uploads_protected'] ? 'دیوار دفاعی GOD Security برای uploads فعال است.' : "فایل \u{2066}.htaccess\u{2069} جلوگیری از اجرای PHP در uploads هنوز اعمال نشده است.",
			"دکمه «محافظت \u{2066}.htaccess\u{2069} آپلودها» را بزنید (با بکاپ و بازگشت ۱ کلیکی).",
			array( 'priority' => 'high', 'action' => array( 'label' => "محافظت \u{2066}.htaccess\u{2069} آپلودها", 'action' => 'sec_uploads_protect' ) )
		);
		$checks[] = God_Seo_Growth_Report::check(
			$integrity['has_baseline'] && empty( $integrity['modified_files'] ) ? 'pass' : ( ! $integrity['has_baseline'] ? 'info' : 'warn' ),
			'یکپارچگی فایل‌های هسته افزونه (SHA-256 Anti-Tamper)',
			! $integrity['has_baseline'] ? 'هنوز اثر انگشت اولیه (Baseline) ثبت نشده است (' . $integrity['total_files'] . ' فایل).' : ( empty( $integrity['modified_files'] ) ? 'تمام ' . $integrity['total_files'] . ' فایل با امضای تاییدشده مطابقت دارند.' : count( $integrity['modified_files'] ) . ' فایل تغییر یافته و ' . count( $integrity['added_files'] ) . ' فایل جدید شناسایی شد!' ),
			'با یک کلیک اثر انگشت فایل‌ها را ثبت و مقایسه کنید.',
			array( 'priority' => 'high', 'action' => array( 'label' => 'ثبت اثر انگشت فایل‌ها', 'action' => 'sec_file_baseline' ) )
		);
		$checks[] = God_Seo_Growth_Report::check(
			$routes['has_baseline'] && 0 === $routes['new_count'] ? 'pass' : ( ! $routes['has_baseline'] ? 'info' : 'warn' ),
			'پایش امنیت مسیرهای جدید (REST API و AJAX)',
			! $routes['has_baseline'] ? sprintf( '%d مسیر REST و %d اکشن عمومی AJAX شناسایی شد — مبنای امن هنوز ثبت نشده است.', $routes['total_rest'], $routes['total_ajax'] ) : ( $routes['new_count'] > 0 ? $routes['new_count'] . ' مسیر جدید نسبت به مبنای ثبت‌شده اضافه شده است!' : 'هیچ مسیر جدید ناشناخته‌ای اضافه نشده است.' ),
			'در تب «امنیت سئو و مسیرهای جدید» بازبینی و تایید کنید.',
			array( 'priority' => 'high', 'tab' => 'security-seo' )
		);
		$checks[] = God_Seo_Growth_Report::check(
			0 === $seo_scan['findings_count'] ? 'pass' : 'fail',
			'امنیت سئو و سلامت ایندکس (Anti-Spam / Tamper)',
			0 === $seo_scan['findings_count'] ? 'هیچ کد مخرب سئو، لینک پنهان یا تغییر مشکوکی در مطالب یافت نشد.' : $seo_scan['findings_count'] . ' هشدار امنیت سئو در بررسی سایت پیدا شد.',
			'جزئیات را در تب «امنیت سئو و مسیرهای جدید» ببینید.',
			array( 'priority' => 'high', 'tab' => 'security-seo' )
		);

		$env          = God_Seo_Security_Monitor::audit_environment();
		$totp_on      = God_Seo_Security_Totp::is_user_enabled( get_current_user_id() );
		$last_malware = get_option( God_Seo_Security_Monitor::SCAN_OPT, array() );
		$mal_findings = ( is_array( $last_malware ) && isset( $last_malware['findings'] ) ) ? (array) $last_malware['findings'] : array();
		$checks[]     = God_Seo_Growth_Report::check(
			$totp_on ? 'pass' : 'warn',
			'احراز هویت دومرحله‌ای (2FA TOTP) حساب مدیر',
			$totp_on ? 'ورود دومرحله‌ای روی حساب فعلی شما فعال است.' : 'برای حساب فعلی شما هنوز ورود دومرحله‌ای (Google Authenticator) فعال نشده است.',
			'در تب «مسیر ورود، 2FA و بروت‌فورس» با ۶۰ ثانیه کلید اختصاصی خود را فعال کنید.',
			array( 'priority' => 'high', 'tab' => 'security-login' )
		);
		$checks[]     = God_Seo_Growth_Report::check(
			0 === $env['total_updates'] ? 'pass' : 'warn',
			'به‌روزرسانی‌های امنیتی افزونه، قالب و هسته وردپرس',
			0 === $env['total_updates'] ? 'هیچ به‌روزرسانی معوقی برای هسته یا افزونه‌ها ثبت نشده است.' : sprintf( '%d به‌روزرسانی معوق (هسته: %d | افزونه: %d | قالب: %d) نیاز به بررسی دارد.', $env['total_updates'], $env['core_updates'], $env['plugin_updates'], $env['theme_updates'] ),
			'به‌روزرسانی‌های معوق را نصب کرده و افزونه‌های غیرفعال اضافی (' . $env['inactive_plugins'] . ' مورد) را بررسی کنید.',
			array( 'priority' => 'high', 'tab' => 'security-audit' )
		);
		$checks[]     = God_Seo_Growth_Report::check(
			! empty( $last_malware['saved'] ) && empty( $mal_findings ) ? 'pass' : ( empty( $last_malware['saved'] ) ? 'info' : 'fail' ),
			'اسکنر هیورستیک بدافزار و بک‌دور',
			empty( $last_malware['saved'] ) ? 'هنوز اسکن بدافزار اجرا نشده است.' : ( empty( $mal_findings ) ? sprintf( 'آخرین اسکن (%d فایل) کاملاً پاک بود.', (int) $last_malware['scanned'] ) : count( $mal_findings ) . ' الگوی مشکوک بک‌دور شناسایی شد!' ),
			'در تب «اسکن بدافزار، فعالیت و هشدار» اسکن را اجرا کنید.',
			array( 'priority' => 'very_high', 'tab' => 'security-audit' )
		);

		$r->kpi( 'رویدادهای حساس ۲۴ساعت', $threats_24h, $threats_24h > 0 ? 'warn' : 'good' );
		$r->kpi( 'آی‌پی‌های مسدودشده', count( $rules['block'] ), count( $rules['block'] ) > 0 ? 'brand' : 'neutral' );
		$r->kpi( 'لینک‌های فعال کارکنان', $staff_active, 'good' );
		$r->kpi( 'حالت قفل اضطراری', ! empty( $s['panic_lockdown'] ) ? 'فعال (قفل)' : 'عادی', ! empty( $s['panic_lockdown'] ) ? 'bad' : 'good' );

		$buttons = array(
			array( 'label' => ! empty( $s['panic_lockdown'] ) ? 'خروج از قفل اضطراری' : 'فعال‌سازی قفل اضطراری (Panic Lockdown)', 'action' => 'sec_toggle_lockdown', 'primary' => empty( $s['panic_lockdown'] ) ),
			array( 'label' => 'تولید لینک بازیابی اضطراری (ضد قفل ادمین)', 'action' => 'sec_rotate_recovery' ),
			array( 'label' => "محافظت \u{2066}.htaccess\u{2069} آپلودها", 'action' => 'sec_uploads_protect' ),
			array( 'label' => 'ثبت اثر انگشت فایل‌ها (SHA-256)', 'action' => 'sec_file_baseline' ),
		);
		if ( $integrity['has_htaccess_bak'] ) {
			$buttons[] = array( 'label' => "بازگردانی \u{2066}.htaccess\u{2069} قبلی آپلودها", 'action' => 'sec_uploads_restore', 'confirm' => "فایل \u{2066}.htaccess\u{2069} قبلی پوشه آپلودها بازگردانی شود؟" );
		}
		$r->actions( $buttons );

		$r->checks( 'وضعیت کامل لایه‌های امنیتی', $checks );
		$r->score_from_checks();

		$hint = (string) get_option( 'god_seo_security_recovery_hint', '' );
		$r->note(
			'ضمانت ضد خرابی و جلوگیری از قفل‌شدن (Anti-Lockout)',
			array(
				'IP فعلی شما: ' . ( God_Seo_Security_Loader::client_ip() ?: 'ناشناس' ) . ' — هرگز به‌صورت تصادفی توسط مدیر مسدود نمی‌شود.',
				'کلید بازیابی اضطراری فعلی با پیشوند (' . ( $hint ?: 'تنظیم‌نشده' ) . ') ذخیره شده و در صورت قفل‌شدن با دکمه بالا قابل تولید مجدد است.',
				'در مواقع بحرانی سرور همیشه می‌توانید ثابت GOD_SECURITY_SAFE_MODE را در wp-config.php برابر true قرار دهید تا دیوار آتش موقتاً غیرفعال بماند.',
			),
			'info'
		);

		$sev_labels = array(
			'critical' => 'بحرانی',
			'high'     => 'بالا',
			'medium'   => 'متوسط',
			'low'      => 'کم',
			'info'     => 'اطلاع',
		);
		$ev_rows = array();
		foreach ( (array) $recent_ev as $ev ) {
			$tone      = in_array( $ev['severity'], array( 'high', 'critical' ), true ) ? 'bad' : ( 'medium' === $ev['severity'] ? 'warn' : 'neutral' );
			$sev_label = isset( $sev_labels[ $ev['severity'] ] ) ? $sev_labels[ $ev['severity'] ] : $ev['severity'];
			$req_path  = trim( ( isset( $ev['method'] ) ? $ev['method'] . ' ' : '' ) . ( isset( $ev['uri'] ) ? $ev['uri'] : '' ) );
			$ev_rows[] = array(
				'time'   => $ev['created_at'],
				'type'   => $ev['event_type'],
				'sev'    => God_Seo_Growth_Report::badge( $sev_label, $tone ),
				'ip'     => $ev['ip'] ?: '—',
				'uri'    => '' !== $req_path ? mb_substr( $req_path, 0, 72, 'UTF-8' ) : '—',
				'user'   => $ev['username'] ?: '—',
				'reason' => $ev['reason'],
				'_args'  => array( 'ip' => $ev['ip'], 'note' => $ev['reason'] ),
			);
		}
		$r->table(
			'آخرین رخدادهای امنیتی ثبت‌شده',
			array( 'time' => 'زمان (UTC)', 'type' => 'نوع', 'sev' => 'سطح', 'ip' => 'IP', 'uri' => 'مسیر درخواستی', 'user' => 'کاربر', 'reason' => 'توضیح' ),
			$ev_rows,
			'هنوز رویداد امنیتی ثبت نشده است.',
			'',
			array( array( 'label' => 'مسدود دائم', 'action' => 'sec_ban_event_ip', 'confirm' => 'این IP به‌صورت دائمی مسدود شود؟' ) )
		);

		return $r->to_array();
	}

	/**
	 * Login Paths, Brute-Force & Session Control (`security-login`).
	 *
	 * @return array
	 */
	public static function report_login() {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$s      = God_Seo_Security_Data::settings();
		$ev_tbl = $wpdb->prefix . 'god_seo_security_events';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fails_24 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev_tbl} WHERE event_type IN ('login_fail','lockout','honey_user','brute_honeypot') AND created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$ok_24    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev_tbl} WHERE event_type IN ('login_ok','staff_link') AND created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$events   = $wpdb->get_results( "SELECT id, event_type, severity, ip, username, reason, created_at FROM {$ev_tbl} WHERE event_type IN ('login_fail','login_ok','login_new_ip','lockout','honey_user','brute_honeypot','hidden_login_hit') ORDER BY id DESC LIMIT 30", ARRAY_A );
		// phpcs:enable

		$sessions   = God_Seo_Security_Login::active_sessions_summary();
		$uid        = get_current_user_id();
		$totp_on    = God_Seo_Security_Totp::is_user_enabled( $uid );
		$pending_2fa = (string) get_transient( 'god_sec_totp_pending_' . $uid );
		$r          = new God_Seo_Growth_Report(
			'مسیرهای ورود، ورود دومرحله‌ای (2FA TOTP)، ضد بروت‌فورس و نشست‌ها',
			'احراز هویت دومرحله‌ای Google Authenticator، سیاست رمز قوی، مهلت بی‌فعالی نشست‌ها، تغییر امن مسیر ورود wp-login.php و ضد بروت‌فورس.'
		);

		$r->kpi( 'ورود دومرحله‌ای (2FA)', $totp_on ? 'فعال' : 'غیرفعال', $totp_on ? 'good' : 'warn' );
		$r->kpi( 'تلاش‌های ناموفق (۲۴ساعت)', $fails_24, $fails_24 > 5 ? 'warn' : 'good' );
		$r->kpi( 'ورودهای موفق (۲۴ساعت)', $ok_24, 'good' );
		$r->kpi( 'مسیر مخفی wp-login', ! empty( $s['hide_wp_login'] ) && ! empty( $s['custom_login_slug'] ) ? '/' . $s['custom_login_slug'] : 'پیش‌فرض وردپرس', ! empty( $s['hide_wp_login'] ) ? 'good' : 'neutral' );

		$r->actions(
			array_values(
				array_filter(
					array(
						array( 'label' => $totp_on ? 'تولید کلید جدید 2FA (جایگزینی)' : 'ساخت کلید اختصاصی 2FA (Authenticator)', 'action' => 'sec_totp_setup', 'primary' => ! $totp_on ),
						$totp_on ? array( 'label' => 'غیرفعال‌سازی 2FA برای حساب من', 'action' => 'sec_totp_disable', 'confirm' => 'احراز هویت دومرحله‌ای برای حساب فعلی شما خاموش شود؟' ) : null,
						array( 'label' => 'خاتمه اضطراری نشست سایر کاربران (Force Logout)', 'action' => 'sec_kill_other_sessions', 'confirm' => 'آیا تمام کاربران دیگر بجز نشست فعلی شما از سایت خارج شوند؟' ),
					)
				)
			)
		);

		if ( ! $totp_on || '' !== $pending_2fa ) {
			$r->form(
				'فعال‌سازی ورود دومرحله‌ای (TOTP Google Authenticator / Authy)',
				'sec_totp_enable',
				array(
					array( 'name' => 'code', 'label' => 'کد ۶ رقمی نمایش‌داده‌شده در برنامه Authenticator (ابتدا دکمه «ساخت کلید اختصاصی 2FA» بالا را بزنید)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => '123456' ),
				),
				'تایید کد و فعال‌سازی 2FA',
				'' !== $pending_2fa ? 'یک کلید مخفی در حال انتظار برای حساب شما ساخته شده است: ' . $pending_2fa . ' — پس از وارد کردن در Authenticator، کد ۶ رقمی را بزنید تا ۸ کد پشتیبان یک‌بارمصرف صادر شود.' : 'کلیک روی «ساخت کلید اختصاصی 2FA» کلید Secret و آدرس otpauth:// را نمایش می‌دهد؛ تا کد تایید وارد نشود، 2FA قفل نمی‌شود.'
			);
		}

		$r->form(
			'تنظیمات ضد بروت‌فورس، مسیر ورود، سیاست رمز و نشست‌ها',
			'sec_save_settings',
			array(
				array( 'name' => 'brute_force_enabled', 'label' => 'فعال‌سازی موتور ضد بروت‌فورس (مسدودسازی خودکار IP مهاجم)', 'type' => 'checkbox', 'value' => $s['brute_force_enabled'] ),
				array( 'name' => 'brute_max_attempts', 'label' => 'حداکثر تلاش ناموفق مجاز', 'type' => 'number', 'value' => $s['brute_max_attempts'] ),
				array( 'name' => 'brute_window_mins', 'label' => 'بازه شمارش تلاش‌ها (دقیقه)', 'type' => 'number', 'value' => $s['brute_window_mins'] ),
				array( 'name' => 'brute_lockout_mins', 'label' => 'مدت مسدودسازی اولیه (دقیقه)', 'type' => 'number', 'value' => $s['brute_lockout_mins'] ),
				array( 'name' => 'brute_escalate', 'label' => 'افزایش تصاعدی مدت قفل برای حملات تکراری (تا ۲۴ ساعت)', 'type' => 'checkbox', 'value' => $s['brute_escalate'] ),
				array( 'name' => 'login_honeypot', 'label' => 'تله نامرئی ربات (Honeypot) روی فرم ورود', 'type' => 'checkbox', 'value' => $s['login_honeypot'] ),
				array( 'name' => 'login_math_captcha', 'label' => 'کپچای ریاضی پیش‌فرض روی فرم ورود (جایگزین یا مکمل)', 'type' => 'checkbox', 'value' => $s['login_math_captcha'] ),
				array(
					'name'    => 'captcha_provider',
					'label'   => 'ارائه‌دهنده کپچای چندسطحی (فرم‌های ورود، ثبت‌نام، دیدگاه و ووکامرس)',
					'type'    => 'select',
					'value'   => $s['captcha_provider'],
					'options' => array(
						'off'       => 'غیرفعال',
						'math'      => 'کپچای ریاضی بومی بدون نیاز به کلید خارجی',
						'turnstile' => 'Cloudflare Turnstile (سریع و بدون آزار کاربر)',
						'recaptcha' => 'Google reCAPTCHA v2',
					),
				),
				array( 'name' => 'turnstile_site_key', 'label' => 'Cloudflare Turnstile Site Key', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['turnstile_site_key'] ),
				array( 'name' => 'turnstile_secret_key', 'label' => 'Cloudflare Turnstile Secret Key', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['turnstile_secret_key'] ),
				array( 'name' => 'recaptcha_site_key', 'label' => 'Google reCAPTCHA Site Key', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['recaptcha_site_key'] ),
				array( 'name' => 'recaptcha_secret_key', 'label' => 'Google reCAPTCHA Secret Key', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['recaptcha_secret_key'] ),
				array( 'name' => 'captcha_on_login', 'label' => 'نمایش کپچا در فرم ورود وردپرس', 'type' => 'checkbox', 'value' => $s['captcha_on_login'] ),
				array( 'name' => 'captcha_on_register', 'label' => 'نمایش کپچا در فرم عضویت وردپرس', 'type' => 'checkbox', 'value' => $s['captcha_on_register'] ),
				array( 'name' => 'captcha_on_lostpassword', 'label' => 'نمایش کپچا در فرم فراموشی رمز عبور', 'type' => 'checkbox', 'value' => $s['captcha_on_lostpassword'] ),
				array( 'name' => 'captcha_on_comments', 'label' => 'نمایش کپچا برای دیدگاه‌های مهمان', 'type' => 'checkbox', 'value' => $s['captcha_on_comments'] ),
				array( 'name' => 'captcha_on_wc_login', 'label' => 'نمایش کپچا در فرم ورود ووکامرس', 'type' => 'checkbox', 'value' => $s['captcha_on_wc_login'] ),
				array( 'name' => 'captcha_on_wc_register', 'label' => 'نمایش کپچا در فرم عضویت ووکامرس', 'type' => 'checkbox', 'value' => $s['captcha_on_wc_register'] ),
				array( 'name' => 'captcha_on_wc_checkout', 'label' => 'نمایش کپچا در صفحه تسویه‌حساب ووکامرس', 'type' => 'checkbox', 'value' => $s['captcha_on_wc_checkout'] ),
				array( 'name' => 'cookie_brute_force_enabled', 'label' => 'فعال‌سازی قفل کوکی ضد بروت‌فورس (دسترسی به ورود فقط پس از بازدید /?کلید=1)', 'type' => 'checkbox', 'value' => $s['cookie_brute_force_enabled'] ),
				array( 'name' => 'cookie_brute_force_secret', 'label' => 'کلید مخفی صدور کوکی ورود (حداقل ۶ کاراکتر انگلیسی/عدد، مثلاً secret99)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => 'mylogin2026', 'value' => $s['cookie_brute_force_secret'] ),
				array( 'name' => 'cookie_brute_force_redirect', 'label' => 'آدرس هدایت مهاجمان بدون کوکی (پیش‌فرض: صفحه اصلی)', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['cookie_brute_force_redirect'] ),
				array( 'name' => 'block_xmlrpc_auth', 'label' => 'مسدودسازی system.multicall و پینگ‌بک XML-RPC', 'type' => 'checkbox', 'value' => $s['block_xmlrpc_auth'] ),
				array( 'name' => 'totp_enabled', 'label' => 'پشتیبانی سراسری از احراز هویت دومرحله‌ای (2FA TOTP) در ورود وردپرس و پنل کارکنان', 'type' => 'checkbox', 'value' => $s['totp_enabled'] ),
				array( 'name' => 'totp_nudge_admins', 'label' => 'نمایش یادآور امنیتی 2FA در پیشخوان برای مدیرانی که هنوز 2FA ندارند', 'type' => 'checkbox', 'value' => $s['totp_nudge_admins'] ),
				array( 'name' => 'password_policy_enabled', 'label' => 'الزام رمز عبور قوی (حداقل طول، حروف بزرگ/کوچک، عدد، منع نام کاربری و رمزهای لو رفته)', 'type' => 'checkbox', 'value' => $s['password_policy_enabled'] ),
				array( 'name' => 'password_min_length', 'label' => 'حداقل طول رمز عبور (۸ تا ۶۴ کاراکتر)', 'type' => 'number', 'value' => $s['password_min_length'] ),
				array(
					'name'    => 'password_policy_scope',
					'label'   => 'محدوده اعمال سیاست رمز عبور قوی',
					'type'    => 'select',
					'value'   => $s['password_policy_scope'],
					'options' => array(
						'privileged' => 'نقش‌های حساس (مدیرکل، ویرایشگر، مدیر فروشگاه)',
						'all'        => 'همه کاربران سایت (شامل مشتریان و مشترکان)',
					),
				),
				array( 'name' => 'session_idle_mins', 'label' => 'خروج خودکار نشست پس از بی‌فعالی (دقیقه — ۰ = غیرفعال)', 'type' => 'number', 'value' => $s['session_idle_mins'] ),
				array( 'name' => 'max_concurrent_sessions', 'label' => 'حداکثر نشست فعال هم‌زمان برای هر حساب (۰ = نامحدود)', 'type' => 'number', 'value' => $s['max_concurrent_sessions'] ),
				array( 'name' => 'brute_honey_usernames', 'label' => 'نام‌های کاربری تله (بلاک فوری اگر نام کاربری واقعی نباشد — هر خط یکی)', 'type' => 'textarea', 'dir' => 'ltr', 'value' => $s['brute_honey_usernames'] ),
				array( 'name' => 'hide_wp_login', 'label' => 'مخفی‌سازی مسیر wp-login.php و جایگزینی با نامک سفارشی زیر', 'type' => 'checkbox', 'value' => $s['hide_wp_login'] ),
				array( 'name' => 'custom_login_slug', 'label' => 'نامک مسیر ورود اختصاصی (فقط حروف انگلیسی کوچک و خط تیره، مثلاً panel-vorood)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => 'panel-vorood', 'value' => $s['custom_login_slug'] ),
				array( 'name' => 'admin_ip_allowlist_only', 'label' => 'فقط IPهای لیست سفید اجازه ورود و باز کردن پیشخوان داشته باشند (نیازمند ثبت حداقل یک IP سفید)', 'type' => 'checkbox', 'value' => $s['admin_ip_allowlist_only'] ),
			),
			'ذخیره تنظیمات ورود',
			'نکته ایمنی: پیش از فعال کردن «مخفی‌سازی wp-login.php»، آدرس سفارشی و توکن بازیابی اضطراری را در صفحه اصلی GOD Security یادداشت کنید.'
		);

		$sess_rows = array();
		foreach ( $sessions as $sr ) {
			$sess_rows[] = array(
				'login' => $sr['login'],
				'roles' => $sr['roles'],
				'count' => (int) $sr['count'],
				'ip'    => $sr['last_ip'] ?: '—',
				'seen'  => $sr['last_seen'],
				'_args' => array( 'user_id' => $sr['user_id'] ),
			);
		}
		$r->table(
			'نشست‌های فعال کاربران در وردپرس',
			array( 'login' => 'نام کاربری', 'roles' => 'نقش', 'count' => 'نشست‌ها', 'ip' => 'آخرین IP', 'seen' => 'زمان ورود' ),
			$sess_rows,
			'نشست فعالی پیدا نشد.',
			'',
			array( array( 'label' => 'قطع نشست‌ها', 'action' => 'sec_kill_user_sessions', 'confirm' => 'تمام نشست‌های این کاربر قطع شود؟' ) )
		);

		$ev_rows = array();
		foreach ( (array) $events as $ev ) {
			$ev_rows[] = array(
				'time'   => $ev['created_at'],
				'type'   => $ev['event_type'],
				'user'   => $ev['username'] ?: '—',
				'ip'     => $ev['ip'] ?: '—',
				'reason' => $ev['reason'],
				'_args'  => array( 'ip' => $ev['ip'], 'note' => $ev['reason'] ),
			);
		}
		$r->table(
			'گزارش مسیرهای ورود و تلاش‌های بروت‌فورس',
			array( 'time' => 'زمان', 'type' => 'رویداد', 'user' => 'کاربر', 'ip' => 'آی‌پی', 'reason' => 'شرح' ),
			$ev_rows,
			'هنوز رویداد ورودی ثبت نشده است.',
			'',
			array( array( 'label' => 'مسدودسازی IP', 'action' => 'sec_ban_event_ip', 'confirm' => 'این IP مسدود شود؟' ) )
		);

		return $r->to_array();
	}

	/**
	 * Dedicated Staff Panel Portal & Scoped Access Links (`security-staff`).
	 *
	 * @return array
	 */
	public static function report_staff() {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$s         = God_Seo_Security_Data::settings();
		$links_tbl = $wpdb->prefix . 'god_seo_staff_links';
		$ev_tbl    = $wpdb->prefix . 'god_seo_security_events';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$links     = $wpdb->get_results( "SELECT * FROM {$links_tbl} ORDER BY id DESC LIMIT 100", ARRAY_A );
		$staff_ev  = $wpdb->get_results( "SELECT created_at, event_type, ip, username, reason FROM {$ev_tbl} WHERE event_type LIKE 'staff_%' ORDER BY id DESC LIMIT 25", ARRAY_A );
		// phpcs:enable

		$users     = get_users( array( 'number' => 100, 'orderby' => 'ID', 'fields' => 'all_with_meta' ) );
		$user_opts = array( '0' => '— بر اساس نقش کاربری (بدون قفل کاربر) —' );
		foreach ( $users as $u ) {
			$roles                        = implode( ', ', (array) $u->roles );
			$user_opts[ (string) $u->ID ] = sprintf( '%s (#%d — %s)', $u->user_login, $u->ID, $roles );
		}

		$wp_roles_obj = wp_roles();
		$role_opts    = array();
		if ( $wp_roles_obj ) {
			foreach ( $wp_roles_obj->role_names as $rk => $rn ) {
				$role_opts[ $rk ] = $rn;
			}
		}
		$page_scopes = array(
			'posts'    => 'نوشته‌ها و مقالات',
			'products' => 'محصولات فروشگاه (ووکامرس)',
			'orders'   => 'سفارشات ووکامرس',
			'seo'      => 'ابزارهای سئو و رشد (GOD SEO)',
			'media'    => 'کتابخانه رسانه',
			'comments' => 'دیدگاه‌ها',
			'profile'  => 'پروفایل کاربری',
		);

		$active_cnt = 0;
		$total_hits = 0;
		$prefix     = trim( (string) $s['staff_portal_prefix'], '/' ) ?: 'god-staff';
		$status_labels = array(
			'active'    => 'فعال',
			'paused'    => 'متوقف',
			'revoked'   => 'لغوشده',
			'expired'   => 'منقضی',
			'exhausted' => 'مصرف‌شده',
		);
		$link_rows  = array();
		foreach ( (array) $links as $l ) {
			if ( 'active' === $l['status'] ) {
				$active_cnt++;
			}
			$total_hits  += (int) $l['uses_count'];
			$status_tone  = 'active' === $l['status'] ? 'good' : ( 'paused' === $l['status'] ? 'warn' : 'bad' );
			$status_label = isset( $status_labels[ $l['status'] ] ) ? $status_labels[ $l['status'] ] : $l['status'];
			$who          = (int) $l['user_id'] > 0 ? 'کاربر #' . (int) $l['user_id'] : ( $l['allowed_roles'] ?: 'همه نقش‌ها' );
			$url_display  = ( 'login_portal' === $l['link_mode'] ) ? home_url( '/' . $prefix . '/' . $l['slug'] ) : $l['token_hint'];
			$link_rows[]  = array(
				'label'   => $l['label'],
				'mode'    => 'magic_access' === $l['link_mode'] ? 'ورود یک‌کلیکی (Token)' : 'درگاه ورود اختصاصی',
				'url'     => 'login_portal' === $l['link_mode'] ? God_Seo_Growth_Report::link( $l['token_hint'], $url_display ) : $l['token_hint'] . ' (مخفی)',
				'who'     => $who . ( $l['allowed_pages'] ? ' | بخش‌ها: ' . $l['allowed_pages'] : '' ),
				'uses'    => (int) $l['max_uses'] > 0 ? $l['uses_count'] . ' / ' . $l['max_uses'] : (string) $l['uses_count'] . ' / ∞',
				'expires' => $l['expires_at'] ? $l['expires_at'] : 'نامحدود',
				'status'  => God_Seo_Growth_Report::badge( $status_label, $status_tone ),
				'last_ip' => $l['last_ip'] ?: '—',
				'_args'   => array( 'id' => (int) $l['id'] ),
			);
		}

		$r = new God_Seo_Growth_Report(
			'لینک‌های اختصاصی پنل کارکنان (Dedicated Staff Links)',
			'ساخت آدرس ورود اختصاصی یا لینک توکن‌دار موقت برای تیم محتوا، پشتیبانی و فروش با قفل IP، نقش، سقف مصرف و محدودیت صفحات پیشخوان.'
		);
		$r->kpi( 'لینک‌های فعال', $active_cnt, 'good' );
		$r->kpi( 'کل لینک‌های ثبت‌شده', count( $links ) );
		$r->kpi( 'مجموع دفعات ورود پرسنل', $total_hits, 'brand' );
		$r->kpi( 'پیشوند پورتال', '/' . $prefix . '/', 'neutral' );

		$r->form(
			'ایجاد لینک اختصاصی جدید برای کارکنان',
			'sec_staff_create',
			array(
				array( 'name' => 'label', 'label' => 'عنوان یا نام همکار / تیم', 'type' => 'text', 'placeholder' => 'مثلاً: پنل تیم تولید محتوا — شیفت صبح' ),
				array(
					'name'    => 'link_mode',
					'label'   => 'نوع لینک اختصاصی',
					'type'    => 'select',
					'value'   => 'login_portal',
					'options' => array(
						'login_portal' => 'پورتال ورود اختصاصی (با نام کاربری و رمز روی آدرس مجزا)',
						'magic_access' => 'لینک ورود سریع با توکن یک‌بارنمایش (برای کاربر مشخص + سقف مصرف)',
					),
				),
				array( 'name' => 'slug', 'label' => 'نامک دلخواه (فقط برای پورتال ورود، اختیاری)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => 'content-team' ),
				array( 'name' => 'user_id', 'label' => 'کاربر مشخص (برای لینک یک‌کلیکی الزامی؛ برای پورتال اختیاری)', 'type' => 'select', 'value' => '0', 'options' => $user_opts ),
				array( 'name' => 'allowed_roles', 'label' => 'نقش‌های مجاز در پورتال (اگر خالی باشد، هر نقش کاربر انتخابی مجاز است)', 'type' => 'checkboxes', 'options' => $role_opts ),
				array( 'name' => 'allowed_pages', 'label' => 'محدودیت بخش‌های پیشخوان (Scope — خالی = دسترسی عادی نقش کاربر)', 'type' => 'checkboxes', 'options' => $page_scopes ),
				array( 'name' => 'allowed_ips', 'label' => 'محدودیت IP یا رنج CIDR همکار (اختیاری، هر خط یکی)', 'type' => 'textarea', 'dir' => 'ltr', 'placeholder' => '185.x.x.x/32' ),
				array( 'name' => 'redirect_to', 'label' => 'صفحه مقصد پس از ورود در پیشخوان (اختیاری)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => 'edit.php?post_type=product' ),
				array(
					'name'    => 'expires_hours',
					'label'   => 'مدت اعتبار زمانی لینک',
					'type'    => 'select',
					'value'   => '24',
					'options' => array(
						'1'   => '۱ ساعت',
						'6'   => '۶ ساعت',
						'24'  => '۲۴ ساعت (۱ روز)',
						'72'  => '۳ روز',
						'168' => '۷ روز',
						'720' => '۳۰ روز',
						'0'   => 'بدون انقضای زمانی',
					),
				),
				array( 'name' => 'max_uses', 'label' => 'سقف دفعات مجاز استفاده (۰ = نامحدود)', 'type' => 'number', 'value' => '0' ),
			),
			'تولید و فعال‌سازی لینک اختصاصی',
			'برای لینک‌های توکن‌دار (Magic Access)، آدرس کامل فقط یک‌بار هنگام ساخت نمایش داده می‌شود و در دیتابیس صرفاً هش SHA-256 آن ذخیره می‌گردد.'
		);

		$r->table(
			'فهرست لینک‌های اختصاصی پنل کارکنان',
			array( 'label' => 'عنوان', 'mode' => 'نوع', 'url' => 'آدرس / نشانه', 'who' => 'محدودیت دسترسی', 'uses' => 'مصرف', 'expires' => 'انقضا (UTC)', 'status' => 'وضعیت', 'last_ip' => 'آخرین IP' ),
			$link_rows,
			'هنوز هیچ لینک اختصاصی برای کارکنان ساخته نشده است.',
			'',
			array(
				array( 'label' => 'توقف / فعال', 'action' => 'sec_staff_toggle' ),
				array( 'label' => 'لغو دائمی', 'action' => 'sec_staff_revoke', 'confirm' => 'این لینک اختصاصی برای همیشه غیرفعال و لغو شود؟' ),
			)
		);

		$r->form(
			'تنظیمات عمومی پورتال پنل کارکنان',
			'sec_save_settings',
			array(
				array( 'name' => 'staff_portal_enabled', 'label' => 'فعال‌سازی درگاه‌های اختصاصی پنل کارکنان', 'type' => 'checkbox', 'value' => $s['staff_portal_enabled'] ),
				array( 'name' => 'staff_portal_prefix', 'label' => 'پیشوند آدرس درگاه (مثلاً god-staff یا team-panel)', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['staff_portal_prefix'] ),
				array( 'name' => 'staff_portal_title', 'label' => 'عنوان پیش‌فرض صفحه ورود کارکنان', 'type' => 'text', 'value' => $s['staff_portal_title'] ),
				array( 'name' => 'staff_enforce_page_scope', 'label' => 'اعمال سخت‌گیرانه محدودیت صفحات مجاز (Scope) پس از ورود با لینک اختصاصی', 'type' => 'checkbox', 'value' => $s['staff_enforce_page_scope'] ),
			),
			'ذخیره تنظیمات پورتال'
		);

		$sev_rows = array();
		foreach ( (array) $staff_ev as $se ) {
			$sev_rows[] = array(
				'time'   => $se['created_at'],
				'type'   => $se['event_type'],
				'user'   => $se['username'] ?: '—',
				'ip'     => $se['ip'] ?: '—',
				'reason' => $se['reason'],
			);
		}
		$r->table(
			'گزارش ورودها و رویدادهای پنل کارکنان',
			array( 'time' => 'زمان', 'type' => 'رویداد', 'user' => 'کاربر', 'ip' => 'IP', 'reason' => 'شرح' ),
			$sev_rows,
			'هنوز ورود پرسنلی ثبت نشده است.'
		);

		return $r->to_array();
	}

	/**
	 * Suspicious IPs, Whitelist/Blacklist & WAF (`security-ips`).
	 *
	 * @return array
	 */
	public static function report_ips() {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$s     = God_Seo_Security_Data::settings();
		$rules = God_Seo_Security_Data::active_rules( true );
		$ev_t  = $wpdb->prefix . 'god_seo_security_events';
		$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$waf_ev  = $wpdb->get_results( "SELECT id, event_type, severity, ip, method, uri, reason, created_at FROM {$ev_t} WHERE event_type NOT IN ('login_ok','staff_link_created','route_baseline') ORDER BY id DESC LIMIT 40", ARRAY_A );
		$top_ips = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ip, COUNT(*) AS hits, GROUP_CONCAT(DISTINCT event_type ORDER BY event_type SEPARATOR ', ') AS types, MAX(created_at) AS last_seen, MAX(id) AS last_id FROM {$ev_t} WHERE ip <> '' AND severity IN ('medium','high','critical') AND created_at >= %s GROUP BY ip ORDER BY hits DESC, last_id DESC LIMIT 15",
				$since
			),
			ARRAY_A
		);
		// phpcs:enable

		$r = new God_Seo_Growth_Report(
			'آی‌پی‌های مشکوک، لیست سیاه/سفید و فایروال وب (WAF)',
			'شناسایی خودکار اسکنرها و مهاجمان، مدیریت رنج IPv4/IPv6 CIDR، تفکیک پروکسی ایمن و مسدودسازی لحظه‌ای.'
		);

		$r->kpi( 'IP/رنج مسدود فعال', count( $rules['block'] ), count( $rules['block'] ) ? 'bad' : 'good' );
		$r->kpi( 'IP/رنج لیست سفید', count( $rules['allow'] ), 'good' );
		$r->kpi( 'حد امتیاز مسدودسازی WAF', (int) $s['waf_auto_ban_score'], 'brand' );
		$r->kpi( 'IP فعلی شما', God_Seo_Security_Loader::client_ip() ?: '—', 'neutral' );

		$r->form(
			'افزودن قانون IP / CIDR (لیست سیاه یا سفید)',
			'sec_ip_rule_add',
			array(
				array(
					'name'    => 'rule_type',
					'label'   => 'نوع قانون',
					'type'    => 'select',
					'value'   => 'block',
					'options' => array(
						'block' => 'مسدودسازی (Blacklist — 403)',
						'allow' => 'مجاز همیشه (Whitelist — معاف از بلاک و بروت‌فورس)',
					),
				),
				array( 'name' => 'ip_cidr', 'label' => 'آدرس IP یا رنج CIDR (IPv4 یا IPv6)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => '203.0.113.0/24' ),
				array(
					'name'    => 'ttl_minutes',
					'label'   => 'مدت اعتبار',
					'type'    => 'select',
					'value'   => '0',
					'options' => array(
						'0'     => 'دائمی',
						'60'    => '۱ ساعت',
						'1440'  => '۲۴ ساعت',
						'10080' => '۷ روز',
					),
				),
				array( 'name' => 'note', 'label' => 'توضیح / علت', 'type' => 'text', 'placeholder' => 'IP مشکوک اسکنر / IP دفتر شرکت' ),
			),
			'ثبت قانون IP'
		);

		// Exact list of every IP / range blocked right now, with one-tap unblock and unblock + whitelist.
		$my_ip       = God_Seo_Security_Loader::client_ip();
		$block_rules = God_Seo_Security_Data::rules_detailed( 'block', 300 );
		$ev_summary  = self::ip_event_summaries( wp_list_pluck( $block_rules, 'ip_cidr' ) );
		$block_rows  = array();
		foreach ( $block_rules as $rl ) {
			$ip_c         = (string) $rl['ip_cidr'];
			$sum          = isset( $ev_summary[ $ip_c ] ) ? $ev_summary[ $ip_c ] : null;
			$block_rows[] = array(
				'ip'        => $ip_c,
				'source'    => God_Seo_Growth_Report::badge( self::source_label( $rl['source'] ), 'manual' === $rl['source'] ? 'warn' : 'bad' ),
				'reason'    => $rl['note'] ? mb_substr( (string) $rl['note'], 0, 90, 'UTF-8' ) : '—',
				'since'     => self::local_time( $rl['created_at'] ),
				'remaining' => self::remaining_label( $rl['expires_at'] ),
				'hits'      => (int) $rl['hits'],
				'_args'     => array( 'id' => (int) $rl['id'] ),
				'_title'    => 'جزئیات IP مسدود: ' . $ip_c,
				'_copy'     => $ip_c,
				'_detail'   => self::rule_detail_pairs( $rl, $sum, $my_ip ),
			);
		}
		$r->table(
			'IPهای مسدود فعال (دقیق) — رفع مسدودی و لیست سفید',
			array( 'ip' => 'IP / رنج مسدود', 'source' => 'علت مسدودی', 'reason' => 'شرح دقیق', 'since' => 'زمان مسدودی', 'remaining' => 'باقی‌مانده', 'hits' => 'درخواست ردشده' ),
			$block_rows,
			'در حال حاضر هیچ IP یا رنجی مسدود نیست.',
			'اگر IP کارمند اشتباهی بلاک شده، «رفع مسدودی + لیست سفید» را بزنید تا قفل ورود و سابقه بن هم پاک شود و دیگر هرگز خودکار بلاک نشود. روی موبایل دکمه «جزئیات» همه اطلاعات را در یک پنجره نشان می‌دهد.',
			array(
				array( 'label' => 'رفع مسدودی', 'action' => 'sec_ip_unblock', 'confirm' => 'این IP رفع مسدودی شود؟ (قفل ورود و سابقه بن هم پاک می‌شود)' ),
				array( 'label' => 'رفع مسدودی + لیست سفید', 'action' => 'sec_ip_unblock_allow', 'confirm' => 'این IP رفع مسدودی و به لیست سفید (IP مطمئن) اضافه شود؟ IPهای لیست سفید هرگز بلاک نمی‌شوند.', 'tone' => 'good' ),
			),
			'blocked-ips'
		);

		$allow_rows = array();
		foreach ( God_Seo_Security_Data::rules_detailed( 'allow', 300 ) as $rl ) {
			$allow_rows[] = array(
				'ip'      => (string) $rl['ip_cidr'],
				'note'    => $rl['note'] ?: '—',
				'since'   => self::local_time( $rl['created_at'] ),
				'expires' => self::remaining_label( $rl['expires_at'] ),
				'mine'    => ( '' !== $my_ip && God_Seo_Security_Firewall::ip_in_cidr( $my_ip, $rl['ip_cidr'] ) ) ? God_Seo_Growth_Report::badge( 'IP فعلی شما', 'good' ) : '—',
				'_args'   => array( 'id' => (int) $rl['id'] ),
			);
		}
		$r->table(
			'لیست سفید (IPهای مطمئن کارکنان و دفتر)',
			array( 'ip' => 'IP / رنج', 'note' => 'توضیح', 'since' => 'زمان ثبت', 'expires' => 'اعتبار', 'mine' => 'شما' ),
			$allow_rows,
			'هنوز IP مطمئنی ثبت نشده است. IP دفتر یا کارکنان را اینجا اضافه کنید تا هرگز اشتباهی بلاک نشوند.',
			'',
			array( array( 'label' => 'حذف از لیست سفید', 'action' => 'sec_ip_rule_delete', 'confirm' => 'این IP از لیست سفید حذف شود؟' ) ),
			'allowed-ips'
		);

		$r->actions(
			array(
				array( 'label' => 'افزودن IP فعلی من به لیست سفید' . ( '' !== $my_ip ? ' (' . $my_ip . ')' : '' ), 'action' => 'sec_allow_my_ip', 'confirm' => 'IP فعلی شما به لیست سفید اضافه شود؟' ),
			)
		);

		$r->form(
			'بررسی دقیق وضعیت یک IP (چرا بلاک شده؟)',
			'sec_ip_lookup',
			array(
				array( 'name' => 'ip', 'label' => 'آدرس IP کارمند یا بازدیدکننده', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => '203.0.113.25' ),
			),
			'بررسی وضعیت IP'
		);

		$r->form(
			'تنظیمات فایروال وب (WAF) و پروکسی CDN (آروان / کلودفلر)',
			'sec_save_settings',
			array(
				array( 'name' => 'waf_enabled', 'label' => 'فعال‌سازی فایروال درخواست‌های مخرب (WAF)', 'type' => 'checkbox', 'value' => $s['waf_enabled'] ),
				array( 'name' => 'waf_block_probes', 'label' => 'مسدودسازی جستجوی فایل‌های حساس (.env، .git، wp-config.php~، .sql)', 'type' => 'checkbox', 'value' => $s['waf_block_probes'] ),
				array( 'name' => 'waf_block_sqli_xss', 'label' => 'مسدودسازی امضاهای SQLi / XSS / Path Traversal در آدرس و پارامترها', 'type' => 'checkbox', 'value' => $s['waf_block_sqli_xss'] ),
				array( 'name' => 'waf_auto_ban_score', 'label' => 'آستانه امتیاز مشکوک برای بن خودکار ۶۰ دقیقه‌ای', 'type' => 'number', 'value' => $s['waf_auto_ban_score'] ),
				array( 'name' => 'rate_limit_404_enabled', 'label' => 'محدودیت نرخ 404 Flood (مسدودسازی اسکنرهای مسیرهای ناموجود با حفظ خزنده‌های گوگل و AI)', 'type' => 'checkbox', 'value' => $s['rate_limit_404_enabled'] ),
				array( 'name' => 'rate_limit_404_max', 'label' => 'سقف خطای ۴۰۴ مجاز در ۵ دقیقه پیش از بن ۳۰ دقیقه‌ای', 'type' => 'number', 'value' => $s['rate_limit_404_max'] ),
				array( 'name' => 'xmlrpc_disable_all', 'label' => 'غیرفعال‌سازی کامل کل XML-RPC سایت (xmlrpc.php ← 403)', 'type' => 'checkbox', 'value' => $s['xmlrpc_disable_all'] ),
				array( 'name' => 'waf_6g_php_filter', 'label' => 'فعال‌سازی قوانین فایروال سطح ۶ (6G PHP Firewall — متدهای پرریسک و Query مشکوک)', 'type' => 'checkbox', 'value' => $s['waf_6g_php_filter'] ),
				array( 'name' => 'comment_spam_shield', 'label' => 'سپر ضد اسپم دیدگاه (Honeypot + محدودیت لینک مهمان)', 'type' => 'checkbox', 'value' => $s['comment_spam_shield'] ),
				array( 'name' => 'comment_spam_auto_ban', 'label' => 'مسدودسازی خودکار IPهای ارسال‌کننده اسپم دیدگاه مکرر', 'type' => 'checkbox', 'value' => $s['comment_spam_auto_ban'] ),
				array( 'name' => 'geo_blocked_countries', 'label' => 'مسدودسازی کشوری از طریق هدر کلودفلر CF-IPCountry (کدهای ۲ حرفی با کاما، مثلاً CN,RU)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => 'KP,SY', 'value' => $s['geo_blocked_countries'] ),
				array( 'name' => 'mask_logged_ips', 'label' => 'مخفی‌سازی بخش انتهایی IP در گزارش‌ها (حریم خصوصی)', 'type' => 'checkbox', 'value' => $s['mask_logged_ips'] ),
				array( 'name' => 'cdn_auto_detect', 'label' => 'تشخیص خودکار Cloudflare و ArvanCloud (IP واقعی کاربر فقط از سرورهای رسمی همان CDN خوانده می‌شود؛ IP خود CDN هرگز بلاک خودکار نمی‌شود)', 'type' => 'checkbox', 'value' => $s['cdn_auto_detect'] ),
				array( 'name' => 'trust_proxy_headers', 'label' => 'خواندن IP واقعی کاربر از پشت CDN/پروکسی (فقط وقتی IP پروکسی در کادر زیر تایید شده باشد — ضد جعل هدر)', 'type' => 'checkbox', 'value' => $s['trust_proxy_headers'] ),
				array( 'name' => 'trusted_proxies', 'label' => 'رنج IP سرورهای پروکسی/CDN مورد اعتماد (هر خط یک IP یا CIDR)', 'type' => 'textarea', 'dir' => 'ltr', 'placeholder' => "127.0.0.1/32\n10.0.0.0/8", 'value' => $s['trusted_proxies'] ),
			),
			'ذخیره تنظیمات فایروال و پروکسی'
		);

		// Aggregated Top Threat IPs in the last 24 hours for crisp radar monitoring.
		$top_rows = array();
		foreach ( (array) $top_ips as $ti ) {
			$tip        = (string) $ti['ip'];
			$is_blocked = false;
			$is_allowed = false;
			foreach ( $rules['block'] as $br ) {
				if ( God_Seo_Security_Firewall::ip_in_cidr( $tip, $br['ip_cidr'] ) ) {
					$is_blocked = true;
					break;
				}
			}
			foreach ( $rules['allow'] as $ar ) {
				if ( God_Seo_Security_Firewall::ip_in_cidr( $tip, $ar['ip_cidr'] ) ) {
					$is_allowed = true;
					break;
				}
			}
			$last_uri = '';
			if ( ! empty( $ti['last_id'] ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$last_uri = (string) $wpdb->get_var( $wpdb->prepare( "SELECT uri FROM {$ev_t} WHERE id = %d", (int) $ti['last_id'] ) );
			}
			$state_badge = $is_allowed
				? God_Seo_Growth_Report::badge( 'لیست سفید', 'good' )
				: ( $is_blocked ? God_Seo_Growth_Report::badge( 'مسدود فعال', 'bad' ) : God_Seo_Growth_Report::badge( 'تحت رصد', 'warn' ) );
			$top_rows[]  = array(
				'ip'        => $tip,
				'hits'      => (int) $ti['hits'],
				'types'     => mb_substr( (string) $ti['types'], 0, 60, 'UTF-8' ),
				'last_uri'  => '' !== $last_uri ? mb_substr( $last_uri, 0, 60, 'UTF-8' ) : '—',
				'last_seen' => $ti['last_seen'],
				'state'     => $state_badge,
				'_args'     => array( 'ip' => $tip, 'note' => 'رصد مهاجم پرتکرار ۲۴ ساعته (' . (int) $ti['hits'] . ' رخداد): ' . $ti['types'] ),
			);
		}
		$r->table(
			'رادار رصد آی‌پی‌های مهاجم و پرتکرار (۲۴ ساعت اخیر)',
			array( 'ip' => 'IP مهاجم', 'hits' => 'تعداد رخداد', 'types' => 'نوع تهدیدها', 'last_uri' => 'آخرین مسیر', 'last_seen' => 'آخرین مشاهده (UTC)', 'state' => 'وضعیت' ),
			$top_rows,
			'در ۲۴ ساعت گذشته هیچ IP مشکوک یا مهاجمی ثبت نشده است.',
			'آی‌پی‌های پرتکرار بر اساس شدت متوسط به بالا تجمیع می‌شوند تا الگوهای اسکن و حمله فوری دیده شوند.',
			array(
				array( 'label' => 'مسدود دائم', 'action' => 'sec_ban_event_ip', 'confirm' => 'این IP به‌صورت دائمی مسدود شود؟' ),
				array( 'label' => 'لیست سفید', 'action' => 'sec_allow_event_ip' ),
			)
		);

		$ev_rows = array();
		foreach ( (array) $waf_ev as $ev ) {
			$req_path  = trim( ( isset( $ev['method'] ) ? $ev['method'] . ' ' : '' ) . ( isset( $ev['uri'] ) ? $ev['uri'] : '' ) );
			$ev_rows[] = array(
				'time'   => $ev['created_at'],
				'type'   => $ev['event_type'],
				'ip'     => $ev['ip'] ?: '—',
				'uri'    => '' !== $req_path ? mb_substr( $req_path, 0, 72, 'UTF-8' ) : '—',
				'reason' => $ev['reason'],
				'_args'  => array( 'ip' => $ev['ip'], 'note' => $ev['reason'] ),
			);
		}
		$r->table(
			'آی‌پی‌های مشکوک و حملات مسدودشده اخیر',
			array( 'time' => 'زمان', 'type' => 'تهدید', 'ip' => 'IP', 'uri' => 'مسیر درخواستی', 'reason' => 'جزئیات' ),
			$ev_rows,
			'تهدید مشکوکی ثبت نشده است.',
			'',
			array(
				array( 'label' => 'مسدود دائم', 'action' => 'sec_ban_event_ip', 'confirm' => 'این IP به‌صورت دائمی مسدود شود؟' ),
				array( 'label' => 'لیست سفید', 'action' => 'sec_allow_event_ip' ),
			)
		);

		return $r->to_array();
	}

	/**
	 * Security Headers & Core WordPress Hardening (`security-headers`).
	 *
	 * @return array
	 */
	public static function report_headers() {
		$s       = God_Seo_Security_Data::settings();
		$headers = God_Seo_Security_Firewall::build_security_headers( true );
		$r       = new God_Seo_Growth_Report(
			'هدرهای امنیتی HTTP و سخت‌سازی هسته وردپرس',
			'پیکربندی هدرهای مدرن مرورگر (CSP، HSTS، X-Frame، COOP، CORP، Permissions-Policy) و قفل ویرایشگر فایل داخلی.'
		);

		$r->kpi( 'وضعیت ارسال هدرها', ! empty( $s['headers_enabled'] ) ? 'فعال' : 'خاموش', ! empty( $s['headers_enabled'] ) ? 'good' : 'bad' );
		$r->kpi( 'تعداد هدرهای فعال', count( $headers ), 'brand' );
		$r->kpi( 'حالت CSP', $s['header_csp_mode'], 'enforce' === $s['header_csp_mode'] ? 'good' : ( 'report_only' === $s['header_csp_mode'] ? 'warn' : 'neutral' ) );
		$r->kpi( 'قفل ویرایشگر کد هسته', ! empty( $s['disallow_file_edit'] ) ? 'قفل‌شده' : 'باز', ! empty( $s['disallow_file_edit'] ) ? 'good' : 'warn' );

		$r->actions(
			array(
				array( 'label' => 'اعمال پروفایل استاندارد ایمن (پیشنهادی)', 'action' => 'sec_headers_preset_safe', 'primary' => true ),
				array( 'label' => 'پروفایل سخت‌گیرانه + CSP آزمایشی (Report-Only)', 'action' => 'sec_headers_preset_strict' ),
				array( 'label' => 'اعمال قوانین ایمن .htaccess (بلاک 6G + debug.log)', 'action' => 'sec_apply_root_htaccess' ),
				array( 'label' => 'بازیابی نسخه قبلی .htaccess', 'action' => 'sec_restore_root_htaccess', 'confirm' => 'نسخه پشتیبان .htaccess بازگردانی شود؟' ),
				array( 'label' => 'حذف readme.html و license.txt', 'action' => 'sec_delete_wp_readme' ),
			)
		);

		$r->form(
			'پیکربندی دقیق هدرهای امنیتی و سخت‌سازی',
			'sec_save_settings',
			array(
				array( 'name' => 'headers_enabled', 'label' => 'ارسال هدرهای امنیتی HTTP روی پاسخ‌های سایت', 'type' => 'checkbox', 'value' => $s['headers_enabled'] ),
				array( 'name' => 'header_nosniff', 'label' => 'X-Content-Type-Options: nosniff', 'type' => 'checkbox', 'value' => $s['header_nosniff'] ),
				array(
					'name'    => 'header_xfo',
					'label'   => 'X-Frame-Options (ضد Clickjacking)',
					'type'    => 'select',
					'value'   => $s['header_xfo'],
					'options' => array(
						'SAMEORIGIN' => 'SAMEORIGIN (پیشنهادی — نمایش فقط در سایت خودتان)',
						'DENY'       => 'DENY (ممنوعیت کامل iframe)',
						''           => 'ارسال نشود',
					),
				),
				array(
					'name'    => 'header_referrer',
					'label'   => 'Referrer-Policy',
					'type'    => 'select',
					'value'   => $s['header_referrer'],
					'options' => array(
						'strict-origin-when-cross-origin' => 'strict-origin-when-cross-origin (پیشنهادی)',
						'same-origin'                     => 'same-origin',
						'no-referrer'                     => 'no-referrer',
						''                                => 'ارسال نشود',
					),
				),
				array(
					'name'    => 'header_coop',
					'label'   => 'Cross-Origin-Opener-Policy',
					'type'    => 'select',
					'value'   => $s['header_coop'],
					'options' => array(
						'same-origin-allow-popups' => 'same-origin-allow-popups (سازگار با درگاه پرداخت)',
						'same-origin'              => 'same-origin',
						''                         => 'ارسال نشود',
					),
				),
				array(
					'name'    => 'header_corp',
					'label'   => 'Cross-Origin-Resource-Policy',
					'type'    => 'select',
					'value'   => $s['header_corp'],
					'options' => array(
						'same-site'    => 'same-site',
						'same-origin'  => 'same-origin',
						'cross-origin' => 'cross-origin',
						''             => 'ارسال نشود',
					),
				),
				array( 'name' => 'header_hsts', 'label' => 'Strict-Transport-Security (HSTS — فقط روی اتصال HTTPS ارسال می‌شود)', 'type' => 'checkbox', 'value' => $s['header_hsts'] ),
				array( 'name' => 'header_hsts_subdomains', 'label' => 'افزودن includeSubDomains به HSTS', 'type' => 'checkbox', 'value' => $s['header_hsts_subdomains'] ),
				array( 'name' => 'header_permissions', 'label' => 'Permissions-Policy', 'type' => 'text', 'dir' => 'ltr', 'value' => $s['header_permissions'] ),
				array(
					'name'    => 'header_csp_mode',
					'label'   => 'حالت Content-Security-Policy (توصیه: ابتدا Report-Only را تست کنید)',
					'type'    => 'select',
					'value'   => $s['header_csp_mode'],
					'options' => array(
						'off'         => 'غیرفعال',
						'report_only' => 'آزمایشی فقط گزارش (Content-Security-Policy-Report-Only)',
						'enforce'     => 'اعمال سخت‌گیرانه (Content-Security-Policy)',
					),
				),
				array( 'name' => 'header_csp_policy', 'label' => 'قانون Content-Security-Policy', 'type' => 'textarea', 'dir' => 'ltr', 'value' => $s['header_csp_policy'] ),
				array( 'name' => 'disallow_file_edit', 'label' => 'قفل‌کردن ویرایشگر فایل قالب و افزونه در پیشخوان (Anti-Corruption)', 'type' => 'checkbox', 'value' => $s['disallow_file_edit'] ),
				array( 'name' => 'disable_user_enumeration', 'label' => 'جلوگیری از شناسایی نام کاربری از طریق ?author=N و افشای نویسنده oEmbed', 'type' => 'checkbox', 'value' => $s['disable_user_enumeration'] ),
				array( 'name' => 'hide_wp_version', 'label' => 'حذف متای نسخه وردپرس و هدر X-Powered-By', 'type' => 'checkbox', 'value' => $s['hide_wp_version'] ),
				array( 'name' => 'disable_app_passwords', 'label' => 'غیرفعال‌سازی رمزهای اپلیکیشن REST وردپرس (Application Passwords)', 'type' => 'checkbox', 'value' => $s['disable_app_passwords'] ),
				array( 'name' => 'auto_delete_readme', 'label' => 'حذف خودکار readme.html و license.txt پس از هر آپدیت وردپرس', 'type' => 'checkbox', 'value' => $s['auto_delete_readme'] ),
				array( 'name' => 'upgrade_unsafe_http', 'label' => 'سخت‌سازی درخواست‌های خروجی HTTP وردپرس (reject_unsafe_urls)', 'type' => 'checkbox', 'value' => $s['upgrade_unsafe_http'] ),
				array( 'name' => 'htaccess_block_debug_log', 'label' => '[.htaccess] مسدودسازی دسترسی عمومی به فایل debug.log', 'type' => 'checkbox', 'value' => $s['htaccess_block_debug_log'] ),
				array( 'name' => 'htaccess_disable_indexes', 'label' => '[.htaccess] غیرفعال‌سازی فهرست دایرکتوری‌ها (Options -Indexes)', 'type' => 'checkbox', 'value' => $s['htaccess_disable_indexes'] ),
				array( 'name' => 'htaccess_protect_sys_files', 'label' => '[.htaccess] قفل دسترسی به wp-config.php، readme.html و .htaccess', 'type' => 'checkbox', 'value' => $s['htaccess_protect_sys_files'] ),
				array( 'name' => 'htaccess_6g_rules', 'label' => '[.htaccess] فعال‌سازی قوانین فایروال آپاچی 6G Firewall', 'type' => 'checkbox', 'value' => $s['htaccess_6g_rules'] ),
				array( 'name' => 'htaccess_prevent_hotlinking', 'label' => '[.htaccess] جلوگیری از سرقت پهنای‌باند تصاویر (Image Hotlink Prevention)', 'type' => 'checkbox', 'value' => $s['htaccess_prevent_hotlinking'] ),
				array( 'name' => 'copy_protection_enabled', 'label' => 'محافظت از محتوا (غیرفعال‌سازی کلیک راست و کپی برای بازدیدکنندگان عادی)', 'type' => 'checkbox', 'value' => $s['copy_protection_enabled'] ),
				array( 'name' => 'maintenance_mode_enabled', 'label' => 'حالت تعمیر و نگهداری اضطراری (نمایش صفحه 503 برای غیرمدیران)', 'type' => 'checkbox', 'value' => $s['maintenance_mode_enabled'] ),
				array( 'name' => 'maintenance_message', 'label' => 'پیام اختصاصی صفحه تعمیر و نگهداری', 'type' => 'text', 'placeholder' => 'سایت در حال به‌روزرسانی فنی است...', 'value' => $s['maintenance_message'] ),
			),
			'ذخیره هدرهای امنیتی'
		);

		global $wpdb;
		$r->form(
			'تغییر پیشوند جداول دیتابیس (DB Prefix Hardening)',
			'sec_change_db_prefix',
			array(
				array( 'name' => 'new_prefix', 'label' => 'پیشوند جدید جداول (فقط حروف انگلیسی/عدد مثلاً gds8_ — پیشوند فعلی: ' . $wpdb->prefix . ')', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => 'gds_' ),
			),
			'تغییر ایمن پیشوند دیتابیس و wp-config.php',
			'پیش از تغییر پیشوند از دیتابیس بکاپ بگیرید؛ در صورت عدم قابلیت نوشتن wp-config.php تمام تغییرات به‌صورت خودکار بازگردانی می‌شوند.'
		);

		$preview = '';
		foreach ( $headers as $hn => $hv ) {
			$preview .= $hn . ': ' . $hv . "\n";
		}
		$r->output( 'پیش‌نمایش زنده هدرهای خروجی روی HTTPS', '' !== $preview ? $preview : 'هدرهای امنیتی خاموش هستند.' );

		$env        = God_Seo_Security_Monitor::audit_environment();
		$env_checks = array();
		foreach ( $env['checks'] as $chk ) {
			$env_checks[] = God_Seo_Growth_Report::check( $chk['status'], $chk['title'], $chk['detail'], '', array( 'priority' => 'medium' ) );
		}
		$r->checks( 'بررسی سطح حمله محیط و پیکربندی سرور', $env_checks );

		return $r->to_array();
	}

	/**
	 * SEO Security Shield + Complete Audit of New Routes & Endpoints (`security-seo`).
	 *
	 * @return array
	 */
	public static function report_seo() {
		$s        = God_Seo_Security_Data::settings();
		$routes   = God_Seo_Security_Integrity::audit_routes();
		$seo_scan = God_Seo_Security_Seo::scan_seo_integrity( 150 );

		$r = new God_Seo_Growth_Report(
			'امنیت سئو و بررسی امنیت کامل مسیرهای جدید (REST / AJAX / Rewrite)',
			'محافظت در برابر حملات سئوی منفی، اسپم جستجو، تزریق کد در مطالب و پایش تمام مسیرهای جدید ثبت‌شده روی سایت.'
		);
		$r->kpi( 'مسیرهای جدید (Diff از مبنا)', $routes['has_baseline'] ? $routes['new_count'] : 'ثبت نشده', $routes['new_count'] > 0 ? 'warn' : 'good' );
		$r->kpi( 'مسیرهای REST پرریسک', $routes['risky_count'], $routes['risky_count'] > 0 ? 'warn' : 'good' );
		$r->kpi( 'اکشن‌های عمومی AJAX', $routes['total_ajax'], 'brand' );
		$r->kpi( 'یافته‌های امنیت سئو', $seo_scan['findings_count'], $seo_scan['findings_count'] > 0 ? 'bad' : 'good' );

		$r->actions(
			array(
				array( 'label' => 'تایید مسیرهای فعلی به‌عنوان مبنای امن (Approve Baseline)', 'action' => 'sec_route_baseline', 'primary' => true ),
				array( 'label' => 'اسکن مجدد امنیت سئو و ریدایرکت‌ها', 'action' => 'sec_seo_scan_refresh' ),
			)
		);

		$rest_table_rows = array();
		foreach ( array_slice( $routes['rest_rows'], 0, 80 ) as $rr ) {
			$q_list = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['quarantined_rest_prefixes'] ) ) );
			$is_q   = false;
			foreach ( $q_list as $qp ) {
				if ( '' !== $qp && 0 === strpos( $rr['route'], $qp ) ) {
					$is_q = true;
					break;
				}
			}
			$tone              = 'high' === $rr['risk'] ? 'bad' : ( 'medium' === $rr['risk'] ? 'warn' : 'good' );
			$rest_table_rows[] = array(
				'route'   => $rr['route'] . ( $is_q ? ' [قرنطینه]' : '' ),
				'methods' => $rr['methods'],
				'status'  => $rr['is_new'] ? God_Seo_Growth_Report::badge( 'مسیر جدید', 'warn' ) : God_Seo_Growth_Report::badge( 'ثبت‌شده', 'neutral' ),
				'risk'    => God_Seo_Growth_Report::badge( $rr['risk'], $tone ),
				'note'    => $rr['note'],
				'_args'   => array( 'target' => $rr['route'] ),
			);
		}
		$r->table(
			'بررسی امنیت مسیرهای REST API (تشخیص مسیرهای جدید و عمومی)',
			array( 'route' => 'مسیر REST', 'methods' => 'متدها', 'status' => 'وضعیت مبنا', 'risk' => 'ریسک', 'note' => 'تحلیل دسترسی' ),
			$rest_table_rows,
			'مسیر غیرعادی یا جدیدی یافت نشد.',
			$routes['baseline_time'] ? 'آخرین مبنای تاییدشده: ' . wp_date( 'Y-m-d H:i', $routes['baseline_time'] ) : 'برای تشخیص خودکار مسیرهای جدید، دکمه «تایید مسیرهای فعلی به‌عنوان مبنای امن» را بزنید.',
			array( array( 'label' => 'قرنطینه / آزادسازی', 'action' => 'sec_quarantine_rest', 'confirm' => 'وضعیت قرنطینه این مسیر REST تغییر کند؟' ) )
		);

		$ajax_table_rows = array();
		$q_ajax          = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['quarantined_ajax_actions'] ) ) );
		foreach ( array_slice( $routes['ajax_rows'], 0, 80 ) as $ar ) {
			$ajax_table_rows[] = array(
				'action' => $ar['action'] . ( in_array( $ar['action'], $q_ajax, true ) ? ' [قرنطینه]' : '' ),
				'state'  => $ar['is_new'] ? God_Seo_Growth_Report::badge( 'مسیر جدید', 'warn' ) : God_Seo_Growth_Report::badge( 'تاییدشده', 'neutral' ),
				'source' => $ar['source'],
				'_args'  => array( 'target' => $ar['action'] ),
			);
		}
		$r->table(
			'اکشن‌های عمومی AJAX بدون نیاز به ورود (wp_ajax_nopriv_*)',
			array( 'action' => 'نام اکشن AJAX', 'state' => 'مبنا', 'source' => 'فایل و متد ثبت‌کننده' ),
			$ajax_table_rows,
			'اکشن عمومی یافت نشد.',
			'',
			array( array( 'label' => 'قرنطینه / آزادسازی', 'action' => 'sec_quarantine_ajax', 'confirm' => 'وضعیت قرنطینه این اکشن AJAX تغییر کند؟' ) )
		);

		$seo_rows = array();
		foreach ( $seo_scan['findings'] as $sf ) {
			$tone       = 'critical' === $sf['severity'] || 'high' === $sf['severity'] ? 'bad' : 'warn';
			$seo_rows[] = array(
				'sev'    => God_Seo_Growth_Report::badge( $sf['severity'], $tone ),
				'target' => ! empty( $sf['url'] ) ? God_Seo_Growth_Report::link( $sf['target'], $sf['url'] ) : $sf['target'],
				'issue'  => $sf['issue'],
				'fix'    => $sf['fix'],
			);
		}
		$r->table(
			'یافته‌های سپر امنیت سئو (بررسی لینک مخفی، تزریق کد و تغییر ریدایرکت)',
			array( 'sev' => 'شدت', 'target' => 'بخش / صفحه', 'issue' => 'یافته مشکوک', 'fix' => 'راهکار' ),
			$seo_rows,
			sprintf( 'عالی! در اسکن %d صفحه منتشرشده هیچ تزریق کد، لینک پنهان یا تخریب سئویی یافت نشد.', $seo_scan['scanned_posts'] )
		);

		$r->form(
			'تنظیمات سپر امنیت سئو و قرنطینه مسیرها',
			'sec_save_settings',
			array(
				array( 'name' => 'seo_block_search_spam', 'label' => 'مسدودسازی حملات Search Spam (?s= اسپم ژاپنی/دارویی/لینک) + تزریق هدر noindex', 'type' => 'checkbox', 'value' => $s['seo_block_search_spam'] ),
				array( 'name' => 'seo_block_scanners', 'label' => 'مسدودسازی اسکنرهای آسیب‌پذیری (sqlmap، wpscan، nikto) با حفظ خزنده‌های گوگل و AI', 'type' => 'checkbox', 'value' => $s['seo_block_scanners'] ),
				array( 'name' => 'seo_block_rest_users', 'label' => 'مسدودسازی دسترسی ناشناس به /wp-json/wp/v2/users برای جلوگیری از کشف مدیران', 'type' => 'checkbox', 'value' => $s['seo_block_rest_users'] ),
				array( 'name' => 'seo_guard_monitors', 'label' => 'پایش پیوسته تزریق اسکریپت، ریدایرکت خارجی و تغییرات ایندکس سایت', 'type' => 'checkbox', 'value' => $s['seo_guard_monitors'] ),
				array( 'name' => 'quarantined_rest_prefixes', 'label' => 'مسیرهای REST قرنطینه‌شده (مسدود برای غیرادمین — هر خط یکی)', 'type' => 'textarea', 'dir' => 'ltr', 'value' => $s['quarantined_rest_prefixes'] ),
				array( 'name' => 'quarantined_ajax_actions', 'label' => 'اکشن‌های AJAX قرنطینه‌شده برای مهمانان (هر خط یکی)', 'type' => 'textarea', 'dir' => 'ltr', 'value' => $s['quarantined_ajax_actions'] ),
			),
			'ذخیره تنظیمات امنیت سئو'
		);

		return $r->to_array();
	}

	/**
	 * Heuristic Malware Scanner, Activity Audit Log, Environment Checks & Email Alerts (`security-audit`).
	 *
	 * @return array
	 */
	public static function report_audit() {
		global $wpdb;
		God_Seo_Security_Data::ensure_tables();
		$s       = God_Seo_Security_Data::settings();
		$ev_tbl  = $wpdb->prefix . 'god_seo_security_events';
		$env     = God_Seo_Security_Monitor::audit_environment();
		$scan    = get_option( God_Seo_Security_Monitor::SCAN_OPT, array() );
		$scanned = is_array( $scan ) && isset( $scan['scanned'] ) ? (int) $scan['scanned'] : 0;
		$mal     = is_array( $scan ) && isset( $scan['findings'] ) ? (array) $scan['findings'] : array();

		$audit_types = "'user_created','role_changed','user_deleted','plugin_activated','plugin_deactivated','plugin_installed','theme_switched','theme_installed','option_critical','password_reset_req','admin_account_changed','app_password_created','login_new_ip','totp_enabled','totp_disabled','totp_backup_used','totp_fail','malware_found','integrity_alert','htaccess_updated','db_prefix_changed','uploads_hardened','panic_lockdown','recovery_invalid','flood_404'";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$act_24h   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev_tbl} WHERE event_type IN ({$audit_types}) AND created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		$act_rows  = $wpdb->get_results( "SELECT created_at, event_type, severity, username, ip, reason FROM {$ev_tbl} WHERE event_type IN ({$audit_types}) ORDER BY id DESC LIMIT 40", ARRAY_A );
		// phpcs:enable

		$r = new God_Seo_Growth_Report(
			'اسکن بدافزار، گزارش فعالیت ادمین‌ها و هشدارهای امنیتی',
			'اسکن هیورستیک بک‌دور و شل‌کدها در قالب و آپلودها، ثبت تمام تغییرات کاربران و افزونه‌ها، ممیزی به‌روزرسانی‌ها و ارسال هشدار ایمیلی.'
		);
		$r->kpi( 'یافته‌های مشکوک بدافزار', ! empty( $scan['saved'] ) ? count( $mal ) : 'اسکن‌نشده', empty( $mal ) ? ( ! empty( $scan['saved'] ) ? 'good' : 'neutral' ) : 'bad' );
		$r->kpi( 'به‌روزرسانی‌های معوق', $env['total_updates'], $env['total_updates'] > 0 ? 'warn' : 'good' );
		$r->kpi( 'رویداد فعالیت (۲۴ساعت)', $act_24h, 'brand' );
		$r->kpi( 'هشدار ایمیلی فوری', ! empty( $s['alerts_enabled'] ) ? 'فعال' : 'خاموش', ! empty( $s['alerts_enabled'] ) ? 'good' : 'neutral' );

		$r->actions(
			array(
				array( 'label' => 'اجرای اسکن کامل بدافزار و بک‌دور', 'action' => 'sec_malware_scan', 'primary' => true ),
				array( 'label' => 'دانلود گزارش کامل رویدادها (CSV ایمن)', 'action' => 'sec_export_events_csv' ),
				array( 'label' => 'خروجی کامل دیتابیس (SQL Backup)', 'action' => 'sec_export_db_sql' ),
				array( 'label' => 'مشاهده آخرین خطاهای error_log / debug.log', 'action' => 'sec_view_error_log' ),
				array( 'label' => 'ارسال ایمیل آزمایشی هشدار امنیتی', 'action' => 'sec_send_test_alert' ),
			)
		);

		$mal_rows = array();
		foreach ( $mal as $mf ) {
			$tone       = 'critical' === $mf['severity'] ? 'bad' : 'warn';
			$mal_rows[] = array(
				'sev'   => God_Seo_Growth_Report::badge( $mf['severity'], $tone ),
				'file'  => $mf['file'],
				'line'  => (int) $mf['line'],
				'rule'  => $mf['rule'],
				'label' => $mf['label'],
			);
		}
		$r->table(
			'نتایج اسکنر بدافزار و فایل‌های مشکوک (قالب، mu-plugins، آپلودها و wp-config)',
			array( 'sev' => 'شدت', 'file' => 'مسیر فایل', 'line' => 'خط', 'rule' => 'شناسه امضا', 'label' => 'شرح خطر' ),
			$mal_rows,
			! empty( $scan['saved'] ) ? sprintf( 'عالی! در اسکن %d فایل PHP هیچ امضای بدافزار یا بک‌دوری یافت نشد.', $scanned ) : 'برای بررسی فایل‌ها، دکمه «اجرای اسکن کامل بدافزار و بک‌دور» را بزنید.',
			! empty( $scan['saved'] ) ? 'آخرین اسکن: ' . wp_date( 'Y-m-d H:i', (int) $scan['saved'] ) . ' (' . $scanned . ' فایل بررسی شد)' : ''
		);

		$env_checks = array(
			God_Seo_Growth_Report::check(
				0 === $env['total_updates'] ? 'pass' : 'warn',
				'وضعیت به‌روزرسانی‌های امنیتی (هسته / افزونه‌ها / قالب)',
				0 === $env['total_updates'] ? 'تمام اجزای وردپرس به‌روز هستند.' : sprintf( 'هسته: %d | افزونه‌ها: %d | قالب‌ها: %d در انتظار به‌روزرسانی هستند (افزونه‌های غیرفعال: %d).', $env['core_updates'], $env['plugin_updates'], $env['theme_updates'], $env['inactive_plugins'] ),
				'افزونه‌ها و قالب‌های قدیمی اصلی‌ترین منبع نفوذ هستند؛ افزونه‌های غیرفعال را هم در صورت عدم نیاز حذف کنید.',
				array( 'priority' => 'very_high' )
			),
		);
		foreach ( $env['checks'] as $chk ) {
			$env_checks[] = God_Seo_Growth_Report::check( $chk['status'], $chk['title'], $chk['detail'], '', array( 'priority' => 'high' ) );
		}
		$r->checks( 'ممیزی آسیب‌پذیری‌های محیط و به‌روزرسانی‌ها', $env_checks );

		$act_table = array();
		foreach ( (array) $act_rows as $ar ) {
			$tone        = in_array( $ar['severity'], array( 'critical', 'high' ), true ) ? 'bad' : ( 'medium' === $ar['severity'] ? 'warn' : 'neutral' );
			$act_table[] = array(
				'time'   => $ar['created_at'],
				'type'   => $ar['event_type'],
				'sev'    => God_Seo_Growth_Report::badge( $ar['severity'], $tone ),
				'user'   => $ar['username'] ?: '—',
				'ip'     => $ar['ip'] ?: '—',
				'reason' => $ar['reason'],
			);
		}
		$r->table(
			'ممیزی تغییرات کاربران، افزونه‌ها، قالب و تنظیمات حیاتی (Activity Audit)',
			array( 'time' => 'زمان (UTC)', 'type' => 'رویداد', 'sev' => 'شدت', 'user' => 'کاربر', 'ip' => 'IP', 'reason' => 'شرح رویداد' ),
			$act_table,
			'هنوز رویداد تغییرات مدیریتی ثبت نشده است.'
		);

		$r->form(
			'تنظیمات ممیزی فعالیت و هشدارهای ایمیلی فوری',
			'sec_save_settings',
			array(
				array( 'name' => 'activity_audit_enabled', 'label' => 'ثبت تغییرات حیاتی (ساخت/تغییر نقش کاربر، فعال‌سازی افزونه/قالب، تغییر ایمیل ادمین)', 'type' => 'checkbox', 'value' => $s['activity_audit_enabled'] ),
				array( 'name' => 'alerts_enabled', 'label' => 'ارسال ایمیل هشدار امنیتی هنگام تهدید بحرانی (ارتقا به مدیر، بدافزار، اسکن ۴۰۴)', 'type' => 'checkbox', 'value' => $s['alerts_enabled'] ),
				array( 'name' => 'alerts_email', 'label' => 'ایمیل دریافت‌کننده هشدارها (خالی = ایمیل مدیر سایت)', 'type' => 'text', 'dir' => 'ltr', 'placeholder' => get_option( 'admin_email' ), 'value' => $s['alerts_email'] ),
				array( 'name' => 'alerts_cooldown_mins', 'label' => 'حداقل فاصله زمانی بین ایمیل‌های مشابه (دقیقه — جلوگیری از ایمیل بمباران)', 'type' => 'number', 'value' => $s['alerts_cooldown_mins'] ),
			),
			'ذخیره تنظیمات هشدار و ممیزی'
		);

		return $r->to_array();
	}

	/**
	 * Human Persian label for a block rule source.
	 *
	 * @param string $source Rule source key.
	 * @return string
	 */
	public static function source_label( $source ) {
		$map = array(
			'bruteforce' => 'ضد بروت‌فورس (ورود ناموفق)',
			'waf'        => 'فایروال WAF (درخواست مشکوک)',
			'flood_404'  => 'اسکن ۴۰۴ (صفحات ناموجود)',
			'spam'       => 'اسپم دیدگاه',
			'seo_shield' => 'سپر سئو',
			'manual'     => 'دستی توسط مدیر',
		);
		$source = (string) $source;
		return isset( $map[ $source ] ) ? $map[ $source ] : ( '' !== $source ? $source : 'نامشخص' );
	}

	/**
	 * Convert a stored UTC datetime to the site's local time.
	 *
	 * @param string|null $utc UTC MySQL datetime.
	 * @return string
	 */
	public static function local_time( $utc ) {
		if ( empty( $utc ) || '0000-00-00 00:00:00' === $utc ) {
			return '—';
		}
		return get_date_from_gmt( (string) $utc, 'Y-m-d H:i' );
	}

	/**
	 * Remaining lifetime of a rule in plain Persian ("دائمی" when it never expires).
	 *
	 * @param string|null $expires_utc UTC expiry datetime.
	 * @return string
	 */
	public static function remaining_label( $expires_utc ) {
		if ( empty( $expires_utc ) ) {
			return 'دائمی';
		}
		$secs = strtotime( $expires_utc . ' UTC' ) - time();
		if ( $secs <= 0 ) {
			return 'منقضی شده';
		}
		$mins = (int) ceil( $secs / 60 );
		if ( $mins < 60 ) {
			return $mins . ' دقیقه';
		}
		$hours = intdiv( $mins, 60 );
		if ( $hours < 24 ) {
			$rem = $mins % 60;
			return $hours . ' ساعت' . ( $rem ? ' و ' . $rem . ' دقیقه' : '' );
		}
		$days = intdiv( $hours, 24 );
		$remh = $hours % 24;
		return $days . ' روز' . ( $remh ? ' و ' . $remh . ' ساعت' : '' );
	}

	/**
	 * Latest event + 24h event count per exact IP (matched by ip_hash so it works with IP masking on).
	 *
	 * @param array $ips IPs or CIDRs (ranges are skipped).
	 * @return array ip => {count_24h:int,last:array|null}
	 */
	public static function ip_event_summaries( $ips ) {
		global $wpdb;
		$by_hash = array();
		foreach ( (array) $ips as $ip ) {
			$ip = (string) $ip;
			if ( false === strpos( $ip, '/' ) && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$by_hash[ God_Seo_Security_Loader::ip_hash( $ip ) ] = $ip;
			}
		}
		if ( empty( $by_hash ) ) {
			return array();
		}
		$ev_t   = $wpdb->prefix . 'god_seo_security_events';
		$hashes = array_keys( $by_hash );
		$ph     = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$since  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$agg = $wpdb->get_results( $wpdb->prepare( "SELECT ip_hash, MAX(id) AS last_id, SUM(CASE WHEN created_at >= %s THEN 1 ELSE 0 END) AS c24 FROM {$ev_t} WHERE ip_hash IN ({$ph}) GROUP BY ip_hash", array_merge( array( $since ), $hashes ) ), ARRAY_A );
		$out = array();
		$ids = array();
		foreach ( (array) $agg as $a ) {
			$out[ $by_hash[ $a['ip_hash'] ] ] = array( 'count_24h' => (int) $a['c24'], 'last' => null );
			$ids[ (int) $a['last_id'] ]       = $by_hash[ $a['ip_hash'] ];
		}
		if ( ! empty( $ids ) ) {
			$idph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, event_type, username, method, uri, user_agent, reason, created_at FROM {$ev_t} WHERE id IN ({$idph})", array_keys( $ids ) ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$out[ $ids[ (int) $row['id'] ] ]['last'] = $row;
			}
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Label/value pairs describing exactly why a rule blocks (for the mobile detail sheet).
	 *
	 * @param array      $rl    Rule row.
	 * @param array|null $sum   Event summary from ip_event_summaries().
	 * @param string     $my_ip Current admin IP.
	 * @return array
	 */
	public static function rule_detail_pairs( $rl, $sum, $my_ip ) {
		$ip_c     = (string) $rl['ip_cidr'];
		$is_range = false !== strpos( $ip_c, '/' );
		$pairs    = array(
			array( 'IP / رنج', $ip_c ),
			array( 'نوع', $is_range ? self::range_label( $ip_c ) : 'تک IP دقیق' ),
			array( 'علت مسدودی', self::source_label( $rl['source'] ) ),
			array( 'شرح کامل', $rl['note'] ? (string) $rl['note'] : '—' ),
			array( 'زمان مسدودی', self::local_time( $rl['created_at'] ) ),
			array( 'پایان مسدودی', $rl['expires_at'] ? self::local_time( $rl['expires_at'] ) . ' (' . self::remaining_label( $rl['expires_at'] ) . ' دیگر)' : 'دائمی (تا رفع مسدودی دستی)' ),
			array( 'درخواست‌های ردشده', (string) (int) $rl['hits'] ),
		);
		if ( ! $is_range ) {
			$lock    = God_Seo_Security_Login::lockout_remaining( $ip_c );
			$pairs[] = array( 'قفل صفحه ورود', $lock > 0 ? 'فعال — ' . (int) ceil( $lock / 60 ) . ' دقیقه باقی‌مانده' : 'ندارد' );
		}
		if ( $sum ) {
			$pairs[] = array( 'رخدادهای ۲۴ ساعت اخیر', (string) (int) $sum['count_24h'] );
			if ( ! empty( $sum['last'] ) ) {
				$last    = $sum['last'];
				$pairs[] = array( 'آخرین رخداد', self::local_time( $last['created_at'] ) . ' — ' . $last['event_type'] );
				if ( '' !== (string) $last['username'] ) {
					$pairs[] = array( 'نام کاربری استفاده‌شده', (string) $last['username'] );
				}
				if ( '' !== trim( (string) $last['uri'] ) ) {
					$pairs[] = array( 'آخرین مسیر', trim( $last['method'] . ' ' . $last['uri'] ) );
				}
				if ( '' !== (string) $last['user_agent'] ) {
					$pairs[] = array( 'مرورگر / دستگاه', (string) $last['user_agent'] );
				}
				$pairs[] = array( 'جزئیات رخداد', (string) $last['reason'] );
			}
		}
		if ( '' !== $my_ip && God_Seo_Security_Firewall::ip_in_cidr( $my_ip, $ip_c ) ) {
			$pairs[] = array( 'هشدار', 'IP فعلی شما داخل این قانون است.' );
		}
		return $pairs;
	}

	/**
	 * Describe a CIDR range size.
	 *
	 * @param string $cidr CIDR.
	 * @return string
	 */
	public static function range_label( $cidr ) {
		$parts = explode( '/', (string) $cidr, 2 );
		$bits  = isset( $parts[1] ) ? (int) $parts[1] : 0;
		if ( filter_var( $parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return 'رنج IPv4 (' . number_format( pow( 2, 32 - $bits ) ) . ' آدرس)';
		}
		return 'رنج IPv6 /' . $bits;
	}

	/**
	 * Build the detail-sheet response for one IP (lookup form).
	 *
	 * @param string $ip IP to inspect.
	 * @return array
	 */
	public static function ip_lookup_response( $ip ) {
		$ip = trim( sanitize_text_field( (string) $ip ) );
		$st = God_Seo_Security_Data::ip_status( $ip );
		if ( ! $st['valid'] ) {
			return array( 'ok' => false, 'message' => 'یک آدرس IP دقیق وارد کنید (مثال: 203.0.113.25).' );
		}
		$sum   = self::ip_event_summaries( array( $ip ) );
		$sum   = isset( $sum[ $ip ] ) ? $sum[ $ip ] : null;
		$items = array(
			array( 'IP', $ip ),
			array( 'وضعیت', $st['whitelisted'] ? 'لیست سفید — هرگز بلاک نمی‌شود' : ( $st['blocked'] ? 'مسدود' : 'آزاد (مسدود نیست)' ) ),
		);
		foreach ( $st['block_rules'] as $br ) {
			$items[] = array( 'قانون مسدودی', $br['ip_cidr'] . ' — ' . self::source_label( $br['source'] ) . ' — ' . self::remaining_label( $br['expires_at'] ) );
			if ( $br['note'] ) {
				$items[] = array( 'علت', (string) $br['note'] );
			}
		}
		foreach ( $st['allow_rules'] as $ar ) {
			$items[] = array( 'قانون لیست سفید', $ar['ip_cidr'] . ( $ar['note'] ? ' — ' . $ar['note'] : '' ) );
		}
		$items[] = array( 'قفل صفحه ورود', $st['lockout_secs'] > 0 ? 'فعال — ' . (int) ceil( $st['lockout_secs'] / 60 ) . ' دقیقه باقی‌مانده' : 'ندارد' );
		$items[] = array( 'امتیاز مشکوک WAF', (string) $st['waf_score'] );
		$items[] = array( 'سابقه بن (Strike)', (string) $st['strikes'] );
		if ( $sum ) {
			$items[] = array( 'رخدادهای ۲۴ ساعت اخیر', (string) $sum['count_24h'] );
			if ( ! empty( $sum['last'] ) ) {
				$items[] = array( 'آخرین رخداد', self::local_time( $sum['last']['created_at'] ) . ' — ' . $sum['last']['reason'] );
			}
		}

		$actions = array();
		if ( $st['blocked'] || $st['strikes'] > 0 || $st['waf_score'] > 0 ) {
			$actions[] = array( 'label' => 'رفع مسدودی', 'action' => 'sec_ip_unblock', 'args' => array( 'ip' => $ip ), 'confirm' => 'این IP رفع مسدودی شود؟' );
		}
		if ( ! $st['whitelisted'] ) {
			$actions[] = array( 'label' => $st['blocked'] ? 'رفع مسدودی + لیست سفید' : 'افزودن به لیست سفید', 'action' => 'sec_ip_unblock_allow', 'args' => array( 'ip' => $ip ), 'confirm' => 'این IP به لیست سفید (IP مطمئن) اضافه شود؟', 'tone' => 'good' );
		} else {
			foreach ( $st['allow_rules'] as $ar ) {
				if ( $ar['ip_cidr'] === $ip ) {
					$actions[] = array( 'label' => 'حذف از لیست سفید', 'action' => 'sec_ip_rule_delete', 'args' => array( 'id' => (int) $ar['id'] ), 'confirm' => 'این IP از لیست سفید حذف شود؟' );
				}
			}
		}

		return array(
			'ok'      => true,
			'message' => $st['whitelisted'] ? 'این IP در لیست سفید است.' : ( $st['blocked'] ? 'این IP مسدود است.' : 'این IP مسدود نیست.' ),
			'sheet'   => array(
				'title'   => 'وضعیت IP: ' . $ip,
				'copy'    => $ip,
				'items'   => $items,
				'actions' => $actions,
			),
		);
	}

	/**
	 * Dispatch all `sec_*` Growth Hub REST actions cleanly (called by God_Seo_Growth_Rest).
	 *
	 * @param string $action Action key.
	 * @param array  $args   Request arguments.
	 * @return array|null Returns response array if handled, null otherwise.
	 */
	public static function handle_action( $action, $args ) {
		$s = function ( $k, $d = '' ) use ( $args ) {
			return isset( $args[ $k ] ) ? $args[ $k ] : $d;
		};

		switch ( $action ) {
			case 'sec_save_settings':
				God_Seo_Security_Data::save_settings( $args );
				return array( 'ok' => true, 'message' => 'تنظیمات GOD Security با موفقیت ذخیره و اعمال شد.' );

			case 'sec_toggle_lockdown':
				$cur  = God_Seo_Security_Data::settings();
				$next = empty( $cur['panic_lockdown'] ) ? 1 : 0;
				God_Seo_Security_Data::save_settings( array( 'panic_lockdown' => $next ) );
				God_Seo_Security_Data::log_event( 'panic_lockdown', $next ? 'high' : 'low', $next ? 'حالت قفل اضطراری فعال شد.' : 'حالت قفل اضطراری غیرفعال شد.' );
				return array( 'ok' => true, 'message' => $next ? 'حالت قفل اضطراری فعال شد (مدیران همچنان دسترسی کامل دارند).' : 'حالت قفل اضطراری غیرفعال و سایت به وضعیت عادی بازگشت.' );

			case 'sec_rotate_recovery':
				$raw = God_Seo_Security_Loader::rotate_recovery_token();
				$url = add_query_arg( 'god_sec_recovery', $raw, home_url( '/wp-login.php' ) );
				return array(
					'ok'      => true,
					'refresh' => true,
					'message' => 'لینک جدید بازیابی اضطراری ساخته شد (این توکن را در جای امن ذخیره کنید؛ دیگر نمایش داده نمی‌شود):',
					'output'  => "لینک بازیابی اضطراری (Anti-Lockout Recovery URL):\n" . $url . "\n\nکلید اضطراری جایگزین در wp-config.php:\ndefine( 'GOD_SECURITY_SAFE_MODE', true );",
				);

			case 'sec_uploads_protect':
				return God_Seo_Security_Integrity::apply_uploads_protection();

			case 'sec_uploads_restore':
				return God_Seo_Security_Integrity::restore_uploads_htaccess();

			case 'sec_file_baseline':
				return God_Seo_Security_Integrity::save_file_baseline();

			case 'sec_route_baseline':
				return God_Seo_Security_Integrity::save_route_baseline();

			case 'sec_quarantine_rest':
				return God_Seo_Security_Integrity::toggle_route_quarantine( 'rest', (string) $s( 'target' ) );

			case 'sec_quarantine_ajax':
				return God_Seo_Security_Integrity::toggle_route_quarantine( 'ajax', (string) $s( 'target' ) );

			case 'sec_seo_scan_refresh':
				$scan = God_Seo_Security_Seo::scan_seo_integrity( 150 );
				return array( 'ok' => true, 'message' => sprintf( 'اسکن %d صفحه کامل شد (%d یافته امنیتی سئو).', $scan['scanned_posts'], $scan['findings_count'] ) );

			case 'sec_ip_rule_add':
				return God_Seo_Security_Data::add_rule( (string) $s( 'rule_type', 'block' ), (string) $s( 'ip_cidr' ), (string) $s( 'note' ), 'manual', (int) $s( 'ttl_minutes', 0 ) );

			case 'sec_ip_rule_delete':
				return God_Seo_Security_Data::delete_rule( (int) $s( 'id' ) );

			case 'sec_ip_unblock':
			case 'sec_ip_unblock_allow':
				$target = (int) $s( 'id', 0 ) > 0 ? (int) $s( 'id' ) : (string) $s( 'ip' );
				if ( '' === $target ) {
					return array( 'ok' => false, 'message' => 'IP یا قانونی برای رفع مسدودی مشخص نشده است.' );
				}
				return God_Seo_Security_Data::unblock_ip( $target, 'sec_ip_unblock_allow' === $action );

			case 'sec_ip_lookup':
				return self::ip_lookup_response( (string) $s( 'ip' ) );

			case 'sec_allow_my_ip':
				$mine = God_Seo_Security_Loader::client_ip();
				if ( '' === $mine ) {
					return array( 'ok' => false, 'message' => 'IP فعلی شما قابل تشخیص نیست.' );
				}
				return God_Seo_Security_Data::unblock_ip( $mine, true, 'IP مدیر / دفتر (افزوده از پنل)' );

			case 'sec_ban_event_ip':
				$ip = trim( (string) $s( 'ip' ) );
				if ( '' === $ip || '—' === $ip ) {
					return array( 'ok' => false, 'message' => 'آی‌پی معتبری در این ردیف ثبت نشده است.' );
				}
				return God_Seo_Security_Data::add_rule( 'block', $ip, (string) $s( 'note', 'مسدودسازی از گزارش رخداد' ), 'manual', 0 );

			case 'sec_allow_event_ip':
				$ip = trim( (string) $s( 'ip' ) );
				if ( '' === $ip || '—' === $ip ) {
					return array( 'ok' => false, 'message' => 'آی‌پی معتبری در این ردیف ثبت نشده است.' );
				}
				// Whitelisting from an event row also lifts any active ban, lockout and strike history.
				return God_Seo_Security_Data::unblock_ip( $ip, true, 'افزوده به لیست سفید توسط مدیر' );

			case 'sec_headers_preset_safe':
				God_Seo_Security_Data::save_settings(
					array(
						'headers_enabled'        => 1,
						'header_nosniff'         => 1,
						'header_xfo'             => 'SAMEORIGIN',
						'header_referrer'        => 'strict-origin-when-cross-origin',
						'header_coop'            => 'same-origin-allow-popups',
						'header_corp'            => 'same-site',
						'header_csp_mode'        => 'off',
						'disallow_file_edit'     => 1,
						'disable_user_enumeration' => 1,
						'hide_wp_version'        => 1,
					)
				);
				return array( 'ok' => true, 'message' => 'پروفایل استاندارد ایمن هدرها اعمال شد.' );

			case 'sec_headers_preset_strict':
				God_Seo_Security_Data::save_settings(
					array(
						'headers_enabled'        => 1,
						'header_nosniff'         => 1,
						'header_xfo'             => 'SAMEORIGIN',
						'header_referrer'        => 'same-origin',
						'header_coop'            => 'same-origin-allow-popups',
						'header_corp'            => 'same-origin',
						'header_hsts'            => 1,
						'header_csp_mode'        => 'report_only',
						'disallow_file_edit'     => 1,
						'disable_user_enumeration' => 1,
						'hide_wp_version'        => 1,
					)
				);
				return array( 'ok' => true, 'message' => 'پروفایل سخت‌گیرانه + CSP آزمایشی Report-Only فعال شد.' );

			case 'sec_kill_other_sessions':
				return God_Seo_Security_Login::destroy_user_sessions( 0 );

			case 'sec_kill_user_sessions':
				return God_Seo_Security_Login::destroy_user_sessions( (int) $s( 'user_id' ) );

			case 'sec_staff_create':
				$res = God_Seo_Security_Login::create_staff_link( $args );
				if ( ! $res['ok'] ) {
					return $res;
				}
				return array(
					'ok'      => true,
					'refresh' => true,
					'url'     => $res['url'],
					'message' => $res['message'],
					'output'  => "آدرس اختصاصی پنل کارکنان:\n" . $res['url'] . "\n\nتوجه: برای لینک‌های توکن‌دار، این کلید امنیتی تنها همین یک‌بار قابل مشاهده است.",
				);

			case 'sec_staff_toggle':
				return God_Seo_Security_Login::mutate_staff_link( (int) $s( 'id' ), 'toggle' );

			case 'sec_staff_revoke':
				return God_Seo_Security_Login::mutate_staff_link( (int) $s( 'id' ), 'revoke' );

			case 'sec_totp_setup':
				$prep = God_Seo_Security_Totp::begin_setup( get_current_user_id() );
				if ( empty( $prep['ok'] ) ) {
					return $prep;
				}
				return array(
					'ok'      => true,
					'refresh' => true,
					'secret'  => $prep['secret'],
					'uri'     => $prep['uri'],
					'message' => 'کلید اختصاصی 2FA ساخته شد؛ آن را در برنامه Authenticator وارد و کد ۶ رقمی را تایید کنید:',
					'output'  => "کلید مخفی (Secret Key):\n" . $prep['secret'] . "\n\nآدرس otpauth برای QR Code:\n" . $prep['uri'],
				);

			case 'sec_totp_enable':
				$uid     = get_current_user_id();
				$pending = (string) get_transient( 'god_sec_totp_pending_' . $uid );
				$res     = God_Seo_Security_Totp::enable_for_user( $uid, $pending, (string) $s( 'code' ) );
				if ( empty( $res['ok'] ) ) {
					return $res;
				}
				return array(
					'ok'      => true,
					'refresh' => true,
					'message' => $res['message'],
					'output'  => "کدهای پشتیبان یک‌بارمصرف (این لیست دیگر نمایش داده نمی‌شود):\n" . implode( "\n", $res['backup_codes'] ),
				);

			case 'sec_totp_disable':
				$dis            = God_Seo_Security_Totp::disable_for_user( get_current_user_id() );
				$dis['refresh'] = true;
				return $dis;

			case 'sec_malware_scan':
				$scan = God_Seo_Security_Monitor::scan_malware( 400 );
				$cnt  = count( $scan['findings'] );
				return array(
					'ok'      => true,
					'refresh' => true,
					'message' => $cnt > 0 ? sprintf( 'هشدار: %d فایل مشکوک در میان %d فایل بررسی‌شده یافت شد!', $cnt, $scan['scanned'] ) : sprintf( 'اسکن %d فایل با موفقیت کامل شد؛ هیچ بدافزاری یافت نشد.', $scan['scanned'] ),
				);

			case 'sec_export_events_csv':
				return array(
					'ok'       => true,
					'message'  => 'فایل CSV گزارش رخدادهای امنیتی آماده دانلود شد.',
					'download' => array(
						'filename' => 'god-security-events-' . gmdate( 'Ymd-His' ) . '.csv',
						'content'  => God_Seo_Security_Monitor::export_events_csv( 1000 ),
					),
				);

			case 'sec_send_test_alert':
				$mail = God_Seo_Security_Monitor::maybe_send_alert( 'manual_test', 'low', 'این یک ایمیل آزمایشی برای بررسی صحت تنظیمات هشدار امنیتی GOD Security است.', array(), true );
				return array(
					'ok'      => ! empty( $mail['sent'] ),
					'message' => ! empty( $mail['sent'] ) ? 'ایمیل آزمایشی هشدار امنیتی با موفقیت ارسال شد.' : 'ارسال ایمیل ناموفق بود (' . $mail['reason'] . ') — تنظیمات SMTP سرور را بررسی کنید.',
				);

			case 'sec_apply_root_htaccess':
				return God_Seo_Security_Hardening_Pro::apply_root_htaccess();

			case 'sec_restore_root_htaccess':
				return God_Seo_Security_Hardening_Pro::restore_root_htaccess();

			case 'sec_delete_wp_readme':
				$del = God_Seo_Security_Hardening_Pro::delete_wp_meta_files();
				return array(
					'ok'      => empty( $del['failed'] ),
					'refresh' => true,
					'message' => ! empty( $del['deleted'] ) ? 'فایل‌های افشاگر حذف شدند: ' . implode( ', ', $del['deleted'] ) : 'فایل افشاگری (readme.html/license.txt/wp-config-sample.php) در مسیر اصلی وجود نداشت.',
				);

			case 'sec_export_db_sql':
				$sql = God_Seo_Security_Hardening_Pro::export_database_sql();
				return array(
					'ok'       => true,
					'message'  => 'بکاپ کامل SQL دیتابیس با موفقیت تولید شد.',
					'download' => array(
						'filename' => 'god-sec-db-backup-' . gmdate( 'Ymd-His' ) . '.sql',
						'mime'     => 'application/sql; charset=utf-8',
						'content'  => $sql,
					),
				);

			case 'sec_view_error_log':
				$log = God_Seo_Security_Hardening_Pro::read_error_log( 80 );
				return array(
					'ok'      => true,
					'message' => $log['exists'] ? 'آخرین خطوط فایل لاگ خوانده شد.' : 'فایل لاگ خطایی روی سرور یافت نشد.',
					'output'  => $log['exists'] ? ( $log['path'] . "\n" . str_repeat( '-', 40 ) . "\n" . implode( "\n", $log['lines'] ) ) : 'فایل debug.log / error_log وجود ندارد.',
				);

			case 'sec_change_db_prefix':
				return God_Seo_Security_Hardening_Pro::rename_db_prefix( $s( 'new_prefix', '' ) );
		}

		return null;
	}
}
