<?php
/**
 * AI gateway: AI is an optional layer on top of rule-based tools.
 *
 * Every Growth Hub feature works without AI. When AI is enabled, this gateway
 * keeps usage low:
 *  - one short, task-specific instruction ("return only what was asked"),
 *  - input trimmed to a per-task budget and whitespace collapsed,
 *  - output capped with max_tokens per task,
 *  - identical requests answered from cache (14 days),
 *  - economy mode uses the cheaper default model, full mode the analysis model,
 *  - a daily request cap and a monthly usage ledger.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Ai {

	/**
	 * Task budgets: max input chars, max output tokens, label.
	 *
	 * @return array
	 */
	public static function tasks() {
		return array(
			'ctr_titles'    => array( 1000, 260, 'پیشنهاد عنوان و متا (CTR)' ),
			'keywords'      => array( 600, 900, 'ایده کلمات کلیدی' ),
			'page_plan'     => array( 2400, 650, 'برنامه اقدام سئو تک‌صفحه' ),
			'content_brief' => array( 1800, 900, 'بریف محتوا' ),
			'topical_map'   => array( 1800, 1400, 'نقشه موضوعی محتوا' ),
			'outreach'      => array( 500, 650, 'استراتژی لینک‌سازی' ),
			'term_content'  => array( 900, 700, 'متن دسته/برند' ),
		);
	}

	/**
	 * Effective mode: off | economy | full.
	 *
	 * @return string
	 */
	public static function mode() {
		$ai = god_seo()->ai->get_settings();
		if ( empty( $ai['api_key'] ) ) {
			return 'off';
		}
		$s = God_Seo_Growth_Data::settings();
		return in_array( $s['ai_mode'], array( 'off', 'economy', 'full' ), true ) ? $s['ai_mode'] : 'economy';
	}

	/**
	 * Is AI usable right now?
	 *
	 * @return bool
	 */
	public static function enabled() {
		return 'off' !== self::mode();
	}

	/**
	 * Usage ledger.
	 *
	 * @return array
	 */
	private static function ledger() {
		$l = get_option( 'god_seo_ai_usage', array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Record usage.
	 *
	 * @param string $kind req|hit|blocked.
	 * @param array  $usage Provider usage.
	 */
	private static function record( $kind, $usage = array() ) {
		$l     = self::ledger();
		$month = current_time( 'Y-m' );
		$day   = current_time( 'Y-m-d' );
		if ( ! isset( $l['m'][ $month ] ) ) {
			$l['m'][ $month ] = array(
				'req'     => 0,
				'hit'     => 0,
				'blocked' => 0,
				'in'      => 0,
				'out'     => 0,
			);
		}
		$l['m'][ $month ][ $kind ]++;
		if ( 'req' === $kind ) {
			$l['m'][ $month ]['in']  += isset( $usage['prompt_tokens'] ) ? (int) $usage['prompt_tokens'] : 0;
			$l['m'][ $month ]['out'] += isset( $usage['completion_tokens'] ) ? (int) $usage['completion_tokens'] : 0;
		}
		$l['m'] = array_slice( $l['m'], -12, 12, true );
		update_option( 'god_seo_ai_usage', $l, false );
	}

	/**
	 * True while ask() is running (it records its own usage).
	 *
	 * @var bool
	 */
	private static $gateway = false;

	/**
	 * Is the Growth gateway currently making the call?
	 *
	 * @return bool
	 */
	public static function in_gateway() {
		return self::$gateway;
	}

	/**
	 * Record one metered request made outside ask() (classic Content AI, AI Visibility).
	 *
	 * @param array $usage Provider usage.
	 */
	public static function record_request( $usage = array() ) {
		self::record( 'req', $usage );
	}

	/**
	 * Configured daily cap (0 = unlimited).
	 *
	 * @return int
	 */
	private static function cap() {
		$s = God_Seo_Growth_Data::settings();
		return max( 0, (int) $s['ai_daily_cap'] );
	}

	/**
	 * Per-day counter option name.
	 *
	 * @return string
	 */
	private static function day_key() {
		return 'god_seo_ai_day_' . current_time( 'Ymd' );
	}

	/**
	 * Has the configured daily request cap been reached? (advisory; reserve() is the atomic gate)
	 *
	 * @return bool
	 */
	public static function daily_cap_reached() {
		$cap = self::cap();
		return $cap > 0 && self::today_count() >= $cap;
	}

	/**
	 * Requests made (reserved) today. Read straight from the DB to avoid stale caches.
	 *
	 * @return int
	 */
	public static function today_count() {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::day_key() ) );
		return null === $v ? 0 : max( 0, (int) $v );
	}

	/**
	 * Atomically reserve one request slot for today before calling the provider.
	 * A single conditional UPDATE guarantees concurrent requests cannot overshoot the cap.
	 *
	 * @return bool True when a slot was reserved.
	 */
	public static function reserve() {
		global $wpdb;
		$key = self::day_key();
		// Create today's counter without ever overwriting it. add_option() uses
		// INSERT ... ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), so a
		// second request racing past the "missing" check would reset a counter another
		// request had already incremented. INSERT IGNORE is a no-op when it exists.
		$created = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')", $key ) );
		if ( 1 === $created ) {
			wp_cache_delete( 'notoptions', 'options' );
			// First request of the day: drop older per-day counters.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( 'god_seo_ai_day_' ) . '%', $key ) );
		}
		$cap = self::cap();
		if ( $cap > 0 ) {
			$n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $key, $cap ) );
		} else {
			$n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s", $key ) );
		}
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === (int) $n;
	}

	/**
	 * Give back a reservation for a call that never reached the provider.
	 */
	public static function release() {
		global $wpdb;
		$key = self::day_key();
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) - 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) > 0", $key ) );
		wp_cache_delete( $key, 'options' );
	}

	/**
	 * Response cache key: includes provider endpoint and model so switching provider never reuses answers.
	 *
	 * @param string $task     Task key.
	 * @param string $model    Model.
	 * @param string $prompt   Prompt.
	 * @param string $base_url Provider base URL.
	 * @return string
	 */
	public static function cache_key( $task, $model, $prompt, $base_url ) {
		return 'god_seo_ai_c_' . md5( strtolower( rtrim( (string) $base_url, '/' ) ) . '|' . $task . '|' . $model . '|' . $prompt );
	}

	/**
	 * Run a focused AI task.
	 *
	 * @param string $task   Task key (see tasks()).
	 * @param string $prompt Task prompt (data + instruction).
	 * @param bool   $json   Expect JSON.
	 * @return array{success:bool,content:string,data:mixed,error:string,cached:bool}
	 */
	public static function ask( $task, $prompt, $json = false ) {
		$fail = function ( $msg ) {
			return array(
				'success' => false,
				'content' => '',
				'data'    => null,
				'error'   => $msg,
				'cached'  => false,
			);
		};
		if ( ! self::enabled() ) {
			return $fail( 'هوش مصنوعی خاموش است یا کلید AvalAI تنظیم نشده؛ نسخه بدون AI همین ابزار در دسترس است.' );
		}
		$tasks = self::tasks();
		$t     = isset( $tasks[ $task ] ) ? $tasks[ $task ] : array( 1200, 500, $task );
		$mode  = self::mode();

		// Trim input: collapse whitespace and cut to the task budget.
		$prompt = trim( preg_replace( '/[ \t]+/u', ' ', preg_replace( "/\n{3,}/", "\n\n", (string) $prompt ) ) );
		if ( mb_strlen( $prompt ) > $t[0] ) {
			$prompt = mb_substr( $prompt, 0, $t[0] ) . '…';
		}

		$settings = god_seo()->ai->get_settings();
		$model    = 'full' === $mode && ! empty( $settings['analysis_model'] ) ? $settings['analysis_model'] : $settings['default_model'];
		$key      = self::cache_key( $task, $model, $prompt, isset( $settings['base_url'] ) ? $settings['base_url'] : '' );
		$hit      = get_transient( $key );
		if ( is_array( $hit ) ) {
			self::record( 'hit' );
			$hit['cached'] = true;
			return $hit;
		}

		$cap = self::cap();
		if ( ! self::reserve() ) {
			self::record( 'blocked' );
			return $fail( 'سقف روزانه درخواست AI (' . $cap . ') پر شده است؛ از نسخه بدون AI استفاده کنید یا سقف را در «هوش مصنوعی و مصرف» تغییر دهید.' );
		}

		$system = 'متخصص ارشد سئو و GEO برای بازار ایران. فقط خروجی خواسته‌شده را بده: بدون مقدمه، بدون تکرار سوال، بدون توضیح اضافه یا جمع‌بندی. فارسی، دقیق، فشرده و عملی. اطلاعات نامطمئن نساز.';
		$max    = 'full' === $mode ? (int) round( $t[1] * 1.6 ) : $t[1];
		self::$gateway = true;
		try {
			$res = god_seo()->ai->chat( $prompt, $system, $model, $json, $max );
		} finally {
			self::$gateway = false;
		}
		if ( empty( $res['success'] ) ) {
			if ( ! empty( $res['pre_provider'] ) ) {
				self::release();
			}
			return $fail( ! empty( $res['error'] ) ? $res['error'] : 'خطای ناشناخته AI' );
		}
		self::record( 'req', isset( $res['usage'] ) ? $res['usage'] : array() );
		$out = array(
			'success' => true,
			'content' => $res['content'],
			'data'    => $res['data'],
			'error'   => '',
			'cached'  => false,
		);
		set_transient( $key, $out, 14 * DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * AI usage & settings screen.
	 *
	 * @return array
	 */
	public static function report() {
		$r     = new God_Seo_Growth_Report( 'هوش مصنوعی: لایه اختیاری و کنترل مصرف', 'همه ابزارهای هاب بدون هوش مصنوعی کار می‌کنند (قانون‌محور و داده‌محور). AI فقط وقتی روشن باشد یک لایه عمیق‌تر اضافه می‌کند؛ با پرامپت کوتاه و متمرکز، کش پاسخ، سقف خروجی و سقف روزانه.' );
		$l     = self::ledger();
		$month = current_time( 'Y-m' );
		$m     = isset( $l['m'][ $month ] ) ? $l['m'][ $month ] : array(
			'req'     => 0,
			'hit'     => 0,
			'blocked' => 0,
			'in'      => 0,
			'out'     => 0,
		);
		$s     = God_Seo_Growth_Data::settings();
		$names = array(
			'off'     => 'خاموش (فقط ابزارهای قانون‌محور)',
			'economy' => 'اقتصادی (مدل ارزان + خروجی کوتاه)',
			'full'    => 'کامل (مدل تحلیلی + خروجی بلندتر)',
		);
		$mode  = self::mode();
		$r->kpi( 'حالت فعلی', $names[ $mode ], 'off' === $mode ? 'neutral' : 'brand' );
		$r->kpi( 'درخواست AI این ماه', $m['req'] );
		$r->kpi( 'پاسخ از کش (بدون هزینه)', $m['hit'], 'good', ( $m['req'] + $m['hit'] ) ? round( $m['hit'] / ( $m['req'] + $m['hit'] ) * 100 ) . '% صرفه‌جویی' : '' );
		$r->kpi( 'توکن ورودی / خروجی', number_format( $m['in'] ) . ' / ' . number_format( $m['out'] ) );
		$r->kpi( 'امروز', self::today_count() . ( $s['ai_daily_cap'] ? ' از ' . $s['ai_daily_cap'] : '' ) );
		$r->kpi( 'مسدود به‌دلیل سقف', $m['blocked'], $m['blocked'] ? 'warn' : 'good' );
		$r->form(
			'تنظیمات هوش مصنوعی',
			'settings_save',
			array(
				array(
					'name'    => 'ai_mode',
					'label'   => 'حالت',
					'type'    => 'select',
					'value'   => '' === $s['ai_mode'] ? 'economy' : $s['ai_mode'],
					'options' => $names,
				),
				array(
					'name'  => 'ai_daily_cap',
					'label' => 'سقف درخواست روزانه (۰ = نامحدود)',
					'type'  => 'number',
					'value' => $s['ai_daily_cap'],
				),
			),
			'ذخیره',
			empty( god_seo()->ai->get_settings()['api_key'] ) ? 'کلید AvalAI تنظیم نشده؛ تا آن زمان همه ابزارها در حالت بدون AI اجرا می‌شوند.' : ''
		);
		$rows  = array(
			array( 'پیشنهاد عنوان و متا برای CTR', 'الگوهای کلیک‌خور (کوئری در ابتدا، سال، مزیت، CTA)', 'عنوان خلاقانه بر اساس محتوای صفحه' ),
			array( 'بارش فکری کلمات کلیدی', '۲۰ الگوی نیت جستجوی فارسی + نگاشت به صفحات', 'کلمات واقعی بازار + خوشه‌بندی' ),
			array( 'سئو تک‌صفحه', 'برنامه اقدام اولویت‌دار از نتایج تست‌ها', 'تیترهای پیشنهادی و شکاف محتوایی' ),
			array( 'بریف محتوا (محصول/دسته/مقاله)', 'ساختار استاندارد + سوالات متداول + لینک داخلی از داده سایت', 'پیش‌نویس متن' ),
			array( 'استراتژی محتوا', 'نقشه موضوعی از دسته‌ها × الگوهای نیت + تقویم ۱۲ هفته', 'خوشه‌بندی عمیق‌تر' ),
			array( 'لینک‌سازی', 'قالب‌های آماده پیام و چک‌لیست', 'ایده‌های اختصاصی موضوع' ),
			array( 'سئو دسته و برند', 'قالب متن معرفی و FAQ از داده‌های دسته', 'پیش‌نویس متن' ),
		);
		$table = array();
		foreach ( $rows as $row ) {
			$table[] = array(
				'tool'  => $row[0],
				'rules' => $row[1],
				'ai'    => $row[2],
			);
		}
		$r->table(
			'هر ابزار بدون AI چه می‌کند و AI چه اضافه می‌کند',
			array(
				'tool'  => 'ابزار',
				'rules' => 'بدون AI (همیشه فعال)',
				'ai'    => 'لایه AI (اختیاری)',
			),
			$table
		);
		$r->note(
			'چطور مصرف AI کم نگه داشته می‌شود',
			array(
				'هر درخواست فقط یک کار مشخص دارد و دستور «فقط خروجی خواسته‌شده، بدون مقدمه و توضیح اضافه» دارد.',
				'ورودی به سقف کاراکتر هر کار بریده می‌شود؛ فقط داده لازم (نه کل صفحه) ارسال می‌شود.',
				'خروجی با max_tokens محدود می‌شود؛ حالت اقتصادی از مدل ارزان‌تر استفاده می‌کند.',
				'درخواست تکراری تا ۱۴ روز از کش پاسخ داده می‌شود و هزینه‌ای ندارد.',
				'هیچ فرایند خودکار/زمان‌بندی‌شده‌ای AI مصرف نمی‌کند؛ فقط با کلیک شما اجرا می‌شود.',
			),
			'good'
		);
		return $r->to_array();
	}
}
