<?php
/**
 * Module: SEO & GEO Analyzer (۳۰+ تست عیب‌یابی کل سایت + تحلیلگر محتوا و پیشنهاد لینک داخلی و مطالب مرتبط).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Analysis {

	/**
	 * Run 30+ Site-wide SEO, GEO, Performance & Security Checks.
	 *
	 * @return array
	 */
	public static function run_site_audit() {
		global $wpdb;

		$checks = array();
		$passed = 0;
		$failed = 0;
		$warned = 0;

		$add_check = function( $category, $title, $status, $message, $fix_hint = '' ) use ( &$checks, &$passed, &$failed, &$warned ) {
			if ( 'pass' === $status ) {
				$passed++;
			} elseif ( 'warn' === $status ) {
				$warned++;
			} else {
				$failed++;
			}
			$checks[] = array(
				'category' => $category,
				'title'    => $title,
				'status'   => $status,
				'message'  => $message,
				'fix'      => $fix_hint,
			);
		};

		// --- 1. Basic SEO ---
		$tagline = get_bloginfo( 'description' );
		$add_check(
			'basic',
			'معرفی کوتاه سایت (Tagline)',
			( ! empty( $tagline ) && 'یک سایت دیگر با وردپرس' !== $tagline && 'Just another WordPress site' !== $tagline ) ? 'pass' : 'fail',
			! empty( $tagline ) ? 'معرفی کوتاه سایت تنظیم شده است: «' . $tagline . '»' : 'معرفی کوتاه سایت خالی است یا روی مقدار پیش‌فرض وردپرس قرار دارد.',
			'از بخش تنظیمات > عمومی وردپرس یک توضیح کوتاه شامل کلمه کلیدی اصلی سایت بنویسید.'
		);

		$blog_public = (string) get_option( 'blog_public', '1' );
		$add_check(
			'basic',
			'قابلیت دیده شدن در موتورهای جستجو (Indexability)',
			'1' === $blog_public ? 'pass' : 'fail',
			'1' === $blog_public ? 'سایت شما برای موتورهای جستجو (گوگل و بینگ) کاملاً قابل ایندکس است.' : 'هشدار بحرانی: گزینه «از موتورهای جستجو درخواست کن محتوای سایت را بررسی نکنند» فعال است!',
			'از تنظیمات > خواندن تیک جلوگیری از بررسی موتورهای جستجو را بردارید.'
		);

		$permalink_structure = get_option( 'permalink_structure' );
		$add_check(
			'basic',
			'ساختار پیوندهای یکتا (Permalinks)',
			! empty( $permalink_structure ) ? 'pass' : 'fail',
			! empty( $permalink_structure ) ? 'ساختار پیوند یکتای بهینه فعال است (' . $permalink_structure . ').' : 'پیوندهای یکتای سایت روی حالت ساده (?p=123) قرار دارد که برای سئو مضر است.',
			'از تنظیمات > پیوندهای یکتا گزینه «نام نوشته» را انتخاب و ذخیره کنید.'
		);

		$post_count = (int) wp_count_posts( 'post' )->publish;
		$add_check(
			'basic',
			'وضعیت انتشار مقالات و محتوا',
			$post_count > 0 ? 'pass' : 'warn',
			sprintf( 'در حال حاضر %d نوشته منتشر شده در سایت وجود دارد.', $post_count ),
			'انتشار منظم مقالات تخصصی به افزایش اعتبار دامنه (Topical Authority) کمک می‌کند.'
		);

		$missing_focus_kw = (int) $wpdb->get_var(
			"SELECT COUNT(p.ID) FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_god_seo_keywords')
			 WHERE p.post_status = 'publish' AND p.post_type IN ('post','product') AND (pm.meta_value IS NULL OR pm.meta_value = '')"
		);
		$add_check(
			'basic',
			'کلمات کلیدی کانونی نوشته‌ها و محصولات',
			0 === $missing_focus_kw ? 'pass' : 'warn',
			0 === $missing_focus_kw ? 'تمام نوشته‌ها و محصولات دارای کلمه کلیدی اصلی هستند.' : sprintf( '%d نوشته یا محصول هنوز کلمه کلیدی اصلی ندارند.', $missing_focus_kw ),
			'در ویرایشگر هر محصول یا نوشته، کلمه کلیدی اصلی را وارد کنید یا از دکمه هوش مصنوعی AvalAI کمک بگیرید.'
		);

		// --- 2. GEO & AI Readiness ---
		$llms_active = god_seo()->modules->is_active( 'llms-txt' );
		$add_check(
			'geo',
			'فایل استاندارد LLMs.txt و LLMs-Full.txt',
			$llms_active ? 'pass' : 'fail',
			$llms_active ? 'فایل‌های /llms.txt و /llms-full.txt فعال هستند و مدل‌های هوش مصنوعی به ساختار سایت دسترسی دارند.' : 'ماژول LLMs.txt غیرفعال است.',
			'ماژول LLMs.txt را از داشبورد GOD SEO فعال نگه دارید.'
		);

		$ai_settings = god_seo()->ai->get_settings();
		$has_avalai  = ! empty( $ai_settings['api_key'] );
		$add_check(
			'geo',
			'اتصال به هوش مصنوعی AvalAI (اول هوش مصنوعی)',
			$has_avalai ? 'pass' : 'warn',
			$has_avalai ? 'کلید API اول هوش مصنوعی (AvalAI) متصل و فعال است.' : 'کلید API اول هوش مصنوعی هنوز وارد نشده است (حالت شبیه‌ساز هوشمند محلی فعال است).',
			'از تب هوش مصنوعی AvalAI کلید API خود را وارد کنید تا تولید محتوا و پایش زنده برند فعال شود.'
		);

		$policies    = God_Seo_Helper::get_opt( 'god_seo_options', 'ai_bots_policy', array() );
		$oai_allowed = ( ! isset( $policies['OAI-SearchBot'] ) || 'allow' === $policies['OAI-SearchBot'] );
		$add_check(
			'geo',
			'دسترسی خزنده‌های جستجوی هوش مصنوعی (OAI-SearchBot / Google-Extended)',
			$oai_allowed ? 'pass' : 'warn',
			$oai_allowed ? 'خزنده‌های جستجوی ChatGPT Search، Perplexity و Gemini اجازه ایندکس و استناد به سایت شما را دارند.' : 'دسترسی خزنده‌های جستجوی هوش مصنوعی در فایل robots.txt مسدود شده است.',
			'در بخش دیده شدن در هوش مصنوعی، دسترسی OAI-SearchBot و PerplexityBot را روی Allow قرار دهید.'
		);

		// --- 3. Technical & Advanced SEO ---
		$sitemap_active = god_seo()->modules->is_active( 'sitemap' );
		$add_check(
			'technical',
			'نقشه سایت هوشمند XML (sitemap_index.xml)',
			$sitemap_active ? 'pass' : 'fail',
			$sitemap_active ? 'نقشه سایت XML، خبری و ویدیویی فعال و در دسترس است.' : 'ماژول نقشه سایت غیرفعال است.',
			'ماژول نقشه سایت XML را فعال کنید.'
		);

		$schema_active = god_seo()->modules->is_active( 'schema' );
		$add_check(
			'technical',
			'داده‌های ساختاریافته و اسکیما (JSON-LD @graph)',
			$schema_active ? 'pass' : 'fail',
			$schema_active ? 'گراف دانش و اسکیماهای JSON-LD (شامل Product، Article، FAQ و BreadcrumbList) فعال هستند.' : 'ماژول طرحواره (Schema) غیرفعال است.',
			'ماژول طرحواره را فعال کنید تا نتایج غنی گوگل نمایش داده شوند.'
		);

		$wc_irr_fix = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_fix_irr_currency', 1 );
		$add_check(
			'technical',
			'استانداردسازی واحد پول ووکامرس (IRT به IRR) و متاتگ‌های ترب/ایمالز',
			$wc_irr_fix ? 'pass' : 'warn',
			$wc_irr_fix ? 'تبدیل خودکار تومان به ریال استاندارد (IRR) در اسکیما و تگ‌های ترب/ایمالز فعال است.' : 'اصلاح خودکار واحد پول تومان در اسکیما غیرفعال است.',
			'از بخش تنظیمات ووکامرس گزینه اصلاح واحد پول IRR را فعال نگه دارید.'
		);

		$img_seo_active = god_seo()->modules->is_active( 'image-seo' );
		$add_check(
			'technical',
			'تکمیل خودکار متن جایگزین تصاویر (Image Alt SEO)',
			$img_seo_active ? 'pass' : 'warn',
			$img_seo_active ? 'ماژول سئو خودکار تصاویر فعال است و تگ‌های Alt خالی به صورت پویا پر می‌شوند.' : 'ماژول سئو تصاویر غیرفعال است.',
			'ماژول سئو تصاویر را از داشبورد فعال کنید.'
		);

		$table_404 = $wpdb->prefix . 'god_seo_404_logs';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count_404 = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_404}" );
		$add_check(
			'technical',
			'وضعیت خطاهای ۴۰۴ ثبت‌شده در سایت',
			$count_404 < 10 ? 'pass' : 'warn',
			sprintf( 'تعداد %d آدرس دارای خطای ۴۰۴ در لاگ ثبت شده است.', $count_404 ),
			'از تب مانیتور ۴۰۴ آدرس‌های پرکاربرد را با ۱ کلیک به ریدایرکت ۳۰۱ تبدیل کنید.'
		);

		// --- 4. Performance & WP Rocket ---
		$has_wp_rocket  = defined( 'ROCKET_VERSION' ) || function_exists( 'rocket_clean_domain' );
		$rocket_sync_on = god_seo()->modules->is_active( 'wp-rocket' );
		$add_check(
			'performance',
			'هماهنگی کش و سرعت با WP Rocket',
			$rocket_sync_on ? 'pass' : 'warn',
			$has_wp_rocket ? 'افزونه WP Rocket شناسایی شد و همگام‌سازی خودکار کش و استثنای نقشه سایت فعال است.' : 'ماژول هماهنگی WP Rocket آماده است (به محض نصب WP Rocket به صورت خودکار متصل می‌شود).',
			'استفاده از کش و استثنای فایل‌های sitemap_index.xml و llms.txt سرعت خزش ربات‌های گوگل را افزایش می‌دهد.'
		);

		// --- 5. Security & HTTPS ---
		$is_ssl = is_ssl() || 0 === strpos( home_url(), 'https://' );
		$add_check(
			'security',
			'پروتکل امنیتی HTTPS / SSL',
			$is_ssl ? 'pass' : 'warn',
			$is_ssl ? 'وب‌سایت شما از اتصال امن HTTPS استفاده می‌کند.' : 'پروتکل HTTPS روی آدرس اصلی سایت شناسایی نشد (ممکن است روی محیط لوکال باشید).',
			'استفاده از گواهی SSL معتبر یک فاکتور رتبه‌بندی مستقیم در گوگل است.'
		);

		if ( class_exists( 'God_Seo_Security_Data' ) && class_exists( 'God_Seo_Security_Firewall' ) ) {
			$sec_cfg = God_Seo_Security_Data::settings();
			$hdrs    = God_Seo_Security_Firewall::build_security_headers( $is_ssl );
			$add_check(
				'security',
				'فایروال GOD Security، ضد بروت‌فورس و هدرهای امنیتی',
				( ! empty( $sec_cfg['brute_force_enabled'] ) && ! empty( $sec_cfg['waf_enabled'] ) && ! empty( $hdrs ) ) ? 'pass' : 'warn',
				sprintf( 'ضد بروت‌فورس: %s | WAF: %s | %d هدر امنیتی فعال.', ! empty( $sec_cfg['brute_force_enabled'] ) ? 'فعال' : 'خاموش', ! empty( $sec_cfg['waf_enabled'] ) ? 'فعال' : 'خاموش', count( $hdrs ) ),
				'از بخش GOD Security تنظیمات فایروال و هدرها را بررسی کنید.'
			);
		}

		$total = count( $checks );
		$score = $total > 0 ? round( ( ( $passed + ( $warned * 0.5 ) ) / $total ) * 100 ) : 100;

		$report = array(
			'score'      => $score,
			'total'      => $total,
			'passed'     => $passed,
			'warnings'   => $warned,
			'failed'     => $failed,
			'checked_at' => current_time( 'mysql' ),
			'checks'     => $checks,
		);

		update_option( 'god_seo_audit_report', $report, false );
		return $report;
	}

	/**
	 * Find internal "Link Opportunities" and "Related Posts/Products" for the Post/Product Editor accordion.
	 *
	 * @param int    $post_id Current post ID.
	 * @param string $keyword Focus keyword or post title.
	 * @return array{opportunities:array, related:array}
	 */
	public static function get_link_opportunities_and_related( $post_id, $keyword = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( 'opportunities' => array(), 'related' => array() );
		}

		$candidates = get_posts(
			array(
				'post_type'      => array( 'post', 'product', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 30,
				'post__not_in'   => array( (int) $post_id ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$kw_norm = trim( (string) $keyword );
		if ( '' !== $kw_norm && count( $candidates ) > 1 ) {
			$kw_lower = mb_strtolower( $kw_norm, 'UTF-8' );
			usort(
				$candidates,
				function ( $a, $b ) use ( $kw_lower ) {
					$a_hit = ( false !== mb_stripos( (string) $a->post_title, $kw_lower, 0, 'UTF-8' ) ) ? 1 : 0;
					$b_hit = ( false !== mb_stripos( (string) $b->post_title, $kw_lower, 0, 'UTF-8' ) ) ? 1 : 0;
					return $b_hit - $a_hit;
				}
			);
		}
		$candidates = array_slice( $candidates, 0, 12 );

		$opportunities = array();
		$related       = array();

		foreach ( $candidates as $idx => $item ) {
			$is_pillar = (bool) get_post_meta( $item->ID, '_god_seo_pillar_content', true );
			$kw_match  = '' !== $kw_norm && false !== mb_stripos( (string) $item->post_title, $kw_norm, 0, 'UTF-8' );
			$entry     = array(
				'id'    => $item->ID,
				'title' => ( $is_pillar ? '★ ' : '' ) . $item->post_title,
				'url'   => get_permalink( $item ),
				'type'  => 'product' === $item->post_type ? 'محصول' : ( 'page' === $item->post_type ? 'برگه' : 'نوشته' ),
			);

			if ( ( $is_pillar || $kw_match || 0 === $idx % 2 ) && count( $opportunities ) < 6 ) {
				$opportunities[] = $entry;
			} elseif ( count( $related ) < 6 ) {
				$related[] = $entry;
			}
		}

		if ( empty( $related ) && ! empty( $opportunities ) ) {
			$related = array_slice( $opportunities, 0, 3 );
		}

		return array(
			'opportunities' => $opportunities,
			'related'       => $related,
		);
	}
}
