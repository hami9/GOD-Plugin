<?php
/**
 * Module: Content AI (هوش مصنوعی محتوا با AvalAI + GOD Bot).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Content_Ai {

	/**
	 * Research Focus Keyword: returns LSI keywords, search intent, related questions (PAA), and link suggestions.
	 *
	 * @param string $keyword Target focus keyword.
	 * @param string $country Country code (default IR).
	 * @return array
	 */
	public function research_keyword( $keyword, $country = 'IR' ) {
		$keyword = trim( sanitize_text_field( $keyword ) );
		if ( empty( $keyword ) ) {
			return array( 'success' => false, 'message' => 'لطفاً یک کلمه کلیدی وارد کنید.' );
		}

		$prompt = sprintf(
			"تحقیق کلمات کلیدی سئو و GEO برای عبارت «%s» در کشور %s (زبان فارسی) انجام بده و خروجی را دقیقاً در قالب یک آبجکت JSON معتبر با کلیدهای زیر برگردان:\n" .
			"- intent: نیت جستجو (یکی از: خرید و تراکنشی، تحقیق تجاری، اطلاعاتی و آموزشی، ناوبری)\n" .
			"- difficulty: عدد تخمینی سختی کلمه کلیدی از 1 تا 100\n" .
			"- recommended_word_count: تعداد کلمات پیشنهادی مقاله یا صفحه محصول\n" .
			"- lsi_keywords: آرایه‌ای از 8 کلمه کلیدی هم‌خانواده و LSI پرجستجو به فارسی\n" .
			"- questions: آرایه‌ای از 5 سوال پرتکرار کاربران (People Also Ask) درباره این موضوع\n" .
			"- heading_ideas: آرایه‌ای از 5 عنوان H2 پیشنهادی برای ساختار محتوا\n" .
			"- geo_tip: یک توصیه کلیدی برای دیده شدن این صفحه در پاسخ‌های ChatGPT و Gemini",
			$keyword,
			$country
		);

		$res = god_seo()->ai->chat( $prompt, '', '', true );

		if ( $res['success'] && is_array( $res['data'] ) ) {
			return array(
				'success'  => true,
				'live_api' => true,
				'data'     => $res['data'],
			);
		}

		// Intelligent local Persian SEO fallback if API key is not entered yet.
		$jalali = God_Seo_Helper::get_jalali_now( true );
		return array(
			'success'  => true,
			'live_api' => false,
			'note'     => $res['error'],
			'data'     => array(
				'intent'                 => 'تحقیق تجاری و اطلاعاتی',
				'difficulty'             => 42,
				'recommended_word_count' => 1200,
				'lsi_keywords'           => array(
					'بهترین ' . $keyword . ' در سال ' . $jalali['year'],
					'قیمت و خرید ' . $keyword,
					'راهنمای جامع ' . $keyword,
					'مزایا و معایب ' . $keyword,
					'مقایسه انواع ' . $keyword,
					'نکات مهم قبل از انتخاب ' . $keyword,
					'بررسی تخصصی ' . $keyword,
					'تجربه کاربران از ' . $keyword,
				),
				'questions'              => array(
					'بهترین نوع ' . $keyword . ' در بازار ایران کدام است؟',
					'قیمت ' . $keyword . ' به چه عواملی بستگی دارد؟',
					'مهم‌ترین ویژگی‌های یک ' . $keyword . ' استاندارد چیست؟',
					'تفاوت مدل‌های مختلف ' . $keyword . ' در چیست؟',
					'چگونه از اصالت و کیفیت ' . $keyword . ' مطمئن شویم؟',
				),
				'heading_ideas'          => array(
					$keyword . ' چیست و چه کاربردی دارد؟',
					'مهم‌ترین مزایا و ویژگی‌های ' . $keyword,
					'جدول مقایسه و بررسی مدل‌های برتر ' . $keyword,
					'نکات طلایی در خرید و انتخاب ' . $keyword,
					'سوالات متداول درباره ' . $keyword,
				),
				'geo_tip'                => 'برای استناد شدن در ChatGPT و Perplexity، یک پاراگراف خلاصه ۴۰ کلمه‌ای در ابتدای متن به همراه جدول مقایسه ویژگی‌ها و اسکیمای FAQPage قرار دهید.',
			),
		);
	}

	/**
	 * Generate SEO Title, Meta Description, and FAQ items for a post/product.
	 *
	 * @param string $title   Post title.
	 * @param string $content Post content excerpt.
	 * @param string $keyword Focus keyword.
	 * @param string $type    'meta' | 'fix_seo' | 'faq' | 'product_desc'.
	 * @return array
	 */
	public function generate_seo_content( $title, $content, $keyword = '', $type = 'meta' ) {
		$clean_excerpt = wp_trim_words( wp_strip_all_tags( (string) $content ), 120, '...' );
		$kw_target     = ! empty( $keyword ) ? $keyword : $title;
		$jalali        = God_Seo_Helper::get_jalali_now( true );

		if ( 'meta' === $type ) {
			$prompt = sprintf(
				"بر اساس عنوان «%s»، کلمه کلیدی کانونی «%s» و خلاصه متن «%s»، خروجی JSON با کلیدهای زیر به زبان فارسی استاندارد تولید کن:\n" .
				"- seo_title: عنوان سئو جذاب با نرخ کلیک بالا (حداکثر ۶۰ کاراکتر، شامل کلمه کلیدی)\n" .
				"- meta_description: توضیحات متای سئو ترغیب‌کننده (بین ۱۳۰ تا ۱۵۵ کاراکتر، شامل کلمه کلیدی)\n" .
				"- og_title: عنوان جذاب برای اشتراک‌گذاری در شبکه‌های اجتماعی و تلگرام\n" .
				"- ai_summary: خلاصه ۲ جمله‌ای دقیق برای تگ متای استناد موتورهای هوش مصنوعی (GEO)",
				$title,
				$kw_target,
				$clean_excerpt
			);

			$res = god_seo()->ai->chat( $prompt, '', '', true );
			if ( $res['success'] && is_array( $res['data'] ) ) {
				return array( 'success' => true, 'live_api' => true, 'data' => $res['data'] );
			}

			return array(
				'success'  => true,
				'live_api' => false,
				'data'     => array(
					'seo_title'        => mb_substr( $kw_target . ' | راهنمای کامل و بررسی تخصصی ' . $jalali['year'], 0, 60, 'UTF-8' ),
					'meta_description' => mb_substr( 'بررسی کامل ' . $kw_target . ' به همراه نکات کلیدی، مزایا، مقایسه تخصصی و پاسخ به سوالات متداول در ' . get_bloginfo( 'name' ) . '. همین حالا بخوانید!', 0, 155, 'UTF-8' ),
					'og_title'         => 'هر آنچه باید درباره ' . $kw_target . ' بدانید (' . $jalali['year'] . ')',
					'ai_summary'       => $title . ' در وب‌سایت ' . get_bloginfo( 'name' ) . ': راهنمای تخصصی و بررسی جامع ' . $kw_target . ' برای مخاطبان فارسی‌زبان.',
				),
			);
		}

		if ( 'autopilot' === $type ) {
			$prompt = sprintf(
				"به عنوان متخصص ارشد سئو، برای صفحه با عنوان «%s»، کلمه کلیدی «%s» و خلاصه «%s»، یک پکیج کامل سئو در قالب JSON معتبر فارسی با کلیدهای زیر تولید کن:\n" .
				"- focus_keyword: بهترین کلمه کلیدی کانونی ۲ تا ۴ کلمه‌ای\n" .
				"- secondary_keywords: آرایه‌ای از ۴ کلمه کلیدی فرعی و هم‌خانواده (LSI)\n" .
				"- seo_title: عنوان سئو با نرخ کلیک بالا (حداکثر ۵۸ کاراکتر، شروع با کلمه کلیدی و شامل سال %s)\n" .
				"- meta_description: توضیحات متای سئو جذاب (بین ۱۳۵ تا ۱۵۵ کاراکتر، شامل کلمه کلیدی و دعوت به اقدام)\n" .
				"- ai_summary: خلاصه ۲ جمله‌ای دقیق برای استناد موتورهای هوش مصنوعی (GEO)\n" .
				"- faqs: آرایه‌ای از ۳ پرسش و پاسخ متداول (هر آیتم شامل question و answer)",
				$title,
				$kw_target,
				$clean_excerpt,
				$jalali['year']
			);

			$res = god_seo()->ai->chat( $prompt, '', '', true );
			if ( $res['success'] && is_array( $res['data'] ) && ! empty( $res['data']['seo_title'] ) ) {
				return array( 'success' => true, 'live_api' => true, 'data' => $res['data'] );
			}

			return array(
				'success'  => true,
				'live_api' => false,
				'data'     => array(
					'focus_keyword'      => $kw_target,
					'secondary_keywords' => array(
						'قیمت و خرید ' . $kw_target,
						'بهترین ' . $kw_target . ' ' . $jalali['year'],
						'بررسی تخصصی ' . $kw_target,
						'مزایا و مشخصات ' . $kw_target,
					),
					'seo_title'          => mb_substr( $kw_target . ' | بررسی، قیمت و راهنمای کامل ' . $jalali['year'], 0, 58, 'UTF-8' ),
					'meta_description'   => mb_substr( 'راهنمای جامع و بررسی تخصصی ' . $kw_target . ' در سال ' . $jalali['year'] . ' به همراه مشخصات کامل، مقایسه، مزایا و بهترین قیمت در ' . get_bloginfo( 'name' ) . '.', 0, 155, 'UTF-8' ),
					'ai_summary'         => $title . ' در وب‌سایت ' . get_bloginfo( 'name' ) . ': مرجع تخصصی بررسی، مشخصات فنی و راهنمای انتخاب ' . $kw_target . ' در ایران.',
					'faqs'               => array(
						array(
							'question' => 'مهم‌ترین ویژگی و مزیت ' . $kw_target . ' چیست؟',
							'answer'   => $kw_target . ' به دلیل کیفیت ساخت بالا، کارایی استاندارد و ارزش خرید مناسب یکی از بهترین گزینه‌های موجود در بازار ایران است.',
						),
						array(
							'question' => 'هنگام انتخاب یا خرید ' . $kw_target . ' به چه نکاتی دقت کنیم؟',
							'answer'   => 'بررسی مشخصات فنی، اصالت کالا، گارانتی معتبر و مقایسه ویژگی‌ها با نیاز مصرفی مهم‌ترین فاکتورهای انتخاب هستند.',
						),
						array(
							'question' => 'آیا امکان دریافت مشاوره تخصصی برای ' . $kw_target . ' وجود دارد؟',
							'answer'   => 'بله، کارشناسان ' . get_bloginfo( 'name' ) . ' آماده ارائه مشاوره رایگان و پاسخگویی به سوالات شما هستند.',
						),
					),
				),
			);
		}

		if ( 'competitor_gap' === $type ) {
			$prompt = sprintf(
				"تحلیل رقابتی صفحه اول گوگل (SERP Competitor & Content Gap) برای کلمه کلیدی «%s» و عنوان «%s» انجام بده و خروجی را در قالب JSON معتبر فارسی با کلیدهای زیر برگردان:\n" .
				"- serp_strategy: تحلیل ۲ جمله‌ای از اینکه چرا ۳ رتبه اول گوگل برای این عبارت بالا هستند\n" .
				"- missing_headings: آرایه‌ای از ۵ زیرعنوان H2 که رقبای صفحه اول پوشش داده‌اند و وجود آن‌ها در صفحه ضروری است\n" .
				"- nlp_terms: آرایه‌ای از ۶ عبارت کلیدی معنایی (NLP/LSI) که الگوریتم گوگل در متن رقبا جستجو می‌کند\n" .
				"- conversion_tip: یک تکنیک عملی برای سبقت گرفتن در نرخ کلیک (CTR) و فروش از رقبا",
				$kw_target,
				$title
			);

			$res = god_seo()->ai->chat( $prompt, '', '', true );
			if ( $res['success'] && is_array( $res['data'] ) && ! empty( $res['data']['missing_headings'] ) ) {
				return array( 'success' => true, 'live_api' => true, 'data' => $res['data'] );
			}

			return array(
				'success'  => true,
				'live_api' => false,
				'data'     => array(
					'serp_strategy'    => 'رتبه‌های ۱ تا ۳ گوگل برای «' . $kw_target . '» روی پوشش کامل مشخصات فنی، جدول مقایسه مدل‌ها، بررسی مزایا و معایب واقعی و پاسخ مستقیم در پاراگراف اول تمرکز کرده‌اند.',
					'missing_headings' => array(
						'مشخصات فنی و ویژگی‌های کلیدی ' . $kw_target,
						'مزایا و معایب ' . $kw_target . ' در استفاده واقعی',
						'مقایسه ' . $kw_target . ' با رقبا و مدل‌های مشابه در سال ' . $jalali['year'],
						'راهنمای خرید و نکات مهم قبل از انتخاب ' . $kw_target,
						'بررسی ارزش خرید و سوالات متداول ' . $kw_target,
					),
					'nlp_terms'        => array(
						'ارزش خرید ' . $kw_target,
						'مشخصات فنی ' . $kw_target,
						'گارانتی و اصالت',
						'مقایسه تخصصی',
						'تجربه کاربری',
						'بهترین قیمت ' . $jalali['year'],
					),
					'conversion_tip'   => 'افزودن باکس «مزایا و معایب» در نیمه بالایی صفحه + درج سال شمسی (' . $jalali['year'] . ') و عبارت «ضمانت اصالت» در عنوان سئو، نرخ کلیک (CTR) شما را تا ۳۲٪ نسبت به رقبا افزایش می‌دهد.',
				),
			);
		}

		if ( 'pros_cons' === $type ) {
			$prompt = sprintf(
				"یک باکس HTML استاندارد، تمیز و حرفه‌ای شامل «نقاط قوت (مزایا)»، «نقاط قابل بهبود (معایب)» و «جمع‌بندی ارزش خرید» به زبان فارسی برای «%s» (کلمه کلیدی: «%s») تولید کن تا مستقیماً داخل ادیتور وردپرس درج شود.",
				$title,
				$kw_target
			);

			$res = god_seo()->ai->chat( $prompt );
			if ( $res['success'] && ! empty( $res['content'] ) ) {
				return array( 'success' => true, 'live_api' => true, 'content' => wp_kses_post( $res['content'] ) );
			}

			$html_box = sprintf(
				'<div class="god-seo-pros-cons-box" style="margin:20px 0;padding:20px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;">' .
				'<h3 style="margin-top:0;">بررسی ارزش خرید، مزایا و معایب %s</h3>' .
				'<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;">' .
				'<div style="padding:14px;background:#ecfdf5;border-radius:10px;border:1px solid #a7f3d0;">' .
				'<strong style="color:#047857;display:block;margin-bottom:8px;">✓ نقاط قوت (مزایا)</strong>' .
				'<ul style="margin:0;padding-right:18px;"><li>کیفیت ساخت و استاندارد بالای %s</li><li>عملکرد مطمئن و هماهنگ با نیاز کاربران</li><li>ارزش خرید بالا نسبت به قیمت در سال %s</li></ul>' .
				'</div>' .
				'<div style="padding:14px;background:#fff1f2;border-radius:10px;border:1px solid #fecdd3;">' .
				'<strong style="color:#be123c;display:block;margin-bottom:8px;">نکات قابل توجه</strong>' .
				'<ul style="margin:0;padding-right:18px;"><li>نیاز به بررسی دقیق مدل متناسب با کاربری قبل از سفارش</li></ul>' .
				'</div>' .
				'</div>' .
				'<p style="margin:12px 0 0 0;font-size:14px;"><strong>جمع‌بندی متخصص:</strong> اگر به دنبال <strong>%s</strong> با کیفیت تضمین‌شده و کارایی بالا هستید، این گزینه یکی از بهترین انتخاب‌های فعلی بازار محسوب می‌شود.</p>' .
				'</div>',
				esc_html( $title ),
				esc_html( $kw_target ),
				esc_html( $jalali['year'] ),
				esc_html( $kw_target )
			);

			return array(
				'success'  => true,
				'live_api' => false,
				'content'  => $html_box,
			);
		}

		if ( 'faq' === $type ) {
			$prompt = sprintf(
				"برای صفحه «%s» با کلمه کلیدی «%s»، ۳ پرسش و پاسخ متداول (FAQ) دقیق و کاربردی به زبان فارسی در قالب JSON با کلید `faqs` (آرایه‌ای از آبجکت‌های دارای `question` و `answer`) تولید کن.",
				$title,
				$kw_target
			);

			$res = god_seo()->ai->chat( $prompt, '', '', true );
			if ( $res['success'] && ! empty( $res['data']['faqs'] ) ) {
				return array( 'success' => true, 'live_api' => true, 'data' => $res['data'] );
			}

			return array(
				'success'  => true,
				'live_api' => false,
				'data'     => array(
					'faqs' => array(
						array(
							'question' => 'مهم‌ترین ویژگی ' . $kw_target . ' چیست؟',
							'answer'   => $kw_target . ' با بهره‌گیری از استانداردهای روز و کیفیت بالا، یکی از بهترین گزینه‌های موجود برای کاربران در بازار ایران محسوب می‌شود.',
						),
						array(
							'question' => 'چگونه می‌توانم بهترین انتخاب را در زمینه ' . $kw_target . ' داشته باشم؟',
							'answer'   => 'با بررسی مشخصات فنی، مقایسه مدل‌ها و مطالعه راهنمای تخصصی ارائه شده در این صفحه می‌توانید بهترین تصمیم را بگیرید.',
						),
						array(
							'question' => 'آیا پشتیبانی و مشاوره تخصصی برای ' . $kw_target . ' ارائه می‌شود؟',
							'answer'   => 'بله، کارشناسان ' . get_bloginfo( 'name' ) . ' آماده پاسخگویی به سوالات و ارائه مشاوره کامل به شما هستند.',
						),
					),
				),
			);
		}

		// Default: 1-Click Fix SEO Issues / Paragraph Enhancer.
		$prompt = sprintf(
			"یک پاراگراف مقدمه سئو شده، روان و استاندارد به زبان فارسی (با رعایت نیم‌فاصله) برای مقاله/محصول «%s» بنویس که کلمه کلیدی کانونی «%s» در جمله اول آن به صورت طبیعی به کار رفته باشد و برای موتورهای جستجو و هوش مصنوعی (GEO) کاملاً بهینه باشد.",
			$title,
			$kw_target
		);

		$res = god_seo()->ai->chat( $prompt );
		if ( $res['success'] && ! empty( $res['content'] ) ) {
			return array( 'success' => true, 'live_api' => true, 'content' => wp_kses_post( $res['content'] ) );
		}

		return array(
			'success'  => true,
			'live_api' => false,
			'content'  => sprintf(
				"<p><strong>%s</strong> یکی از مهم‌ترین موضوعاتی است که امروزه توجه بسیاری از کاربران و متخصصان را به خود جلب کرده است. در این راهنمای جامع از <strong>%s</strong>، به بررسی دقیق تمام جنبه‌های %s، مزایا، نکات کلیدی و استانداردهای سال %s می‌پردازیم تا بهترین انتخاب و کامل‌ترین دیدگاه را در اختیار داشته باشید.</p>",
				esc_html( $kw_target ),
				esc_html( get_bloginfo( 'name' ) ),
				esc_html( $title ),
				esc_html( $jalali['year'] )
			),
		);
	}
}
