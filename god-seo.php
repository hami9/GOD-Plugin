<?php
/**
 * Plugin Name:       GOD SEO & Speed – Persian AI SEO, GEO & WP Rocket Suite
 * Plugin URI:        https://hami9.ir/
 * Description:       پکیج کامل و اوپن‌سورس سئو، هوش مصنوعی AvalAI، موتور GEO و شتاب‌دهنده سرعت و کش (معادل کامل Rank Math PRO + WP Rocket PRO) بهینه‌سازی شده برای ایران و ووکامرس (ترب و ایمالز) — توسعه توسط hami (hami9.ir).
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            hami
 * Author URI:        https://hami9.ir/
 * Text Domain:       god-seo
 * Domain Path:       /languages
 * License:           GPL v2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GOD_SEO_VERSION', '2.0.0' );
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
		require_once GOD_SEO_PATH . 'includes/modules/class-speed-engine.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-pro-extensions.php';
		require_once GOD_SEO_PATH . 'includes/modules/class-integrations.php';
		require_once GOD_SEO_PATH . 'includes/class-frontend.php';
		require_once GOD_SEO_PATH . 'includes/class-metabox.php';
		require_once GOD_SEO_PATH . 'includes/class-rest-api.php';
		require_once GOD_SEO_PATH . 'includes/class-admin.php';
	}

	/**
	 * Initialize hooks and components.
	 */
	private function init_hooks() {
		register_activation_hook( GOD_SEO_FILE, array( 'God_Seo_Installer', 'activate' ) );
		register_deactivation_hook( GOD_SEO_FILE, array( 'God_Seo_Installer', 'deactivate' ) );

		add_action( 'plugins_loaded', array( $this, 'boot' ), 10 );
		add_filter( 'plugin_action_links_' . GOD_SEO_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Boot plugin subsystems.
	 */
	public function boot() {
		God_Seo_Installer::maybe_upgrade();

		$this->ai      = new God_Seo_Avalai_Client();
		$this->modules = new God_Seo_Module_Manager();
		$this->modules->boot_active_modules();

		new God_Seo_Frontend();
		new God_Seo_Rest_Api();

		if ( is_admin() ) {
			new God_Seo_Admin();
			new God_Seo_Metabox();
		}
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
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-seo-wizard' ) ) . '" style="color:#10b981;">' . esc_html__( 'جادوگر راه‌اندازی', 'god-seo' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=god-seo-ai' ) ) . '">' . esc_html__( 'هوش مصنوعی AvalAI', 'god-seo' ) . '</a>',
		);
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
