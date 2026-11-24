<?php
/**
 * Speed Doctor: prioritized speed & Core Web Vitals diagnostics framed by
 * CX / UX / UI impact, with one-click fixes wired into GOD Rocket.
 *
 * Priorities (as requested):
 *  very high: mobile test, LCP & TTFB, bottleneck detection
 *  very high: correct page cache setup
 *  very high: hero banner & product images
 *  high:      server, PHP & OPcache
 *  high:      unused / heavy JavaScript & CSS
 *  high:      Redis & database queries
 *  medium:    fonts & CDN
 *  medium:    HPOS & background jobs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Speed_Doctor {

	/**
	 * Key URLs to measure.
	 *
	 * @return array label => url
	 */
	public static function key_urls() {
		$urls = array( 'صفحه اصلی' => home_url( '/' ) );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$urls['فروشگاه'] = wc_get_page_permalink( 'shop' );
			$top             = get_posts(
				array(
					'post_type'      => 'product',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery
					'orderby'        => 'meta_value_num',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);
			if ( $top ) {
				$urls['محصول پرفروش'] = get_permalink( $top[0] );
			}
			$cat = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'number'     => 1,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'hide_empty' => true,
				)
			);
			if ( is_array( $cat ) && $cat ) {
				$link = get_term_link( $cat[0] );
				if ( ! is_wp_error( $link ) ) {
					$urls['دسته محصول'] = $link;
				}
			}
		}
		$post = get_posts(
			array(
				'post_type'      => 'post',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $post ) {
			$urls['آخرین مقاله'] = get_permalink( $post[0] );
		}
		return array_filter( $urls );
	}

	/**
	 * Build the full Speed Doctor report.
	 *
	 * @return array
	 */
	public static function report() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore
		}
		$r     = new God_Seo_Growth_Report( 'سیستم آنالیز و بهینه‌ساز سرعت (Speed Doctor – CX / UX / UI)', 'تست موبایل، TTFB و LCP، تشخیص گلوگاه و چک‌لیست اولویت‌دار سرعت با اصلاح یک‌کلیکی در GOD Rocket. CX = تجربه مشتری (خرید/پرداخت)، UX = تعامل (INP/CLS)، UI = نمایش (LCP/تصاویر/فونت).' );
		$speed = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_settings() : array();

		/* ---------- Real-user vitals ---------- */
		$rum  = God_Seo_Growth_Tracker::vitals_p75( 28, 'mobile' );
		$site = $rum['site'];
		foreach ( array( 'lcp' => 'LCP موبایل (p75 کاربران واقعی)', 'inp' => 'INP موبایل', 'cls' => 'CLS موبایل', 'ttfb' => 'TTFB موبایل' ) as $m => $label ) {
			$val = isset( $site[ $m ] ) ? $site[ $m ] : null;
			$r->kpi( $label, God_Seo_Growth_Tracker::fmt( $m, $val ), God_Seo_Growth_Tracker::rate( $m, $val ), ! empty( $site['n'] ) ? $site['n'] . ' نمونه' : 'در انتظار داده ردیاب' );
		}

		/* ---------- 1. Mobile test, TTFB, LCP & bottleneck ---------- */
		$lab      = array();
		$checks1  = array();
		$home_res = null;
		foreach ( self::key_urls() as $label => $url ) {
			$warm   = God_Seo_Growth_Http::fetch( $url, array( 'mobile' => true, 'timeout' => 20 ) );
			$warm   = God_Seo_Growth_Http::fetch( $url, array( 'mobile' => true, 'timeout' => 20 ) ); // Second hit should be served from cache.
			$origin = God_Seo_Growth_Http::fetch( $url, array( 'mobile' => true, 'timeout' => 25, 'bypass_cache' => true ) );
			if ( 'صفحه اصلی' === $label ) {
				$home_res = $warm;
			}
			$cache = isset( $warm['headers']['x-god-rocket-cache'] ) ? $warm['headers']['x-god-rocket-cache'] : ( isset( $warm['headers']['cf-cache-status'] ) ? 'CDN ' . $warm['headers']['cf-cache-status'] : ( isset( $warm['headers']['x-cache'] ) ? $warm['headers']['x-cache'] : '—' ) );
			$path  = God_Seo_Growth_Data::url_path( $url );
			$prum  = null;
			foreach ( $rum['pages'] as $pg ) {
				if ( $pg['path'] === $path ) {
					$prum = $pg;
					break;
				}
			}
			$ttfb_ok    = ! isset( $warm['ttfb_available'] ) || $warm['ttfb_available'];
			$origin_ok  = ! empty( $origin['ok'] );
			$origin_val = $origin_ok ? (int) $origin['ttfb'] : null;
			if ( ! $warm['ok'] ) {
				$bottleneck = God_Seo_Growth_Report::badge( 'دریافت نشد: ' . $warm['error'], 'bad' );
			} elseif ( ! $ttfb_ok ) {
				$bottleneck = God_Seo_Growth_Report::badge( 'TTFB بدون cURL قابل اندازه‌گیری نیست', 'warn' );
			} elseif ( ! $origin_ok ) {
				$bottleneck = God_Seo_Growth_Report::badge( 'تست بدون کش ناموفق: ' . ( isset( $origin['error'] ) ? $origin['error'] : 'خطا' ), 'warn' );
			} else {
				$bottleneck = self::bottleneck( $warm['ttfb'], $origin['ttfb'], $prum );
			}
			$lab[]      = array(
				'page'   => God_Seo_Growth_Report::link( $label, $url ),
				'status' => $warm['status'],
				'cached' => $ttfb_ok ? God_Seo_Growth_Report::badge( $warm['ttfb'] . 'ms', $warm['ttfb'] <= 300 ? 'good' : ( $warm['ttfb'] <= 800 ? 'warn' : 'bad' ) ) : '—',
				'origin' => ( $ttfb_ok && $origin_ok ) ? God_Seo_Growth_Report::badge( $origin_val . 'ms', $origin_val <= 600 ? 'good' : ( $origin_val <= 1200 ? 'warn' : 'bad' ) ) : '—',
				'cache'  => $cache,
				'size'   => God_Seo_Growth_Http::kb( $warm['size'] ),
				'lcp'    => $prum && null !== $prum['lcp'] ? God_Seo_Growth_Report::badge( God_Seo_Growth_Tracker::fmt( 'lcp', $prum['lcp'] ), God_Seo_Growth_Tracker::rate( 'lcp', $prum['lcp'] ) ) : '—',
				'diag'   => $bottleneck,
			);
		}
		$r->table(
			'۱. تست موبایل، TTFB و LCP صفحات کلیدی + تشخیص گلوگاه',
			array(
				'page'   => 'صفحه',
				'status' => 'کد',
				'cached' => 'TTFB با کش',
				'origin' => 'TTFB بدون کش (سرور)',
				'cache'  => 'وضعیت کش',
				'size'   => 'حجم انتقال',
				'lcp'    => 'LCP واقعی',
				'diag'   => 'گلوگاه',
			),
			$lab,
			'',
			'TTFB با کش هدف < ۲۰۰ms و بدون کش < ۶۰۰ms. ستون LCP از کاربران واقعی موبایل (GOD Statistics) است.'
		);

		$psi = get_option( 'god_seo_growth_psi', array() );
		$s   = God_Seo_Growth_Data::settings();
		if ( ! empty( $psi['time'] ) ) {
			$checks1[] = God_Seo_Growth_Report::check( $psi['score'] >= 90 ? 'pass' : ( $psi['score'] >= 50 ? 'warn' : 'fail' ), 'PageSpeed موبایل (Lighthouse)', 'امتیاز ' . $psi['score'] . ' — LCP ' . $psi['lcp'] . '، CLS ' . $psi['cls'] . '، TBT ' . $psi['tbt'] . ( $psi['field'] ? ' | داده واقعی CrUX: ' . $psi['field'] : '' ), $psi['opps'] ? 'فرصت‌های اصلی: ' . $psi['opps'] : '', array( 'priority' => 'very_high', 'tags' => array( 'UI', 'UX' ) ) );
		}
		$rum_lcp = isset( $site['lcp'] ) ? $site['lcp'] : null;
		if ( null !== $rum_lcp ) {
			$checks1[] = God_Seo_Growth_Report::check( 'good' === God_Seo_Growth_Tracker::rate( 'lcp', $rum_lcp ) ? 'pass' : ( 'warn' === God_Seo_Growth_Tracker::rate( 'lcp', $rum_lcp ) ? 'warn' : 'fail' ), 'LCP موبایل کاربران واقعی', 'p75 = ' . God_Seo_Growth_Tracker::fmt( 'lcp', $rum_lcp ), 'زیر ۲.۵ ثانیه: تصویر بنر سبک + preload + کش + حذف CSS/JS مسدودکننده.', array( 'priority' => 'very_high', 'tags' => array( 'UI' ) ) );
		}
		$r->checks( 'نتیجه تست موبایل', $checks1 ? $checks1 : array( God_Seo_Growth_Report::check( 'info', 'تست آزمایشگاهی Lighthouse', 'برای تست PageSpeed موبایل، کلید API گوگل را در تنظیمات وارد و «اجرای PageSpeed» را بزنید.', '' ) ) );
		$r->actions(
			array(
				array(
					'label'   => 'اجرای PageSpeed موبایل (صفحه اصلی)',
					'action'  => 'psi_run',
					'primary' => true,
				),
			)
		);

		$all = array();

		/* ---------- 2. Page cache ---------- */
		$c   = array();
		$P   = function ( $p, $tags ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$rocket_on = god_seo()->modules->is_active( 'wp-rocket' );
		$cache_on  = $rocket_on && ! empty( $speed['enable_page_cache'] );
		$conflicts = self::cache_conflicts();
		$c[] = God_Seo_Growth_Report::check( $cache_on || $conflicts ? 'pass' : 'fail', 'کش صفحه فعال', $cache_on ? 'کش صفحه GOD Rocket فعال است.' : ( $conflicts ? 'کش توسط ' . implode( '، ', $conflicts ) . ' انجام می‌شود.' : 'هیچ کش صفحه‌ای فعال نیست؛ هر بازدید کل وردپرس را اجرا می‌کند.' ), 'کش صفحه را فعال کنید.', array_merge( $P( 'very_high', array( 'CX', 'UI' ) ), $cache_on || $conflicts ? array() : array( 'action' => array( 'label' => 'فعال‌سازی کش', 'action' => 'speed_fix', 'args' => array( 'fix' => 'enable_cache' ) ) ) ) );
		if ( $cache_on && $conflicts ) {
			$c[] = God_Seo_Growth_Report::check( 'fail', 'تداخل افزونه‌های کش', 'هم‌زمان فعال: GOD Rocket + ' . implode( '، ', $conflicts ), 'فقط یک سیستم کش صفحه نگه دارید؛ کش دوگانه باعث محتوای قدیمی و خطا می‌شود.', $P( 'very_high', array( 'CX' ) ) );
		}
		if ( $home_res ) {
			$hit = isset( $home_res['headers']['x-god-rocket-cache'] ) && 'HIT' === strtoupper( $home_res['headers']['x-god-rocket-cache'] );
			$cdn = isset( $home_res['headers']['cf-cache-status'] ) && 'HIT' === strtoupper( $home_res['headers']['cf-cache-status'] );
			$c[] = God_Seo_Growth_Report::check( $hit || $cdn ? 'pass' : ( $cache_on ? 'warn' : 'fail' ), 'آزمون HIT کش صفحه اصلی', $hit || $cdn ? 'درخواست دوم از کش سرو شد (HIT).' : 'درخواست دوم از کش سرو نشد (MISS). اگر صفحه پارامتر/کوکی خاص دارد یا تازه پاک شده، دوباره تست کنید.', 'مسیرهای استثنا و کوکی‌های استثنا را بررسی و پیش‌بارگذاری کش را اجرا کنید.', array_merge( $P( 'very_high', array( 'UI' ) ), $hit || $cdn ? array() : array( 'action' => array( 'label' => 'پاکسازی و تست کش', 'action' => 'speed_fix', 'args' => array( 'fix' => 'purge_cache' ) ) ) ) );
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$ex      = (string) ( isset( $speed['exclude_cache_uris'] ) ? $speed['exclude_cache_uris'] : '' );
			$missing = array();
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $pg ) {
				$path = untrailingslashit( God_Seo_Growth_Data::url_path( wc_get_page_permalink( $pg ) ) );
				if ( '' !== $path && false === stripos( $ex, $path ) ) {
					$missing[] = rawurldecode( $path );
				}
			}
			$c[] = God_Seo_Growth_Report::check( $missing ? 'warn' : 'pass', 'استثنای صفحات سبد، پرداخت و حساب کاربری', $missing ? 'در لیست استثنا نیستند: ' . implode( '، ', $missing ) . ' (موتور این صفحات را با تابع ووکامرس هم رد می‌کند، اما CDN/کش سرور نیاز به مسیر دارد).' : 'همه صفحات پویا استثنا شده‌اند.', 'مسیرها را به لیست Never Cache اضافه کنید.', array_merge( $P( 'high', array( 'CX' ) ), $missing ? array( 'action' => array( 'label' => 'افزودن استثناها', 'action' => 'speed_fix', 'args' => array( 'fix' => 'wc_exclusions' ) ) ) : array() ) );
		}
		$life = isset( $speed['cache_lifespan_hours'] ) ? (int) $speed['cache_lifespan_hours'] : 10;
		$c[]  = God_Seo_Growth_Report::check( $life >= 6 && $life <= 48 ? 'pass' : 'warn', 'طول عمر کش', $life . ' ساعت', 'بین ۸ تا ۲۴ ساعت مناسب است (فروشگاه پرتغییر: ۸ ساعت).', $P( 'medium', array( 'CX' ) ) );
		$c[]  = God_Seo_Growth_Report::check( ! empty( $speed['cache_mobile'] ) ? 'pass' : 'warn', 'کش جداگانه موبایل', ! empty( $speed['cache_mobile'] ) ? 'فعال' : 'غیرفعال', 'اگر قالب برای موبایل HTML متفاوت می‌سازد، کش موبایل جدا لازم است.', array_merge( $P( 'medium', array( 'UI' ) ), empty( $speed['cache_mobile'] ) ? array( 'action' => array( 'label' => 'فعال‌سازی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'mobile_cache' ) ) ) : array() ) );
		$c[]  = God_Seo_Growth_Report::check( defined( 'WP_CACHE' ) && WP_CACHE ? 'pass' : 'info', 'ثابت WP_CACHE', defined( 'WP_CACHE' ) && WP_CACHE ? 'true' : 'تعریف نشده (برای کش مبتنی بر advanced-cache.php لازم است؛ GOD Rocket بدون آن هم کار می‌کند).', '', $P( 'low', array() ) );
		$r->checks( '۲. تنظیم صحیح کش صفحه (اولویت خیلی بالا)', $c );
		$all = array_merge( $all, $c );

		/* ---------- 3. Hero banner & product images ---------- */
		$c = self::image_checks( $home_res, $speed );
		$r->checks( '۳. بهینه‌سازی بنر اصلی و تصاویر محصول (اولویت خیلی بالا)', $c );
		$all = array_merge( $all, $c );

		/* ---------- 4. Server, PHP, OPcache ---------- */
		$c = self::server_checks( $home_res );
		$r->checks( '۴. عملکرد سرور، PHP و OPcache (اولویت بالا)', $c );
		$all = array_merge( $all, $c );

		/* ---------- 5. JS & CSS ---------- */
		list( $c, $assets ) = self::asset_checks( $home_res, $speed );
		$r->checks( '۵. حذف یا اصلاح JavaScript و CSS اضافی (اولویت بالا)', $c );
		$r->table(
			'فایل‌های JS/CSS صفحه اصلی (سنگین‌ترین‌ها)',
			array(
				'handle' => 'شناسه (Handle)',
				'type'   => 'نوع',
				'size'   => 'حجم',
				'where'  => 'مبدا',
				'tip'    => 'پیشنهاد',
			),
			$assets,
			'فایلی شناسایی نشد.',
			'با دکمه «قانون مدیریت فایل» بارگذاری یک فایل را فقط به صفحات لازم محدود کنید (بدون ویرایش کد قالب).',
			array(
				array(
					'label'  => 'قانون مدیریت فایل',
					'action' => 'asset_rule_quick',
				),
			)
		);
		$all = array_merge( $all, $c );

		/* ---------- 6. Redis & database ---------- */
		$c = self::db_checks();
		$r->checks( '۶. Redis، کش آبجکت و کوئری‌های دیتابیس (اولویت بالا)', $c );
		$all = array_merge( $all, $c );

		/* ---------- 7. Fonts & CDN ---------- */
		$c = self::font_cdn_checks( $home_res, $speed );
		$r->checks( '۷. بهینه‌سازی فونت و CDN (اولویت متوسط)', $c );
		$all = array_merge( $all, $c );

		/* ---------- 8. HPOS & background ---------- */
		$c = self::background_checks( $speed );
		$r->checks( '۸. HPOS و عملیات پس‌زمینه (اولویت متوسط)', $c );
		$all = array_merge( $all, $c );

		/* ---------- CX / UX / UI scores ---------- */
		foreach ( array( 'CX' => 'امتیاز CX (تجربه خرید)', 'UX' => 'امتیاز UX (تعامل)', 'UI' => 'امتیاز UI (نمایش)' ) as $tag => $label ) {
			$items = array_filter(
				$all,
				function ( $i ) use ( $tag ) {
					return in_array( $tag, (array) $i['tags'], true );
				}
			);
			$score = God_Seo_Growth_Report::score_items( $items );
			$r->kpi( $label, null === $score ? '—' : $score . '/100', null === $score ? 'neutral' : ( $score >= 80 ? 'good' : ( $score >= 50 ? 'warn' : 'bad' ) ) );
		}

		/* ---------- RUM pages + UX/UI suggestions ---------- */
		$rows = array();
		foreach ( array_slice( $rum['pages'], 0, 25 ) as $pg ) {
			$tips = array();
			if ( 'good' !== God_Seo_Growth_Tracker::rate( 'lcp', $pg['lcp'] ) && null !== $pg['lcp'] ) {
				$tips[] = ( null !== $pg['ttfb'] && $pg['ttfb'] > 1000 ) ? 'LCP: اول TTFB (کش/سرور)' : 'LCP: تصویر بالای صفحه را سبک و preload کنید';
			}
			if ( null !== $pg['inp'] && 'good' !== God_Seo_Growth_Tracker::rate( 'inp', $pg['inp'] ) ) {
				$tips[] = 'INP: JS سنگین/اسلایدر/چت را Delay کنید';
			}
			if ( null !== $pg['cls'] && 'good' !== God_Seo_Growth_Tracker::rate( 'cls', $pg['cls'] ) ) {
				$tips[] = 'CLS: ابعاد تصاویر/بنرها و فونت';
			}
			$pid    = God_Seo_Growth_Data::path_to_post_id( $pg['path'] );
			$rows[] = array(
				'page' => God_Seo_Growth_Report::link( $pid ? get_the_title( $pid ) : rawurldecode( $pg['path'] ), home_url( $pg['path'] ) ),
				'n'    => $pg['n'],
				'lcp'  => God_Seo_Growth_Report::badge( God_Seo_Growth_Tracker::fmt( 'lcp', $pg['lcp'] ), God_Seo_Growth_Tracker::rate( 'lcp', $pg['lcp'] ) ),
				'inp'  => God_Seo_Growth_Report::badge( God_Seo_Growth_Tracker::fmt( 'inp', $pg['inp'] ), God_Seo_Growth_Tracker::rate( 'inp', $pg['inp'] ) ),
				'cls'  => God_Seo_Growth_Report::badge( God_Seo_Growth_Tracker::fmt( 'cls', $pg['cls'] ), God_Seo_Growth_Tracker::rate( 'cls', $pg['cls'] ) ),
				'ttfb' => God_Seo_Growth_Report::badge( God_Seo_Growth_Tracker::fmt( 'ttfb', $pg['ttfb'] ), God_Seo_Growth_Tracker::rate( 'ttfb', $pg['ttfb'] ) ),
				'tips' => $tips ? implode( ' • ', $tips ) : '✓',
			);
		}
		$r->table(
			'Core Web Vitals کاربران واقعی موبایل (p75، ۲۸ روز) + پیشنهاد UX/UI',
			array(
				'page' => 'صفحه',
				'n'    => 'نمونه',
				'lcp'  => 'LCP',
				'inp'  => 'INP',
				'cls'  => 'CLS',
				'ttfb' => 'TTFB',
				'tips' => 'پیشنهاد',
			),
			$rows,
			'هنوز داده Web Vitals ثبت نشده (ماژول GOD Statistics را فعال نگه دارید).'
		);
		$r->set_score( (int) God_Seo_Growth_Report::score_items( $all ) );
		return $r->to_array();
	}

	/**
	 * Diagnose the main bottleneck for a page.
	 *
	 * @param int        $cached Cached TTFB.
	 * @param int        $origin Origin TTFB.
	 * @param array|null $rum    RUM row.
	 * @return array badge
	 */
	private static function bottleneck( $cached, $origin, $rum ) {
		if ( $origin > 1500 ) {
			return God_Seo_Growth_Report::badge( 'سرور/PHP/دیتابیس کند', 'bad' );
		}
		if ( $cached > 600 ) {
			return God_Seo_Growth_Report::badge( 'کش کار نمی‌کند یا هاست/شبکه کند', 'bad' );
		}
		if ( $rum && null !== $rum['lcp'] && $rum['lcp'] > 2500 ) {
			$render = $rum['lcp'] - (int) $rum['ttfb'];
			return God_Seo_Growth_Report::badge( $render > 1800 ? 'رندر: تصویر/فونت/CSS مسدودکننده' : 'TTFB کاربران واقعی (CDN/شبکه)', 'warn' );
		}
		if ( $rum && null !== $rum['inp'] && $rum['inp'] > 200 ) {
			return God_Seo_Growth_Report::badge( 'جاوااسکریپت سنگین (INP)', 'warn' );
		}
		if ( $origin > 800 ) {
			return God_Seo_Growth_Report::badge( 'سرور بدون کش کند (روی صفحات پویا اثر دارد)', 'warn' );
		}
		return God_Seo_Growth_Report::badge( 'بدون گلوگاه جدی', 'good' );
	}

	/**
	 * Active third-party page-cache plugins.
	 *
	 * @return array
	 */
	public static function cache_conflicts() {
		$out = array();
		$map = array(
			'WP_ROCKET_VERSION'   => 'WP Rocket',
			'LSCWP_V'             => 'LiteSpeed Cache',
			'W3TC'                => 'W3 Total Cache',
			'WPFC_WP_CONTENT_DIR' => 'WP Fastest Cache',
			'CE_VERSION'          => 'Cache Enabler',
			'BREEZE_VERSION'      => 'Breeze',
			'SWCFPC_PLUGIN_PATH'  => 'Super Page Cache',
		);
		foreach ( $map as $const => $name ) {
			if ( defined( $const ) ) {
				$out[] = $name;
			}
		}
		if ( function_exists( 'wp_cache_phase2' ) ) {
			$out[] = 'WP Super Cache';
		}
		return $out;
	}

	/**
	 * Hero & product image checks.
	 *
	 * @param array|null $home  Home fetch result.
	 * @param array      $speed Speed settings.
	 * @return array
	 */
	private static function image_checks( $home, $speed ) {
		global $wpdb;
		$c = array();
		$P = function ( $p, $tags = array( 'UI' ) ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$doc = $home && $home['ok'] ? God_Seo_Growth_Http::dom( $home['body'] ) : null;
		if ( $doc ) {
			$xp    = new DOMXPath( $doc );
			$first = $xp->query( '//body//img' )->item( 0 );
			if ( $first ) {
				$raw_src     = trim( (string) $first->getAttribute( 'src' ) );
				$data_src    = trim( (string) ( $first->getAttribute( 'data-src' ) ? $first->getAttribute( 'data-src' ) : $first->getAttribute( 'data-lazy-src' ) ) );
				$placeholder = ( '' === $raw_src || 0 === strpos( $raw_src, 'data:' ) );
				$src         = ( $placeholder && '' !== $data_src ) ? $data_src : $raw_src;
				$src         = WP_Http::make_absolute_url( $src, home_url( '/' ) );
				$head        = ( '' !== $src && 0 !== strpos( $src, 'data:' ) ) ? God_Seo_Growth_Http::head_many( array( $src ) ) : array();
				$size        = isset( $head[ $src ] ) ? $head[ $src ]['bytes'] : 0;
				$lazy        = 'lazy' === strtolower( $first->getAttribute( 'loading' ) ) || ( $placeholder && '' !== $data_src );
				$prio = 'high' === strtolower( $first->getAttribute( 'fetchpriority' ) );
				$pre  = $xp->query( '//link[@rel="preload"][@as="image"]' )->length;
				$fmt  = preg_match( '/\.(webp|avif)(\?|$)/i', $src ) ? 'مدرن' : strtoupper( pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
				$c[]  = God_Seo_Growth_Report::check( $size && $size <= 200 * KB_IN_BYTES ? 'pass' : ( $size ? 'fail' : 'info' ), 'حجم تصویر بنر/اولین تصویر صفحه اصلی', ( $size ? God_Seo_Growth_Http::kb( $size ) : 'نامشخص' ) . ' — فرمت ' . $fmt . ' — ' . basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ), 'بنر دسکتاپ حداکثر ۲۰۰KB (WebP/AVIF، عرض ۱۹۲۰) و نسخه موبایل جدا ۷۶۸px زیر ۸۰KB با srcset.', $P( 'very_high' ) );
				$c[]  = God_Seo_Growth_Report::check( $lazy ? 'fail' : 'pass', 'Lazy-load روی تصویر بنر', $lazy ? 'تصویر بنر lazy است و LCP را چند صد میلی‌ثانیه عقب می‌اندازد.' : 'تصویر بنر lazy نیست.', 'loading="lazy" را از اسلایدر/بنر اول حذف کنید (در تنظیمات اسلایدر یا قالب).', $P( 'very_high' ) );
				$c[]  = God_Seo_Growth_Report::check( $prio || $pre ? 'pass' : 'warn', 'اولویت بارگذاری بنر (fetchpriority / preload)', $prio ? 'fetchpriority="high" دارد.' : ( $pre ? 'preload تصویر وجود دارد.' : 'اولویت بالا تعیین نشده.' ), 'fetchpriority="high" یا <link rel="preload" as="image"> برای بنر (اسنیپت «Preload تصویر LCP»).', array_merge( $P( 'high' ), ! empty( $speed['lcp_fetchpriority_high'] ) ? array() : array( 'action' => array( 'label' => 'فعال‌سازی LCP Boost', 'action' => 'speed_fix', 'args' => array( 'fix' => 'lcp' ) ) ) ) );
				$c[]  = God_Seo_Growth_Report::check( $first->getAttribute( 'srcset' ) ? 'pass' : 'warn', 'srcset ریسپانسیو برای بنر', $first->getAttribute( 'srcset' ) ? 'دارد' : 'ندارد؛ موبایل همان تصویر بزرگ دسکتاپ را دانلود می‌کند.', 'از تصویر وردپرسی (wp_get_attachment_image) یا picture با نسخه موبایل استفاده کنید.', $P( 'high' ) );
			}
			if ( $xp->query( '//*[contains(@class,"swiper") or contains(@class,"slick") or contains(@class,"owl-carousel") or contains(@class,"rev_slider")]' )->length ) {
				$c[] = God_Seo_Growth_Report::check( 'warn', 'اسلایدر در بالای صفحه', 'اسلایدر شناسایی شد؛ اسلایدرها معمولاً LCP و INP را بدتر می‌کنند.', 'به‌جای اسلایدر یک بنر ثابت سبک استفاده کنید یا اسلاید اول را بدون JS رندر کنید.', $P( 'high', array( 'UI', 'UX' ) ) );
			}
		}
		if ( post_type_exists( 'product' ) ) {
			$thumbs = $wpdb->get_col( "SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_thumbnail_id' AND p.post_type = 'product' AND p.post_status = 'publish' LIMIT 300" ); // phpcs:ignore
			if ( ! empty( $thumbs ) ) {
				update_meta_cache( 'post', array_filter( array_map( 'intval', $thumbs ) ) );
			}
			$heavy  = 0;
			foreach ( $thumbs as $tid ) {
				$file = get_attached_file( (int) $tid );
				if ( $file && file_exists( $file ) && filesize( $file ) > 150 * KB_IN_BYTES ) {
					$heavy++;
				}
			}
			$c[] = God_Seo_Growth_Report::check( $heavy / max( 1, count( $thumbs ) ) < 0.1 ? 'pass' : 'fail', 'حجم تصاویر محصول', $heavy . ' از ' . count( $thumbs ) . ' تصویر شاخص محصول بالای ۱۵۰KB هستند.', 'تصاویر محصول را ۱۲۰۰px، WebP و زیر ۱۰۰KB آپلود کنید؛ با افزونه فشرده‌ساز دسته‌جمعی بهینه کنید.', $P( 'very_high', array( 'UI', 'CX' ) ) );
			$single = (int) get_option( 'woocommerce_single_image_width', 600 );
			$c[]    = God_Seo_Growth_Report::check( $single <= 900 ? 'pass' : 'warn', 'اندازه تصویر صفحه محصول ووکامرس', $single . 'px', 'عرض ۶۰۰ تا ۸۰۰px برای تصویر اصلی محصول کافی است (سفارشی‌ساز > ووکامرس > تصاویر محصول).', $P( 'medium' ) );
		}
		$c[] = God_Seo_Growth_Report::check( ! empty( $speed['add_missing_dims'] ) ? 'pass' : 'warn', 'ابعاد صریح تصاویر (CLS)', ! empty( $speed['add_missing_dims'] ) ? 'افزودن خودکار width/height فعال است.' : 'غیرفعال', 'جلوگیری از جابه‌جایی صفحه هنگام بارگذاری تصاویر.', array_merge( $P( 'high', array( 'UX', 'UI' ) ), empty( $speed['add_missing_dims'] ) ? array( 'action' => array( 'label' => 'فعال‌سازی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'dims' ) ) ) : array() ) );
		$c[] = God_Seo_Growth_Report::check( ! empty( $speed['webp_replace'] ) ? 'pass' : 'warn', 'جایگزینی خودکار WebP', ! empty( $speed['webp_replace'] ) ? 'فعال' : 'غیرفعال', 'اگر نسخه .webp تصاویر وجود دارد، GOD Rocket آن را جایگزین می‌کند.', $P( 'medium' ) );
		return $c;
	}

	/**
	 * Server / PHP / OPcache checks.
	 *
	 * @param array|null $home Home fetch.
	 * @return array
	 */
	private static function server_checks( $home ) {
		global $wpdb;
		$c   = array();
		$P   = function ( $p, $tags = array( 'CX' ) ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$php = PHP_VERSION;
		$c[] = God_Seo_Growth_Report::check( version_compare( $php, '8.1', '>=' ) ? 'pass' : ( version_compare( $php, '7.4', '>=' ) ? 'warn' : 'fail' ), 'نسخه PHP', $php, 'PHP 8.2 یا 8.3 تا ۳۰٪ سریع‌تر از 7.4 است؛ از هاست بخواهید ارتقا دهد.', $P( 'high' ) );

		$op_enabled = function_exists( 'opcache_get_status' ) && filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN );
		$status     = $op_enabled ? @opcache_get_status( false ) : false; // phpcs:ignore
		if ( ! $op_enabled || ! is_array( $status ) ) {
			$c[] = God_Seo_Growth_Report::check( function_exists( 'opcache_get_status' ) ? 'warn' : 'fail', 'OPcache', function_exists( 'opcache_get_status' ) ? 'OPcache نصب است اما وضعیت آن قابل خواندن نیست یا غیرفعال است.' : 'OPcache نصب نیست؛ PHP هر بار کدها را از نو کامپایل می‌کند.', 'opcache.enable=1 را در php.ini فعال کنید (از هاست بخواهید).', $P( 'very_high' ) );
		} else {
			$mem   = isset( $status['memory_usage'] ) ? $status['memory_usage'] : array();
			$stats = isset( $status['opcache_statistics'] ) ? $status['opcache_statistics'] : array();
			$used  = isset( $mem['used_memory'] ) ? $mem['used_memory'] : 0;
			$free  = isset( $mem['free_memory'] ) ? $mem['free_memory'] : 0;
			$hit   = isset( $stats['opcache_hit_rate'] ) ? round( $stats['opcache_hit_rate'], 1 ) : 0;
			$full  = ! empty( $status['cache_full'] );
			$keys  = isset( $stats['num_cached_keys'] ) ? $stats['num_cached_keys'] : 0;
			$max   = isset( $stats['max_cached_keys'] ) ? $stats['max_cached_keys'] : 0;
			$c[]   = God_Seo_Growth_Report::check( 'pass', 'OPcache فعال', 'حافظه مصرفی ' . God_Seo_Growth_Http::kb( $used ) . ' / آزاد ' . God_Seo_Growth_Http::kb( $free ), '', $P( 'very_high' ) );
			$c[]   = God_Seo_Growth_Report::check( $hit >= 95 ? 'pass' : ( $hit >= 85 ? 'warn' : 'fail' ), 'نرخ Hit اوپ‌کش', $hit . '%', 'زیر ۹۵٪ یعنی حافظه یا تعداد فایل کافی نیست.', $P( 'high' ) );
			$c[]   = God_Seo_Growth_Report::check( $full || ( $free && $free < 8 * MB_IN_BYTES ) ? 'fail' : 'pass', 'حافظه OPcache', $full ? 'حافظه OPcache پر است!' : 'کافی', 'opcache.memory_consumption را به ۲۵۶ (MB) افزایش دهید.', $P( 'high' ) );
			$c[]   = God_Seo_Growth_Report::check( $max && $keys / $max > 0.9 ? 'warn' : 'pass', 'ظرفیت فایل‌های OPcache', $keys . ' از ' . $max . ' کلید', 'opcache.max_accelerated_files را به ۲۰۰۰۰ برسانید (وردپرس + ووکامرس فایل زیادی دارد).', $P( 'medium' ) );
			$reval = (int) ini_get( 'opcache.revalidate_freq' );
			$vt    = filter_var( ini_get( 'opcache.validate_timestamps' ), FILTER_VALIDATE_BOOLEAN );
			$c[]   = God_Seo_Growth_Report::check( ! $vt || $reval >= 30 ? 'pass' : 'warn', 'بازه بررسی تغییر فایل‌ها', $vt ? 'هر ' . $reval . ' ثانیه' : 'غیرفعال (حداکثر سرعت)', 'revalidate_freq=60 در محیط عملیاتی؛ بعد از به‌روزرسانی افزونه‌ها OPcache را ریست کنید.', $P( 'low' ) );
		}

		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$c[]   = God_Seo_Growth_Report::check( $limit < 0 || $limit >= 256 * MB_IN_BYTES ? 'pass' : 'warn', 'حافظه PHP (memory_limit)', ini_get( 'memory_limit' ) . ' — WP_MEMORY_LIMIT: ' . WP_MEMORY_LIMIT, 'برای ووکامرس حداقل 256M.', $P( 'medium' ) );
		$exec  = (int) ini_get( 'max_execution_time' );
		$c[]   = God_Seo_Growth_Report::check( 0 === $exec || $exec >= 60 ? 'pass' : 'warn', 'max_execution_time', $exec . ' ثانیه', 'برای درون‌ریزی و عملیات پس‌زمینه ۶۰ تا ۱۲۰ ثانیه.', $P( 'low' ) );

		$t0 = microtime( true );
		for ( $i = 0; $i < 10; $i++ ) {
			$wpdb->get_var( 'SELECT 1' );
		}
		$db_ms = round( ( microtime( true ) - $t0 ) * 100, 2 );
		$c[]   = God_Seo_Growth_Report::check( $db_ms <= 1 ? 'pass' : ( $db_ms <= 5 ? 'warn' : 'fail' ), 'تاخیر رفت‌وبرگشت دیتابیس', $db_ms . 'ms برای هر کوئری ساده', 'تاخیر بالا یعنی دیتابیس روی سرور جدا/کند است؛ Redis و کش صفحه اثر آن را کم می‌کنند.', $P( 'high' ) );

		if ( $home && $home['ok'] ) {
			$server = isset( $home['headers']['server'] ) ? $home['headers']['server'] : ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '' );
			$enc    = isset( $home['headers']['content-encoding'] ) ? $home['headers']['content-encoding'] : '';
			$c[]    = God_Seo_Growth_Report::check( $enc ? ( false !== stripos( $enc, 'br' ) ? 'pass' : 'warn' ) : 'fail', 'فشرده‌سازی پاسخ (Brotli/Gzip)', ( $enc ? $enc : 'بدون فشرده‌سازی' ) . ' — وب‌سرور: ' . $server, 'Brotli حدود ۲۰٪ کوچک‌تر از Gzip است؛ در Nginx/LiteSpeed/CDN فعال کنید.', $P( 'high', array( 'UI', 'CX' ) ) );
		}
		return $c;
	}

	/**
	 * JS / CSS checks + asset table.
	 *
	 * @param array|null $home  Home fetch.
	 * @param array      $speed Speed settings.
	 * @return array [checks, rows]
	 */
	private static function asset_checks( $home, $speed ) {
		$c    = array();
		$rows = array();
		$P    = function ( $p, $tags = array( 'UX', 'UI' ) ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$c[] = God_Seo_Growth_Report::check( ! empty( $speed['defer_js'] ) ? 'pass' : 'fail', 'Defer JavaScript', ! empty( $speed['defer_js'] ) ? 'فعال' : 'غیرفعال', 'اسکریپت‌ها نباید رندر را مسدود کنند.', array_merge( $P( 'high' ), empty( $speed['defer_js'] ) ? array( 'action' => array( 'label' => 'فعال‌سازی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'defer' ) ) ) : array() ) );
		$c[] = God_Seo_Growth_Report::check( ! empty( $speed['delay_js_execution'] ) ? 'pass' : 'warn', 'Delay JS اسکریپت‌های شخص ثالث', ! empty( $speed['delay_js_execution'] ) ? 'فعال (آنالیتیکس، چت، تبلیغات تا اولین تعامل اجرا نمی‌شوند).' : 'غیرفعال', 'بیشترین اثر روی INP و TBT موبایل.', array_merge( $P( 'high' ), empty( $speed['delay_js_execution'] ) ? array( 'action' => array( 'label' => 'فعال‌سازی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'delay' ) ) ) : array() ) );
		$c[] = God_Seo_Growth_Report::check( ! empty( $speed['optimize_wc_cart_fragments'] ) || ! class_exists( 'WooCommerce' ) ? 'pass' : 'warn', 'Cart Fragments ووکامرس', ! empty( $speed['optimize_wc_cart_fragments'] ) ? 'بهینه شده (فقط وقتی سبد پر است).' : 'در هر صفحه یک درخواست Ajax کند ارسال می‌شود.', 'بهینه‌سازی Cart Fragments را فعال کنید.', array_merge( $P( 'high', array( 'CX', 'UX' ) ), empty( $speed['optimize_wc_cart_fragments'] ) && class_exists( 'WooCommerce' ) ? array( 'action' => array( 'label' => 'فعال‌سازی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'fragments' ) ) ) : array() ) );

		$doc = $home && $home['ok'] ? God_Seo_Growth_Http::dom( $home['body'] ) : null;
		if ( ! $doc ) {
			return array( $c, $rows );
		}
		$xp    = new DOMXPath( $doc );
		$items = array();
		foreach ( $xp->query( '//script[@src]' ) as $s ) {
			$items[] = array( 'script', $s->getAttribute( 'src' ), preg_replace( '/-js$/', '', $s->getAttribute( 'id' ) ) );
		}
		foreach ( $xp->query( '//link[@rel="stylesheet"][@href]' ) as $l ) {
			$items[] = array( 'style', $l->getAttribute( 'href' ), preg_replace( '/-css$/', '', $l->getAttribute( 'id' ) ) );
		}
		$urls = array();
		foreach ( $items as $it ) {
			$urls[] = WP_Http::make_absolute_url( $it[1], home_url( '/' ) );
		}
		$heads   = God_Seo_Growth_Http::head_many( array_slice( $urls, 0, 60 ) );
		$js_tot  = 0;
		$css_tot = 0;
		$known   = array(
			'contact-form-7'           => 'فقط در صفحه تماس لازم است.',
			'wc-blocks-style'          => 'اگر از بلوک‌های ووکامرس استفاده نمی‌کنید، غیرفعال کنید.',
			'wp-block-library'         => 'در قالب کلاسیک بدون بلوک گوتنبرگ لازم نیست.',
			'wp-block-library-theme'   => 'در قالب کلاسیک لازم نیست.',
			'classic-theme-styles'     => 'در قالب کلاسیک بدون بلوک لازم نیست.',
			'global-styles'            => 'در قالب کلاسیک بدون بلوک لازم نیست.',
			'jquery-migrate'           => 'فقط برای افزونه‌های خیلی قدیمی لازم است.',
			'select2'                  => 'فقط در صفحه پرداخت لازم است.',
			'selectWoo'                => 'فقط در صفحه پرداخت لازم است.',
			'wc-cart-fragments'        => 'با بهینه‌سازی Cart Fragments کنترل کنید.',
			'woocommerce-smallscreen'  => 'در قالب‌های ریسپانسیو مدرن تکراری است.',
			'dashicons'                => 'برای کاربران مهمان لازم نیست.',
			'font-awesome'             => 'آیکن‌ها را به SVG تبدیل یا زیرمجموعه کنید.',
			'elementor-icons'          => 'اگر از آیکن‌های المنتور استفاده نمی‌کنید غیرفعال کنید.',
			'wp-embed'                 => 'برای embed وردپرسی لازم است؛ اغلب بی‌استفاده.',
		);
		foreach ( $items as $i => $it ) {
			$abs   = $urls[ $i ];
			$bytes = isset( $heads[ $abs ] ) ? (int) $heads[ $abs ]['bytes'] : 0;
			if ( 'script' === $it[0] ) {
				$js_tot += $bytes;
			} else {
				$css_tot += $bytes;
			}
			$handle = $it[2];
			$tip    = '';
			foreach ( $known as $k => $msg ) {
				if ( '' !== $handle && 0 === strpos( $handle, $k ) ) {
					$tip = $msg;
					break;
				}
			}
			if ( ! $tip && $bytes > 100 * KB_IN_BYTES ) {
				$tip = 'فایل سنگین؛ اگر در همه صفحات لازم نیست با قانون مدیریت فایل محدود کنید.';
			}
			$host   = wp_parse_url( $abs, PHP_URL_HOST );
			$rows[] = array(
				'handle' => $handle ? $handle : basename( (string) wp_parse_url( $abs, PHP_URL_PATH ) ),
				'type'   => 'script' === $it[0] ? 'JS' : 'CSS',
				'size'   => $bytes ? God_Seo_Growth_Http::kb( $bytes ) : '—',
				'where'  => God_Seo_Growth_Http::is_internal( $abs ) ? self::asset_origin( $abs ) : $host,
				'tip'    => $tip ? $tip : '—',
				'_b'     => $bytes + ( $tip ? 10 * MB_IN_BYTES : 0 ),
				'_args'  => array(
					'handle' => $handle,
					'kind'   => $it[0],
				),
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['_b'] - $a['_b'];
			}
		);
		$n_js  = count( array_filter( $items, function ( $i ) {
			return 'script' === $i[0];
		} ) );
		$n_css = count( $items ) - $n_js;
		$c[]   = God_Seo_Growth_Report::check( $js_tot <= 400 * KB_IN_BYTES ? 'pass' : ( $js_tot <= 900 * KB_IN_BYTES ? 'warn' : 'fail' ), 'حجم کل JavaScript صفحه اصلی', God_Seo_Growth_Http::kb( $js_tot ) . ' در ' . $n_js . ' فایل (حجم فشرده انتقال).', 'هدف زیر ۴۰۰KB؛ اسکریپت‌های غیرضروری را حذف یا فقط در صفحات لازم بارگذاری کنید.', $P( 'high' ) );
		$c[]   = God_Seo_Growth_Report::check( $css_tot <= 150 * KB_IN_BYTES ? 'pass' : ( $css_tot <= 350 * KB_IN_BYTES ? 'warn' : 'fail' ), 'حجم کل CSS صفحه اصلی', God_Seo_Growth_Http::kb( $css_tot ) . ' در ' . $n_css . ' فایل.', 'CSS بلااستفاده را حذف (Remove Unused CSS) و CSS بحرانی را درون‌خطی کنید.', array_merge( $P( 'high', array( 'UI' ) ), empty( $speed['optimize_css_delivery'] ) ? array( 'action' => array( 'label' => 'فعال‌سازی بهینه‌سازی تحویل CSS', 'action' => 'speed_fix', 'args' => array( 'fix' => 'css' ) ) ) : array() ) );
		$c[]   = God_Seo_Growth_Report::check( count( $items ) <= 30 ? 'pass' : 'warn', 'تعداد درخواست‌های JS/CSS', count( $items ) . ' فایل', 'افزونه‌های کم‌کاربرد را حذف کنید؛ هر افزونه معمولاً ۱ تا ۳ فایل در همه صفحات اضافه می‌کند.', $P( 'medium' ) );
		return array( $c, array_slice( $rows, 0, 30 ) );
	}

	/**
	 * Which plugin/theme does an asset belong to?
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function asset_origin( $url ) {
		if ( preg_match( '#/plugins/([^/]+)/#', $url, $m ) ) {
			return 'افزونه: ' . $m[1];
		}
		if ( preg_match( '#/themes/([^/]+)/#', $url, $m ) ) {
			return 'قالب: ' . $m[1];
		}
		if ( false !== strpos( $url, '/wp-includes/' ) ) {
			return 'هسته وردپرس';
		}
		return 'سایت';
	}

	/**
	 * Redis / object cache / DB checks.
	 *
	 * @return array
	 */
	private static function db_checks() {
		global $wpdb;
		$c   = array();
		$P   = function ( $p, $tags = array( 'CX' ) ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$ext  = wp_using_ext_object_cache();
		$redis_ext = extension_loaded( 'redis' ) || class_exists( 'Predis\Client' );
		$drop = file_exists( WP_CONTENT_DIR . '/object-cache.php' );
		$c[]  = God_Seo_Growth_Report::check( $ext ? 'pass' : ( $redis_ext ? 'fail' : 'warn' ), 'کش آبجکت پایدار (Redis / Memcached)', $ext ? 'کش آبجکت خارجی فعال است' . ( defined( 'WP_REDIS_HOST' ) || defined( 'WP_REDIS_SERVERS' ) ? ' (Redis).' : '.' ) : ( $redis_ext ? 'افزونه PHP Redis نصب است اما کش آبجکت وردپرس فعال نیست!' : 'کش آبجکت پایدار ندارید؛ هر صفحه پویا (سبد، پرداخت، حساب) همه کوئری‌ها را تکرار می‌کند.' ), $redis_ext ? 'افزونه Redis Object Cache را نصب و فعال (Enable Object Cache) کنید.' : 'از هاست سرویس Redis بخواهید؛ برای ووکامرس اثر زیادی روی CX دارد.', $P( 'high' ) );
		if ( $drop && ! $ext ) {
			$c[] = God_Seo_Growth_Report::check( 'warn', 'فایل object-cache.php', 'فایل drop-in وجود دارد اما فعال نیست (احتمالاً اتصال Redis قطع است).', 'اتصال Redis را بررسی کنید.', $P( 'high' ) );
		}

		$autoload_sql = "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto')";
		$auto         = (int) $wpdb->get_var( $autoload_sql ); // phpcs:ignore
		$top          = $wpdb->get_results( "SELECT option_name, LENGTH(option_value) s FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto') ORDER BY s DESC LIMIT 5", ARRAY_A ); // phpcs:ignore
		$top_txt      = array();
		foreach ( (array) $top as $t ) {
			$top_txt[] = $t['option_name'] . ' (' . God_Seo_Growth_Http::kb( (int) $t['s'] ) . ')';
		}
		$c[] = God_Seo_Growth_Report::check( $auto <= 800 * KB_IN_BYTES ? 'pass' : ( $auto <= 2 * MB_IN_BYTES ? 'warn' : 'fail' ), 'حجم Autoload گزینه‌ها', God_Seo_Growth_Http::kb( $auto ) . ' در هر درخواست بارگذاری می‌شود. بزرگ‌ترین‌ها: ' . implode( '، ', $top_txt ), 'گزینه‌های حجیم افزونه‌های حذف‌شده را پاک کنید؛ هدف زیر ۸۰۰KB.', $P( 'high', array( 'CX', 'UI' ) ) );

		$expired = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
		$c[]     = God_Seo_Growth_Report::check( $expired < 200 ? 'pass' : 'warn', 'ترنزینت‌های منقضی', $expired . ' مورد', 'پاکسازی کنید.', array_merge( $P( 'medium' ), $expired >= 200 ? array( 'action' => array( 'label' => 'پاکسازی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'transients' ) ) ) : array() ) );

		$revs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ); // phpcs:ignore
		$c[]  = God_Seo_Growth_Report::check( $revs < 2000 ? 'pass' : 'warn', 'رونوشت‌ها (Revisions)', number_format( $revs ) . ' رونوشت', 'رونوشت‌های قدیمی را پاک و WP_POST_REVISIONS را به ۵ محدود کنید.', array_merge( $P( 'low' ), $revs >= 2000 ? array( 'action' => array( 'label' => 'بهینه‌سازی دیتابیس', 'action' => 'speed_fix', 'args' => array( 'fix' => 'db_optimize' ) ) ) : array() ) );

		$as_table = $wpdb->prefix . 'actionscheduler_actions';
		if ( $as_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $as_table ) ) ) {
			$done = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$as_table} WHERE status IN ('complete','canceled')" ); // phpcs:ignore
			$c[]  = God_Seo_Growth_Report::check( $done < 20000 ? 'pass' : 'warn', 'حجم جدول Action Scheduler', number_format( $done ) . ' اکشن تکمیل‌شده/لغوشده', 'اکشن‌های تکمیل‌شده قدیمی کوئری‌های ووکامرس را کند می‌کنند.', array_merge( $P( 'medium' ), $done >= 20000 ? array( 'action' => array( 'label' => 'پاکسازی اکشن‌های قدیمی', 'action' => 'speed_fix', 'args' => array( 'fix' => 'as_cleanup' ) ) ) : array() ) );
		}
		$sess = $wpdb->prefix . 'woocommerce_sessions';
		if ( $sess === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sess ) ) ) {
			$n   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sess}" ); // phpcs:ignore
			$c[] = God_Seo_Growth_Report::check( $n < 50000 ? 'pass' : 'warn', 'جلسات ووکامرس', number_format( $n ) . ' جلسه', 'جلسات زیاد معمولاً از ربات‌هاست؛ از ابزار ووکامرس «پاک کردن جلسات» استفاده کنید.', $P( 'low' ) );
		}

		$sizes = $wpdb->get_results( $wpdb->prepare( 'SELECT table_name t, ROUND((data_length + index_length)) s FROM information_schema.TABLES WHERE table_schema = %s ORDER BY s DESC LIMIT 6', DB_NAME ), ARRAY_A );
		if ( $sizes ) {
			$txt = array();
			$tot = 0;
			foreach ( $sizes as $s ) {
				$tot  += (int) $s['s'];
				$txt[] = $s['t'] . ' ' . God_Seo_Growth_Http::kb( (int) $s['s'] );
			}
			$c[] = God_Seo_Growth_Report::check( 'info', 'بزرگ‌ترین جداول دیتابیس', implode( '، ', $txt ), 'جداول لاگ و آمار افزونه‌ها را دوره‌ای پاکسازی کنید.', $P( 'low' ) );
		}
		if ( defined( 'SAVEQUERIES' ) && SAVEQUERIES ) {
			$c[] = God_Seo_Growth_Report::check( 'warn', 'SAVEQUERIES فعال است', 'همه کوئری‌ها در حافظه ذخیره می‌شوند و سایت را کند می‌کند.', 'در محیط عملیاتی SAVEQUERIES را غیرفعال کنید.', $P( 'medium' ) );
		}
		return $c;
	}

	/**
	 * Fonts & CDN checks.
	 *
	 * @param array|null $home  Home fetch.
	 * @param array      $speed Speed settings.
	 * @return array
	 */
	private static function font_cdn_checks( $home, $speed ) {
		$c    = array();
		$P    = function ( $p, $tags = array( 'UI' ) ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$html = $home && $home['ok'] ? $home['body'] : '';
		if ( $html ) {
			$gf  = false !== stripos( $html, 'fonts.googleapis.com' ) || false !== stripos( $html, 'fonts.gstatic.com' );
			$c[] = God_Seo_Growth_Report::check( $gf ? 'fail' : 'pass', 'Google Fonts', $gf ? 'فونت گوگل بارگذاری می‌شود (برای کاربران ایرانی کند/ناپایدار است).' : 'فونت خارجی گوگل ندارید.', 'فونت‌ها (وزیرمتن، ایران‌سنس و...) را به‌صورت woff2 لوکال میزبانی کنید.', $P( 'high' ) );
			preg_match_all( '/@font-face\s*{[^}]*}/i', $html, $faces );
			$no_swap = 0;
			foreach ( $faces[0] as $f ) {
				if ( false === stripos( $f, 'font-display' ) ) {
					$no_swap++;
				}
			}
			if ( $faces[0] ) {
				$c[] = God_Seo_Growth_Report::check( 0 === $no_swap ? 'pass' : 'warn', 'font-display در @font-face درون‌خطی', $no_swap . ' از ' . count( $faces[0] ) . ' فونت بدون font-display.', 'font-display: swap اضافه کنید تا متن بدون انتظار برای فونت نمایش داده شود.', $P( 'medium' ) );
			}
			$preload = preg_match_all( '/<link[^>]+rel=["\']preload["\'][^>]+as=["\']font["\']/i', $html );
			$c[]     = God_Seo_Growth_Report::check( $preload >= 1 && $preload <= 3 ? 'pass' : 'warn', 'Preload فونت اصلی', $preload . ' فونت preload شده.', 'فقط ۱ تا ۲ فونت اصلی (woff2، وزن معمولی و بولد) را preload کنید.', $P( 'medium' ) );
			$ttf = preg_match_all( '/\.(ttf|otf|eot)(\?|["\')])/i', $html );
			if ( $ttf ) {
				$c[] = God_Seo_Growth_Report::check( 'warn', 'فرمت قدیمی فونت', $ttf . ' ارجاع به TTF/OTF/EOT.', 'فقط woff2 کافی است (۳۰٪ کوچک‌تر).', $P( 'medium' ) );
			}
		}
		$cdn_on  = ! empty( $speed['enable_cdn'] ) && ! empty( $speed['cdn_cname'] );
		$headers = $home && $home['ok'] ? $home['headers'] : array();
		$edge    = isset( $headers['cf-ray'] ) ? 'Cloudflare' : ( ( isset( $headers['server'] ) && false !== stripos( $headers['server'], 'arvan' ) ) || isset( $headers['ar-poweredby'] ) || isset( $headers['ar-cache'] ) ? 'ArvanCloud' : '' );
		$c[]     = God_Seo_Growth_Report::check( $cdn_on || $edge ? 'pass' : 'warn', 'CDN', $edge ? 'سایت پشت ' . $edge . ' است.' : ( $cdn_on ? 'CDN فایل‌های استاتیک: ' . $speed['cdn_cname'] : 'CDN فعال نیست.' ), 'برای کاربران ایرانی CDN با نقطه حضور داخلی (مثل ابرآروان) TTFB و دانلود تصاویر را کاهش می‌دهد.', $P( 'medium', array( 'UI', 'CX' ) ) );
		return $c;
	}

	/**
	 * HPOS & background job checks.
	 *
	 * @param array $speed Speed settings.
	 * @return array
	 */
	private static function background_checks( $speed ) {
		global $wpdb;
		$c = array();
		$P = function ( $p, $tags = array( 'CX' ) ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			$sync = 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
			$c[]  = God_Seo_Growth_Report::check( $hpos ? 'pass' : 'warn', 'HPOS ووکامرس', $hpos ? 'جداول سفارش اختصاصی (HPOS) فعال است.' : 'سفارش‌ها هنوز در wp_posts/postmeta ذخیره می‌شوند.', 'پس از بررسی سازگاری افزونه‌ها، از ووکامرس > تنظیمات > پیشرفته > ویژگی‌ها HPOS را فعال کنید.', $P( 'medium' ) );
			if ( $hpos && $sync ) {
				$c[] = God_Seo_Growth_Report::check( 'warn', 'حالت سازگاری (همگام‌سازی) HPOS', 'همگام‌سازی دوطرفه فعال است و هر سفارش دو بار نوشته می‌شود.', 'وقتی همه افزونه‌ها سازگارند، همگام‌سازی را خاموش کنید.', $P( 'medium' ) );
			}
		}
		$as = $wpdb->prefix . 'actionscheduler_actions';
		if ( $as === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $as ) ) ) {
			$past_due = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$as} WHERE status = 'pending' AND scheduled_date_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore
			$failed   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$as} WHERE status = 'failed' AND scheduled_date_gmt > %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
			$c[]      = God_Seo_Growth_Report::check( $past_due < 20 ? 'pass' : ( $past_due < 200 ? 'warn' : 'fail' ), 'صف Action Scheduler', $past_due . ' اکشن عقب‌افتاده.', 'صف عقب‌افتاده یعنی WP-Cron اجرا نمی‌شود؛ کران واقعی سرور تنظیم کنید.', $P( 'high' ) );
			$c[]      = God_Seo_Growth_Report::check( $failed < 10 ? 'pass' : 'warn', 'اکشن‌های ناموفق (۷ روز)', $failed . ' مورد', 'ابزارها > وضعیت زمان‌بندی‌شده را بررسی کنید (ایمیل، وبهوک، همگام‌سازی).', $P( 'medium' ) );
		}
		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$crons    = _get_cron_array();
		$overdue  = 0;
		foreach ( (array) $crons as $ts => $hooks ) {
			if ( $ts < time() - 15 * MINUTE_IN_SECONDS ) {
				$overdue += count( $hooks );
			}
		}
		$c[] = God_Seo_Growth_Report::check( $disabled ? ( $overdue < 5 ? 'pass' : 'fail' ) : 'warn', 'اجرای WP-Cron', $disabled ? 'WP-Cron داخلی خاموش و کران سرور مسئول اجراست. ' . $overdue . ' رویداد عقب‌افتاده.' : 'WP-Cron با بازدید کاربران اجرا می‌شود (کند کردن درخواست بازدیدکننده). ' . $overdue . ' رویداد عقب‌افتاده.', "define('DISABLE_WP_CRON', true); در wp-config و یک کران سرور هر ۵ دقیقه: wget -q -O - " . site_url( 'wp-cron.php' ), $P( 'medium', array( 'CX', 'UX' ) ) );
		$hb  = isset( $speed['heartbeat_Freq'] ) ? (int) $speed['heartbeat_Freq'] : 60;
		$c[] = God_Seo_Growth_Report::check( $hb >= 60 ? 'pass' : 'warn', 'Heartbeat API', 'هر ' . $hb . ' ثانیه', 'بازه ۶۰ تا ۱۲۰ ثانیه بار admin-ajax را کم می‌کند.', $P( 'low' ) );
		return $c;
	}

	/**
	 * One-click fixes.
	 *
	 * @param string $fix Fix key.
	 * @return array{ok:bool,message:string}
	 */
	public static function apply_fix( $fix ) {
		global $wpdb;
		$saved = get_option( 'god_seo_speed', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$msg   = '';
		switch ( $fix ) {
			case 'enable_cache':
				god_seo()->modules->set_module_state( 'wp-rocket', true );
				$saved['enable_page_cache'] = 1;
				$msg                        = 'کش صفحه GOD Rocket فعال شد.';
				break;
			case 'purge_cache':
				if ( class_exists( 'God_Seo_Speed_Engine' ) ) {
					God_Seo_Speed_Engine::purge_all();
				}
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'refresh' => true,
					'message' => 'کش صفحه و گزارش سرعت پاکسازی و بازآزمایی شد.',
				);
			case 'wc_exclusions':
				if ( ! function_exists( 'wc_get_page_permalink' ) ) {
					return array(
						'ok'      => false,
						'message' => 'ووکامرس فعال نیست.',
					);
				}
				$ex = isset( $saved['exclude_cache_uris'] ) ? (string) $saved['exclude_cache_uris'] : (string) God_Seo_Speed_Engine::get_settings()['exclude_cache_uris'];
				foreach ( array( 'cart', 'checkout', 'myaccount' ) as $pg ) {
					$path = trailingslashit( God_Seo_Growth_Data::url_path( wc_get_page_permalink( $pg ) ) );
					if ( '/' !== $path && false === stripos( $ex, untrailingslashit( $path ) ) ) {
						$ex .= "\n" . $path;
					}
				}
				$saved['exclude_cache_uris'] = trim( $ex );
				$msg                         = 'مسیرهای سبد، پرداخت و حساب کاربری به استثناهای کش اضافه شدند.';
				break;
			case 'mobile_cache':
				$saved['cache_mobile']          = 1;
				$saved['separate_mobile_cache'] = 1;
				$msg                            = 'کش جداگانه موبایل فعال شد.';
				break;
			case 'lcp':
				$saved['lcp_fetchpriority_high']    = 1;
				$saved['optimize_lcp_and_lazyload'] = 1;
				$msg                                = 'بهینه‌سازی LCP (fetchpriority و حذف lazy از تصویر اول) فعال شد.';
				break;
			case 'dims':
				$saved['add_missing_dims']       = 1;
				$saved['add_missing_image_dims'] = 1;
				$msg                             = 'افزودن ابعاد گمشده تصاویر فعال شد.';
				break;
			case 'defer':
				$saved['defer_js'] = 1;
				$msg               = 'Defer JS فعال شد.';
				break;
			case 'delay':
				$saved['delay_js_execution'] = 1;
				$msg                         = 'Delay JS فعال شد.';
				break;
			case 'fragments':
				$saved['optimize_wc_cart_fragments'] = 1;
				$msg                                 = 'بهینه‌سازی Cart Fragments فعال شد.';
				break;
			case 'css':
				$saved['optimize_css_delivery'] = 1;
				$msg                            = 'بهینه‌سازی تحویل CSS فعال شد؛ صفحات مهم را بررسی کنید.';
				break;
			case 'transients':
				$n   = (int) $wpdb->query( $wpdb->prepare( "DELETE a, b FROM {$wpdb->options} a INNER JOIN {$wpdb->options} b ON b.option_name = REPLACE(a.option_name, '_transient_timeout_', '_transient_') WHERE a.option_name LIKE %s AND a.option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
				$msg = 'ترنزینت‌های منقضی پاک شدند (' . $n . ' ردیف).';
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => $msg,
				);
			case 'as_cleanup':
				$as  = $wpdb->prefix . 'actionscheduler_actions';
				$log = $wpdb->prefix . 'actionscheduler_logs';
				$cut = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
				$wpdb->query( $wpdb->prepare( "DELETE l FROM {$log} l INNER JOIN {$as} a ON a.action_id = l.action_id WHERE a.status IN ('complete','canceled') AND a.scheduled_date_gmt < %s", $cut ) ); // phpcs:ignore
				$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$as} WHERE status IN ('complete','canceled') AND scheduled_date_gmt < %s LIMIT 50000", $cut ) ); // phpcs:ignore
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => $n . ' اکشن قدیمی Action Scheduler پاک شد.',
				);
			case 'db_optimize':
				$res = God_Seo_Speed_Engine::optimize_database();
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => isset( $res['message'] ) ? $res['message'] : 'دیتابیس بهینه شد.',
				);
			default:
				return array(
					'ok'      => false,
					'message' => 'اصلاح ناشناخته.',
				);
		}
		update_option( 'god_seo_speed', $saved );
		if ( class_exists( 'God_Seo_Speed_Engine' ) && god_seo()->modules->get_module( 'wp-rocket' ) ) {
			god_seo()->modules->get_module( 'wp-rocket' )->purge_all_cache();
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => $msg,
		);
	}

	/**
	 * Run Google PageSpeed Insights (mobile) for the homepage.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function run_psi() {
		$s   = God_Seo_Growth_Data::settings();
		$url = add_query_arg(
			array(
				'url'      => home_url( '/' ),
				'strategy' => 'mobile',
				'category' => 'performance',
				'key'      => $s['psi_api_key'],
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		);
		if ( empty( $s['psi_api_key'] ) ) {
			$url = remove_query_arg( 'key', $url );
		}
		$resp = wp_remote_get( $url, array( 'timeout' => 90 ) );
		if ( is_wp_error( $resp ) ) {
			return array(
				'ok'      => false,
				'message' => 'اتصال به PageSpeed ناموفق بود: ' . $resp->get_error_message(),
			);
		}
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $body['lighthouseResult'] ) ) {
			return array(
				'ok'      => false,
				'message' => 'PageSpeed پاسخ نداد: ' . ( isset( $body['error']['message'] ) ? $body['error']['message'] : wp_remote_retrieve_response_code( $resp ) ),
			);
		}
		$lh    = $body['lighthouseResult'];
		$audit = function ( $id ) use ( $lh ) {
			return isset( $lh['audits'][ $id ]['displayValue'] ) ? $lh['audits'][ $id ]['displayValue'] : '—';
		};
		$opps = array();
		foreach ( $lh['audits'] as $id => $a ) {
			if ( isset( $a['details']['type'] ) && 'opportunity' === $a['details']['type'] && isset( $a['score'] ) && $a['score'] < 0.9 && ! empty( $a['details']['overallSavingsMs'] ) ) {
				$opps[ $a['title'] ] = (int) $a['details']['overallSavingsMs'];
			}
		}
		arsort( $opps );
		$field = '';
		if ( ! empty( $body['loadingExperience']['metrics'] ) ) {
			$m     = $body['loadingExperience']['metrics'];
			$field = 'LCP ' . ( isset( $m['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] ) ? $m['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] . 'ms' : '—' ) .
				'، INP ' . ( isset( $m['INTERACTION_TO_NEXT_PAINT']['percentile'] ) ? $m['INTERACTION_TO_NEXT_PAINT']['percentile'] . 'ms' : '—' ) .
				'، CLS ' . ( isset( $m['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'] ) ? $m['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'] / 100 : '—' );
		}
		$data = array(
			'score' => (int) round( $lh['categories']['performance']['score'] * 100 ),
			'lcp'   => $audit( 'largest-contentful-paint' ),
			'cls'   => $audit( 'cumulative-layout-shift' ),
			'tbt'   => $audit( 'total-blocking-time' ),
			'field' => $field,
			'opps'  => implode( '، ', array_slice( array_keys( $opps ), 0, 5 ) ),
			'time'  => time(),
		);
		update_option( 'god_seo_growth_psi', $data, false );
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => 'امتیاز PageSpeed موبایل: ' . $data['score'],
		);
	}
}
