<?php
/**
 * One-Page SEO: deep audit of a single URL as Google sees the raw HTML.
 * Covers on-page SEO, media, links, schema, speed signals, JavaScript SEO,
 * E-E-A-T and GEO/AEO readiness, plus optional AI action plan.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Page_Audit {

	/**
	 * Report shell with the URL form and the last result.
	 *
	 * @return array
	 */
	public static function report() {
		$last = get_option( 'god_seo_growth_page_audit', array() );
		if ( ! empty( $last['report'] ) ) {
			$data = $last['report'];
			array_unshift( $data['sections'], self::form_section( $last['url'], $last['keyword'] ) );
			return $data;
		}
		$r = new God_Seo_Growth_Report( 'سئو تک‌صفحه (One-Page SEO Audit)', 'یک آدرس را وارد کنید تا HTML خام (همان چیزی که گوگل و ربات‌های AI می‌بینند) از ۱۰ زاویه بررسی شود: پایه، محتوا، رسانه، لینک، اسکیما، سرعت، JavaScript SEO، E-E-A-T و GEO.' );
		$data = $r->to_array();
		array_unshift( $data['sections'], self::form_section( home_url( '/' ), '' ) );
		return $data;
	}

	/**
	 * URL form section.
	 *
	 * @param string $url     URL.
	 * @param string $keyword Keyword.
	 * @return array
	 */
	private static function form_section( $url, $keyword ) {
		return array(
			'type'   => 'form',
			'title'  => 'آدرس صفحه برای تحلیل',
			'desc'   => 'برای صفحات همین سایت، کلمه کلیدی کانونی خودکار خوانده می‌شود.',
			'action' => 'page_audit',
			'submit' => 'تحلیل کامل صفحه',
			'fields' => array(
				array(
					'name'  => 'url',
					'label' => 'URL',
					'type'  => 'text',
					'value' => $url,
				),
				array(
					'name'        => 'keyword',
					'label'       => 'کلمه کلیدی هدف (اختیاری)',
					'type'        => 'text',
					'value'       => $keyword,
					'placeholder' => 'مثال: خرید هدفون بی‌سیم',
				),
			),
		);
	}

	/**
	 * Run a full audit and store it.
	 *
	 * @param string $url     URL.
	 * @param string $keyword Keyword.
	 * @return array{ok:bool,message:string}
	 */
	public static function run( $url, $keyword = '' ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( '' === $url ) {
			return array(
				'ok'      => false,
				'message' => 'آدرس معتبر وارد کنید.',
			);
		}
		$res = God_Seo_Growth_Http::fetch( $url, array( 'mobile' => true ) );
		if ( ! $res['ok'] ) {
			return array(
				'ok'      => false,
				'message' => 'دریافت صفحه ناموفق بود: ' . $res['error'],
			);
		}
		$post_id = God_Seo_Growth_Http::is_internal( $url ) ? God_Seo_Growth_Data::path_to_post_id( $url ) : 0;
		if ( '' === trim( $keyword ) && $post_id ) {
			$kws     = God_Seo_Growth_Data::focus_keywords( $post_id );
			$keyword = $kws ? $kws[0] : '';
		}
		$report = self::analyze( $url, $res, $keyword, $post_id );
		if ( null === $report['score'] || empty( self::$summary ) ) {
			return array(
				'ok'      => false,
				'message' => 'ساختار HTML صفحه قابل تحلیل نبود و گزارش قبلی حفظ شد.',
			);
		}
		update_option(
			'god_seo_growth_page_audit',
			array(
				'url'     => $url,
				'keyword' => $keyword,
				'post_id' => $post_id,
				'report'  => $report,
				'summary' => self::$summary,
			),
			false
		);
		return array(
			'ok'      => true,
			'message' => 'تحلیل صفحه انجام شد. امتیاز: ' . $report['score'] . '/100',
		);
	}

	/**
	 * Compact summary for AI follow-up.
	 *
	 * @var array
	 */
	private static $summary = array();

	/**
	 * Analyze fetched HTML.
	 *
	 * @param string $url     URL.
	 * @param array  $res     Fetch result.
	 * @param string $keyword Focus keyword.
	 * @param int    $post_id Post ID (0 if external).
	 * @return array Report.
	 */
	public static function analyze( $url, $res, $keyword, $post_id ) {
		$html = $res['body'];
		$doc  = God_Seo_Growth_Http::dom( $html );
		$r    = new God_Seo_Growth_Report( 'سئو تک‌صفحه: ' . rawurldecode( God_Seo_Growth_Data::url_path( $url ) ), 'نتیجه تحلیل HTML خام صفحه با User-Agent موبایل.' );
		if ( ! $doc ) {
			$r->note( 'خطا', 'HTML قابل پردازش نیست.', 'bad' );
			return $r->to_array();
		}
		$xp       = new DOMXPath( $doc );
		$text     = God_Seo_Growth_Http::main_text( $doc );
		$words    = God_Seo_Helper::word_count( $text );
		$kw       = trim( (string) $keyword );
		$kw_norm  = God_Seo_Growth_Data::norm( $kw );
		$has_kw   = function ( $str ) use ( $kw_norm ) {
			return '' !== $kw_norm && false !== mb_strpos( God_Seo_Growth_Data::norm( $str ), $kw_norm );
		};
		$P = function ( $p ) {
			return array( 'priority' => $p );
		};

		/* ---------------- 1. Basics ---------------- */
		$basic = array();
		$basic[] = God_Seo_Growth_Report::check( 200 === $res['status'] ? 'pass' : 'fail', 'کد پاسخ HTTP', 'کد: ' . $res['status'] . ( $res['redirects'] ? ' (پس از ' . count( $res['redirects'] ) . ' ریدایرکت)' : '' ), 'صفحه باید مستقیماً 200 برگرداند.', $P( 'very_high' ) );

		$title_node = $xp->query( '//head/title' )->item( 0 );
		$title      = $title_node ? trim( $title_node->textContent ) : '';
		$tlen       = mb_strlen( $title );
		$basic[]    = God_Seo_Growth_Report::check( $tlen >= 30 && $tlen <= 65 ? 'pass' : ( $tlen ? 'warn' : 'fail' ), 'عنوان (Title)', $title ? '«' . $title . '» — ' . $tlen . ' کاراکتر' : 'تگ title وجود ندارد.', 'عنوان ۳۰ تا ۶۵ کاراکتر با کلمه کلیدی در ابتدا.', $P( 'very_high' ) );

		$desc    = self::meta( $xp, 'description' );
		$dlen    = mb_strlen( $desc );
		$basic[] = God_Seo_Growth_Report::check( $dlen >= 110 && $dlen <= 165 ? 'pass' : ( $dlen ? 'warn' : 'fail' ), 'متای توضیحات', $desc ? $dlen . ' کاراکتر: ' . mb_substr( $desc, 0, 120 ) . '…' : 'متای توضیحات وجود ندارد.', '۱۱۰ تا ۱۶۵ کاراکتر، شامل کلمه کلیدی و یک دعوت به اقدام.', $P( 'high' ) );

		$h1s     = $xp->query( '//h1' );
		$basic[] = God_Seo_Growth_Report::check( 1 === $h1s->length ? 'pass' : ( 0 === $h1s->length ? 'fail' : 'warn' ), 'تگ H1', $h1s->length . ' تگ H1' . ( $h1s->length ? ': «' . trim( $h1s->item( 0 )->textContent ) . '»' : '' ), 'دقیقاً یک H1 توصیفی داشته باشید.', $P( 'high' ) );

		$canon_n = $xp->query( '//link[@rel="canonical"]/@href' )->item( 0 );
		$canon   = $canon_n ? $canon_n->nodeValue : '';
		$self    = $canon && untrailingslashit( strtok( $canon, '?' ) ) === untrailingslashit( strtok( $res['final_url'], '?' ) );
		$basic[] = God_Seo_Growth_Report::check( $canon ? ( $self ? 'pass' : 'warn' ) : 'fail', 'Canonical', $canon ? ( $self ? 'Canonical به خود صفحه اشاره می‌کند.' : 'Canonical به آدرس دیگری اشاره دارد: ' . $canon ) : 'تگ canonical وجود ندارد.', 'برای صفحات اصلی canonical خودارجاع بگذارید.', $P( 'high' ) );

		$robots  = self::meta( $xp, 'robots' );
		$noidx   = false !== stripos( $robots . ( isset( $res['headers']['x-robots-tag'] ) ? $res['headers']['x-robots-tag'] : '' ), 'noindex' );
		$basic[] = God_Seo_Growth_Report::check( $noidx ? 'fail' : 'pass', 'Meta Robots', $robots ? $robots : 'تعریف نشده (پیش‌فرض index)', 'اگر صفحه باید در گوگل باشد، noindex را بردارید.', $P( 'very_high' ) );

		$html_n  = $doc->getElementsByTagName( 'html' )->item( 0 );
		$lang    = $html_n ? $html_n->getAttribute( 'lang' ) : '';
		$basic[] = God_Seo_Growth_Report::check( $lang ? 'pass' : 'warn', 'زبان و جهت صفحه', $lang ? 'lang="' . $lang . '"' . ( $html_n->getAttribute( 'dir' ) ? ' dir="' . $html_n->getAttribute( 'dir' ) . '"' : '' ) : 'ویژگی lang تعریف نشده.', 'برای فارسی lang="fa-IR" dir="rtl".', $P( 'low' ) );

		$viewport = self::meta( $xp, 'viewport' );
		$basic[]  = God_Seo_Growth_Report::check( $viewport ? 'pass' : 'fail', 'Viewport موبایل', $viewport ? $viewport : 'متای viewport وجود ندارد (Mobile-First Indexing).', 'متای viewport با width=device-width اضافه کنید.', $P( 'very_high' ) );

		$og      = $xp->query( '//meta[starts-with(@property,"og:")]' )->length;
		$basic[] = God_Seo_Growth_Report::check( $og >= 4 ? 'pass' : 'warn', 'Open Graph (اشتراک‌گذاری)', $og . ' تگ og یافت شد.', 'og:title، og:description، og:image و og:url را تنظیم کنید.', $P( 'low' ) );
		$r->checks( 'پایه (Basics)', $basic );

		/* ---------------- 2. Content & keyword ---------------- */
		$content = array();
		$min     = $post_id && 'product' === get_post_type( $post_id ) ? 250 : 600;
		$content[] = God_Seo_Growth_Report::check( $words >= $min ? 'pass' : ( $words >= $min / 2 ? 'warn' : 'fail' ), 'حجم محتوای اصلی', $words . ' کلمه در بخش اصلی صفحه.', 'حداقل ' . $min . ' کلمه محتوای منحصربه‌فرد و مفید.', $P( 'high' ) );
		if ( '' !== $kw ) {
			$first100  = implode( ' ', array_slice( preg_split( '/\s+/u', $text ), 0, 100 ) );
			$count     = God_Seo_Helper::count_keyword_matches( $text, $kw );
			$density   = $words ? round( $count * max( 1, count( preg_split( '/\s+/u', $kw ) ) ) / $words * 100, 2 ) : 0;
			$content[] = God_Seo_Growth_Report::check( $has_kw( $title ) ? 'pass' : 'fail', 'کلمه کلیدی در عنوان', $has_kw( $title ) ? 'دارد' : 'ندارد', 'کلمه کلیدی را در ابتدای عنوان بیاورید.', $P( 'very_high' ) );
			$content[] = God_Seo_Growth_Report::check( $h1s->length && $has_kw( $h1s->item( 0 )->textContent ) ? 'pass' : 'warn', 'کلمه کلیدی در H1', $h1s->length && $has_kw( $h1s->item( 0 )->textContent ) ? 'دارد' : 'ندارد', '', $P( 'high' ) );
			$content[] = God_Seo_Growth_Report::check( $has_kw( $desc ) ? 'pass' : 'warn', 'کلمه کلیدی در متای توضیحات', $has_kw( $desc ) ? 'دارد' : 'ندارد', '', $P( 'medium' ) );
			$content[] = God_Seo_Growth_Report::check( $has_kw( $first100 ) ? 'pass' : 'warn', 'کلمه کلیدی در ۱۰۰ کلمه اول', $has_kw( $first100 ) ? 'دارد' : 'ندارد', 'در پاراگراف اول به موضوع اصلی پاسخ دهید.', $P( 'medium' ) );
			$content[] = God_Seo_Growth_Report::check( $density >= 0.5 && $density <= 2.5 ? 'pass' : 'warn', 'تراکم کلمه کلیدی', $count . ' بار (' . $density . '%)', 'تراکم طبیعی ۰.۵ تا ۲.۵ درصد؛ از مترادف‌ها و عبارات مرتبط (LSI) استفاده کنید.', $P( 'low' ) );
		} else {
			$content[] = God_Seo_Growth_Report::check( 'info', 'کلمه کلیدی', 'کلمه کلیدی هدف مشخص نیست؛ برای بررسی کامل وارد کنید.', '' );
		}
		$hs   = $xp->query( '//h2|//h3|//h4|//h5|//h6' );
		$prev = 1;
		$skip = false;
		foreach ( $hs as $h ) {
			$lvl = (int) substr( $h->nodeName, 1 );
			if ( $lvl > $prev + 1 ) {
				$skip = true;
			}
			$prev = $lvl;
		}
		$h2c       = $xp->query( '//h2' )->length;
		$content[] = God_Seo_Growth_Report::check( $h2c >= 2 && ! $skip ? 'pass' : 'warn', 'ساختار سرتیترها', $h2c . ' تیتر H2' . ( $skip ? ' — پرش سطح (مثلاً H2 به H4) وجود دارد.' : '' ), 'محتوا را با H2/H3 منظم و بدون پرش سطح ساختار دهید.', $P( 'medium' ) );
		$r->checks( 'محتوا و کلمه کلیدی', $content );

		/* ---------------- 3. Media ---------------- */
		$media    = array();
		$imgs     = $xp->query( '//body//img' );
		$no_alt   = 0;
		$no_dims  = 0;
		$modern   = 0;
		$first_lazy = false;
		$first_src  = '';
		$i        = 0;
		foreach ( $imgs as $img ) {
			$raw_src     = trim( (string) $img->getAttribute( 'src' ) );
			$data_src    = trim( (string) ( $img->getAttribute( 'data-src' ) ? $img->getAttribute( 'data-src' ) : $img->getAttribute( 'data-lazy-src' ) ) );
			$placeholder = ( '' === $raw_src || 0 === strpos( $raw_src, 'data:' ) );
			$src         = ( $placeholder && '' !== $data_src ) ? $data_src : $raw_src;
			if ( 0 === $i ) {
				$first_src  = $src;
				$first_lazy = 'lazy' === strtolower( $img->getAttribute( 'loading' ) ) || ( $placeholder && '' !== $data_src );
			}
			if ( ! $img->hasAttribute( 'alt' ) || '' === trim( $img->getAttribute( 'alt' ) ) ) {
				$no_alt++;
			}
			if ( ! $img->getAttribute( 'width' ) || ! $img->getAttribute( 'height' ) ) {
				$no_dims++;
			}
			if ( preg_match( '/\.(webp|avif)(\?|$)/i', $src ) || false !== stripos( $img->getAttribute( 'srcset' ), '.webp' ) ) {
				$modern++;
			}
			$i++;
		}
		$n_img   = $imgs->length;
		$media[] = God_Seo_Growth_Report::check( 0 === $no_alt ? 'pass' : 'warn', 'متن جایگزین تصاویر (Alt)', $n_img . ' تصویر؛ ' . $no_alt . ' بدون alt.', 'برای همه تصاویر محتوایی alt توصیفی بنویسید.', $P( 'medium' ) );
		$media[] = God_Seo_Growth_Report::check( 0 === $no_dims ? 'pass' : 'warn', 'ابعاد صریح تصاویر (جلوگیری از CLS)', $no_dims . ' تصویر بدون width/height.', 'گزینه «افزودن ابعاد گمشده» در GOD Rocket را فعال کنید.', $P( 'high' ) );
		$media[] = God_Seo_Growth_Report::check( ! $n_img || $modern / max( 1, $n_img ) >= 0.5 ? 'pass' : 'warn', 'فرمت مدرن تصاویر (WebP/AVIF)', $modern . ' از ' . $n_img . ' تصویر فرمت مدرن دارند.', 'تصاویر را به WebP/AVIF تبدیل کنید.', $P( 'medium' ) );
		if ( $n_img ) {
			$media[] = God_Seo_Growth_Report::check( $first_lazy ? 'fail' : 'pass', 'Lazy Load روی اولین تصویر (احتمال LCP)', $first_lazy ? 'اولین تصویر lazy است و LCP را کند می‌کند.' : 'اولین تصویر lazy نیست.', 'تصویر بالای صفحه نباید loading="lazy" داشته باشد؛ fetchpriority="high" بدهید.', $P( 'very_high' ) );
		}
		$r->checks( 'تصاویر و رسانه', $media );

		/* ---------------- 4. Links ---------------- */
		$links    = array();
		$internal = 0;
		$external = 0;
		$nofollow = 0;
		$empty    = 0;
		$generic  = 0;
		$auth_ext = 0;
		foreach ( $xp->query( '//body//a[@href]' ) as $a ) {
			$href = $a->getAttribute( 'href' );
			if ( '' === $href || '#' === $href[0] || 0 === stripos( $href, 'javascript:' ) || 0 === stripos( $href, 'tel:' ) || 0 === stripos( $href, 'mailto:' ) ) {
				continue;
			}
			$anchor = trim( $a->textContent );
			if ( '' === $anchor && ! $a->getElementsByTagName( 'img' )->length ) {
				$empty++;
			}
			if ( preg_match( '/^(اینجا|کلیک کنید|اینجا کلیک کنید|بیشتر|ادامه|ادامه مطلب|click here|read more|more)$/u', God_Seo_Growth_Data::norm( $anchor ) ) ) {
				$generic++;
			}
			if ( God_Seo_Growth_Http::is_internal( $href ) ) {
				$internal++;
			} else {
				$external++;
				if ( preg_match( '/\.(gov|edu|ac)\.|\.gov$|wikipedia\.org|who\.int|\.ac\.ir|\.gov\.ir/i', (string) wp_parse_url( $href, PHP_URL_HOST ) ) ) {
					$auth_ext++;
				}
			}
			if ( false !== stripos( $a->getAttribute( 'rel' ), 'nofollow' ) ) {
				$nofollow++;
			}
		}
		$links[] = God_Seo_Growth_Report::check( $internal >= 3 ? 'pass' : 'warn', 'لینک‌های داخلی', $internal . ' لینک داخلی.', 'حداقل ۳ لینک داخلی مرتبط با انکر توصیفی.', $P( 'high' ) );
		$links[] = God_Seo_Growth_Report::check( $external >= 1 ? 'pass' : 'warn', 'لینک خارجی به منابع معتبر', $external . ' لینک خارجی (' . $auth_ext . ' به منابع مرجع).', 'استناد به منابع معتبر سیگنال E-E-A-T و GEO است.', $P( 'low' ) );
		$links[] = God_Seo_Growth_Report::check( 0 === $empty && $generic <= 1 ? 'pass' : 'warn', 'کیفیت انکرتکست', $empty . ' لینک بدون متن، ' . $generic . ' انکر عمومی («اینجا»، «بیشتر»).', 'انکرها را توصیفی و مرتبط بنویسید.', $P( 'medium' ) );
		$r->checks( 'لینک‌ها', $links );

		/* ---------------- 5. Schema ---------------- */
		$ld     = God_Seo_Growth_Http::json_ld( $doc );
		$schema = array();
		$schema[] = God_Seo_Growth_Report::check( $ld['nodes'] ? 'pass' : 'fail', 'داده ساختاریافته (JSON-LD)', $ld['nodes'] ? 'انواع: ' . implode( '، ', $ld['types'] ) : 'هیچ JSON-LD یافت نشد.', 'ماژول اسکیما را فعال و نوع مناسب صفحه را انتخاب کنید.', $P( 'high' ) );
		if ( $ld['errors'] ) {
			$schema[] = God_Seo_Growth_Report::check( 'fail', 'خطای JSON در اسکیما', $ld['errors'] . ' بلوک JSON-LD قابل خواندن نیست.', 'اسکیمای سفارشی را اعتبارسنجی کنید.', $P( 'high' ) );
		}
		foreach ( God_Seo_Growth_Content::validate_schema_nodes( $ld['nodes'] ) as $chk ) {
			$schema[] = $chk;
		}
		$counts = array_count_values( $ld['types'] );
		if ( ! empty( $counts['Product'] ) && $xp->query( '//script[@type="application/ld+json"]' )->length > 1 ) {
			$all_types = array();
			foreach ( $ld['nodes'] as $n ) {
				$t           = isset( $n['@type'] ) ? $n['@type'] : '';
				$all_types[] = is_array( $t ) ? implode( ',', $t ) : (string) $t;
			}
			$dups = array_filter( array_count_values( $all_types ), function ( $c ) {
				return $c > 1;
			} );
			if ( isset( $dups['Product'] ) ) {
				$schema[] = God_Seo_Growth_Report::check( 'warn', 'اسکیمای Product تکراری', 'بیش از یک نود Product (احتمالاً از قالب/ووکامرس و افزونه سئو).', 'فقط یک منبع اسکیمای محصول نگه دارید.', $P( 'high' ) );
			}
		}
		$r->checks( 'اسکیما (Structured Data)', $schema );

		/* ---------------- 6. Speed signals ---------------- */
		$speed  = array();
		$ttfb   = (int) $res['ttfb'];
		$cache  = isset( $res['headers']['x-god-rocket-cache'] ) ? $res['headers']['x-god-rocket-cache'] : ( isset( $res['headers']['cf-cache-status'] ) ? 'CF:' . $res['headers']['cf-cache-status'] : ( isset( $res['headers']['x-cache'] ) ? $res['headers']['x-cache'] : '' ) );
		if ( isset( $res['ttfb_available'] ) && ! $res['ttfb_available'] ) {
			$speed[] = God_Seo_Growth_Report::check( 'warn', 'زمان پاسخ سرور (TTFB)', 'قابل اندازه‌گیری نیست (افزونه cURL در PHP فعال نیست)' . ( $cache ? ' — کش: ' . $cache : '' ), 'برای اندازه‌گیری واقعی TTFB، افزونه cURL را در PHP فعال کنید یا از PageSpeed استفاده کنید.', $P( 'low' ) );
		} else {
			$speed[] = God_Seo_Growth_Report::check( $ttfb <= 600 ? 'pass' : ( $ttfb <= 1200 ? 'warn' : 'fail' ), 'زمان پاسخ سرور (TTFB)', $ttfb . 'ms' . ( $cache ? ' — کش: ' . $cache : '' ), 'کش صفحه (GOD Rocket) + OPcache + Redis؛ هدف زیر ۶۰۰ میلی‌ثانیه (زیر ۲۰۰ با کش).', $P( 'very_high' ) );
		}
		$enc     = isset( $res['headers']['content-encoding'] ) ? $res['headers']['content-encoding'] : '';
		$speed[] = God_Seo_Growth_Report::check( $enc ? 'pass' : 'fail', 'فشرده‌سازی (Gzip/Brotli)', $enc ? $enc : 'پاسخ فشرده نیست.', 'Brotli یا Gzip را روی وب‌سرور فعال کنید.', $P( 'high' ) );
		$bytes   = strlen( $html );
		$speed[] = God_Seo_Growth_Report::check( $bytes < 150 * KB_IN_BYTES ? 'pass' : ( $bytes < 400 * KB_IN_BYTES ? 'warn' : 'fail' ), 'حجم HTML', God_Seo_Growth_Http::kb( $bytes ), 'HTML حجیم معمولاً از page builder، SVG درون‌خطی یا CSS/JS اینلاین است.', $P( 'medium' ) );
		$dom_n   = $xp->query( '//*' )->length;
		$speed[] = God_Seo_Growth_Report::check( $dom_n < 1500 ? 'pass' : ( $dom_n < 3000 ? 'warn' : 'fail' ), 'تعداد گره‌های DOM', number_format( $dom_n ) . ' گره.', 'DOM بزرگ INP و رندر را کند می‌کند؛ بخش‌های غیرضروری صفحه‌ساز را حذف کنید.', $P( 'medium' ) );
		$blocking = 0;
		foreach ( $xp->query( '//head/script[@src]' ) as $s ) {
			if ( ! $s->hasAttribute( 'defer' ) && ! $s->hasAttribute( 'async' ) && 'module' !== $s->getAttribute( 'type' ) ) {
				$blocking++;
			}
		}
		$css_n    = $xp->query( '//head/link[@rel="stylesheet"]' )->length;
		$speed[]  = God_Seo_Growth_Report::check( $blocking <= 1 && $css_n <= 6 ? 'pass' : ( $blocking <= 4 ? 'warn' : 'fail' ), 'منابع مسدودکننده رندر', $blocking . ' اسکریپت همگام در head و ' . $css_n . ' فایل CSS.', 'Defer JS و تاخیر JS را در GOD Rocket فعال و CSS غیرضروری را با مدیریت فایل‌ها حذف کنید.', $P( 'high' ) );
		$gfonts   = false !== stripos( $html, 'fonts.googleapis.com' ) || false !== stripos( $html, 'fonts.gstatic.com' );
		$speed[]  = God_Seo_Growth_Report::check( $gfonts ? 'fail' : 'pass', 'Google Fonts', $gfonts ? 'از فونت گوگل استفاده شده (در ایران کند/مسدود است و رندر را معطل می‌کند).' : 'فونت گوگل استفاده نشده.', 'فونت‌ها را لوکال (woff2) با font-display: swap میزبانی کنید.', $P( 'high' ) );
		$hosts = array();
		foreach ( $xp->query( '//script[@src]/@src | //link[@rel="stylesheet"]/@href | //img/@src' ) as $attr ) {
			$h = wp_parse_url( $attr->nodeValue, PHP_URL_HOST );
			if ( $h && ! God_Seo_Growth_Http::is_internal( $attr->nodeValue ) ) {
				$hosts[ $h ] = true;
			}
		}
		$speed[] = God_Seo_Growth_Report::check( count( $hosts ) <= 4 ? 'pass' : 'warn', 'دامنه‌های شخص ثالث', count( $hosts ) . ' دامنه: ' . implode( '، ', array_slice( array_keys( $hosts ), 0, 8 ) ), 'اسکریپت‌های شخص ثالث را تاخیری (Delay JS) بارگذاری کنید.', $P( 'medium' ) );
		$r->checks( 'سیگنال‌های سرعت', $speed );

		/* ---------------- 7. JavaScript SEO ---------------- */
		$r->checks( 'JavaScript SEO (رندر و خزش)', self::js_seo_checks( $doc, $xp, $html, $words ) );

		/* ---------------- 8. E-E-A-T ---------------- */
		$eeat     = array();
		$person   = in_array( 'Person', $ld['types'], true );
		$author_n = $xp->query( '//*[@rel="author"] | //*[contains(@class,"author")] | //*[@itemprop="author"]' )->length;
		$eeat[]   = God_Seo_Growth_Report::check( $author_n || $person ? 'pass' : 'warn', 'نویسنده / متخصص مشخص', $author_n || $person ? 'نام نویسنده یا اسکیمای Person یافت شد.' : 'نشانه‌ای از نویسنده یا متخصص پیدا نشد.', 'باکس نویسنده با بیوگرافی، تخصص و لینک پروفایل اضافه کنید.', $P( 'high' ) );
		$dated    = $xp->query( '//time | //meta[@property="article:modified_time"]' )->length || false !== strpos( wp_json_encode( $ld['nodes'] ), 'dateModified' );
		$eeat[]   = God_Seo_Growth_Report::check( $dated ? 'pass' : 'warn', 'تاریخ انتشار / به‌روزرسانی', $dated ? 'تاریخ در صفحه یا اسکیما وجود دارد.' : 'تاریخ مشخص نیست.', 'تاریخ آخرین به‌روزرسانی را نمایش دهید.', $P( 'medium' ) );
		$trust    = $xp->query( '//a[contains(@href,"about") or contains(@href,"contact") or contains(@href,"درباره") or contains(@href,"تماس") or contains(@href,"enamad")]' )->length;
		$eeat[]   = God_Seo_Growth_Report::check( $trust ? 'pass' : 'warn', 'سیگنال‌های اعتماد', $trust ? 'لینک درباره ما/تماس/نماد اعتماد پیدا شد.' : 'لینک درباره ما، تماس یا اینماد پیدا نشد.', 'در فوتر لینک درباره ما، تماس و نماد اعتماد الکترونیکی بگذارید.', $P( 'medium' ) );
		$r->checks( 'E-E-A-T (تجربه، تخصص، اعتبار، اعتماد)', $eeat );

		/* ---------------- 9. GEO / AEO ---------------- */
		$r->checks( 'GEO / AEO (آمادگی برای پاسخ‌های هوش مصنوعی)', self::geo_checks( $doc, $xp, $ld, $post_id ) );

		$r->score_from_checks();

		// Rule-based prioritized action plan (no AI): highest-impact failures first.
		$weights = array(
			'very_high' => 4,
			'high'      => 3,
			'medium'    => 2,
			'low'       => 1,
		);
		$todo    = array();
		foreach ( $r->to_array()['sections'] as $sec ) {
			if ( 'checks' !== $sec['type'] ) {
				continue;
			}
			foreach ( $sec['items'] as $it ) {
				if ( in_array( $it['status'], array( 'fail', 'warn' ), true ) && '' !== $it['fix'] ) {
					$score  = ( isset( $weights[ $it['priority'] ] ) ? $weights[ $it['priority'] ] : 2 ) * ( 'fail' === $it['status'] ? 2 : 1 );
					$todo[] = array( $score, $it['title'] . ' — ' . $it['fix'] );
				}
			}
		}
		usort(
			$todo,
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		if ( $todo ) {
			$r->note( 'برنامه اقدام اولویت‌دار (بدون AI)', wp_list_pluck( array_slice( $todo, 0, 8 ), 1 ), 'warn' );
		}
		$r->actions(
			array(
				array(
					'label'  => 'عنوان/تیترها و شکاف محتوایی با AI',
					'action' => 'page_audit_ai',
					'ai'     => true,
				),
			)
		);

		// Compact summary for the AI follow-up.
		$fails = array();
		foreach ( $r->to_array()['sections'] as $sec ) {
			if ( 'checks' === $sec['type'] ) {
				foreach ( $sec['items'] as $it ) {
					if ( in_array( $it['status'], array( 'fail', 'warn' ), true ) ) {
						$fails[] = $it['title'] . ': ' . $it['message'];
					}
				}
			}
		}
		self::$summary = array(
			'title'   => $title,
			'desc'    => $desc,
			'h1'      => $h1s->length ? trim( $h1s->item( 0 )->textContent ) : '',
			'words'   => $words,
			'issues'  => array_slice( $fails, 0, 25 ),
			'excerpt' => mb_substr( $text, 0, 1500 ),
		);
		return $r->to_array();
	}

	/**
	 * JavaScript SEO checks on raw HTML.
	 *
	 * @param DOMDocument $doc   Document.
	 * @param DOMXPath    $xp    XPath.
	 * @param string      $html  Raw HTML.
	 * @param int         $words Main text words.
	 * @return array
	 */
	public static function js_seo_checks( $doc, $xp, $html, $words ) {
		$c = array();
		$P = function ( $p ) {
			return array(
				'priority' => $p,
				'tags'     => array( 'JS SEO' ),
			);
		};
		$app_shell = $xp->query( '//div[@id="root" or @id="app" or @id="__next" or @id="__nuxt"]' );
		$empty_shell = false;
		foreach ( $app_shell as $node ) {
			if ( '' === trim( $node->textContent ) ) {
				$empty_shell = true;
			}
		}
		$c[] = God_Seo_Growth_Report::check( $empty_shell || $words < 50 ? 'fail' : 'pass', 'محتوای اصلی در HTML خام (SSR)', $empty_shell ? 'کانتینر اپلیکیشن (root/app) در HTML خالی است؛ محتوا فقط با جاوااسکریپت ساخته می‌شود.' : $words . ' کلمه بدون اجرای JS قابل خواندن است.', 'محتوای مهم باید سمت سرور رندر شود؛ ربات‌های AI اکثراً JS اجرا نمی‌کنند.', $P( 'very_high' ) );

		$js_links = $xp->query( '//a[starts-with(@href,"javascript:") or @href="#" or not(@href)][@onclick]' )->length + $xp->query( '//*[not(self::a) and not(self::button)][@onclick and contains(@onclick,"location")]' )->length;
		$c[]      = God_Seo_Growth_Report::check( 0 === $js_links ? 'pass' : 'warn', 'لینک‌های قابل خزش', 0 === $js_links ? 'ناوبری با تگ a و href واقعی انجام شده.' : $js_links . ' لینک/دکمه با onclick به‌جای href واقعی.', 'برای ناوبری از <a href="..."> استفاده کنید؛ گوگل onclick را دنبال نمی‌کند.', $P( 'high' ) );

		$lazy_only = 0;
		foreach ( $xp->query( '//img[not(@src) or starts-with(@src,"data:")][@data-src or @data-lazy-src]' ) as $img ) {
			$lazy_only++;
		}
		$c[] = God_Seo_Growth_Report::check( $lazy_only <= 2 ? 'pass' : 'warn', 'لیزی‌لود وابسته به JS', $lazy_only . ' تصویر فقط data-src دارند (بدون src واقعی).', 'از loading="lazy" بومی مرورگر به‌جای لیزی‌لود جاوااسکریپتی استفاده کنید.', $P( 'medium' ) );

		$hashbang = preg_match( '/href=["\'][^"\']*#!/', $html );
		$c[]      = God_Seo_Growth_Report::check( $hashbang ? 'fail' : 'pass', 'URL مبتنی بر Hash (#!)', $hashbang ? 'لینک‌های #! پیدا شد که گوگل ایندکس نمی‌کند.' : 'URLها مبتنی بر hash نیستند.', 'از History API و URLهای واقعی استفاده کنید.', $P( 'high' ) );

		$inline_js = 0;
		foreach ( $xp->query( '//script[not(@src)]' ) as $s ) {
			if ( 'application/ld+json' !== $s->getAttribute( 'type' ) ) {
				$inline_js += strlen( $s->textContent );
			}
		}
		$c[] = God_Seo_Growth_Report::check( $inline_js < 60 * KB_IN_BYTES ? 'pass' : 'warn', 'حجم JS درون‌خطی', God_Seo_Growth_Http::kb( $inline_js ), 'JS درون‌خطی سنگین (مثل داده‌های JSON صفحه‌ساز) پارس را کند می‌کند.', $P( 'medium' ) );

		$ld_in_html = $xp->query( '//script[@type="application/ld+json"]' )->length;
		$c[]        = God_Seo_Growth_Report::check( $ld_in_html ? 'pass' : 'warn', 'اسکیما در HTML خام', $ld_in_html ? 'اسکیما بدون نیاز به JS در دسترس است.' : 'اسکیما در HTML خام نیست (اگر با JS/GTM تزریق می‌شود، ممکن است دیده نشود).', 'اسکیما را سمت سرور خروجی دهید.', $P( 'medium' ) );

		$noscript_main = 0;
		foreach ( $xp->query( '//noscript' ) as $ns ) {
			if ( God_Seo_Helper::word_count( $ns->textContent ) > 80 ) {
				$noscript_main++;
			}
		}
		if ( $noscript_main ) {
			$c[] = God_Seo_Growth_Report::check( 'warn', 'محتوای مهم داخل noscript', 'بخشی از محتوا فقط در noscript است.', 'محتوا را مستقیماً در HTML قرار دهید.', $P( 'medium' ) );
		}
		$speed = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_settings() : array();
		if ( ! empty( $speed['delay_js_execution'] ) ) {
			$c[] = God_Seo_Growth_Report::check( 'info', 'Delay JS فعال است', 'اسکریپت‌های تاخیری تا تعامل کاربر اجرا نمی‌شوند.', 'اسکریپت‌هایی که محتوا، منو یا اسلایدر بالای صفحه را می‌سازند را از لیست تاخیر خارج کنید تا گوگل محتوا را ببیند.', $P( 'medium' ) );
		}
		return $c;
	}

	/**
	 * GEO / AEO readiness on a page.
	 *
	 * @param DOMDocument $doc     Document.
	 * @param DOMXPath    $xp      XPath.
	 * @param array       $ld      JSON-LD info.
	 * @param int         $post_id Post ID.
	 * @return array
	 */
	public static function geo_checks( $doc, $xp, $ld, $post_id ) {
		$c = array();
		$P = function ( $p ) {
			return array(
				'priority' => $p,
				'tags'     => array( 'GEO' ),
			);
		};
		$questions = 0;
		$answered  = 0;
		foreach ( $xp->query( '//h2|//h3' ) as $h ) {
			$t = trim( $h->textContent );
			if ( preg_match( '/[؟?]$|^(چگونه|چطور|چرا|چیست|آیا|کدام|چه|چند|how|what|why|which|when)\b/u', $t ) || preg_match( '/چیست|چگونه|چطور/u', $t ) ) {
				$questions++;
				$next = $h->nextSibling;
				while ( $next && XML_ELEMENT_NODE !== $next->nodeType ) {
					$next = $next->nextSibling;
				}
				if ( $next && 'p' === strtolower( $next->nodeName ) ) {
					$wc = God_Seo_Helper::word_count( $next->textContent );
					if ( $wc >= 15 && $wc <= 80 ) {
						$answered++;
					}
				}
			}
		}
		$c[] = God_Seo_Growth_Report::check( $questions >= 2 ? 'pass' : 'warn', 'تیترهای پرسشی', $questions . ' تیتر به شکل سوال.', 'سوالات واقعی کاربران را به‌صورت H2/H3 بیاورید (مطابق کوئری‌های AI).', $P( 'high' ) );
		$c[] = God_Seo_Growth_Report::check( $questions && $answered / max( 1, $questions ) >= 0.6 ? 'pass' : 'warn', 'پاسخ مستقیم (Answer-First)', $answered . ' سوال با پاسخ کوتاه ۱۵ تا ۸۰ کلمه‌ای بلافاصله بعد از تیتر.', 'بلافاصله زیر هر سوال یک پاسخ ۴۰ تا ۶۰ کلمه‌ای شفاف بنویسید؛ مدل‌های AI همین پاراگراف را نقل می‌کنند.', $P( 'high' ) );
		$lists = $xp->query( '//ul|//ol' )->length;
		$tables = $xp->query( '//table' )->length;
		$c[]   = God_Seo_Growth_Report::check( $lists + $tables >= 2 ? 'pass' : 'warn', 'لیست و جدول', $lists . ' لیست و ' . $tables . ' جدول.', 'داده‌های قابل مقایسه را در جدول و مراحل را در لیست شماره‌دار بیاورید.', $P( 'medium' ) );
		$faq = in_array( 'FAQPage', $ld['types'], true );
		$c[] = God_Seo_Growth_Report::check( $faq ? 'pass' : 'warn', 'اسکیمای FAQPage', $faq ? 'دارد' : 'ندارد', 'بخش سوالات متداول + اسکیمای FAQ اضافه کنید.', $P( 'medium' ) );
		$text = God_Seo_Growth_Http::main_text( $doc );
		$stats = preg_match_all( '/\d+(\.\d+)?\s*(%|٪|درصد|میلیون|هزار)/u', God_Seo_Helper::normalize_persian( $text ) );
		$c[]   = God_Seo_Growth_Report::check( $stats >= 2 ? 'pass' : 'warn', 'آمار و داده‌های قابل استناد', $stats . ' آمار/عدد مشخص.', 'محتوای دارای آمار و منبع، ۳۰ تا ۴۰ درصد بیشتر در پاسخ‌های AI استناد می‌شود.', $P( 'medium' ) );
		if ( $post_id ) {
			$sum = (string) get_post_meta( $post_id, '_god_seo_ai_summary', true );
			$c[] = God_Seo_Growth_Report::check( '' !== $sum ? 'pass' : 'warn', 'خلاصه برای هوش مصنوعی (AI Summary)', '' !== $sum ? 'تنظیم شده' : 'تنظیم نشده', 'در متاباکس، خلاصه ۲ تا ۳ جمله‌ای «AI Summary» بنویسید (در llms.txt استفاده می‌شود).', $P( 'medium' ) );
			$age = ( time() - get_post_modified_time( 'U', true, $post_id ) ) / DAY_IN_SECONDS;
			$c[] = God_Seo_Growth_Report::check( $age < 365 ? 'pass' : 'warn', 'تازگی محتوا', 'آخرین به‌روزرسانی ' . (int) $age . ' روز پیش.', 'موتورهای AI محتوای به‌روز را ترجیح می‌دهند؛ سالی یک‌بار به‌روزرسانی کنید.', $P( 'medium' ) );
		}
		return $c;
	}

	/**
	 * AI action plan for the last audited page.
	 *
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function ai_plan() {
		$last = get_option( 'god_seo_growth_page_audit', array() );
		if ( empty( $last['summary'] ) ) {
			return array(
				'ok'      => false,
				'message' => 'ابتدا یک صفحه را تحلیل کنید.',
				'output'  => '',
			);
		}
		$s    = $last['summary'];
		// Fixes for failed checks are already listed by the rule-based plan; AI only adds what rules cannot.
		$resp = God_Seo_Growth_Ai::ask(
			'page_plan',
			"صفحه: {$last['url']}\nکلمه کلیدی: {$last['keyword']}\nعنوان: {$s['title']}\nH1: {$s['h1']}\nکلمات: {$s['words']}\n" .
			"خلاصه متن:\n" . mb_substr( $s['excerpt'], 0, 800 ) . "\n\n" .
			'فقط این ۳ مورد: ۱) یک عنوان و یک متای بهتر ۲) فهرست H2/H3 برای پوشش کامل نیت جستجو و سوالات کاربران ۳) سه شکاف محتوایی برای GEO (پاسخ مستقیم/جدول/آمار).'
		);
		return array(
			'ok'      => $resp['success'],
			'message' => $resp['success'] ? 'برنامه اقدام آماده شد.' : $resp['error'],
			'output'  => $resp['content'],
		);
	}

	/**
	 * Get a meta tag content by name.
	 *
	 * @param DOMXPath $xp   XPath.
	 * @param string   $name Name.
	 * @return string
	 */
	private static function meta( $xp, $name ) {
		$n = $xp->query( '//meta[@name="' . $name . '"]/@content' )->item( 0 );
		return $n ? trim( $n->nodeValue ) : '';
	}
}
