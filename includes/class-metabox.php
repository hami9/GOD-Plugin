<?php
/**
 * Post, Page & WooCommerce Product SEO Metabox (Exact Match to Rank Math General, Advanced, Schema & Social UI + AvalAI).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Metabox {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post', array( $this, 'save_metabox_data' ), 15, 2 );
	}

	/**
	 * Register GOD SEO metabox on post, page, and product edit screens.
	 */
	public function register_metabox() {
		if ( ! current_user_can( 'god_seo_edit_onpage' ) && ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $post_types as $pt ) {
			if ( 'attachment' === $pt ) {
				continue;
			}
			add_meta_box(
				'god_seo_metabox',
				'🚀 GOD SEO — سئو، هوش مصنوعی AvalAI و بهینه‌سازی GEO',
				array( $this, 'render_metabox' ),
				$pt,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Render the complete 5-tab Metabox matching Screenshots 1, 2, and 3.
	 *
	 * @param WP_Post $post Current post/product object.
	 */
	public function render_metabox( $post ) {
		wp_nonce_field( 'god_seo_save_metabox', 'god_seo_metabox_nonce' );

		$is_product   = ( 'product' === $post->post_type );
		$seo_title    = get_post_meta( $post->ID, '_god_seo_title', true );
		$seo_desc     = get_post_meta( $post->ID, '_god_seo_description', true );
		$keywords     = get_post_meta( $post->ID, '_god_seo_keywords', true );
		$pillar       = (bool) get_post_meta( $post->ID, '_god_seo_pillar_content', true );
		$score        = (int) get_post_meta( $post->ID, '_god_seo_score', true );
		$ai_summary   = get_post_meta( $post->ID, '_god_seo_ai_summary', true );

		// Advanced Tab meta.
		$robots_rules = get_post_meta( $post->ID, '_god_seo_robots_rules', true );
		if ( ! is_array( $robots_rules ) || empty( $robots_rules ) ) {
			$robots_rules = array( 'index' );
		}
		$max_snippet      = get_post_meta( $post->ID, '_god_seo_max_snippet', true );
		$max_snippet      = ( '' !== $max_snippet ) ? (int) $max_snippet : -1;
		$max_video        = get_post_meta( $post->ID, '_god_seo_max_video_preview', true );
		$max_video        = ( '' !== $max_video ) ? (int) $max_video : -1;
		$max_image        = get_post_meta( $post->ID, '_god_seo_max_image_preview', true );
		$max_image        = ! empty( $max_image ) ? $max_image : 'large';
		$exclude_autolink = (bool) get_post_meta( $post->ID, '_god_seo_exclude_autolink', true );
		$canonical        = get_post_meta( $post->ID, '_god_seo_canonical', true );
		$breadcrumb_title = get_post_meta( $post->ID, '_god_seo_breadcrumb_title', true );
		$redir_enable     = (bool) get_post_meta( $post->ID, '_god_seo_redirect_enable', true );
		$redir_type       = (int) get_post_meta( $post->ID, '_god_seo_redirect_type', true );
		if ( ! $redir_type ) {
			$redir_type = 301;
		}
		$redir_url        = get_post_meta( $post->ID, '_god_seo_redirect_url', true );

		// Schema Tab meta.
		$schema_type      = get_post_meta( $post->ID, '_god_seo_schema_type', true );
		if ( empty( $schema_type ) ) {
			$schema_type = $is_product ? 'WooCommerceProduct' : 'Article';
		}
		$extra_schemas    = get_post_meta( $post->ID, '_god_seo_extra_schemas', true );
		if ( empty( $extra_schemas ) ) {
			$extra_schemas = '[]';
		}
		$custom_schema    = get_post_meta( $post->ID, '_god_seo_custom_schema', true );
		$faqs_json        = get_post_meta( $post->ID, '_god_seo_faqs', true );
		if ( empty( $faqs_json ) ) {
			$faqs_json = '[]';
		}

		// Product-specific Schema & Torob/Emalls fields.
		$prod_brand       = get_post_meta( $post->ID, '_god_seo_product_brand', true );
		$prod_gtin        = get_post_meta( $post->ID, '_god_seo_product_gtin', true );
		$prod_mpn         = get_post_meta( $post->ID, '_god_seo_product_mpn', true );
		$prod_guarantee   = get_post_meta( $post->ID, '_god_seo_product_guarantee', true );

		// Social Tab meta.
		$og_title         = get_post_meta( $post->ID, '_god_seo_og_title', true );
		$og_desc          = get_post_meta( $post->ID, '_god_seo_og_description', true );
		$og_image         = get_post_meta( $post->ID, '_god_seo_og_image', true );

		$permalink        = get_permalink( $post->ID );
		if ( ! $permalink ) {
			$permalink = home_url( '/?p=' . $post->ID );
		}

		$preview_title = ! empty( $seo_title ) ? God_Seo_Helper::replace_vars( $seo_title, $post ) : ( $post->post_title ? $post->post_title : 'عنوان نمونه نوشته یا محصول' );
		$preview_desc  = ! empty( $seo_desc ) ? God_Seo_Helper::replace_vars( $seo_desc, $post ) : God_Seo_Helper::replace_vars( '%excerpt%', $post );
		if ( empty( $preview_desc ) ) {
			$preview_desc = 'توضیحات متا سئو در این بخش نمایش داده می‌شود. برای ویرایش روی دکمه «ویرایش Snippet» یا «تولید با هوش مصنوعی AvalAI» کلیک کنید.';
		}

		$links_data = God_Seo_Analysis::get_link_opportunities_and_related( $post->ID, $keywords );
		$catalog    = God_Seo_Schema::get_schema_catalog();
		?>
		<div class="god-seo-metabox-wrap" dir="rtl" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-post-type="<?php echo esc_attr( $post->post_type ); ?>">

			<!-- =========================================================
			     SEO CO-PILOT COMMAND BAR (وضعیت لحظه‌ای + چی کم دارم؟ + سئو ۱ کلیکی)
			     ========================================================= -->
			<div class="god-seo-copilot-bar">
				<div class="god-seo-copilot-main">
					<div class="god-seo-score-ring-box" id="god-seo-top-score-ring">
						<span class="god-seo-ring-num" id="god-seo-top-score-num"><?php echo esc_html( (string) $score ); ?></span>
						<span class="god-seo-ring-sub">از 100</span>
					</div>
					<div class="god-seo-copilot-info">
						<div class="god-seo-copilot-title-row">
							<strong>دستیار هوشمند سئو <?php echo $is_product ? 'محصول ووکامرس' : 'مقاله و صفحه'; ?></strong>
							<span class="god-seo-status-tag" id="god-seo-top-status-tag">در حال آنالیز زنده...</span>
						</div>
						<div class="god-seo-live-metrics-strip">
							<span><i class="dashicons dashicons-edit"></i> کلمات: <strong id="god-seo-metric-words">0</strong> <small>(هدف: <?php echo $is_product ? '600+' : '1200+'; ?>)</small></span>
							<span><i class="dashicons dashicons-heading"></i> هدینگ H2/H3: <strong id="god-seo-metric-headings">0</strong></span>
							<span><i class="dashicons dashicons-format-image"></i> تصاویر: <strong id="god-seo-metric-images">0</strong></span>
							<span><i class="dashicons dashicons-admin-links"></i> لینک‌ها: <strong id="god-seo-metric-links">0</strong></span>
							<span><i class="dashicons dashicons-clock"></i> مطالعه: <strong id="god-seo-metric-readtime">1 دقیقه</strong></span>
						</div>
						<div class="god-seo-missing-strip" id="god-seo-missing-pills">
							<span class="god-seo-missing-label">چی کم دارم؟</span>
							<span class="god-seo-missing-chip">در حال بررسی...</span>
						</div>
					</div>
				</div>
				<div class="god-seo-copilot-actions">
					<button type="button" class="god-seo-btn-autopilot" id="god-seo-1click-autopilot-btn" title="تولید خودکار کلمه کلیدی، عنوان سئو، توضیحات متا، کلمات LSI، خلاصه GEO و سوالات متداول در ۱ کلیک">
						<span class="dashicons dashicons-superhero"></span> سئو خودکار ۱ کلیکی کل صفحه
					</button>
					<button type="button" class="god-seo-btn-sm" id="god-seo-ai-competitor-btn" title="مقایسه صفحه شما با ۳ رتبه اول گوگل و پیدا کردن شکاف محتوایی">
						<span class="dashicons dashicons-chart-bar"></span> آنالیز رقبا و شکاف محتوا
					</button>
				</div>
			</div>

			<!-- Top Navigation Tabs -->
			<div class="god-seo-mb-tabs" role="tablist">
				<button type="button" class="god-seo-mb-tab active" data-tab="general">
					<span class="dashicons dashicons-admin-generic"></span> عمومی و چک‌لیست سئو
				</button>
				<button type="button" class="god-seo-mb-tab" data-tab="advanced">
					<span class="dashicons dashicons-yes-alt"></span> پیشرفته و ربات‌ها
				</button>
				<button type="button" class="god-seo-mb-tab" data-tab="schema">
					<span class="dashicons <?php echo $is_product ? 'dashicons-cart' : 'dashicons-editor-code'; ?>"></span> طرحواره و <?php echo $is_product ? 'ترب/ایمالز' : 'FAQ'; ?>
				</button>
				<button type="button" class="god-seo-mb-tab" data-tab="social">
					<span class="dashicons dashicons-share"></span> شبکه‌های اجتماعی
				</button>
				<button type="button" class="god-seo-mb-tab god-seo-mb-tab-ai" data-tab="ai">
					<span class="dashicons dashicons-superhero"></span> هوش مصنوعی AvalAI، رقبا و GEO
				</button>
			</div>

			<!-- =========================================================
			     TAB 1: عمومی (General - Screenshot 1)
			     ========================================================= -->
			<div class="god-seo-mb-panel active" id="god-seo-mb-panel-general">

				<!-- SERP Preview Section -->
				<div class="god-seo-serp-section">
					<div class="god-seo-serp-header">
						<span class="god-seo-section-label">پیش‌نمایش زنده در نتایج گوگل (Google SERP)</span>
						<div class="god-seo-serp-device-toggle">
							<button type="button" class="god-seo-device-btn active" data-serp-device="desktop"><span class="dashicons dashicons-desktop"></span> دسکتاپ</button>
							<button type="button" class="god-seo-device-btn" data-serp-device="mobile"><span class="dashicons dashicons-smartphone"></span> موبایل</button>
						</div>
					</div>
					<div class="god-seo-serp-card" id="god-seo-serp-preview-card">
						<div class="god-seo-serp-url" id="god-seo-live-url"><?php echo esc_html( $permalink ); ?></div>
						<div class="god-seo-serp-title" id="god-seo-live-title"><?php echo esc_html( $preview_title ); ?></div>
						<div class="god-seo-serp-desc" id="god-seo-live-desc"><?php echo esc_html( $preview_desc ); ?></div>
					</div>
					<div class="god-seo-serp-actions">
						<button type="button" class="god-seo-btn-primary" id="god-seo-open-snippet-modal"><span class="dashicons dashicons-edit"></span> ویرایش Snippet</button>
						<button type="button" class="god-seo-btn-ai" id="god-seo-ai-quick-meta"><span class="dashicons dashicons-superhero-alt"></span> تولید خودکار Snippet با AvalAI</button>
						<button type="button" class="god-seo-btn-sm" id="god-seo-ai-quick-pros-cons"><span class="dashicons dashicons-editor-table"></span> درج باکس مزایا و معایب در متن</button>
					</div>
				</div>

				<!-- Competitor Benchmark Card (مقایسه زنده با ۳ رتبه اول گوگل) -->
				<div class="god-seo-benchmark-card">
					<div class="god-seo-benchmark-head">
						<div>
							<strong><span class="dashicons dashicons-awards" style="color:#6366f1;"></span> مقایسه زنده صفحه شما با میانگین ۳ رتبه اول گوگل (SERP Benchmark)</strong>
							<span class="god-seo-muted" style="display:block;font-size:12px;">معیارهای صفحه اول گوگل برای <?php echo $is_product ? 'صفحه محصول فروشگاهی' : 'مقاله و محتوای تخصصی'; ?></span>
						</div>
						<button type="button" class="god-seo-btn-sm" id="god-seo-run-gap-inline-btn"><span class="dashicons dashicons-search"></span> کشف شکاف محتوایی رقبا (AI Gap)</button>
					</div>
					<div class="god-seo-benchmark-grid">
						<div class="god-seo-bench-item">
							<div class="god-seo-bench-top"><span>حجم محتوا (کلمات)</span><strong id="god-seo-bm-words-label">0 / <?php echo $is_product ? '600' : '1200'; ?></strong></div>
							<div class="god-seo-bench-track"><div class="god-seo-bench-fill" id="god-seo-bm-words-bar" style="width:10%;"></div></div>
						</div>
						<div class="god-seo-bench-item">
							<div class="god-seo-bench-top"><span>زیرعنوان‌ها (H2/H3)</span><strong id="god-seo-bm-headings-label">0 / <?php echo $is_product ? '4' : '6'; ?></strong></div>
							<div class="god-seo-bench-track"><div class="god-seo-bench-fill" id="god-seo-bm-headings-bar" style="width:10%;"></div></div>
						</div>
						<div class="god-seo-bench-item">
							<div class="god-seo-bench-top"><span>چگالی کلمه کلیدی</span><strong id="god-seo-bm-density-label">0% (هدف: 1%–2%)</strong></div>
							<div class="god-seo-bench-track"><div class="god-seo-bench-fill" id="god-seo-bm-density-bar" style="width:10%;"></div></div>
						</div>
						<div class="god-seo-bench-item">
							<div class="god-seo-bench-top"><span>رسانه و لینک‌سازی</span><strong id="god-seo-bm-media-label">0 / 4</strong></div>
							<div class="god-seo-bench-track"><div class="god-seo-bench-fill" id="god-seo-bm-media-bar" style="width:10%;"></div></div>
						</div>
					</div>
					<div id="god-seo-competitor-gap-box" style="display:none;margin-top:12px;padding:14px;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;line-height:1.8;"></div>
				</div>

				<!-- Focus Keyword Bar (کلمه کلیدی اصلی + Score Badge + Pillar Checkbox) -->
				<div class="god-seo-kw-section">
					<div class="god-seo-kw-header">
						<label class="god-seo-section-label" for="god-seo-kw-tag-input">
							کلمه کلیدی اصلی و کلمات فرعی (LSI)
							<span class="god-seo-help-tip" title="اولین کلمه کلیدی با ستاره (★) به عنوان کلمه کلیدی اصلی در نظر گرفته می‌شود. برای افزودن کلمات کلیدی بعدی، عبارت را تایپ کرده و Enter بزنید.">?</span>
						</label>
						<button type="button" class="god-seo-trend-btn" id="god-seo-open-kw-research" title="تحقیق کلمات کلیدی و پیشنهادهای هوش مصنوعی AvalAI"><span class="dashicons dashicons-chart-line"></span> پیشنهاد کلمات کلیدی LSI</button>
					</div>

					<div class="god-seo-kw-bar">
						<div class="god-seo-score-pill" id="god-seo-live-score-pill">
							<span id="god-seo-live-score-val"><?php echo esc_html( (string) $score ); ?></span> / 100
						</div>
						<div class="god-seo-kw-chips-wrap" id="god-seo-kw-chips-wrap">
							<div class="god-seo-kw-chips" id="god-seo-kw-chips"></div>
							<input type="text" id="god-seo-kw-tag-input" class="god-seo-kw-inline-input" placeholder="مثال: خرید گوشی سامسونگ (تایپ کنید و Enter بزنید)..." />
						</div>
						<input type="hidden" name="god_seo_keywords" id="god-seo-keywords-hidden" value="<?php echo esc_attr( $keywords ); ?>" />
						<input type="hidden" name="god_seo_score" id="god-seo-score-hidden" value="<?php echo esc_attr( (string) $score ); ?>" />
					</div>

					<div class="god-seo-pillar-notice">
						<span>برای کسب <strong>نمره 100/100</strong> موارد تیک نخورده در چک‌لیست زیر را کامل کنید یا روی دکمه <a href="#" id="god-seo-jump-to-ai">سئو خودکار ۱ کلیکی AvalAI</a> کلیک نمایید.</span>
					</div>

					<label class="god-seo-pillar-checkbox">
						<input type="checkbox" name="god_seo_pillar_content" id="god-seo-pillar-content" value="1" <?php checked( $pillar ); ?> />
						<span>این نوشته یک محتوای پایه (Pillar Content) است و در پیشنهادهای لینک داخلی اولویت بالایی دارد.</span>
					</label>
				</div>

				<!-- 6 SEO Analysis Accordions (Exact Match to Screenshot 1) -->
				<div class="god-seo-accordions">

					<!-- 1. سئو پایه‌ای -->
					<div class="god-seo-acc-item open" data-acc="basic">
						<button type="button" class="god-seo-acc-header">
							<span class="god-seo-acc-arrow">⌃</span>
							<span class="god-seo-acc-title">سئو پایه‌ای</span>
							<span class="god-seo-acc-badge" id="god-seo-badge-basic">در حال بررسی...</span>
						</button>
						<div class="god-seo-acc-body">
							<ul class="god-seo-checklist" id="god-seo-list-basic"></ul>
						</div>
					</div>

					<!-- 2. اضافی -->
					<div class="god-seo-acc-item" data-acc="additional">
						<button type="button" class="god-seo-acc-header">
							<span class="god-seo-acc-arrow">⌄</span>
							<span class="god-seo-acc-title">اضافی</span>
							<span class="god-seo-acc-badge" id="god-seo-badge-additional">در حال بررسی...</span>
						</button>
						<div class="god-seo-acc-body">
							<ul class="god-seo-checklist" id="god-seo-list-additional"></ul>
						</div>
					</div>

					<!-- 3. خوانایی عنوان -->
					<div class="god-seo-acc-item" data-acc="title-readability">
						<button type="button" class="god-seo-acc-header">
							<span class="god-seo-acc-arrow">⌄</span>
							<span class="god-seo-acc-title">خوانایی عنوان</span>
							<span class="god-seo-acc-badge" id="god-seo-badge-title">در حال بررسی...</span>
						</button>
						<div class="god-seo-acc-body">
							<ul class="god-seo-checklist" id="god-seo-list-title"></ul>
						</div>
					</div>

					<!-- 4. خوانایی محتوا -->
					<div class="god-seo-acc-item" data-acc="content-readability">
						<button type="button" class="god-seo-acc-header">
							<span class="god-seo-acc-arrow">⌄</span>
							<span class="god-seo-acc-title">خوانایی محتوا</span>
							<span class="god-seo-acc-badge" id="god-seo-badge-content">در حال بررسی...</span>
						</button>
						<div class="god-seo-acc-body">
							<ul class="god-seo-checklist" id="god-seo-list-content"></ul>
						</div>
					</div>

					<!-- 5. Link Opportunities -->
					<div class="god-seo-acc-item" data-acc="link-opportunities">
						<button type="button" class="god-seo-acc-header">
							<span class="god-seo-acc-arrow">⌄</span>
							<span class="god-seo-acc-title" dir="ltr">Link Opportunities</span>
							<span class="god-seo-acc-badge god-seo-acc-badge-ok"><?php echo count( $links_data['opportunities'] ); ?> پیشنهاد هوشمند</span>
						</button>
						<div class="god-seo-acc-body">
							<?php if ( ! empty( $links_data['opportunities'] ) ) : ?>
								<div class="god-seo-link-suggestions">
									<?php foreach ( $links_data['opportunities'] as $opp ) : ?>
										<div class="god-seo-link-sug-row">
											<div>
												<span class="god-seo-mini-tag"><?php echo esc_html( $opp['type'] ); ?></span>
												<strong><?php echo esc_html( $opp['title'] ); ?></strong>
												<div class="god-seo-ltr-small"><?php echo esc_html( $opp['url'] ); ?></div>
											</div>
											<button type="button" class="god-seo-btn-sm god-seo-insert-link-btn" data-title="<?php echo esc_attr( $opp['title'] ); ?>" data-url="<?php echo esc_url( $opp['url'] ); ?>">درج لینک در متن</button>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="god-seo-muted">هنوز صفحه دیگری برای پیشنهاد لینک داخلی منتشر نشده است.</p>
							<?php endif; ?>
						</div>
					</div>

					<!-- 6. Related Posts -->
					<div class="god-seo-acc-item" data-acc="related-posts">
						<button type="button" class="god-seo-acc-header">
							<span class="god-seo-acc-arrow">⌄</span>
							<span class="god-seo-acc-title" dir="ltr">Related Posts</span>
							<span class="god-seo-acc-badge god-seo-acc-badge-ok"><?php echo count( $links_data['related'] ); ?> مورد مرتبط</span>
						</button>
						<div class="god-seo-acc-body">
							<?php if ( ! empty( $links_data['related'] ) ) : ?>
								<div class="god-seo-link-suggestions">
									<?php foreach ( $links_data['related'] as $rel ) : ?>
										<div class="god-seo-link-sug-row">
											<div>
												<span class="god-seo-mini-tag"><?php echo esc_html( $rel['type'] ); ?></span>
												<strong><?php echo esc_html( $rel['title'] ); ?></strong>
											</div>
											<button type="button" class="god-seo-btn-sm god-seo-insert-link-btn" data-title="<?php echo esc_attr( $rel['title'] ); ?>" data-url="<?php echo esc_url( $rel['url'] ); ?>">افزودن به عنوان مطلب مرتبط</button>
										</div>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="god-seo-muted">مطلب مرتبطی یافت نشد.</p>
							<?php endif; ?>
						</div>
					</div>

				</div>
			</div>

			<!-- =========================================================
			     TAB 2: پیشرفته (Advanced - Exact Match to Screenshot 2)
			     ========================================================= -->
			<div class="god-seo-mb-panel" id="god-seo-mb-panel-advanced">

				<!-- متا ربات‌ها -->
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">متا ربات‌ها</div>
					<div class="god-seo-adv-control">
						<div class="god-seo-robots-grid">
							<label><input type="checkbox" name="god_seo_robots_rules[]" value="index" <?php checked( in_array( 'index', $robots_rules, true ) && ! in_array( 'noindex', $robots_rules, true ) ); ?> /> نمایه سازی <span class="god-seo-help-tip" title="به موتورهای جستجو اجازه می‌دهد این صفحه را در نتایج جستجو ایندکس کنند.">?</span></label>
							<label><input type="checkbox" name="god_seo_robots_rules[]" value="noindex" <?php checked( in_array( 'noindex', $robots_rules, true ) ); ?> /> No Index <span class="god-seo-help-tip" title="از نمایش این صفحه در نتایج جستجوی گوگل جلوگیری می‌کند.">?</span></label>
							<label><input type="checkbox" name="god_seo_robots_rules[]" value="nofollow" <?php checked( in_array( 'nofollow', $robots_rules, true ) ); ?> /> Nofollow <span class="god-seo-help-tip" title="ربات‌های جستجو لینک‌های موجود در این صفحه را دنبال نمی‌کنند.">?</span></label>
							<label><input type="checkbox" name="god_seo_robots_rules[]" value="noarchive" <?php checked( in_array( 'noarchive', $robots_rules, true ) ); ?> /> بدون بایگانی <span class="god-seo-help-tip" title="از ذخیره نسخه کش شده صفحه در گوگل جلوگیری می‌کند.">?</span></label>
							<label><input type="checkbox" name="god_seo_robots_rules[]" value="noimageindex" <?php checked( in_array( 'noimageindex', $robots_rules, true ) ); ?> /> بدون نمایه تصویر <span class="god-seo-help-tip" title="از ایندکس شدن تصاویر این صفحه در Google Images جلوگیری می‌کند.">?</span></label>
							<label><input type="checkbox" name="god_seo_robots_rules[]" value="nosnippet" <?php checked( in_array( 'nosnippet', $robots_rules, true ) ); ?> /> No Snippet <span class="god-seo-help-tip" title="از نمایش خلاصه متنی یا ویدیویی در نتایج جستجو جلوگیری می‌کند.">?</span></label>
						</div>
					</div>
				</div>

				<!-- متا ربات‌های پیشرفته -->
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">متا ربات‌های پیشرفته</div>
					<div class="god-seo-adv-control">
						<div class="god-seo-adv-robots-stack">
							<div class="god-seo-adv-robot-item">
								<label><input type="checkbox" checked disabled /> حداکثر اسنیپت <span class="god-seo-help-tip" title="حداکثر تعداد کاراکترهای خلاصه متنی در گوگل (-1 یعنی بدون محدودیت).">?</span></label>
								<input type="number" name="god_seo_max_snippet" value="<?php echo esc_attr( (string) $max_snippet ); ?>" class="god-seo-input-sm" />
							</div>
							<div class="god-seo-adv-robot-item">
								<label><input type="checkbox" checked disabled /> حداکثر پیش نمایش ویدئو <span class="god-seo-help-tip" title="حداکثر ثانیه‌های پیش‌نمایش ویدیو در نتایج گوگل (-1 یعنی بدون محدودیت).">?</span></label>
								<input type="number" name="god_seo_max_video_preview" value="<?php echo esc_attr( (string) $max_video ); ?>" class="god-seo-input-sm" />
							</div>
							<div class="god-seo-adv-robot-item">
								<label><input type="checkbox" checked disabled /> حداکثر پیش نمایش تصویر <span class="god-seo-help-tip" title="اندازه پیش‌نمایش تصاویر در نتایج گوگل و Google Discover.">?</span></label>
								<select name="god_seo_max_image_preview" class="god-seo-input-sm">
									<option value="large" <?php selected( $max_image, 'large' ); ?>>بزرگ</option>
									<option value="standard" <?php selected( $max_image, 'standard' ); ?>>استاندارد</option>
									<option value="none" <?php selected( $max_image, 'none' ); ?>>هیچ‌کدام</option>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- Exclude from Auto-Linking -->
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label" dir="ltr">Exclude from Auto-Linking</div>
					<div class="god-seo-adv-control">
						<label class="god-seo-switch-label">
							<input type="checkbox" name="god_seo_exclude_autolink" value="1" <?php checked( $exclude_autolink ); ?> />
							<span class="god-seo-switch-slider"></span>
							<span class="god-seo-muted" dir="ltr">Prevent Link Genius Keyword Maps from adding links to this post.</span>
						</label>
					</div>
				</div>

				<!-- URL متعارف (Canonical) -->
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">URL متعارف (Canonical) <span class="god-seo-help-tip" title="آدرس اصلی و مرجع این صفحه برای جلوگیری از محتوای تکراری.">?</span></div>
					<div class="god-seo-adv-control">
						<input type="url" name="god_seo_canonical" value="<?php echo esc_attr( $canonical ); ?>" placeholder="<?php echo esc_attr( $permalink ); ?>" class="god-seo-input-full" dir="ltr" />
					</div>
				</div>

				<!-- عنوان مسیر راهنما (Breadcrumb Title) -->
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">عنوان مسیر راهنما <span class="god-seo-help-tip" title="عنوان دلخواه این صفحه در مسیر راهنما (Breadcrumbs).">?</span></div>
					<div class="god-seo-adv-control">
						<input type="text" name="god_seo_breadcrumb_title" value="<?php echo esc_attr( $breadcrumb_title ); ?>" placeholder="<?php echo esc_attr( $post->post_title ); ?>" class="god-seo-input-full" />
					</div>
				</div>

				<!-- تغییر مسیر (Inline Redirection Toggle) -->
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">تغییر مسیر</div>
					<div class="god-seo-adv-control">
						<label class="god-seo-switch-label">
							<input type="checkbox" name="god_seo_redirect_enable" id="god-seo-redirect-enable-cb" value="1" <?php checked( $redir_enable ); ?> />
							<span class="god-seo-switch-slider"></span>
							<span>فعال‌سازی تغییر مسیر مستقیم این آدرس به یک آدرس دیگر</span>
						</label>
						<div id="god-seo-inline-redirect-box" style="<?php echo $redir_enable ? '' : 'display:none;'; ?>margin-top:14px;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
							<div style="display:grid;grid-template-columns:220px 1fr;gap:12px;">
								<div>
									<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">نوع تغییر مسیر</label>
									<select name="god_seo_redirect_type" class="god-seo-input-full">
										<option value="301" <?php selected( $redir_type, 301 ); ?>>301 تغییر مسیر دائمی</option>
										<option value="302" <?php selected( $redir_type, 302 ); ?>>302 تغییر مسیر موقت</option>
										<option value="307" <?php selected( $redir_type, 307 ); ?>>307 تغییر مسیر موقت</option>
										<option value="410" <?php selected( $redir_type, 410 ); ?>>410 محتوا حذف شده</option>
										<option value="451" <?php selected( $redir_type, 451 ); ?>>451 غیرقابل دسترس قانونی</option>
									</select>
								</div>
								<div>
									<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">آدرس مقصد (Destination URL)</label>
									<input type="url" name="god_seo_redirect_url" value="<?php echo esc_attr( $redir_url ); ?>" placeholder="https://example.com/new-url/" class="god-seo-input-full" dir="ltr" />
								</div>
							</div>
						</div>
					</div>
				</div>

			</div>

			<!-- =========================================================
			     TAB 3: طرحواره (Schema - Exact Match to Screenshot 3)
			     ========================================================= -->
			<div class="god-seo-mb-panel" id="god-seo-mb-panel-schema">
				<div class="god-seo-schema-top">
					<div>
						<h4 style="margin:0 0 4px 0;">طرحواره‌های در حال استفاده (Active Schemas)</h4>
						<p class="god-seo-muted" style="margin:0;">طرحواره اصلی صفحه و طرحواره‌های تکمیلی برای نمایش نتایج غنی گوگل و موتورهای هوش مصنوعی.</p>
					</div>
					<button type="button" class="god-seo-btn-primary" id="god-seo-open-schema-modal">➕ تولید Schema</button>
				</div>

				<!-- Active Primary Schema Card -->
				<div class="god-seo-active-schema-list" id="god-seo-active-schema-list">
					<div class="god-seo-active-schema-item">
						<div style="display:flex;align-items:center;gap:10px;">
							<span class="dashicons <?php echo $is_product ? 'dashicons-cart' : 'dashicons-media-document'; ?>" style="color:#6366f1;"></span>
							<div>
								<strong id="god-seo-primary-schema-label">
									<?php echo isset( $catalog[ $schema_type ] ) ? esc_html( $catalog[ $schema_type ]['title'] . ' (' . $catalog[ $schema_type ]['en'] . ')' ) : esc_html( $schema_type ); ?>
								</strong>
								<span class="god-seo-mini-tag" style="margin-right:8px;">طرحواره اصلی</span>
							</div>
						</div>
						<select name="god_seo_schema_type" id="god-seo-schema-type-select" style="max-width:260px;">
							<?php foreach ( God_Seo_Schema::get_supported_schema_types() as $s_key => $s_label ) : ?>
								<option value="<?php echo esc_attr( $s_key ); ?>" <?php selected( $schema_type, $s_key ); ?>><?php echo esc_html( $s_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<!-- Extra attached schemas container -->
				<div id="god-seo-extra-schemas-ui" style="margin-top:10px;"></div>
				<input type="hidden" name="god_seo_extra_schemas" id="god-seo-extra-schemas-input" value="<?php echo esc_attr( $extra_schemas ); ?>" />

				<!-- WooCommerce / Product Specific Schema & Torob/Emalls Metadata -->
				<div class="god-seo-product-schema-box" style="margin-top:18px;padding:16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
					<h4 style="margin:0 0 12px 0;color:#1e293b;">🛒 اطلاعات تکمیلی اسکیمای محصول، ترب (Torob) و ایمالز (Emalls)</h4>
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
						<div>
							<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">برند محصول (Brand)</label>
							<input type="text" name="god_seo_product_brand" value="<?php echo esc_attr( $prod_brand ); ?>" placeholder="مثال: Samsung / سامسونگ" class="god-seo-input-full" />
						</div>
						<div>
							<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">گارانتی محصول (Guarantee - ویژه ترب)</label>
							<input type="text" name="god_seo_product_guarantee" value="<?php echo esc_attr( $prod_guarantee ); ?>" placeholder="مثال: ۱۸ ماه گارانتی شرکتی + کد رجیستری" class="god-seo-input-full" />
						</div>
						<div>
							<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">شناسه جهانی کالا (GTIN / EAN / Barcode)</label>
							<input type="text" name="god_seo_product_gtin" value="<?php echo esc_attr( $prod_gtin ); ?>" placeholder="مثال: 8806095000000" class="god-seo-input-full" dir="ltr" />
						</div>
						<div>
							<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">شماره قطعه سازنده (MPN)</label>
							<input type="text" name="god_seo_product_mpn" value="<?php echo esc_attr( $prod_mpn ); ?>" placeholder="مثال: SM-S938B" class="god-seo-input-full" dir="ltr" />
						</div>
					</div>
				</div>

				<!-- FAQ Schema Builder Section -->
				<div style="margin-top:18px;padding:16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
						<h4 style="margin:0;">❓ سوالات متداول این صفحه (FAQPage Schema خودکار)</h4>
						<div>
							<button type="button" class="god-seo-btn-sm" id="god-seo-add-faq-row">+ افزودن سوال دستی</button>
							<button type="button" class="god-seo-btn-ai" id="god-seo-ai-generate-faqs">✨ تولید ۳ سوال متداول با AvalAI</button>
						</div>
					</div>
					<div id="god-seo-faq-rows-container"></div>
					<input type="hidden" name="god_seo_faqs" id="god-seo-faqs-hidden" value="<?php echo esc_attr( $faqs_json ); ?>" />
				</div>
			</div>

			<!-- =========================================================
			     TAB 4: شبکه‌های اجتماعی (Social)
			     ========================================================= -->
			<div class="god-seo-mb-panel" id="god-seo-mb-panel-social">
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">عنوان شبکه اجتماعی (OpenGraph / Telegram)</div>
					<div class="god-seo-adv-control">
						<input type="text" name="god_seo_og_title" value="<?php echo esc_attr( $og_title ); ?>" placeholder="<?php echo esc_attr( $preview_title ); ?>" class="god-seo-input-full" />
					</div>
				</div>
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">توضیحات شبکه اجتماعی</div>
					<div class="god-seo-adv-control">
						<textarea name="god_seo_og_description" rows="3" placeholder="<?php echo esc_attr( $preview_desc ); ?>" class="god-seo-input-full"><?php echo esc_textarea( $og_desc ); ?></textarea>
					</div>
				</div>
				<div class="god-seo-adv-row">
					<div class="god-seo-adv-label">آدرس تصویر شاخص شبکه اجتماعی</div>
					<div class="god-seo-adv-control">
						<input type="url" name="god_seo_og_image" value="<?php echo esc_attr( $og_image ); ?>" placeholder="https://example.com/image.jpg" class="god-seo-input-full" dir="ltr" />
					</div>
				</div>
			</div>

			<!-- =========================================================
			     TAB 5: هوش مصنوعی AvalAI و GEO
			     ========================================================= -->
			<div class="god-seo-mb-panel" id="god-seo-mb-panel-ai">
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
					<div style="padding:18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
						<h4 style="margin-top:0;color:#1e293b;display:flex;align-items:center;gap:6px;"><span class="dashicons dashicons-superhero" style="color:#4f46e5;"></span> دستیار هوشمند سئو، محتوا و تحلیل رقبا (AvalAI)</h4>
						<p style="font-size:12.5px;color:#475569;line-height:1.7;">تمام ابزارهای تخصصی یک کارشناس ارشد سئو برای رساندن سریع صفحه به رتبه ۱ گوگل:</p>
						<div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;">
							<button type="button" class="god-seo-btn-ai" id="god-seo-ai-btn-meta"><span class="dashicons dashicons-edit"></span> تولید عنوان و توضیحات متا</button>
							<button type="button" class="god-seo-btn-primary" id="god-seo-ai-btn-intro"><span class="dashicons dashicons-welcome-write-blog"></span> تولید پاراگراف مقدمه سئو شده</button>
							<button type="button" class="god-seo-btn-sm" id="god-seo-ai-btn-pros-cons"><span class="dashicons dashicons-editor-table"></span> تولید باکس مزایا و معایب در متن</button>
							<button type="button" class="god-seo-btn-sm" id="god-seo-ai-btn-gap"><span class="dashicons dashicons-chart-bar"></span> آنالیز شکاف محتوای رقبا (Content Gap)</button>
							<button type="button" class="god-seo-btn-sm" id="god-seo-ai-btn-kw"><span class="dashicons dashicons-tag"></span> پیشنهاد کلمات کلیدی LSI و سوالات</button>
						</div>
						<div id="god-seo-ai-editor-output" style="margin-top:12px;display:none;padding:14px;background:#fff;border-radius:10px;border:1px solid #cbd5e1;font-size:13px;line-height:1.8;"></div>
					</div>

					<div style="padding:18px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;">
						<h4 style="margin-top:0;color:#047857;display:flex;align-items:center;gap:6px;"><span class="dashicons dashicons-admin-site-alt3" style="color:#059669;"></span> خلاصه استناد موتورهای هوش مصنوعی (GEO AI Summary)</h4>
						<p style="font-size:12.5px;color:#475569;line-height:1.7;">این خلاصه به صورت مستقیم در متاتگ <code>ai:summary</code> و فایل <code>/llms.txt</code> قرار می‌گیرد تا ChatGPT، Gemini و Perplexity دقیقاً به این صفحه استناد کنند.</p>
						<textarea name="god_seo_ai_summary" id="god-seo-ai-summary-input" rows="4" class="god-seo-input-full" placeholder="خلاصه ۲ جمله‌ای دقیق از محصول یا مقاله برای ربات‌های هوش مصنوعی..."><?php echo esc_textarea( $ai_summary ); ?></textarea>
					</div>
				</div>
			</div>

			<!-- =========================================================
			     NATIVE MODAL 1: ویرایش Snippet (Snippet Editor Dialog)
			     ========================================================= -->
			<dialog id="god-seo-snippet-dialog" class="god-seo-dialog" closedby="any" aria-labelledby="god-seo-snippet-dialog-title">
				<div class="god-seo-dialog-header">
					<h2 id="god-seo-snippet-dialog-title">ویرایش Snippet و متای سئو</h2>
					<button type="button" class="god-seo-dialog-close" data-close-dialog="god-seo-snippet-dialog" aria-label="بستن">✕</button>
				</div>
				<div class="god-seo-dialog-body">
					<div class="god-seo-field">
						<div style="display:flex;justify-content:space-between;align-items:center;">
							<label for="god-seo-title-input"><strong>عنوان سئو (SEO Title)</strong></label>
							<span id="god-seo-title-counter" class="god-seo-char-badge">0 / 60 کاراکتر</span>
						</div>
						<div class="god-seo-var-chips">
							<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%title%">%title%</button>
							<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%sep%">%sep%</button>
							<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%sitename%">%sitename%</button>
							<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%jyear%">%jyear% (سال شمسی)</button>
							<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%focuskw%">%focuskw%</button>
						</div>
						<input type="text" name="god_seo_title" id="god-seo-title-input" value="<?php echo esc_attr( $seo_title ); ?>" placeholder="<?php echo esc_attr( $preview_title ); ?>" class="god-seo-input-full" autofocus />
					</div>

					<div class="god-seo-field" style="margin-top:16px;">
						<div style="display:flex;justify-content:space-between;align-items:center;">
							<label for="god-seo-desc-input"><strong>توضیحات متا سئو (Meta Description)</strong></label>
							<span id="god-seo-desc-counter" class="god-seo-char-badge">0 / 160 کاراکتر</span>
						</div>
						<textarea name="god_seo_description" id="god-seo-desc-input" rows="3" placeholder="<?php echo esc_attr( $preview_desc ); ?>" class="god-seo-input-full"><?php echo esc_textarea( $seo_desc ); ?></textarea>
					</div>

					<div style="margin-top:16px;display:flex;justify-content:space-between;align-items:center;">
						<button type="button" class="god-seo-btn-ai" id="god-seo-dialog-ai-meta">✨ تولید هوشمند با AvalAI</button>
						<button type="button" class="god-seo-btn-primary" data-close-dialog="god-seo-snippet-dialog">تایید و بستن</button>
					</div>
				</div>
			</dialog>

			<!-- =========================================================
			     NATIVE MODAL 2: تولید Schema (Exact Match to Screenshot 3)
			     ========================================================= -->
			<dialog id="god-seo-schema-dialog" class="god-seo-dialog god-seo-dialog-lg" closedby="any" aria-labelledby="god-seo-schema-dialog-title">
				<div class="god-seo-dialog-header">
					<h2 id="god-seo-schema-dialog-title">تولید Schema</h2>
					<button type="button" class="god-seo-dialog-close" data-close-dialog="god-seo-schema-dialog" aria-label="بستن">✕</button>
				</div>
				<div class="god-seo-dialog-body">
					<div class="god-seo-schema-modal-toolbar">
						<div class="god-seo-schema-modal-tabs">
							<span class="active">کاتالوگ طرحواره</span>
							<span>کد سفارشی JSON-LD</span>
						</div>
						<input type="search" id="god-seo-schema-search" placeholder="جستجو در ۲۰+ طرحواره..." class="god-seo-input-sm" style="min-width:240px;" autofocus />
					</div>

					<!-- 2-Column Schema Catalog Grid (Exact Match to Screenshot 3) -->
					<div class="god-seo-schema-catalog-grid" id="god-seo-schema-catalog-grid">
						<?php foreach ( $catalog as $s_key => $s_item ) : ?>
							<div class="god-seo-schema-card" data-schema-id="<?php echo esc_attr( $s_key ); ?>" data-schema-title="<?php echo esc_attr( strtolower( $s_item['title'] . ' ' . $s_item['en'] ) ); ?>">
								<button type="button" class="god-seo-schema-use-btn" data-use-schema="<?php echo esc_attr( $s_key ); ?>" data-schema-label="<?php echo esc_attr( $s_item['title'] ); ?>">
									<span class="dashicons dashicons-plus-alt"></span> استفاده
								</button>
								<div class="god-seo-schema-card-name">
									<span><?php echo esc_html( $s_item['title'] ); ?></span>
									<span class="dashicons <?php echo esc_attr( $s_item['icon'] ); ?>"></span>
								</div>
							</div>
						<?php endforeach; ?>
					</div>

					<!-- Custom JSON-LD code box -->
					<div style="margin-top:20px;padding-top:14px;border-top:1px solid #e2e8f0;">
						<label for="god-seo-custom-schema-textarea" style="display:block;font-weight:700;margin-bottom:6px;">افزودن کد اسکیمای سفارشی (Custom JSON-LD):</label>
						<textarea name="god_seo_custom_schema" id="god-seo-custom-schema-textarea" rows="3" class="god-seo-input-full" dir="ltr" placeholder='{"@type": "Service", "name": "..."}'><?php echo esc_textarea( $custom_schema ); ?></textarea>
					</div>
				</div>
			</dialog>

		</div>
		<?php
	}

	/**
	 * Save all Metabox fields when the post or WooCommerce product is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_metabox_data( $post_id, $post ) {
		if ( ! isset( $_POST['god_seo_metabox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['god_seo_metabox_nonce'] ) ), 'god_seo_save_metabox' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$text_fields = array(
			'god_seo_title'             => '_god_seo_title',
			'god_seo_description'       => '_god_seo_description',
			'god_seo_keywords'          => '_god_seo_keywords',
			'god_seo_ai_summary'        => '_god_seo_ai_summary',
			'god_seo_canonical'         => '_god_seo_canonical',
			'god_seo_breadcrumb_title'  => '_god_seo_breadcrumb_title',
			'god_seo_max_image_preview' => '_god_seo_max_image_preview',
			'god_seo_schema_type'       => '_god_seo_schema_type',
			'god_seo_product_brand'     => '_god_seo_product_brand',
			'god_seo_product_guarantee' => '_god_seo_product_guarantee',
			'god_seo_product_gtin'      => '_god_seo_product_gtin',
			'god_seo_product_mpn'       => '_god_seo_product_mpn',
			'god_seo_og_title'          => '_god_seo_og_title',
			'god_seo_og_description'    => '_god_seo_og_description',
			'god_seo_og_image'          => '_god_seo_og_image',
			'god_seo_redirect_url'      => '_god_seo_redirect_url',
		);

		foreach ( $text_fields as $input_key => $meta_key ) {
			if ( isset( $_POST[ $input_key ] ) ) {
				update_post_meta( $post_id, $meta_key, sanitize_textarea_field( wp_unslash( $_POST[ $input_key ] ) ) );
			}
		}

		if ( isset( $_POST['god_seo_score'] ) ) {
			update_post_meta( $post_id, '_god_seo_score', max( 0, min( 100, (int) $_POST['god_seo_score'] ) ) );
		}
		if ( isset( $_POST['god_seo_max_snippet'] ) ) {
			update_post_meta( $post_id, '_god_seo_max_snippet', (int) $_POST['god_seo_max_snippet'] );
		}
		if ( isset( $_POST['god_seo_max_video_preview'] ) ) {
			update_post_meta( $post_id, '_god_seo_max_video_preview', (int) $_POST['god_seo_max_video_preview'] );
		}

		// Booleans / Checkboxes.
		update_post_meta( $post_id, '_god_seo_pillar_content', ! empty( $_POST['god_seo_pillar_content'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_god_seo_exclude_autolink', ! empty( $_POST['god_seo_exclude_autolink'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_god_seo_redirect_enable', ! empty( $_POST['god_seo_redirect_enable'] ) ? 1 : 0 );

		if ( isset( $_POST['god_seo_redirect_type'] ) ) {
			update_post_meta( $post_id, '_god_seo_redirect_type', (int) $_POST['god_seo_redirect_type'] );
		}

		// Robots rules array.
		if ( isset( $_POST['god_seo_robots_rules'] ) && is_array( $_POST['god_seo_robots_rules'] ) ) {
			$clean_rules = array_map( 'sanitize_key', wp_unslash( $_POST['god_seo_robots_rules'] ) );
			update_post_meta( $post_id, '_god_seo_robots_rules', $clean_rules );
		} else {
			update_post_meta( $post_id, '_god_seo_robots_rules', array( 'index' ) );
		}

		// JSON fields (FAQs, Extra Schemas, Custom Schema).
		foreach ( array( 'god_seo_faqs' => '_god_seo_faqs', 'god_seo_extra_schemas' => '_god_seo_extra_schemas', 'god_seo_custom_schema' => '_god_seo_custom_schema' ) as $j_in => $j_meta ) {
			if ( isset( $_POST[ $j_in ] ) ) {
				$raw_json = trim( wp_unslash( $_POST[ $j_in ] ) );
				if ( '' === $raw_json || null !== json_decode( $raw_json, true ) ) {
					update_post_meta( $post_id, $j_meta, $raw_json );
				}
			}
		}

		// Create/update redirection rule in Redirections table if inline redirect toggle is active.
		if ( ! empty( $_POST['god_seo_redirect_enable'] ) && class_exists( 'God_Seo_Redirections' ) ) {
			$r_type = isset( $_POST['god_seo_redirect_type'] ) ? (int) $_POST['god_seo_redirect_type'] : 301;
			$r_dest = isset( $_POST['god_seo_redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['god_seo_redirect_url'] ) ) : '';
			$source = wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH );
			if ( ! empty( $source ) && ( ! empty( $r_dest ) || in_array( $r_type, array( 410, 451 ), true ) ) ) {
				God_Seo_Redirections::create_redirect( $source, $r_dest, $r_type, 'exact' );
			}
		}
	}
}
