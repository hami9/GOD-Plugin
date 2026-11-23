<?php
/**
 * GOD Statistics — dashboards, goals, per-post views, WP dashboard widget,
 * weekly e-mail report and CSV export. Data is collected by God_Seo_Growth_Tracker.
 *
 * Compared with Burst Statistics (free) it adds: search/AI channel classification,
 * real-user Core Web Vitals, WooCommerce funnel + organic revenue attribution,
 * messenger events (WhatsApp/Telegram/Eitaa/Bale), Search Console merge,
 * page-cache-proof collection without a WordPress boot, and Jalali/Persian UI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Statistics {

	/* ==================================================================
	 * Goals
	 * ================================================================== */

	/**
	 * User-defined goals.
	 *
	 * @return array
	 */
	public static function goals() {
		$g = get_option( 'god_seo_stats_goals', array() );
		return is_array( $g ) ? $g : array();
	}

	/**
	 * Built-in goals recorded server-side.
	 *
	 * @return array id => title
	 */
	public static function builtin_goals() {
		return array(
			'wc_add_to_cart' => 'افزودن به سبد خرید (ووکامرس)',
			'wc_checkout'    => 'ورود به صفحه پرداخت (ووکامرس)',
		);
	}

	/**
	 * Add a goal.
	 *
	 * @param array $a title, type, target.
	 * @return array{ok:bool,message:string}
	 */
	public static function add_goal( $a ) {
		$type   = isset( $a['type'] ) && in_array( $a['type'], array( 'click', 'visit', 'form' ), true ) ? $a['type'] : 'click';
		$target = sanitize_text_field( isset( $a['target'] ) ? $a['target'] : '' );
		$title  = sanitize_text_field( isset( $a['title'] ) ? $a['title'] : '' );
		if ( '' === $title || ( '' === $target && 'form' !== $type ) ) {
			return array(
				'ok'      => false,
				'message' => 'عنوان و هدف (سلکتور CSS یا مسیر صفحه) را وارد کنید.',
			);
		}
		if ( 'visit' === $type && '/' !== $target[0] ) {
			$target = God_Seo_Growth_Data::url_path( $target );
		}
		$goals   = self::goals();
		if ( count( $goals ) >= 30 ) {
			return array(
				'ok'      => false,
				'message' => 'حداکثر ۳۰ هدف قابل ثبت است. ابتدا یکی از اهداف قبلی را حذف کنید.',
			);
		}
		$id      = 'g' . substr( md5( $title . $target . microtime() ), 0, 6 );
		$goals[] = array(
			'id'     => $id,
			'title'  => $title,
			'type'   => $type,
			'target' => $target,
		);
		update_option( 'god_seo_stats_goals', $goals, true );
		self::purge();
		return array(
			'ok'      => true,
			'message' => 'هدف ثبت شد. شناسه آن «' . $id . '» است (برای دکمه‌ها: data-god-goal="' . $id . '").',
		);
	}

	/**
	 * Delete a goal.
	 *
	 * @param string $id Goal ID.
	 * @return array{ok:bool,message:string}
	 */
	public static function delete_goal( $id ) {
		$goals = array_values(
			array_filter(
				self::goals(),
				function ( $g ) use ( $id ) {
					return $g['id'] !== $id;
				}
			)
		);
		update_option( 'god_seo_stats_goals', $goals, true );
		self::purge();
		return array(
			'ok'      => true,
			'message' => 'هدف حذف شد.',
		);
	}

	/**
	 * Purge page cache (the goal list is printed into cached HTML).
	 */
	private static function purge() {
		if ( function_exists( 'god_seo' ) && god_seo()->modules && god_seo()->modules->get_module( 'wp-rocket' ) ) {
			god_seo()->modules->get_module( 'wp-rocket' )->purge_all_cache();
		}
		God_Seo_Growth_Data::flush_cache();
	}

	/* ==================================================================
	 * Queries
	 * ================================================================== */

	/**
	 * Date window for a range.
	 *
	 * @param int $days   Days.
	 * @param int $offset Windows back (0 = current, 1 = previous).
	 * @return array [from, to]
	 */
	public static function window( $days, $offset = 0 ) {
		$end   = strtotime( current_time( 'Y-m-d' ) ) - $offset * $days * DAY_IN_SECONDS;
		$start = $end - ( $days - 1 ) * DAY_IN_SECONDS;
		return array( gmdate( 'Y-m-d', $start ), gmdate( 'Y-m-d', $end ) );
	}

	/**
	 * Site totals for a window.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @return array
	 */
	public static function totals( $from, $to ) {
		global $wpdb;
		$t = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(views) views, SUM(entries) entries, SUM(bounces) bounces, SUM(exits) exits, SUM(time_ms) time_ms,
					SUM(CASE WHEN channel = 'organic' THEN entries ELSE 0 END) organic,
					SUM(CASE WHEN channel = 'ai' THEN entries ELSE 0 END) ai
				 FROM {$wpdb->prefix}god_seo_traffic WHERE day BETWEEN %s AND %s",
				$from,
				$to
			),
			ARRAY_A
		);
		$d = $wpdb->get_results( $wpdb->prepare( "SELECT val, SUM(hits) n FROM {$wpdb->prefix}god_seo_stats_dims WHERE dim = 'site' AND day BETWEEN %s AND %s GROUP BY val", $from, $to ), OBJECT_K );
		$g = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(hits) FROM {$wpdb->prefix}god_seo_stats_goals WHERE day BETWEEN %s AND %s", $from, $to ) );
		$o = wp_parse_args(
			array_map( 'intval', (array) $t ),
			array(
				'views'   => 0,
				'entries' => 0,
				'bounces' => 0,
				'exits'   => 0,
				'time_ms' => 0,
				'organic' => 0,
				'ai'      => 0,
			)
		);
		$o['visitors'] = isset( $d['visitors'] ) ? (int) $d['visitors']->n : 0;
		$o['sessions'] = isset( $d['sessions'] ) ? (int) $d['sessions']->n : 0;
		$o['goals']    = $g;
		return $o;
	}

	/**
	 * Dimension breakdown.
	 *
	 * @param string $dim   Dimension.
	 * @param string $from  From.
	 * @param string $to    To.
	 * @param int    $limit Limit.
	 * @return array val => hits
	 */
	public static function dim( $dim, $from, $to, $limit = 10 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT val, SUM(hits) n FROM {$wpdb->prefix}god_seo_stats_dims WHERE dim = %s AND day BETWEEN %s AND %s GROUP BY val ORDER BY n DESC LIMIT %d", $dim, $from, $to, $limit ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['val'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Top pages with engagement metrics.
	 *
	 * @param string $from  From.
	 * @param string $to    To.
	 * @param int    $limit Limit.
	 * @return array
	 */
	public static function top_pages( $from, $to, $limit = 30 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT path, MAX(post_id) post_id, SUM(views) views, SUM(visitors) visitors, SUM(entries) entries, SUM(sessions) sessions,
					SUM(bounces) bounces, SUM(exits) exits, SUM(time_ms) time_ms
				 FROM {$wpdb->prefix}god_seo_traffic WHERE day BETWEEN %s AND %s GROUP BY path ORDER BY views DESC LIMIT %d",
				$from,
				$to,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Format milliseconds as m:ss.
	 *
	 * @param int $ms Milliseconds.
	 * @return string
	 */
	public static function dur( $ms ) {
		$s = (int) round( $ms / 1000 );
		return floor( $s / 60 ) . ':' . str_pad( (string) ( $s % 60 ), 2, '0', STR_PAD_LEFT );
	}

	/**
	 * Percent change badge text.
	 *
	 * @param float $cur  Current.
	 * @param float $prev Previous.
	 * @param bool  $lower_is_better Invert tone.
	 * @return array [hint, tone]
	 */
	private static function delta( $cur, $prev, $lower_is_better = false ) {
		if ( $prev <= 0 ) {
			return array( 'دوره قبل: بدون داده', 'neutral' );
		}
		$pct  = round( ( $cur - $prev ) / $prev * 100 );
		$good = $lower_is_better ? $pct <= 0 : $pct >= 0;
		return array( ( $pct >= 0 ? '+' : '' ) . $pct . '% نسبت به دوره قبل', $good ? 'good' : 'bad' );
	}

	/* ==================================================================
	 * Report
	 * ================================================================== */

	/**
	 * GOD Statistics dashboard.
	 *
	 * @return array
	 */
	public static function report() {
		global $wpdb;
		$days = in_array( (int) God_Seo_Growth_Data::$range, array( 1, 7, 30, 90 ), true ) ? (int) God_Seo_Growth_Data::$range : 30;
		$r    = new God_Seo_Growth_Report( 'GOD Statistics — آمار بازدید و رفتار کاربران', 'آمار سبک و حریم‌خصوصی‌محور بدون سرویس خارجی: بازدید، بازدیدکننده یکتا، جلسه، نرخ پرش، زمان تعامل، منبع ورود (ارگانیک/هوش مصنوعی/شبکه اجتماعی)، دستگاه، رویدادها، اهداف و قیف خرید.' );
		$data = $r->to_array();
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_stats_dims' ) ) {
			$r->note( 'در حال آماده‌سازی', 'جداول آمار ساخته می‌شوند؛ صفحه را دوباره بارگذاری کنید.', 'info' );
			return $r->to_array();
		}
		list( $from, $to )   = self::window( $days );
		list( $pfrom, $pto ) = self::window( $days, 1 );
		$cur                 = self::totals( $from, $to );
		$prev                = self::totals( $pfrom, $pto );
		$rt                  = God_Seo_Growth_Tracker::realtime();

		$kpi = function ( $label, $value, $c, $p, $lower = false, $fmt = null ) use ( $r ) {
			list( $hint, $tone ) = self::delta( $c, $p, $lower );
			$r->kpi( $label, null === $fmt ? $value : $fmt, $tone, $hint );
		};
		$r->kpi( 'بازدیدکننده آنلاین (۵ دقیقه اخیر)', $rt['visitors'], 'brand', 'زنده' );
		$kpi( 'بازدید صفحات', $cur['views'], $cur['views'], $prev['views'] );
		$kpi( 'بازدیدکننده یکتا', $cur['visitors'], $cur['visitors'], $prev['visitors'] );
		$kpi( 'جلسات (Sessions)', $cur['sessions'], $cur['sessions'], $prev['sessions'] );
		$br  = $cur['sessions'] ? $cur['bounces'] / $cur['sessions'] * 100 : 0;
		$pbr = $prev['sessions'] ? $prev['bounces'] / $prev['sessions'] * 100 : 0;
		$kpi( 'نرخ پرش', 0, $br, $pbr, true, round( $br, 1 ) . '%' );
		$avg  = $cur['views'] ? $cur['time_ms'] / $cur['views'] : 0;
		$pavg = $prev['views'] ? $prev['time_ms'] / $prev['views'] : 0;
		$kpi( 'میانگین زمان تعامل در صفحه', 0, $avg, $pavg, false, self::dur( $avg ) );
		$pps  = $cur['sessions'] ? round( $cur['views'] / $cur['sessions'], 2 ) : 0;
		$r->kpi( 'صفحه در هر جلسه', $pps );
		$org  = $cur['sessions'] ? round( $cur['organic'] / $cur['sessions'] * 100, 1 ) : 0;
		$kpi( 'ورودی ارگانیک', $cur['organic'], $cur['organic'], $prev['organic'] );
		$kpi( 'ورودی از جستجوی AI', $cur['ai'], $cur['ai'], $prev['ai'] );
		$kpi( 'تکمیل اهداف', $cur['goals'], $cur['goals'], $prev['goals'] );
		$r->kpi( 'سهم جستجوی ارگانیک از جلسات', $org . '%', 'neutral' );
		$goal_rate = $cur['sessions'] ? round( $cur['goals'] / $cur['sessions'] * 100, 1 ) : 0;
		$r->kpi( 'نرخ تکمیل هدف از جلسات', $goal_rate . '%', $goal_rate > 0 ? 'good' : 'neutral' );

		// Daily trend.
		$daily = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(views) v FROM {$wpdb->prefix}god_seo_traffic WHERE day BETWEEN %s AND %s GROUP BY day ORDER BY day", $from, $to ), OBJECT_K );
		$vis   = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(hits) n FROM {$wpdb->prefix}god_seo_stats_dims WHERE dim = 'site' AND val = 'visitors' AND day BETWEEN %s AND %s GROUP BY day", $from, $to ), OBJECT_K );
		$bars  = array();
		$vbars = array();
		for ( $t = strtotime( $from . ' UTC' ); $t <= strtotime( $to . ' UTC' ); $t += DAY_IN_SECONDS ) {
			$d       = gmdate( 'Y-m-d', $t );
			$label   = $days > 31 ? gmdate( 'm/d', $t ) : gmdate( 'D m/d', $t );
			$bars[]  = array(
				'label' => $label,
				'value' => isset( $daily[ $d ] ) ? (int) $daily[ $d ]->v : 0,
				'tone'  => 'brand',
			);
			$vbars[] = array(
				'label' => $label,
				'value' => isset( $vis[ $d ] ) ? (int) $vis[ $d ]->n : 0,
				'tone'  => 'good',
			);
		}
		if ( $days > 31 ) {
			$bars  = self::weekly( $bars );
			$vbars = self::weekly( $vbars );
		}
		$r->bars( $days > 31 ? 'بازدید صفحات (هفتگی)' : 'بازدید صفحات (روزانه)', $bars, 'بازدید' );
		$r->bars( $days > 31 ? 'بازدیدکنندگان یکتا (هفتگی)' : 'بازدیدکنندگان یکتا (روزانه)', $vbars, 'نفر' );

		// Top pages.
		$prev_pages = array();
		foreach ( self::top_pages( $pfrom, $pto, 200 ) as $pp ) {
			$prev_pages[ $pp['path'] ] = (int) $pp['views'];
		}
		$rows = array();
		foreach ( self::top_pages( $from, $to, 40 ) as $p ) {
			$pv     = isset( $prev_pages[ $p['path'] ] ) ? $prev_pages[ $p['path'] ] : 0;
			$change = $pv ? round( ( $p['views'] - $pv ) / $pv * 100 ) : null;
			$rows[] = array(
				'page'     => God_Seo_Growth_Report::link( $p['post_id'] ? get_the_title( $p['post_id'] ) : rawurldecode( $p['path'] ), home_url( $p['path'] ) ),
				'views'    => (int) $p['views'],
				'visitors' => (int) $p['visitors'],
				'entries'  => (int) $p['entries'],
				'time'     => self::dur( $p['views'] ? $p['time_ms'] / $p['views'] : 0 ),
				'bounce'   => $p['sessions'] ? round( $p['bounces'] / $p['sessions'] * 100 ) . '%' : '—',
				'exit'     => $p['views'] ? round( $p['exits'] / $p['views'] * 100 ) . '%' : '—',
				'change'   => null === $change ? God_Seo_Growth_Report::badge( 'جدید', 'neutral' ) : God_Seo_Growth_Report::badge( ( $change >= 0 ? '+' : '' ) . $change . '%', $change >= 0 ? 'good' : 'bad' ),
			);
		}
		$r->table(
			'پربازدیدترین صفحات',
			array(
				'page'     => 'صفحه',
				'views'    => 'بازدید',
				'visitors' => 'بازدیدکننده',
				'entries'  => 'ورود',
				'time'     => 'زمان تعامل',
				'bounce'   => 'پرش',
				'exit'     => 'خروج',
				'change'   => 'تغییر',
			),
			$rows,
			'هنوز بازدیدی ثبت نشده (داده هر ۵ دقیقه تجمیع می‌شود).'
		);

		if ( $rt['pages'] ) {
			$rrows = array();
			foreach ( $rt['pages'] as $path => $n ) {
				$pid     = God_Seo_Growth_Data::path_to_post_id( $path );
				$rrows[] = array(
					'page' => God_Seo_Growth_Report::link( $pid ? get_the_title( $pid ) : rawurldecode( $path ), home_url( $path ) ),
					'n'    => $n,
				);
			}
			$r->table( 'صفحات در حال بازدید (زنده)', array( 'page' => 'صفحه', 'n' => 'بازدیدکننده' ), $rrows );
		}

		// Sources.
		$labels = array(
			'organic'  => 'جستجوی ارگانیک',
			'ai'       => 'جستجوی هوش مصنوعی',
			'social'   => 'شبکه‌های اجتماعی',
			'referral' => 'ارجاعی',
			'paid'     => 'تبلیغات',
			'email'    => 'ایمیل/پیامک',
			'direct'   => 'مستقیم',
		);
		$r->bars( 'کانال‌های ورودی (جلسات)', self::to_bars( self::dim( 'channel', $from, $to ), $labels ), 'جلسه' );
		$r->table( 'سایت‌های ارجاع‌دهنده', array( 'val' => 'دامنه', 'n' => 'جلسه' ), self::to_rows( self::dim( 'referrer', $from, $to, 20 ) ), 'ارجاعی ثبت نشده.' );
		$r->table( 'کمپین‌ها (UTM)', array( 'val' => 'utm_campaign', 'n' => 'جلسه' ), self::to_rows( self::dim( 'campaign', $from, $to, 20 ) ), 'کمپینی با utm_campaign ثبت نشده.' );

		// Technology.
		$r->bars( 'دستگاه', self::to_bars( self::dim( 'device', $from, $to ), array( 'mobile' => 'موبایل', 'desktop' => 'دسکتاپ', 'tablet' => 'تبلت' ) ), 'جلسه' );
		$r->bars( 'مرورگر', self::to_bars( self::dim( 'browser', $from, $to ) ), 'جلسه' );
		$r->bars( 'سیستم‌عامل', self::to_bars( self::dim( 'os', $from, $to ) ), 'جلسه' );
		$tz = self::dim( 'tz', $from, $to, 8 );
		$r->bars( 'منطقه زمانی کاربران (تقریب موقعیت، بدون IP)', self::to_bars( $tz, array( 'Asia/Tehran' => 'ایران (Asia/Tehran)' ) ), 'جلسه' );

		// Events.
		$ev_labels = array(
			'outbound'  => 'کلیک لینک خروجی',
			'tel'       => 'تماس تلفنی',
			'mailto'    => 'ایمیل',
			'whatsapp'  => 'واتس‌اپ',
			'telegram'  => 'تلگرام',
			'messenger' => 'پیام‌رسان داخلی',
			'download'  => 'دانلود فایل',
			'form'      => 'ارسال فرم',
		);
		$ev_rows   = array();
		foreach ( self::dim( 'event', $from, $to, 30 ) as $val => $n ) {
			$parts     = explode( ':', $val, 2 );
			$ev_rows[] = array(
				'type'   => isset( $ev_labels[ $parts[0] ] ) ? $ev_labels[ $parts[0] ] : $parts[0],
				'target' => isset( $parts[1] ) ? $parts[1] : '—',
				'n'      => $n,
			);
		}
		$r->table( 'رویدادهای خودکار (بدون تنظیم)', array( 'type' => 'رویداد', 'target' => 'مقصد', 'n' => 'تعداد' ), $ev_rows, 'رویدادی ثبت نشده.', 'کلیک روی تلفن، واتس‌اپ، تلگرام، ایتا/بله، لینک خارجی، دانلود و ارسال فرم خودکار ثبت می‌شود.' );

		// Goals.
		$gl     = $wpdb->get_results( $wpdb->prepare( "SELECT goal, SUM(hits) n FROM {$wpdb->prefix}god_seo_stats_goals WHERE day BETWEEN %s AND %s GROUP BY goal", $from, $to ), OBJECT_K );
		$grows  = array();
		$titles = self::builtin_goals();
		foreach ( self::goals() as $g ) {
			$titles[ $g['id'] ] = $g['title'];
		}
		$types = array(
			'click' => 'کلیک روی',
			'visit' => 'بازدید از',
			'form'  => 'ارسال فرم',
		);
		foreach ( $titles as $id => $title ) {
			$n    = isset( $gl[ $id ] ) ? (int) $gl[ $id ]->n : 0;
			$def  = null;
			foreach ( self::goals() as $g ) {
				if ( $g['id'] === $id ) {
					$def = $g;
				}
			}
			if ( ! $def && 0 === $n ) {
				continue;
			}
			$grows[] = array(
				'goal'  => $title,
				'how'   => $def ? $types[ $def['type'] ] . ' ' . ( $def['target'] ? $def['target'] : '(هر فرم)' ) : 'خودکار (سرور)',
				'n'     => $n,
				'cr'    => $cur['sessions'] ? round( $n / $cur['sessions'] * 100, 2 ) . '%' : '—',
				'_args' => array( 'id' => $id ),
			);
		}
		$r->table(
			'اهداف (Goals) و نرخ تبدیل',
			array(
				'goal' => 'هدف',
				'how'  => 'شرط',
				'n'    => 'تکمیل',
				'cr'   => 'نرخ تبدیل (از جلسات)',
			),
			$grows,
			'هنوز هدفی تعریف نشده.',
			'',
			array(
				array(
					'label'   => 'حذف',
					'action'  => 'stats_goal_delete',
					'confirm' => 'این هدف حذف شود؟',
				),
			)
		);
		$r->form(
			'افزودن هدف',
			'stats_goal_add',
			array(
				array(
					'name'        => 'title',
					'label'       => 'عنوان',
					'type'        => 'text',
					'placeholder' => 'کلیک دکمه مشاوره رایگان',
				),
				array(
					'name'    => 'type',
					'label'   => 'نوع',
					'type'    => 'select',
					'options' => array(
						'click' => 'کلیک روی عنصر (سلکتور CSS)',
						'visit' => 'بازدید از صفحه (مسیر)',
						'form'  => 'ارسال فرم (سلکتور اختیاری)',
					),
				),
				array(
					'name'        => 'target',
					'label'       => 'سلکتور یا مسیر',
					'type'        => 'text',
					'placeholder' => '.btn-consult  یا  /thank-you/',
				),
			),
			'ثبت هدف',
			'بدون ویرایش کد: کافی است سلکتور CSS دکمه یا مسیر صفحه تشکر را وارد کنید. برای هر عنصر دلخواه هم می‌توانید ویژگی data-god-goal="شناسه" بگذارید.'
		);

		// WooCommerce funnel.
		if ( post_type_exists( 'product' ) ) {
			$pviews = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(t.views) FROM {$wpdb->prefix}god_seo_traffic t INNER JOIN {$wpdb->posts} p ON p.ID = t.post_id AND p.post_type = 'product' WHERE t.day BETWEEN %s AND %s", $from, $to ) );
			$atc    = isset( $gl['wc_add_to_cart'] ) ? (int) $gl['wc_add_to_cart']->n : 0;
			$chk    = isset( $gl['wc_checkout'] ) ? (int) $gl['wc_checkout']->n : 0;
			$orders = 0;
			if ( function_exists( 'wc_get_orders' ) ) {
				$orders = count(
					wc_get_orders(
						array(
							'limit'        => 5000,
							'return'       => 'ids',
							'status'       => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
							'date_created' => $from . '...' . $to . ' 23:59:59',
						)
					)
				);
			}
			$steps = array(
				'بازدید صفحه محصول' => $pviews,
				'افزودن به سبد'     => $atc,
				'ورود به پرداخت'    => $chk,
				'سفارش ثبت‌شده'     => $orders,
			);
			$fb    = array();
			$prevn = 0;
			foreach ( $steps as $label => $n ) {
				$fb[]  = array(
					'label' => $label . ( $prevn ? ' (' . round( $n / $prevn * 100, 1 ) . '%)' : '' ),
					'value' => $n,
					'tone'  => 'brand',
				);
				$prevn = $n;
			}
			$r->bars( 'قیف خرید فروشگاه', $fb, '', 'درصد داخل پرانتز = نرخ عبور از مرحله قبل. ریزش بزرگ بین سبد و پرداخت معمولاً مشکل CX است (هزینه ارسال، اعتماد، سرعت).' );
		}

		$r->actions(
			array(
				array(
					'label'  => 'خروجی CSV صفحات',
					'action' => 'stats_export',
				),
				array(
					'label'  => 'تجمیع فوری داده‌ها',
					'action' => 'aggregate_now',
				),
			)
		);
		$r->table(
			'مقایسه با Burst Statistics',
			array(
				'f'     => 'قابلیت',
				'burst' => 'Burst (رایگان)',
				'god'   => 'GOD Statistics',
			),
			self::comparison()
		);
		$out           = $r->to_array();
		$out['ranges'] = array(
			1  => 'امروز',
			7  => '۷ روز',
			30 => '۳۰ روز',
			90 => '۹۰ روز',
		);
		$out['range']  = $days;
		return $out;
	}

	/**
	 * Merge daily bars into weekly buckets.
	 *
	 * @param array $bars Bars.
	 * @return array
	 */
	private static function weekly( $bars ) {
		$out = array();
		foreach ( array_chunk( $bars, 7 ) as $chunk ) {
			$out[] = array(
				'label' => $chunk[0]['label'],
				'value' => array_sum( wp_list_pluck( $chunk, 'value' ) ),
				'tone'  => $chunk[0]['tone'],
			);
		}
		return $out;
	}

	/**
	 * Map a dim breakdown to bars.
	 *
	 * @param array $data   val => n.
	 * @param array $labels Optional labels.
	 * @return array
	 */
	private static function to_bars( $data, $labels = array() ) {
		$out = array();
		foreach ( $data as $k => $n ) {
			$out[] = array(
				'label' => isset( $labels[ $k ] ) ? $labels[ $k ] : $k,
				'value' => $n,
				'tone'  => 'brand',
			);
		}
		return $out;
	}

	/**
	 * Map a dim breakdown to table rows.
	 *
	 * @param array $data val => n.
	 * @return array
	 */
	private static function to_rows( $data ) {
		$out = array();
		foreach ( $data as $k => $n ) {
			$out[] = array(
				'val' => $k,
				'n'   => $n,
			);
		}
		return $out;
	}

	/**
	 * Feature comparison with Burst Statistics (free).
	 *
	 * @return array
	 */
	public static function comparison() {
		$rows = array(
			array( 'بازدید، بازدیدکننده، جلسه، نرخ پرش، زمان در صفحه', '✓', '✓' ),
			array( 'بازدیدکنندگان آنلاین (Real-time)', '✓', '✓ (از بافر، بدون کوئری سنگین)' ),
			array( 'بدون کوکی / بدون ذخیره IP', '✓', '✓ (حالت سخت‌گیرانه بدون کوکی هم دارد)' ),
			array( 'مقایسه با دوره قبل', '✓', '✓' ),
			array( 'اهداف (Goals)', '۱ هدف در نسخه رایگان', '✓ تا ۳۰ هدف + data-god-goal' ),
			array( 'دستگاه، مرورگر، سیستم‌عامل', '✓', '✓' ),
			array( 'ارجاع‌دهنده‌ها', '✓', '✓ + تفکیک کانال (ارگانیک/AI/اجتماعی/تبلیغات)' ),
			array( 'کمپین UTM', 'نسخه Pro', '✓' ),
			array( 'تشخیص ورودی از ChatGPT، Perplexity، Gemini', '—', '✓' ),
			array( 'رویداد خودکار تماس، واتس‌اپ، تلگرام، ایتا/بله، دانلود، فرم', '—', '✓' ),
			array( 'Core Web Vitals کاربران واقعی (LCP/INP/CLS/TTFB)', '—', '✓' ),
			array( 'قیف خرید ووکامرس و درآمد ارگانیک', 'نسخه Pro (فروش)', '✓ + انتساب سفارش به سئو' ),
			array( 'ادغام با سرچ کنسول (کلیک/CTR در کنار بازدید)', '—', '✓' ),
			array( 'ستون بازدید در لیست نوشته‌ها/محصولات', '✓', '✓' ),
			array( 'ویجت پیشخوان و گزارش ایمیلی', '✓', '✓ (گزارش هفتگی شنبه‌ها)' ),
			array( 'ثبت بدون اجرای کامل وردپرس (سازگار با کش صفحه)', 'Endpoint اختصاصی', '✓ نوشتن در بافر فایل + تجمیع ۵ دقیقه‌ای' ),
			array( 'خروجی CSV', 'نسخه Pro', '✓' ),
			array( 'کشورها و شهرها', 'نسخه Pro (GeoIP)', 'تقریب منطقه زمانی (بدون GeoIP و IP)' ),
		);
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'f'     => $row[0],
				'burst' => $row[1],
				'god'   => $row[2],
			);
		}
		return $out;
	}

	/**
	 * Neutralize spreadsheet formulas: cells starting with = + - @ TAB CR get a leading single quote.
	 *
	 * @param mixed $v Cell value.
	 * @return mixed
	 */
	public static function csv_safe_cell( $v ) {
		if ( is_string( $v ) && '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ) {
			return "'" . $v;
		}
		return $v;
	}

	/**
	 * RFC 4180 CSV serialization with formula neutralization.
	 *
	 * @param array $rows Rows of cells.
	 * @return string
	 */
	public static function csv_encode( $rows ) {
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( $rows as $row ) {
			fputcsv( $fh, array_map( array( __CLASS__, 'csv_safe_cell' ), $row ) ); // phpcs:ignore
		}
		rewind( $fh );
		$out = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore
		return $out;
	}

	/**
	 * CSV export of page metrics.
	 *
	 * @return array{ok:bool,message:string,download:array}
	 */
	public static function export_csv() {
		$days            = in_array( (int) God_Seo_Growth_Data::$range, array( 1, 7, 30, 90 ), true ) ? (int) God_Seo_Growth_Data::$range : 30;
		list( $from, $to ) = self::window( $days );
		$rows            = array( array( 'path', 'title', 'views', 'visitors', 'entries', 'avg_time_sec', 'bounce_rate', 'exit_rate' ) );
		foreach ( self::top_pages( $from, $to, 2000 ) as $p ) {
			$rows[] = array(
				rawurldecode( $p['path'] ),
				$p['post_id'] ? get_the_title( $p['post_id'] ) : '',
				$p['views'],
				$p['visitors'],
				$p['entries'],
				$p['views'] ? round( $p['time_ms'] / $p['views'] / 1000 ) : 0,
				$p['sessions'] ? round( $p['bounces'] / $p['sessions'] * 100, 1 ) : '',
				$p['views'] ? round( $p['exits'] / $p['views'] * 100, 1 ) : '',
			);
		}
		return array(
			'ok'       => true,
			'message'  => 'فایل CSV آماده شد.',
			'download' => array(
				'filename' => 'god-statistics-' . $from . '_' . $to . '.csv',
				'content'  => "\xEF\xBB\xBF" . self::csv_encode( $rows ),
			),
		);
	}

	/* ==================================================================
	 * Admin integrations: list column, dashboard widget
	 * ================================================================== */

	/**
	 * Register admin hooks.
	 */
	public static function boot_admin() {
		foreach ( array( 'post', 'page', 'product' ) as $pt ) {
			add_filter( "manage_{$pt}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$pt}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_setup' ) );
		add_action( 'admin_head-index.php', array( __CLASS__, 'render_dashboard_widget_css' ) );
	}

	/**
	 * Add views column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function add_column( $cols ) {
		if ( current_user_can( 'edit_posts' ) ) {
			$cols['god_stats_views'] = 'بازدید ۳۰ روز';
		}
		return $cols;
	}

	/**
	 * Render views column (one grouped query per screen).
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $col, $post_id ) {
		static $map = null;
		if ( 'god_stats_views' !== $col ) {
			return;
		}
		if ( null === $map ) {
			global $wpdb, $wp_query;
			$map = array();
			$ids = $wp_query && ! empty( $wp_query->posts ) ? array_map( 'intval', wp_list_pluck( $wp_query->posts, 'ID' ) ) : array( (int) $post_id );
			if ( $ids && God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
				$in   = implode( ',', $ids );
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, SUM(views) v FROM {$wpdb->prefix}god_seo_traffic WHERE post_id IN ($in) AND day >= %s GROUP BY post_id", gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
				foreach ( (array) $rows as $row ) {
					$map[ (int) $row['post_id'] ] = (int) $row['v'];
				}
			}
		}
		echo esc_html( number_format_i18n( isset( $map[ $post_id ] ) ? $map[ $post_id ] : 0 ) );
	}

	/**
	 * Register the dashboard widget.
	 */
	public static function dashboard_setup() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'god_statistics_widget', 'GOD Statistics — آمار امروز', array( __CLASS__, 'dashboard_widget' ) );
		}
	}

	/**
	 * Scoped CSS for the WP Dashboard Statistics widget.
	 *
	 * @return string
	 */
	private static function dashboard_widget_css() {
		return <<<'CSS'
#god_statistics_widget .inside { margin: 0; padding: 12px; }
.god-dw {
	container-type: inline-size;
	color: #0f172a;
	font-size: 13px;
	line-height: 1.55;
}
.god-dw *, .god-dw *::before, .god-dw *::after { box-sizing: border-box; }
.god-dw-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	padding: 11px 13px;
	border-radius: 10px;
	background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 58%, #312e81 100%);
	color: #ffffff;
	margin-bottom: 10px;
}
.god-dw-brand {
	display: flex;
	align-items: center;
	gap: 10px;
	min-width: 0;
}
.god-dw-brand img {
	width: 30px;
	height: 30px;
	border-radius: 8px;
	flex: none;
	display: block;
	background: rgba(255, 255, 255, 0.12);
}
.god-dw-brand-txt { min-width: 0; }
.god-dw-brand-title {
	display: block;
	font-weight: 700;
	font-size: 13px;
	color: #ffffff;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.god-dw-brand-sub {
	display: block;
	font-size: 11px;
	color: #c7d2fe;
}
.god-dw-live {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 4px 10px;
	border-radius: 999px;
	background: rgba(255, 255, 255, 0.12);
	border: 1px solid rgba(255, 255, 255, 0.18);
	color: #e2e8f0;
	font-size: 11.5px;
	font-weight: 600;
	white-space: nowrap;
	flex: none;
}
.god-dw-live.is-online {
	background: rgba(16, 185, 129, 0.2);
	border-color: rgba(52, 211, 153, 0.45);
	color: #ecfdf5;
}
.god-dw-dot {
	width: 7px;
	height: 7px;
	border-radius: 50%;
	background: #94a3b8;
	display: inline-block;
}
.god-dw-live.is-online .god-dw-dot {
	background: #34d399;
	box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.25);
	animation: god-dw-pulse 1.8s ease-in-out infinite;
}
@keyframes god-dw-pulse {
	0%, 100% { box-shadow: 0 0 0 2px rgba(52, 211, 153, 0.35); }
	50% { box-shadow: 0 0 0 5px rgba(52, 211, 153, 0.08); }
}
@media (prefers-reduced-motion: reduce) {
	.god-dw-live.is-online .god-dw-dot { animation: none; }
}
.god-dw-kpis {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 8px;
}
@container (max-width: 390px) {
	.god-dw-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.god-dw-kpi {
	background: #f8fafc;
	border: 1px solid #e2e8f0;
	border-inline-start: 3px solid var(--god-kpi-accent, #4f46e5);
	border-radius: 9px;
	padding: 9px 10px;
	transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease;
}
.god-dw-kpi:hover {
	background: #ffffff;
	box-shadow: 0 3px 10px rgba(15, 23, 42, 0.06);
	transform: translateY(-1px);
}
.god-dw-kpi-top {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 4px;
	margin-bottom: 3px;
}
.god-dw-kpi-label {
	color: #475569;
	font-size: 11.5px;
	font-weight: 600;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.god-dw-kpi-tag {
	font-size: 10px;
	color: #64748b;
	background: #e2e8f0;
	border-radius: 999px;
	padding: 1px 6px;
	line-height: 1.4;
	white-space: nowrap;
	flex: none;
}
.god-dw-kpi-val {
	display: block;
	font-size: 19px;
	font-weight: 800;
	color: #0f172a;
	line-height: 1.25;
	font-variant-numeric: tabular-nums;
}
.god-dw-kpi-hint {
	display: block;
	font-size: 11px;
	color: #64748b;
	margin-top: 2px;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.god-dw-kpi-hint.is-good { color: #059669; font-weight: 600; }
.god-dw-kpi-hint.is-bad { color: #dc2626; font-weight: 600; }
.god-dw-section {
	margin-top: 12px;
	padding-top: 10px;
	border-top: 1px dashed #e2e8f0;
}
.god-dw-sec-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 8px;
}
.god-dw-sec-title {
	margin: 0;
	font-size: 12.5px;
	font-weight: 700;
	color: #1e293b;
}
.god-dw-sec-badge {
	font-size: 11px;
	color: #64748b;
}
.god-dw-list {
	list-style: none;
	margin: 0;
	padding: 0;
	display: grid;
	gap: 6px;
}
.god-dw-row {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	padding: 7px 10px;
	background: #f8fafc;
	border: 1px solid #e2e8f0;
	border-radius: 8px;
	overflow: hidden;
}
.god-dw-row:hover { border-color: #c7d2fe; background: #ffffff; }
.god-dw-bar {
	position: absolute;
	inset-block: 0;
	inset-inline-start: 0;
	background: rgba(79, 70, 229, 0.07);
	pointer-events: none;
}
.god-dw-row-main {
	position: relative;
	z-index: 1;
	display: flex;
	align-items: center;
	gap: 8px;
	min-width: 0;
	flex: 1;
}
.god-dw-rank {
	width: 21px;
	height: 21px;
	border-radius: 6px;
	display: grid;
	place-items: center;
	font-size: 11px;
	font-weight: 700;
	background: #e2e8f0;
	color: #475569;
	flex: none;
	font-variant-numeric: tabular-nums;
}
.god-dw-rank.is-top {
	background: #eef2ff;
	color: #4338ca;
	border: 1px solid #c7d2fe;
}
.god-dw-page-link {
	min-width: 0;
	flex: 1;
	text-align: start;
	color: #0f172a;
	text-decoration: none;
	font-weight: 500;
	font-size: 12.5px;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.god-dw-page-link:hover { color: #4f46e5; }
.god-dw-path {
	display: inline;
	direction: ltr;
	unicode-bidi: isolate;
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 12px;
	background: transparent;
	padding: 0;
}
.god-dw-views {
	position: relative;
	z-index: 1;
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 8px;
	border-radius: 999px;
	background: #ffffff;
	border: 1px solid #e2e8f0;
	color: #334155;
	font-size: 11px;
	white-space: nowrap;
	flex: none;
	font-variant-numeric: tabular-nums;
}
.god-dw-views strong {
	color: #0f172a;
	font-size: 12px;
	font-weight: 700;
}
.god-dw-empty {
	margin: 0;
	padding: 12px;
	border-radius: 8px;
	background: #f8fafc;
	border: 1px dashed #cbd5e1;
	color: #64748b;
	text-align: center;
	font-size: 12px;
}
.god-dw-foot {
	display: flex;
	align-items: center;
	justify-content: space-between;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 12px;
	padding-top: 10px;
	border-top: 1px solid #e2e8f0;
}
.god-dw-cta {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 6px 12px;
	border-radius: 8px;
	background: #4f46e5;
	color: #ffffff !important;
	text-decoration: none;
	font-size: 12px;
	font-weight: 600;
	transition: background-color .15s ease;
}
.god-dw-cta:hover, .god-dw-cta:focus { background: #4338ca; color: #ffffff !important; }
.god-dw-quick {
	display: flex;
	align-items: center;
	gap: 6px;
	flex-wrap: wrap;
}
.god-dw-qlink {
	display: inline-flex;
	align-items: center;
	padding: 5px 9px;
	border-radius: 7px;
	background: #f1f5f9;
	color: #334155;
	text-decoration: none;
	font-size: 11.5px;
	font-weight: 600;
	border: 1px solid #e2e8f0;
}
.god-dw-qlink:hover { border-color: #4f46e5; color: #4f46e5; background: #eef2ff; }
CSS;
	}

	/**
	 * Output scoped widget CSS once inside wp-admin Dashboard <head>.
	 */
	public static function render_dashboard_widget_css() {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<style id="god-statistics-dashboard-widget-css">' . self::dashboard_widget_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Dashboard widget body.
	 */
	public static function dashboard_widget() {
		if ( ! did_action( 'admin_head-index.php' ) ) {
			echo '<style id="god-statistics-dashboard-widget-css">' . self::dashboard_widget_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_stats_dims' ) ) {
			echo '<div class="god-dw" dir="rtl"><p class="god-dw-empty">در حال آماده‌سازی جداول آمار…</p></div>';
			return;
		}
		$today     = current_time( 'Y-m-d' );
		$yesterday = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
		$t         = self::totals( $today, $today );
		$yday      = self::totals( $yesterday, $yesterday );
		$w         = self::window( 7 );
		$week      = self::totals( $w[0], $w[1] );
		$rt        = God_Seo_Growth_Tracker::realtime();

		$jalali_today = '';
		$parts        = explode( '-', $today );
		if ( 3 === count( $parts ) && method_exists( 'God_Seo_Helper', 'gregorian_to_jalali' ) ) {
			list( $jy, $jm, $jd ) = God_Seo_Helper::gregorian_to_jalali( (int) $parts[0], (int) $parts[1], (int) $parts[2] );
			$jalali_today         = str_replace(
				array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
				array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ),
				sprintf( '%04d/%02d/%02d', $jy, $jm, $jd )
			);
		}

		$views_hint      = 'در جریان';
		$views_hint_cls  = '';
		if ( $yday['views'] > 0 ) {
			$pct            = (int) round( ( ( $t['views'] - $yday['views'] ) / $yday['views'] ) * 100 );
			$views_hint     = ( $pct >= 0 ? '+' : '' ) . number_format_i18n( $pct ) . '% نسبت به دیروز';
			$views_hint_cls = $pct >= 0 ? ' is-good' : ' is-bad';
		}

		$online_count = (int) $rt['visitors'];
		$cells        = array(
			array(
				'label'    => 'آنلاین اکنون',
				'tag'      => 'زنده',
				'val'      => $online_count,
				'hint'     => '۵ دقیقه اخیر',
				'hint_cls' => $online_count > 0 ? ' is-good' : '',
				'accent'   => '#10b981',
			),
			array(
				'label'    => 'بازدید امروز',
				'tag'      => 'امروز',
				'val'      => $t['views'],
				'hint'     => $views_hint,
				'hint_cls' => $views_hint_cls,
				'accent'   => '#4f46e5',
			),
			array(
				'label'    => 'بازدیدکننده یکتا',
				'tag'      => 'امروز',
				'val'      => $t['visitors'],
				'hint'     => number_format_i18n( $t['sessions'] ) . ' جلسه فعال',
				'hint_cls' => '',
				'accent'   => '#0284c7',
			),
			array(
				'label'    => 'ورودی ارگانیک',
				'tag'      => '۷ روز',
				'val'      => $week['organic'],
				'hint'     => 'موتورهای جستجو',
				'hint_cls' => '',
				'accent'   => '#059669',
			),
			array(
				'label_html' => 'ورودی <bdi dir="ltr">AI</bdi>',
				'tag'        => '۷ روز',
				'val'        => $week['ai'],
				'hint'       => 'پاسخ‌های هوش مصنوعی',
				'hint_cls'   => '',
				'accent'     => '#7c3aed',
			),
			array(
				'label'    => 'تکمیل هدف',
				'tag'      => '۷ روز',
				'val'      => $week['goals'],
				'hint'     => 'نرخ تبدیل و اهداف',
				'hint_cls' => '',
				'accent'   => '#d97706',
			),
		);

		$pages     = self::top_pages( $today, $today, 5 );
		$max_views = 1;
		foreach ( $pages as $p ) {
			if ( (int) $p['views'] > $max_views ) {
				$max_views = (int) $p['views'];
			}
		}

		$icon_url = method_exists( 'God_Seo_Helper', 'brand' ) ? God_Seo_Helper::brand( 'statistics', 'icon-64' ) : '';
		echo '<div class="god-dw" dir="rtl">';
		echo '<div class="god-dw-head">';
		echo '<div class="god-dw-brand">';
		if ( '' !== $icon_url ) {
			echo '<img src="' . esc_url( $icon_url ) . '" alt="GOD Statistics" width="30" height="30" />';
		}
		echo '<div class="god-dw-brand-txt"><span class="god-dw-brand-title">نمای کلی آمار سایت</span>';
		if ( '' !== $jalali_today ) {
			echo '<span class="god-dw-brand-sub">امروز ' . esc_html( $jalali_today ) . '</span>';
		}
		echo '</div></div>';
		echo '<span class="god-dw-live' . ( $online_count > 0 ? ' is-online' : '' ) . '"><i class="god-dw-dot" aria-hidden="true"></i>آنلاین: ' . esc_html( number_format_i18n( $online_count ) ) . '</span>';
		echo '</div>';

		echo '<div class="god-dw-kpis">';
		foreach ( $cells as $cell ) {
			$label_out = isset( $cell['label_html'] ) ? $cell['label_html'] : esc_html( $cell['label'] );
			echo '<div class="god-dw-kpi" style="--god-kpi-accent:' . esc_attr( $cell['accent'] ) . ';">';
			echo '<div class="god-dw-kpi-top"><span class="god-dw-kpi-label">' . $label_out . '</span><span class="god-dw-kpi-tag">' . esc_html( $cell['tag'] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<strong class="god-dw-kpi-val">' . esc_html( number_format_i18n( $cell['val'] ) ) . '</strong>';
			echo '<span class="god-dw-kpi-hint' . esc_attr( $cell['hint_cls'] ) . '">' . esc_html( $cell['hint'] ) . '</span>';
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="god-dw-section">';
		echo '<div class="god-dw-sec-head"><h4 class="god-dw-sec-title">صفحات پربازدید امروز</h4><span class="god-dw-sec-badge">۵ صفحه برتر</span></div>';
		if ( empty( $pages ) ) {
			echo '<p class="god-dw-empty">هنوز بازدیدی برای امروز ثبت نشده است.</p>';
		} else {
			echo '<ol class="god-dw-list">';
			foreach ( $pages as $idx => $p ) {
				$post_id    = ! empty( $p['post_id'] ) ? (int) $p['post_id'] : 0;
				$post_title = $post_id ? trim( (string) get_the_title( $post_id ) ) : '';
				$raw_path   = rawurldecode( (string) $p['path'] );
				$is_path    = ( '' === $post_title );
				$label      = $is_path ? ( '' !== $raw_path ? $raw_path : '/' ) : $post_title;
				$permalink  = $post_id ? get_permalink( $post_id ) : '';
				if ( ! $permalink ) {
					$permalink = home_url( (string) $p['path'] );
				}
				$views = (int) $p['views'];
				$pct   = max( 6, min( 100, (int) round( ( $views / $max_views ) * 100 ) ) );
				$rank  = $idx + 1;
				echo '<li class="god-dw-row">';
				echo '<span class="god-dw-bar" style="width:' . esc_attr( (string) $pct ) . '%;" aria-hidden="true"></span>';
				echo '<span class="god-dw-row-main">';
				echo '<span class="god-dw-rank' . ( 1 === $rank ? ' is-top' : '' ) . '">' . esc_html( number_format_i18n( $rank ) ) . '</span>';
				echo '<a class="god-dw-page-link" href="' . esc_url( $permalink ) . '" target="_blank" rel="noopener" title="' . esc_attr( $label ) . '">';
				if ( $is_path ) {
					echo '<code class="god-dw-path" dir="ltr">' . esc_html( $label ) . '</code>';
				} else {
					echo '<bdi dir="auto">' . esc_html( $label ) . '</bdi>';
				}
				echo '</a></span>';
				echo '<span class="god-dw-views"><strong>' . esc_html( number_format_i18n( $views ) ) . '</strong><span>بازدید</span></span>';
				echo '</li>';
			}
			echo '</ol>';
		}
		echo '</div>';

		echo '<div class="god-dw-foot">';
		echo '<a class="god-dw-cta" href="' . esc_url( admin_url( 'admin.php?page=god-statistics' ) ) . '">مشاهده گزارش کامل GOD Statistics ←</a>';
		echo '<div class="god-dw-quick">';
		echo '<a class="god-dw-qlink" href="' . esc_url( admin_url( 'admin.php?page=god-seo-speed' ) ) . '">GOD Rocket</a>';
		echo '<a class="god-dw-qlink" href="' . esc_url( admin_url( 'admin.php?page=god-security' ) ) . '">GOD Security</a>';
		echo '</div></div></div>';
	}

	/* ==================================================================
	 * Weekly e-mail report
	 * ================================================================== */

	/**
	 * Send on Saturdays (start of the Iranian week) when enabled.
	 */
	public static function maybe_send_weekly() {
		$s = God_Seo_Growth_Data::settings();
		if ( empty( $s['stats_email'] ) || '6' !== wp_date( 'w' ) || get_option( 'god_seo_stats_last_mail' ) === current_time( 'Y-m-d' ) ) {
			return;
		}
		update_option( 'god_seo_stats_last_mail', current_time( 'Y-m-d' ), false );
		$cur  = self::window( 7 );
		$prev = self::window( 7, 1 );
		$a    = self::totals( $cur[0], $cur[1] );
		$b    = self::totals( $prev[0], $prev[1] );
		$row  = function ( $label, $x, $y ) {
			$pct = $y ? round( ( $x - $y ) / $y * 100 ) : 0;
			return '<tr><td style="padding:6px 10px;">' . esc_html( $label ) . '</td><td style="padding:6px 10px;"><strong>' . esc_html( number_format_i18n( $x ) ) . '</strong></td><td style="padding:6px 10px;color:' . ( $pct >= 0 ? '#059669' : '#dc2626' ) . ';">' . ( $pct >= 0 ? '+' : '' ) . $pct . '%</td></tr>';
		};
		$html  = '<div dir="rtl" style="font-family:Tahoma,sans-serif;"><h2>گزارش هفتگی GOD Statistics — ' . esc_html( get_bloginfo( 'name' ) ) . '</h2><table style="border-collapse:collapse;">';
		$html .= $row( 'بازدید صفحات', $a['views'], $b['views'] ) . $row( 'بازدیدکنندگان', $a['visitors'], $b['visitors'] ) . $row( 'ورودی ارگانیک', $a['organic'], $b['organic'] ) . $row( 'ورودی از AI', $a['ai'], $b['ai'] ) . $row( 'تکمیل اهداف', $a['goals'], $b['goals'] );
		$html .= '</table><h3>صفحات برتر</h3><ol>';
		foreach ( self::top_pages( $cur[0], $cur[1], 5 ) as $p ) {
			$html .= '<li>' . esc_html( $p['post_id'] ? get_the_title( $p['post_id'] ) : rawurldecode( $p['path'] ) ) . ' — ' . esc_html( number_format_i18n( $p['views'] ) ) . '</li>';
		}
		$html .= '</ol><p><a href="' . esc_url( admin_url( 'admin.php?page=god-seo-growth&tab=statistics' ) ) . '">مشاهده داشبورد کامل</a></p></div>';
		wp_mail( get_option( 'admin_email' ), 'گزارش هفتگی بازدید — ' . get_bloginfo( 'name' ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
