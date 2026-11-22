<?php
/**
 * Module Manager for GOD SEO (22 Toggleable Modules).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Module_Manager {

	/**
	 * Active module instances.
	 *
	 * @var array
	 */
	private $instances = array();

	/**
	 * Return full catalog of all 22 modules with metadata for the Dashboard UI.
	 *
	 * @return array
	 */
	public function get_all_modules() {
		return array(
			'ai-visibility'    => array(
				'id'          => 'ai-visibility',
				'title'       => 'دیده شدن در هوش مصنوعی (AI Visibility)',
				'badge'       => 'NEW!',
				'badge_type'  => 'new',
				'icon'        => 'dashicons-visibility',
				'category'    => 'ai_geo',
				'description' => 'ردیابی حضور برند شما در جستجوهای هوش مصنوعی (ChatGPT، Gemini، Claude و Perplexity). پایش منشن‌ها، استنادها (Citations)، تحلیل احساسات و مقایسه با رقبا به همراه کنترل ربات‌های AI.',
				'settings_tab'=> 'ai-visibility',
			),
			'content-ai'       => array(
				'id'          => 'content-ai',
				'title'       => 'هوش مصنوعی محتوا (Content AI - AvalAI)',
				'badge'       => 'AvalAI',
				'badge_type'  => 'ai',
				'icon'        => 'dashicons-superhero',
				'category'    => 'ai_geo',
				'description' => 'پیشنهادهای پیشرفته هوش مصنوعی با API اول هوش مصنوعی (AvalAI) برای کلمات کلیدی، سوالات متداول، لینک‌های مرتبط، تولید متا سئو، اصلاح ۱ کلیکی خطاهای سئو و چت‌بات GOD Bot.',
				'settings_tab'=> 'content-ai',
			),
			'llms-txt'         => array(
				'id'          => 'llms-txt',
				'title'       => 'فایل LLMs.txt و موتور GEO',
				'badge'       => 'GEO',
				'badge_type'  => 'geo',
				'icon'        => 'dashicons-media-text',
				'category'    => 'ai_geo',
				'description' => 'ایجاد داینامیک فایل‌های استاندارد llms.txt و llms-full.txt به همراه متاتگ‌های استناد هوش مصنوعی برای راهنمایی مدل‌های زبانی بزرگ با مهم‌ترین محتوا و محصولات سایت شما.',
				'settings_tab'=> 'llms-txt',
			),
			'link-genius'      => array(
				'id'          => 'link-genius',
				'title'       => 'AI Link Genius و شمارنده پیوند',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-admin-links',
				'category'    => 'links',
				'description' => 'ابزار پیشرفته لینک‌سازی داخلی و شمارنده پیوندهای داخلی، خارجی و ورودی؛ شامل لینک‌سازی خودکار کلمات کلیدی (Auto-Link)، کشف صفحات یتیم و بروزرسانی دسته‌جمعی لینک‌ها.',
				'settings_tab'=> 'link-genius',
			),
			'schema'           => array(
				'id'          => 'schema',
				'title'       => 'طرحواره (داده‌های ساختاریافته Schema Pro)',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-editor-code',
				'category'    => 'schema',
				'description' => 'افزودن بیش از ۲۰ نوع اسکیما (مقاله، محصول، سوالات متداول FAQ، آموزش HowTo، ویدیو، رویداد، دوره، کسب‌وکار محلی و Speakable) برای کسب نتایج غنی گوگل و افزایش نرخ کلیک (CTR).',
				'settings_tab'=> 'schema',
			),
			'woocommerce'      => array(
				'id'          => 'woocommerce',
				'title'       => 'سئو ووکامرس + ترب و ایمالز',
				'badge'       => 'ایران + PRO',
				'badge_type'  => 'iran',
				'icon'        => 'dashicons-cart',
				'category'    => 'ecommerce',
				'description' => 'اسکیمای خودکار محصول ووکامرس (GTIN/MPN/Brand)، اصلاح خودکار واحد پول تومان به ریال استاندارد (IRR) در اسکیما، متاتگ‌ها و فید اختصاصی ترب و ایمالز و حذف پیشوند آدرس محصولات.',
				'settings_tab'=> 'woocommerce',
			),
			'sitemap'          => array(
				'id'          => 'sitemap',
				'title'       => 'نقشه سایت هوشمند XML',
				'badge'       => 'CORE',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-networking',
				'category'    => 'technical',
				'description' => 'تولید نقشه سایت XML فوق‌سریع برای نوشته‌ها، برگه‌ها، محصولات و دسته‌بندی‌ها با پشتیبانی از تصاویر، hreflang و استایل‌شیت فارسی.',
				'settings_tab'=> 'sitemap',
			),
			'news-sitemap'     => array(
				'id'          => 'news-sitemap',
				'title'       => 'نقشه سایت خبری (Google News)',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-megaphone',
				'category'    => 'technical',
				'description' => 'ایجاد نقشه سایت خبری استاندارد گوگل نیوز (news-sitemap.xml) برای ایندکس لحظه‌ای مقالات و اخبار منتشر شده در ۴۸ ساعت گذشته.',
				'settings_tab'=> 'sitemap',
			),
			'video-sitemap'    => array(
				'id'          => 'video-sitemap',
				'title'       => 'نقشه سایت ویدیویی (آپارات و یوتیوب)',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-video-alt3',
				'category'    => 'technical',
				'description' => 'تشخیص خودکار ویدیوهای آپارات (Aparat)، یوتیوب و ویدیوهای مستقیم داخل نوشته‌ها و تولید نقشه سایت ویدیویی (video-sitemap.xml) و اسکیمای VideoObject.',
				'settings_tab'=> 'sitemap',
			),
			'redirections'     => array(
				'id'          => 'redirections',
				'title'       => 'تغییر مسیرهای پیشرفته (Redirections)',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-randomize',
				'category'    => 'technical',
				'description' => 'مدیریت کامل ریدایرکت‌های 301، 302، 307، 410 و 451 با پشتیبانی از Regex، تغییر مسیر خودکار هنگام تغییر نامک (Slug) نوشته یا محصول و درون‌ریزی CSV.',
				'settings_tab'=> 'redirections',
			),
			'monitor-404'      => array(
				'id'          => 'monitor-404',
				'title'       => 'مانیتور خطای ۴۰۴ (404 Monitor)',
				'badge'       => 'CORE',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-warning',
				'category'    => 'technical',
				'description' => 'ثبت تمام آدرس‌هایی که کاربران یا خزنده‌های گوگل روی آن‌ها خطای ۴۰۴ دریافت می‌کنند به همراه امکان تبدیل ۱ کلیکی هر خطا به ریدایرکت ۳۰۱.',
				'settings_tab'=> 'monitor-404',
			),
			'instant-indexing' => array(
				'id'          => 'instant-indexing',
				'title'       => 'نمایه‌سازی فوری (Instant Indexing / IndexNow)',
				'badge'       => 'CORE',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-Controls-forward',
				'category'    => 'technical',
				'description' => 'اطلاع‌رسانی آنی به موتورهای جستجو (Bing، Yandex و IndexNow API) هنگام انتشار یا بروزرسانی نوشته‌ها و محصولات یا ارسال دستی دسته‌جمعی آدرس‌ها.',
				'settings_tab'=> 'instant-indexing',
			),
			'image-seo'        => array(
				'id'          => 'image-seo',
				'title'       => 'سئو خودکار تصاویر (Image SEO)',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-format-image',
				'category'    => 'content',
				'description' => 'افزودن خودکار متن جایگزین (Alt) و عنوان (Title) به تصاویر فاقد تگ بر اساس الگوهای پویا + تولید هوشمند Alt با هوش مصنوعی AvalAI.',
				'settings_tab'=> 'general',
			),
			'local-seo'        => array(
				'id'          => 'local-seo',
				'title'       => 'سئو محلی ایران و گراف دانش (Local SEO)',
				'badge'       => 'ایران + PRO',
				'badge_type'  => 'iran',
				'icon'        => 'dashicons-location-alt',
				'category'    => 'schema',
				'description' => 'تسلط بر نتایج جستجوی محلی و گراف دانش گوگل با اسکیمای LocalBusiness، ساعات کاری ایران (شنبه تا پنجشنبه)، مختصات نشان/بلد/گوگل‌مپ و شورت‌کد اطلاعات تماس.',
				'settings_tab'=> 'local-seo',
			),
			'seo-analysis'     => array(
				'id'          => 'seo-analysis',
				'title'       => 'تحلیلگر سئو و پردازش زبان فارسی',
				'badge'       => 'CORE',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-chart-area',
				'category'    => 'audit',
				'description' => 'آنالیز کامل وب‌سایت با ۳۰+ تست تخصصی سئو، امنیت، سرعت و GEO + تحلیلگر لحظه‌ای محتوای فارسی با پشتیبانی از نیم‌فاصله و بی‌نهایت کلمه کلیدی.',
				'settings_tab'=> 'seo-analysis',
			),
			'analytics'        => array(
				'id'          => 'analytics',
				'title'          => 'آنالیتیکس و ردیاب کلمات کلیدی (Rank Tracker)',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-chart-bar',
				'category'    => 'audit',
				'description' => 'مشاهده وضعیت عملکرد سئو نوشته‌ها، صفحات برنده و بازنده، ردیابی جایگاه کلمات کلیدی مهم و اتصال به Google Search Console و Google Analytics 4.',
				'settings_tab'=> 'analytics',
			),
			'role-manager'     => array(
				'id'          => 'role-manager',
				'title'       => 'مدیریت دسترسی (Role Manager)',
				'badge'       => 'CORE',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-groups',
				'category'    => 'system',
				'description' => 'کنترل دقیق سطح دسترسی هر یک از نقش‌های کاربری وردپرس (مدیر، ویرایشگر، نویسنده، مدیر فروشگاه) به بخش‌های مختلف افزونه GOD SEO.',
				'settings_tab'=> 'role-manager',
			),
			'wp-rocket'        => array(
				'id'          => 'wp-rocket',
				'title'       => 'پکیج سرعت و کش بومی (GOD Rocket PRO)',
				'badge'       => 'GOD ROCKET',
				'badge_type'  => 'iran',
				'icon'        => 'dashicons-performance',
				'category'    => 'integrations',
				'description' => 'موتور کامل کش صفحات HTML و موبایل، تاخیر جاوااسکریپت (Delay JS)، حذف CSS بلااستفاده/بارگذاری غیرهمزمان، بهینه‌سازی LCP با fetchpriority، پیش‌نمایش آپارات/یوتیوب، Speculation Rules API، شبکه CDN (آروان/کلودفلر) و پاکسازی دیتابیس.',
				'brand'       => 'rocket',
				'settings_tab'=> 'speed',
			),
			'acf'              => array(
				'id'          => 'acf',
				'title'       => 'پشتیبانی از زمینه‌های دلخواه پیشرفته (ACF)',
				'badge'       => 'INTEGRATION',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-welcome-widgets-menus',
				'category'    => 'integrations',
				'description' => 'خواندن و تجزیه‌وتحلیل تمام محتوای نوشته شده در فیلدهای سفارشی ACF در امتیازدهی سئو، شمارنده لینک و هوش مصنوعی محتوا.',
				'settings_tab'=> 'integrations',
			),
			'amp'              => array(
				'id'          => 'amp',
				'title'       => 'صفحات سریع موبایل (AMP SEO)',
				'badge'       => 'INTEGRATION',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-smartphone',
				'category'    => 'integrations',
				'description' => 'افزودن خودکار متاتگ‌های سئو، تگ‌های کنونیکال و اسکیماهای JSON-LD به تمام صفحات AMP سایت.',
				'settings_tab'=> 'integrations',
			),
			'bbpress'          => array(
				'id'          => 'bbpress',
				'title'       => 'انجمن‌ساز bbPress و بادی‌پرس (BuddyPress)',
				'badge'       => 'INTEGRATION',
				'badge_type'  => 'core',
				'icon'        => 'dashicons-format-chat',
				'category'    => 'integrations',
				'description' => 'افزودن متاتگ‌های اختصاصی و اسکیمای پرسش‌وپاسخ (Q&APage) به تاپیک‌های انجمن bbPress و پروفایل‌ها و گروه‌های BuddyPress.',
				'settings_tab'=> 'integrations',
			),
			'podcast'          => array(
				'id'          => 'podcast',
				'title'       => 'پادکست PRO و گوگل وب استوری',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-microphone',
				'category'    => 'integrations',
				'description' => 'ایجاد فید RSS استاندارد پادکست (Apple/Google Podcasts) و اسکیمای PodcastEpisode به همراه سئو خودکار داستان‌های وب گوگل (Web Stories).',
				'settings_tab'=> 'integrations',
			),
			'growth-tracker'   => array(
				'id'          => 'growth-tracker',
				'title'       => 'GOD Statistics — آمار بازدید، Web Vitals و درآمد ارگانیک',
				'badge'       => 'NEW!',
				'badge_type'  => 'new',
				'icon'        => 'dashicons-chart-line',
				'category'    => 'audit',
				'description' => 'آمار بازدید سبک و حریم‌خصوصی‌محور (رقیب Burst Statistics): بازدید، بازدیدکننده یکتا، جلسه، نرخ پرش، زمان تعامل، زنده، اهداف، رویدادهای تماس/واتس‌اپ/تلگرام، منبع ورود (ارگانیک/AI)، Core Web Vitals واقعی و قیف خرید ووکامرس. بدون IP، بدون سرویس خارجی.',
				'brand'       => 'statistics',
				'settings_tab'=> 'growth:settings',
			),
			'code-snippets'    => array(
				'id'          => 'code-snippets',
				'title'       => 'GOD Coder — قطعه کدها (Code Snippets)',
				'badge'       => 'NEW!',
				'badge_type'  => 'new',
				'icon'        => 'dashicons-editor-code',
				'category'    => 'system',
				'description' => 'افزودن کد PHP، JS، CSS و HTML به سربرگ، فوتر، محتوا یا شورت‌کد با شرط نمایش؛ بررسی نحوی، غیرفعال‌سازی خودکار در خطا، حالت امن و کتابخانه اسنیپت‌های سئو و سرعت.',
				'brand'       => 'coder',
				'settings_tab'=> 'growth:snippets',
			),
			'god-security'     => array(
				'id'          => 'god-security',
				'title'       => 'GOD Security — امنیت جامع، فایروال، ضد بروت‌فورس و پنل کارکنان',
				'badge'       => 'SECURITY',
				'badge_type'  => 'new',
				'icon'        => 'dashicons-shield',
				'category'    => 'system',
				'description' => 'ضد بروت‌فورس، فایروال WAF و شناسایی IP مشکوک، هدرهای امنیتی، امنیت سئو، ضد خرابی و یکپارچگی فایل‌ها، ممیزی مسیرهای جدید (REST/AJAX) و لینک‌های اختصاصی پنل کارکنان.',
				'brand'       => 'security',
				'settings_tab'=> 'growth:security',
			),
			'asset-manager'    => array(
				'id'          => 'asset-manager',
				'title'       => 'GOD Rocket — مدیریت فایل‌های JS/CSS',
				'badge'       => 'GOD ROCKET',
				'badge_type'  => 'iran',
				'icon'        => 'dashicons-filter',
				'category'    => 'integrations',
				'description' => 'بارگذاری فایل‌های افزونه‌ها و قالب فقط در صفحاتی که لازم دارند (مثلاً فرم تماس فقط در صفحه تماس) برای کاهش حجم JS/CSS و بهبود LCP و INP.',
				'brand'       => 'rocket',
				'settings_tab'=> 'growth:assets',
			),
			'pro-extensions'   => array(
				'id'          => 'pro-extensions',
				'title'       => 'سئو دسته‌بندی‌ها، ویرایش سریع و عملیات دسته‌ای هوش مصنوعی',
				'badge'       => 'PRO',
				'badge_type'  => 'pro',
				'icon'        => 'dashicons-category',
				'category'    => 'content',
				'description' => 'متاباکس کامل سئو برای دسته‌بندی‌های نوشته و ووکامرس، ویرایش سریع (Quick Edit) در جدول نوشته‌ها و تولید دسته‌جمعی متا و Alt با AvalAI.',
				'settings_tab'=> 'seo-analysis',
			),
		);
	}

	/**
	 * Check if a specific module is enabled.
	 *
	 * @param string $module_id Module slug.
	 * @return bool
	 */
	public function is_active( $module_id ) {
		$states = get_option( 'god_seo_modules', array() );
		if ( ! is_array( $states ) ) {
			return true;
		}
		if ( ! isset( $states[ $module_id ] ) ) {
			$off_by_default = array( 'amp', 'bbpress', 'buddypress', 'web-stories', 'podcast', 'news-sitemap' );
			return ! in_array( $module_id, $off_by_default, true );
		}
		return ! empty( $states[ $module_id ] );
	}

	/**
	 * Toggle a module on or off.
	 *
	 * @param string $module_id Module slug.
	 * @param bool   $enabled   New state.
	 * @return array Updated states.
	 */
	public function set_module_state( $module_id, $enabled ) {
		$states = get_option( 'god_seo_modules', array() );
		if ( ! is_array( $states ) ) {
			$states = array();
		}
		$states[ sanitize_key( $module_id ) ] = (bool) $enabled;
		update_option( 'god_seo_modules', $states );
		return $states;
	}

	/**
	 * Instantiate all enabled modules.
	 */
	public function boot_active_modules() {
		$map = array(
			'ai-visibility'    => 'God_Seo_Ai_Visibility',
			'content-ai'       => 'God_Seo_Content_Ai',
			'llms-txt'         => 'God_Seo_Llms_Txt',
			'link-genius'      => 'God_Seo_Link_Genius',
			'schema'           => 'God_Seo_Schema',
			'woocommerce'      => 'God_Seo_Woocommerce',
			'sitemap'          => 'God_Seo_Sitemap',
			'redirections'     => 'God_Seo_Redirections',
			'monitor-404'      => 'God_Seo_Monitor_404',
			'instant-indexing' => 'God_Seo_Instant_Indexing',
			'image-seo'        => 'God_Seo_Image_Seo',
			'local-seo'        => 'God_Seo_Local_Seo',
			'seo-analysis'     => 'God_Seo_Analysis',
			'analytics'        => 'God_Seo_Analytics',
			'role-manager'     => 'God_Seo_Role_Manager',
			'wp-rocket'        => 'God_Seo_Speed_Engine',
		);

		foreach ( $map as $id => $class_name ) {
			if ( $this->is_active( $id ) && class_exists( $class_name ) ) {
				$this->instances[ $id ] = new $class_name();
			}
		}

		// Always boot PRO extensions (Taxonomy SEO, Quick Edit, Bulk Actions, CSV, Status) and Integrations.
		if ( class_exists( 'God_Seo_Pro_Extensions' ) ) {
			$this->instances['pro-extensions'] = new God_Seo_Pro_Extensions();
		}
		if ( class_exists( 'God_Seo_Integrations' ) ) {
			$this->instances['integrations'] = new God_Seo_Integrations();
		}
	}

	/**
	 * Retrieve a booted module instance.
	 *
	 * @param string $module_id Module ID.
	 * @return object|null
	 */
	public function get_module( $module_id ) {
		return isset( $this->instances[ $module_id ] ) ? $this->instances[ $module_id ] : null;
	}
}
