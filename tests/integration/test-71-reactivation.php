<?php
/**
 * Follow-up audit P1: reactivating an old install must run the safe-defaults
 * migration (2.4.1's activate() stamped the version and skipped it).
 */

god_test( 'reactivation of a 2.4.0 install switches off weekly cleanup and ?ver stripping', function () {
	$speed_before = get_option( 'god_seo_speed' );
	$ver_before   = get_option( 'god_seo_db_version' );
	$flag_before  = get_option( 'god_seo_safe_defaults_241' );

	// State of a 2.4.0 site whose files were replaced while deactivated.
	$speed                         = is_array( $speed_before ) ? $speed_before : array();
	$speed['schedule_db_cleanup']  = 'weekly';
	$speed['remove_query_strings'] = 1;
	update_option( 'god_seo_speed', $speed );
	update_option( 'god_seo_db_version', '2.4.0' );
	delete_option( 'god_seo_safe_defaults_241' );

	God_Seo_Installer::activate();

	$after = get_option( 'god_seo_speed' );
	god_assert_same( GOD_SEO_VERSION, get_option( 'god_seo_db_version' ), 'version stamped' );
	god_assert_same( 'none', $after['schedule_db_cleanup'], 'cleanup off after reactivation' );
	god_assert_same( 0, (int) $after['remove_query_strings'], 'ver stripping off after reactivation' );
	god_assert( (bool) get_option( 'god_seo_safe_defaults_241' ), 'migration recorded' );

	update_option( 'god_seo_speed', $speed_before );
	update_option( 'god_seo_db_version', $ver_before );
	update_option( 'god_seo_safe_defaults_241', $flag_before, false );
	wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );
} );

god_test( 'site already reactivated on 2.4.1 (version stamped, no flag) is migrated on the next upgrade', function () {
	$speed_before = get_option( 'god_seo_speed' );
	$ver_before   = get_option( 'god_seo_db_version' );
	$flag_before  = get_option( 'god_seo_safe_defaults_241' );

	$speed                        = is_array( $speed_before ) ? $speed_before : array();
	$speed['schedule_db_cleanup'] = 'weekly';
	update_option( 'god_seo_speed', $speed );
	update_option( 'god_seo_db_version', '2.4.1' );
	delete_option( 'god_seo_safe_defaults_241' );

	God_Seo_Installer::maybe_upgrade();

	god_assert_same( 'none', get_option( 'god_seo_speed' )['schedule_db_cleanup'], 'cleanup off after upgrade' );

	update_option( 'god_seo_speed', $speed_before );
	update_option( 'god_seo_db_version', $ver_before );
	update_option( 'god_seo_safe_defaults_241', $flag_before, false );
	wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );
} );

god_test( 'fresh install is marked safe immediately and later upgrades do not touch admin choices', function () {
	$names = array( 'god_seo_speed', 'god_seo_options', 'god_seo_db_version', 'god_seo_ai', 'god_seo_safe_defaults_241' );
	$saved = array();
	foreach ( $names as $n ) {
		$saved[ $n ] = get_option( $n );
		delete_option( $n );
	}
	god_assert( ! God_Seo_Installer::has_existing_settings(), 'looks fresh' );
	God_Seo_Installer::activate();
	god_assert( (bool) get_option( 'god_seo_safe_defaults_241' ), 'fresh install flagged safe' );

	$speed                        = get_option( 'god_seo_speed' );
	$speed['schedule_db_cleanup'] = 'weekly'; // Admin opts in later.
	update_option( 'god_seo_speed', $speed );
	update_option( 'god_seo_db_version', '0.0.1' );
	God_Seo_Installer::maybe_upgrade();
	god_assert_same( 'weekly', get_option( 'god_seo_speed' )['schedule_db_cleanup'], 'explicit opt-in kept' );

	foreach ( $saved as $n => $v ) {
		delete_option( $n );
		if ( false !== $v ) {
			add_option( $n, $v, '', 'god_seo_ai' === $n ? false : null );
		}
	}
	wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );
} );
