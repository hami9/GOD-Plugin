<?php

// 2.7.8: the "update to vX" button on the GitHub updater page must carry a usable nonce link.

god_test( 'Updater: the update button URL is not HTML-escaped twice', function () {
	god_as_user( 'administrator' );
	$s        = God_Seo_Github_Updater::settings();
	$releases = God_Seo_Github_Updater::parse_releases_payload(
		array(
			array(
				'tag_name' => 'v99.0.0',
				'name'     => 'Test release',
				'assets'   => array( array( 'name' => 'god-seo.zip', 'browser_download_url' => 'https://github.com/' . $s['repo'] . '/releases/download/v99.0.0/god-seo.zip' ) ),
			),
		),
		$s['repo']
	);
	set_transient( 'god_seo_gh_releases_v1', array( 'ok' => true, 'checked_at' => time(), 'repo' => $s['repo'], 'releases' => $releases, 'latest' => null, 'error' => '' ), HOUR_IN_SECONDS );
	try {
		$json = wp_json_encode( God_Seo_Github_Updater::report(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		god_assert( (bool) preg_match( '#"url":"([^"]*update\.php[^"]*)"#', $json, $m ), 'update button present' );
		$url = $m[1];
		god_assert_not_contains( '&amp;', $url, 'no escaped ampersand in the raw URL' );
		$q = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		god_assert_same( 'upgrade-plugin', $q['action'] ?? '' );
		god_assert_same( GOD_SEO_BASENAME, $q['plugin'] ?? '' );
		god_assert( false !== wp_verify_nonce( $q['_wpnonce'] ?? '', 'upgrade-plugin_' . GOD_SEO_BASENAME ), 'nonce is valid for the upgrade action' );
	} finally {
		delete_transient( 'god_seo_gh_releases_v1' );
	}
} );
