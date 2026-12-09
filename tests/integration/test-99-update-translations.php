<?php

// 2.7.9: a failed translation download after "update now" must not be reported as a failed GOD Package update.

function god_t_ut_run( $skin, $plugin ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
	$upgrader = new Plugin_Upgrader( $skin );
	God_Seo_Github_Updater::on_upgrade_complete( $upgrader, array( 'action' => 'update', 'type' => 'plugin', 'plugins' => array( $plugin ) ) );
	$offer = (object) array( 'type' => 'plugin', 'slug' => 'akismet', 'language' => 'fa_IR', 'autoupdate' => true );
	$update = apply_filters( 'async_update_translation', true, $offer );
	remove_filter( 'async_update_translation', '__return_false', 99 );
	return $update;
}

god_test( 'Updater: Plugins-page update of GOD Package skips the translation batch', function () {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
	god_assert_same( false, god_t_ut_run( new WP_Ajax_Upgrader_Skin(), GOD_SEO_BASENAME ), 'AJAX update of GOD Package' );
} );

god_test( 'Updater: other updates keep WordPress translation behaviour', function () {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
	god_assert_same( true, god_t_ut_run( new WP_Ajax_Upgrader_Skin(), 'akismet/akismet.php' ), 'AJAX update of another plugin' );
	god_assert_same( true, god_t_ut_run( new Automatic_Upgrader_Skin(), GOD_SEO_BASENAME ), 'background update of GOD Package' );
} );
