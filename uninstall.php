<?php
/**
 * Uninstall handler for GOD SEO.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$adv_dropin = WP_CONTENT_DIR . '/advanced-cache.php';
if ( is_file( $adv_dropin ) && false !== strpos( (string) @file_get_contents( $adv_dropin ), 'GOD-SEO-ROCKET-ADVANCED-CACHE' ) ) { // phpcs:ignore
	@unlink( $adv_dropin ); // phpcs:ignore
}

$general = get_option( 'god_seo_options', array() );

if ( ! empty( $general['delete_data_on_uninstall'] ) ) {
	global $wpdb;

	$tables = array(
		$wpdb->prefix . 'god_seo_404_logs',
		$wpdb->prefix . 'god_seo_redirections',
		$wpdb->prefix . 'god_seo_links',
		$wpdb->prefix . 'god_seo_auto_links',
		$wpdb->prefix . 'god_seo_ai_visibility',
		$wpdb->prefix . 'god_seo_analytics',
		$wpdb->prefix . 'god_seo_traffic',
		$wpdb->prefix . 'god_seo_vitals',
		$wpdb->prefix . 'god_seo_gsc',
		$wpdb->prefix . 'god_seo_backlinks',
		$wpdb->prefix . 'god_seo_stats_dims',
		$wpdb->prefix . 'god_seo_stats_goals',
		$wpdb->prefix . 'god_seo_security_events',
		$wpdb->prefix . 'god_seo_security_rules',
		$wpdb->prefix . 'god_seo_staff_links',
	);

	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	$options = array(
		'god_seo_db_version',
		'god_seo_modules',
		'god_seo_options',
		'god_seo_titles',
		'god_seo_sitemap',
		'god_seo_ai',
		'god_seo_local',
		'god_seo_llms',
		'god_seo_instant_indexing',
		'god_seo_speed',
		'god_seo_schema_templates',
		'god_seo_safe_defaults_241',
		'god_seo_roles_seeded',
		'god_seo_audit_report',
		'god_seo_growth',
		'god_seo_growth_db',
		'god_seo_growth_gsc_meta',
		'god_seo_growth_kw_last',
		'god_seo_growth_ai_strategy',
		'god_seo_growth_local_kw',
		'god_seo_growth_crawl',
		'god_seo_growth_page_audit',
		'god_seo_growth_psi',
		'god_seo_growth_snapshots',
		'god_seo_gr_ver',
		'god_seo_asset_rules',
		'god_seo_snippets',
		'god_seo_snippets_runtime',
		'god_seo_stats_goals',
		'god_seo_stats_last_mail',
		'god_seo_ai_usage',
		'god_seo_security',
		'god_seo_security_db',
		'god_seo_security_recovery_hash',
		'god_seo_security_recovery_hint',
		'god_seo_security_route_baseline',
		'god_seo_security_file_baseline',
		'god_seo_updater',
		'god_seo_security_htaccess_bak',
		'god_seo_security_malware_scan',
	);

	foreach ( $options as $opt ) {
		delete_option( $opt );
	}

	// Clean up daily AI usage counters and cached AI response transients.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'god\\_seo\\_ai\\_day\\_%' OR option_name LIKE '\\_transient\\_god\\_seo\\_ai\\_c\\_%' OR option_name LIKE '\\_transient\\_timeout\\_god\\_seo\\_ai\\_c\\_%'" );

	foreach ( array( '_god_sec_totp_enabled', '_god_sec_totp_secret', '_god_sec_totp_backups', '_god_sec_totp_last_slice', '_god_sec_session_seen', '_god_sec_session_scopes' ) as $meta_key ) {
		delete_metadata( 'user', 0, $meta_key, '', true );
	}

	// Remove the GOD Rocket page-cache directory (recursively).
	$god_rocket_dir = WP_CONTENT_DIR . '/cache/god-seo-rocket';
	if ( is_dir( $god_rocket_dir ) ) {
		try {
			$god_rocket_it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $god_rocket_dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $god_rocket_it as $god_rocket_item ) {
				if ( $god_rocket_item->isDir() && ! $god_rocket_item->isLink() ) {
					@rmdir( $god_rocket_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				} else {
					@unlink( $god_rocket_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
			}
			@rmdir( $god_rocket_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} catch ( Exception $e ) {
			unset( $e );
		}
	}
}

wp_clear_scheduled_hook( 'god_seo_growth_aggregate' );
wp_clear_scheduled_hook( 'god_seo_growth_daily' );
wp_clear_scheduled_hook( 'god_seo_security_daily' );
wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );
