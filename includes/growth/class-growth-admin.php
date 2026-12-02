<?php
/**
 * Growth Hub admin screen (one lightweight SPA shell; all data comes from
 * the REST reports and is rendered by assets/js/growth.js).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Admin {

	/**
	 * Navigation groups: group label => [tab => label].
	 *
	 * @return array
	 */
	public static function nav() {
		$nav = array(
			'استراتژی و پایش' => array(
				'strategy'    => 'پایه، رشد، عملیات',
				'statistics'  => 'GOD Statistics (آمار بازدید)',
				'performance' => 'ترافیک ارگانیک و پایش صفحات',
			),
			'جستجو و کلمات'   => array(
				'keywords' => 'تحقیق کلمات کلیدی',
				'ctr'      => 'فرصت‌های CTR',
				'mapping'  => 'نگاشت کوئری به صفحه',
				'cannibal' => 'کنیبالیزیشن',
			),
			'سئو تکنیکال'     => array(
				'taxonomy'     => 'سئو دسته، برند و برچسب',
				'index'        => 'پوشش ایندکس',
				'crawl'        => 'خطاهای خزش',
				'architecture' => 'معماری سایت و تکنیکال',
				'page-audit'   => 'سئو تک‌صفحه و JS SEO',
			),
			'محتوا و هوش مصنوعی' => array(
				'content'     => 'پیشنهاد محتوا (محصولات)',
				'ai-strategy' => 'استراتژی محتوای AI',
				'eeat'        => 'E-E-A-T',
				'images'      => 'سئو تصاویر',
				'schema'      => 'داشبورد اسکیما',
			),
			'GEO / AEO'       => array(
				'geo' => 'دیده‌شدن در جستجوی AI',
			),
			'فروشگاه'         => array(
				'ecommerce' => 'سئو فروشگاهی و اسکیمای محصول',
				'revenue'   => 'درآمد ارگانیک و تحلیل مشتری',
			),
			'لینک و محلی'     => array(
				'links' => 'لینک‌سازی و Off-Page',
				'local' => 'سئو محلی',
			),
			'سرعت (CX/UX/UI)' => array(
				'speed'  => 'GOD Rocket Doctor و Web Vitals',
				'assets' => 'مدیریت فایل‌های JS/CSS',
			),
			'ابزار'           => array(
				'snippets' => 'GOD Coder (قطعه کدها)',
				'ai-usage' => 'هوش مصنوعی و مصرف',
				'settings' => 'تنظیمات هاب',
				'updates'  => 'بروزرسانی خودکار (GitHub)',
			),
			'امنیت و محافظت (GOD Security)' => array(
				'security'         => 'مرکز امنیت و ضد خرابی',
				'security-login'   => 'مسیر ورود، 2FA و بروت‌فورس',
				'security-staff'   => 'لینک‌های اختصاصی کارکنان',
				'security-ips'     => 'آی‌پی‌های مشکوک و فایروال',
				'security-headers' => 'هدرهای امنیتی و سخت‌سازی',
				'security-seo'     => 'امنیت سئو و مسیرهای جدید',
				'security-audit'   => 'اسکن بدافزار، فعالیت و هشدار',
			),
		);
		if ( defined( 'GOD_SEO_WPORG_BUILD' ) && GOD_SEO_WPORG_BUILD ) {
			unset( $nav['ابزار']['updates'] );
		}
		if ( ! post_type_exists( 'product' ) ) {
			unset( $nav['فروشگاه'] );
			unset( $nav['محتوا و هوش مصنوعی']['content'] );
			$nav['محتوا و هوش مصنوعی'] = array_merge( array( 'content' => 'پیشنهاد محتوا' ), $nav['محتوا و هوش مصنوعی'] );
		}
		return $nav;
	}

	/**
	 * Which product brand a tab belongs to.
	 *
	 * @return array tab => brand
	 */
	public static function tab_brands() {
		return array(
			'statistics'       => 'statistics',
			'speed'            => 'rocket',
			'assets'           => 'rocket',
			'snippets'         => 'coder',
			'updates'          => 'plugins',
			'security'         => 'security',
			'security-login'   => 'security',
			'security-staff'   => 'security',
			'security-ips'     => 'security',
			'security-headers' => 'security',
			'security-seo'     => 'security',
			'security-audit'   => 'security',
		);
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 96 );
	}

	/**
	 * Register submenu pages.
	 */
	public function menu() {
		$cb = array( $this, 'render' );
		add_submenu_page( 'god-seo', 'هاب رشد، تحلیل و استراتژی سئو', 'رشد و گزارش‌ها', 'manage_options', 'god-seo-growth', $cb, 1 );
		add_submenu_page( 'god-seo', 'GOD Statistics — آمار بازدید', 'GOD Statistics', 'manage_options', 'god-statistics', $cb, 2 );
		add_submenu_page( 'god-seo', 'GOD Rocket — Speed Doctor', 'GOD Rocket Doctor', 'manage_options', 'god-seo-speed-doctor', $cb, 3 );
		add_submenu_page( 'god-seo', 'GOD Coder — قطعه کدها', 'GOD Coder', 'manage_options', 'god-seo-snippets', $cb, 4 );
		add_submenu_page( 'god-seo', 'GOD Security — امنیت و محافظت', 'GOD Security', 'manage_options', 'god-security', $cb, 5 );
		if ( ! defined( 'GOD_SEO_WPORG_BUILD' ) || ! GOD_SEO_WPORG_BUILD ) {
			add_submenu_page( 'god-seo', 'GOD Plugins — بروزرسانی خودکار (GitHub)', 'بروزرسانی خودکار', 'manage_options', 'god-seo-updates', $cb, 6 );
		}
	}

	/**
	 * Admin bar shortcuts.
	 *
	 * @param WP_Admin_Bar $bar Bar.
	 */
	public function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) || ! $bar->get_node( 'god-seo-bar' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'     => 'god-seo-bar-growth',
				'parent' => 'god-seo-bar',
				'title'  => 'هاب رشد و تحلیل',
				'href'   => admin_url( 'admin.php?page=god-seo-growth' ),
			)
		);
		if ( ! is_admin() && is_singular() ) {
			$bar->add_node(
				array(
					'id'     => 'god-seo-bar-page-audit',
					'parent' => 'god-seo-bar',
					'title'  => 'سئو تک‌صفحه این صفحه',
					'href'   => admin_url( 'admin.php?page=god-seo-growth&tab=page-audit&url=' . rawurlencode( get_permalink() ) ),
				)
			);
		}
	}

	/**
	 * Enqueue only on Growth screens.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		if ( ! preg_match( '/(god-seo-(growth|speed-doctor|snippets|updates)|god-statistics|god-security)$/', (string) $hook ) ) {
			return;
		}
		wp_enqueue_style( 'god-seo-growth', GOD_SEO_URL . 'assets/css/growth.css', array(), GOD_SEO_VERSION );
		wp_enqueue_script( 'god-seo-growth', GOD_SEO_URL . 'assets/js/growth.js', array(), GOD_SEO_VERSION, true );
		wp_localize_script(
			'god-seo-growth',
			'GodSeoGrowth',
			array(
				'rest'  => esc_url_raw( rest_url( 'god-seo/v1/growth/' ) ),
				'ajax'  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'ai'     => God_Seo_Growth_Ai::enabled(),
				'logos'  => array(
					'seo'        => God_Seo_Helper::brand( 'seo', 'logo' ),
					'rocket'     => God_Seo_Helper::brand( 'rocket', 'logo' ),
					'coder'      => God_Seo_Helper::brand( 'coder', 'logo' ),
					'statistics' => God_Seo_Helper::brand( 'statistics', 'logo' ),
					'security'   => God_Seo_Helper::brand( 'security', 'logo' ),
				),
				'brands' => self::tab_brands(),
				'tabs'   => array_keys( array_merge( ...array_values( self::nav() ) ) ),
			)
		);
	}

	/**
	 * Render the shell.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما اجازه دسترسی به این بخش را ندارید.', 'god-package' ) );
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'god-seo-growth'; // phpcs:ignore WordPress.Security.NonceVerification
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$default = 'god-seo-speed-doctor' === $page ? 'speed' : ( 'god-seo-snippets' === $page ? 'snippets' : ( 'god-statistics' === $page ? 'statistics' : ( 'god-security' === $page ? 'security' : ( 'god-seo-updates' === $page ? 'updates' : 'strategy' ) ) ) );
		$tabs    = array_merge( ...array_values( self::nav() ) );
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = $default;
		}
		$prefill = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="gsg-wrap" dir="rtl" data-tab="<?php echo esc_attr( $tab ); ?>" data-prefill-url="<?php echo esc_attr( $prefill ); ?>">
			<?php God_Seo_Admin_Navigation::render( 'growth:' . $tab ); ?>
			<div class="gsg-actions gsg-report-toolbar">
				<button type="button" class="gsg-btn" id="gsg-refresh" title="محاسبه مجدد گزارش (بدون کش)">
					<span class="dashicons dashicons-update" aria-hidden="true"></span> به‌روزرسانی گزارش
				</button>
			</div>
			<div class="gsg-layout">
				<main class="gsg-main" id="gsg-main" tabindex="-1" aria-live="polite" aria-busy="true">
					<div class="gsg-loading">در حال بارگذاری…</div>
				</main>
			</div>
			<?php God_Seo_Admin_Navigation::render_connections( 'growth:' . $tab ); ?>
			<dialog class="gsg-dialog" id="gsg-dialog" closedby="any" aria-labelledby="gsg-dialog-title">
				<div class="gsg-dialog-head">
					<strong id="gsg-dialog-title">نتیجه</strong>
					<div>
						<button type="button" class="gsg-btn gsg-btn-sm" id="gsg-dialog-copy">کپی</button>
						<button type="button" class="gsg-btn gsg-btn-sm gsg-btn-ghost" id="gsg-dialog-close" aria-label="بستن">✕</button>
					</div>
				</div>
				<pre class="gsg-output" id="gsg-dialog-body"></pre>
			</dialog>
			<div class="gsg-toast" id="gsg-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
