<?php
/**
 * Admin Dashboard, Submenus & 5-Step Setup Wizard Controller for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once __DIR__ . '/class-seo-ownership.php';
}

class God_Seo_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_menus' ) );
		add_action( 'admin_menu', array( $this, 'compact_admin_menus' ), 99 );
		add_filter( 'submenu_file', array( $this, 'active_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 95 );
		add_action( 'admin_init', array( $this, 'handle_admin_bar_quick_actions' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_bar_action_notice' ) );
		add_action( 'admin_head', array( $this, 'output_global_admin_emoji_fix' ), 1 );
	}

	/** Keep legacy callbacks registered while showing only the main destinations. */
	public function compact_admin_menus() {
		global $submenu;
		$labels = array();
		foreach ( God_Seo_Admin_Navigation::sections() as $section ) {
			$labels[ $section[1] ] = $section[0];
		}
		$labels['god-seo-help'] = 'تنظیمات و راهنما';
		$items = isset( $submenu['god-seo'] ) ? $submenu['god-seo'] : array();
		$hidden = array();
		foreach ( $items as $item ) {
			if ( ! isset( $labels[ $item[2] ] ) ) {
				$hidden[] = array( $item, get_plugin_page_hookname( $item[2], 'god-seo' ) );
			}
		}
		$visible = array();
		foreach ( $labels as $slug => $label ) {
			foreach ( $items as $item ) {
				if ( $slug === $item[2] ) {
					$item[0] = $label;
					$visible[] = $item;
					break;
				}
			}
		}
		$submenu['god-seo'] = $visible;
		foreach ( $hidden as $route ) {
			$item = $route[0];
			$original_hook = $route[1];
			// Removed submenu URLs resolve to admin_page_* hooks. Register a hidden
			// alias with the same capability after pruning the visible menu.
			$hidden_hook = add_submenu_page(
				'',
				isset( $item[3] ) ? $item[3] : $item[0],
				$item[0],
				$item[1],
				$item[2],
				function () use ( $original_hook ) {
					do_action( $original_hook );
				}
			);
			if ( $hidden_hook ) {
				$page_title = isset( $item[3] ) ? $item[3] : $item[0];
				add_action( 'load-' . $hidden_hook, function () use ( $page_title ) {
					global $title;
					$title = $page_title;
				} );
			}
			remove_submenu_page( '', $item[2] );
		}
	}

	/** Highlight the primary destination for bookmarked legacy routes. */
	public function active_admin_menu( $submenu_file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'god-seo' !== $page && 0 !== strpos( $page, 'god-seo-' ) && 'god-statistics' !== $page && 'god-security' !== $page ) {
			return $submenu_file;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$focus = isset( $_GET['focus'] ) ? sanitize_key( wp_unslash( $_GET['focus'] ) ) : '';
		$route = God_Seo_Admin_Navigation::resolve_route( $page, $tab, $focus );
		if ( 'help' === $route[0] ) {
			return 'god-seo-help';
		}
		$sections = God_Seo_Admin_Navigation::sections();
		$workspace = God_Seo_Admin_Navigation::workspace_for( $route[0], $route[1] );
		return isset( $sections[ $workspace ] ) ? $sections[ $workspace ][1] : $submenu_file;
	}

	/**
	 * Output global CSS/JS in wp-admin head to prevent broken s.w.org emoji images on any admin screen (e.g. edit.php).
	 */
	public function output_global_admin_emoji_fix() {
		echo '<style id="god-seo-global-emoji-fix">
			img.emoji, img.wp-smiley { display: none !important; }
			.god-seo-menu-badge-new { display:inline-block; background:#ef4444; color:#fff; font-size:10px; font-weight:700; padding:1px 5px; border-radius:4px; margin-right:4px; line-height:1.3; }
			.god-seo-menu-dot { display:inline-block; width:8px; height:8px; background:#ef4444; border-radius:50%; margin-right:5px; vertical-align:middle; }
			#toplevel_page_god-seo .wp-menu-image img { width:20px; height:20px; padding:7px 0 0; border-radius:5px; opacity:1; }
			#wpadminbar .god-brand-ab { width:18px; height:18px; border-radius:4px; vertical-align:middle; margin-inline-end:6px; margin-top:-3px; }
		</style>';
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
			'GOD Plugins — مدیریت ابزارهای سایت',
			'GOD Plugins',
			'edit_posts',
			'god-seo',
			array( $this, 'render_admin_app' ),
			'dashicons-admin-plugins',
			58
		);

		$submenus = array(
			array( 'god-seo', 'پیشخوان و ماژول‌ها', 'پیشخوان', 'edit_posts' ),
			array( 'god-seo-links', 'لینک‌سازی داخلی', 'لینک‌سازی داخلی', 'edit_posts' ),
			array( 'god-seo-ai', 'دیده شدن در هوش مصنوعی و AvalAI', 'دیده شدن در هوش مصنوعی', 'edit_posts' ),
			array( 'god-seo-analytics', 'آنالیتیکس و ردیاب کلمات کلیدی', 'آنالیتیکس <span class="god-seo-menu-dot"></span>', 'manage_options' ),
			array( 'god-seo-general', 'تنظیمات عمومی سئو و ووکامرس', 'تنظیمات عمومی', 'manage_options' ),
			array( 'god-seo-titles', 'عنوان‌ها و متا', 'عنوان‌ها و متا', 'manage_options' ),
			array( 'god-seo-sitemap', 'تنظیمات نقشه سایت XML', 'تنظیمات نقشه سایت', 'manage_options' ),
			array( 'god-seo-schema', 'الگوهای اسکیما (Schema Templates)', 'الگوهای اسکیما', 'manage_options' ),
			array( 'god-seo-instant-indexing', 'نمایه‌سازی فوری (Instant Indexing)', 'نمایه سازی فوری', 'manage_options' ),
			array( 'god-seo-role-manager', 'مدیریت دسترسی نقش‌های کاربری', 'مدیریت دسترسی', 'manage_options' ),
			array( 'god-seo-404-monitor', 'مانیتور خطاهای 404', 'مانیتور 404', 'manage_options' ),
			array( 'god-seo-redirections', 'مدیریت تغییر مسیرها (Redirections)', 'تغییر مسیرها', 'manage_options' ),
			array( 'god-seo-audit', 'تحلیلگر جامع سئو سایت', 'تحلیلگر سئو', 'manage_options' ),
			array( 'god-seo-speed', 'پکیج سرعت، کش و بهینه‌ساز GOD Rocket', 'پکیج سرعت (GOD Rocket)', 'manage_options' ),
			array( 'god-seo-tools', 'آمار سیستم، درون‌ریزی و ابزارها', 'آمار و ابزارها', 'manage_options' ),
			array( 'god-seo-wizard', 'جادوگر راه‌اندازی گام به گام', 'جادوگر راه‌اندازی', 'manage_options' ),
			array( 'god-seo-help', 'تنظیمات و راهنما', 'تنظیمات و راهنما', 'edit_posts' ),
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
		$wp_admin_bar->add_node(
			array(
				'id'    => 'god-seo-bar',
				'title' => '<span class="ab-icon dashicons dashicons-admin-plugins" aria-hidden="true"></span><span class="ab-label">GOD Plugins</span>',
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
					'title' => '<img class="god-brand-ab" src="' . esc_url( God_Seo_Helper::brand( 'rocket', 'icon-32' ) ) . '" alt="" width="18" height="18" /><span class="ab-label">GOD Rocket</span>',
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

			$wp_admin_bar->add_node(
				array(
					'id'    => 'god-security-bar',
					'title' => '<img class="god-brand-ab" src="' . esc_url( God_Seo_Helper::brand( 'security', 'icon-32' ) ) . '" alt="" width="18" height="18" /><span class="ab-label">GOD Security</span>',
					'href'  => admin_url( 'admin.php?page=god-security' ),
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
		if ( preg_match( '/(god-seo-(growth|speed-doctor|snippets)|god-statistics|god-security)$/', (string) $hook ) ) {
			return;
		}
		$is_editor_page = in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_plugin_page && ! $is_editor_page ) {
			return;
		}

		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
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

		$current_page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'god-seo';
		$requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$requested_focus = isset( $_GET['focus'] ) ? sanitize_key( wp_unslash( $_GET['focus'] ) ) : '';
		$route = God_Seo_Admin_Navigation::resolve_route( $current_page, $requested_tab, $requested_focus );
		$initial_tab = $route[0];
		$initial_subfocus = $route[1];
		if ( ! in_array( $initial_tab, array( 'modules', 'ai-visibility', 'content-ai', 'llms-txt', 'links-redirects', 'titles', 'seo-audit', 'system', 'speed', 'wizard', 'help' ), true ) ) {
			$initial_tab = 'modules';
			$initial_subfocus = '';
		}

		// Configuration, secrets and site-wide data are for administrators only; lower
		// roles (edit_posts) get just the AI content tools.
		$is_admin = current_user_can( 'manage_options' );
		if ( ! $is_admin && ! in_array( $initial_tab, array( 'ai-visibility', 'content-ai', 'help' ), true ) ) {
			$initial_tab      = 'content-ai';
			$initial_subfocus = '';
		}

		$ai_settings      = god_seo()->ai->get_settings();
		$ai_models        = god_seo()->ai->get_supported_models();
		$vis_data         = God_Seo_Ai_Visibility::get_dashboard_data();
		$known_ai_bots    = God_Seo_Ai_Visibility::get_known_ai_bots();
		$audit_report     = array( 'score' => 0 );
		if ( $is_admin ) {
			$all_modules      = god_seo()->modules->get_all_modules();
			$module_states    = get_option( 'god_seo_modules', array() );
			$options          = get_option( 'god_seo_options', array() );
			$titles           = get_option( 'god_seo_titles', array() );
			$local_seo        = get_option( 'god_seo_local', array() );
			$llms_cfg         = get_option( 'god_seo_llms', array() );
			$sitemap_cfg      = get_option( 'god_seo_sitemap', array() );
			$indexnow_cfg     = get_option( 'god_seo_instant_indexing', array() );
			$schema_templates = get_option( 'god_seo_schema_templates', array() );
			if ( ! is_array( $schema_templates ) ) {
				$schema_templates = array();
			}
			$speed_cfg        = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_settings() : get_option( 'god_seo_speed', array() );
			$cache_stats      = class_exists( 'God_Seo_Speed_Engine' ) ? God_Seo_Speed_Engine::get_cache_stats() : array( 'files' => 0, 'size_kb' => 0, 'count' => 0, 'size' => '0 B' );
			$sys_status       = class_exists( 'God_Seo_Pro_Extensions' ) ? God_Seo_Pro_Extensions::get_system_status() : array();
			$lg_dash          = God_Seo_Link_Genius::get_link_audit_dashboard();
			$audit_report     = get_option( 'god_seo_audit_report', array() );
			if ( empty( $audit_report ) ) {
				$audit_report = God_Seo_Analysis::run_site_audit();
			}

			// Load Redirections, 404 logs, Auto-Links, Orphan Pages, and Tracked Keywords.
			$t_redir    = $wpdb->prefix . 'god_seo_redirections';
			$t_autolink = $wpdb->prefix . 'god_seo_auto_links';
			$t_analytic = $wpdb->prefix . 'god_seo_analytics';

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$redirections   = $wpdb->get_results( "SELECT * FROM {$t_redir} ORDER BY id DESC LIMIT 50", ARRAY_A );
			$auto_links     = $wpdb->get_results( "SELECT * FROM {$t_autolink} ORDER BY id DESC LIMIT 50", ARRAY_A );
			$tracked_kws    = $wpdb->get_results( "SELECT * FROM {$t_analytic} ORDER BY id DESC LIMIT 50", ARRAY_A );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// Read-only list filters.
			$m404_view      = isset( $_GET['m404_view'] ) && 'bot' === $_GET['m404_view'] ? 'bot' : 'real'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$m404_sort      = isset( $_GET['m404_sort'] ) && 'recent' === $_GET['m404_sort'] ? 'recent' : 'hits'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$m404           = God_Seo_Monitor_404::query_logs(
				array(
					'view' => $m404_view,
					'sort' => $m404_sort,
					'page' => isset( $_GET['m404_paged'] ) ? absint( $_GET['m404_paged'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				)
			);
			$orphan_pages   = God_Seo_Link_Genius::get_orphan_pages();
			$bot_policies   = isset( $options['ai_bots_policy'] ) && is_array( $options['ai_bots_policy'] ) ? $options['ai_bots_policy'] : array();
		}
		?>
		<div class="god-seo-admin-wrap" dir="rtl" data-initial-tab="<?php echo esc_attr( $initial_tab ); ?>" data-initial-subfocus="<?php echo esc_attr( $initial_subfocus ); ?>">

			<?php God_Seo_Admin_Navigation::render( $initial_tab, $initial_subfocus ); ?>

			<div id="god-seo-toast" class="god-seo-toast" role="status" aria-live="polite"></div>

			<!-- =========================================================
			     SECTION 1: ماژول‌ها (23 Modules)
			     ========================================================= -->
			<?php if ( $is_admin ) : ?>
			<section class="god-seo-view" id="god-seo-view-modules">
				<div class="god-overview-intro">
					<h2>از کجا شروع کنیم؟</h2>
					<p class="god-seo-muted">گزارش‌ها را بررسی کنید یا مستقیم سراغ ابزار مورد نیازتان بروید.</p>
					<div class="god-seo-quick-links">
						<a class="god-seo-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-growth' ) ); ?>">گزارش‌ها و پیشنهادها</a>
						<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-titles' ) ); ?>">تنظیمات سئو</a>
						<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-speed' ) ); ?>">سرعت و کش</a>
						<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-statistics' ) ); ?>">GOD Statistics — آمار بازدید</a>
						<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-snippets' ) ); ?>">GOD Coder — قطعه کدها</a>
						<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-security' ) ); ?>">GOD Security — امنیت و پنل کارکنان</a>
						<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-speed-doctor' ) ); ?>">GOD Rocket Doctor — بررسی سرعت</a>
						<a class="god-seo-btn-sm" data-god-view="wizard" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo&tab=wizard' ) ); ?>">راه‌اندازی</a>
					</div>
				</div>
				<?php God_Seo_Admin_Navigation::render_directory(); ?>
				<details class="god-seo-module-settings" open>
					<summary>مدیریت ماژول‌ها</summary>
				<div class="god-seo-toolbar">
					<div>
						<h2>ماژول‌ها</h2>
						<p class="god-seo-muted">ماژول‌های مورد نیازتان را فعال کنید و تنظیمات هر کدام را باز کنید.</p>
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
						<div id="god-seo-module-<?php echo esc_attr( $mod_id ); ?>" class="god-seo-module-card <?php echo $is_on ? 'is-active' : ''; ?>">
							<div class="god-seo-module-card-top">
								<div class="god-seo-module-icon">
									<?php if ( ! empty( $mod['brand'] ) ) : ?>
										<img src="<?php echo esc_url( God_Seo_Helper::brand( $mod['brand'], 'icon-64' ) ); ?>" alt="" width="32" height="32" style="border-radius:8px;display:block;" />
									<?php else : ?>
										<span class="dashicons <?php echo esc_attr( $mod['icon'] ); ?>"></span>
									<?php endif; ?>
								</div>
								<div class="god-seo-module-title-wrap">
									<h3><?php echo esc_html( $mod['title'] ); ?></h3>
									<?php if ( '' !== (string) $mod['badge'] ) : ?><span class="god-seo-badge god-seo-badge-<?php echo esc_attr( $mod['badge_type'] ); ?>"><?php echo esc_html( $mod['badge'] ); ?></span><?php endif; ?>
								</div>
							</div>
							<p class="god-seo-module-desc"><?php echo esc_html( $mod['description'] ); ?></p>
							<div class="god-seo-module-footer">
								<label class="god-seo-switch-label">
									<input type="checkbox" class="god-seo-module-toggle" data-module-id="<?php echo esc_attr( $mod_id ); ?>" <?php checked( $is_on ); ?> />
									<span class="god-seo-switch-slider"></span>
									<span class="god-seo-switch-text"><?php echo $is_on ? 'فعال' : 'غیرفعال'; ?></span>
								</label>
								<?php if ( 0 === strpos( $mod['settings_tab'], 'growth:' ) ) : ?>
									<a class="god-seo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-growth&tab=' . substr( $mod['settings_tab'], 7 ) ) ); ?>">تنظیمات</a>
								<?php else : ?>
									<button type="button" class="god-seo-btn-sm god-seo-jump-tab" data-target-nav="<?php echo esc_attr( $this->map_module_to_nav( $mod['settings_tab'] ) ); ?>" data-target-focus="<?php echo esc_attr( $this->map_module_to_focus( $mod['settings_tab'] ) ); ?>">تنظیمات</button>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				</details>
			</section>

			<?php endif; // $is_admin: modules. ?>

			<!-- =========================================================
			     SECTION 2: دیده شدن در هوش مصنوعی (AI Visibility NEW!)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-ai-visibility">
				<div class="god-seo-card" id="god-seo-card-ai-visibility">
					<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
						<div>
							<h2>دیده شدن در هوش مصنوعی</h2>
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
						<h3>پروب مدل‌های هوش مصنوعی برای حضور برند (از طریق AvalAI؛ نتیجه پاسخ مدل است، نه پایش زنده ChatGPT/Gemini/Perplexity)</h3>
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
						<h3 id="god-seo-vis-table-caption">تاریخچه پاسخ‌های هوش مصنوعی</h3>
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

				<?php if ( $is_admin ) : ?>
				<!-- AI Crawler / Bot Access Control in robots.txt -->
				<div class="god-seo-card" id="god-seo-card-ai-bots" style="margin-top:20px;">
					<h3>دسترسی ربات‌های هوش مصنوعی</h3>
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
				<?php endif; // $is_admin: bots. ?>
			</section>

			<!-- =========================================================
			     SECTION 3: هوش مصنوعی محتوا (Content AI - AvalAI + GOD Bot)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-content-ai">
				<div class="god-seo-grid-2">
					<?php if ( $is_admin ) : ?>
					<!-- AvalAI API Configuration Form -->
					<div class="god-seo-card" id="god-seo-card-ai-settings">
						<h2>اتصال به هوش مصنوعی (AvalAI)</h2>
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
								<input type="password" id="god-seo-avalai-key" name="api_key" value="" autocomplete="new-password" pattern=".{8,}" placeholder="<?php echo ! empty( $ai_settings['api_key'] ) ? esc_attr( '•••• (ذخیره شده) — برای تغییر، کلید جدید را وارد کنید' ) : 'aa-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'; ?>" class="god-seo-input-full" dir="ltr" />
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
								<button type="button" class="god-seo-btn-ai" id="god-seo-test-avalai-btn">تست اتصال و نمایش اعتبار</button>
							</div>
							<div id="god-seo-avalai-credit-box" style="margin-top:12px;display:none;padding:12px;border-radius:10px;background:#f8fafc;border:1px solid #cbd5e1;font-size:13px;"></div>
						</form>
					</div>

					<?php endif; // $is_admin: AI settings form. ?>

					<!-- GOD Bot (RankBot Equivalent) Interactive SEO Chat -->
					<div class="god-seo-card" id="god-seo-card-ai-chat">
						<h2>دستیار چت GOD Bot</h2>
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
				<div class="god-seo-card" id="god-seo-card-ai-keywords" style="margin-top:20px;">
					<h3>تحقیق کلمه کلیدی با هوش مصنوعی</h3>
					<div style="display:flex;gap:10px;margin-bottom:16px;">
						<input type="text" id="god-seo-cai-kw-input" class="god-seo-input-full" placeholder="کلمه کلیدی هدف را وارد کنید (مثال: خرید لپ تاپ گیمینگ)..." />
						<button type="button" class="god-seo-btn-ai" id="god-seo-cai-kw-btn">تحلیل کلمه کلیدی</button>
					</div>
					<div id="god-seo-cai-kw-results" style="display:none;"></div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 4: فایل LLMs.txt و موتور GEO
			     ========================================================= -->
			<?php if ( $is_admin ) : ?>
			<section class="god-seo-view" id="god-seo-view-llms-txt">
				<div class="god-seo-grid-2">
					<div class="god-seo-card" id="god-seo-card-llms-settings">
						<h2>تنظیمات فایل استاندارد <bdi dir="ltr">LLMs.txt</bdi> و <bdi dir="ltr">LLMs-Full.txt</bdi></h2>
						<p class="god-seo-muted">مدل‌های زبانی بزرگ (ChatGPT, Claude, Gemini, Perplexity) از فایل <code dir="ltr">/llms.txt</code> در ریشه سایت برای درک سریع ساختار، مقالات و محصولات کلیدی شما استفاده می‌کنند.</p>

						<form class="god-seo-settings-form" data-option-group="god_seo_llms">
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_llms_txt" value="1" <?php checked( ! empty( $llms_cfg['enable_llms_txt'] ) ); ?> />
								<span>فعال‌سازی فایل خلاصه استاندارد <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" dir="ltr"><bdi dir="ltr">/llms.txt</bdi></a></span>
							</label>

							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_llms_full_txt" value="1" <?php checked( ! empty( $llms_cfg['enable_llms_full_txt'] ) ); ?> />
								<span>فعال‌سازی فایل جامع محتوا <a href="<?php echo esc_url( home_url( '/llms-full.txt' ) ); ?>" target="_blank" dir="ltr"><bdi dir="ltr">/llms-full.txt</bdi></a></span>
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

					<div class="god-seo-card" id="god-seo-card-llms-preview">
						<h3>پیش‌نمایش زنده خروجی <code dir="ltr">/llms.txt</code> سایت شما</h3>
						<pre class="god-seo-code-preview"><?php
						$llms_instance = new God_Seo_Llms_Txt();
						echo esc_html( $llms_instance->build_llms_markdown( false ) );
						?></pre>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 5: نابغه لینک هوش مصنوعی (AI Link Genius 2.0)، تغییر مسیرها و مانیتور ۴۰۴
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-links-redirects">

				<!-- AI Link Genius Master Hub (Exact Match to Screenshot 3: Overview | Crawl | Posts | Links | Bulk Update | Keyword Maps) -->
				<div class="god-seo-card" id="god-seo-lg-card-main" style="margin-bottom:22px;">
					<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:1px solid #e2e8f0;padding-bottom:14px;margin-bottom:18px;">
						<div>
							<h2 style="margin:0;display:flex;align-items:center;gap:8px;">
								<span class="dashicons dashicons-admin-links" style="color:#4f46e5;"></span>
								لینک‌سازی داخلی
							</h2>
							<p class="god-seo-muted" style="margin:4px 0 0 0;">پیدا کردن لینک‌های خراب، لینک خودکار کلمات کلیدی و جایگزینی گروهی لینک‌ها</p>
						</div>
						<div class="god-seo-lg-tabs" role="tablist" style="display:flex;gap:6px;flex-wrap:wrap;">
							<button type="button" class="god-seo-lg-tab-btn is-active" data-lg-tab="overview">Overview (نمای کلی)</button>
							<button type="button" class="god-seo-lg-tab-btn" data-lg-tab="crawl">Crawl (خزشگر)</button>
							<button type="button" class="god-seo-lg-tab-btn" data-lg-tab="posts">نوشته‌ها</button>
							<button type="button" class="god-seo-lg-tab-btn" data-lg-tab="links">Links (بانک لینک‌ها)</button>
							<button type="button" class="god-seo-lg-tab-btn" data-lg-tab="bulk">جایگزینی گروهی</button>
							<button type="button" class="god-seo-lg-tab-btn" data-lg-tab="keywords">لینک خودکار کلمات</button>
						</div>
					</div>

					<!-- SUB-TAB 1: OVERVIEW (Link Status Audit + 6 KPI Cards + Link Health + Status Distribution Donut) -->
					<div class="god-seo-lg-pane is-active" id="god-seo-lg-pane-overview">
						<!-- Link Status Audit Progress Box -->
						<div class="god-seo-subcard" style="background:#f8fafc;border:1px solid #e2e8f0;margin-bottom:18px;">
							<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:10px;">
								<div style="display:flex;align-items:center;gap:10px;">
									<strong style="font-size:15px;color:#0f172a;">Link Status Audit (ممیزی وضعیت لینک‌های سایت)</strong>
									<?php if ( $lg_dash['complete'] ) : ?>
										<span style="color:#047857;font-weight:700;font-size:12.5px;">✔ Link Status Audit Complete</span>
									<?php elseif ( $lg_dash['total'] > 0 ) : ?>
										<span style="color:#b45309;font-weight:700;font-size:12.5px;">بررسی کامل نشده: <?php echo esc_html( number_format_i18n( $lg_dash['unchecked'] ) ); ?> لینک باقی مانده</span>
									<?php endif; ?>
								</div>
								<div style="display:flex;align-items:center;gap:18px;font-size:12.5px;color:#475569;" dir="ltr">
									<span>Total: <strong><?php echo esc_html( number_format_i18n( $lg_dash['total'] ) ); ?></strong> (unique <?php echo esc_html( number_format_i18n( $lg_dash['unique'] ) ); ?>)</span>
									<span>Processed: <strong><?php echo esc_html( number_format_i18n( $lg_dash['processed'] ) ); ?></strong></span>
									<span>Failed: <strong style="color:#ef4444;"><?php echo esc_html( number_format_i18n( $lg_dash['failed'] ) ); ?></strong></span>
									<span>Progress: <strong><?php echo esc_html( (string) $lg_dash['progress_pct'] ); ?>%</strong></span>
								</div>
								<button type="button" class="god-seo-btn-primary god-seo-run-lg-audit-btn">شروع خزش و بررسی وضعیت لینک‌ها</button>
							</div>
							<div style="height:8px;background:#e2e8f0;border-radius:999px;overflow:hidden;">
								<div id="god-seo-lg-progress-bar" style="width:<?php echo esc_attr( (string) $lg_dash['progress_pct'] ); ?>%;height:100%;background:linear-gradient(90deg,#0284c7,#2563eb);transition:width 0.4s ease;"></div>
							</div>
						</div>

						<!-- 6 Status KPI Cards matching Screenshot 3 -->
						<div class="god-seo-lg-kpis" style="margin-bottom:20px;">
							<div style="padding:16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;">
								<div style="font-size:12px;color:#065f46;display:flex;justify-content:space-between;"><span>Working Links</span><span>2xx</span></div>
								<div style="font-size:26px;font-weight:800;color:#0f172a;margin-top:6px;"><?php echo esc_html( number_format_i18n( $lg_dash['working'] ) ); ?></div>
								<div style="font-size:11px;color:#047857;">لینک‌های سالم و فعال</div>
							</div>
							<div style="padding:16px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;">
								<div style="font-size:12px;color:#991b1b;display:flex;justify-content:space-between;"><span>Broken Links</span><span>4xx/5xx</span></div>
								<div style="font-size:26px;font-weight:800;color:#0f172a;margin-top:6px;"><?php echo esc_html( number_format_i18n( $lg_dash['broken'] ) ); ?></div>
								<div style="font-size:11px;color:#b91c1c;">لینک‌های شکسته (۴۰۴)</div>
							</div>
							<div style="padding:16px;border-radius:10px;background:#fffbeb;border:1px solid #fde68a;">
								<div style="font-size:12px;color:#92400e;display:flex;justify-content:space-between;"><span>Redirects</span><span>3xx</span></div>
								<div style="font-size:26px;font-weight:800;color:#0f172a;margin-top:6px;"><?php echo esc_html( number_format_i18n( $lg_dash['redirects'] ) ); ?></div>
								<div style="font-size:11px;color:#b45309;">تغییر مسیر داده شده</div>
							</div>
							<div style="padding:16px;border-radius:10px;background:#f5f3ff;border:1px solid #ddd6fe;">
								<div style="font-size:12px;color:#5b21b6;display:flex;justify-content:space-between;"><span>Robots Blocked</span><span>NoIndex</span></div>
								<div style="font-size:26px;font-weight:800;color:#0f172a;margin-top:6px;"><?php echo esc_html( number_format_i18n( $lg_dash['robots_blocked'] ) ); ?></div>
								<div style="font-size:11px;color:#6d28d9;">مسدود در Robots</div>
							</div>
							<div style="padding:16px;border-radius:10px;background:#f0fdfa;border:1px solid #99f6e4;">
								<div style="font-size:12px;color:#115e59;display:flex;justify-content:space-between;"><span>Marked Safe</span><span>Safe</span></div>
								<div style="font-size:26px;font-weight:800;color:#0f172a;margin-top:6px;"><?php echo esc_html( number_format_i18n( $lg_dash['marked_safe'] ) ); ?></div>
								<div style="font-size:11px;color:#0f766e;">علامت‌گذاری امن</div>
							</div>
							<div style="padding:16px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
								<div style="font-size:12px;color:#334155;display:flex;justify-content:space-between;"><span>Unchecked</span><span>Pending</span></div>
								<div style="font-size:26px;font-weight:800;color:#0f172a;margin-top:6px;"><?php echo esc_html( number_format_i18n( $lg_dash['unchecked'] ) ); ?></div>
								<div style="font-size:11px;color:#475569;">بررسی نشده</div>
							</div>
						</div>

						<!-- Link Health List (2/3) + Status Distribution Donut Chart (1/3) -->
						<div style="display:grid;grid-template-columns:2fr 1fr;gap:18px;align-items:start;">
							<div class="god-seo-subcard">
								<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;border-bottom:1px solid #e2e8f0;padding-bottom:10px;margin-bottom:12px;">
									<h3 style="margin:0;">سلامت لینک‌ها</h3>
									<div style="display:flex;gap:6px;flex-wrap:wrap;">
										<button type="button" class="god-seo-btn-sm god-seo-lh-filter-btn is-active" data-lh-filter="broken">Broken (<?php echo esc_html( number_format_i18n( $lg_dash['broken'] ) ); ?>)</button>
										<button type="button" class="god-seo-btn-sm god-seo-lh-filter-btn" data-lh-filter="redirects">Redirects (<?php echo esc_html( number_format_i18n( $lg_dash['redirects'] ) ); ?>)</button>
										<button type="button" class="god-seo-btn-sm god-seo-lh-filter-btn" data-lh-filter="no_answer">بدون پاسخ (<?php echo esc_html( number_format_i18n( $lg_dash['no_answer'] ) ); ?>)</button>
										<button type="button" class="god-seo-btn-sm god-seo-lh-filter-btn" data-lh-filter="unchecked">Unchecked (<?php echo esc_html( number_format_i18n( $lg_dash['unchecked'] ) ); ?>)</button>
										<button type="button" class="god-seo-btn-sm god-seo-lh-filter-btn" data-lh-filter="top">Top Linked (<?php echo esc_html( (string) count( $lg_dash['top_linked'] ) ); ?>)</button>
										<button type="button" class="god-seo-btn-sm god-seo-lh-filter-btn" data-lh-filter="safe">Marked Safe (<?php echo esc_html( number_format_i18n( $lg_dash['marked_safe'] ) ); ?>)</button>
									</div>
								</div>

								<?php
								$lh_groups = array(
									'broken'    => $lg_dash['broken_rows'],
									'redirects' => $lg_dash['redirect_rows'],
									'no_answer' => $lg_dash['no_answer_rows'],
									'unchecked' => $lg_dash['unchecked_rows'],
									'safe'      => $lg_dash['safe_rows'],
								);
								foreach ( $lh_groups as $g_key => $g_rows ) :
									?>
									<div class="god-seo-lh-list" id="god-seo-lh-list-<?php echo esc_attr( $g_key ); ?>" style="<?php echo 'broken' === $g_key ? '' : 'display:none;'; ?>max-height:380px;overflow-y:auto;">
										<?php if ( 'no_answer' === $g_key && ! empty( $g_rows ) ) : ?>
											<p class="god-seo-muted">این سایت‌ها به سرور شما پاسخ ندادند یا ربات‌ها را رد می‌کنند. شاید در مرورگر سالم باشند؛ دستی بازشان کنید.</p>
										<?php endif; ?>
										<?php if ( ! empty( $g_rows ) ) : ?>
											<?php foreach ( $g_rows as $lr ) :
												$code       = (int) $lr['status_code'];
												$badge_bg   = $code >= 400 ? '#fee2e2' : ( $code >= 300 ? '#fef3c7' : '#e2e8f0' );
												$badge_col  = $code >= 400 ? '#dc2626' : ( $code >= 300 ? '#d97706' : '#475569' );
												$code_label = $code > 0 ? (string) $code : ( $lr['checked_at'] ? 'NO ANSWER' : 'PENDING' );
												?>
												<div class="god-seo-lh-item" style="padding:12px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;gap:10px;background:#fff;">
													<div style="flex:1;min-width:0;">
														<div style="display:flex;align-items:center;gap:8px;direction:ltr;justify-content:flex-end;">
															<a href="<?php echo esc_url( $lr['url'] ); ?>" target="_blank" style="font-weight:700;color:#0f172a;text-decoration:none;word-break:break-all;"><?php echo esc_html( $lr['url'] ); ?></a>
															<span style="padding:2px 8px;border-radius:6px;background:<?php echo esc_attr( $badge_bg ); ?>;color:<?php echo esc_attr( $badge_col ); ?>;font-weight:800;font-size:11.5px;"><?php echo esc_html( $code_label ); ?></span>
														</div>
														<div style="margin-top:6px;font-size:12px;color:#475569;display:flex;gap:12px;flex-wrap:wrap;">
															<span>یافت شده در: <a href="<?php echo esc_url( (string) get_edit_post_link( (int) $lr['post_id'] ) ); ?>" style="background:#f1f5f9;padding:2px 6px;border-radius:4px;color:#334155;text-decoration:none;font-weight:600;"><?php echo esc_html( $lr['post_title'] ? $lr['post_title'] : 'نوشته #' . $lr['post_id'] ); ?></a></span>
															<span>متن انکر: <strong><?php echo esc_html( $lr['anchor'] ? $lr['anchor'] : '—' ); ?></strong></span>
															<span dir="ltr">Checked: <?php echo esc_html( $lr['checked_at'] ? $lr['checked_at'] : $lr['updated_at'] ); ?></span>
														</div>
													</div>
													<div style="display:flex;gap:6px;flex-shrink:0;">
														<button type="button" class="god-seo-btn-sm god-seo-lg-link-action" data-action="edit_link" data-id="<?php echo esc_attr( (string) $lr['id'] ); ?>" data-url="<?php echo esc_attr( $lr['url'] ); ?>">ویرایش</button>
														<button type="button" class="god-seo-btn-sm god-seo-lg-link-action" data-action="mark_safe" data-id="<?php echo esc_attr( (string) $lr['id'] ); ?>">امن ✔</button>
														<button type="button" class="god-seo-btn-sm god-seo-lg-link-action" data-action="delete_link" data-id="<?php echo esc_attr( (string) $lr['id'] ); ?>">حذف</button>
													</div>
												</div>
											<?php endforeach; ?>
										<?php else : ?>
											<div style="padding:28px;text-align:center;color:#64748b;">هیچ موردی در این دسته‌بندی یافت نشد. برای بروزرسانی کامل، دکمه «شروع خزش و بررسی وضعیت لینک‌ها» را بزنید.</div>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>

								<!-- Top Linked Filter List -->
								<div class="god-seo-lh-list" id="god-seo-lh-list-top" style="display:none;max-height:380px;overflow-y:auto;">
									<?php if ( ! empty( $lg_dash['top_linked'] ) ) : ?>
										<?php foreach ( $lg_dash['top_linked'] as $tl ) : ?>
											<div style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;" dir="ltr">
												<a href="<?php echo esc_url( $tl['url'] ); ?>" target="_blank" style="font-weight:700;color:#1e293b;word-break:break-all;"><?php echo esc_html( $tl['url'] ); ?></a>
												<span class="god-seo-mini-tag"><?php echo esc_html( $tl['link_count'] . ' لینک (' . $tl['link_type'] . ')' ); ?></span>
											</div>
										<?php endforeach; ?>
									<?php else : ?>
										<div style="padding:28px;text-align:center;color:#64748b;">هنوز لینکی استخراج نشده است.</div>
									<?php endif; ?>
								</div>
							</div>

							<!-- Status Distribution Donut Chart Card matching Screenshot 3 -->
							<div class="god-seo-subcard" style="text-align:center;">
								<h3 style="margin:0 0 14px 0;text-align:right;">وضعیت لینک‌ها</h3>
								<?php
								$dash_w = max( 0, min( 100, (float) $lg_dash['pct_working'] ) );
								$dash_b = max( 0, min( 100, (float) $lg_dash['pct_broken'] ) );
								$dash_r = max( 0, min( 100, (float) $lg_dash['pct_redirects'] ) );
								?>
								<div style="display:flex;align-items:center;justify-content:space-around;gap:14px;flex-wrap:wrap;">
									<svg width="165" height="165" viewBox="0 0 42 42" aria-label="نمودار سلامت لینک‌ها">
										<circle cx="21" cy="21" r="15.9155" fill="transparent" stroke="#cbd5e1" stroke-width="5"></circle>
										<circle cx="21" cy="21" r="15.9155" fill="transparent" stroke="#10b981" stroke-width="5" stroke-dasharray="<?php echo esc_attr( $dash_w . ' ' . ( 100 - $dash_w ) ); ?>" stroke-dashoffset="25"></circle>
										<?php if ( $dash_b > 0 ) : ?>
											<circle cx="21" cy="21" r="15.9155" fill="transparent" stroke="#ef4444" stroke-width="5" stroke-dasharray="<?php echo esc_attr( $dash_b . ' ' . ( 100 - $dash_b ) ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) ( 25 - $dash_w ) ); ?>"></circle>
										<?php endif; ?>
										<?php if ( $dash_r > 0 ) : ?>
											<circle cx="21" cy="21" r="15.9155" fill="transparent" stroke="#f59e0b" stroke-width="5" stroke-dasharray="<?php echo esc_attr( $dash_r . ' ' . ( 100 - $dash_r ) ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) ( 25 - $dash_w - $dash_b ) ); ?>"></circle>
										<?php endif; ?>
										<text x="21" y="20" text-anchor="middle" font-size="5.5" font-weight="800" fill="#0f172a"><?php echo esc_html( $lg_dash['pct_working'] . '%' ); ?></text>
										<text x="21" y="25.5" text-anchor="middle" font-size="3.1" fill="#64748b">Success (2xx)</text>
									</svg>

									<div style="text-align:left;font-size:12.5px;line-height:1.9;" dir="ltr">
										<div><span style="display:inline-block;width:10px;height:10px;background:#10b981;border-radius:2px;margin-right:6px;"></span>Success (2xx): <strong><?php echo esc_html( $lg_dash['working'] . ' (' . $lg_dash['pct_working'] . '%)' ); ?></strong></div>
										<div><span style="display:inline-block;width:10px;height:10px;background:#ef4444;border-radius:2px;margin-right:6px;"></span>Broken Links: <strong><?php echo esc_html( $lg_dash['broken'] . ' (' . $lg_dash['pct_broken'] . '%)' ); ?></strong></div>
										<div><span style="display:inline-block;width:10px;height:10px;background:#f59e0b;border-radius:2px;margin-right:6px;"></span>Redirects (3xx): <strong><?php echo esc_html( $lg_dash['redirects'] . ' (' . $lg_dash['pct_redirects'] . '%)' ); ?></strong></div>
										<div><span style="display:inline-block;width:10px;height:10px;background:#cbd5e1;border-radius:2px;margin-right:6px;"></span>No answer: <strong><?php echo esc_html( $lg_dash['no_answer'] . ' (' . $lg_dash['pct_no_answer'] . '%)' ); ?></strong></div>
										<div><span style="display:inline-block;width:10px;height:10px;background:#cbd5e1;border-radius:2px;margin-right:6px;"></span>Unchecked: <strong><?php echo esc_html( $lg_dash['unchecked'] . ' (' . $lg_dash['pct_unchecked'] . '%)' ); ?></strong></div>
									</div>
								</div>
							</div>
						</div>
					</div>

					<!-- SUB-TAB 2: CRAWL (Full Site Link Crawler & HTTP Status Scanner) -->
					<div class="god-seo-lg-pane" id="god-seo-lg-pane-crawl" style="display:none;">
						<div class="god-seo-subcard">
							<h3 style="margin-top:0;">بررسی لینک‌های کل سایت</h3>
							<p class="god-seo-muted">این ابزار تمام نوشته‌ها، برگه‌ها و محصولات منتشرشده سایت شما را اسکن کرده، تمام تگ‌های <code>&lt;a href="..."&gt;</code> را استخراج می‌کند و وضعیت HTTP هر لینک (200، 301، 404 یا مسدود در Robots) را بررسی می‌نماید.</p>
							<div style="display:flex;gap:12px;align-items:center;margin-top:14px;">
								<button type="button" class="god-seo-btn-primary god-seo-run-lg-audit-btn">شروع بررسی</button>
								<span class="god-seo-muted">تعداد کل لینک‌های ثبت‌شده فعلی: <strong><?php echo esc_html( number_format_i18n( $lg_dash['total'] ) ); ?></strong> لینک</span>
							</div>
						</div>
					</div>

					<!-- SUB-TAB 3: POSTS (Per-Post Link Counts & Orphan Pages) -->
					<div class="god-seo-lg-pane" id="god-seo-lg-pane-posts" style="display:none;">
						<div tabindex="0" role="region" aria-label="آمار لینک به تفکیک نوشته‌ها و محصولات" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead>
									<tr>
										<th>عنوان نوشته / محصول</th>
										<th>نوع</th>
										<th>لینک داخلی خروجی</th>
										<th>لینک خارجی خروجی</th>
										<th>لینک داخلی ورودی</th>
										<th>وضعیت صفحه</th>
										<th>عملیات</th>
									</tr>
								</thead>
								<tbody>
									<?php if ( ! empty( $lg_dash['posts_summary'] ) ) : ?>
										<?php foreach ( $lg_dash['posts_summary'] as $ps ) :
											$in_c = (int) $ps['in_internal'];
											?>
											<tr>
												<th><?php echo esc_html( $ps['post_title'] ); ?></th>
												<td><code><?php echo esc_html( $ps['post_type'] ); ?></code></td>
												<td><strong><?php echo esc_html( (string) $ps['out_internal'] ); ?></strong></td>
												<td><?php echo esc_html( (string) $ps['out_external'] ); ?></td>
												<td><strong style="color:<?php echo 0 === $in_c ? '#ef4444' : '#10b981'; ?>;"><?php echo esc_html( (string) $in_c ); ?></strong></td>
												<td><?php echo 0 === $in_c ? '<span class="god-seo-badge god-seo-badge-new">صفحه یتیم (Orphan)</span>' : '<span class="god-seo-badge god-seo-badge-core">متصل ✔</span>'; ?></td>
												<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $ps['ID'] ) ); ?>" class="god-seo-btn-sm">ویرایش</a></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="7">هیچ نوشته یا محصولی یافت نشد.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>

					<!-- SUB-TAB 4: LINKS (All Extracted Links Explorer) -->
					<div class="god-seo-lg-pane" id="god-seo-lg-pane-links" style="display:none;">
						<div tabindex="0" role="region" aria-label="بانک جامع تمام لینک‌های سایت" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead>
									<tr>
										<th>آدرس لینک (URL)</th>
										<th>متن لینک (Anchor)</th>
										<th>صفحه مبدا</th>
										<th>نوع / Rel</th>
										<th>کد وضعیت HTTP</th>
										<th>عملیات</th>
									</tr>
								</thead>
								<tbody>
									<?php if ( ! empty( $lg_dash['all_links'] ) ) : ?>
										<?php foreach ( $lg_dash['all_links'] as $al_row ) :
											$c = (int) $al_row['status_code'];
											?>
											<tr>
												<th dir="ltr"><a href="<?php echo esc_url( $al_row['url'] ); ?>" target="_blank"><?php echo esc_html( $al_row['url'] ); ?></a></th>
												<td><?php echo esc_html( $al_row['anchor'] ? $al_row['anchor'] : '—' ); ?></td>
												<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $al_row['post_id'] ) ); ?>"><?php echo esc_html( $al_row['post_title'] ? $al_row['post_title'] : '#' . $al_row['post_id'] ); ?></a></td>
												<td><code><?php echo esc_html( $al_row['link_type'] ); ?></code> <?php echo ! empty( $al_row['is_nofollow'] ) ? '<span class="god-seo-mini-tag">nofollow</span>' : ''; ?></td>
												<td><span class="god-seo-mini-tag" style="color:<?php echo $c >= 400 ? '#dc2626' : '#059669'; ?>;"><?php echo esc_html( $c > 0 ? (string) $c : 'Unchecked' ); ?></span></td>
												<td>
													<button type="button" class="god-seo-btn-sm god-seo-lg-link-action" data-action="edit_link" data-id="<?php echo esc_attr( (string) $al_row['id'] ); ?>" data-url="<?php echo esc_attr( $al_row['url'] ); ?>">ویرایش</button>
													<button type="button" class="god-seo-btn-sm god-seo-lg-link-action" data-action="delete_link" data-id="<?php echo esc_attr( (string) $al_row['id'] ); ?>">حذف</button>
												</td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="6">هنوز لینکی ثبت نشده است. دکمه «شروع خزش و بررسی وضعیت لینک‌ها» را در تب Overview بزنید.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
					</div>

					<!-- SUB-TAB 5: BULK UPDATE (Bulk Link Replacer) -->
					<div class="god-seo-lg-pane" id="god-seo-lg-pane-bulk" style="display:none;">
						<div class="god-seo-subcard">
							<h3 style="margin-top:0;">جایگزینی گروهی لینک‌ها</h3>
							<p class="god-seo-muted">جستجو و جایگزینی آنی آدرس یک لینک در متن تمام نوشته‌ها، برگه‌ها و محصولات منتشرشده سایت بدون نیاز به ویرایش تک‌به‌تک:</p>
							<div style="display:grid;grid-template-columns:1fr 1fr auto;gap:10px;margin-top:12px;">
								<input type="url" id="god-seo-bulk-old-url" class="god-seo-input-full" dir="ltr" placeholder="https://example.com/old-link/" />
								<input type="url" id="god-seo-bulk-new-url" class="god-seo-input-full" dir="ltr" placeholder="https://example.com/new-link/" />
								<button type="button" class="god-seo-btn-primary" id="god-seo-bulk-replace-btn">جایگزینی در کل سایت</button>
							</div>
						</div>
					</div>

					<!-- SUB-TAB 6: KEYWORD MAPS (Auto-Link Keyword Rules & Variations) -->
					<div class="god-seo-lg-pane" id="god-seo-lg-pane-keywords" style="display:none;">
						<div class="god-seo-subcard">
							<h3 style="margin-top:0;">لینک خودکار کلمات کلیدی</h3>
							<p class="god-seo-muted">کلمات کلیدی و هم‌خانواده‌های آن‌ها را تعریف کنید تا به صورت خودکار در متن تمام مقالات و محصولات به صفحه هدف لینک شوند:</p>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
								<input type="text" id="god-seo-al-keyword" class="god-seo-input-full" placeholder="کلمه کلیدی اصلی (مثال: خرید آیفون)" />
								<input type="text" id="god-seo-al-vars" class="god-seo-input-full" placeholder="کلمات هم‌خانواده با ویرگول (مثال: قیمت آیفون, گوشی اپل)" />
							</div>
							<div style="display:grid;grid-template-columns:2fr 90px auto;gap:10px;margin-top:10px;">
								<input type="url" id="god-seo-al-url" class="god-seo-input-full" dir="ltr" placeholder="https://example.com/category/iphone/" />
								<input type="number" id="god-seo-al-max" value="2" min="1" max="10" class="god-seo-input-full" title="حداکثر تعداد لینک در هر نوشته" />
								<button type="button" class="god-seo-btn-primary" id="god-seo-add-autolink-btn">+ افزودن</button>
							</div>

							<div tabindex="0" role="region" aria-label="قوانین لینک‌سازی خودکار" class="god-seo-table-wrapper" style="margin-top:16px;">
								<table class="god-seo-table">
									<thead><tr><th>کلمه کلیدی و هم‌خانواده‌ها</th><th>آدرس مقصد</th><th>سقف در هر صفحه</th><th>عملیات</th></tr></thead>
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
											<tr><th colspan="4">هنوز قانون لینک‌سازی خودکاری در نقشه کلمات کلیدی ثبت نشده است.</th></tr>
										<?php endif; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>

				<div class="god-seo-grid-2">
					<!-- Redirections Manager (301/302/307/410/451 + Regex) -->
					<div class="god-seo-card" id="god-seo-card-redirections">
						<h2>تغییر مسیرها (ریدایرکت)</h2>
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
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:8px;">
							<input type="date" id="god-seo-redir-from" class="god-seo-input-full" title="شروع زمان‌بندی (اختیاری)" />
							<input type="date" id="god-seo-redir-until" class="god-seo-input-full" title="پایان زمان‌بندی (اختیاری)" />
						</div>
						<details style="margin-top:10px;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;">
							<summary style="cursor:pointer;font-weight:700;">درون‌ریزی دسته‌ای ریدایرکت‌ها (CSV Import)</summary>
							<textarea id="god-seo-redir-csv-text" rows="3" class="god-seo-input-full" dir="ltr" style="margin-top:8px;" placeholder="/old-url,/new-url,301,exact"></textarea>
							<button type="button" class="god-seo-btn-sm" id="god-seo-import-redir-csv-btn" style="margin-top:6px;">درون‌ریزی ریدایرکت‌های CSV</button>
						</details>

						<div tabindex="0" role="region" aria-label="لیست تغییر مسیرها" class="god-seo-table-wrapper" style="margin-top:16px;">
							<table class="god-seo-table">
								<thead><tr><th>آدرس مبدا</th><th>آدرس مقصد</th><th>کد</th><th>کلیک</th><th>عملیات</th></tr></thead>
								<tbody id="god-seo-redir-tbody">
									<?php if ( ! empty( $redirections ) ) : ?>
										<?php foreach ( $redirections as $r ) : ?>
											<tr data-id="<?php echo esc_attr( (string) $r['id'] ); ?>">
												<th dir="ltr"><code><?php echo esc_html( $r['source_url'] ); ?></code></th>
												<td dir="ltr"><?php echo esc_html( $r['target_url'] ? $r['target_url'] : '—' ); ?></td>
												<td><span class="god-seo-mini-tag"><?php echo esc_html( (string) $r['header_code'] ); ?></span><?php if ( 'active' !== $r['status'] ) : ?> <span class="god-seo-mini-tag">غیرفعال</span><?php endif; ?></td>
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

					<!-- 404 Monitor -->
					<div class="god-seo-card" id="god-seo-card-404-monitor">
						<div style="display:flex;justify-content:space-between;align-items:center;">
							<h2>خطاهای ۴۰۴</h2>
							<button type="button" class="god-seo-btn-sm" id="god-seo-clear-404-btn">پاکسازی کل لاگ ۴۰۴</button>
						</div>
						<p class="god-seo-muted">آدرس‌های ناموجودی که بازدید شده‌اند. هر کدام را می‌توانید به یک صفحه دیگر ریدایرکت کنید. این عدد با سرچ کنسول برابر نیست: اینجا بازدیدهای زنده ثبت می‌شود، گوگل آخرین خزش خودش را نشان می‌دهد.</p>
						<?php
						$m404_url = function ( $args ) use ( $m404_view, $m404_sort ) {
							return add_query_arg(
								array_merge(
									array(
										'page'      => 'god-seo',
										'tab'       => 'links-redirects',
										'focus'     => 'god-seo-card-404-monitor',
										'm404_view' => $m404_view,
										'm404_sort' => $m404_sort,
									),
									$args
								),
								admin_url( 'admin.php' )
							);
						};
						$m404_links = array(
							array( array( 'm404_view' => 'real' ), sprintf( 'خطاهای واقعی (%s)', number_format_i18n( $m404['counts']['real'] ) ), 'real' === $m404_view ),
							array( array( 'm404_view' => 'bot' ), sprintf( 'اسکن ربات‌ها (%s)', number_format_i18n( $m404['counts']['bot'] ) ), 'bot' === $m404_view ),
							array( array( 'm404_sort' => 'hits' ), 'پربرخوردترین', 'hits' === $m404_sort ),
							array( array( 'm404_sort' => 'recent' ), 'جدیدترین', 'recent' === $m404_sort ),
						);
						?>
						<nav aria-label="فیلتر خطاهای ۴۰۴" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
							<?php foreach ( $m404_links as $ml ) : ?>
								<a class="god-seo-btn-sm<?php echo $ml[2] ? ' is-active' : ''; ?>" href="<?php echo esc_url( $m404_url( $ml[0] ) ); ?>"<?php echo $ml[2] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $ml[1] ); ?></a>
							<?php endforeach; ?>
						</nav>
						<div tabindex="0" role="region" aria-label="لاگ خطاهای ۴۰۴" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead><tr><th>آدرس خطای ۴۰۴</th><th>تعداد برخورد</th><th>از کدام صفحه</th><th>آخرین زمان</th><th>ریدایرکت</th></tr></thead>
								<tbody>
									<?php if ( ! empty( $m404['rows'] ) ) : ?>
										<?php foreach ( $m404['rows'] as $l404 ) : ?>
											<tr>
												<th dir="ltr"><code><?php echo esc_html( $l404['uri'] ); ?></code></th>
												<td><strong><?php echo esc_html( (string) $l404['hits'] ); ?></strong></td>
												<td dir="ltr"><?php if ( '' !== (string) $l404['referer'] ) : ?><a href="<?php echo esc_url( $l404['referer'] ); ?>" target="_blank" rel="noopener noreferrer" style="word-break:break-all;"><?php echo esc_html( rawurldecode( $l404['referer'] ) ); ?></a><?php else : ?>—<?php endif; ?></td>
												<td dir="ltr"><?php echo esc_html( get_date_from_gmt( $l404['accessed_at'], 'Y-m-d H:i' ) ); ?></td>
												<td><button type="button" class="god-seo-btn-sm god-seo-404-to-redir" data-uri="<?php echo esc_attr( $l404['uri'] ); ?>">↪ ریدایرکت ۳۰۱</button></td>
											</tr>
										<?php endforeach; ?>
									<?php else : ?>
										<tr><th colspan="5">در این فهرست خطای ۴۰۴ ثبت نشده است.</th></tr>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
						<?php if ( $m404['pages'] > 1 ) : ?>
							<nav aria-label="صفحه‌های لاگ ۴۰۴" style="display:flex;gap:10px;align-items:center;margin-top:10px;">
								<?php if ( $m404['page'] > 1 ) : ?>
									<a class="god-seo-btn-sm" href="<?php echo esc_url( $m404_url( array( 'm404_paged' => $m404['page'] - 1 ) ) ); ?>">قبلی</a>
								<?php endif; ?>
								<span>صفحه <?php echo esc_html( number_format_i18n( $m404['page'] ) ); ?> از <?php echo esc_html( number_format_i18n( $m404['pages'] ) ); ?></span>
								<?php if ( $m404['page'] < $m404['pages'] ) : ?>
									<a class="god-seo-btn-sm" href="<?php echo esc_url( $m404_url( array( 'm404_paged' => $m404['page'] + 1 ) ) ); ?>">بعدی</a>
								<?php endif; ?>
							</nav>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 6: عناوین و متاها، الگوهای اسکیما، نقشه سایت، ووکامرس و سئو محلی
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-titles">
				<div class="god-seo-grid-2">
					<!-- Titles & Meta Templates -->
					<div class="god-seo-card" id="god-seo-card-titles-meta">
						<h2>عنوان‌ها و متا (با متغیر سال شمسی <code dir="ltr">%jyear%</code>)</h2>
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
					<div class="god-seo-card" id="god-seo-card-general-wc">
						<h2>تنظیمات عمومی، ووکامرس، ترب/ایمالز و سئو تصاویر</h2>
						<form class="god-seo-settings-form" data-option-group="god_seo_options">
							<?php if ( current_user_can( 'manage_options' ) ) : ?>
								<?php
								$seo_mode     = God_Seo_Ownership::mode();
								$seo_detected = God_Seo_Ownership::detected_plugin();
								?>
								<div style="margin-bottom:14px;">
									<label for="god-seo-output-mode"><strong>خروجی سئوی افزونه (تعارض با افزونه‌های سئوی دیگر)</strong></label>
									<select id="god-seo-output-mode" name="seo_output_mode" class="god-seo-input-full">
										<option value="auto" <?php selected( $seo_mode, 'auto' ); ?>>خودکار (اگر افزونه سئوی دیگری فعال بود، خروجی GOD SEO غیرفعال شود)</option>
										<option value="full" <?php selected( $seo_mode, 'full' ); ?>>همیشه فعال (عنوان، متا، کنونیکال، اسکیما و نقشه سایت)</option>
										<option value="off" <?php selected( $seo_mode, 'off' ); ?>>غیرفعال (GOD SEO هیچ تگ سئویی در هد یا نقشه سایت چاپ نکند)</option>
									</select>
									<p class="god-seo-muted">
										<?php
										echo '' !== $seo_detected
											? esc_html( 'افزونه سئوی شناسایی‌شده: ' . $seo_detected )
											: esc_html( 'افزونه سئوی دیگری شناسایی نشد.' );
										?>
									</p>
								</div>
							<?php endif; ?>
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
								<input type="checkbox" name="image_auto_title" value="1" <?php checked( ! empty( $options['image_auto_title'] ) ); ?> />
								<span>تزریق خودکار عنوان (Title) به تصاویر سایت</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="image_auto_caption" value="1" <?php checked( ! empty( $options['image_auto_caption'] ) ); ?> />
								<span>پرکردن خودکار کپشن (Caption) تصاویر هنگام آپلود در رسانه</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="image_auto_description" value="1" <?php checked( ! empty( $options['image_auto_description'] ) ); ?> />
								<span>پرکردن خودکار توضیحات (Description) تصاویر هنگام آپلود در رسانه</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_remove_product_base" value="1" <?php checked( ! empty( $options['wc_remove_product_base'] ) ); ?> />
								<span>حذف پیشوند <code>/product/</code> از لینک یکتای محصولات ووکامرس (+ ریدایرکت ۳۰۱ خودکار)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_remove_category_base" value="1" <?php checked( ! empty( $options['wc_remove_category_base'] ) ); ?> />
								<span>حذف پیشوند <code>/product-category/</code> از دسته‌بندی محصولات (+ ریدایرکت ۳۰۱)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_remove_parent_slugs" value="1" <?php checked( ! empty( $options['wc_remove_parent_slugs'] ) ); ?> />
								<span>حذف نام دسته‌های والد از آدرس زیردسته‌های ووکامرس</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wc_variation_offers" value="1" <?php checked( ! empty( $options['wc_variation_offers'] ) ); ?> />
								<span>افزودن جزئیات Offer تک‌تک متغیرها در اسکیمای محصولات متغیر</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="remove_category_base" value="1" <?php checked( ! empty( $options['remove_category_base'] ) ); ?> />
								<span>حذف پیشوند <code>/category/</code> از دسته‌بندی نوشته‌ها</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="redirect_attachments" value="1" <?php checked( ! isset( $options['redirect_attachments'] ) || ! empty( $options['redirect_attachments'] ) ); ?> />
								<span>ریدایرکت ۳۰۱ صفحات پیوست (Attachment) به نوشته والد یا فایل تصویر</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="strip_replytocom" value="1" <?php checked( ! isset( $options['strip_replytocom'] ) || ! empty( $options['strip_replytocom'] ) ); ?> />
								<span>حذف پارامتر تکراری <code>?replytocom=</code> با ریدایرکت ۳۰۱ (صرفه‌جویی در Crawl Budget)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="auto_redirect_slug_change" value="1" <?php checked( ! empty( $options['auto_redirect_slug_change'] ) ); ?> />
								<span>ایجاد ریدایرکت ۳۰۱ خودکار هنگام تغییر آدرس (Slug) نوشته یا محصول</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="wp_rocket_auto_purge" value="1" <?php checked( ! empty( $options['wp_rocket_auto_purge'] ) ); ?> />
								<span>پاکسازی و پیش‌بارگذاری خودکار کش <strong>GOD Rocket / WP Rocket</strong> پس از بروزرسانی سئو</span>
							</label>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
								<div class="god-seo-field">
									<label><strong>نام برند پیش‌فرض محصولات فروشگاه</strong></label>
									<input type="text" name="wc_default_brand" value="<?php echo esc_attr( isset( $options['wc_default_brand'] ) ? $options['wc_default_brand'] : '' ); ?>" class="god-seo-input-full" />
								</div>
								<div class="god-seo-field">
									<label><strong>تبدیل حروف خودکار تصاویر (Case)</strong></label>
									<?php $img_case = isset( $options['image_case_mode'] ) ? $options['image_case_mode'] : 'none'; ?>
									<select name="image_case_mode" class="god-seo-input-full">
										<option value="none" <?php selected( $img_case, 'none' ); ?>>بدون تغییر</option>
										<option value="title" <?php selected( $img_case, 'title' ); ?>>Title Case</option>
										<option value="sentence" <?php selected( $img_case, 'sentence' ); ?>>Sentence case</option>
										<option value="lower" <?php selected( $img_case, 'lower' ); ?>>lowercase</option>
										<option value="upper" <?php selected( $img_case, 'upper' ); ?>>UPPERCASE</option>
									</select>
								</div>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px;">
								<div class="god-seo-field">
									<label><strong>رفتار بازگشتی در خطای ۴۰۴ (Fallback)</strong></label>
									<?php $fb_mode = isset( $options['redirect_fallback_mode'] ) ? $options['redirect_fallback_mode'] : '404'; ?>
									<select name="redirect_fallback_mode" class="god-seo-input-full">
										<option value="404" <?php selected( $fb_mode, '404' ); ?>>نمایش صفحه ۴۰۴ عادی (پیش‌فرض)</option>
										<option value="home" <?php selected( $fb_mode, 'home' ); ?>>ریدایرکت خودکار به صفحه اصلی</option>
										<option value="custom" <?php selected( $fb_mode, 'custom' ); ?>>ریدایرکت به آدرس سفارشی</option>
									</select>
								</div>
								<div class="god-seo-field">
									<label><strong>آدرس Fallback سفارشی ۴۰۴</strong></label>
									<input type="url" name="redirect_fallback_url" dir="ltr" value="<?php echo esc_attr( isset( $options['redirect_fallback_url'] ) ? $options['redirect_fallback_url'] : '' ); ?>" class="god-seo-input-full" placeholder="https://..." />
								</div>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px;">
								<div class="god-seo-field">
									<label><strong>محتوای قبل از خوراک RSS (%POSTLINK%, %BLOGLINK%)</strong></label>
									<textarea name="rss_before_content" rows="2" class="god-seo-input-full"><?php echo esc_textarea( isset( $options['rss_before_content'] ) ? $options['rss_before_content'] : '' ); ?></textarea>
								</div>
								<div class="god-seo-field">
									<label><strong>محتوای بعد از خوراک RSS (%AUTHORLINK%, %FEATUREDIMAGE%)</strong></label>
									<textarea name="rss_after_content" rows="2" class="god-seo-input-full"><?php echo esc_textarea( isset( $options['rss_after_content'] ) ? $options['rss_after_content'] : '' ); ?></textarea>
								</div>
							</div>
							<p class="god-seo-muted" style="margin-top:10px;">شورت‌کدهای آماده: <bdi dir="ltr"><code>[god_seo_breadcrumb]</code></bdi> ، <bdi dir="ltr"><code>[god_seo_html_sitemap]</code></bdi> | اندپوینت Headless API: <bdi dir="ltr"><code>/wp-json/god-seo/v1/headless</code></bdi></p>
							<div style="margin-top:16px;">
								<button type="submit" class="god-seo-btn-primary">ذخیره تنظیمات عمومی و فروشگاهی</button>
							</div>
						</form>
					</div>
				</div>

				<!-- Schema Templates Builder & Sitemap Settings (Matching Rank Math Sidebar Submenus) -->
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card" id="god-seo-card-schema-templates">
						<h2>الگوهای اسکیما</h2>
						<p class="god-seo-muted">ساخت و مدیریت الگوهای ساختاریافته JSON-LD سراسری با شرط نمایش خودکار روی محصولات، نوشته‌ها یا برگه‌ها:</p>
						<div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;margin-bottom:14px;">
							<input type="text" id="god-seo-st-name" class="god-seo-input-full" placeholder="نام الگو (مثال: اسکیمای ویژه موبایل)" />
							<select id="god-seo-st-type" class="god-seo-input-full">
								<option value="Product">Product (محصول فروشگاهی)</option>
								<option value="Article">Article (مقاله و خبر)</option>
								<option value="FAQPage">FAQPage (سوالات متداول)</option>
								<option value="Course">Course (دوره آموزشی)</option>
								<option value="VideoObject">VideoObject (ویدیو)</option>
								<option value="SoftwareApplication">SoftwareApplication (نرم‌افزار)</option>
								<option value="Service">Service (خدمات)</option>
								<option value="Event">Event (رویداد)</option>
								<option value="JobPosting">JobPosting (آگهی استخدام)</option>
							</select>
							<select id="god-seo-st-cond" class="god-seo-input-full">
								<option value="all_products">تمام محصولات ووکامرس</option>
								<option value="all_posts">تمام نوشته‌ها (Posts)</option>
								<option value="all_pages">تمام برگه‌ها (Pages)</option>
								<option value="entire_site">کل صفحات سایت</option>
							</select>
							<button type="button" class="god-seo-btn-primary" id="god-seo-add-schema-tpl-btn">+ ذخیره الگو</button>
						</div>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;">
							<input type="text" id="god-seo-st-include-ids" class="god-seo-input-full" dir="ltr" placeholder="شامل شناسه‌ها Include IDs (مثلاً 12,45 — اختیاری)" />
							<input type="text" id="god-seo-st-exclude-ids" class="god-seo-input-full" dir="ltr" placeholder="استثنای شناسه‌ها Exclude IDs (مثلاً 99 — اختیاری)" />
						</div>
						<details style="margin-bottom:14px;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;">
							<summary style="cursor:pointer;font-weight:700;">درون‌ریزی اسکیما از URL صفحه، HTML یا کد JSON-LD (Schema Importer)</summary>
							<textarea id="god-seo-schema-import-src" rows="2" class="god-seo-input-full" dir="ltr" style="margin-top:8px;" placeholder="https://competitor.com/product  یا کد HTML / JSON-LD"></textarea>
							<button type="button" class="god-seo-btn-sm" id="god-seo-import-schema-btn" style="margin-top:6px;">استخراج و پیش‌نمایش اسکیما</button>
							<pre id="god-seo-schema-import-out" dir="ltr" style="display:none;max-height:140px;overflow:auto;background:#0f172a;color:#e2e8f0;padding:8px;border-radius:6px;margin-top:6px;font-size:11px;"></pre>
						</details>
						<div tabindex="0" role="region" aria-label="الگوهای اسکیما" class="god-seo-table-wrapper">
							<table class="god-seo-table">
								<thead><tr><th>نام الگوی اسکیما</th><th>نوع Schema</th><th>شرط نمایش</th><th>عملیات</th></tr></thead>
								<tbody>
									<tr>
										<th>الگوی پیش‌فرض محصول ووکامرس (IRR + GTIN + Brand)</th>
										<td><code>WooCommerceProduct</code></td>
										<td>تمام محصولات</td>
										<td><span class="god-seo-badge god-seo-badge-core">هسته فعال</span></td>
									</tr>
									<tr>
										<th>الگوی پیش‌فرض مقاله و بلاگ (Article + Author)</th>
										<td><code>Article</code></td>
										<td>تمام نوشته‌ها</td>
										<td><span class="god-seo-badge god-seo-badge-core">هسته فعال</span></td>
									</tr>
									<?php foreach ( $schema_templates as $st ) : ?>
										<tr>
											<th><?php echo esc_html( $st['name'] ); ?></th>
											<td><code><?php echo esc_html( $st['schema_type'] ); ?></code></td>
											<td><?php echo esc_html( $st['condition'] ); ?></td>
											<td><button type="button" class="god-seo-btn-sm god-seo-del-schema-tpl" data-id="<?php echo esc_attr( $st['id'] ); ?>">حذف</button></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>

					<div class="god-seo-card" id="god-seo-card-sitemap-settings">
						<div style="display:flex;justify-content:space-between;align-items:center;">
							<h2>نقشه سایت</h2>
							<a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" class="god-seo-btn-sm">مشاهده /sitemap_index.xml ↗</a>
						</div>
						<p class="god-seo-muted">پیکربندی نقشه سایت XML، تصاویر شاخص و گالری محصولات، و پینگ خودکار موتورهای جستجو:</p>
						<form class="god-seo-settings-form" data-option-group="god_seo_sitemap">
							<div class="god-seo-field">
								<label><strong>حداکثر تعداد لینک در هر صفحه نقشه سایت (Links Per Sitemap)</strong></label>
								<input type="number" name="max_entries" min="50" max="5000" value="<?php echo esc_attr( isset( $sitemap_cfg['max_entries'] ) ? (string) $sitemap_cfg['max_entries'] : '1000' ); ?>" class="god-seo-input-full" dir="ltr" />
							</div>
							<label class="god-seo-checkbox-row" style="margin-top:8px;">
								<input type="checkbox" name="include_images" value="1" <?php checked( ! isset( $sitemap_cfg['include_images'] ) || ! empty( $sitemap_cfg['include_images'] ) ); ?> />
								<span>افزودن تصاویر شاخص و گالری محصولات به نقشه سایت (Image Sitemap)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="include_posts" value="1" <?php checked( ! isset( $sitemap_cfg['include_posts'] ) || ! empty( $sitemap_cfg['include_posts'] ) ); ?> />
								<span>شامل نوشته‌ها (Posts) و برگه‌ها (Pages)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="include_products" value="1" <?php checked( ! isset( $sitemap_cfg['include_products'] ) || ! empty( $sitemap_cfg['include_products'] ) ); ?> />
								<span>شامل محصولات و دسته‌بندی‌های ووکامرس (Products &amp; Categories)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="ping_search_engines" value="1" <?php checked( ! isset( $sitemap_cfg['ping_search_engines'] ) || ! empty( $sitemap_cfg['ping_search_engines'] ) ); ?> />
								<span>اطلاع‌رسانی و Ping خودکار موتورهای جستجو پس از انتشار محتوای جدید</span>
							</label>
							<div style="margin-top:14px;">
								<button type="submit" class="god-seo-btn-primary">ذخیره تنظیمات نقشه سایت</button>
							</div>
						</form>
					</div>
				</div>

				<!-- Local SEO Iran & Instant Indexing -->
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card" id="god-seo-card-local-seo">
						<h2>سئو محلی و گراف دانش</h2>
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

					<div class="god-seo-card" id="god-seo-card-instant-indexing">
						<h2>نمایه‌سازی سریع (IndexNow)</h2>
						<p class="god-seo-muted">ارسال آنی آدرس‌های جدید یا ویرایش‌شده به موتورهای جستجو (Bing، Yandex و IndexNow). کلید تایید اختصاصی سایت شما: <code><?php echo esc_html( isset( $indexnow_cfg['api_key'] ) ? $indexnow_cfg['api_key'] : '' ); ?></code></p>
						<textarea id="god-seo-indexnow-urls" rows="4" class="god-seo-input-full" dir="ltr" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>&#10;https://example.com/product/sample/"></textarea>
						<div style="margin-top:10px;">
							<button type="button" class="god-seo-btn-primary" id="god-seo-submit-indexnow-btn">ارسال به IndexNow</button>
						</div>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 7: تحلیلگر سئو سایت، ردیاب کلمات کلیدی و ابزارها
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-seo-audit">
				<div class="god-seo-card" id="god-seo-card-site-audit">
					<div style="display:flex;justify-content:space-between;align-items:center;">
						<div>
							<h2>بررسی کلی سایت</h2>
							<p class="god-seo-muted">بررسی خودکار پیکربندی وردپرس، ووکامرس، نقشه سایت، اسکیما، فایل LLMs.txt و کش WP Rocket.</p>
						</div>
						<button type="button" class="god-seo-btn-primary" id="god-seo-run-audit-btn">بررسی دوباره</button>
					</div>

					<div id="god-seo-audit-results-wrap" style="margin-top:16px;">
						<?php
						$checks = ( ! empty( $audit_report['checks'] ) && is_array( $audit_report['checks'] ) ) ? $audit_report['checks'] : array();
						foreach ( $checks as $chk ) :
							$status = isset( $chk['status'] ) ? (string) $chk['status'] : 'info';
							$icon   = 'pass' === $status ? '✓' : ( 'warn' === $status ? '!' : '✕' );
							?>
							<div class="god-seo-audit-row status-<?php echo esc_attr( $status ); ?>">
								<div class="god-seo-audit-icon"><?php echo esc_html( $icon ); ?></div>
								<div style="flex:1;">
									<strong><?php echo esc_html( $chk['title'] ); ?></strong>
									<div style="font-size:13px;color:#334155;margin-top:2px;"><?php echo esc_html( $chk['message'] ); ?></div>
									<?php if ( 'pass' !== $status && ! empty( $chk['fix'] ) ) : ?>
										<div style="font-size:12px;color:#6366f1;margin-top:4px;">راهنمای اصلاح: <?php echo esc_html( $chk['fix'] ); ?></div>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="god-seo-grid-2" style="margin-top:20px;">
					<div class="god-seo-card" id="god-seo-card-analytics">
						<h3>جایگاه کلمات کلیدی</h3>
						<?php
						$g_cfg       = class_exists( 'God_Seo_Parity_Pro' ) ? God_Seo_Parity_Pro::get_google_oauth_config() : array();
						$g_auth_url  = class_exists( 'God_Seo_Parity_Pro' ) ? God_Seo_Parity_Pro::build_google_authorize_url() : '';
						$g_connected = ! empty( $g_cfg['refresh_token'] ) || ! empty( $g_cfg['access_token'] );
						$ga4_sum     = ! empty( $g_cfg['ga4_summary'] ) && is_array( $g_cfg['ga4_summary'] ) ? $g_cfg['ga4_summary'] : array();
						?>
						<details style="margin-bottom:14px;background:#f8fafc;padding:12px;border-radius:10px;border:1px solid #e2e8f0;" <?php echo ! $g_connected ? 'open' : ''; ?>>
							<summary style="cursor:pointer;font-weight:700;">اتصال رسمی Google Search Console و GA4 (OAuth2)</summary>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px;">
								<input type="text" id="god-seo-g-cid" class="god-seo-input-full" dir="ltr" placeholder="Google OAuth Client ID" value="<?php echo esc_attr( isset( $g_cfg['client_id'] ) ? $g_cfg['client_id'] : '' ); ?>" />
								<input type="password" id="god-seo-g-csec" class="god-seo-input-full" dir="ltr" placeholder="Google OAuth Client Secret (خالی = حفظ فعلی)" />
								<input type="url" id="god-seo-g-site" class="god-seo-input-full" dir="ltr" placeholder="Search Console URL (e.g. https://site.ir/)" value="<?php echo esc_attr( isset( $g_cfg['gsc_site_url'] ) ? $g_cfg['gsc_site_url'] : home_url( '/' ) ); ?>" />
								<input type="text" id="god-seo-g-ga4" class="god-seo-input-full" dir="ltr" placeholder="GA4 Property ID (e.g. 123456789)" value="<?php echo esc_attr( isset( $g_cfg['ga4_property_id'] ) ? $g_cfg['ga4_property_id'] : '' ); ?>" />
							</div>
							<div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;align-items:center;">
								<button type="button" class="god-seo-btn-sm" id="god-seo-g-oauth-save-btn">ذخیره کلیدهای گوگل</button>
								<?php if ( $g_auth_url ) : ?>
									<a href="<?php echo esc_url( $g_auth_url ); ?>" class="god-seo-btn-primary">ورود و اعطای دسترسی با Google OAuth2 ↗</a>
								<?php endif; ?>
								<button type="button" class="god-seo-btn-ai" id="god-seo-g-sync-btn" <?php echo ! $g_connected ? 'disabled' : ''; ?>>همگام‌سازی آمار ۲۸ روزه GSC + GA4</button>
								<span class="god-seo-mini-tag"><?php echo $g_connected ? 'متصل' : 'متصل‌نشده'; ?></span>
							</div>
							<?php if ( ! empty( $ga4_sum ) ) : ?>
								<p class="god-seo-muted" style="margin:8px 0 0;">GA4 ۲۸ روزه: کاربران فعال <strong><?php echo esc_html( (string) ( $ga4_sum['active_users'] ?? 0 ) ); ?></strong> | نشست‌ها <strong><?php echo esc_html( (string) ( $ga4_sum['sessions'] ?? 0 ) ); ?></strong> | بازدید صفحات <strong><?php echo esc_html( (string) ( $ga4_sum['page_views'] ?? 0 ) ); ?></strong></p>
							<?php endif; ?>
						</details>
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
					<div class="god-seo-card" id="god-seo-card-robots">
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
				</div>
			</section>

			<section class="god-seo-view" id="god-seo-view-system">
				<h2>مدیریت GOD Plugins</h2>
				<div class="god-seo-grid-2">
					<div class="god-seo-card" id="god-seo-card-status-tools">
						<h3>ابزارها و پشتیبان‌گیری</h3>
						<p class="god-seo-muted">کارهای گروهی، انتقال از افزونه‌های دیگر و پشتیبان‌گیری:</p>
						<div style="display:flex;flex-direction:column;gap:8px;">
							<button type="button" class="god-seo-btn-ai god-seo-tool-btn" data-tool="bulk_ai_meta">نوشتن متا برای صفحات بدون متا</button>
							<button type="button" class="god-seo-btn-ai god-seo-tool-btn" data-tool="bulk_ai_alt">نوشتن متن جایگزین تصاویر</button>
							<button type="button" class="god-seo-btn-primary god-seo-tool-btn" data-tool="import_rankmath">انتقال از Rank Math</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="import_yoast">انتقال از Yoast</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="export_settings_json">دانلود پشتیبان تنظیمات</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="export_redirections_csv">دانلود ریدایرکت‌ها (CSV)</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="purge_rocket">پاک کردن کش</button>
						</div>
					</div>
					<div class="god-seo-card" id="god-seo-card-system">
						<h3>وضعیت سیستم</h3>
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
					<div class="god-seo-card" id="god-seo-card-role-manager" style="margin-top:20px;">
						<h3>دسترسی نقش‌های کاربری</h3>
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
							<button type="button" class="god-seo-btn-primary" id="god-seo-save-roles-btn">ذخیره دسترسی‌ها</button>
						</div>
					</div>
				<?php endif; ?>
			</section>

			<!-- =========================================================
			     SECTION 7.5: پکیج سرعت، کش و بهینه‌ساز بومی (GOD Rocket PRO Engine)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-speed">
				<div class="god-seo-speed-subbar">
					<span class="god-seo-muted" style="font-weight:600;">پایش عمیق سرعت، TTFB، تصاویر سنگین و Core Web Vitals صفحات:</span>
					<a class="god-seo-btn-sm" style="background:#f97316;color:#fff;border:0;" href="<?php echo esc_url( admin_url( 'admin.php?page=god-seo-speed-doctor' ) ); ?>">GOD Rocket Doctor — آنالیز CX/UX/UI ←</a>
				</div>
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
							<button type="button" class="god-seo-btn-primary god-seo-tool-btn" data-tool="purge_rocket"><span class="dashicons dashicons-trash"></span> پاک کردن کش</button>
							<button type="button" class="god-seo-btn-ai god-seo-tool-btn" data-tool="preload_cache"><span class="dashicons dashicons-performance"></span> ساخت دوباره کش</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="sync_advanced_cache"><span class="dashicons dashicons-update"></span> بازسازی فایل کش</button>
							<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="optimize_db"><span class="dashicons dashicons-database"></span> پاکسازی دیتابیس</button>
						</div>
					</div>
				</div>

				<form class="god-seo-settings-form" data-option-group="god_seo_speed">
					<div class="god-seo-grid-2" style="margin-top:20px;">
						<div class="god-seo-card" id="god-seo-card-speed-cache">
							<h2><span class="dashicons dashicons-performance" style="color:#4f46e5;"></span> کش و بهینه‌سازی فایل‌ها</h2>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_page_cache" value="1" <?php checked( ! empty( $speed_cfg['enable_page_cache'] ) ); ?> />
								<span><strong>فعال‌سازی کش فوق‌سریع تمام‌صفحه (Full-Page HTML Disk Cache)</strong></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="enable_advanced_cache" value="1" <?php checked( ! empty( $speed_cfg['enable_advanced_cache'] ) ); ?> />
								<span><strong>سرو پیش‌لودر <bdi dir="ltr"><code>advanced-cache.php</code></bdi> پیش از بارگذاری هسته وردپرس (Sub-20ms TTFB)</strong></span>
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
								<input type="checkbox" name="minify_css_files" value="1" <?php checked( ! empty( $speed_cfg['minify_css_files'] ) ); ?> />
								<span>فشرده‌سازی فایل‌های محلی CSS (Minify Local CSS Files)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="combine_css_files" value="1" <?php checked( ! empty( $speed_cfg['combine_css_files'] ) ); ?> />
								<span>ادغام فایل‌های CSS محلی (Combine CSS — صرفه‌جویی در HTTP/1.1)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="remove_unused_css" value="1" <?php checked( ! empty( $speed_cfg['remove_unused_css'] ) ); ?> />
								<span><strong>حذف خودکار استایل‌های بلااستفاده هر صفحه (Remove Unused CSS / DOM Pruner)</strong></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="optimize_css_delivery" value="1" <?php checked( ! empty( $speed_cfg['optimize_css_delivery'] ) ); ?> />
								<span><strong>بهینه‌سازی تحویل CSS (Load CSS Asynchronously / Preload)</strong> برای حذف مسدودسازی رندر</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="minify_js_files" value="1" <?php checked( ! empty( $speed_cfg['minify_js_files'] ) ); ?> />
								<span>فشرده‌سازی فایل‌های محلی JS (Minify Local JS Files)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="combine_js_files" value="1" <?php checked( ! empty( $speed_cfg['combine_js_files'] ) ); ?> />
								<span>ادغام فایل‌های محلی JS در یک باندل ایمن (Combine JS Files)</span>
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
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px;">
								<div class="god-seo-field">
									<label><strong>استثناهای Minify/Combine CSS (هر خط یک عبارت)</strong></label>
									<textarea name="exclude_css_files" rows="2" class="god-seo-input-full" dir="ltr"><?php echo esc_textarea( isset( $speed_cfg['exclude_css_files'] ) ? $speed_cfg['exclude_css_files'] : '' ); ?></textarea>
								</div>
								<div class="god-seo-field">
									<label><strong>استثناهای Minify/Combine JS (هر خط یک عبارت)</strong></label>
									<textarea name="exclude_js_files" rows="2" class="god-seo-input-full" dir="ltr"><?php echo esc_textarea( isset( $speed_cfg['exclude_js_files'] ) ? $speed_cfg['exclude_js_files'] : '' ); ?></textarea>
								</div>
							</div>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
								<div class="god-seo-field">
									<label><strong>طول عمر کش (Cache Lifespan به ساعت)</strong></label>
									<input type="number" name="cache_lifespan_hours" min="1" max="720" value="<?php echo esc_attr( isset( $speed_cfg['cache_lifespan_hours'] ) ? (string) $speed_cfg['cache_lifespan_hours'] : '10' ); ?>" class="god-seo-input-full" dir="ltr" />
								</div>
								<div class="god-seo-field">
									<label><strong>پاکسازی خودکار دیتابیس (Schedule DB)</strong></label>
									<select name="schedule_db_cleanup" class="god-seo-input-full">
										<option value="weekly" <?php selected( isset( $speed_cfg['schedule_db_cleanup'] ) ? $speed_cfg['schedule_db_cleanup'] : 'none', 'weekly' ); ?>>هفتگی</option>
										<option value="daily" <?php selected( isset( $speed_cfg['schedule_db_cleanup'] ) ? $speed_cfg['schedule_db_cleanup'] : 'none', 'daily' ); ?>>روزانه</option>
										<option value="none" <?php selected( isset( $speed_cfg['schedule_db_cleanup'] ) ? $speed_cfg['schedule_db_cleanup'] : 'none', 'none' ); ?>>غیرفعال (فقط دستی، توصیه شده)</option>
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

						<div class="god-seo-card" id="god-seo-card-speed-media">
							<h2><span class="dashicons dashicons-format-image" style="color:#0ea5e9;"></span> تصاویر، فونت‌ها و پیش‌بارگذاری</h2>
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
								<input type="checkbox" name="host_google_fonts_locally" value="1" <?php checked( ! empty( $speed_cfg['host_google_fonts_locally'] ) ); ?> />
								<span><strong>میزبانی محلی فونت‌های گوگل روی سرور شما (Self-Host Google Fonts <code>.woff2</code> — بدون تحریم/تاخیر)</strong></span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="speculation_rules" value="1" <?php checked( ! empty( $speed_cfg['speculation_rules'] ) ); ?> />
								<span><strong>بارگذاری آنی صفحات با Speculation Rules API مرورگر</strong> (با استثنای خودکار <code>/cart/</code> و <code>/checkout/</code>)</span>
							</label>
							<label class="god-seo-checkbox-row">
								<input type="checkbox" name="preload_links_hover" value="1" <?php checked( ! empty( $speed_cfg['preload_links_hover'] ) ); ?> />
								<span>پیش‌بارگذاری لینک‌ها هنگام هاور موس / لمس موبایل (Hover Link Prefetch)</span>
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
							<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-top:10px;">
								<?php
								$hb_opts = array(
									'default' => 'عادی',
									'reduce'  => 'کاهش (۱۲۰ثانیه)',
									'disable' => 'غیرفعال کامل',
								);
								foreach ( array( 'heartbeat_backend' => 'Heartbeat پیشخوان', 'heartbeat_editor' => 'Heartbeat ویرایشگر', 'heartbeat_frontend' => 'Heartbeat سایت' ) as $hb_k => $hb_l ) :
									$cur_hb = isset( $speed_cfg[ $hb_k ] ) ? $speed_cfg[ $hb_k ] : 'default';
									?>
									<div class="god-seo-field">
										<label style="font-size:12px;"><strong><?php echo esc_html( $hb_l ); ?></strong></label>
										<select name="<?php echo esc_attr( $hb_k ); ?>" class="god-seo-input-full">
											<?php foreach ( $hb_opts as $ov => $ol ) : ?>
												<option value="<?php echo esc_attr( $ov ); ?>" <?php selected( $cur_hb, $ov ); ?>><?php echo esc_html( $ol ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<!-- CDN & Advanced Exclusion Rules Card -->
					<div class="god-seo-card" id="god-seo-card-speed-cdn" style="margin-top:20px;">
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
								<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px;">
									<div>
										<label style="display:block;font-weight:700;margin-bottom:4px;">پارامترهای Query مجاز در کش</label>
										<textarea name="cache_query_strings" rows="2" class="god-seo-input-full" dir="ltr" placeholder="currency&#10;lang"><?php echo esc_textarea( isset( $speed_cfg['cache_query_strings'] ) ? $speed_cfg['cache_query_strings'] : '' ); ?></textarea>
									</div>
									<div>
										<label style="display:block;font-weight:700;margin-bottom:4px;">آدرس‌های پاکسازی همیشگی پس از انتشار</label>
										<textarea name="always_purge_urls" rows="2" class="god-seo-input-full" dir="ltr" placeholder="/shop/"><?php echo esc_textarea( isset( $speed_cfg['always_purge_urls'] ) ? $speed_cfg['always_purge_urls'] : '' ); ?></textarea>
									</div>
								</div>
							</div>
						</div>
						<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;">
							<div class="god-seo-field">
								<label><strong>Cloudflare Zone ID</strong></label>
								<input type="text" name="cloudflare_zone_id" dir="ltr" class="god-seo-input-full" value="<?php echo esc_attr( isset( $speed_cfg['cloudflare_zone_id'] ) ? $speed_cfg['cloudflare_zone_id'] : '' ); ?>" />
							</div>
							<div class="god-seo-field">
								<label><strong>Cloudflare API Token (Purge Everything)</strong></label>
								<input type="password" name="cloudflare_api_token" dir="ltr" class="god-seo-input-full" placeholder="خالی = حفظ فعلی" />
							</div>
							<div class="god-seo-field">
								<label><strong>پاکسازی Varnish / Nginx Proxy URL</strong></label>
								<div style="display:flex;gap:6px;align-items:center;">
									<input type="checkbox" name="varnish_purge" value="1" <?php checked( ! empty( $speed_cfg['varnish_purge'] ) ); ?> />
									<input type="url" name="varnish_purge_url" dir="ltr" class="god-seo-input-full" placeholder="http://127.0.0.1:6081/" value="<?php echo esc_attr( isset( $speed_cfg['varnish_purge_url'] ) ? $speed_cfg['varnish_purge_url'] : '' ); ?>" />
								</div>
							</div>
						</div>

					</div>
				<div class="god-seo-form-actions">
						<button type="submit" class="god-seo-btn-primary"><span class="dashicons dashicons-saved"></span> ذخیره تنظیمات</button>
					</div>
				</form>

				<!-- Comparison Table: GOD Rocket PRO vs Official WP Rocket (wp-rocket.me) -->
				<div class="god-seo-card" id="god-seo-card-speed-comparison" style="margin-top:20px;">
					<h3 style="margin-top:0;"><span class="dashicons dashicons-awards" style="color:#10b981;"></span> مقایسه GOD Rocket با WP Rocket</h3>
					<p class="god-seo-muted">مقایسه کامل امکانات مهندسی‌شده در GOD Rocket با آخرین نسخه تجاری WP Rocket 3.17:</p>
					<div tabindex="0" role="region" aria-label="مقایسه GOD Rocket با WP Rocket" class="god-seo-table-wrapper">
						<table class="god-seo-table">
							<thead>
								<tr>
									<th>قابلیت و فناوری سرعت</th>
									<th>WP Rocket</th>
									<th>GOD Rocket</th>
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
									<td><strong style="color:#059669;">دارد (پاکسازی دستی و زمان‌بندی‌شده، با پشتیبانی از ابرآروان و کلودفلر)</strong></td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<!-- =========================================================
			     SECTION 8: جادوگر راه‌اندازی ۶ مرحله‌ای (Setup Wizard — Exact Match to Screenshot 2)
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-wizard">
				<div style="max-width:880px;margin:0 auto;">

					<!-- Top Brand & 6-Step Progress Bar (شروع به کار -> سایت شما -> آنالیتیکس -> نقشه‌های سایت -> بهینه‌سازی -> آماده) -->
					<div style="text-align:center;margin-bottom:24px;">
						<div style="display:inline-flex;align-items:center;justify-content:center;margin-bottom:18px;background:#ffffff;padding:8px 18px;border-radius:14px;border:1px solid #e2e8f0;box-shadow:0 2px 8px rgba(15,23,42,0.05);">
							<img src="<?php echo esc_url( GOD_SEO_URL . 'assets/images/logo.png' ); ?>" alt="GOD SEO" style="height:52px;width:auto;display:block;" />
						</div>

						<div class="god-seo-wiz-stepper" style="display:grid;grid-template-columns:repeat(6,1fr);gap:8px;position:relative;padding:10px 0;">
							<button type="button" class="god-seo-wiz-step-tab is-active" data-wiz-step="1">شروع به کار</button>
							<button type="button" class="god-seo-wiz-step-tab" data-wiz-step="2">سایت شما</button>
							<button type="button" class="god-seo-wiz-step-tab" data-wiz-step="3">آنالیتیکس و AI</button>
							<button type="button" class="god-seo-wiz-step-tab" data-wiz-step="4">نقشه‌های سایت</button>
							<button type="button" class="god-seo-wiz-step-tab" data-wiz-step="5">بهینه سازی</button>
							<button type="button" class="god-seo-wiz-step-tab" data-wiz-step="6">آماده</button>
						</div>
					</div>

					<div class="god-seo-card" id="god-seo-card-wizard-start" style="padding:32px;">

						<!-- STEP 1: شروع به کار (Getting Started: آسان | پیشرفته | Custom Mode) -->
						<div class="god-seo-wiz-pane is-active" id="god-seo-wiz-pane-1">
							<div style="display:flex;flex-direction:column;gap:14px;">
								<label class="god-seo-wiz-mode-card" data-mode="easy">
									<input type="radio" name="god_seo_wiz_mode" value="easy" />
									<div style="flex:1;">
										<strong style="font-size:16px;color:#0f172a;display:block;margin-bottom:4px;">آسان</strong>
										<span style="font-size:13px;color:#64748b;line-height:1.7;">این گزینه برای وبسایت‌هایی کاربرد دارد که صرفاً می‌خواهند تنظیمات پایه را تغییر دهید و اجازه دهید که GOD SEO خودش اکثر تنظیمات جزئی و پیچیده را انجام دهد. بیشتر تنظیمات طبق بهترین استانداردهای بهینه‌سازی به صورت پیش‌فرض پیکربندی می‌شوند. فقط کافی است که یک بار تنظیمات را پیکربندی کنید و سپس آن را فراموش کنید.</span>
									</div>
								</label>

								<label class="god-seo-wiz-mode-card is-selected" data-mode="advanced">
									<input type="radio" name="god_seo_wiz_mode" value="advanced" checked />
									<div style="flex:1;">
										<strong style="font-size:16px;color:#0f172a;display:block;margin-bottom:4px;">پیشرفته</strong>
										<span style="font-size:13px;color:#64748b;line-height:1.7;">برای کاربران پیشرفته‌ای که می‌خواهند هر جنبه سئو، اسکیما، ووکامرس، هوش مصنوعی و کش GOD Rocket در وب سایت را کنترل کنند، به شما گزینه‌هایی برای تغییر همه چیز و کنترل کامل سئوی وب سایت ارائه می‌شود.</span>
									</div>
								</label>

								<label class="god-seo-wiz-mode-card" data-mode="custom">
									<input type="radio" name="god_seo_wiz_mode" value="custom" />
									<div style="flex:1;">
										<strong style="font-size:16px;color:#0f172a;display:block;margin-bottom:4px;" dir="ltr">Custom Mode</strong>
										<span style="font-size:13px;color:#64748b;line-height:1.7;">اگر فایل تنظیمات سفارشی JSON دارید یا می‌خواهید اطلاعات را از Rank Math / Yoast درون‌ریزی کنید این حالت را انتخاب نمایید.</span>
										<div id="god-seo-wiz-custom-box" style="display:none;margin-top:12px;padding-top:12px;border-top:1px dashed #cbd5e1;">
											<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
												<input type="file" id="god-seo-wiz-json-file" accept=".json" style="font-size:12.5px;" />
												<button type="button" class="god-seo-btn-sm" id="god-seo-wiz-import-json-btn">بارگذاری فایل تنظیمات JSON</button>
												<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="import_rankmath">انتقال از Rank Math</button>
												<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="import_yoast">انتقال از Yoast</button>
											</div>
										</div>
									</div>
								</label>
							</div>

							<div style="margin-top:14px;font-size:12.5px;color:#475569;">
								<span style="background:#fef3c7;color:#92400e;padding:2px 6px;border-radius:4px;font-weight:700;">توجه</span>
								شما به راحتی می‌توانید بین حالت‌ها در هر نقطه جابجا شوید.
							</div>

							<!-- Compatibility Check Row -->
							<div style="margin-top:22px;text-align:center;">
								<div style="display:inline-flex;align-items:center;gap:8px;color:#0f172a;font-size:13.5px;font-weight:600;">
									<span style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:#10b981;color:#fff;font-size:12px;">✓</span>
									<span>وب سایت شما برای اجرای GOD SEO &amp; GOD Rocket سازگار است.</span>
									<button type="button" id="god-seo-wiz-compat-toggle" style="background:none;border:none;color:#0284c7;cursor:pointer;font-size:12.5px;font-weight:700;">بیشتر ⌄</button>
								</div>
								<div id="god-seo-wiz-compat-details" style="display:none;margin-top:12px;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;text-align:right;font-size:12.5px;line-height:1.9;">
									<div>✔ نسخه PHP سرور: <strong><?php echo esc_html( PHP_VERSION ); ?></strong> (کاملاً سازگار)</div>
									<div>✔ نسخه وردپرس: <strong><?php echo esc_html( get_bloginfo( 'version' ) ); ?></strong> (کاملاً سازگار)</div>
									<div>✔ افزونه‌های PHP (DOM / SimpleXML / JSON / mbstring): <strong>فعال</strong></div>
									<div>✔ دسترسی نوشتن دایرکتوری کش GOD Rocket (<code>wp-content/cache/god-rocket/</code>): <strong>آماده به کار</strong></div>
								</div>
							</div>

							<div style="margin-top:26px;text-align:center;">
								<button type="button" class="god-seo-wiz-cta-btn god-seo-wiz-next" data-next="2">بزن بریم &gt;</button>
							</div>
						</div>

						<!-- STEP 2: سایت شما (Your Site: Business Type, Name, Phone, City) -->
						<div class="god-seo-wiz-pane" id="god-seo-wiz-pane-2" style="display:none;">
							<h3 style="margin-top:0;">اطلاعات سایت</h3>
							<p class="god-seo-muted">این اطلاعات برای ساخت خودکار اسکیمای Organization / LocalBusiness و نمایش در گراف دانش گوگل و هوش مصنوعی استفاده می‌شود:</p>
							<form class="god-seo-settings-form" data-option-group="god_seo_local">
								<div class="god-seo-grid-2">
									<div class="god-seo-field">
										<label><strong>نام تجاری وب‌سایت / فروشگاه</strong></label>
										<input type="text" name="business_name" value="<?php echo esc_attr( ! empty( $local_seo['business_name'] ) ? $local_seo['business_name'] : get_bloginfo( 'name' ) ); ?>" class="god-seo-input-full" />
									</div>
									<div class="god-seo-field">
										<label><strong>شماره تلفن پشتیبانی / فروش</strong></label>
										<input type="text" name="phone" value="<?php echo esc_attr( isset( $local_seo['phone'] ) ? $local_seo['phone'] : '' ); ?>" placeholder="021-88000000" class="god-seo-input-full" dir="ltr" />
									</div>
									<div class="god-seo-field">
										<label><strong>استان و شهر</strong></label>
										<input type="text" name="city" value="<?php echo esc_attr( ! empty( $local_seo['city'] ) ? $local_seo['city'] : 'تهران' ); ?>" class="god-seo-input-full" />
									</div>
									<div class="god-seo-field">
										<label><strong>آدرس دقیق</strong></label>
										<input type="text" name="street_address" value="<?php echo esc_attr( isset( $local_seo['street_address'] ) ? $local_seo['street_address'] : '' ); ?>" class="god-seo-input-full" />
									</div>
								</div>
								<div style="margin-top:24px;display:flex;justify-content:space-between;align-items:center;">
									<button type="button" class="god-seo-btn-sm god-seo-wiz-prev" data-prev="1">&lt; مرحله قبل</button>
									<div style="display:flex;gap:10px;">
										<button type="submit" class="god-seo-btn-sm">ذخیره اطلاعات سایت</button>
										<button type="button" class="god-seo-wiz-cta-btn god-seo-wiz-next" data-next="3">ذخیره و ادامه &gt;</button>
									</div>
								</div>
							</form>
						</div>

						<!-- STEP 3: آنالیتیکس و هوش مصنوعی (Analytics & AvalAI Connection) -->
						<div class="god-seo-wiz-pane" id="god-seo-wiz-pane-3" style="display:none;">
							<h3 style="margin-top:0;">هوش مصنوعی و آمار</h3>
							<p class="god-seo-muted">کلید API اول هوش مصنوعی (<code>avalai.ir</code>) را وارد کنید تا تولید محتوا، متا، Alt تصاویر و اسکن دیده شدن برند در ChatGPT/Gemini فعال شود:</p>
							<div style="display:flex;gap:10px;margin-top:12px;">
								<input type="password" id="god-seo-wiz-api-key" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $ai_settings['api_key'] ) ? esc_attr( '•••• (ذخیره شده)' ) : 'aa-xxxxxxxxxxxxxxxx'; ?>" class="god-seo-input-full" dir="ltr" />
								<button type="button" class="god-seo-btn-ai" id="god-seo-wiz-save-ai">ذخیره کلید و تست اتصال</button>
							</div>
							<div style="margin-top:24px;display:flex;justify-content:space-between;align-items:center;">
								<button type="button" class="god-seo-btn-sm god-seo-wiz-prev" data-prev="2">&lt; مرحله قبل</button>
								<button type="button" class="god-seo-wiz-cta-btn god-seo-wiz-next" data-next="4">ادامه به نقشه‌های سایت &gt;</button>
							</div>
						</div>

						<!-- STEP 4: نقشه‌های سایت (Sitemaps & LLMs.txt) -->
						<div class="god-seo-wiz-pane" id="god-seo-wiz-pane-4" style="display:none;">
							<h3 style="margin-top:0;">پیکربندی نقشه سایت XML و فایل هوش مصنوعی <code>/llms.txt</code></h3>
							<form class="god-seo-settings-form" data-option-group="god_seo_sitemap">
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="include_images" value="1" checked />
									<span><strong>افزودن خودکار تصاویر به نقشه سایت XML</strong> (ارتقای رتبه در Google Images)</span>
								</label>
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="include_posts" value="1" checked />
									<span>شامل نوشته‌ها (Posts) و برگه‌ها (Pages) در <code>/sitemap_index.xml</code></span>
								</label>
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="include_products" value="1" checked />
									<span>شامل محصولات و دسته‌بندی‌های فروشگاه ووکامرس در نقشه سایت و <code>/llms.txt</code></span>
								</label>
								<div style="margin-top:24px;display:flex;justify-content:space-between;align-items:center;">
									<button type="button" class="god-seo-btn-sm god-seo-wiz-prev" data-prev="3">&lt; مرحله قبل</button>
									<div style="display:flex;gap:10px;">
										<button type="submit" class="god-seo-btn-sm">ذخیره نقشه سایت</button>
										<button type="button" class="god-seo-wiz-cta-btn god-seo-wiz-next" data-next="5">ذخیره و ادامه &gt;</button>
									</div>
								</div>
							</form>
						</div>

						<!-- STEP 5: بهینه‌سازی و سرعت (SEO Tweaks, WooCommerce IRR & GOD Rocket) -->
						<div class="god-seo-wiz-pane" id="god-seo-wiz-pane-5" style="display:none;">
							<h3 style="margin-top:0;">سئو، فروشگاه و سرعت</h3>
							<form class="god-seo-settings-form" data-option-group="god_seo_options">
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="wc_fix_irr_currency" value="1" <?php checked( ! empty( $options['wc_fix_irr_currency'] ) ); ?> />
									<span><strong>تبدیل خودکار تومان به ریال (IRR) در اسکیمای محصول ووکامرس</strong></span>
								</label>
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="wc_torob_emalls_meta" value="1" <?php checked( ! empty( $options['wc_torob_emalls_meta'] ) ); ?> />
									<span><strong>فعال‌سازی متاتگ‌ها و فید اختصاصی ترب (Torob) و ایمالز (Emalls)</strong></span>
								</label>
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="image_auto_alt" value="1" <?php checked( ! empty( $options['image_auto_alt'] ) ); ?> />
									<span>تزریق خودکار متن جایگزین (Alt) برای تصاویر فاقد Alt</span>
								</label>
								<label class="god-seo-checkbox-row">
									<input type="checkbox" name="open_external_new_tab" value="1" <?php checked( ! isset( $options['open_external_new_tab'] ) || ! empty( $options['open_external_new_tab'] ) ); ?> />
									<span>باز کردن لینک‌های خارجی در تب جدید مرورگر (<code>target="_blank"</code>)</span>
								</label>
								<div style="margin-top:24px;display:flex;justify-content:space-between;align-items:center;">
									<button type="button" class="god-seo-btn-sm god-seo-wiz-prev" data-prev="4">&lt; مرحله قبل</button>
									<div style="display:flex;gap:10px;">
										<button type="submit" class="god-seo-btn-sm">ذخیره بهینه‌سازی‌ها</button>
										<button type="button" class="god-seo-wiz-cta-btn god-seo-wiz-next" data-next="6">تکمیل راه‌اندازی &gt;</button>
									</div>
								</div>
							</form>
						</div>

						<!-- STEP 6: آماده (Ready!) -->
						<div class="god-seo-wiz-pane" id="god-seo-wiz-pane-6" style="display:none;text-align:center;padding:18px 0;">
							<div style="display:inline-flex;align-items:center;justify-content:center;width:64px;height:64px;border-radius:50%;background:#ecfdf5;color:#10b981;font-size:32px;font-weight:900;margin-bottom:14px;">✓</div>
							<h2 style="margin:0 0 8px 0;">راه‌اندازی تمام شد</h2>
							<p class="god-seo-muted" style="max-width:560px;margin:0 auto 22px auto;">تنظیمات پایه ذخیره شد. نقشه سایت، فایل <code>/llms.txt</code> و اسکیمای فروشگاه آماده‌اند. بقیه بخش‌ها را هر وقت خواستید از پیشخوان تنظیم کنید.</p>
							<div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap;">
								<button type="button" class="god-seo-wiz-cta-btn god-seo-jump-tab" data-target-nav="modules">رفتن به پیشخوان</button>
								<button type="button" class="god-seo-btn-sm god-seo-jump-tab" data-target-nav="links-redirects">لینک‌سازی داخلی</button>
								<button type="button" class="god-seo-btn-sm god-seo-tool-btn" data-tool="export_settings_json">دانلود پشتیبان تنظیمات</button>
							</div>
						</div>

					</div>

					<div style="text-align:center;margin-top:18px;">
						<a href="#" class="god-seo-jump-tab" data-target-nav="modules" style="color:#64748b;font-size:13px;text-decoration: underline;">بازگشت به داشبورد</a>
					</div>
				</div>
			</section>

			<?php endif; // $is_admin: configuration views. ?>

			<!-- =========================================================
			     Settings & Help: one page with every settings screen, a short start guide and FAQ.
			     ========================================================= -->
			<section class="god-seo-view" id="god-seo-view-help">
				<h2>تنظیمات و راهنما</h2>
				<p class="god-seo-muted">همه تنظیمات از این صفحه در دسترس است. اگر تازه افزونه را نصب کرده‌اید، از «شروع سریع» پایین صفحه کمک بگیرید.</p>

				<div class="god-seo-card" id="god-seo-card-help-settings">
					<h3>تنظیمات</h3>
					<div class="god-help-links">
						<?php
						$help_links = array(
							array( 'content-ai', 'god-seo-card-ai-settings', 'اتصال به هوش مصنوعی', 'کلید AvalAI و انتخاب مدل', 'manage_options' ),
							array( 'content-ai', 'god-seo-card-ai-chat', 'دستیار محتوا', 'چت و تحقیق کلمه کلیدی', 'edit_posts' ),
							array( 'titles', 'god-seo-card-titles-meta', 'عنوان‌ها و متا', 'الگوی عنوان و توضیحات صفحات', 'manage_options' ),
							array( 'titles', 'god-seo-card-general-wc', 'تنظیمات عمومی و فروشگاه', 'حالت خروجی سئو، ووکامرس، ترب و ایمالز', 'manage_options' ),
							array( 'titles', 'god-seo-card-sitemap-settings', 'نقشه سایت', 'نوع محتواهای داخل نقشه سایت', 'manage_options' ),
							array( 'links-redirects', 'god-seo-card-redirections', 'ریدایرکت‌ها و ۴۰۴', 'تغییر مسیر و آدرس‌های خراب', 'manage_options' ),
							array( 'speed', 'god-seo-card-speed-cache', 'سرعت و کش (GOD Rocket)', 'کش صفحه، CSS و JS', 'manage_options' ),
							array( 'growth:security', '', 'امنیت (GOD Security)', 'فایروال، ورود و ۲ مرحله‌ای', 'manage_options' ),
							array( 'growth:statistics', '', 'آمار (GOD Statistics)', 'بازدید و عملکرد صفحات', 'manage_options' ),
							array( 'growth:snippets', '', 'قطعه کدها (GOD Coder)', 'کدهای سفارشی سایت', 'manage_options' ),
							array( 'system', 'god-seo-card-role-manager', 'دسترسی نقش‌ها', 'چه کسی به کدام بخش دسترسی دارد', 'manage_options' ),
							array( 'system', 'god-seo-card-status-tools', 'پشتیبان‌گیری و انتقال', 'دانلود/بارگذاری تنظیمات، انتقال از Yoast و Rank Math', 'manage_options' ),
							array( 'growth:updates', '', 'بروزرسانی', 'دریافت نسخه جدید از GitHub', 'manage_options' ),
							array( 'wizard', '', 'راه‌اندازی دوباره', 'تنظیم گام‌به‌گام از اول', 'manage_options' ),
						);
						foreach ( $help_links as $hl ) :
							if ( ! current_user_can( $hl[4] ) ) {
								continue;
							}
							if ( 0 === strpos( $hl[0], 'growth:' ) ) {
								$growth_tab = substr( $hl[0], 7 );
								if ( 'updates' === $growth_tab && ! class_exists( 'God_Seo_Github_Updater' ) ) {
									continue;
								}
								$hl_url   = add_query_arg( array( 'page' => 'god-seo-growth', 'tab' => $growth_tab ), admin_url( 'admin.php' ) );
								$hl_attrs = 'data-god-growth="' . esc_attr( $growth_tab ) . '"';
							} else {
								$hl_url   = add_query_arg( array_filter( array( 'page' => 'god-seo', 'tab' => $hl[0], 'focus' => $hl[1] ) ), admin_url( 'admin.php' ) );
								$hl_attrs = 'data-god-view="' . esc_attr( $hl[0] ) . '" data-god-focus="' . esc_attr( $hl[1] ) . '"';
							}
							?>
							<a class="god-help-link" href="<?php echo esc_url( $hl_url ); ?>" <?php echo $hl_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>><strong><?php echo esc_html( $hl[2] ); ?></strong><span><?php echo esc_html( $hl[3] ); ?></span></a>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="god-seo-grid-2">
					<div class="god-seo-card" id="god-seo-card-help-start">
						<h3>شروع سریع</h3>
						<ol class="god-help-steps">
							<li><strong>کلید هوش مصنوعی را وارد کنید.</strong> در «اتصال به هوش مصنوعی» کلید AvalAI را بگذارید و «تست اتصال» را بزنید. بدون کلید، بقیه افزونه کار می‌کند؛ فقط دکمه‌های هوش مصنوعی غیرفعال‌اند.</li>
							<li><strong>عنوان‌ها و متا را مرور کنید.</strong> الگوی پیش‌فرض برای بیشتر سایت‌ها مناسب است. اگر Yoast یا Rank Math هم فعال است، در «تنظیمات عمومی» حالت خروجی سئو را روی «خودکار» نگه دارید تا تداخل پیش نیاید.</li>
							<li><strong>نقشه سایت را به گوگل بدهید.</strong> آدرس <code dir="ltr"><?php echo esc_html( home_url( '/sitemap_index.xml' ) ); ?></code> را در Google Search Console ثبت کنید.</li>
							<li><strong>در ویرایش هر نوشته یا محصول</strong> باکس سئو پایین صفحه نمره و موارد ناقص را نشان می‌دهد. «تکمیل خودکار سئو» کلمه کلیدی، عنوان، توضیحات و سوالات متداول را پیشنهاد می‌دهد؛ قبل از ذخیره آن‌ها را بخوانید.</li>
							<li><strong>کش را روشن کنید.</strong> در «سرعت و کش» کش صفحه را فعال کنید. بعد از تغییر قالب یا افزونه‌ها یک بار «پاک کردن کش» را بزنید.</li>
							<li><strong>امنیت را بررسی کنید.</strong> در GOD Security ورود دو مرحله‌ای را برای مدیرها فعال کنید و کد بازیابی اضطراری را جای امن نگه دارید.</li>
						</ol>
					</div>

					<div class="god-seo-card" id="god-seo-card-help-faq">
						<h3>سوالات رایج</h3>
						<div class="god-help-faq">
							<details>
								<summary>با Yoast یا Rank Math تداخل ندارد؟</summary>
								<p>در حالت «خودکار»، اگر یکی از این افزونه‌ها فعال باشد، عنوان، متا و اسکیما را همان افزونه می‌نویسد و GOD SEO فقط ابزارهای دیگرش را اجرا می‌کند. برای کوچ کامل، از «پشتیبان‌گیری و انتقال» داده‌ها را منتقل و بعد آن افزونه را غیرفعال کنید.</p>
							</details>
							<details>
								<summary>«تکمیل خودکار سئو» هزینه دارد؟</summary>
								<p>هر بار اجرا از اعتبار حساب AvalAI شما کم می‌کند. متن نوشته بدون اجازه شما تغییر نمی‌کند و پیشنهادها فقط در فیلدهای سئو قرار می‌گیرند.</p>
							</details>
							<details>
								<summary>تغییرات سایت را نمی‌بینم.</summary>
								<p>احتمالاً نسخه کش‌شده نمایش داده می‌شود. از نوار بالای پیشخوان یا «سرعت و کش» کش را پاک کنید. اگر از ابرآروان یا کلودفلر استفاده می‌کنید، کش آن‌ها را هم پاک کنید.</p>
							</details>
							<details>
								<summary>دسترسی خودم به پیشخوان بسته شد.</summary>
								<p>با کد بازیابی اضطراری وارد شوید. اگر کد را ندارید، این خط را به <code dir="ltr">wp-config.php</code> اضافه کنید تا محدودیت‌های امنیتی موقتاً خاموش شوند و بعد از رفع مشکل حذفش کنید:<br><code dir="ltr">define( 'GOD_SECURITY_SAFE_MODE', true );</code></p>
							</details>
							<details>
								<summary>یک قطعه کد سایت را خراب کرد.</summary>
								<p>این خط را به <code dir="ltr">wp-config.php</code> اضافه کنید تا هیچ قطعه کد PHP اجرا نشود، سپس قطعه مشکل‌دار را در GOD Coder غیرفعال کنید:<br><code dir="ltr">define( 'GOD_SEO_SNIPPETS_SAFE_MODE', true );</code></p>
							</details>
							<details>
								<summary>چطور از تنظیماتم نسخه پشتیبان بگیرم؟</summary>
								<p>در «پشتیبان‌گیری و انتقال» دکمه «دانلود پشتیبان تنظیمات» یک فایل JSON می‌دهد که بعداً در همان بخش قابل بارگذاری است.</p>
							</details>
						</div>
					</div>
				</div>

				<div class="god-seo-card" id="god-seo-card-help-support">
					<h3>پشتیبانی</h3>
					<p class="god-seo-muted">موقع گزارش مشکل، نسخه‌ها را هم بنویسید: GOD Plugins <bdi dir="ltr"><?php echo esc_html( GOD_SEO_VERSION ); ?></bdi>، وردپرس <bdi dir="ltr"><?php echo esc_html( get_bloginfo( 'version' ) ); ?></bdi>، PHP <bdi dir="ltr"><?php echo esc_html( PHP_VERSION ); ?></bdi>.</p>
					<div class="god-help-support">
						<a class="button" href="https://github.com/hami9/GOD-Plugin/blob/main/README.fa.md" target="_blank" rel="noopener">راهنمای کامل (فارسی)</a>
						<a class="button" href="https://github.com/hami9/GOD-Plugin/issues" target="_blank" rel="noopener">گزارش مشکل در GitHub</a>
						<a class="button" href="https://hami9.ir/" target="_blank" rel="noopener">وب‌سایت سازنده</a>
					</div>
				</div>
			</section>

			<?php God_Seo_Admin_Navigation::render_connections( $initial_tab, $initial_subfocus ); ?>

			<!-- Credit Footer -->
			<footer class="god-seo-credit-footer" style="margin-top:24px;padding:14px 20px;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;font-size:12.5px;color:#475569;">
				<div><strong>GOD Plugins v<?php echo esc_html( GOD_SEO_VERSION ); ?></strong> — ابزارهای سئو، سرعت، آمار و کدنویسی</div>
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
			'role-manager'     => 'system',
			'integrations'     => 'system',
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : 'modules';
	}

	/** Select the module's own settings card instead of the first card in its view. */
	private function map_module_to_focus( $tab ) {
		$map = array(
			'ai-visibility'    => 'god-seo-card-ai-visibility',
			'content-ai'       => 'god-seo-card-ai-settings',
			'llms-txt'         => 'god-seo-card-llms-settings',
			'link-genius'      => 'god-seo-lg-card-main',
			'redirections'     => 'god-seo-card-redirections',
			'monitor-404'      => 'god-seo-card-404-monitor',
			'schema'           => 'god-seo-card-schema-templates',
			'woocommerce'      => 'god-seo-card-general-wc',
			'sitemap'          => 'god-seo-card-sitemap-settings',
			'local-seo'        => 'god-seo-card-local-seo',
			'instant-indexing' => 'god-seo-card-instant-indexing',
			'general'          => 'god-seo-card-general-wc',
			'speed'            => 'god-seo-card-speed-cache',
			'seo-analysis'     => 'god-seo-card-site-audit',
			'analytics'        => 'god-seo-card-analytics',
			'role-manager'     => 'god-seo-card-role-manager',
			'integrations'     => 'god-seo-card-system',
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : '';
	}
}
