<?php
/**
 * Admin Dashboard, Submenus & 5-Step Setup Wizard Controller for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 95 );
		add_action( 'admin_init', array( $this, 'handle_admin_bar_quick_actions' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_bar_action_notice' ) );
		add_action( 'admin_head', array( $this, 'output_global_admin_emoji_fix' ), 1 );
	}

	/**
	 * Output global CSS/JS in wp-admin head to prevent broken s.w.org emoji images on any admin screen (e.g. edit.php).
	 */
	public function output_global_admin_emoji_fix() {
		echo '<style id="god-seo-global-emoji-fix">img.emoji, img.wp-smiley { display: none !important; }</style>';
	}

	/**
	 * Handle 1-click GOD Rocket actions triggered from the top WordPress Admin Bar on any page.
	 */
	public function handle_admin_bar_quick_actions() {
		if ( empty( $_GET['god_rocket_bar_action'] ) || empty( $_GET['_wpnonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'god_rocket_bar' ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_GET['god_rocket_bar_action'] ) );
		$msg    = '';

		if ( 'purge' === $action && class_exists( 'God_Seo_Speed_Engine' ) ) {
			$engine = new God_Seo_Speed_Engine();
			$res    = $engine->purge_all_cache();
			$msg    = isset( $res['message'] ) ? $res['message'] : 'کش صفحات GOD Rocket پاکسازی شد.';
		} elseif ( 'preload' === $action && class_exists( 'God_Seo_Speed_Engine' ) ) {
			$engine = new God_Seo_Speed_Engine();
			$res    = $engine->preload_sitemap_cache();
			$msg    = isset( $res['message'] ) ? $res['message'] : 'پیش‌بارگذاری کش آغاز شد.';
		} elseif ( 'optimize_db' === $action && class_exists( 'God_Seo_Speed_Engine' ) ) {
			$res = God_Seo_Speed_Engine::optimize_database();
			$msg = isset( $res['message'] ) ? $res['message'] : 'دیتابیس بهینه‌سازی شد.';
		}

		if ( $msg ) {
			set_transient( 'god_rocket_bar_notice_' . get_current_user_id(), $msg, 45 );
		}

		$redirect = remove_query_arg( array( 'god_rocket_bar_action', '_wpnonce' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Display admin notice after running a 1-click GOD Rocket Admin Bar action.
	 */
	public function render_admin_bar_action_notice() {
		$key = 'god_rocket_bar_notice_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( ! empty( $msg ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-success is-dismissible"><p><strong>GOD Rocket:</strong> ' . esc_html( $msg ) . '</p></div>';
		}
	}

	/**
	 * Register WordPress Admin Menus (Clean text without Unicode emojis to prevent broken s.w.org images).
	 */
	public function register_admin_menus() {
		add_menu_page(
			'GOD SEO — داشبورد سئو و هوش مصنوعی',
			'GOD SEO',
			'edit_posts',
			'god-seo',
			array( $this, 'render_admin_app' ),
			'dashicons-chart-bar',
			58
		);

		$submenus = array(
			array( 'god-seo', 'داشبورد و ماژول‌ها', 'داشبورد و ماژول‌ها', 'edit_posts' ),
			array( 'god-seo-ai', 'دیده شدن در هوش مصنوعی و AvalAI', 'هوش مصنوعی و GEO', 'edit_posts' ),
			array( 'god-seo-titles', 'عناوین، متا، طرحواره و ووکامرس', 'عناوین، اسکیما و ووکامرس', 'manage_options' ),
			array( 'god-seo-links', 'AI Link Genius، تغییر مسیرها و ۴۰۴', 'لینک‌سازی و ریدایرکت', 'edit_posts' ),
			array( 'god-seo-speed', 'پکیج سرعت، کش و بهینه‌ساز GOD Rocket', 'پکیج سرعت (GOD Rocket)', 'manage_options' ),
			array( 'god-seo-audit', 'تحلیلگر سئو، آنالیتیکس و ابزارها', 'تحلیلگر سئو و ابزارها', 'manage_options' ),
			array( 'god-seo-wizard', 'جادوگر راه‌اندازی سریع', 'جادوگر راه‌اندازی', 'manage_options' ),
		);

		foreach ( $submenus as $sub ) {
			add_submenu_page(
				'god-seo',
				$sub[1],
				$sub[2],
				$sub[3],
				$sub[0],
				array( $this, 'render_admin_app' )
			);
		}
	}

	/**
	 * Add dedicated GOD SEO (with Rank Math-style chart icon) and GOD Rocket menus to the top WordPress Admin Bar.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_admin_bar_menu( $wp_admin_bar ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		// 1. Top-Level Node: GOD SEO (with Rank Math-style rising bar-chart SVG icon)
		$seo_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" style="vertical-align:middle;margin-inline-end:5px;fill:currentColor;"><path d="M3 17h3v4H3v-4zm5-5h3v9H8v-9zm5-4h3v13h-3V8zm5-5h3v18h-3V3z"/></svg>';
		$wp_admin_bar->add_node(
			array(
				'id'    => 'god-seo-bar',
				'title' => $seo_svg . '<span class="ab-label">GOD SEO</span>',
				'href'  => admin_url( 'admin.php?page=god-seo' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-dashboard',
				'parent' => 'god-seo-bar',
				'title'  => 'داشبورد و ماژول‌ها',
				'href'   => admin_url( 'admin.php?page=god-seo' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-ai',
				'parent' => 'god-seo-bar',
				'title'  => 'دیده شدن در هوش مصنوعی (AI Visibility)',
				'href'   => admin_url( 'admin.php?page=god-seo-ai' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-titles',
				'parent' => 'god-seo-bar',
				'title'  => 'عناوین، متا، اسکیما و ووکامرس',
				'href'   => admin_url( 'admin.php?page=god-seo-titles' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-links',
				'parent' => 'god-seo-bar',
				'title'  => 'لینک‌سازی، ریدایرکت و مانیتور ۴۰۴',
				'href'   => admin_url( 'admin.php?page=god-seo-links' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-audit',
				'parent' => 'god-seo-bar',
				'title'  => 'تحلیلگر سئو، آنالیتیکس و ابزارها',
				'href'   => admin_url( 'admin.php?page=god-seo-audit' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-sitemap',
				'parent' => 'god-seo-bar',
				'title'  => 'مشاهده نقشه سایت XML',
				'href'   => home_url( '/sitemap_index.xml' ),
				'meta'   => array( 'target' => '_blank' ),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'god-seo-bar-llms',
				'parent' => 'god-seo-bar',
				'title'  => 'مشاهده فایل /llms.txt',
				'href'   => home_url( '/llms.txt' ),
				'meta'   => array( 'target' => '_blank' ),
			)
		);

		// 2. Separate Top-Level Node: GOD Rocket (matching WP Rocket in the top Admin Bar!)
		if ( current_user_can( 'manage_options' ) ) {
			$wp_admin_bar->add_node(
				array(
					'id'    => 'god-rocket-bar',
					'title' => '<span class="ab-label">GOD Rocket</span>',
					'href'  => admin_url( 'admin.php?page=god-seo-speed' ),
				)
			);

			$wp_admin_bar->add_node(
				array(
					'id'     => 'god-rocket-bar-settings',
					'parent' => 'god-rocket-bar',
					'title'  => 'تنظیمات GOD Rocket',
					'href'   => admin_url( 'admin.php?page=god-seo-speed' ),
				)
			);

			$wp_admin_bar->add_node(
				array(
					'id'     => 'god-rocket-bar-purge',
					'parent' => 'god-rocket-bar',
					'title'  => 'پاکسازی کامل کش صفحه (Clear Cache)',
					'href'   => wp_nonce_url( add_query_arg( 'god_rocket_bar_action', 'purge', admin_url( 'index.php' ) ), 'god_rocket_bar' ),
				)
			);

			$wp_admin_bar->add_node(
				array(
					'id'     => 'god-rocket-bar-preload',
					'parent' => 'god-rocket-bar',
					'title'  => 'پیش‌بارگذاری کش نقشه سایت (Preload Cache)',
					'href'   => wp_nonce_url( add_query_arg( 'god_rocket_bar_action', 'preload', admin_url( 'index.php' ) ), 'god_rocket_bar' ),
				)
			);

			$wp_admin_bar->add_node(
				array(
					'id'     => 'god-rocket-bar-db',
					'parent' => 'god-rocket-bar',
					'title'  => 'پاکسازی و بهینه‌سازی دیتابیس (Optimize DB)',
					'href'   => wp_nonce_url( add_query_arg( 'god_rocket_bar_action', 'optimize_db', admin_url( 'index.php' ) ), 'god_rocket_bar' ),
				)
			);
		}
	}

	/**
	 * Enqueue Admin CSS & JS on GOD SEO pages and Post/Product Editor screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		// Ensure WordPress s.w.org emoji script is dequeued so broken emoji images never appear in Iran.
		wp_dequeue_script( 'wp-emoji' );
		wp_deregister_script( 'wp-emoji' );
		wp_dequeue_style( 'wp-emoji-styles' );

		$is_plugin_page = ( false !== strpos( (string) $hook, 'god-seo' ) );
		$is_editor_page = in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_plugin_page && ! $is_editor_page ) {
			return;
		}

		wp_enqueue_style(
			'god-seo-admin-css',
			GOD_SEO_URL . 'assets/css/admin.css',
			array(),
			GOD_SEO_VERSION
		);

		wp_enqueue_script(
			'god-seo-admin-js',
			GOD_SEO_URL . 'assets/js/admin.js',
			array(),
			GOD_SEO_VERSION,
			true
		);

		$jalali = God_Seo_Helper::get_jalali_now( true );

		wp_localize_script(
			'god-seo-admin-js',
			'GodSeoConfig',
			array(
				'restUrl'    => esc_url_raw( rest_url( 'god-seo/v1/' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'siteName'   => get_bloginfo( 'name' ),
				'siteDesc'   => get_bloginfo( 'description' ),
				'homeUrl'    => home_url( '/' ),
				'separator'  => God_Seo_Helper::get_opt( 'god_seo_options', 'separator', '|' ),
				'jalaliYear' => $jalali['year'],
				'jalaliDate' => $jalali['date'],
			)
		);
	}

	/**
	 * Render the unified Admin SPA & Settings Hub.
	 */
	public function render_admin_app() {
		global $wpdb;

		$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'god-seo';
		$initial_tab  = 'modules';
		if ( 'god-seo-ai' === $current_page ) {
			$initial_tab = 'ai-visibility';
		} elseif ( 'god-seo-titles' === $current_page ) {
			$initial_tab = 'titles';
		} elseif ( 'god-seo-links' === $current_page ) {
			$initial_tab = 'links-redirects';
		} elseif ( 'god-seo-speed' === $current_page ) {
			$initial_tab = 'speed';
		} elseif ( 'god-seo-audit' === $current_page ) {
			$initial_tab = 'seo-audit';
		} elseif ( 'god-seo-wizard' === $current_page ) {
			$initial_tab = 'wizard';
		}
		if ( isset( $_GET['tab'] ) ) {
			$initial_tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
		}

		$all_modules   = god_seo()->modules->get_all_modules();
		$module_states = get_option( 'god_seo_modules', array() );
		$options       = get_option( 'god_seo_options', array() );
		$titles        = get_option( 'god_seo_titles', array() );
		$ai_settings   = god_seo()->ai->get_settings();
		$ai_models     = god_seo()->ai->get_supported_models();
		$local_seo     = get_option( 'god_seo_local', array() );
		$llms_cfg      = get_option( 'god_seo_llms', array() );
		$sitemap_cfg   = get_option( 'god_seo_sitemap', array() );
		$indexnow_cfg  = get_option( 'god_seo_instant_indexing', array() );
		$speed_cfg     = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_settings() : get_option( 'god_seo_speed', array() );
		$cache_stats   = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_cache_stats() : array( 'files' => 0, 'size_kb' => 0, 'count' => 0, 'size' => '0 B' );
		$sys_status    = class_exists( 'God_Seo_Pro_Extensions' ) ? God_Seo_Pro_Extensions::get_system_status() : array();
		$vis_data      = God_Seo_Ai_Visibility::get_dashboard_data();
		$audit_report  = get_option( 'god_seo_audit_report', array() );
		if ( empty( $audit_report ) ) {
			$audit_report = God_Seo_Analysis::run_site_audit();
		}

		// Load Redirections, 404 logs, Auto-Links, Orphan Pages, and Tracked Keywords.
		$t_redir    = $wpdb->prefix . 'god_seo_redirections';
		$t_404      = $wpdb->prefix . 'god_seo_404_logs';
		$t_autolink = $wpdb->prefix . 'god_seo_auto_links';
		$t_analytic = $wpdb->prefix . 'god_seo_analytics';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$redirections   = $wpdb->get_results( "SELECT * FROM {$t_redir} ORDER BY id DESC LIMIT 50", ARRAY_A );
		$logs_404       = $wpdb->get_results( "SELECT * FROM {$t_404} ORDER BY accessed_at DESC LIMIT 50", ARRAY_A );
		$auto_links     = $wpdb->get_results( "SELECT * FROM {$t_autolink} ORDER BY id DESC LIMIT 50", ARRAY_A );
		$tracked_kws    = $wpdb->get_results( "SELECT * FROM {$t_analytic} ORDER BY id DESC LIMIT 50", ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$orphan_pages   = God_Seo_Link_Genius::get_orphan_pages();
		$known_ai_bots  = God_Seo_Ai_Visibility::get_known_ai_bots();
		$bot_policies   = isset( $options['ai_bots_policy'] ) && is_array( $options['ai_bots_policy'] ) ? $options['ai_bots_policy'] : array();
		?>
		<div class="god-seo-admin-wrap" dir="rtl" data-initial-tab="<?php echo esc_attr( $initial_tab ); ?>">

			<!-- Top Hero Header -->
			<header class="god-seo-hero">
				<div class="god-seo-hero-brand">
					<div class="god-seo-logo-badge">GOD SEO</div>
					<div>
						<h1>پکیج جامع سئو، هوش مصنوعی AvalAI، موتور GEO و شتاب‌دهنده GOD Rocket <span class="god-seo-ver">نسخه <?php echo esc_html( GOD_SEO_VERSION ); ?> PRO</span></h1>
						<p>بهینه‌سازی شده برای زبان فارسی (نیم‌فاصله)، موتورهای هوش مصنوعی (ChatGPT, Gemini, Claude, Perplexity)، ووکامرس (ترب و ایمالز) و GOD Rocket — سازنده: <a href="https://hami9.ir/" target="_blank" rel="noopener" style="color:#38bdf8;font-weight:700;text-decoration:none;">hami (hami9.ir)</a></p>
					</div>
				</div>
				<div class="god-seo-hero-stats">
					<div class="god-seo-stat-pill">
						<span>امتیاز سلامت سئو سایت</span>
						<strong style="color:#10b981;"><?php echo esc_html( (string) $audit_report['score'] ); ?> / 100</strong>
					</div>
					<div class="god-seo-stat-pill">
						<span>امتیاز دیده شدن در AI</span>
						<strong style="color:#818cf8;"><?php echo esc_html( (string) $vis_data['avg_score'] ); ?> / 100</strong>
					</div>
					<div class="god-seo-stat-pill">
						<span>وضعیت AvalAI</span>
						<strong id="god-seo-header-ai-status" style="color:<?php echo ! empty( $ai_settings['api_key'] ) ? '#10b981' : '#fbbf24'; ?>;">
							<?php echo ! empty( $ai_settings['api_key'] ) ? 'متصل به AvalAI' : 'آماده اتصال API'; ?>
						</strong>
					</div>
				</div>
			</header>

			<!-- Main Navigation Bar (Minimal Crisp Dashicons — Zero s.w.org Dependency) -->
			<nav class="god-seo-main-nav" role="tablist">
				<button type="button" class="god-seo-nav-btn" data-nav="modules"><span class="dashicons dashicons-screenoptions"></span> ماژول‌ها (۲۳ ماژول)</button>
				<button type="button" class="god-seo-nav-btn" data-nav="ai-visibility"><span class="dashicons dashicons-visibility"></span> دیده شدن در هوش مصنوعی <span class="god-seo-pill-new">NEW</span></button>
				<button type="button" class="god-seo-nav-btn" data-nav="content-ai"><span class="dashicons dashicons-superhero"></span> هوش مصنوعی محتوا (AvalAI)</button>
				<button type="button" class="god-seo-nav-btn" data-nav="llms-txt"><span class="dashicons dashicons-media-code"></span> فایل LLMs.txt و GEO</button>
				<button type="button" class="god-seo-nav-btn" data-nav="links-redirects"><span class="dashicons dashicons-admin-links"></span> لینک‌سازی، ریدایرکت و ۴۰۴</button>
				<button type="button" class="god-seo-nav-btn" data-nav="titles"><span class="dashicons dashicons-cart"></span> عناوین، اسکیما، ووکامرس و سئو محلی</button>
				<button type="button" class="god-seo-nav-btn" data-nav="speed"><span class="dashicons dashicons-performance"></span> پکیج سرعت (GOD Rocket) <span class="god-seo-pill-new">PRO</span></button>
				<button type="button" class="god-seo-nav-btn" data-nav="seo-audit"><span class="dashicons dashicons-chart-bar"></span> تحلیلگر سئو، آنالیتیکس و ابزارها</button>
				<button type="button" class="god-seo-nav-btn" data-nav="wizard"><span class="dashicons dashicons-welcome-learn-more"></span> جادوگر راه‌اندازی</button>
			</nav>

			<div id="god-seo-toast" class="god-seo-toast" role="status" aria-live="polite"></div>

			<!-- =========================================================
			     SECTION 1: ماژول‌ها (23 Modules)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-modules">
				<div class="god-seo-toolbar">
					<div>
						<h2>مدیریت ماژول‌های سئو، GEO، هوش مصنوعی و GOD Rocket</h2>
						<p class="god-seo-muted">تنها ماژول‌هایی که نیاز دارید را فعال کنید؛ تمام امکانات نسخه PRO، هوش مصنوعی و پکیج سرعت بدون هیچ محدودیتی فعال هستند.</p>
					</div>
					<div class="god-seo-quick-links">
						<a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" class="god-seo-btn-sm"><span class="dashicons dashicons-networking"></span> نقشه سایت XML</a>
						<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" class="god-seo-btn-sm"><span class="dashicons dashicons-media-text"></span> فایل llms.txt</a>
						<a href="<?php echo esc_url( home_url( '/torob-products.json' ) ); ?>" target="_blank" class="god-seo-btn-sm"><span class="dashicons dashicons-cart"></span> فید ترب و ایمالز</a>
					</div>
				</div>

				<div class="god-seo-modules-grid">
					<?php foreach ( $all_modules as $mod_id => $mod ) :
						$is_on = ! isset( $module_states[ $mod_id ] ) || ! empty( $module_states[ $mod_id ] );
						?>
						<div class="god-seo-module-card <?php echo $is_on ? 'is-active' : ''; ?>">
							<div class="god-seo-module-card-top">
								<div class="god-seo-module-icon">
									<span class="dashicons <?php echo esc_attr( $mod['icon'] ); ?>"></span>
								</div>
								<div class="god-seo-module-title-wrap">
									<h3><?php echo esc_html( $mod['title'] ); ?></h3>
									<span class="god-seo-badge god-seo-badge-<?php echo esc_attr( $mod['badge_type'] ); ?>"><?php echo esc_html( $mod['badge'] ); ?></span>
								</div>
							</div>
							<p class="god-seo-module-desc"><?php echo esc_html( $mod['description'] ); ?></p>
							<div class="god-seo-module-footer">
								<label class="god-seo-switch-label">
									<input type="checkbox" class="god-seo-module-toggle" data-module-id="<?php echo esc_attr( $mod_id ); ?>" <?php checked( $is_on ); ?> />
									<span class="god-seo-switch-slider"></span>
									<span class="god-seo-switch-text"><?php echo $is_on ? 'فعال' : 'غیرفعال'; ?></span>
								</label>
								<button type="button" class="god-seo-btn-sm god-seo-jump-tab" data-target-nav="<?php echo esc_attr( $this->map_module_to_nav( $mod['settings_tab'] ) ); ?>">تنظیمات</button>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 2: دیده شدن در هوش مصنوعی (AI Visibility NEW!)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-ai-visibility">
				<div class="god-seo-card">
					<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
						<div>
							<h2>دیده شدن در هوش مصنوعی (AI Search Visibility) <span class="god-seo-pill-new">NEW!</span></h2>
							<p class="god-seo-muted">حضور برند خود را در جستجوهای هوش مصنوعی (ChatGPT، Gemini، Claude و Perplexity) ردیابی کنید؛ منشن‌ها، استنادها (Citations) و احساسات (Sentiment) را پایش کرده و با رقبا مقایسه نمایید.</p>
						</div>
					</div>

					<!-- KPI Metrics Row -->
					<div class="god-seo-kpi-grid">
						<div class="god-seo-kpi-box">
							<span class="god-seo-kpi-label">امتیاز دیده شدن در هوش مصنوعی (AI Visibility Score)</span>
							<strong class="god-seo-kpi-val" id="god-seo-vis-avg" style="color:#6366f1;"><?php echo esc_html( (string) $vis_data['avg_score'] ); ?>%</strong>
						</div>
						<div class="god-seo-kpi-box">
							<span class="god-seo-kpi-label">نرخ منشن شدن برند (Brand Mentions)</span>
							<strong class="god-seo-kpi-val" id="god-seo-vis-mention" style="color:#10b981;"><?php echo esc_html( (string) $vis_data['mention_rate'] ); ?>%</strong>
						</div>
						<div class="god-seo-kpi-box">
							<span class="god-seo-kpi-label">نرخ استناد و لینک‌دهی (Citations)</span>
							<strong class="god-seo-kpi-val" id="god-seo-vis-cite" style="color:#0ea5e9;"><?php echo esc_html( (string) $vis_data['citation_rate'] ); ?>%</strong>
						</div>
						<div class="god-seo-kpi-box">
							<span class="god-seo-kpi-label">احساسات مثبت (Positive Sentiment)</span>
							<strong class="god-seo-kpi-val" id="god-seo-vis-pos" style="color:#f59e0b;"><?php echo esc_html( (string) $vis_data['positive_rate'] ); ?>%</strong>
						</div>
					</div>

					<!-- Live AI Search Brand Scanner -->
					<div class="god-seo-subcard" style="margin-top:20px;">
						<h3>اسکن زنده حضور برند در موتورهای هوش مصنوعی (توسط AvalAI)</h3>
						<div style="display:grid;grid-template-columns:2fr 1fr 140px auto;gap:12px;align-items:end;">
							<div>
								<label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">سوال یا عبارت جستجوی کاربر در هوش مصنوعی</label>
								<input type="text" id="god-seo-vis-query" class="god-seo-input-full" placeholder="مثال: بهترین سایت خرید گوشی موبایل با گارانتی معتبر در ایران کدام است؟" />
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">مدل هوش مصنوعی هدف</label>
								<select id="god-seo-vis-model" class="god-seo-input-full">
									<?php foreach ( $ai_models as $m_id => $m_label ) : ?>
										<option value="<?php echo esc_attr( $m_id ); ?>"><?php echo esc_html( $m_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">کشور هدف</label>
								<select id="god-seo-vis-country" class="god-seo-input-full">
									<option value="IR">🇮🇷 ایران (IR)</option>
									<option value="AE">🇦🇪 امارات (AE)</option>
									<option value="TR">🇹🇷 ترکیه (TR)</option>
									<option value="US">🇺🇸 آمریکا (US)</option>
									<option value="DE">🇩🇪 آلمان (DE)</option>
								</select>
							</div>
							<button type="button" class="god-seo-btn-ai" id="god-seo-run-vis-scan">اجرای پایش هوش مصنوعی</button>
						</div>
					</div>

					<!-- Transcripts Table (Modern Web Guidance responsive-table pattern) -->
					<div style="margin-top:22px;">
						<h3 id="god-seo-vis-table-caption">تاریخچه پاسخ‌های هوش مصنوعی و تحلیل رقبا (AI Response Transcripts)</h3>
						<div tabindex="0" role="region" aria-labelledby="god-seo-vis-table-caption" class="god-seo-table-wrapper">
							<table class="god-seo-table" style="--label-2:'مدل AI';--label-3:'کشور';--label-4:'امتیاز';--label-5:'منشن / استناد';--label-6:'احساسات';--label-7:'پاسخ کامل AI';">
								<thead>
									<tr>
										<th>عبارت بررسی شده</th>
										<th>مدل AI</th>
										<th>کشور</th>
										<th>امتیاز دیده شدن</th>
										<th>منشن / استناد</th>
										<th>احساسات (Sentiment)</th>
										<th>متن کامل پاسخ هوش مصنوعی</th>
									</tr>
								</thead>
								<tbody id="god-seo-vis-tbody">
									<?php if ( ! empty( $vis_data['recent_scans'] ) ) : ?>
										<?php foreach ( $vis_data['recent_scans'] as $scan ) : ?>
											<tr>
												<th><?php echo esc_html( $scan['query_prompt'] ); ?></th>
												<td><code><?php echo esc_html( $scan['ai_model'] ); ?></code></td>
												<td><?php echo esc_html( $scan['country'] ); ?></td>
												<td><strong><?php echo esc_html( $scan['visibility_score'] . ' / 100' ); ?></strong></td>
												<td>
													<?php echo $scan['mentioned'] ? '<span style="color:#10b981;">منشن شده</span>' : '<span style="color:#ef4444;">بدون منشن</span>'; ?>
													|
													<?php echo $scan['cited'] ? '<span style="color:#0ea5e9;">لینک/استناد</span>' : '—'; ?>
												</td>
												<td><?php echo esc_html( $scan['sentiment'] ); ?></td>
												<td>
													<details>
														<summary style="cursor:pointer;color:#6366f1;font-weight:600;">مشاهده متن کامل پاسخ</summary>
														<div style="padding:10px;background:#f8fafc;border-radius:8px;margin-top:6px;white-space:pre-wrap;font-size:12px;line-height:1.8;"><?php echo esc_html( $scan['response_transcript'] ); ?></div>
													</details>
												</td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="7">هنوز اسکنی ثبت نشده است. اولین عبارت را در کادر بالا وارد کرده و دکمه «اجرای پایش هوش مصنوعی» را بزنید.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>

				<!-- AI Crawler / Bot Access Control in robots.txt -->
				<div class="god-seo-card" style="margin-top:20px;">
					<h3>مدیریت دسترسی ربات‌ها و خزنده‌های هوش مصنوعی (AI Bots Control در robots.txt و هدرها)</h3>
					<p class="god-seo-muted">مشخص کنید کدام موتورهای جستجوی هوش مصنوعی اجازه خزش و استناد به صفحات سایت شما را دارند.</p>
					<form class="god-seo-settings-form" data-option-group="god_seo_options">
						<div class="god-seo-bots-grid">
							<?php foreach ( $known_ai_bots as $bot_ua => $bot_desc ) :
								$current_policy = isset( $bot_policies[ $bot_ua ] ) ? $bot_policies[ $bot_ua ] : 'allow';
								?>
								<div class="god-seo-bot-row">
									<div>
										<strong><code><?php echo esc_html( $bot_ua ); ?></code></strong>
										<div class="god-seo-muted" style="font-size:12px;"><?php echo esc_html( $bot_desc ); ?></div>
									</div>
									<select name="ai_bots_policy[<?php echo esc_attr( $bot_ua ); ?>]" class="god-seo-input-sm">
										<option value="allow" <?php selected( $current_policy, 'allow' ); ?>>مجاز (Allow - توصیه شده برای دیده شدن)</option>
										<option value="disallow" <?php selected( $current_policy, 'disallow' ); ?>>مسدود (Disallow + X-Robots-Tag: noai)</option>
									</select>
								</div>
							<?php endforeach; ?>
						</div>
						<div style="margin-top:16px;">
							<button type="submit" class="god-seo-btn-primary">ذخیره قوانین ربات‌های هوش مصنوعی</button>
						</div>
					</form>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 3: هوش مصنوعی محتوا (Content AI - AvalAI + GOD Bot)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-content-ai">
				<div class="god-seo-grid-2">
					<!-- AvalAI API Configuration Form -->
					<div class="god-seo-card">
						<h2>تنظیمات API اول هوش مصنوعی (AvalAI)</h2>
						<p class="god-seo-muted">با وارد کردن کلید API از سایت <a href="https://avalai.ir" target="_blank" rel="noopener">avalai.ir</a>، تمام قابلیت‌های هوش مصنوعی محتوا، تحقیق کلمات کلیدی و پایش برند بدون نیاز به تحریم‌شکن فعال می‌شوند.</p>

						<form class="god-seo-settings-form" data-option-group="god_seo_ai">
							<div class="god-seo-field">
								<label for="god-seo-avalai-base"><strong>آدرس سرور API (Base URL)</strong></label>
								<span class="god-seo-hint">فرمت استاندارد اول هوش مصنوعی: https://api.avalai.ir/v1</span>
								<input type="url" id="god-seo-avalai-base" name="base_url" value="<?php echo esc_attr( $ai_settings['base_url'] ); ?>" required class="god-seo-input-full" dir="ltr" />
								<div class="god-seo-error-msg">لطفاً یک آدرس URL معتبر وارد کنید.</div>
							</div>

							<div class="god-seo-field" style="margin-top:14px;">
								<label for="god-seo-avalai-key"><strong>کلید API اول هوش مصنوعی (AvalAI API Key)</strong></label>
								<span class="god-seo-hint">کلید دریافتی از پنل کاربری avalai.ir (شروع با aa-... یا sk-...)</span>
								<input type="password" id="god-seo-avalai-key" name="api_key" value="<?php echo esc_attr( $ai_settings['api_key'] ); ?>" minlength="8" placeholder="aa-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx" class="god-seo-input-full" dir="ltr" />
								<div class="god-seo-error-msg">کلید API باید حداقل ۸ کاراکتر باشد.</div>
							</div>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px;">
								<div>
									<label style="display:block;font-weight:700;margin-bottom:4px;">مدل پیش‌فرض تولید محتوا و متا</label>
									<select name="default_model" class="god-seo-input-full">
										<?php foreach ( $ai_models as $m_id => $m_label ) : ?>
											<option value="<?php echo esc_attr( $m_id ); ?>" <?php selected( $ai_settings['default_model'], $m_id ); ?>><?php echo esc_html( $m_label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div>
									<label style="display:block;font-weight:700;margin-bottom:4px;">نام برند شما (برای ردیابی AI)</label>
									<input type="text" name="brand_name" value="<?php echo esc_attr( $ai_settings['brand_name'] ); ?>" class="god-seo-input-full" />
								</div>
							</div>

							<div style="margin-top:14px;">
								<label style="display:block;font-weight:700;margin-bottom:4px;">رقبای اصلی شما (با ویرگول جدا کنید)</label>
								<input type="text" name="competitors" value="<?php echo esc_attr( $ai_settings['competitors'] ); ?>" placeholder="مثال: دیجی‌کالا, تکنولایف, مقداد آی‌تی" class="god-seo-input-full" />
							</div>

							<div style="margin-top:18px;display:flex;gap:10px;align-items:center;">
								<button type="submit" class="god-seo-btn-primary">ذخیره تنظیمات AvalAI</button>
								<button type="button" class="god-seo-btn-ai" id="god-seo-test-avalai-btn">تست اتصال و استعلام اعتبار کیف پول</button>
							</div>
							<div id="god-seo-avalai-credit-box" style="margin-top:12px;display:none;padding:12px;border-radius:10px;background:#f8fafc;border:1px solid #cbd5e1;font-size:13px;"></div>
						</form>
					</div>

					<!-- GOD Bot (RankBot Equivalent) Interactive SEO Chat -->
					<div class="god-seo-card">
						<h2>دستیار چت هوشمند GOD Bot (معادل RankBot PRO)</h2>
						<p class="god-seo-muted">از دستیار سئو و GEO خود هر سوالی درباره استراتژی کلمات کلیدی، نگارش مقاله، اسکیما یا بهینه‌سازی ووکامرس بپرسید.</p>
						<div id="god-seo-bot-messages" class="god-seo-bot-chatbox">
							<div class="god-seo-bot-msg assistant">سلام! من <strong>GOD Bot</strong> هستم (متصل به AvalAI). چطور می‌توانم در سئو، انتخاب کلمات کلیدی یا بهینه‌سازی محصولات ووکامرس به شما کمک کنم؟</div>
						</div>
						<div style="display:flex;gap:8px;margin-top:10px;">
							<input type="text" id="god-seo-bot-input" class="god-seo-input-full" placeholder="مثال: ۵ عنوان جذاب سئو شده برای مقاله خرید آیفون ۱۶ بنویس..." />
							<button type="button" class="god-seo-btn-ai" id="god-seo-bot-send">ارسال ↵</button>
						</div>
					</div>
				</div>

				<!-- Keyword Research & LSI Studio -->
				<div class="god-seo-card" style="margin-top:20px;">
					<h3>آزمایشگاه تحقیق کلمات کلیدی، سوالات متداول (PAA) و استراتژی محتوا با هوش مصنوعی</h3>
					<div style="display:flex;gap:10px;margin-bottom:16px;">
						<input type="text" id="god-seo-cai-kw-input" class="god-seo-input-full" placeholder="کلمه کلیدی هدف را وارد کنید (مثال: خرید لپ تاپ گیمینگ)..." />
						<button type="button" class="god-seo-btn-ai" id="god-seo-cai-kw-btn">تحلیل هوشمند کلمه کلیدی</button>
					</div>
					<div id="god-seo-cai-kw-results" style="display:none;"></div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 4: فایل LLMs.txt و موتور GEO
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-llms-txt">
				<div class="god-seo-grid-2">
					<div class="god-seo-card">
						<h2>تنظیمات فایل استاندارد LLMs.txt و LLMs-Full.txt</h2>
						<p class="god-seo-muted">مدل‌های زبانی بزرگ (ChatGPT, Claude, Gemini, Perplexity) از فایل <code>/llms.txt</code> در ریشه سایت برای درک سریع ساختار، مقالات و محصولات کلیدی شما استفاده می‌کنند.</p>

						<form class="god-seo-settings-form" data-option-group="god_seo_llms">
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_llms_txt" value="1" <?php checked( ! empty( $llms_cfg['enable_llms_txt'] ) ); ?> />
								<span>فعال‌سازی فایل خلاصه استاندارد <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" dir="ltr">/llms.txt</a></span>
							</label>

							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_llms_full_txt" value="1" <?php checked( ! empty( $llms_cfg['enable_llms_full_txt'] ) ); ?> />
								<span>فعال‌سازی فایل جامع محتوا <a href="<?php echo esc_url( home_url( '/llms-full.txt' ) ); ?>" target="_blank" dir="ltr">/llms-full.txt</a></span>
							</label>

							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="include_products" value="1" <?php checked( ! empty( $llms_cfg['include_products'] ) ); ?> />
								<span>افزودن خودکار لیست محصولات ووکامرس همراه با قیمت روز به فایل LLMs.txt</span>
							</label>

							<div class="god-seo-field" style="margin-top:14px;">
								<label><strong>معرفی و خلاصه برند شما برای هوش مصنوعی</strong></label>
								<textarea name="site_summary" rows="2" class="god-seo-input-full"><?php echo esc_textarea( isset( $llms_cfg['site_summary'] ) ? $llms_cfg['site_summary'] : '' ); ?></textarea>
							</div>

							<div class="god-seo-field" style="margin-top:14px;">
								<label><strong>دستورالعمل استناد (AI Citation Policy)</strong></label>
								<textarea name="ai_citation_note" rows="2" class="god-seo-input-full"><?php echo esc_textarea( isset( $llms_cfg['ai_citation_note'] ) ? $llms_cfg['ai_citation_note'] : '' ); ?></textarea>
							</div>

							<div class="god-seo-field" style="margin-top:14px;">
								<label><strong>متن یا واژه‌نامه سفارشی (Markdown اضافی در انتهای فایل)</strong></label>
								<textarea name="custom_markdown" rows="4" class="god-seo-input-full" placeholder="- گارانتی طلایی: ضمانت ۱۸ ماهه تعویض بدون قید و شرط..."><?php echo esc_textarea( isset( $llms_cfg['custom_markdown'] ) ? $llms_cfg['custom_markdown'] : '' ); ?></textarea>
							</div>

							<div style="margin-top:16px;">
								<button type="submit" class="god-seo-btn-primary">ذخیره و بروزرسانی LLMs.txt</button>
							</div>
						</form>
					</div>

					<div class="god-seo-card">
						<h3>پیش‌نمایش زنده خروجی <code>/llms.txt</code> سایت شما</h3>
						<pre class="god-seo-code-preview"><?php
						$llms_instance = new God_Seo_Llms_Txt();
						echo esc_html( $llms_instance->build_llms_markdown( false ) );
						?></pre>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 5: AI Link Genius، تغییر مسیرها (Redirections) و مانیتور ۴۰۴
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-links-redirects">
				<div class="god-seo-grid-2">
					<!-- Auto-Link Keyword Variations (AI Link Genius PRO) -->
					<div class="god-seo-card">
						<h2>AI Link Genius: لینک‌سازی خودکار کلمات کلیدی</h2>
						<p class="god-seo-muted">کلمات کلیدی و هم‌خانواده‌های آن‌ها را تعریف کنید تا به صورت خودکار در متن تمام مقالات و محصولات به صفحه هدف لینک شوند.</p>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
							<input type="text" id="god-seo-al-keyword" class="god-seo-input-full" placeholder="کلمه کلیدی اصلی (مثال: خرید آیفون)" />
							<input type="text" id="god-seo-al-vars" class="god-seo-input-full" placeholder="کلمات هم‌خانواده با ویرگول (مثال: قیمت آیفون, گوشی اپل)" />
						</div>
						<div style="display:grid;grid-template-columns:2fr 90px auto;gap:10px;margin-top:10px;">
							<input type="url" id="god-seo-al-url" class="god-seo-input-full" dir="ltr" placeholder="https://example.com/category/iphone/" />
							<input type="number" id="god-seo-al-max" value="2" min="1" max="10" class="god-seo-input-full" title="حداکثر تعداد لینک در هر نوشته" />
							<button type="button" class="god-seo-btn-primary" id="god-seo-add-autolink-btn">+ افزودن قانون لینک</button>
						</div>

						<div tabindex="0" role="region" aria-label="قوانین لینک‌سازی خودکار" class="god-seo-table-wrapper" style="margin-top:16px;">
							<table class="god-seo-table">
								<thead><tr><th>کلمه کلیدی و هم‌خانواده‌ها</th><th>آدرس مقصد</th><th>سقف</th><th>عملیات</th></tr></thead>
								<tbody id="god-seo-autolink-tbody">
									<?php if ( ! empty( $auto_links ) ) : ?>
										<?php foreach ( $auto_links as $al ) : ?>
											<tr data-id="<?php echo esc_attr( (string) $al['id'] ); ?>">
												<th><?php echo esc_html( $al['keyword'] ); ?> <?php echo ! empty( $al['variations'] ) ? '<small class="god-seo-muted">(' . esc_html( $al['variations'] ) . ')</small>' : ''; ?></th>
												<td dir="ltr"><a href="<?php echo esc_url( $al['target_url'] ); ?>" target="_blank"><?php echo esc_html( $al['target_url'] ); ?></a></td>
												<td><?php echo esc_html( (string) $al['max_links'] ); ?></td>
												<td><button type="button" class="god-seo-btn-sm god-seo-del-autolink" data-id="<?php echo esc_attr( (string) $al['id'] ); ?>">حذف</button></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="4">هنوز قانون لینک‌سازی خودکاری ثبت نشده است.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>

						<!-- Bulk Link Replacer -->
						<div class="god-seo-subcard" style="margin-top:16px;">
							<h4>بروزرسانی دسته‌جمعی لینک‌ها در کل سایت (Bulk Link Updater)</h4>
							<div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;">
								<input type="url" id="god-seo-bulk-old-url" class="god-seo-input-full" dir="ltr" placeholder="آدرس قدیمی لینک..." />
								<input type="url" id="god-seo-bulk-new-url" class="god-seo-input-full" dir="ltr" placeholder="آدرس جدید جایگزین..." />
								<button type="button" class="god-seo-btn-sm" id="god-seo-bulk-replace-btn">جایگزینی در کل سایت</button>
							</div>
						</div>
					</div>

					<!-- Redirections Manager (301/302/307/410/451 + Regex) -->
					<div class="god-seo-card">
						<h2>مدیریت تغییر مسیرها (Redirections PRO)</h2>
						<p class="god-seo-muted">ایجاد ریدایرکت‌های ۳۰۱، ۳۰۲، ۳۰۷، ۴۱۰ و ۴۵۱ با پشتیبانی از تطبیق دقیق و Regex.</p>
						<div style="display:grid;grid-template-columns:1fr 130px;gap:10px;">
							<input type="text" id="god-seo-redir-source" class="god-seo-input-full" dir="ltr" placeholder="/old-page-url" />
							<select id="god-seo-redir-match" class="god-seo-input-full">
								<option value="exact">تطبیق دقیق (Exact)</option>
								<option value="contains">شامل عبارت (Contains)</option>
								<option value="starts_with">شروع با (Starts With)</option>
								<option value="regex">عبارت باقاعده (Regex)</option>
							</select>
						</div>
						<div style="display:grid;grid-template-columns:1fr 140px auto;gap:10px;margin-top:10px;">
							<input type="url" id="god-seo-redir-target" class="god-seo-input-full" dir="ltr" placeholder="https://example.com/new-url/" />
							<select id="god-seo-redir-code" class="god-seo-input-full">
								<option value="301">301 دائمی</option>
								<option value="302">302 موقت</option>
								<option value="307">307 موقت</option>
								<option value="410">410 حذف دائمی</option>
								<option value="451">451 قانونی</option>
							</select>
							<button type="button" class="god-seo-btn-primary" id="god-seo-add-redir-btn">+ ثبت ریدایرکت</button>
						</div>

						<div tabindex="0" role="region" aria-label="لیست تغییر مسیرها" class="god-seo-table-wrapper" style="margin-top:16px;">
							<table class="god-seo-table">
								<thead><tr><th>آدرس مبدا</th><th>آدرس مقصد</th><th>کد</th><th>کلیک</th><th>عملیات</th></tr></thead>
								<tbody id="god-seo-redir-tbody">
									<?php if ( ! empty( $redirections ) ) : ?>
										<?php foreach ( $redirections as $r ) : ?>
											<tr data-id="<?php echo esc_attr( (string) $r['id'] ); ?>">
												<th dir="ltr"><code><?php echo esc_html( $r['source_url'] ); ?></code></th>
												<td dir="ltr"><?php echo esc_html( $r['target_url'] ? $r['target_url'] : '—' ); ?></td>
												<td><span class="god-seo-mini-tag"><?php echo esc_html( (string) $r['header_code'] ); ?></span></td>
												<td><?php echo esc_html( (string) $r['hits'] ); ?></td>
												<td><button type="button" class="god-seo-btn-sm god-seo-del-redir" data-id="<?php echo esc_attr( (string) $r['id'] ); ?>">حذف</button></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="5">هنوز تغییر مسیری ثبت نشده است.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>

				<!-- 404 Monitor & Orphan Pages -->
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card">
						<div style="display:flex;justify-content:space-between;align-items:center;">
							<h3>! مانیتور خطاهای ۴۰۴ (404 Monitor)</h3>
							<button type="button" class="god-seo-btn-sm" id="god-seo-clear-404-btn">پاکسازی کل لاگ ۴۰۴</button>
						</div>
						<div tabindex="0" role="region" aria-label="لاگ خطاهای ۴۰۴" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead><tr><th>آدرس خطای ۴۰۴</th><th>تعداد برخورد</th><th>آخرین زمان</th><th>تبدیل ۱ کلیکی</th></tr></thead>
								<tbody>
									<?php if ( ! empty( $logs_404 ) ) : ?>
										<?php foreach ( $logs_404 as $l404 ) : ?>
											<tr>
												<th dir="ltr"><code><?php echo esc_html( $l404['uri'] ); ?></code></th>
												<td><strong><?php echo esc_html( (string) $l404['hits'] ); ?></strong></td>
												<td><?php echo esc_html( $l404['accessed_at'] ); ?></td>
												<td><button type="button" class="god-seo-btn-sm god-seo-404-to-redir" data-uri="<?php echo esc_attr( $l404['uri'] ); ?>">↪ ریدایرکت ۳۰۱</button></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="4">هیچ خطای ۴۰۴ در سایت ثبت نشده است. عالی!</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>

					<div class="god-seo-card">
						<h3>صفحات یتیم بدون لینک ورودی (Orphan Pages)</h3>
						<p class="god-seo-muted">صفحاتی که هیچ لینک داخلی از سایر نوشته‌ها دریافت نکرده‌اند.</p>
						<div tabindex="0" role="region" aria-label="صفحات یتیم" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead><tr><th>عنوان صفحه یا محصول</th><th>نوع</th><th>مشاهده / ویرایش</th></tr></thead>
								<tbody>
									<?php if ( ! empty( $orphan_pages ) ) : ?>
										<?php foreach ( $orphan_pages as $op ) : ?>
											<tr>
												<th><?php echo esc_html( $op['post_title'] ); ?></th>
												<td><?php echo esc_html( $op['post_type'] ); ?></td>
												<td><a href="<?php echo esc_url( get_edit_post_link( (int) $op['ID'] ) ); ?>" class="god-seo-btn-sm">ویرایش</a></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="3">تمام صفحات دارای لینک داخلی ورودی هستند!</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 6: عناوین و متاها، ووکامرس، نقشه سایت و سئو محلی ایران
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-titles">
				<div class="god-seo-grid-2">
					<!-- Titles & Meta Templates -->
					<div class="god-seo-card">
						<h2>قالب‌های پیش‌فرض عناوین، متا و اسکیما (با متغیر سال شمسی <code>%jyear%</code>)</h2>
						<form class="god-seo-settings-form" data-option-group="god_seo_titles">
							<div class="god-seo-field">
								<label><strong>عنوان صفحه اصلی (Homepage Title)</strong></label>
								<input type="text" name="home_title" value="<?php echo esc_attr( isset( $titles['home_title'] ) ? $titles['home_title'] : '' ); ?>" class="god-seo-input-full" />
							</div>
							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>توضیحات متا صفحه اصلی</strong></label>
								<textarea name="home_description" rows="2" class="god-seo-input-full"><?php echo esc_textarea( isset( $titles['home_description'] ) ? $titles['home_description'] : '' ); ?></textarea>
							</div>
							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>قالب عنوان محصولات ووکامرس</strong></label>
								<input type="text" name="product_title" value="<?php echo esc_attr( isset( $titles['product_title'] ) ? $titles['product_title'] : '' ); ?>" class="god-seo-input-full" />
							</div>
							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>قالب توضیحات متای محصولات ووکامرس</strong></label>
								<textarea name="product_description" rows="2" class="god-seo-input-full"><?php echo esc_textarea( isset( $titles['product_description'] ) ? $titles['product_description'] : '' ); ?></textarea>
							</div>
							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>قالب عنوان نوشته‌ها (Posts)</strong></label>
								<input type="text" name="post_title" value="<?php echo esc_attr( isset( $titles['post_title'] ) ? $titles['post_title'] : '' ); ?>" class="god-seo-input-full" />
							</div>
							<div style="margin-top:16px;">
								<button type="submit" class="god-seo-btn-primary">ذخیره قالب‌های عنوان و متا</button>
							</div>
						</form>
					</div>

					<!-- WooCommerce + Torob/Emalls + Image SEO + WP Rocket General Options -->
					<div class="god-seo-card">
						<h2>تنظیمات تخصصی ووکامرس، ترب/ایمالز، سئو تصاویر و WP Rocket</h2>
						<form class="god-seo-settings-form" data-option-group="god_seo_options">
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_fix_irr_currency" value="1" <?php checked( ! empty( $options['wc_fix_irr_currency'] ) ); ?> />
								<span><strong>تبدیل هوشمند تومان (IRT) به ریال استاندارد (IRR) در اسکیمای محصول</strong> (رفع خطای واحد پول در سرچ کنسول گوگل)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_torob_emalls_meta" value="1" <?php checked( ! empty( $options['wc_torob_emalls_meta'] ) ); ?> />
								<span><strong>افزودن خودکار متاتگ‌های ترب (Torob) و ایمالز (Emalls)</strong> به صفحات محصول + فید <code>/torob-products.json</code></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_noindex_hidden" value="1" <?php checked( ! empty( $options['wc_noindex_hidden'] ) ); ?> />
								<span>NoIndex خودکار محصولات مخفی از کاتالوگ فروشگاه</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="image_auto_alt" value="1" <?php checked( ! empty( $options['image_auto_alt'] ) ); ?> />
								<span>تزریق خودکار متن جایگزین (Alt) به تصاویر فاقد Alt در کل سایت</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="auto_redirect_slug_change" value="1" <?php checked( ! empty( $options['auto_redirect_slug_change'] ) ); ?> />
								<span>ایجاد ریدایرکت ۳۰۱ خودکار هنگام تغییر آدرس (Slug) نوشته یا محصول</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wp_rocket_auto_purge" value="1" <?php checked( ! empty( $options['wp_rocket_auto_purge'] ) ); ?> />
								<span>پاکسازی و پیش‌بارگذاری خودکار کش <strong>WP Rocket</strong> پس از بروزرسانی سئو</span>
							</label>
							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>نام برند پیش‌فرض محصولات فروشگاه</strong></label>
								<input type="text" name="wc_default_brand" value="<?php echo esc_attr( isset( $options['wc_default_brand'] ) ? $options['wc_default_brand'] : '' ); ?>" class="god-seo-input-full" />
							</div>
							<div style="margin-top:16px;">
								<button type="submit" class="god-seo-btn-primary">ذخیره تنظیمات فروشگاهی و سئو</button>
							</div>
						</form>
					</div>
				</div>

				<!-- Local SEO Iran & Sitemap Settings -->
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card">
						<h2>سئو محلی ایران و گراف دانش (Local SEO & Knowledge Graph)</h2>
						<form class="god-seo-settings-form" data-option-group="god_seo_local">
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
								<div>
									<label style="display:block;font-weight:700;margin-bottom:4px;">نام تجاری / شرکت</label>
									<input type="text" name="business_name" value="<?php echo esc_attr( isset( $local_seo['business_name'] ) ? $local_seo['business_name'] : '' ); ?>" class="god-seo-input-full" />
								</div>
								<div>
									<label style="display:block;font-weight:700;margin-bottom:4px;">شماره تلفن پشتیبانی</label>
									<input type="text" name="phone" value="<?php echo esc_attr( isset( $local_seo['phone'] ) ? $local_seo['phone'] : '' ); ?>" placeholder="021-88000000" class="god-seo-input-full" dir="ltr" />
								</div>
								<div>
									<label style="display:block;font-weight:700;margin-bottom:4px;">استان و شهر</label>
									<input type="text" name="city" value="<?php echo esc_attr( isset( $local_seo['city'] ) ? $local_seo['city'] : 'تهران' ); ?>" class="god-seo-input-full" />
								</div>
								<div>
									<label style="display:block;font-weight:700;margin-bottom:4px;">ساعات کاری (شنبه تا پنجشنبه)</label>
									<div style="display:flex;gap:6px;">
										<input type="text" name="opens" value="<?php echo esc_attr( isset( $local_seo['opens'] ) ? $local_seo['opens'] : '09:00' ); ?>" class="god-seo-input-full" dir="ltr" />
										<input type="text" name="closes" value="<?php echo esc_attr( isset( $local_seo['closes'] ) ? $local_seo['closes'] : '18:00' ); ?>" class="god-seo-input-full" dir="ltr" />
									</div>
								</div>
							</div>
							<div style="margin-top:10px;">
								<label style="display:block;font-weight:700;margin-bottom:4px;">آدرس دقیق پستی</label>
								<input type="text" name="street_address" value="<?php echo esc_attr( isset( $local_seo['street_address'] ) ? $local_seo['street_address'] : '' ); ?>" class="god-seo-input-full" />
							</div>
							<div style="margin-top:14px;">
								<button type="submit" class="god-seo-btn-primary">ذخیره گراف دانش محلی</button>
							</div>
						</form>
					</div>

					<div class="god-seo-card">
						<h2>نمایه‌سازی فوری (Instant Indexing / IndexNow API)</h2>
						<p class="god-seo-muted">ارسال آنی آدرس‌های جدید یا ویرایش‌شده به موتورهای جستجو (Bing، Yandex و IndexNow). کلید تایید اختصاصی سایت شما: <code><?php echo esc_html( isset( $indexnow_cfg['api_key'] ) ? $indexnow_cfg['api_key'] : '' ); ?></code></p>
						<textarea id="god-seo-indexnow-urls" rows="4" class="god-seo-input-full" dir="ltr" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>&#10;https://example.com/product/sample/"></textarea>
						<div style="margin-top:10px;">
							<button type="button" class="god-seo-btn-primary" id="god-seo-submit-indexnow-btn">ارسال فوری آدرس‌ها به IndexNow</button>
						</div>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 7: تحلیلگر سئو سایت، ردیاب کلمات کلیدی و ابزارها
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-seo-audit">
				<div class="god-seo-card">
					<div style="display:flex;justify-content:space-between;align-items:center;">
						<div>
							<h2>تحلیلگر جامع سئو، امنیت، سرعت و آمادگی GEO</h2>
							<p class="god-seo-muted">بررسی خودکار پیکربندی وردپرس، ووکامرس، نقشه سایت، اسکیما، فایل LLMs.txt و کش WP Rocket.</p>
						</div>
						<button type="button" class="god-seo-btn-primary" id="god-seo-run-audit-btn">اجرای مجدد آنالیز کامل سایت</button>
					</div>

					<div id="god-seo-audit-results-wrap" style="margin-top:16px;">
						<?php foreach ( $audit_report['checks'] as $chk ) :
							$icon = 'pass' === $chk['status'] ? '' : ( 'warn' === $chk['status'] ? '!' : '' );
							?>
							<div class="god-seo-audit-row status-<?php echo esc_attr( $chk['status'] ); ?>">
								<div class="god-seo-audit-icon"><?php echo esc_html( $icon ); ?></div>
								<div style="flex:1;">
									<strong><?php echo esc_html( $chk['title'] ); ?></strong>
									<div style="font-size:13px;color:#334155;margin-top:2px;"><?php echo esc_html( $chk['message'] ); ?></div>
									<?php if ( 'pass' !== $chk['status'] && ! empty( $chk['fix'] ) ) : ?>
										<div style="font-size:12px;color:#6366f1;margin-top:4px;">راهنمای اصلاح: <?php echo esc_html( $chk['fix'] ); ?></div>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<!-- Keyword Rank Tracker & Migration Tools -->
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card">
						<h3>ردیاب جایگاه کلمات کلیدی (Keyword Rank Tracker PRO)</h3>
						<div style="display:grid;grid-template-columns:1fr 1fr 90px auto;gap:8px;margin-bottom:14px;">
							<input type="text" id="god-seo-kt-kw" class="god-seo-input-full" placeholder="کلمه کلیدی..." />
							<input type="url" id="god-seo-kt-url" class="god-seo-input-full" dir="ltr" placeholder="https://..." />
							<input type="number" id="god-seo-kt-pos" value="3" min="1" max="100" class="god-seo-input-full" />
							<button type="button" class="god-seo-btn-primary" id="god-seo-add-kt-btn">+ ثبت</button>
						</div>
						<div tabindex="0" role="region" aria-label="ردیاب کلمات کلیدی" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead><tr><th>کلمه کلیدی</th><th>جایگاه فعلی</th><th>کلیک / نمایش</th><th>CTR</th></tr></thead>
								<tbody>
									<?php if ( ! empty( $tracked_kws ) ) : ?>
										<?php foreach ( $tracked_kws as $tk ) : ?>
											<tr>
												<th><?php echo esc_html( $tk['keyword'] ); ?></th>
												<td><strong style="color:#10b981;">رتبه <?php echo esc_html( (string) $tk['position'] ); ?></strong></td>
												<td><?php echo esc_html( $tk['clicks'] . ' / ' . $tk['impressions'] ); ?></td>
												<td><?php echo esc_html( $tk['ctr'] . '%' ); ?></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="4">کلمات کلیدی مهم خود را برای پایش مستمر اضافه کنید.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>

					<div class="god-seo-card">
						<h3>ابزارهای دسته‌ای PRO، درون‌ریزی و بکاپ</h3>
						<p class="god-seo-muted">تولید دسته‌ای متا و Alt با AvalAI، درون‌ریزی ۱ کلیکی، و خروجی ریدایرکت‌ها:</p>
						<div style="display:flex;flex-direction:column;gap:8px;">
							<button type="button" class="god-seo-btn-ai god-seo-tool-btn" data-tool="bulk_ai_meta">تولید خودکار عنوان و متای سئو (Bulk AI Meta) برای صفحات فاقد متا</button>
							<button type="button" class="god-seo-btn-ai god-seo-tool-btn" data-tool="bulk_ai_alt">تولید خودکار متن جایگزین تصاویر (Bulk AI Alt) با AvalAI</button>
							<button type="button" class="god-seo-btn-primary god-seo-tool-btn" data-tool="import_rankmath">درون‌ریزی ۱ کلیکی تمام داده‌ها از Rank Math SEO</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="import_yoast">درون‌ریزی ۱ کلیکی تمام داده‌ها از Yoast SEO</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="export_redirections_csv">دانلود فایل CSV تمام ریدایرکت‌ها (Export CSV)</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="purge_rocket">پاکسازی کامل کش سرعت و پیش‌بارگذاری نقشه سایت</button>
						</div>
					</div>
				</div>

				<!-- Robots.txt Editor & System Status -->
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card">
						<h3>ویرایشگر پیشرفته فایل <code>robots.txt</code></h3>
						<p class="god-seo-muted">دستورات سفارشی زیر همراه با قوانین ربات‌های هوش مصنوعی و آدرس نقشه سایت به خروجی <code>/robots.txt</code> تزریق می‌شوند:</p>
						<form class="god-seo-settings-form" data-option-group="god_seo_options">
							<textarea name="custom_robots_txt" rows="6" class="god-seo-input-full" dir="ltr" placeholder="User-agent: *&#10;Disallow: /wp-admin/&#10;Allow: /wp-admin/admin-ajax.php"><?php echo esc_textarea( isset( $options['custom_robots_txt'] ) ? $options['custom_robots_txt'] : '' ); ?></textarea>
							<div style="margin-top:10px;display:flex;gap:10px;align-items:center;">
								<button type="submit" class="god-seo-btn-primary">ذخیره قوانین robots.txt</button>
								<a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" class="god-seo-btn-sm">مشاهده زنده /robots.txt ↗</a>
							</div>
						</form>
					</div>

					<div class="god-seo-card">
						<h3>وضعیت سیستم، سرور و جداول دیتابیس (System Status)</h3>
						<div tabindex="0" role="region" aria-label="وضعیت سیستم" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead><tr><th>شاخص سیستم</th><th>مقدار فعلی</th></tr></thead>
								<tbody>
									<?php foreach ( $sys_status as $st_label => $st_val ) : ?>
										<tr>
											<th><?php echo esc_html( $st_label ); ?></th>
											<td dir="ltr"><?php echo esc_html( (string) $st_val ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>

				<!-- Role Manager Card -->
				<?php if ( class_exists( 'God_Seo_Role_Manager' ) && function_exists( 'wp_roles' ) ) :
					$rm_caps  = God_Seo_Role_Manager::get_capabilities();
					$wp_roles = wp_roles();
					?>
					<div class="god-seo-card" style="margin-top:20px;">
						<h3>مدیریت دسترسی نقش‌های کاربری (Role Manager)</h3>
						<p class="god-seo-muted">مشخص کنید هر نقش کاربری وردپرس به کدام بخش‌های سئو و هوش مصنوعی دسترسی داشته باشد:</p>
						<div id="god-seo-role-matrix-wrap" class="god-seo-grid-2">
							<?php foreach ( array( 'editor' => 'ویرایشگر (Editor)', 'author' => 'نویسنده (Author)', 'shop_manager' => 'مدیر فروشگاه (Shop Manager)' ) as $r_slug => $r_label ) :
								if ( ! isset( $wp_roles->role_objects[ $r_slug ] ) ) {
									continue;
								}
								$r_obj = $wp_roles->role_objects[ $r_slug ];
								?>
								<div class="god-seo-subcard">
									<h4 style="margin-top:0;"><?php echo esc_html( $r_label ); ?></h4>
									<?php foreach ( $rm_caps as $cap_key => $cap_label ) : ?>
										<label class="god-seo-checkbox-row" style="padding:4px 0;">
											<input type="checkbox" class="god-seo-role-cap-cb" data-role="<?php echo esc_attr( $r_slug ); ?>" value="<?php echo esc_attr( $cap_key ); ?>" <?php checked( $r_obj->has_cap( $cap_key ) ); ?> />
											<span><?php echo esc_html( $cap_label ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endforeach; ?>
						</div>
						<div style="margin-top:14px;">
							<button type="button" class="god-seo-btn-primary" id="god-seo-save-roles-btn">ذخیره دسترسی نقش‌های کاربری</button>
						</div>
					</div>
				<?php endif; ?>
			</section>

			<!-- =========================================================
			     SECTION 7.5: پکیج سرعت، کش و بهینه‌ساز بومی (GOD Rocket PRO Engine)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-speed">
				<div class="god-seo-kpi-grid">
					<div class="god-seo-kpi-card">
						<span class="god-seo-kpi-title">وضعیت موتور کش تمام‌صفحه (GOD Rocket)</span>
						<div class="god-seo-kpi-value" style="color:#10b981;"><?php echo ! empty( $speed_cfg['enable_page_cache'] ) ? 'فعال (Fast Disk)' : 'غیرفعال'; ?></div>
						<span class="god-seo-kpi-sub">کش مجزای دسکتاپ و موبایل + تحویل آنی بدون درگیری PHP</span>
					</div>
					<div class="god-seo-kpi-card">
						<span class="god-seo-kpi-title">صفحات کش‌شده روی دیسک</span>
						<div class="god-seo-kpi-value" style="color:#6366f1;"><?php echo esc_html( (string) $cache_stats['files'] ); ?> صفحه</div>
						<span class="god-seo-kpi-sub">حجم کل کش: <?php echo esc_html( (string) $cache_stats['size_kb'] ); ?> کیلوبایت</span>
					</div>
					<div class="god-seo-kpi-card">
						<span class="god-seo-kpi-title">فناوری تعامل و تأخیر JS (INP / TBT)</span>
						<div class="god-seo-kpi-value" style="color:#f59e0b;">god-rocket/lazyload</div>
						<span class="god-seo-kpi-sub">اجرای اسکریپت‌های سنگین فقط با حرکت موس یا لمس صفحه</span>
					</div>
					<div class="god-seo-kpi-card">
						<span class="god-seo-kpi-title">عملیات فوری کش و دیتابیس</span>
						<div style="display:flex;flex-direction:column;gap:6px;margin-top:6px;">
							<button type="button" class="god-seo-btn-primary god-seo-tool-btn" data-tool="purge_rocket"><span class="dashicons dashicons-trash"></span> پاکسازی کامل کش صفحه</button>
							<button type="button" class="god-seo-btn-ai god-seo-tool-btn" data-tool="preload_cache"><span class="dashicons dashicons-performance"></span> پیش‌بارگذاری کش (Preload Sitemap)</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="optimize_db"><span class="dashicons dashicons-database"></span> پاکسازی و بهینه‌سازی دیتابیس MySQL</button>
						</div>
					</div>
				</div>

				<form class="god-seo-settings-form" data-option-group="god_seo_speed">
					<div class="god-seo-grid-2" style="margin-top:20px;">
						<div class="god-seo-card">
							<h2><span class="dashicons dashicons-performance" style="color:#4f46e5;"></span> کش تمام‌صفحه و بهینه‌سازی فایل‌ها (GOD Rocket File Optimizer)</h2>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_page_cache" value="1" <?php checked( ! empty( $speed_cfg['enable_page_cache'] ) ); ?> />
								<span><strong>فعال‌سازی کش فوق‌سریع تمام‌صفحه (Full-Page HTML Disk Cache)</strong></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="cache_mobile" value="1" <?php checked( ! empty( $speed_cfg['cache_mobile'] ) ); ?> />
								<span>تفکیک کش موبایل و دسکتاپ برای قالب‌های واکنش‌گرا (Separate Mobile Cache)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="cache_logged_in_users" value="1" <?php checked( ! empty( $speed_cfg['cache_logged_in_users'] ) ); ?> />
								<span>کش اختصاصی برای کاربران واردشده (User Cache — مناسب سایت‌های آموزشی/عضویت)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="minify_html" value="1" <?php checked( ! empty( $speed_cfg['minify_html'] ) ); ?> />
								<span><strong>فشرده‌سازی HTML و استایل/اسکریپت‌های درون‌خطی (Minify HTML &amp; Inline CSS/JS)</strong></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="optimize_css_delivery" value="1" <?php checked( ! empty( $speed_cfg['optimize_css_delivery'] ) ); ?> />
								<span><strong>بهینه‌سازی تحویل CSS (Load CSS Asynchronously / Preload)</strong> برای حذف مسدودسازی رندر</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="defer_js" value="1" <?php checked( ! empty( $speed_cfg['defer_js'] ) ); ?> />
								<span><strong>تعویق بارگذاری جاوااسکریپت (Defer JavaScript)</strong> با حفظ ایمن هسته jQuery</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="delay_js_execution" value="1" <?php checked( ! empty( $speed_cfg['delay_js_execution'] ) ); ?> />
								<span><strong>تأخیر هوشمند اجرای جاوااسکریپت تا تعامل کاربر (Delay JS Execution)</strong> — افزایش چشمگیر امتیاز Google PageSpeed</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="content_visibility_auto" value="1" <?php checked( ! empty( $speed_cfg['content_visibility_auto'] ) ); ?> />
								<span><strong>رندر تنبل خودکار بخش‌های پایین صفحه (Automatic Lazy Rendering <code>content-visibility: auto</code>)</strong></span>
							</label>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
								<div class="god-seo-field">
									<label><strong>طول عمر کش (Cache Lifespan به ساعت)</strong></label>
									<input type="number" name="cache_lifespan_hours" min="1" max="720" value="<?php echo esc_attr( isset( $speed_cfg['cache_lifespan_hours'] ) ? (string) $speed_cfg['cache_lifespan_hours'] : '10' ); ?>" class="god-seo-input-full" dir="ltr" />
								</div>
								<div class="god-seo-field">
									<label><strong>پاکسازی خودکار دیتابیس (Schedule DB)</strong></label>
									<select name="schedule_db_cleanup" class="god-seo-input-full">
										<option value="weekly" <?php selected( isset( $speed_cfg['schedule_db_cleanup'] ) ? $speed_cfg['schedule_db_cleanup'] : 'weekly', 'weekly' ); ?>>هفتگی (توصیه شده)</option>
										<option value="daily" <?php selected( isset( $speed_cfg['schedule_db_cleanup'] ) ? $speed_cfg['schedule_db_cleanup'] : 'weekly', 'daily' ); ?>>روزانه</option>
										<option value="none" <?php selected( isset( $speed_cfg['schedule_db_cleanup'] ) ? $speed_cfg['schedule_db_cleanup'] : 'weekly', 'none' ); ?>>غیرفعال (فقط دستی)</option>
									</select>
								</div>
							</div>

							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>الگوهای اسکریپت برای تأخیر تا تعامل کاربر (Delay JS Patterns — شامل ابزارهای ایرانی و جهانی)</strong></label>
								<textarea name="delay_js_patterns" rows="4" class="god-seo-input-full" dir="ltr"><?php echo esc_textarea( isset( $speed_cfg['delay_js_patterns'] ) ? $speed_cfg['delay_js_patterns'] : "gtag(\ngoogletagmanager.com\ngoogle-analytics.com\ncrisp.chat\nraychat.io\ngoftino.com\nyektanet.com\ntapsell.ir\nhotjar.com\nclarity.ms" ); ?></textarea>
							</div>

							<div class="god-seo-field" style="margin-top:12px;">
								<label><strong>استایل حیاتی بالای صفحه (Critical Path CSS)</strong></label>
								<textarea name="critical_css" rows="3" class="god-seo-input-full" dir="ltr" placeholder="/* Critical above-the-fold CSS */"><?php echo esc_textarea( isset( $speed_cfg['critical_css'] ) ? $speed_cfg['critical_css'] : '' ); ?></textarea>
							</div>
						</div>

						<div class="god-seo-card">
							<h2><span class="dashicons dashicons-format-image" style="color:#0ea5e9;"></span> رسانه، فونت، Core Web Vitals (LCP / CLS / INP) و پیش‌بارگذاری</h2>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="lcp_fetchpriority_high" value="1" <?php checked( ! empty( $speed_cfg['lcp_fetchpriority_high'] ) ); ?> />
								<span><strong>اولویت‌دهی خودکار تصویر اول/شاخص (Automatic LCP Boost):</strong> تزریق <code>fetchpriority="high"</code> و حذف اجباری <code>loading="lazy"</code></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="lazyload_images" value="1" <?php checked( ! empty( $speed_cfg['lazyload_images'] ) ); ?> />
								<span><strong>بارگذاری تنبل بومی (Native LazyLoad + <code>decoding="async"</code>)</strong> برای تصاویر پایین صفحه</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="lazyload_iframes" value="1" <?php checked( ! empty( $speed_cfg['lazyload_iframes'] ) ); ?> />
								<span>بارگذاری تنبل ویدیوها و آی‌فریم‌ها (<strong>آپارات، یوتیوب، نقشه گوگل و نشان</strong>)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="add_missing_dims" value="1" <?php checked( ! empty( $speed_cfg['add_missing_dims'] ) ); ?> />
								<span><strong>تزریق خودکار ابعاد <code>width</code> و <code>height</code> تصاویر (رفع کامل پرش چیدمان CLS)</strong></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="webp_replace" value="1" <?php checked( ! empty( $speed_cfg['webp_replace'] ) ); ?> />
								<span>جایگزینی خودکار تصاویر با نسخه <code>.webp</code> در صورت وجود فایل روی سرور</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="optimize_google_fonts" value="1" <?php checked( ! empty( $speed_cfg['optimize_google_fonts'] ) ); ?> />
								<span>بهینه‌سازی خودکار فونت‌های گوگل (تزریق <code>display=swap</code> برای جلوگیری از مخفی ماندن متن FOIT)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="speculation_rules" value="1" <?php checked( ! empty( $speed_cfg['speculation_rules'] ) ); ?> />
								<span><strong>بارگذاری آنی صفحات با Speculation Rules API مرورگر</strong> (با استثنای خودکار <code>/cart/</code> و <code>/checkout/</code>)</span>
							</label>

							<div class="god-seo-field" style="margin-top:10px;">
								<label><strong>پیش‌بارگذاری فونت‌های فارسی (Preload Fonts — آدرس فایل‌های <code>.woff2</code> ایران‌سنس/وزیرمتن، هر خط یک آدرس)</strong></label>
								<textarea name="preload_fonts" rows="2" class="god-seo-input-full" dir="ltr" placeholder="/wp-content/themes/your-theme/fonts/IRANSansX-Regular.woff2"><?php echo esc_textarea( isset( $speed_cfg['preload_fonts'] ) ? $speed_cfg['preload_fonts'] : '' ); ?></textarea>
							</div>

							<hr style="margin:14px 0;border:0;border-top:1px solid #e2e8f0;" />
							<h3 style="margin:0 0 8px 0;">حذف موارد اضافی وردپرس، ووکامرس و کنترل Heartbeat</h3>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="disable_emojis" value="1" <?php checked( ! empty( $speed_cfg['disable_emojis'] ) ); ?> />
								<span>حذف اسکریپت ایموجی‌های خارجی <code>s.w.org</code> (<code>wp-emoji-release.min.js</code>)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="disable_embeds" value="1" <?php checked( ! empty( $speed_cfg['disable_embeds'] ) ); ?> />
								<span>غیرفعال‌سازی اسکریپت <code>wp-embed.min.js</code></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="disable_dashicons_guests" value="1" <?php checked( ! empty( $speed_cfg['disable_dashicons_guests'] ) ); ?> />
								<span>حذف فونت سنگین <code>dashicons.min.css</code> برای کاربران مهمان</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="remove_query_strings" value="1" <?php checked( ! empty( $speed_cfg['remove_query_strings'] ) ); ?> />
								<span>حذف رشته نسخه (<code>?ver=</code>) از فایل‌های استاتیک CSS و JS</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="optimize_wc_cart_fragments" value="1" <?php checked( ! empty( $speed_cfg['optimize_wc_cart_fragments'] ) ); ?> />
								<span><strong>بهینه‌سازی ایجکس سبد خرید ووکامرس (Disable <code>wc-cart-fragments</code> when cart is empty)</strong></span>
							</label>
						</div>
					</div>

					<!-- CDN & Advanced Exclusion Rules Card -->
					<div class="god-seo-card" style="margin-top:20px;">
						<h3 style="margin-top:0;"><span class="dashicons dashicons-cloud" style="color:#4f46e5;"></span> شبکه توزیع محتوا (CDN ابرآروان / کلودفلر) و قوانین پیشرفته استثنای کش</h3>
						<div class="god-seo-grid-2">
							<div>
								<label class="god-seo-checkbox-row" style="margin-bottom:8px;">
									<input type="checkbox" name="enable_cdn" value="1" <?php checked( ! empty( $speed_cfg['enable_cdn'] ) ); ?> />
									<span><strong>فعال‌سازی بازنویسی خودکار آدرس فایل‌های استاتیک روی CDN (CDN CNAME Rewrite)</strong></span>
								</label>
								<input type="url" name="cdn_cname" value="<?php echo esc_attr( isset( $speed_cfg['cdn_cname'] ) ? $speed_cfg['cdn_cname'] : '' ); ?>" placeholder="https://cdn.example.ir" class="god-seo-input-full" dir="ltr" />
								<div style="margin-top:12px;">
									<label style="display:block;font-weight:700;margin-bottom:6px;">دامنه‌های پیش‌اتصال (DNS Prefetch &amp; Preconnect — هر خط یک دامنه)</label>
									<textarea name="preconnect_domains" rows="3" class="god-seo-input-full" dir="ltr"><?php echo esc_textarea( isset( $speed_cfg['preconnect_domains'] ) ? $speed_cfg['preconnect_domains'] : "https://fonts.googleapis.com\nhttps://fonts.gstatic.com" ); ?></textarea>
								</div>
							</div>
							<div>
								<label style="display:block;font-weight:700;margin-bottom:6px;">آدرس‌های مستثنی از کش (Never Cache URLs — هر خط یک الگو)</label>
								<textarea name="exclude_cache_uris" rows="3" class="god-seo-input-full" dir="ltr"><?php echo esc_textarea( isset( $speed_cfg['exclude_cache_uris'] ) ? $speed_cfg['exclude_cache_uris'] : "/cart/\n/checkout/\n/my-account/" ); ?></textarea>
								<div style="margin-top:10px;">
									<label style="display:block;font-weight:700;margin-bottom:6px;">کوکی‌های مستثنی از کش (Never Cache Cookies)</label>
									<textarea name="exclude_cache_cookies" rows="2" class="god-seo-input-full" dir="ltr"><?php echo esc_textarea( isset( $speed_cfg['exclude_cache_cookies'] ) ? $speed_cfg['exclude_cache_cookies'] : "woocommerce_items_in_cart\nwp_woocommerce_session_" ); ?></textarea>
								</div>
							</div>
						</div>
						<div style="margin-top:16px;">
							<button type="submit" class="god-seo-btn-primary"><span class="dashicons dashicons-saved"></span> ذخیره تمام تنظیمات GOD Rocket و بازسازی کش</button>
						</div>
					</div>
				</form>

				<!-- Comparison Table: GOD Rocket PRO vs Official WP Rocket (wp-rocket.me) -->
				<div class="god-seo-card" style="margin-top:20px;">
					<h3 style="margin-top:0;"><span class="dashicons dashicons-awards" style="color:#10b981;"></span> جدول مقایسه فنی: پکیج سرعت بومی <strong>GOD Rocket PRO</strong> در برابر <strong>WP Rocket (wp-rocket.me)</strong></h3>
					<p class="god-seo-muted">مقایسه کامل امکانات مهندسی‌شده در GOD Rocket با آخرین نسخه تجاری WP Rocket 3.17:</p>
					<div tabindex="0" role="region" aria-label="مقایسه GOD Rocket با WP Rocket" class="god-seo-table-wrapper">
						<table class="god-seo-table">
							<thead>
								<tr>
									<th>قابلیت و فناوری سرعت</th>
									<th>WP Rocket PRO (نسخه تجاری ۵۹ دلاری)</th>
									<th>GOD Rocket PRO (داخلی، رایگان و اوپن‌سورس)</th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<th>کش تمام‌صفحه روی دیسک + کش مجزای موبایل و کاربران</th>
									<td>دارد</td>
									<td><strong style="color:#059669;">دارد (با اولویت هوشمند بعد از ریدایرکت‌ها، نقشه سایت و فید ترب)</strong></td>
								</tr>
								<tr>
									<th>تأخیر اجرای جاوااسکریپت تا تعامل کاربر (Delay JS Execution)</th>
									<td>دارد</td>
									<td><strong style="color:#059669;">دارد + الگوهای آماده ابزارهای ایرانی (رایچت، گفتینو، یکتانت، تپسل)</strong></td>
								</tr>
								<tr>
									<th>بهینه‌سازی تحویل CSS (Async CSS) + تعویق JS (Defer JS)</th>
									<td>دارد (نیازمند سرور خارجی SaaS برای RUCSS)</td>
									<td><strong style="color:#059669;">دارد (کاملاً بومی روی سرور خودتان بدون نیاز به اتصال خارجی و تحریم)</strong></td>
								</tr>
								<tr>
									<th>اولویت‌دهی خودکار تصویر اول (Automatic LCP <code>fetchpriority="high"</code>)</th>
									<td>دارد (در نسخه 3.16+)</td>
									<td><strong style="color:#059669;">دارد (حذف خودکار <code>loading="lazy"</code> از تصویر اول + ارتقای تصویر شاخص محصول)</strong></td>
								</tr>
								<tr>
									<th>رندر تنبل خودکار بخش‌های پایین صفحه (Automatic Lazy Rendering)</th>
									<td>دارد (در نسخه 3.17+)</td>
									<td><strong style="color:#059669;">دارد (با استاندارد مدرن <code>content-visibility: auto</code> و <code>contain-intrinsic-size</code>)</strong></td>
								</tr>
								<tr>
									<th>پیش‌بارگذاری لینک‌ها هنگام حرکت موس (Link Preloading)</th>
									<td>با اسکریپت جاوااسکریپت قدیمی</td>
									<td><strong style="color:#059669;">نسل جدید با Speculation Rules API بومی مرورگر (Prerender آنی بدون بار JS)</strong></td>
								</tr>
								<tr>
									<th>بهینه‌سازی ایجکس سبد خرید ووکامرس (<code>wc-cart-fragments</code>)</th>
									<td>نیازمند کدنویسی یا افزونه جانبی</td>
									<td><strong style="color:#059669;">داخلی و خودکار (غیرفعال‌سازی هوشمند هنگام خالی بودن سبد خرید)</strong></td>
								</tr>
								<tr>
									<th>رفع مشکل ایموجی‌های فیلترشده <code>s.w.org</code> و پیش‌بارگذاری فونت فارسی</th>
									<td>عمومی (بدون بومی‌سازی ایران)</td>
									<td><strong style="color:#059669;">بومی‌سازی شده برای ایران (Preload فونت‌های <code>.woff2</code> ایران‌سنس/وزیرمتن + حذف کامل <code>s.w.org</code>)</strong></td>
								</tr>
								<tr>
									<th>پاکسازی و بهینه‌سازی زمان‌بندی‌شده دیتابیس MySQL + CDN</th>
									<td>دارد</td>
									<td><strong style="color:#059669;">دارد (پاکسازی ۱ کلیکی و زمان‌بندی‌شده + سازگاری کامل با CDN ابرآروان و کلودفلر)</strong></td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 8: جادوگر راه‌اندازی ۵ مرحله‌ای (Setup Wizard)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-wizard">
				<div class="god-seo-card" style="max-width:860px;margin:0 auto;">
					<h2>جادوگر راه‌اندازی هوشمند GOD SEO &amp; GOD Rocket</h2>
					<p class="god-seo-muted">در ۳ دقیقه تمام تنظیمات سئو، ووکامرس، ترب/ایمالز، هوش مصنوعی AvalAI، فایل LLMs.txt و شتاب‌دهنده GOD Rocket سایت خود را پیکربندی کنید.</p>

					<div class="god-seo-wizard-steps">
						<div class="god-seo-wiz-step">
							<h4>گام ۱: انتقال اطلاعات از افزونه‌های قبلی (اختیاری)</h4>
							<p class="god-seo-muted">اگر قبلاً از Rank Math یا Yoast استفاده می‌کردید، با یک کلیک تمام متاها و ریدایرکت‌های خود را منتقل کنید:</p>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="import_rankmath">درون‌ریزی از Rank Math</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="import_yoast">درون‌ریزی از Yoast SEO</button>
						</div>

						<div class="god-seo-wiz-step">
							<h4>گام ۲: اتصال هوش مصنوعی AvalAI</h4>
							<p class="god-seo-muted">کلید API اول هوش مصنوعی (<code>avalai.ir</code>) را وارد کنید تا تولید محتوا، متا و دیده شدن در هوش مصنوعی فعال شود:</p>
							<div style="display:flex;gap:10px;">
								<input type="password" id="god-seo-wiz-api-key" value="<?php echo esc_attr( $ai_settings['api_key'] ); ?>" placeholder="aa-xxxxxxxxxxxxxxxx" class="god-seo-input-full" dir="ltr" />
								<button type="button" class="god-seo-btn-ai" id="god-seo-wiz-save-ai">اتصال و ذخیره کلید</button>
							</div>
						</div>

						<div class="god-seo-wiz-step">
							<h4>گام ۳: تکمیل و فعال‌سازی نقشه سایت، ووکامرس و GOD Rocket</h4>
							<p class="god-seo-muted">تمام ۲۳ ماژول کلیدی، نقشه سایت XML، فایل <code>/llms.txt</code>، موتور سرعت GOD Rocket و اصلاح واحد پول ریال/تومان آماده به کار هستند.</p>
							<button type="button" class="god-seo-btn-primary god-seo-jump-tab" data-target-nav="modules">تکمیل راه‌اندازی و ورود به داشبورد</button>
						</div>
					</div>
				</div>
			</section>

			<!-- Credit Footer -->
			<footer class="god-seo-credit-footer" style="margin-top:24px;padding:14px 20px;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;font-size:12.5px;color:#475569;">
				<div><strong>GOD SEO &amp; GOD Rocket PRO v<?php echo esc_html( GOD_SEO_VERSION ); ?></strong> — پکیج جامع سئو، هوش مصنوعی AvalAI، موتور GEO و شتاب‌دهنده سرعت</div>
				<div>طراحی، معماری و توسعه توسط <strong><a href="https://hami9.ir/" target="_blank" rel="noopener" style="color:#4f46e5;text-decoration:none;">hami</a></strong> | وب‌سایت رسمی: <a href="https://hami9.ir/" target="_blank" rel="noopener" dir="ltr" style="color:#0ea5e9;font-weight:700;text-decoration:none;">hami9.ir</a></div>
			</footer>

		</div>
		<?php
	}

	/**
	 * Map a module's settings_tab slug to the top-level SPA navigation ID.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private function map_module_to_nav( $tab ) {
		$map = array(
			'ai-visibility'    => 'ai-visibility',
			'content-ai'       => 'content-ai',
			'llms-txt'         => 'llms-txt',
			'link-genius'      => 'links-redirects',
			'redirections'     => 'links-redirects',
			'monitor-404'      => 'links-redirects',
			'schema'           => 'titles',
			'woocommerce'      => 'titles',
			'sitemap'          => 'titles',
			'local-seo'        => 'titles',
			'instant-indexing' => 'titles',
			'general'          => 'titles',
			'speed'            => 'speed',
			'seo-analysis'     => 'seo-audit',
			'analytics'        => 'seo-audit',
			'role-manager'     => 'seo-audit',
			'integrations'     => 'seo-audit',
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : 'modules';
	}
}
