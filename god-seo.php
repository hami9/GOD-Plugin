<?php
/**
 * Plugin Name:       GOD Plugins – SEO, Rocket, Coder, Security & Statistics
 * Plugin URI:        https://hami9.ir/
 * Description:       پکیج کامل و اوپن‌سورس سئو، هوش مصنوعی AvalAI، موتور GEO، شتاب‌دهنده سرعت GOD Rocket، آمارگیر GOD Statistics، قطعه کد GOD Coder و سپر امنیتی GOD Security — توسعه توسط hami (hami9.ir).
 * Version:           2.7.2.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            hami
 * Author URI:        https://hami9.ir/
 * Update URI:        https://github.com/hami9/GOD-Plugin
 * Text Domain:       god-seo
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GOD_SEO_VERSION', '2.7.2.5' );
define( 'GOD_SEO_FILE', __FILE__ );
define( 'GOD_SEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'GOD_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'GOD_SEO_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Main GOD SEO Singleton Class.
 */
final class God_Seo_Main {

	/**
	 * Instance.
	 *
	 * @var God_Seo_Main|null
	 */
	private static $instance = null;

	/**
	 * Module Manager.
	 *
	 * @var God_Seo_Module_Manager
	 */
	public $modules;

	/**
	 * AvalAI Client.
	 *
	 * @var God_Seo_Avalai_Client
	 */
	public $ai;

	/**
	 * Get Singleton Instance.
	 *
	 * @return God_Seo_Main
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}

	/**
	 * Load core files and module classes.
	 */
	private function includes() {
		require_once GOD_SEO_PATH . 'includes/class-helper.php';
		require_once GOD_SEO_PATH . 'includes/class-http-policy.php';
		require_once GOD_SEO_PATH . 'includes/class-seo-ownership.php';
		require_once GOD_SEO_PATH . 'includes/class-installer.php';
		require_once GOD_SEO_PATH . 'includes/class-avalai-client.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-module-manager.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-ai-visibility.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-content-ai.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-llms-txt.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-link-genius.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-schema.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-woocommerce.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-sitemap.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-redirections.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-monitor-404.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-instant-indexing.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-image-seo.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-local-seo.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-seo-analysis.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-analytics.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-role-manager.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-rocket-optimizer.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-speed-engine.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-pro-extensions.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-integrations.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-seo-parity-pro.php';
		require_once GOD_SEO_PATH . 'includes/class-frontend.php';
		require_once GOD_SEO_PATH . 'includes/class-metabox.php';
		require_once GOD_SEO_PATH . 'includes/class-rest-api.php';
		require_once GOD_SEO_PATH . 'includes/class-admin.php';
		require_once GOD_SEO_PATH . 'includes/class-admin-navigation.php';
		require_once GOD_SEO_PATH . 'includes/growth/class-growth-loader.php';
		God_Seo_Growth_Loader::init();
		require_once GOD_SEO_PATH . 'includes/security/class-security-loader.php';
		God_Seo_Security_Loader::init();
		if ( ! defined( 'GOD_SEO_WPORG_BUILD' ) || ! GOD_SEO_WPORG_BUILD ) {
			require_once GOD_SEO_PATH . 'includes/class-github-updater.php';
			God_Seo_Github_Updater::boot();
		}
	}

	/**
	 * Initialize hooks and components.
	 */
	private function init_hooks() {
		register_activation_hook( GOD_SEO_FILE, array( 'God_Seo_Installer', 'activate' ) );
		register_deactivation_hook( GOD_SEO_FILE, array( 'God_Seo_Installer', 'deactivate' ) );

		add_action( 'plugins_loaded', array( $this, 'boot' ), 10 );
		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_compat' ) );
		add_filter( 'plugin_action_links_' . GOD_SEO_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Declare WooCommerce HPOS (custom order tables) compatibility. Order data
	 * is read/written only through WC_Order methods, never post meta.
	 */
	public function declare_woocommerce_compat() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', GOD_SEO_FILE, true );
		}
	}

	/**
	 * Boot plugin subsystems.
	 */
	public function boot() {
		God_Seo_Installer::maybe_upgrade();

		// Prevent WordPress s.w.org Twemoji script from turning Unicode emojis into broken <img> icons in Iran.
		add_action( 'init', array( $this, 'disable_broken_wp_emojis' ), 1 );

		$this->ai      = new God_Seo_Avalai_Client();
		$this->modules = new God_Seo_Module_Manager();
		$this->modules->boot_active_modules();

		new God_Seo_Frontend();
		new God_Seo_Parity_Pro();
		new God_Seo_Rest_Api();
		new God_Seo_Admin();
		add_action( 'admin_enqueue_scripts', array( 'God_Seo_Admin_Navigation', 'assets' ), 30 );

		if ( is_admin() ) {
			new God_Seo_Metabox();
		}
	}

	/**
	 * Remove WordPress s.w.org emoji scripts/styles so native OS/browser emojis render cleanly without broken images.
	 */
	public function disable_broken_wp_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter(
			'tiny_mce_plugins',
			function ( $plugins ) {
				return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
			}
		);
		add_action(
			'wp_default_scripts',
			function ( $scripts ) {
				if ( isset( $scripts->registered['wp-emoji'] ) ) {
					$scripts->registered['wp-emoji']->src  = false;
					$scripts->registered['wp-emoji']->deps = array();
				}
				if ( isset( $scripts->registered['twemoji'] ) ) {
					$scripts->registered['twemoji']->src = false;
				}
			},
			99
		);
	}

	/**
	 * Add quick action links on the WordPress plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$custom = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-seo' ) ) . '" style="font-weight:700;color:#6366f1;">' . esc_html__( 'داشبورد سئو', 'god-seo' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-seo-growth' ) ) . '" style="font-weight:700;color:#059669;">' . esc_html__( 'هاب رشد و تحلیل', 'god-seo' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-seo-speed' ) ) . '" style="font-weight:700;color:#f59e0b;">' . esc_html__( 'پکیج سرعت GOD Rocket', 'god-seo' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-security' ) ) . '" style="font-weight:700;color:#167443;">' . esc_html__( 'امنیت GOD Security', 'god-seo' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-seo-ai' ) ) . '">' . esc_html__( 'هوش مصنوعی AvalAI', 'god-seo' ) . '</a>',
		);
		if ( ! defined( 'GOD_SEO_WPORG_BUILD' ) || ! GOD_SEO_WPORG_BUILD ) {
			array_splice( $custom, 4, 0, array( '<a href="' . esc_url( admin_url( 'admin.php?page=god-seo-updates' ) ) . '" style="font-weight:700;color:#0284c7;">' . esc_html__( 'بروزرسانی (GitHub)', 'god-seo' ) . '</a>' ) );
		}
		return array_merge( $custom, $links );
	}
}

/**
 * Global accessor for GOD SEO.
 *
 * @return God_Seo_Main
 */
function god_seo() {
	return God_Seo_Main::instance();
}

god_seo();
