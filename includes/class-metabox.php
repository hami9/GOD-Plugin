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
				'GOD SEO — سئو، هوش مصنوعی AvalAI و بهینه‌سازی GEO',
				array( $this, 'render_metabox' ),
				$pt,
				'normal',
				'high'
			);

			add_meta_box(
				'god_seo_link_suggestions_side',
				'پیشنهادات پیوند',
				array( $this, 'render_link_suggestions_side_metabox' ),
				$pt,
				'side',
				'default'
			);

			add_meta_box(
				'god_rocket_post_options_side',
				'تنظیمات GOD Rocket (موشک وردپرس)',
				array( $this, 'render_god_rocket_side_metabox' ),
				$pt,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render Side Metabox 1: پیشنهادات پیوند (Link Suggestions - Exact Match to Screenshot 2).
	 *
	 * @param WP_Post $post Current post/product object.
	 */
	public function render_link_suggestions_side_metabox( $post ) {
		global $wpdb;
		$pillars = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_god_seo_pillar_content' AND pm.meta_value = '1'
				 WHERE p.post_status = 'publish' AND p.ID != %d
				 ORDER BY p.post_date DESC LIMIT 8",
				$post->ID
			),
			ARRAY_A
		);

		if ( ! empty( $pillars ) ) {
			echo '<ul style="margin:6px 0;padding:0;list-style:none;font-size:12.5px;" dir="rtl">';
			foreach ( $pillars as $pl ) {
				$url = get_permalink( (int) $pl['ID'] );
				echo '<li style="padding:6px 0;border-bottom:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center;gap:6px;">';
				echo '<a href="' . esc_url( (string) $url ) . '" target="_blank" style="text-decoration:none;color:#1e293b;font-weight:600;">' . esc_html( $pl['post_title'] ) . '</a>';
				echo '<button type="button" class="button button-small god-seo-insert-link-btn" data-url="' . esc_attr( (string) $url ) . '" data-title="' . esc_attr( $pl['post_title'] ) . '">درج</button>';
				echo '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p style="font-size:12px;color:#64748b;font-style:italic;line-height:1.7;margin:6px 0;" dir="rtl">';
			echo 'برای نمایش پیشنهادهای پیوند در این بخش، دسته‌بندی یا برچسب‌های این نوشته را انتخاب کنید و نوشته‌های مهم‌تر سایت را با تیک <strong>«این محتوا ستون سئو (Pillar Content) است»</strong> علامت‌گذاری نمایید.';
			echo '</p>';
		}
	}

	/**
	 * Render Side Metabox 2: تنظیمات GOD Rocket (موشک وردپرس - Exact Match to Screenshot 2).
	 *
	 * @param WP_Post $post Current post/product object.
	 */
	public function render_god_rocket_side_metabox( $post ) {
		$global_speed = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_settings() : array();
		$never_cache  = (bool) get_post_meta( $post->ID, '_god_rocket_never_cache', true );
		$saved_opts   = get_post_meta( $post->ID, '_god_rocket_post_opts', true );
		$custom_cpcss = (string) get_post_meta( $post->ID, '_god_rocket_post_cpcss', true );

		$overrides = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::post_override_keys() : array();
		$opts      = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::normalize_post_opts( $saved_opts ) : array();

		$items = array(
			'minify'    => 'فشرده‌سازی HTML و CSS/JS درون‌خطی',
			'async_css' => 'بارگذاری غیرهمزمان CSS',
			'defer_js'  => 'بارگذاری تاخیری جاوااسکریپت (Defer)',
			'delay_js'  => 'تاخیر اجرای جاوااسکریپت تا تعامل کاربر',
		);
		?>
		<div class="god-rocket-side-box" dir="rtl" style="font-size:12.5px;color:#1e293b;padding-top:4px;">
			<input type="hidden" name="god_rocket_side_present" value="1" />

			<label style="display:flex;align-items:center;gap:8px;font-weight:700;margin-bottom:14px;cursor:pointer;">
				<input type="checkbox" name="god_rocket_never_cache" id="god-rocket-never-cache-cb" value="1" <?php checked( $never_cache ); ?> />
				<span>هرگز این برگه را کش نکن</span>
			</label>

			<div style="margin-bottom:8px;color:#334155;">تنظیم برای این نوشته (پیش‌فرض: پیروی از تنظیمات کلی GOD Rocket):</div>

			<div id="god-rocket-side-opts-list" style="display:flex;flex-direction:column;gap:9px;margin-bottom:14px;<?php echo $never_cache ? 'opacity:0.45;pointer-events:none;' : ''; ?>">
				<?php foreach ( $items as $o_key => $o_label ) :
					$global_on = ! empty( $global_speed[ $overrides[ $o_key ] ] );
					$current   = isset( $opts[ $o_key ] ) ? (string) $opts[ $o_key ] : '';
					?>
					<label style="display:flex;flex-direction:column;gap:3px;">
						<span style="color:#0f172a;"><?php echo esc_html( $o_label ); ?></span>
						<select class="god-rocket-side-opt" name="god_rocket_post_opts[<?php echo esc_attr( $o_key ); ?>]" style="max-width:100%;">
							<option value="" <?php selected( $current, '' ); ?>><?php echo esc_html( 'مثل تنظیمات کلی (' . ( $global_on ? 'روشن' : 'خاموش' ) . ')' ); ?></option>
							<option value="1" <?php selected( $current, '1' ); ?>>روشن برای این نوشته</option>
							<option value="0" <?php selected( $current, '0' ); ?>>خاموش برای این نوشته</option>
						</select>
					</label>
				<?php endforeach; ?>
			</div>

			<p style="font-size:11.5px;font-weight:700;font-style:italic;color:#334155;line-height:1.6;margin:12px 0;">
				نکته: هیچکدام از این گزینه ها اعمال نمی شود اگر این نوشته از کش شدن مستثنی شده باشد در تنظیمات کش کلی.
			</p>

			<hr style="border:0;border-top:1px solid #e2e8f0;margin:14px 0;" />

			<h4 style="margin:0 0 8px 0;font-size:14px;font-weight:800;color:#0f172a;">بازسازی مسیر قطعی CSS</h4>
			<p style="font-size:12px;color:#475569;line-height:1.6;margin:0 0 12px 0;">
				CSS مسیر بحرانی ویژه را برای این نوشته ایجاد کنید. <a href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-speed' ) ); ?>" target="_blank" style="color:#2563eb;">راهنمایی</a>
			</p>

			<div style="display:flex;flex-direction:column;gap:8px;align-items:stretch;">
				<button type="button" class="button" id="god-rocket-gen-cpcss-btn" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" style="padding:4px 12px;text-align:center;">
					بازسازی مسیر قطعی CSS
				</button>
				<button type="button" class="button" id="god-rocket-revert-cpcss-btn" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" style="padding:4px 12px;text-align:center;" <?php disabled( empty( $custom_cpcss ) ); ?>>
					به CPCSS پیش فرض بازگردید
				</button>
			</div>

			<div id="god-rocket-cpcss-editor-wrap" style="<?php echo ! empty( $custom_cpcss ) ? 'display:block;' : 'display:none;'; ?>margin-top:10px;">
				<label style="display:block;font-size:11px;font-weight:700;margin-bottom:4px;">کد CPCSS اختصاصی این صفحه:</label>
				<textarea name="god_rocket_post_cpcss" id="god-rocket-post-cpcss-input" rows="3" style="width:100%;font-size:11px;font-family:monospace;" dir="ltr" placeholder="/* Post-specific Critical Path CSS */"><?php echo esc_textarea( $custom_cpcss ); ?></textarea>
			</div>

			<div style="margin-top:12px;padding:12px;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px;font-size:12px;color:#78350f;line-height:1.7;">
				فعالسازی بارگیری CSS بصورت نابهنگام توسط تنظیمات موشک وردپرس (GOD Rocket) برای استفاده از این ویژگی.
			</div>
		</div>
		<?php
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
		$redir_rule       = $redir_enable ? self::stored_inline_redirect( $post->ID ) : null;
		if ( $redir_rule && '' !== $redir_rule['target'] ) {
			$redir_url = $redir_rule['target'];
		}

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
			     SEO command bar: live score, missing items, auto-fill
			     ========================================================= -->
			<div class="god-seo-copilot-bar">
				<div class="god-seo-copilot-main">
					<div class="god-seo-score-ring-box" id="god-seo-top-score-ring">
						<span class="god-seo-ring-num" id="god-seo-top-score-num"><?php echo esc_html( (string) $score ); ?></span>
						<span class="god-seo-ring-sub">از 100</span>
					</div>
					<div class="god-seo-copilot-info">
						<div class="god-seo-copilot-title-row">
							<strong>سئوی <?php echo $is_product ? 'محصول' : 'این صفحه'; ?></strong>
							<span class="god-seo-status-tag" id="god-seo-top-status-tag">در حال بررسی...</span>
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
					<button type="button" class="god-seo-btn-autopilot" id="god-seo-1click-autopilot-btn" title="کلمه کلیدی، عنوان، توضیحات متا، خلاصه و سوالات متداول را با هوش مصنوعی پیشنهاد می‌دهد">
						<span class="dashicons dashicons-lightbulb"></span> تکمیل خودکار سئو
					</button>
					<button type="button" class="god-seo-btn-sm" id="god-seo-ai-competitor-btn" title="مقایسه این صفحه با ۳ نتیجه اول گوگل">
						<span class="dashicons dashicons-chart-bar"></span> مقایسه با رقبا
					</button>
				</div>
			</div>

			<!-- Top Navigation Tabs -->
			<div class="god-seo-mb-tabs" role="tablist">
				<button type="button" class="god-seo-mb-tab active" data-tab="general">
					<span class="dashicons dashicons-admin-generic"></span> عمومی
				</button>
				<button type="button" class="god-seo-mb-tab" data-tab="advanced">
					<span class="dashicons dashicons-yes-alt"></span> پیشرفته
				</button>
				<button type="button" class="god-seo-mb-tab" data-tab="schema">
					<span class="dashicons <?php echo $is_product ? 'dashicons-cart' : 'dashicons-editor-code'; ?>"></span> طرحواره و <?php echo $is_product ? 'ترب/ایمالز' : 'FAQ'; ?>
				</button>
				<button type="button" class="god-seo-mb-tab" data-tab="social">
					<span class="dashicons dashicons-share"></span> شبکه‌های اجتماعی
				</button>
				<button type="button" class="god-seo-mb-tab god-seo-mb-tab-ai" data-tab="ai">
					<span class="dashicons dashicons-lightbulb"></span> هوش مصنوعی
				</button>
			</div>

			<!-- =========================================================
			     TAB 1: عمومی (General - Screenshot 1)
			     ========================================================= -->
			<div class="god-seo-mb-panel active" id="god-seo-mb-panel-general">

				<!-- SERP Preview Section -->
				<div class="god-seo-serp-section">
					<div class="god-seo-serp-header">
						<span class="god-seo-section-label">پیش‌نمایش در گوگل</span>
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
						<button type="button" class="god-seo-btn-primary" id="god-seo-open-snippet-modal"><span class="dashicons dashicons-edit"></span> ویرایش عنوان و توضیحات</button>
						<button type="button" class="god-seo-btn-ai" id="god-seo-ai-quick-meta"><span class="dashicons dashicons-lightbulb"></span> نوشتن با هوش مصنوعی</button>
						<button type="button" class="god-seo-btn-sm" id="god-seo-ai-quick-pros-cons"><span class="dashicons dashicons-editor-table"></span> افزودن مزایا و معایب</button>
					</div>
				</div>

				<!-- Competitor Benchmark Card (مقایسه زنده با ۳ رتبه اول گوگل) -->
				<div class="god-seo-benchmark-card">
					<div class="god-seo-benchmark-head">
						<div>
							<strong><span class="dashicons dashicons-awards" style="color:#6366f1;"></span> مقایسه با ۳ نتیجه اول گوگل</strong>
							<span class="god-seo-muted" style="display:block;font-size:12px;">معیارهای صفحه اول گوگل برای <?php echo $is_product ? 'صفحه محصول فروشگاهی' : 'مقاله و محتوای تخصصی'; ?></span>
						</div>
						<button type="button" class="god-seo-btn-sm" id="god-seo-run-gap-inline-btn"><span class="dashicons dashicons-search"></span> پیدا کردن کمبودهای محتوا</button>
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
						<button type="button" class="god-seo-trend-btn" id="god-seo-open-kw-research" title="پیشنهاد کلمه کلیدی با هوش مصنوعی"><span class="dashicons dashicons-chart-line"></span> پیشنهاد کلمه کلیدی</button>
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
						<span>برای بالا بردن نمره، موارد تیک‌نخورده چک‌لیست زیر را کامل کنید یا از <a href="#" id="god-seo-jump-to-ai">تکمیل خودکار سئو</a> کمک بگیرید.</span>
					</div>

					<label class="god-seo-pillar-checkbox">
						<input type="checkbox" name="god_seo_pillar_content" id="god-seo-pillar-content" value="1" <?php checked( $pillar ); ?> />
						<span>این نوشته محتوای اصلی (Pillar) است و در پیشنهاد لینک داخلی اولویت دارد.</span>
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
						<h4 style="margin:0 0 4px 0;">طرحواره‌های فعال</h4>
						<p class="god-seo-muted" style="margin:0;">طرحواره اصلی صفحه و طرحواره‌های تکمیلی برای نمایش نتایج غنی گوگل و موتورهای هوش مصنوعی.</p>
					</div>
					<button type="button" class="god-seo-btn-primary" id="god-seo-open-schema-modal">تولید Schema</button>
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
					<h4 style="margin:0 0 12px 0;color:#1e293b;">اطلاعات محصول برای اسکیما، ترب و ایمالز</h4>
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
						<h4 style="margin:0;">سوالات متداول این صفحه</h4>
						<div>
							<button type="button" class="god-seo-btn-sm" id="god-seo-add-faq-row">+ افزودن سوال</button>
							<button type="button" class="god-seo-btn-ai" id="god-seo-ai-generate-faqs">پیشنهاد سوال با هوش مصنوعی</button>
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
					<div class="god-seo-adv-control" style="display:flex;gap:8px;align-items:center;">
						<input type="url" id="god-seo-mb-og-image" name="god_seo_og_image" value="<?php echo esc_attr( $og_image ); ?>" placeholder="https://example.com/image.jpg" class="god-seo-input-full" dir="ltr" />
						<button type="button" class="god-seo-btn-sm god-seo-media-pick" data-target="god-seo-mb-og-image" style="white-space:nowrap;">انتخاب از رسانه</button>
					</div>
				</div>
			</div>

			<!-- =========================================================
			     TAB 5: هوش مصنوعی AvalAI و GEO
			     ========================================================= -->
			<div class="god-seo-mb-panel" id="god-seo-mb-panel-ai">
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
					<div style="padding:18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
						<h4 style="margin-top:0;color:#1e293b;display:flex;align-items:center;gap:6px;"><span class="dashicons dashicons-lightbulb" style="color:#4f46e5;"></span> ابزارهای هوش مصنوعی</h4>
						<p style="font-size:12.5px;color:#475569;line-height:1.7;">هر دکمه یک بخش از سئوی این صفحه را با هوش مصنوعی پیشنهاد می‌دهد. نتیجه را قبل از ذخیره بخوانید.</p>
						<div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;">
							<button type="button" class="god-seo-btn-ai" id="god-seo-ai-btn-meta"><span class="dashicons dashicons-edit"></span> تولید عنوان و توضیحات متا</button>
							<button type="button" class="god-seo-btn-primary" id="god-seo-ai-btn-intro"><span class="dashicons dashicons-welcome-write-blog"></span> نوشتن مقدمه</button>
							<button type="button" class="god-seo-btn-sm" id="god-seo-ai-btn-pros-cons"><span class="dashicons dashicons-editor-table"></span> مزایا و معایب</button>
							<button type="button" class="god-seo-btn-sm" id="god-seo-ai-btn-gap"><span class="dashicons dashicons-chart-bar"></span> مقایسه با رقبا</button>
							<button type="button" class="god-seo-btn-sm" id="god-seo-ai-btn-kw"><span class="dashicons dashicons-tag"></span> کلمات کلیدی مرتبط</button>
						</div>
						<div id="god-seo-ai-editor-output" style="margin-top:12px;display:none;padding:14px;background:#fff;border-radius:10px;border:1px solid #cbd5e1;font-size:13px;line-height:1.8;"></div>
					</div>

					<div style="padding:18px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;">
						<h4 style="margin-top:0;color:#047857;display:flex;align-items:center;gap:6px;"><span class="dashicons dashicons-admin-site-alt3" style="color:#059669;"></span> خلاصه برای موتورهای هوش مصنوعی (GEO)</h4>
						<p style="font-size:12.5px;color:#475569;line-height:1.7;">این خلاصه به صورت مستقیم در متاتگ <code>ai:summary</code> و فایل <code>/llms.txt</code> قرار می‌گیرد تا ChatGPT، Gemini و Perplexity دقیقاً به این صفحه استناد کنند.</p>
						<textarea name="god_seo_ai_summary" id="god-seo-ai-summary-input" rows="4" class="god-seo-input-full" placeholder="خلاصه ۲ جمله‌ای دقیق از محصول یا مقاله برای ربات‌های هوش مصنوعی..."><?php echo esc_textarea( $ai_summary ); ?></textarea>
					</div>
				</div>
			</div>

			<!-- =========================================================
			     NATIVE MODAL 1: ویرایش عنوان و توضیحات (Exact Match to Rank Math Snippet Editor Screenshot)
			     ========================================================= -->
			<dialog id="god-seo-snippet-dialog" class="god-seo-dialog god-seo-snippet-modal-exact" closedby="any" aria-labelledby="god-seo-snippet-dialog-title">
				<div class="god-seo-dialog-header" style="padding:14px 20px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
					<h2 id="god-seo-snippet-dialog-title" style="margin:0;font-size:15px;font-weight:800;color:#1e293b;">ویرایش عنوان و توضیحات</h2>
					<button type="button" class="god-seo-dialog-close" data-close-dialog="god-seo-snippet-dialog" aria-label="بستن">✕</button>
				</div>

				<!-- Top Sub-Tabs inside Snippet Editor Modal (عمومی | شبکه‌های اجتماعی) -->
				<div class="god-seo-snip-modal-tabs" style="display:flex;gap:18px;padding:0 20px;border-bottom:1px solid #e2e8f0;background:#fff;">
					<button type="button" class="god-seo-snip-subtab is-active" data-snip-tab="general">
						<span class="dashicons dashicons-admin-generic"></span> عمومی
					</button>
					<button type="button" class="god-seo-snip-subtab" data-snip-tab="social">
						<span class="dashicons dashicons-share"></span> شبکه‌های اجتماعی
					</button>
				</div>

				<div class="god-seo-dialog-body" style="padding:18px 20px;max-height:76vh;overflow-y:auto;">

					<!-- SUB-PANE 1: عمومی (General Snippet Editor — Exact Match to Screenshot 1) -->
					<div class="god-seo-snip-pane" id="god-seo-snip-pane-general">
						<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
							<strong style="font-size:13.5px;color:#334155;">پیش نمایش</strong>
							<div style="display:inline-flex;gap:6px;">
								<button type="button" class="god-seo-snip-dev-btn active" data-serp-device="desktop" title="پیش‌نمایش دسکتاپ">
									<span class="dashicons dashicons-desktop"></span>
								</button>
								<button type="button" class="god-seo-snip-dev-btn" data-serp-device="mobile" title="پیش‌نمایش موبایل">
									<span class="dashicons dashicons-smartphone"></span>
								</button>
							</div>
						</div>

						<!-- Live Google SERP Preview inside Modal -->
						<div id="god-seo-modal-serp-card" style="padding:10px 4px 18px 4px;margin-bottom:14px;border-bottom:1px solid #f1f5f9;">
							<div id="god-seo-modal-live-url" style="font-size:12.5px;color:#475569;direction:ltr;text-align:right;margin-bottom:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
								<?php echo esc_html( $permalink ); ?> <span style="color:#94a3b8;">⋮</span>
							</div>
							<div id="god-seo-modal-live-title" style="font-size:18px;font-weight:700;color:#1a0dab;line-height:1.45;margin-bottom:4px;">
								<?php echo esc_html( $preview_title ); ?>
							</div>
							<div id="god-seo-modal-live-desc" style="font-size:13px;color:#4d5156;line-height:1.65;">
								<?php echo esc_html( $preview_desc ); ?>
							</div>
						</div>

						<!-- Field Card 1: عنوان (Title) -->
						<div class="god-seo-snip-field-box">
							<div class="god-seo-snip-field-head">
								<label for="god-seo-title-input"><strong>عنوان</strong></label>
								<div class="god-seo-snip-meter-wrap" dir="ltr">
									<div class="god-seo-snip-segments" id="god-seo-title-segments">
										<span></span><span></span><span></span><span></span><span></span>
									</div>
									<span id="god-seo-title-counter" class="god-seo-snip-counter-text">0 / 60 (0px / 580px)</span>
								</div>
							</div>
							<div class="god-seo-snip-input-row" style="position:relative;">
								<input type="text" name="god_seo_title" id="god-seo-title-input" value="<?php echo esc_attr( $seo_title ? $seo_title : '%title% %sep% %sitename%' ); ?>" placeholder="%title% %sep% %sitename%" class="god-seo-input-full" style="padding-left:34px;" autofocus />
								<button type="button" class="god-seo-var-dropdown-toggle" data-var-menu="title-vars" title="افزودن متغیر پویا">⌄</button>
								<div class="god-seo-var-dropdown-menu" id="god-seo-var-menu-title-vars">
									<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%title%">عنوان نوشته (%title%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%sep%">جداکننده (%sep%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%sitename%">نام سایت (%sitename%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%jyear%">سال شمسی (%jyear%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-title-input" data-var="%focuskw%">کلمه کلیدی (%focuskw%)</button>
								</div>
							</div>
							<div class="god-seo-snip-help">این چیزی است که وقتی این نوشته در نتایج جستجو نشان داده می شود، در خط اول ظاهر می شود.</div>
						</div>

						<!-- Field Card 2: پیوندیکتا (Permalink / Slug) -->
						<div class="god-seo-snip-field-box" style="margin-top:14px;">
							<div class="god-seo-snip-field-head">
								<label for="god-seo-slug-input"><strong>پیوندیکتا</strong></label>
								<div class="god-seo-snip-meter-wrap" dir="ltr">
									<div class="god-seo-snip-segments" id="god-seo-slug-segments">
										<span></span><span></span><span></span><span></span><span></span>
									</div>
									<span id="god-seo-slug-counter" class="god-seo-snip-counter-text">0 / 75</span>
								</div>
							</div>
							<input type="text" name="god_seo_post_slug" id="god-seo-slug-input" value="<?php echo esc_attr( urldecode( (string) $post->post_name ) ); ?>" placeholder="product-or-post-slug" class="god-seo-input-full" dir="ltr" />
							<input type="hidden" name="god_seo_post_slug_orig" value="<?php echo esc_attr( urldecode( (string) $post->post_name ) ); ?>" />
							<div class="god-seo-snip-help">این URL یونیک این صفحه است که در نتایج جستجو در زیر عنوان نوشته نمایش داده می شود.</div>
						</div>

						<!-- Field Card 3: توضیح (Description) -->
						<div class="god-seo-snip-field-box" style="margin-top:14px;">
							<div class="god-seo-snip-field-head">
								<label for="god-seo-desc-input"><strong>توضیح</strong></label>
								<div class="god-seo-snip-meter-wrap" dir="ltr">
									<div class="god-seo-snip-segments" id="god-seo-desc-segments">
										<span></span><span></span><span></span><span></span><span></span>
									</div>
									<span id="god-seo-desc-counter" class="god-seo-snip-counter-text">0 / 160 (0px / 920px)</span>
								</div>
							</div>
							<div class="god-seo-snip-input-row" style="position:relative;">
								<textarea name="god_seo_description" id="god-seo-desc-input" rows="3" placeholder="<?php echo esc_attr( $preview_desc ); ?>" class="god-seo-input-full" style="padding-left:34px;"><?php echo esc_textarea( $seo_desc ); ?></textarea>
								<button type="button" class="god-seo-var-dropdown-toggle" data-var-menu="desc-vars" title="افزودن متغیر پویا" style="top:10px;transform:none;">⌄</button>
								<div class="god-seo-var-dropdown-menu" id="god-seo-var-menu-desc-vars">
									<button type="button" class="god-seo-var-chip" data-target="god-seo-desc-input" data-var="%excerpt%">چکیده (%excerpt%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-desc-input" data-var="%title%">عنوان (%title%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-desc-input" data-var="%jyear%">سال شمسی (%jyear%)</button>
									<button type="button" class="god-seo-var-chip" data-target="god-seo-desc-input" data-var="%sitename%">نام سایت (%sitename%)</button>
								</div>
							</div>
							<div class="god-seo-snip-help">این همان توضیحی است که هنگام نمایش در نتایج جستجو دیده می شود.</div>
						</div>
					</div>

					<!-- SUB-PANE 2: شبکه‌های اجتماعی (Social Tab inside Snippet Editor Modal) -->
					<div class="god-seo-snip-pane" id="god-seo-snip-pane-social" style="display:none;">
						<div class="god-seo-snip-field-box">
							<label style="display:block;font-weight:700;margin-bottom:6px;">عنوان شبکه اجتماعی (OpenGraph / X / Telegram)</label>
							<input type="text" id="god-seo-modal-og-title" value="<?php echo esc_attr( $og_title ); ?>" placeholder="<?php echo esc_attr( $preview_title ); ?>" class="god-seo-input-full" />
						</div>
						<div class="god-seo-snip-field-box" style="margin-top:12px;">
							<label style="display:block;font-weight:700;margin-bottom:6px;">توضیحات شبکه اجتماعی</label>
							<textarea id="god-seo-modal-og-desc" rows="3" placeholder="<?php echo esc_attr( $preview_desc ); ?>" class="god-seo-input-full"><?php echo esc_textarea( $og_desc ); ?></textarea>
						</div>
						<div class="god-seo-snip-field-box" style="margin-top:12px;">
							<label style="display:block;font-weight:700;margin-bottom:6px;">آدرس تصویر شاخص شبکه اجتماعی</label>
							<div style="display:flex;gap:8px;align-items:center;">
								<input type="url" id="god-seo-modal-og-image" value="<?php echo esc_attr( $og_image ); ?>" placeholder="https://example.com/image.jpg" class="god-seo-input-full" dir="ltr" />
								<button type="button" class="god-seo-btn-sm god-seo-media-pick" data-target="god-seo-modal-og-image" style="white-space:nowrap;">انتخاب از رسانه</button>
							</div>
						</div>
					</div>

					<div style="margin-top:16px;display:flex;justify-content:space-between;align-items:center;">
						<button type="button" class="god-seo-btn-ai" id="god-seo-dialog-ai-meta">تولید هوشمند با AvalAI</button>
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

					<!-- Custom JSON-LD code box + Live Importer -->
					<div style="margin-top:20px;padding-top:14px;border-top:1px solid #e2e8f0;">
						<div style="display:flex;gap:8px;margin-bottom:8px;">
							<input type="text" id="god-seo-mb-schema-import-src" class="god-seo-input-full" dir="ltr" placeholder="درون‌ریزی از آدرس URL یا کد HTML / JSON-LD..." />
							<button type="button" class="god-seo-btn-sm" id="god-seo-mb-import-schema-btn" style="white-space:nowrap;">استخراج اسکیما</button>
						</div>
						<label for="god-seo-custom-schema-textarea" style="display:block;font-weight:700;margin-bottom:6px;">افزودن کد اسکیمای سفارشی (Custom JSON-LD):</label>
						<textarea name="god_seo_custom_schema" id="god-seo-custom-schema-textarea" rows="3" class="god-seo-input-full" dir="ltr" placeholder='{"@type": "Service", "name": "..."}'><?php echo esc_textarea( $custom_schema ); ?></textarea>
					</div>
				</div>
			</dialog>

		</div>
		<?php
	}

	/**
	 * Path of a post for a redirect rule, or '' when it has no address of its own: the link of a
	 * draft, or of any post with plain permalinks, is "/?p=ID", and a rule for "/" is the homepage.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function redirect_source( $post_id ) {
		$path     = (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
		$home     = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post_id;
		return untrailingslashit( $path ) === untrailingslashit( $home ) && ! $is_front ? '' : $path;
	}

	/**
	 * The rule the inline redirect of a post wrote last time, or null.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null array( source, target, code, own )
	 */
	private static function stored_inline_redirect( $post_id ) {
		$rule = get_post_meta( $post_id, '_god_seo_redirect_rule', true );
		if ( is_array( $rule ) && isset( $rule['source'], $rule['target'], $rule['code'], $rule['own'] ) ) {
			return $rule;
		}
		// Versions before 2.7.13 did not remember the rule and removed percent codes from the saved
		// destination, so look for the rule of this URL that looks the same after that clean-up.
		if ( ! get_post_meta( $post_id, '_god_seo_redirect_enable', true ) || ! class_exists( 'God_Seo_Redirections' ) ) {
			return null;
		}
		$source = self::redirect_source( $post_id );
		$code   = (int) get_post_meta( $post_id, '_god_seo_redirect_type', true );
		$code   = $code ? $code : 301;
		$url    = in_array( $code, array( 410, 451 ), true ) ? '' : (string) get_post_meta( $post_id, '_god_seo_redirect_url', true );
		$row    = '' !== $source ? God_Seo_Redirections::active_exact_rule( $source ) : null;
		if ( null === $row || $code !== (int) $row['header_code'] || ! in_array( $url, array( $row['target_url'], sanitize_textarea_field( $row['target_url'] ) ), true ) ) {
			return null;
		}
		return array(
			'source' => $source,
			'target' => $row['target_url'],
			'code'   => $code,
			'own'    => 1,
		);
	}

	/**
	 * ID of the active rule that is exactly this one; 0 when it was deleted, changed or switched off.
	 *
	 * @param array $rule array( source, target, code ).
	 * @return int
	 */
	private static function find_inline_rule( $rule ) {
		$row = God_Seo_Redirections::active_exact_rule( $rule['source'] );
		return $row && $row['target_url'] === $rule['target'] && (int) $row['header_code'] === (int) $rule['code'] ? (int) $row['id'] : 0;
	}

	/**
	 * Create, update or switch off the redirect rule of a post. Only a rule this box wrote and
	 * nobody changed since is ever switched off.
	 *
	 * @param int        $post_id Post ID.
	 * @param array|null $old     Rule written last time (see stored_inline_redirect()).
	 * @param array|null $wanted  Rule wanted now: array( source, target, code ), null for none.
	 */
	private static function sync_inline_redirect( $post_id, $old, $wanted ) {
		$old_id = $old && $old['own'] ? self::find_inline_rule( $old ) : 0;

		if ( null === $wanted ) {
			if ( $old_id > 0 ) {
				God_Seo_Redirections::deactivate_rule( $old_id );
			}
			delete_post_meta( $post_id, '_god_seo_redirect_rule' );
			return;
		}

		// The same rule already exists and is not from this box: it stays the user's own.
		$existing      = self::find_inline_rule( $wanted );
		$wanted['own'] = ( 0 === $existing || $existing === $old_id ) ? 1 : 0;
		God_Seo_Redirections::create_redirect( $wanted['source'], $wanted['target'], $wanted['code'], 'exact' );
		update_post_meta( $post_id, '_god_seo_redirect_rule', wp_slash( $wanted ) );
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
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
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
		$url_fields  = array( 'god_seo_canonical', 'god_seo_og_image', 'god_seo_redirect_url' );

		$old_redirect = self::stored_inline_redirect( $post_id );

		foreach ( $text_fields as $input_key => $meta_key ) {
			if ( isset( $_POST[ $input_key ] ) ) {
				$value = wp_unslash( $_POST[ $input_key ] );
				// sanitize_textarea_field() removes percent codes, which are the Persian letters of a URL.
				$value = in_array( $input_key, $url_fields, true ) ? esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) ) : sanitize_textarea_field( $value );
				update_post_meta( $post_id, $meta_key, $value );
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
		// Stored normalized: decoded to an array/object, size-capped and re-encoded (never the raw string).
		$json_fields = array(
			'god_seo_faqs'          => array( '_god_seo_faqs', 102400 ),
			'god_seo_extra_schemas' => array( '_god_seo_extra_schemas', 102400 ),
			'god_seo_custom_schema' => array( '_god_seo_custom_schema', 20480 ),
		);
		foreach ( $json_fields as $j_in => $j_def ) {
			if ( ! isset( $_POST[ $j_in ] ) || ! is_string( $_POST[ $j_in ] ) ) {
				continue;
			}
			list( $j_meta, $j_max ) = $j_def;
			$raw_json = trim( wp_unslash( $_POST[ $j_in ] ) );
			if ( '' === $raw_json ) {
				update_post_meta( $post_id, $j_meta, '' );
				continue;
			}
			if ( strlen( $raw_json ) > $j_max ) {
				continue;
			}
			$decoded = json_decode( $raw_json, true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			$normalized = wp_json_encode( $decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( is_string( $normalized ) && strlen( $normalized ) <= $j_max ) {
				update_post_meta( $post_id, $j_meta, wp_slash( $normalized ) );
			}
		}

		// Keep the rule in the Redirections table in step with the inline redirect toggle.
		if ( class_exists( 'God_Seo_Redirections' ) ) {
			$wanted = null;
			$r_type = isset( $_POST['god_seo_redirect_type'] ) ? (int) $_POST['god_seo_redirect_type'] : 301;
			if ( ! in_array( $r_type, array( 301, 302, 307, 308, 410, 451 ), true ) ) {
				$r_type = 301;
			}
			$r_dest = isset( $_POST['god_seo_redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['god_seo_redirect_url'] ), array( 'http', 'https' ) ) : '';
			$ticked = ! empty( $_POST['god_seo_redirect_enable'] );
			$source = self::redirect_source( $post_id );
			if ( $ticked && '' !== $source && ( ! empty( $r_dest ) || in_array( $r_type, array( 410, 451 ), true ) ) ) {
				$wanted = array(
					'source' => $source,
					'target' => in_array( $r_type, array( 410, 451 ), true ) ? '' : $r_dest,
					'code'   => $r_type,
				);
			}
			// Ticked on a post without an address (e.g. back to draft): leave the rule of its old address alone.
			if ( ! $ticked || '' !== $source ) {
				self::sync_inline_redirect( $post_id, $old_redirect, $wanted );
			}
		}

		// Save Custom Permalink Slug from Snippet Editor, only when the user edited this box.
		// The box still holds the slug the page was loaded with, so comparing it to the saved
		// post_name would revert a slug changed with WordPress's own permalink editor.
		if ( ! empty( $_POST['god_seo_post_slug'] ) && isset( $_POST['god_seo_post_slug_orig'] ) ) {
			$new_slug  = sanitize_title( wp_unslash( $_POST['god_seo_post_slug'] ) );
			$orig_slug = sanitize_title( wp_unslash( $_POST['god_seo_post_slug_orig'] ) );
			if ( ! empty( $new_slug ) && $new_slug !== $orig_slug && $new_slug !== $post->post_name ) {
				remove_action( 'save_post', array( $this, 'save_metabox_data' ), 15 );
				wp_update_post(
					array(
						'ID'        => $post_id,
						'post_name' => $new_slug,
					)
				);
				add_action( 'save_post', array( $this, 'save_metabox_data' ), 15, 2 );
			}
		}

		// Save Per-Post GOD Rocket Side Metabox Settings.
		if ( ! empty( $_POST['god_rocket_side_present'] ) ) {
			$never_cache = ! empty( $_POST['god_rocket_never_cache'] ) ? 1 : 0;
			update_post_meta( $post_id, '_god_rocket_never_cache', $never_cache );

			// Store only explicit overrides ('1' / '0'); "" means follow the global Rocket setting.
			$raw_opts   = isset( $_POST['god_rocket_post_opts'] ) && is_array( $_POST['god_rocket_post_opts'] ) ? wp_unslash( $_POST['god_rocket_post_opts'] ) : array();
			$clean_opts = array();
			$keys       = class_exists( 'God_Seo_Speed_Engine' ) ? array_keys( God_Seo_Speed_Engine::post_override_keys() ) : array();
			foreach ( $keys as $ok ) {
				$v = isset( $raw_opts[ $ok ] ) ? (string) $raw_opts[ $ok ] : '';
				if ( '1' === $v || '0' === $v ) {
					$clean_opts[ $ok ] = (int) $v;
				}
			}
			if ( empty( $clean_opts ) ) {
				delete_post_meta( $post_id, '_god_rocket_post_opts' );
			} else {
				update_post_meta( $post_id, '_god_rocket_post_opts', $clean_opts );
			}

			if ( isset( $_POST['god_rocket_post_cpcss'] ) ) {
				$clean_cpcss = str_ireplace( array( '</style', '<script' ), '', wp_strip_all_tags( wp_unslash( $_POST['god_rocket_post_cpcss'] ) ) );
				update_post_meta( $post_id, '_god_rocket_post_cpcss', $clean_cpcss );
			}
		}
	}
}
