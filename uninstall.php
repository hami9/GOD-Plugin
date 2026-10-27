<?php
/**
 * Uninstall handler for GOD SEO.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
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
		'god_seo_audit_report',
	);

	foreach ( $options as $opt ) {
		delete_option( $opt );
	}
}
