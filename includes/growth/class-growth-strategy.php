<?php
/**
 * SEO operating system: Foundation → Growth → Operation stages, a daily
 * health snapshot, trend alerts, and the Growth Hub settings screen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Strategy {

	/**
	 * Lightweight signals shared by the stages and the daily snapshot.
	 *
	 * @return array
	 */
	public static function signals() {
		global $wpdb;
		$today = current_time( 'Y-m-d' );
		$cur   = God_Seo_Growth_Tracker::channel_totals( gmdate( 'Y-m-d', strtotime( $today ) - 6 * DAY_IN_SECONDS ), $today );
		$vit   = God_Seo_Growth_Tracker::vitals_p75( 28, 'mobile' );
		$n404  = God_Seo_Growth_Data::table_ready( 'god_seo_404_logs' ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_404_logs WHERE accessed_at >= %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ) : 0;
		return array(
			'organic_7d' => isset( $cur['organic'] ) ? $cur['organic']['entries'] : 0,
			'ai_7d'      => isset( $cur['ai'] ) ? $cur['ai']['entries'] : 0,
			'views_7d'   => array_sum( wp_list_pluck( $cur, 'views' ) ),
			'lcp'        => isset( $vit['site']['lcp'] ) ? $vit['site']['lcp'] : null,
			'inp'        => isset( $vit['site']['inp'] ) ? $vit['site']['inp'] : null,
			'n404_7d'    => $n404,
		);
	}

	/**
	 * Stage definitions with live status.
	 *
	 * @return array stage => checks
	 */
	public static function stages() {
		global $wpdb;
		$sig   = self::signals();
		$speed = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_settings() : array();
		$types = God_Seo_Growth_Data::post_types_sql();
		$C     = function ( $ok, $title, $msg, $fix, $tab, $prio = 'high', $warn = false ) {
			return God_Seo_Growth_Report::check(
				$ok ? 'pass' : ( $warn ? 'warn' : 'fail' ),
				$title,
				$msg,
				$fix,
				array(
					'priority' => $prio,
					'tab'      => $tab,
				)
			);
		};

		// Foundation.
		$f   = array();
		$f[] = $C( '1' === (string) get_option( 'blog_public' ), 'سایت قابل ایندکس است', 'تنظیمات خواندن وردپرس', 'تیک «جلوگیری از ایندکس» را بردارید.', 'architecture', 'very_high' );
		$f[] = $C( 0 === strpos( home_url(), 'https://' ), 'HTTPS', home_url(), 'SSL فعال کنید.', 'architecture', 'very_high' );
		$f[] = $C( '' !== (string) get_option( 'permalink_structure' ), 'پیوند یکتای سئوپسند', (string) get_option( 'permalink_structure' ), '/%postname%/', 'architecture' );
		$f[] = $C( god_seo()->modules->is_active( 'sitemap' ), 'نقشه سایت XML', '/sitemap_index.xml', 'ماژول نقشه سایت را فعال کنید.', 'index', 'high' );
		$f[] = $C( god_seo()->modules->is_active( 'schema' ), 'اسکیما پایه (Organization / Breadcrumb)', 'ماژول اسکیما', 'ماژول اسکیما را فعال کنید.', 'schema' );
		$gsc = God_Seo_Growth_Search::has_data();
		$f[] = $C( $gsc, 'اتصال داده سرچ کنسول', $gsc ? 'داده موجود است.' : 'داده‌ای وارد نشده.', 'CSV را وارد یا API را متصل کنید.', 'performance', 'very_high' );
		$f[] = $C( $sig['views_7d'] > 0, 'GOD Statistics (آمار و Web Vitals)', $sig['views_7d'] ? number_format( $sig['views_7d'] ) . ' بازدید در ۷ روز' : 'داده‌ای دریافت نشده', 'ماژول «GOD Statistics» را فعال کنید؛ WP-Cron باید اجرا شود.', 'statistics' );
		$f[] = $C( god_seo()->modules->is_active( 'wp-rocket' ) && ! empty( $speed['enable_page_cache'] ) || God_Seo_Growth_Speed_Doctor::cache_conflicts(), 'کش صفحه', 'پایه سرعت و TTFB', 'کش صفحه را فعال کنید.', 'speed', 'very_high' );
		$about = (bool) get_page_by_path( 'about' ) || (bool) get_page_by_path( 'درباره-ما' ) || (bool) get_page_by_path( 'about-us' );
		$f[]   = $C( $about, 'صفحات اعتماد (درباره ما / تماس)', $about ? 'موجود' : 'صفحه درباره ما پیدا نشد', 'صفحات اعتماد را بسازید.', 'eeat', 'medium', true );
		$tot   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types)" ); // phpcs:ignore
		$kw    = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_god_seo_keywords' AND m.meta_value <> '' WHERE p.post_status = 'publish' AND p.post_type IN ($types)" ); // phpcs:ignore
		$pct   = $tot ? round( $kw / $tot * 100 ) : 0;
		$f[]   = $C( $pct >= 70, 'کلمه کلیدی کانونی صفحات', $pct . '% صفحات کلمه کانونی دارند.', 'برای صفحات مهم کلمه کانونی تعیین کنید.', 'keywords', 'high', $pct >= 40 );
		$pol   = God_Seo_Helper::get_opt( 'god_seo_options', 'ai_bots_policy', array() );
		$f[]   = $C( god_seo()->modules->is_active( 'llms-txt' ) && ( ! isset( $pol['OAI-SearchBot'] ) || 'allow' === $pol['OAI-SearchBot'] ), 'زیرساخت GEO (llms.txt و ربات‌های AI)', 'llms.txt و دسترسی ربات‌های جستجوی AI', 'ماژول llms.txt را فعال و OAI-SearchBot را مجاز کنید.', 'geo' );

		// Growth.
		$g      = array();
		$kw_map = get_option( 'god_seo_growth_kw_last', array() );
		$strat  = get_option( 'god_seo_growth_ai_strategy', array() );
		$g[]    = $C( ! empty( $kw_map['rows'] ) || ! empty( $strat['rows'] ), 'تحقیق کلمات و نقشه موضوعی', ! empty( $strat['rows'] ) ? count( $strat['rows'] ) . ' محتوا در نقشه' : 'انجام نشده', 'بارش فکری کلمات و استراتژی AI را اجرا کنید.', 'ai-strategy' );
		$pillar = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_god_seo_pillar_content' AND meta_value = '1'" ); // phpcs:ignore
		$g[]    = $C( $pillar >= 2, 'صفحات ستون (Pillar)', $pillar . ' صفحه ستون', 'برای هر موضوع اصلی یک صفحه ستون جامع بسازید و در متاباکس علامت بزنید.', 'architecture', 'medium', $pillar >= 1 );
		$orph   = count( God_Seo_Link_Genius::get_orphan_pages() );
		$g[]    = $C( $orph <= 5, 'لینک‌سازی داخلی (صفحات یتیم)', $orph . ' صفحه یتیم', 'از Link Genius برای لینک‌دهی استفاده کنید.', 'links', 'high', $orph <= 20 );
		if ( post_type_exists( 'product' ) ) {
			$pt_n = (int) wp_count_posts( 'product' )->publish;
			$thin = $pt_n > 0 ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND CHAR_LENGTH(post_content) < 700" ) : 0; // phpcs:ignore
			if ( $pt_n > 0 ) {
				$g[] = $C( $thin / $pt_n < 0.3, 'محتوای کامل محصولات', $thin . ' از ' . $pt_n . ' محصول توضیحات کوتاه دارند.', 'از «پیشنهاد محتوا» بریف هر محصول را بگیرید.', 'content', 'high', $thin / $pt_n < 0.6 );
			}
		}
		$live = God_Seo_Growth_Data::table_ready( 'god_seo_backlinks' ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_backlinks WHERE status = 'live'" ) : 0; // phpcs:ignore
		$g[]  = $C( $live >= 5, 'برنامه لینک‌سازی خارجی', $live . ' بک‌لینک زنده ثبت‌شده', 'بک‌لینک‌ها را ثبت و پایش کنید.', 'links', 'medium', $live >= 1 );
		$sum  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_god_seo_ai_summary' AND meta_value <> ''" ); // phpcs:ignore
		$g[]  = $C( ! $tot || $sum / $tot >= 0.3, 'محتوای آماده GEO (خلاصه AI)', $sum . ' صفحه خلاصه AI دارند.', 'برای صفحات مهم «AI Summary» بنویسید.', 'geo', 'medium', ! $tot || $sum > 0 );
		$faq  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_god_seo_faqs' AND meta_value NOT IN ('', '[]')" ); // phpcs:ignore
		$g[]  = $C( $faq >= 5, 'FAQ و Rich Result', $faq . ' صفحه با FAQ', 'برای صفحات پربازدید FAQ بسازید.', 'schema', 'medium', $faq >= 1 );
		if ( god_seo()->modules->is_active( 'local-seo' ) ) {
			$l   = get_option( 'god_seo_local', array() );
			$g[] = $C( ! empty( $l['street_address'] ) && ! empty( $l['phone'] ) && ! empty( $l['latitude'] ), 'سئو محلی', 'NAP و مختصات', 'اطلاعات کسب‌وکار را کامل کنید.', 'local', 'medium', ! empty( $l['phone'] ) );
		}

		// Operation.
		$o     = array();
		$snaps = get_option( 'god_seo_growth_snapshots', array() );
		$last  = $snaps ? end( $snaps ) : array();
		$o[]   = $C( ! empty( $last['time'] ) && $last['time'] > time() - 3 * DAY_IN_SECONDS, 'پایش خودکار روزانه سلامت', ! empty( $last['time'] ) ? 'آخرین اسنپ‌شات: ' . wp_date( 'Y-m-d', $last['time'] ) : 'هنوز اجرا نشده', 'WP-Cron باید فعال باشد.', 'strategy', 'medium' );
		$o[]   = $C( $sig['n404_7d'] < 20, 'خطاهای ۴۰۴ هفته', $sig['n404_7d'] . ' خطا', 'خطاهای ۴۰۴ را ریدایرکت کنید.', 'crawl', 'high', $sig['n404_7d'] < 100 );
		$crawl = get_option( 'god_seo_growth_crawl', array() );
		$o[]   = $C( ! empty( $crawl['started'] ) && $crawl['started'] > time() - 30 * DAY_IN_SECONDS, 'خزش ماهانه خطاها', ! empty( $crawl['started'] ) ? wp_date( 'Y-m-d', $crawl['started'] ) : 'هرگز', 'ماهی یک بار خزش زنده را اجرا کنید.', 'crawl', 'medium', false );
		$o[]   = $C( null !== $sig['lcp'] && $sig['lcp'] <= 2500, 'Core Web Vitals کاربران واقعی', null === $sig['lcp'] ? 'داده ناکافی' : 'LCP p75 = ' . God_Seo_Growth_Tracker::fmt( 'lcp', $sig['lcp'] ), 'Speed Doctor را اجرا کنید.', 'speed', 'very_high', null === $sig['lcp'] || $sig['lcp'] <= 4000 );
		$scan  = God_Seo_Growth_Data::table_ready( 'god_seo_ai_visibility' ) ? $wpdb->get_var( $wpdb->prepare( "SELECT MAX(checked_at) FROM {$wpdb->prefix}god_seo_ai_visibility WHERE response_transcript NOT LIKE %s", '%' . $wpdb->esc_like( 'بر اساس بررسی منابع معتبر فارسی در حوزه' ) . '%' ) ) : null;
		$o[]   = $C( $scan && strtotime( $scan ) > time() - 14 * DAY_IN_SECONDS, 'پایش هفتگی دیده‌شدن در AI', $scan ? 'آخرین اسکن: ' . $scan : 'اسکن واقعی ثبت نشده', 'پرامپت‌های پیشنهادی را هفتگی اسکن کنید.', 'geo', 'medium', false );
		$bl    = God_Seo_Growth_Data::table_ready( 'god_seo_backlinks' ) ? $wpdb->get_var( "SELECT MAX(checked_at) FROM {$wpdb->prefix}god_seo_backlinks" ) : null; // phpcs:ignore
		$o[]   = $C( ! $live || ( $bl && strtotime( $bl ) > time() - 30 * DAY_IN_SECONDS ), 'بررسی ماهانه بک‌لینک‌ها', $bl ? 'آخرین بررسی: ' . $bl : 'بررسی نشده', 'وضعیت لینک‌ها را بررسی کنید.', 'links', 'low', true );
		$stale = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'post' AND post_modified < %s", gmdate( 'Y-m-d', time() - 365 * DAY_IN_SECONDS ) ) );
		$posts = (int) wp_count_posts( 'post' )->publish;
		$o[]   = $C( ! $posts || $stale / $posts < 0.4, 'چرخه به‌روزرسانی محتوا', $stale . ' مقاله قدیمی‌تر از ۱ سال', 'هر ماه ۵ مقاله پربازدید قدیمی را به‌روز کنید.', 'content', 'medium', true );
		$err   = count(
			array_filter(
				God_Seo_Growth_Snippets::all(),
				function ( $s ) {
					return ! empty( $s['error'] );
				}
			)
		);
		$o[]   = $C( 0 === $err, 'سلامت اسنیپت‌های کد', $err . ' اسنیپت خطادار', 'اسنیپت خطادار را اصلاح کنید.', 'snippets', 'medium' );
		return array(
			'foundation' => $f,
			'growth'     => $g,
			'operation'  => $o,
		);
	}

	/**
	 * Store a daily snapshot (cron).
	 */
	public static function take_snapshot() {
		$stages = self::stages();
		$sig    = self::signals();
		$snap   = array_merge(
			$sig,
			array(
				'time'       => time(),
				'foundation' => God_Seo_Growth_Report::score_items( $stages['foundation'] ),
				'growth'     => God_Seo_Growth_Report::score_items( $stages['growth'] ),
				'operation'  => God_Seo_Growth_Report::score_items( $stages['operation'] ),
			)
		);
		$all   = get_option( 'god_seo_growth_snapshots', array() );
		$all   = is_array( $all ) ? $all : array();
		$all[] = $snap;
		update_option( 'god_seo_growth_snapshots', array_slice( $all, -90 ), false );
	}

	/**
	 * Alerts from the latest snapshots.
	 *
	 * @return array checks
	 */
	public static function alerts() {
		$snaps = get_option( 'god_seo_growth_snapshots', array() );
		$out   = array();
		if ( ! is_array( $snaps ) || count( $snaps ) < 2 ) {
			return $out;
		}
		$now  = end( $snaps );
		$prev = $snaps[ max( 0, count( $snaps ) - 8 ) ]; // ~1 week ago.
		if ( $prev['organic_7d'] >= 20 && $now['organic_7d'] < $prev['organic_7d'] * 0.8 ) {
			$out[] = God_Seo_Growth_Report::check( 'fail', 'افت ترافیک ارگانیک', sprintf( 'ورودی ارگانیک ۷ روزه از %s به %s رسیده (%d%%).', number_format( $prev['organic_7d'] ), number_format( $now['organic_7d'] ), round( ( $now['organic_7d'] - $prev['organic_7d'] ) / $prev['organic_7d'] * 100 ) ), 'تب ترافیک ارگانیک (Decliners)، خطاهای خزش و پوشش ایندکس را بررسی کنید.', array( 'priority' => 'very_high', 'tab' => 'performance' ) );
		}
		if ( $now['n404_7d'] > max( 20, $prev['n404_7d'] * 2 ) ) {
			$out[] = God_Seo_Growth_Report::check( 'fail', 'جهش خطاهای ۴۰۴', $now['n404_7d'] . ' خطا در هفته اخیر.', 'لینک‌های شکسته و ریدایرکت‌ها را بررسی کنید.', array( 'priority' => 'high', 'tab' => 'crawl' ) );
		}
		if ( null !== $now['lcp'] && null !== $prev['lcp'] && $now['lcp'] > $prev['lcp'] * 1.25 && $now['lcp'] > 2500 ) {
			$out[] = God_Seo_Growth_Report::check( 'warn', 'بدتر شدن LCP', 'LCP موبایل از ' . God_Seo_Growth_Tracker::fmt( 'lcp', $prev['lcp'] ) . ' به ' . God_Seo_Growth_Tracker::fmt( 'lcp', $now['lcp'] ) . ' رسیده.', 'تغییرات اخیر (افزونه/بنر/قالب) را بررسی و Speed Doctor را اجرا کنید.', array( 'priority' => 'high', 'tab' => 'speed' ) );
		}
		if ( $now['ai_7d'] > $prev['ai_7d'] * 1.5 && $now['ai_7d'] >= 10 ) {
			$out[] = God_Seo_Growth_Report::check( 'pass', 'رشد ترافیک از هوش مصنوعی', 'ورودی AI از ' . $prev['ai_7d'] . ' به ' . $now['ai_7d'] . ' رسیده.', 'صفحات ارجاع‌گرفته را تقویت کنید.', array( 'priority' => 'medium', 'tab' => 'geo' ) );
		}
		return $out;
	}

	/**
	 * Overview report (Foundation / Growth / Operation).
	 *
	 * @return array
	 */
	public static function report() {
		$r      = new God_Seo_Growth_Report( 'استراتژی سئو: پایه (Foundation) ← رشد (Growth) ← عملیات (Operation)', 'سیستم سه‌مرحله‌ای: اول زیرساخت درست، بعد رشد با محتوا و لینک، سپس پایش و نگهداری مستمر. هر مورد به بخش مربوط در هاب لینک دارد.' );
		$stages = self::stages();
		$sig    = self::signals();
		$scores = array();
		foreach ( $stages as $k => $items ) {
			$scores[ $k ] = (int) God_Seo_Growth_Report::score_items( $items );
		}
		$r->set_score( round( $scores['foundation'] * 0.45 + $scores['growth'] * 0.35 + $scores['operation'] * 0.2 ) );
		$tone = function ( $s ) {
			return $s >= 80 ? 'good' : ( $s >= 50 ? 'warn' : 'bad' );
		};
		$r->kpi( 'پایه (Foundation)', $scores['foundation'] . '/100', $tone( $scores['foundation'] ) );
		$r->kpi( 'رشد (Growth)', $scores['growth'] . '/100', $tone( $scores['growth'] ) );
		$r->kpi( 'عملیات (Operation)', $scores['operation'] . '/100', $tone( $scores['operation'] ) );
		$r->kpi( 'ورودی ارگانیک ۷ روز', $sig['organic_7d'], 'brand' );
		$r->kpi( 'ورودی از AI ۷ روز', $sig['ai_7d'], 'brand' );
		$r->kpi( 'LCP موبایل p75', God_Seo_Growth_Tracker::fmt( 'lcp', $sig['lcp'] ), God_Seo_Growth_Tracker::rate( 'lcp', $sig['lcp'] ) );

		$alerts = self::alerts();
		if ( $alerts ) {
			$r->checks( 'هشدارهای پایش سلامت (مقایسه با هفته قبل)', $alerts );
		}
		$focus = $scores['foundation'] < 80 ? 'foundation' : ( $scores['growth'] < 70 ? 'growth' : 'operation' );
		$names = array(
			'foundation' => 'پایه',
			'growth'     => 'رشد',
			'operation'  => 'عملیات',
		);
		$r->note( 'تمرکز پیشنهادی این هفته: مرحله «' . $names[ $focus ] . '»', 'foundation' === $focus ? 'تا زمانی که زیرساخت (ایندکس، سرعت، داده سرچ کنسول، اسکیما) کامل نشده، تولید محتوا و لینک‌سازی بازده کامل ندارد.' : ( 'growth' === $focus ? 'زیرساخت آماده است؛ تمرکز روی نقشه کلمات، محتوای محصولات، CTR و لینک‌سازی داخلی/خارجی.' : 'رشد در جریان است؛ با پایش هفتگی افت‌ها، خطاها، Web Vitals و دیده‌شدن در AI را زود تشخیص دهید.' ), 'info' );
		$r->checks( 'مرحله ۱ — پایه (Foundation): زیرساخت فنی و داده', $stages['foundation'], 'بدون پایه درست، رشد پایدار نیست.' );
		$r->checks( 'مرحله ۲ — رشد (Growth): محتوا، کلمات، لینک و GEO', $stages['growth'] );
		$r->checks( 'مرحله ۳ — عملیات (Operation): پایش و نگهداری مستمر', $stages['operation'] );

		$snaps = get_option( 'god_seo_growth_snapshots', array() );
		if ( is_array( $snaps ) && $snaps ) {
			$bars = array();
			foreach ( array_slice( $snaps, -14 ) as $s ) {
				$bars[] = array(
					'label' => wp_date( 'm/d', $s['time'] ),
					'value' => (int) $s['organic_7d'],
					'tone'  => 'brand',
				);
			}
			$r->bars( 'روند ورودی ارگانیک ۷ روزه (اسنپ‌شات روزانه)', $bars, 'ورودی' );
		}
		$r->actions(
			array(
				array(
					'label'  => 'ثبت اسنپ‌شات سلامت همین حالا',
					'action' => 'snapshot',
				),
			)
		);
		return $r->to_array();
	}

	/**
	 * Settings screen.
	 *
	 * @return array
	 */
	public static function report_settings() {
		$s = God_Seo_Growth_Data::settings();
		$r = new God_Seo_Growth_Report( 'تنظیمات هاب رشد', 'GOD Statistics، کلیدهای API و ترجیحات تحلیل.' );
		$buffer = God_Seo_Growth_Tracker::buffer_dir() . 'buffer.php';
		$r->kpi( 'GOD Statistics', God_Seo_Growth_Loader::module_on( 'growth-tracker' ) ? 'فعال' : 'غیرفعال', God_Seo_Growth_Loader::module_on( 'growth-tracker' ) ? 'good' : 'warn' );
		$r->kpi( 'بافر در انتظار تجمیع', file_exists( $buffer ) ? God_Seo_Growth_Http::kb( filesize( $buffer ) ) : "\u{2066}0 KB\u{2069}" );
		$r->kpi( 'زمان‌بندی تجمیع', wp_next_scheduled( 'god_seo_growth_aggregate' ) ? 'هر ۵ دقیقه' : 'تنظیم نشده', wp_next_scheduled( 'god_seo_growth_aggregate' ) ? 'good' : 'bad' );
		$r->form(
			'GOD Statistics: ثبت آمار و Web Vitals',
			'settings_save',
			array(
				array(
					'name'  => 'track_sample',
					'label' => 'درصد ثبت بازدیدها (۱-۱۰۰؛ برای سایت‌های خیلی پربازدید کمتر کنید)',
					'type'  => 'number',
					'value' => $s['track_sample'],
				),
				array(
					'name'  => 'vitals_sample',
					'label' => 'درصد نمونه‌برداری Core Web Vitals (۰ = خاموش)',
					'type'  => 'number',
					'value' => $s['vitals_sample'],
				),
				array(
					'name'  => 'track_logged_in',
					'label' => 'ثبت بازدید کاربران واردشده (به‌جز مدیران)',
					'type'  => 'checkbox',
					'value' => $s['track_logged_in'],
				),
				array(
					'name'  => 'stats_exclude_roles',
					'label' => 'نقش‌های کاربری که شمرده نشوند (با کاما)',
					'type'  => 'text',
					'value' => $s['stats_exclude_roles'],
				),
				array(
					'name'        => 'stats_exclude_ips',
					'label'       => 'IPهای مستثنا (دفتر/توسعه‌دهنده؛ پیشوند هم مجاز است، فقط مقایسه می‌شود و ذخیره نمی‌شود)',
					'type'        => 'textarea',
					'value'       => $s['stats_exclude_ips'],
					'placeholder' => "185.120.
5.160.10.20",
				),
				array(
					'name'  => 'stats_cookieless',
					'label' => 'حالت سخت‌گیرانه بدون کوکی (انتساب سفارش به سئو غیرفعال می‌شود)',
					'type'  => 'checkbox',
					'value' => $s['stats_cookieless'],
				),
				array(
					'name'  => 'stats_email',
					'label' => 'ارسال گزارش هفتگی به ایمیل مدیر (شنبه‌ها)',
					'type'  => 'checkbox',
					'value' => $s['stats_email'],
				),
				array(
					'name'  => 'retention_days',
					'label' => 'مدت نگهداری داده ترافیک (روز)',
					'type'  => 'number',
					'value' => $s['retention_days'],
				),
				array(
					'name'  => 'ctr_min_impr',
					'label' => 'حداقل نمایش برای تحلیل CTR',
					'type'  => 'number',
					'value' => $s['ctr_min_impr'],
				),
				array(
					'name'  => 'brand_terms',
					'label' => 'نام‌های برند (برای تحلیل انکرتکست؛ با کاما)',
					'type'  => 'text',
					'value' => $s['brand_terms'],
				),
				array(
					'name'  => 'psi_api_key',
					'label' => 'کلید Google PageSpeed Insights API (اختیاری)',
					'type'  => 'text',
					'value' => $s['psi_api_key'],
				),
			),
			'ذخیره تنظیمات',
			'GOD Statistics هیچ داده شخصی (IP، شناسه کاربر، اثر انگشت) ذخیره نمی‌کند؛ فقط شمارش تجمیعی روزانه. بازدیدکننده/جلسه با localStorage خود مرورگر تشخیص داده می‌شود و یک کوکی منبع ورود (۳۰ روز) فقط برای انتساب سفارش ووکامرس استفاده می‌شود که قابل خاموش کردن است.'
		);
		$r->actions(
			array(
				array(
					'label'  => 'تجمیع فوری بافر ردیاب',
					'action' => 'aggregate_now',
				),
				array(
					'label'  => 'پاک کردن کش گزارش‌ها',
					'action' => 'flush_cache',
				),
				array(
					'label'   => 'حذف داده سرچ کنسول',
					'action'  => 'gsc_clear',
					'confirm' => 'همه داده‌های واردشده سرچ کنسول حذف شود؟',
				),
			)
		);
		return $r->to_array();
	}
}
