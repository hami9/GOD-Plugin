<?php
/**
 * Upgrade path: 2.4.0 installs had weekly DB cleanup and ?ver stripping saved.
 */

god_test( 'upgrade: old risky Rocket defaults are switched off once, AI option stops autoloading', function () {
	global $wpdb;
	$speed_before = get_option( 'god_seo_speed' );
	$ai_before    = get_option( 'god_seo_ai' );

	$speed                         = is_array( $speed_before ) ? $speed_before : array();
	$speed['schedule_db_cleanup']  = 'weekly';
	$speed['remove_query_strings'] = 1;
	update_option( 'god_seo_speed', $speed );
	delete_option( 'god_seo_ai' );
	add_option( 'god_seo_ai', array( 'api_key' => 'sk-test-upgrade' ), '', true );
	delete_option( 'god_seo_safe_defaults_241' );

	God_Seo_Installer::migrate_safe_defaults( '2.4.0' );

	$after = get_option( 'god_seo_speed' );
	god_assert_same( 'none', $after['schedule_db_cleanup'], 'cleanup off' );
	god_assert_same( 0, (int) $after['remove_query_strings'], 'ver stripping off' );
	god_assert( false === wp_next_scheduled( 'god_rocket_scheduled_db_cleanup' ), 'no cleanup event' );
	$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'god_seo_ai' ) );
	god_assert( in_array( $autoload, array( 'no', 'off', 'auto-off' ), true ), 'AI option not autoloaded, got ' . $autoload );
	god_assert_same( 'sk-test-upgrade', get_option( 'god_seo_ai' )['api_key'], 'AI settings preserved' );

	// Runs only once: an admin who re-enables weekly cleanup keeps it.
	$after['schedule_db_cleanup'] = 'weekly';
	update_option( 'god_seo_speed', $after );
	God_Seo_Installer::migrate_safe_defaults( '2.4.0' );
	god_assert_same( 'weekly', get_option( 'god_seo_speed' )['schedule_db_cleanup'], 'explicit re-enable respected' );

	// Fresh installs are not touched by the migration.
	delete_option( 'god_seo_safe_defaults_241' );
	God_Seo_Installer::migrate_safe_defaults( '' );
	god_assert( ! get_option( 'god_seo_safe_defaults_241' ), 'fresh install skips migration' );

	update_option( 'god_seo_speed', $speed_before );
	delete_option( 'god_seo_ai' );
	if ( false !== $ai_before ) {
		add_option( 'god_seo_ai', $ai_before, '', false );
	}
	wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );
} );
