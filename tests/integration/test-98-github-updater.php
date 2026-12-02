<?php

// GitHub Releases Auto-Updater & Admin Updates Page integration tests.

god_test( 'Updater: settings validation, token masking/persistence, release parsing & channel selection', function () {
	$orig = get_option( God_Seo_Github_Updater::OPTION_KEY, null );

	$bad = God_Seo_Github_Updater::save_settings( array( 'repo' => 'not a valid repo!!' ) );
	god_assert( empty( $bad['ok'] ), 'Invalid GitHub repo format rejected' );

	$ok = God_Seo_Github_Updater::save_settings(
		array(
			'repo'                  => 'https://github.com/hami9/GOD-Plugin.git',
			'channel'               => 'stable',
			'verify_checksum'       => 1,
			'auto_refresh_baseline' => 1,
			'auto_update'           => 1,
			'token'                 => 'ghp_TestSecretToken12345',
		)
	);
	god_assert( ! empty( $ok['ok'] ), 'Valid GitHub URL normalized and saved' );
	god_assert_same( 'hami9/GOD-Plugin', $ok['settings']['repo'], 'Repo normalized to owner/repo' );
	god_assert_same( 'ghp_TestSecretToken12345', $ok['settings']['token'], 'Token stored cleanly' );

	// Empty token submit preserves existing token.
	$keep = God_Seo_Github_Updater::save_settings( array( 'token' => '', 'channel' => 'stable' ) );
	god_assert_same( 'ghp_TestSecretToken12345', $keep['settings']['token'], 'Empty submit preserves existing token' );

	// clear_token removes stored token.
	$clr = God_Seo_Github_Updater::save_settings( array( 'clear_token' => 1 ) );
	god_assert_same( '', $clr['settings']['token'], 'clear_token erases stored token' );

	// Parse releases payload: skips drafts, prefers god-seo.zip + sha256, falls back to zipball_url.
	$raw = array(
		array(
			'tag_name'   => 'v9.9.9-draft',
			'draft'      => true,
			'prerelease' => false,
		),
		array(
			'tag_name'     => 'v9.9.0-beta.1',
			'name'         => 'Beta 9.9.0',
			'draft'        => false,
			'prerelease'   => true,
			'published_at' => '2026-12-02T10:00:00Z',
			'html_url'     => 'https://github.com/hami9/GOD-Plugin/releases/tag/v9.9.0-beta.1',
			'zipball_url'  => 'https://api.github.com/repos/hami9/GOD-Plugin/zipball/v9.9.0-beta.1',
			'body'         => 'Beta notes',
			'assets'       => array(),
		),
		array(
			'tag_name'     => 'v9.8.0',
			'name'         => 'GOD Plugins v9.8.0',
			'draft'        => false,
			'prerelease'   => false,
			'published_at' => '2026-12-02T09:00:00Z',
			'html_url'     => 'https://github.com/hami9/GOD-Plugin/releases/tag/v9.8.0',
			'zipball_url'  => 'https://api.github.com/repos/hami9/GOD-Plugin/zipball/v9.8.0',
			'body'         => 'Stable release notes',
			'assets'       => array(
				array(
					'name'                 => 'god-seo.zip',
					'size'                 => 3800000,
					'browser_download_url' => 'https://github.com/hami9/GOD-Plugin/releases/download/v9.8.0/god-seo.zip',
				),
				array(
					'name'                 => 'god-seo.zip.sha256',
					'size'                 => 80,
					'browser_download_url' => 'https://github.com/hami9/GOD-Plugin/releases/download/v9.8.0/god-seo.zip.sha256',
				),
			),
		),
	);

	$parsed = God_Seo_Github_Updater::parse_releases_payload( $raw, 'hami9/GOD-Plugin' );
	god_assert_same( 2, count( $parsed ), 'Draft release excluded from parsed list' );

	$stable = God_Seo_Github_Updater::select_latest_release( $parsed, 'stable' );
	god_assert_same( '9.8.0', $stable['version'], 'Stable channel picks newest non-prerelease' );
	god_assert_same( 'https://github.com/hami9/GOD-Plugin/releases/download/v9.8.0/god-seo.zip', $stable['package_url'], 'Prefers official god-seo.zip asset' );
	god_assert_same( 'https://github.com/hami9/GOD-Plugin/releases/download/v9.8.0/god-seo.zip.sha256', $stable['sha256_url'], 'Captures official SHA-256 asset URL' );

	$pre = God_Seo_Github_Updater::select_latest_release( $parsed, 'prerelease' );
	god_assert_same( '9.9.0-beta.1', $pre['version'], 'Prerelease channel includes newer beta' );
	god_assert_same( 'https://api.github.com/repos/hami9/GOD-Plugin/zipball/v9.9.0-beta.1', $pre['package_url'], 'Falls back to zipball_url when no ZIP asset' );

	// SHA-256 parser & package URL ownership guard.
	$sha = str_repeat( 'a', 64 );
	god_assert_same( $sha, God_Seo_Github_Updater::extract_sha256_from_manifest( strtoupper( $sha ) . "  god-seo.zip\n" ), 'Extracts lowercase 64-hex SHA-256 cleanly' );
	god_assert( God_Seo_Github_Updater::is_own_github_package( 'https://github.com/hami9/GOD-Plugin/releases/download/v9.8.0/god-seo.zip', 'hami9/GOD-Plugin' ), 'Accepts official repo release asset URL' );
	god_assert( ! God_Seo_Github_Updater::is_own_github_package( 'https://evil.example/hami9/GOD-Plugin/releases/download/v9.8.0/god-seo.zip', 'hami9/GOD-Plugin' ), 'Rejects foreign package host' );

	// Transient injection + plugins_api modal + auto_update filter + REST updates report.
	set_transient(
		God_Seo_Github_Updater::CACHE_KEY,
		array(
			'ok'         => true,
			'checked_at' => time(),
			'repo'       => 'hami9/GOD-Plugin',
			'releases'   => $parsed,
			'latest'     => $stable,
			'error'      => '',
		),
		60
	);

	$tr          = new stdClass();
	$tr->checked = array( GOD_SEO_BASENAME => GOD_SEO_VERSION );
	$tr          = God_Seo_Github_Updater::inject_update_transient( $tr );
	god_assert( isset( $tr->response[ GOD_SEO_BASENAME ] ) && '9.8.0' === $tr->response[ GOD_SEO_BASENAME ]->new_version, 'Newer GitHub version injected into WP update_plugins transient' );

	$modal = God_Seo_Github_Updater::filter_plugin_info( false, 'plugin_information', (object) array( 'slug' => dirname( GOD_SEO_BASENAME ) ) );
	god_assert( is_object( $modal ) && '9.8.0' === $modal->version && false !== strpos( $modal->sections['changelog'], 'Stable release notes' ), 'plugins_api returns formatted changelog modal' );

	god_assert( true === God_Seo_Github_Updater::filter_auto_update( false, (object) array( 'plugin' => GOD_SEO_BASENAME ) ), 'auto_update_plugin honors updater setting' );

	// REST capability gate & Updates report payload.
	god_as_user( 'editor' );
	god_assert_same( 403, god_rest( 'GET', '/god-seo/v1/growth/report/updates' )->get_status(), 'Editor denied Updates report' );

	god_as_user( 'administrator' );
	$rep_res = god_rest( 'GET', '/god-seo/v1/growth/report/updates' );
	$rep_d   = $rep_res->get_data();
	$rep_js  = wp_json_encode( $rep_d, JSON_UNESCAPED_UNICODE );
	god_assert_same( 200, $rep_res->get_status(), 'Admin loads Updates report' );
	god_assert( false !== strpos( $rep_js, 'بروزرسانی خودکار به نسخه v9.8.0' ), 'Updates page renders 1-click update button for newer release' );
	god_assert( false === strpos( $rep_js, 'ghp_TestSecretToken12345' ), 'Stored token is never leaked into report payload' );

	// WordPress.org readme.txt matches GOD_SEO_VERSION.
	$readme_path = GOD_SEO_PATH . 'readme.txt';
	god_assert( file_exists( $readme_path ), 'WordPress.org readme.txt exists' );
	god_assert( false !== strpos( (string) file_get_contents( $readme_path ), 'Stable tag: ' . GOD_SEO_VERSION ), 'readme.txt Stable tag matches GOD_SEO_VERSION' );

	// Cleanup.
	delete_transient( God_Seo_Github_Updater::CACHE_KEY );
	if ( null === $orig ) {
		delete_option( God_Seo_Github_Updater::OPTION_KEY );
	} else {
		update_option( God_Seo_Github_Updater::OPTION_KEY, $orig, false );
	}
} );
