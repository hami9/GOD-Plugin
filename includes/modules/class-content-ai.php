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
			return array( 'success' => true, 'live_api' => true, 'content' => $res['content'] );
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
