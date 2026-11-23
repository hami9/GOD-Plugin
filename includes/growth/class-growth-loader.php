<?php
/**
 * GOD Growth Hub loader.
 *
 * Lightweight by design: heavy audit classes are autoloaded only when an
 * admin screen or REST call actually needs them. On the public site only the
 * tiny tracker, the snippet runtime and the asset rules are booted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Loader {

	const DB_VERSION = '1.2.0';

	/**
	 * Class => file map for the autoloader.
	 *
	 * @var array
	 */
	private static $classes = array(
		'God_Seo_Growth_Report'       => 'class-growth-report.php',
		'God_Seo_Growth_Data'         => 'class-growth-data.php',
		'God_Seo_Growth_Tracker'      => 'class-growth-tracker.php',
		'God_Seo_Growth_Search'       => 'class-growth-search.php',
		'God_Seo_Growth_Audits'       => 'class-growth-audits.php',
		'God_Seo_Growth_Content'      => 'class-growth-content.php',
		'God_Seo_Growth_Commerce'     => 'class-growth-commerce.php',
		'God_Seo_Growth_Offpage'      => 'class-growth-offpage.php',
		'God_Seo_Growth_Page_Audit'   => 'class-growth-page-audit.php',
		'God_Seo_Growth_Speed_Doctor' => 'class-growth-speed-doctor.php',
		'God_Seo_Growth_Assets'       => 'class-growth-assets.php',
		'God_Seo_Growth_Snippets'     => 'class-growth-snippets.php',
		'God_Seo_Growth_Coder_Pro'    => 'class-growth-coder-pro.php',
		'God_Seo_Growth_Strategy'     => 'class-growth-strategy.php',
		'God_Seo_Growth_Rest'         => 'class-growth-rest.php',
		'God_Seo_Growth_Admin'        => 'class-growth-admin.php',
		'God_Seo_Growth_Http'         => 'class-growth-http.php',
		'God_Seo_Growth_Statistics'   => 'class-growth-statistics.php',
		'God_Seo_Growth_Ai'           => 'class-growth-ai.php',
		'God_Seo_Growth_Taxonomy'     => 'class-growth-taxonomy.php',
	);

	/**
	 * Register autoloader and boot the light runtime pieces.
	 */
	public static function init() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );

		// Raw collector endpoint: handled while plugins load (before the theme), writes to a buffer file only.
		God_Seo_Growth_Tracker::maybe_handle_collect();

		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 11 );
	}

	/**
	 * Boot hooks once all plugins are loaded.
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( 'god_seo_growth_aggregate', array( 'God_Seo_Growth_Tracker', 'aggregate_buffer' ) );
		add_action( 'god_seo_growth_daily', array( __CLASS__, 'run_daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule_events' ) );

		// Public runtime (each piece checks its own toggle and stays dormant when off).
		if ( self::module_on( 'growth-tracker' ) ) {
			new God_Seo_Growth_Tracker();
		}
		if ( self::module_on( 'code-snippets' ) ) {
			God_Seo_Growth_Snippets::boot_runtime();
			God_Seo_Growth_Coder_Pro::boot_runtime();
		}
		if ( self::module_on( 'asset-manager' ) ) {
			God_Seo_Growth_Assets::boot_runtime();
		}

		new God_Seo_Growth_Rest();

		// Taxonomy SEO (category / brand / tag) + primary category: always on, hooks are cheap.
		God_Seo_Growth_Taxonomy::boot();

		if ( is_admin() ) {
			new God_Seo_Growth_Admin();
			if ( self::module_on( 'growth-tracker' ) ) {
				God_Seo_Growth_Statistics::boot_admin();
			}
		}
	}

	/**
	 * Autoloader for Growth classes.
	 *
	 * @param string $class Class name.
	 */
	public static function autoload( $class ) {
		if ( isset( self::$classes[ $class ] ) ) {
			require_once GOD_SEO_PATH . 'includes/growth/' . self::$classes[ $class ];
		}
	}

	/**
	 * Module toggle helper (falls back to "on" when the module manager is not ready).
	 *
	 * @param string $id Module ID.
	 * @return bool
	 */
	public static function module_on( $id ) {
		$states = get_option( 'god_seo_modules', array() );
		if ( is_array( $states ) && isset( $states[ $id ] ) ) {
			return ! empty( $states[ $id ] );
		}
		return true;
	}

	/**
	 * Create / upgrade Growth tables when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'god_seo_growth_db', '' ) ) {
			// Record the new version only when the schema (unique keys) is verified; retry hourly otherwise.
			if ( get_transient( 'god_seo_growth_db_retry' ) ) {
				return;
			}
			if ( God_Seo_Growth_Data::create_tables() ) {
				update_option( 'god_seo_growth_db', self::DB_VERSION );
				delete_transient( 'god_seo_growth_db_retry' );
			} else {
				set_transient( 'god_seo_growth_db_retry', 1, HOUR_IN_SECONDS );
			}
		}
	}

	/**
	 * Add a 5-minute schedule for the buffer aggregator.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! isset( $schedules['god_seo_5min'] ) ) {
			$schedules['god_seo_5min'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => 'GOD SEO – every 5 minutes',
			);
		}
		return $schedules;
	}

	/**
	 * Make sure recurring jobs exist.
	 */
	public static function schedule_events() {
		if ( ! wp_next_scheduled( 'god_seo_growth_aggregate' ) ) {
			wp_schedule_event( time() + 120, 'god_seo_5min', 'god_seo_growth_aggregate' );
		}
		if ( ! wp_next_scheduled( 'god_seo_growth_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'god_seo_growth_daily' );
		}
	}

	/**
	 * Daily maintenance: prune old rows, sync Search Console, take a health snapshot.
	 */
	public static function run_daily() {
		God_Seo_Growth_Data::prune();
		God_Seo_Growth_Search::maybe_sync_api();
		God_Seo_Growth_Strategy::take_snapshot();
		God_Seo_Growth_Statistics::maybe_send_weekly();
	}

	/**
	 * Remove scheduled events (deactivation).
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( 'god_seo_growth_aggregate' );
		wp_clear_scheduled_hook( 'god_seo_growth_daily' );
	}
}
