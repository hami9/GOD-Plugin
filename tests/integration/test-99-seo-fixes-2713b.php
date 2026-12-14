<?php

// SEO fixes of v2.7.13, part 2: inline redirects, URL comparison, sitemap routes, Google sync.
// Uses the HTTP and option helpers of test-99-seo-fixes-2713.php.

function god_t_2713_rule( $source ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}god_seo_redirections WHERE source_url = %s AND match_type = 'exact'", $source ), ARRAY_A );
}

function god_t_2713_drop_rules( $sources ) {
	global $wpdb;
	foreach ( $sources as $source ) {
		$wpdb->delete( $wpdb->prefix . 'god_seo_redirections', array( 'source_url' => $source ) );
	}
	God_Seo_Redirections::flush_rules_cache();
}

/* ---------- 4. Inline redirect ---------- */

god_test( '2713 redirect: unticking the inline redirect stops it, ticking it again restarts it', function () {
	$id  = wp_insert_post( array( 'post_title' => 'Inline redirect', 'post_name' => 'inline-redirect-2713', 'post_status' => 'publish' ) );
	$src = '/inline-redirect-2713/';
	$on  = array( 'god_seo_redirect_enable' => '1', 'god_seo_redirect_type' => '301', 'god_seo_redirect_url' => home_url( '/inline-target/' ) );
	$off = array_diff_key( $on, array( 'god_seo_redirect_enable' => 1 ) );
	delete_option( 'rewrite_rules' );
	try {
		god_t_metabox_save( $id, $on );
		god_assert_same( 'active', god_t_2713_rule( $src )['status'], 'ticked' );
		god_assert_same( 301, god_t_2713_get( $src )[0], 'the URL redirects' );
		god_t_metabox_save( $id, $off );
		god_assert( 'active' !== god_t_2713_rule( $src )['status'], 'unticked: rule no longer active' );
		god_assert_same( 200, god_t_2713_get( $src )[0], 'the page opens again' );
		god_t_metabox_save( $id, $on );
		god_assert_same( 'active', god_t_2713_rule( $src )['status'], 'ticked again' );
		god_t_metabox_save( $id, array_merge( $on, array( 'god_seo_redirect_url' => '' ) ) );
		god_assert( 'active' !== god_t_2713_rule( $src )['status'], 'ticked with no destination: rule no longer active' );
	} finally {
		god_t_2713_drop_rules( array( $src ) );
		wp_delete_post( $id, true );
	}
} );

god_test( '2713 redirect: a rule saved by an older version is recognised when the box is unticked', function () {
	$id  = wp_insert_post( array( 'post_title' => 'Legacy inline', 'post_name' => 'legacy-inline-2713', 'post_status' => 'publish' ) );
	$src = '/legacy-inline-2713/';
	$on  = array( 'god_seo_redirect_enable' => '1', 'god_seo_redirect_type' => '302', 'god_seo_redirect_url' => home_url( '/legacy-target/' ) );
	$off = array_diff_key( $on, array( 'god_seo_redirect_enable' => 1 ) );
	try {
		foreach ( array( 'unticked right away' => array( $off ), 'saved once, then unticked' => array( $on, $off ) ) as $label => $saves ) {
			// State left by 2.7.12: meta plus a rule, no link between them.
			foreach ( array_keys( (array) get_post_meta( $id ) ) as $key ) {
				delete_post_meta( $id, $key );
			}
			update_post_meta( $id, '_god_seo_redirect_enable', 1 );
			update_post_meta( $id, '_god_seo_redirect_type', 302 );
			update_post_meta( $id, '_god_seo_redirect_url', home_url( '/legacy-target/' ) );
			God_Seo_Redirections::create_redirect( $src, home_url( '/legacy-target/' ), 302 );
			foreach ( $saves as $fields ) {
				god_t_metabox_save( $id, $fields );
			}
			god_assert( 'active' !== god_t_2713_rule( $src )['status'], $label );
		}
	} finally {
		god_t_2713_drop_rules( array( $src ) );
		wp_delete_post( $id, true );
	}
} );

god_test( '2713 redirect: a percent-encoded Persian destination is kept and recognised', function () {
	$id   = wp_insert_post( array( 'post_title' => 'Encoded inline', 'post_name' => 'encoded-inline-2713', 'post_status' => 'publish' ) );
	$src  = '/encoded-inline-2713/';
	$dest = home_url( '/%D9%82%D8%A7%D8%A8/' );
	$on   = array( 'god_seo_redirect_enable' => '1', 'god_seo_redirect_type' => '301', 'god_seo_redirect_url' => $dest );
	$off  = array_diff_key( $on, array( 'god_seo_redirect_enable' => 1 ) );
	$box  = function () use ( $id ) {
		$html = god_capture( function () use ( $id ) {
			( new ReflectionClass( 'God_Seo_Metabox' ) )->newInstanceWithoutConstructor()->render_metabox( get_post( $id ) );
		} );
		return preg_match( '/name="god_seo_redirect_url" value="([^"]*)"/', $html, $m ) ? $m[1] : null;
	};
	try {
		god_t_metabox_save( $id, $on );
		god_assert_same( $dest, get_post_meta( $id, '_god_seo_redirect_url', true ), 'saved as typed' );
		god_t_metabox_save( $id, $off );
		god_assert( 'active' !== god_t_2713_rule( $src )['status'], 'unticked' );

		// 2.7.12 removed the percent codes from the meta, the rule itself was right.
		delete_post_meta( $id, '_god_seo_redirect_rule' );
		update_post_meta( $id, '_god_seo_redirect_enable', 1 );
		update_post_meta( $id, '_god_seo_redirect_url', sanitize_textarea_field( $dest ) );
		God_Seo_Redirections::create_redirect( $src, $dest, 301 );
		god_assert_same( $dest, $box(), 'the box shows the destination of the rule, not the damaged copy' );
		god_t_metabox_save( $id, $off );
		god_assert( 'active' !== god_t_2713_rule( $src )['status'], 'legacy rule with a Persian destination unticked' );
	} finally {
		god_t_2713_drop_rules( array( $src ) );
		wp_delete_post( $id, true );
	}
} );

god_test( '2713 redirect: the box never switches off a rule the user made or changed', function () {
	$id  = wp_insert_post( array( 'post_title' => 'User rule', 'post_name' => 'user-rule-2713', 'post_status' => 'publish' ) );
	$src = '/user-rule-2713/';
	$on  = array( 'god_seo_redirect_enable' => '1', 'god_seo_redirect_type' => '301', 'god_seo_redirect_url' => home_url( '/box-target/' ) );
	$off = array_diff_key( $on, array( 'god_seo_redirect_enable' => 1 ) );
	try {
		// Made by hand, the box was never ticked.
		God_Seo_Redirections::create_redirect( $src, home_url( '/box-target/' ), 301 );
		god_t_metabox_save( $id, $off );
		god_assert_same( 'active', god_t_2713_rule( $src )['status'], 'manual rule survives a plain save' );

		// Made by hand, then the box was ticked with the same data and unticked.
		god_t_metabox_save( $id, $on );
		god_t_metabox_save( $id, $on );
		god_t_metabox_save( $id, $off );
		god_assert_same( 'active', god_t_2713_rule( $src )['status'], 'identical manual rule survives' );
		god_t_2713_drop_rules( array( $src ) );

		// Made by the box, then changed by hand on the Redirections page.
		god_t_metabox_save( $id, $on );
		God_Seo_Redirections::create_redirect( $src, home_url( '/hand-target/' ), 301 );
		god_t_metabox_save( $id, $off );
		god_assert_same( 'active', god_t_2713_rule( $src )['status'], 'rule changed by hand survives' );
	} finally {
		god_t_2713_drop_rules( array( $src ) );
		wp_delete_post( $id, true );
	}
} );

god_test( '2713 redirect: a draft never creates or switches off a rule of the homepage', function () {
	$id = wp_insert_post( array( 'post_title' => 'Draft inline', 'post_status' => 'draft' ) );
	$on = array( 'god_seo_redirect_enable' => '1', 'god_seo_redirect_type' => '301', 'god_seo_redirect_url' => home_url( '/draft-target/' ) );
	try {
		god_t_metabox_save( $id, $on );
		god_assert_same( null, god_t_2713_rule( '/' ), 'ticking the box on a draft does not redirect the homepage' );

		// Same data in an old draft and in a rule the user made for the homepage.
		delete_post_meta( $id, '_god_seo_redirect_rule' );
		God_Seo_Redirections::create_redirect( '/', home_url( '/draft-target/' ), 301 );
		god_t_metabox_save( $id, array_diff_key( $on, array( 'god_seo_redirect_enable' => 1 ) ) );
		god_assert_same( 'active', god_t_2713_rule( '/' )['status'], 'homepage rule survives' );
	} finally {
		god_t_2713_drop_rules( array( '/' ) );
		wp_delete_post( $id, true );
	}
} );

god_test( '2713 redirect: turning a post into a draft keeps the redirect of its old address', function () {
	$id  = wp_insert_post( array( 'post_title' => 'To draft', 'post_name' => 'to-draft-2713', 'post_status' => 'publish' ) );
	$src = '/to-draft-2713/';
	$on  = array( 'god_seo_redirect_enable' => '1', 'god_seo_redirect_type' => '301', 'god_seo_redirect_url' => home_url( '/draft-target/' ) );
	$off = array_diff_key( $on, array( 'god_seo_redirect_enable' => 1 ) );
	try {
		god_t_metabox_save( $id, $on );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		god_t_metabox_save( $id, $on );
		god_assert_same( 'active', god_t_2713_rule( $src )['status'], 'still ticked: still redirects' );
		god_t_metabox_save( $id, $off );
		god_assert( 'active' !== god_t_2713_rule( $src )['status'], 'unticked as a draft: rule off' );
	} finally {
		god_t_2713_drop_rules( array( $src, '/' ) );
		wp_delete_post( $id, true );
	}
} );

god_test( '2713 redirect: every kind of rule answers real requests as before', function () {
	$old  = '/2713-old/';
	$all  = array( $old, '/2713-gone/', '/2713-law/', '^/2713-shop/(\\d+)$', '/2713-blog', '/2713-later/', '2713-self' );
	$post = wp_insert_post( array( 'post_title' => 'Self', 'post_name' => '2713-self', 'post_status' => 'publish' ) );
	delete_option( 'rewrite_rules' );
	try {
		God_Seo_Redirections::create_redirect( $old, '/2713-new/', 302 );
		God_Seo_Redirections::create_redirect( '/2713-gone/', '', 410 );
		God_Seo_Redirections::create_redirect( '/2713-law/', '', 451 );
		God_Seo_Redirections::create_redirect( '^/2713-shop/(\\d+)$', '/product/$1/', 301, 'regex' );
		God_Seo_Redirections::create_redirect( '/2713-blog', '/magazine/', 301, 'starts_with' );
		God_Seo_Redirections::create_redirect( '2713-self', home_url( '/2713-self/' ), 301, 'contains' );
		$later = God_Seo_Redirections::create_redirect( '/2713-later/', '/x/', 301 );
		update_option( 'god_seo_redirect_schedules', array( $later => array( 'from' => '2099-01-01', 'until' => '' ) ) );

		$expect = array(
			$old                => array( 302, home_url( '/2713-new/' ) ),
			'/2713-gone/'       => array( 410, '' ),
			'/2713-law/'        => array( 451, '' ),
			'/2713-shop/42/'    => array( 301, home_url( '/product/42/' ) ),
			'/2713-blog/post/'  => array( 301, home_url( '/magazine/' ) ),
			'/2713-self/'       => array( 200, '' ),
			'/2713-later/'      => array( 404, '' ),
		);
		$got    = array();
		foreach ( array_keys( $expect ) as $path ) {
			$got[ $path ] = array_slice( god_t_2713_get( $path ), 0, 2 );
		}
		god_assert_same( $expect, $got );
		god_assert_same( '1', (string) god_t_2713_rule( $old )['hits'], 'the visit is counted once' );
	} finally {
		delete_option( 'god_seo_redirect_schedules' );
		god_t_2713_drop_rules( $all );
		wp_delete_post( $post, true );
	}
} );

god_test( '2713 redirect: a post whose own URL redirects is not in the sitemap', function () {
	$id  = wp_insert_post( array( 'post_title' => 'رئیس سایت', 'post_status' => 'publish' ) );
	$src = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
	$all = array( $src, rawurldecode( $src ), '/elsewhere-2713/', trim( rawurldecode( $src ), '/' ) );
	$in  = function () use ( $id ) {
		return God_Seo_Ownership::post_in_sitemap( $id );
	};
	try {
		god_assert_same( true, $in(), 'listed without a rule' );
		God_Seo_Redirections::create_redirect( '/elsewhere-2713/', home_url( '/x/' ), 301 );
		god_assert_same( true, $in(), 'other rules do not matter' );
		God_Seo_Redirections::create_redirect( rawurldecode( $src ), home_url( '/x/' ), 301 );
		god_assert_same( false, $in(), 'exact rule typed in Persian' );
		god_t_2713_drop_rules( $all );
		god_assert_same( true, $in(), 'listed again after the rule is deleted' );
		God_Seo_Redirections::create_redirect( $src, '', 410 );
		god_assert_same( false, $in(), '410 page' );
		god_t_2713_drop_rules( $all );
		$rid = God_Seo_Redirections::create_redirect( $src, home_url( '/x/' ), 301 );
		update_option( 'god_seo_redirect_schedules', array( $rid => array( 'from' => '2099-01-01', 'until' => '' ) ) );
		god_assert_same( true, $in(), 'a rule that has not started yet does not count' );
		delete_option( 'god_seo_redirect_schedules' );
		god_t_2713_drop_rules( $all );
		God_Seo_Redirections::create_redirect( trim( rawurldecode( $src ), '/' ), get_permalink( $id ), 301, 'contains' );
		god_assert_same( true, $in(), 'a rule that points back to the post itself is no redirect' );
	} finally {
		delete_option( 'god_seo_redirect_schedules' );
		god_t_2713_drop_rules( $all );
		wp_delete_post( $id, true );
	}
} );

/* ---------- 5. URL comparison ---------- */

god_test( '2713 same_url: letter case of percent codes and raw Persian do not make a different URL', function () {
	$raw   = 'https://example.com/مجله/قاب-گوشی/';
	$upper = 'https://example.com/%D9%85%D8%AC%D9%84%D9%87/%D9%82%D8%A7%D8%A8-%DA%AF%D9%88%D8%B4%DB%8C/';
	god_assert( God_Seo_Ownership::same_url( $upper, strtolower( $upper ) ), 'upper = lower' );
	god_assert( God_Seo_Ownership::same_url( $raw, $upper ), 'raw = upper' );
	god_assert( God_Seo_Ownership::same_url( $raw, strtolower( $upper ) ), 'raw = lower' );
	god_assert( ! God_Seo_Ownership::same_url( $raw, 'https://example.com/مجله/' ), 'other Persian URL differs' );
	god_assert( ! God_Seo_Ownership::same_url( 'https://example.com/a%2Fb', 'https://example.com/a/b' ), 'an encoded slash is not a slash' );
	god_assert( ! God_Seo_Ownership::same_url( 'https://example.com/Case', 'https://example.com/case' ), 'path letters keep their case' );
} );

god_test( '2713 same_url: a Persian post canonical to itself stays in the sitemap', function () {
	$id = wp_insert_post( array( 'post_title' => 'قاب کنونیکال', 'post_status' => 'publish' ) );
	try {
		foreach ( god_t_2713_path_variants( (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) ) as $kind => $path ) {
			god_t_metabox_save( $id, array( 'god_seo_canonical' => home_url( $path ) ) );
			god_assert( God_Seo_Ownership::same_url( home_url( $path ), get_post_meta( $id, '_god_seo_canonical', true ) ), $kind . ': saved canonical is the one typed' );
			god_assert_same( true, God_Seo_Ownership::post_in_sitemap( $id ), $kind );
		}
	} finally {
		wp_delete_post( $id, true );
	}
} );

/* ---------- 6. Sitemap routes ---------- */

god_test( '2713 sitemap: a disabled type is 404', function () {
	$fails = array();
	foreach ( array( 'include_pages' => 'page', 'include_posts' => 'post', 'include_categories' => 'category' ) as $key => $type ) {
		foreach ( array( 1 => 200, 0 => 404 ) as $on => $expected ) {
			god_t_2713_with_options(
				array( 'god_seo_sitemap' => array( $key => $on ) ),
				function () use ( $type, $on, $expected, &$fails ) {
					$got = god_t_2713_get( "/{$type}-sitemap.xml" )[0];
					if ( $expected !== $got ) {
						$fails[] = "{$type} enabled={$on}: {$got}";
					}
				}
			);
		}
	}
	god_assert_same( array(), $fails );
} );

god_test( '2713 sitemap: the last numbered page opens, a page past the end is 404', function () {
	$ids = array();
	for ( $i = 0; $i < 12; $i++ ) {
		$ids[] = wp_insert_post( array( 'post_title' => 'Sm page ' . $i, 'post_type' => 'page', 'post_status' => 'publish' ) );
	}
	$pages = (int) ceil( wp_count_posts( 'page' )->publish / 10 );
	try {
		god_t_2713_with_options(
			array( 'god_seo_sitemap' => array( 'include_pages' => 1, 'include_categories' => 1, 'items_per_page' => 10 ) ),
			function () use ( $pages ) {
				god_assert( $pages >= 2, 'more than one sitemap page' );
				$index = god_t_2713_get( '/sitemap_index.xml' );
				god_assert_same( 200, $index[0], 'index' );
				god_assert_contains( "/page{$pages}-sitemap.xml", $index[2], 'last page is in the index' );
				god_assert_same( 200, god_t_2713_get( "/page{$pages}-sitemap.xml" )[0], 'last page' );
				god_assert_same( 404, god_t_2713_get( '/page' . ( $pages + 1 ) . '-sitemap.xml' )[0], 'one past the end' );
				god_assert_same( 404, god_t_2713_get( '/page99-sitemap.xml' )[0], 'page 99' );
				god_assert_same( 404, god_t_2713_get( '/category99-sitemap.xml' )[0], 'category page 99' );
			}
		);
	} finally {
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}
} );

/* ---------- 7. Google sync ---------- */

/** Sync with canned answers; $answers maps a host to array( code, body ) or WP_Error. Returns array( result, stored config ). */
function god_t_2713_sync( $answers, $cfg = array() ) {
	$saved = get_option( God_Seo_Parity_Pro::OAUTH_OPTION );
	update_option(
		God_Seo_Parity_Pro::OAUTH_OPTION,
		array_merge(
			array(
				'client_id'       => 'cid',
				'client_secret'   => 'sec',
				'gsc_site_url'    => home_url( '/' ),
				'ga4_property_id' => '123',
				'access_token'    => 'tok',
				'refresh_token'   => 'ref',
				'expires_at'      => time() + 3600,
				'last_sync'       => '2026-01-01 00:00:00',
				'ga4_summary'     => array( 'active_users' => 7, 'sessions' => 8, 'page_views' => 9 ),
			),
			$cfg
		)
	);
	$resolve = function () {
		return array( '93.184.216.34' );
	};
	$stub    = function ( $pre, $args, $url ) use ( $answers ) {
		$a = $answers[ wp_parse_url( $url, PHP_URL_HOST ) ];
		return is_wp_error( $a ) ? $a : array( 'headers' => array(), 'body' => is_string( $a[1] ) ? $a[1] : wp_json_encode( $a[1] ), 'response' => array( 'code' => $a[0], 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	add_filter( 'god_seo_http_policy_resolve', $resolve );
	add_filter( 'pre_http_request', $stub, 10, 3 );
	try {
		$res = God_Seo_Parity_Pro::sync_google_search_console_and_ga4( 28 );
		return array( $res, get_option( God_Seo_Parity_Pro::OAUTH_OPTION ) );
	} finally {
		remove_filter( 'god_seo_http_policy_resolve', $resolve );
		remove_filter( 'pre_http_request', $stub, 10 );
		if ( false === $saved ) {
			delete_option( God_Seo_Parity_Pro::OAUTH_OPTION );
		} else {
			update_option( God_Seo_Parity_Pro::OAUTH_OPTION, $saved );
		}
	}
}

/** Canned Google answers. */
function god_t_2713_google( $which ) {
	$all = array(
		'gsc_ok' => array( 200, array( 'responseAggregationType' => 'byPage' ) ),
		'ga4_ok' => array( 200, array( 'rows' => array( array( 'metricValues' => array( array( 'value' => '1' ), array( 'value' => '2' ), array( 'value' => '3' ) ) ) ) ) ),
		'denied' => array( 403, array( 'error' => array( 'code' => 403, 'message' => 'User does not have sufficient permission.', 'status' => 'PERMISSION_DENIED' ) ) ),
		'broken' => array( 502, '<html>Bad gateway</html>' ),
	);
	return $all[ $which ];
}

god_test( '2713 google: when Google refuses, the sync fails with its message and keeps the saved numbers', function () {
	list( $res, $cfg ) = god_t_2713_sync( array( 'www.googleapis.com' => god_t_2713_google( 'denied' ), 'analyticsdata.googleapis.com' => god_t_2713_google( 'denied' ) ) );
	god_assert_same( false, $res['ok'] );
	god_assert_contains( 'User does not have sufficient permission.', $res['message'] );
	god_assert_not_contains( 'موفقیت', $res['message'] );
	god_assert_same( array( 'active_users' => 7, 'sessions' => 8, 'page_views' => 9 ), $cfg['ga4_summary'], 'GA4 summary kept' );
	god_assert_same( '2026-01-01 00:00:00', $cfg['last_sync'], 'last sync time kept' );
} );

god_test( '2713 google: when only one service fails, that one is named and the other one is saved', function () {
	list( $res, $cfg ) = god_t_2713_sync( array( 'www.googleapis.com' => god_t_2713_google( 'gsc_ok' ), 'analyticsdata.googleapis.com' => god_t_2713_google( 'denied' ) ) );
	god_assert_same( false, $res['ok'], 'GA4 failed' );
	god_assert_contains( 'GA4', $res['message'] );
	god_assert_same( 7, $cfg['ga4_summary']['active_users'], 'GA4 summary kept' );

	list( $res, $cfg ) = god_t_2713_sync( array( 'www.googleapis.com' => new WP_Error( 'http', 'cURL timeout 28' ), 'analyticsdata.googleapis.com' => god_t_2713_google( 'ga4_ok' ) ) );
	god_assert_same( false, $res['ok'], 'Search Console failed' );
	god_assert_contains( 'cURL timeout 28', $res['message'] );
	god_assert_same( 1, $cfg['ga4_summary']['active_users'], 'GA4 numbers that did arrive are saved' );

	list( $res ) = god_t_2713_sync( array( 'www.googleapis.com' => god_t_2713_google( 'broken' ), 'analyticsdata.googleapis.com' => god_t_2713_google( 'ga4_ok' ) ) );
	god_assert_same( false, $res['ok'], 'error without JSON' );
	god_assert_contains( '502', $res['message'] );
} );

god_test( '2713 google: a sync without errors still succeeds, also with no Search Console rows', function () {
	list( $res, $cfg ) = god_t_2713_sync( array( 'www.googleapis.com' => god_t_2713_google( 'gsc_ok' ), 'analyticsdata.googleapis.com' => god_t_2713_google( 'ga4_ok' ) ) );
	god_assert_same( true, $res['ok'] );
	god_assert_same( array( 'active_users' => 1, 'sessions' => 2, 'page_views' => 3 ), $cfg['ga4_summary'] );
	god_assert( '2026-01-01 00:00:00' !== $cfg['last_sync'], 'last sync updated' );
} );

god_test( '2713 google: an expired connection shows the answer of Google', function () {
	list( $res, $cfg ) = god_t_2713_sync(
		array( 'oauth2.googleapis.com' => array( 400, array( 'error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.' ) ) ),
		array( 'expires_at' => time() - 10 )
	);
	god_assert_same( false, $res['ok'] );
	god_assert_contains( 'Token has been expired or revoked.', $res['message'] );
	god_assert_same( 7, $cfg['ga4_summary']['active_users'], 'GA4 summary kept' );
} );
