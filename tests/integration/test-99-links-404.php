<?php

// 2.7.10: the link audit finishes and reports real results; the 404 monitor shows real errors, not noise.

/** Answer outgoing HTTP from a map (url => code|WP_Error); records the requests. Returns a cleanup callable. */
function god_links_mock_http( $map, &$seen ) {
	$seen = array();
	$cb   = function ( $pre, $args, $url ) use ( $map, &$seen ) {
		$seen[] = array( 'url' => $url, 'method' => $args['method'], 'token' => isset( $args['headers']['X-God-Seo-Audit'] ) ? $args['headers']['X-God-Seo-Audit'] : '' );
		$key    = $args['method'] . ' ' . $url;
		$res    = array_key_exists( $key, $map ) ? $map[ $key ] : ( array_key_exists( $url, $map ) ? $map[ $url ] : 200 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => $res, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	$dns  = function () {
		return array( '93.184.216.34' );
	};
	add_filter( 'pre_http_request', $cb, 10, 3 );
	add_filter( 'god_seo_http_policy_resolve', $dns );
	return function () use ( $cb, $dns ) {
		remove_filter( 'pre_http_request', $cb, 10 );
		remove_filter( 'god_seo_http_policy_resolve', $dns );
	};
}

/** Run $fn( $post_id, $table ) with only one published post carrying $content in the links table. */
function god_links_with_post( $content, $fn ) {
	global $wpdb;
	$table = $wpdb->prefix . 'god_seo_links';
	$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore
	delete_option( 'god_seo_link_scan_cursor' );
	$id = wp_insert_post( array( 'post_title' => 'Link audit', 'post_status' => 'publish', 'post_type' => 'post', 'post_content' => $content ) );
	try {
		$fn( $id, $table );
	} finally {
		wp_delete_post( $id, true );
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore
		delete_option( 'god_seo_link_scan_cursor' );
		delete_option( 'god_seo_link_audit_started' );
	}
}

function god_links_status( $url ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}god_seo_links WHERE url = %s LIMIT 1", $url ), ARRAY_A );
}

god_test( 'Links: saving a post again keeps earlier check results and the safe mark', function () {
	$content = '<a href="https://ext.example/dead">a</a> <a href="https://ext.example/ok">b</a>';
	god_links_with_post( $content, function ( $id, $table ) {
		global $wpdb;
		$wpdb->update( $table, array( 'status_code' => 404, 'checked_at' => '2026-01-01 00:00:00' ), array( 'url' => 'https://ext.example/dead' ) );
		$wpdb->update( $table, array( 'status_code' => 200, 'checked_at' => '2026-01-01 00:00:00', 'is_safe' => 1 ), array( 'url' => 'https://ext.example/ok' ) );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'Link audit 2' ) );
		god_assert_same( '404', god_links_status( 'https://ext.example/dead' )['status_code'], 'broken verdict kept' );
		god_assert_same( '1', god_links_status( 'https://ext.example/ok' )['is_safe'], 'safe mark kept' );
	} );
} );

god_test( 'Links: audit finishes over several batches and checks each address once', function () {
	$content = '';
	for ( $i = 1; $i <= 7; $i++ ) {
		$content .= '<a href="https://ext.example/p' . $i . '">x</a><a href="https://ext.example/p' . $i . '">y</a>';
	}
	god_links_with_post( $content, function () {
		$undo = god_links_mock_http( array( 'https://ext.example/p3' => 404 ), $seen );
		try {
			$res   = God_Seo_Link_Genius::crawl_and_audit_all( 3 );
			$calls = 1;
			god_assert_same( false, $res['done'], 'first batch is not the end' );
			while ( ! $res['done'] && $calls < 10 ) {
				$res = God_Seo_Link_Genius::crawl_and_audit_all( 3, true );
				$calls++;
			}
			god_assert_same( true, $res['done'], 'audit reaches the end' );
			$dash = God_Seo_Link_Genius::get_link_audit_dashboard();
			god_assert_same( 0, $dash['unchecked'] );
			god_assert_same( 100, $dash['progress_pct'] );
			god_assert_same( true, $dash['complete'] );
			god_assert_same( 2, $dash['broken'], 'both links to the dead page' );
			$heads = array_filter( $seen, function ( $s ) { return 'HEAD' === $s['method'] && false !== strpos( $s['url'], 'ext.example' ); } ); // WordPress' own sample page has a link too.
			god_assert_same( 7, count( $heads ), 'one HEAD per unique address' );
		} finally {
			$undo();
		}
	} );
} );

god_test( 'Links: a new audit run re-checks old results', function () {
	god_links_with_post( '<a href="https://ext.example/fixed">x</a>', function ( $id, $table ) {
		global $wpdb;
		$wpdb->update( $table, array( 'status_code' => 404, 'checked_at' => '2026-01-01 00:00:00' ), array( 'post_id' => $id ) );
		$undo = god_links_mock_http( array(), $seen );
		try {
			God_Seo_Link_Genius::crawl_and_audit_all( 10 );
			god_assert_same( '200', god_links_status( 'https://ext.example/fixed' )['status_code'] );
		} finally {
			$undo();
		}
	} );
} );

god_test( 'Links: timeouts and bot-blocked pages are "no answer", not broken and not healthy', function () {
	$content = '<a href="https://ext.example/slow">a</a><a href="https://ext.example/wall">b</a><a href="https://ext.example/nohead">c</a><a href="https://ext.example/gone">d</a><a href="//ext.example/noscheme">e</a>';
	god_links_with_post( $content, function () {
		$undo = god_links_mock_http(
			array(
				'https://ext.example/slow'        => new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ),
				'https://ext.example/wall'        => 403,
				'HEAD https://ext.example/nohead' => 405,
				'GET https://ext.example/nohead'  => 200,
				'https://ext.example/gone'        => 410,
			),
			$seen
		);
		try {
			$res = God_Seo_Link_Genius::crawl_and_audit_all( 10 );
			god_assert_same( true, $res['done'], 'a dead host does not keep the audit open' );
			$dash = God_Seo_Link_Genius::get_link_audit_dashboard();
			god_assert_same( 1, $dash['broken'], 'only the 410 is broken' );
			god_assert_same( 2, $dash['no_answer'], 'timeout + 403' );
			god_assert_same( '200', god_links_status( 'https://ext.example/nohead' )['status_code'], '405 to HEAD was retried with GET' );
			god_assert_same( '403', god_links_status( 'https://ext.example/wall' )['status_code'], 'the real code is kept' );
			god_assert_same( '200', god_links_status( '//ext.example/noscheme' )['status_code'], 'protocol-relative link is checked' );
			god_assert_same( 0, $dash['unchecked'] );
		} finally {
			$undo();
		}
	} );
} );

god_test( 'Links: editing a link does not declare the new address healthy unseen', function () {
	god_links_with_post( '<a href="https://ext.example/old">x</a>', function () {
		$row = god_links_status( 'https://ext.example/old' );
		$res = God_Seo_Link_Genius::mutate_single_link( 'edit_link', (int) $row['id'], 'https://ext.example/new' );
		god_assert_same( true, $res['success'] );
		$new = god_links_status( 'https://ext.example/new' );
		god_assert_same( '0', $new['status_code'] );
		god_assert_same( null, $new['checked_at'] );
	} );
} );

god_test( 'Links: the REST audit tells the browser when to stop and the page shows the true state', function () {
	god_as_user( 'administrator' );
	god_links_with_post( '<a href="https://ext.example/a">x</a>', function () {
		$html = god_capture( function () { ( new God_Seo_Admin() )->render_admin_app(); } );
		god_assert_not_contains( 'Link Status Audit Complete', $html, 'unfinished audit is not called complete' );
		$undo = god_links_mock_http( array(), $seen );
		try {
			$data = god_rest( 'POST', '/god-seo/v1/auto-links', array( 'sub_action' => 'crawl_and_audit' ) )->get_data();
			god_assert_same( true, $data['data']['done'] );
			god_assert_same( 0, $data['data']['remaining'] );
		} finally {
			$undo();
		}
	} );
} );

/** Run $fn with an emptied 404 log. */
function god_404_clean( $fn ) {
	global $wpdb;
	$table = $wpdb->prefix . 'god_seo_404_logs';
	$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore
	try {
		$fn( $table );
	} finally {
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore
	}
}

/** Simulate one frontend 404 hit. */
function god_404_hit( $uri, $referer = '', $audit_token = '' ) {
	global $wp_query;
	$keep_q = $wp_query;
	$keep_s = $_SERVER;
	$wp_query = new WP_Query();
	$wp_query->set_404();
	$_SERVER['REQUEST_URI']     = $uri;
	$_SERVER['HTTP_REFERER']    = $referer;
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
	if ( '' !== $audit_token ) {
		$_SERVER['HTTP_X_GOD_SEO_AUDIT'] = $audit_token;
	}
	try {
		( new God_Seo_Monitor_404() )->log_404_request();
	} finally {
		$wp_query = $keep_q;
		$_SERVER  = $keep_s;
	}
}

god_test( '404: source maps with a version query and our own link checker are not logged', function () {
	god_404_clean( function ( $table ) {
		global $wpdb;
		god_404_hit( '/wp-includes/js/jquery/jquery.min.js.map?ver=3.7.1' );
		god_404_hit( '/favicon.ico?v=2' );
		god_404_hit( '/dead-link', '', God_Seo_Link_Genius::audit_token() );
		god_404_hit( '/forged', '', 'guess' );
		god_404_hit( '/contact-us' );
		god_404_hit( '/page?file=x.map' );
		god_assert_same( array( '/forged', '/contact-us', '/page?file=x.map' ), $wpdb->get_col( "SELECT uri FROM {$table} ORDER BY id" ) ); // phpcs:ignore
	} );
} );

god_test( '404: a later hit without referrer keeps the known source page', function () {
	god_404_clean( function ( $table ) {
		global $wpdb;
		god_404_hit( '/contact-us', home_url( '/about/' ) );
		god_404_hit( '/contact-us' );
		$row = $wpdb->get_row( "SELECT hits, referer FROM {$table}", ARRAY_A ); // phpcs:ignore
		god_assert_same( '2', $row['hits'] );
		god_assert_same( home_url( '/about/' ), $row['referer'] );
	} );
} );

/** Insert log rows: uri => array( hits, referer ). */
function god_404_seed( $table, $rows ) {
	global $wpdb;
	foreach ( $rows as $uri => $r ) {
		$wpdb->insert( $table, array( 'uri' => $uri, 'hits' => $r[0], 'referer' => $r[1], 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'accessed_at' => gmdate( 'Y-m-d H:i:s' ) ) );
	}
}

god_test( '404: scanner probes are split from real errors unless one of our pages links to them', function () {
	god_404_clean( function ( $table ) {
		god_404_seed( $table, array(
			'/contact-us'           => array( 152, '' ),
			'/backup'               => array( 3, '' ),
			'/old-site/'            => array( 1, '' ),
			'/2019'                 => array( 1, '' ),
			'/.env'                 => array( 1, '' ),
			'/test'                 => array( 1, home_url( '/about/' ) ),
			'/backup-charger'       => array( 1, '' ),
			'/a.js.map?ver=1'       => array( 1, '' ),
		) );
		$real = God_Seo_Monitor_404::query_logs( array( 'view' => 'real', 'sort' => 'hits' ) );
		god_assert_same( array( '/contact-us', '/test', '/backup-charger' ), array_values( array_intersect( array( '/contact-us', '/test', '/backup-charger' ), wp_list_pluck( $real['rows'], 'uri' ) ) ) );
		god_assert_same( 3, $real['total'] );
		god_assert_same( '/contact-us', $real['rows'][0]['uri'], 'most hits first' );
		god_assert_same( array( 'real' => 3, 'bot' => 4 ), $real['counts'], 'static noise is in neither' );
	} );
} );

god_test( '404: the log is paged', function () {
	god_404_clean( function ( $table ) {
		$rows = array();
		for ( $i = 1; $i <= 60; $i++ ) {
			$rows[ '/missing-' . $i ] = array( $i, '' );
		}
		god_404_seed( $table, $rows );
		$p2 = God_Seo_Monitor_404::query_logs( array( 'sort' => 'hits', 'page' => 2, 'per_page' => 50 ) );
		god_assert_same( 10, count( $p2['rows'] ) );
		god_assert_same( '/missing-10', $p2['rows'][0]['uri'] );
		god_assert_same( 2, $p2['pages'] );
		god_assert_same( 2, God_Seo_Monitor_404::query_logs( array( 'page' => 99 ) )['page'], 'page is clamped' );
	} );
} );

god_test( '404: the admin table has source page, sorting and paging', function () {
	god_as_user( 'administrator' );
	god_404_clean( function ( $table ) {
		$rows = array( '/backup' => array( 9, '' ), '/contact-us' => array( 152, home_url( '/about/' ) ) );
		for ( $i = 1; $i <= 60; $i++ ) {
			$rows[ '/missing-' . $i ] = array( 1, '' );
		}
		god_404_seed( $table, $rows );
		$keep = $_GET;
		$_GET = array( 'page' => 'god-seo', 'tab' => 'links-redirects', 'focus' => 'god-seo-card-404-monitor', 'm404_sort' => 'hits' );
		try {
			$html = god_capture( function () { ( new God_Seo_Admin() )->render_admin_app(); } );
		} finally {
			$_GET = $keep;
		}
		$card = substr( $html, strpos( $html, 'id="god-seo-card-404-monitor"' ), 60000 );
		god_assert_contains( esc_url( home_url( '/about/' ) ), $card, 'referrer shown' );
		god_assert_contains( 'm404_paged=2', $card, 'next page link' );
		god_assert_contains( 'm404_view=bot', $card, 'scanner view link' );
		god_assert_not_contains( 'data-uri="/backup"', $card, 'probe hidden from the default view' );
	} );
} );

god_test( '404: site audit and crawl-error counts ignore noise', function () {
	god_404_clean( function ( $table ) {
		god_404_seed( $table, array( '/contact-us' => array( 5, '' ), '/backup' => array( 1, '' ), '/x.js.map?ver=1' => array( 1, '' ) ) );
		god_assert_contains( 'تعداد 1 آدرس دارای خطای ۴۰۴', wp_json_encode( God_Seo_Analysis::run_site_audit(), JSON_UNESCAPED_UNICODE ) );
		god_assert_same( 1, God_Seo_Growth_Strategy::signals()['n404_7d'] );
		$json = wp_json_encode( God_Seo_Growth_Audits::report_crawl_errors(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		god_assert_contains( '/contact-us', $json );
		god_assert_not_contains( '/backup', $json );
	} );
} );

god_test( '404: cleanup removes source-map rows logged by older versions', function () {
	god_404_clean( function ( $table ) {
		global $wpdb;
		god_404_seed( $table, array( '/a.min.js.map?ver=1' => array( 1, '' ), '/b.map' => array( 1, '' ), '/contact-us' => array( 1, '' ), '/page?file=x.map' => array( 1, '' ) ) );
		God_Seo_Monitor_404::prune_noise();
		god_assert_same( array( '/contact-us', '/page?file=x.map' ), $wpdb->get_col( "SELECT uri FROM {$table} ORDER BY id" ) ); // phpcs:ignore
	} );
} );

god_test( '404: our own link checker never gets this server banned as a scanner', function () {
	god_as_user( '' );
	$memo = new ReflectionProperty( 'God_Seo_Security_Loader', 'resolved_ip' ); // The IP is remembered per request.
	$memo->setAccessible( true );
	$count = function ( $token ) use ( $memo ) {
		$keep_ip = $memo->getValue();
		$memo->setValue( null, null );
		global $wp_query;
		$keep_q   = $wp_query;
		$keep_s   = $_SERVER;
		$wp_query = new WP_Query();
		$wp_query->set_404();
		$_SERVER['REMOTE_ADDR']          = '203.0.113.77';
		$_SERVER['HTTP_USER_AGENT']      = 'Mozilla/5.0';
		$_SERVER['HTTP_X_GOD_SEO_AUDIT'] = $token;
		$key = 'god_sec_404_' . God_Seo_Security_Loader::ip_hash( '203.0.113.77' );
		delete_transient( $key );
		try {
			God_Seo_Security_Monitor::maybe_track_404_flood();
			return (int) get_transient( $key );
		} finally {
			delete_transient( $key );
			$memo->setValue( null, $keep_ip );
			$wp_query = $keep_q;
			$_SERVER  = $keep_s;
		}
	};
	god_assert_same( 1, $count( 'forged' ), 'a forged header is still counted' );
	god_assert_same( 0, $count( God_Seo_Link_Genius::audit_token() ) );
} );

god_test( '404: visitors from Google or a backlink, and real downloads, are never filed as scanners', function () {
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/2023', 'https://www.google.com/' ) );
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/demo', 'https://blog.example/post' ) );
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/files/manual.zip' ) );
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/wp-config-guide' ) );
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/home' ) );
	god_assert_same( true, God_Seo_Monitor_404::is_probe( '/wp-config.php.bak' ) );
	god_assert_same( true, God_Seo_Monitor_404::is_probe( '/backup' ) );
} );

god_test( 'Links: addresses with Persian letters are checked and finish', function () {
	$url = 'https://ext.example/گوشی-موبایل';
	god_links_with_post( '<a href="' . $url . '">x</a>', function () use ( $url ) {
		$undo = god_links_mock_http( array(), $seen );
		try {
			$res = God_Seo_Link_Genius::crawl_and_audit_all( 10 );
			god_assert_same( true, $res['done'] );
			god_assert_same( '200', god_links_status( esc_url_raw( $url ) )['status_code'] );
		} finally {
			$undo();
		}
	} );
} );

god_test( 'Links: on a very slow server the audit moves in tiny steps and still finishes', function () {
	god_links_with_post( '<a href="https://ext.example/a">x</a><a href="https://ext.example/b">y</a>', function () {
		$other = wp_insert_post( array( 'post_title' => 'Second', 'post_status' => 'publish', 'post_content' => '<a href="https://ext.example/c">z</a>' ) );
		$zero  = function () { return 0; };
		add_filter( 'god_seo_link_audit_seconds', $zero );
		$undo = god_links_mock_http( array(), $seen );
		try {
			$res = God_Seo_Link_Genius::crawl_and_audit_all( 40 );
			god_assert_same( 1, $res['scanned_posts'], 'time budget also limits the content scan' );
			god_assert_same( 0, $res['audited_links'], 'no HTTP checks in a step that ran out of time' );
			for ( $i = 0; $i < 200 && ! $res['done']; $i++ ) {
				$res = God_Seo_Link_Genius::crawl_and_audit_all( 40, true );
			}
			god_assert_same( true, $res['done'] );
			foreach ( array( 'a', 'b', 'c' ) as $x ) {
				god_assert_same( '200', god_links_status( 'https://ext.example/' . $x )['status_code'], $x );
			}
		} finally {
			$undo();
			remove_filter( 'god_seo_link_audit_seconds', $zero );
			wp_delete_post( $other, true );
		}
	} );
} );

god_test( 'Links: the audit header goes only to this exact site', function () {
	$own   = home_url( '/no-such-page-for-audit/' );
	$port  = 'http://' . wp_parse_url( home_url(), PHP_URL_HOST ) . ':8080/no-such-page/';
	god_links_with_post( '<a href="' . $own . '">x</a><a href="' . $port . '">y</a>', function () use ( $own, $port ) {
		$undo = god_links_mock_http( array(), $seen );
		try {
			God_Seo_Link_Genius::crawl_and_audit_all( 10 );
			$token = array_column( $seen, 'token', 'url' );
			god_assert_same( God_Seo_Link_Genius::audit_token(), $token[ $own ] );
			god_assert_same( '', $token[ $port ], 'another service on this host' );
		} finally {
			$undo();
		}
	} );
} );

god_test( '404: updating from 2.7.9 cleans the old source-map rows', function () {
	god_404_clean( function ( $table ) {
		global $wpdb;
		god_404_seed( $table, array( '/a.min.js.map?ver=1' => array( 1, '' ), '/contact-us' => array( 1, '' ) ) );
		update_option( 'god_seo_db_version', '2.7.9' );
		God_Seo_Installer::maybe_upgrade();
		god_assert_same( array( '/contact-us' ), $wpdb->get_col( "SELECT uri FROM {$table}" ) ); // phpcs:ignore
		god_assert_same( GOD_SEO_VERSION, get_option( 'god_seo_db_version' ) );
	} );
} );

// 2.7.11: scanners send the address they ask for as its own referrer; that is not a page linking to it.

/** Address on this site as a scanner writes it: without www, which the site itself may use. */
function god_404_bare( $path ) {
	return str_replace( '://www.', '://', home_url( $path ) );
}

god_test( '404 scanners: rows seen on a live site are split correctly', function () {
	$bots = array(
		'/wordpress'     => god_404_bare( '/WordPress' ),
		'/old'           => god_404_bare( '/OLD' ),
		'/backup'        => god_404_bare( '/BACKUP' ),
		'/backup/'       => god_404_bare( '/backup/' ),
		'/Site/'         => god_404_bare( '/site/' ),
		'/2023/'         => god_404_bare( '/2023/' ),
		'/site1/'        => god_404_bare( '/site1/' ),
		'/v2/'           => god_404_bare( '/v2/' ),
		'/blog2/'        => god_404_bare( '/blog2/' ),
		'/new'           => god_404_bare( '/NEW' ),
		'/news/'         => god_404_bare( '/news/' ),
		'/en/'           => god_404_bare( '/en/' ),
		'/phpinfo.php'   => god_404_bare( '/phpinfo.php' ),
		'/test.php'      => god_404_bare( '/test.php' ),
		'/info.php'      => '',
		'/images/images/cache.php' => 'http://www.google.com',
	);
	foreach ( $bots as $uri => $ref ) {
		god_assert_same( true, God_Seo_Monitor_404::is_probe( $uri, $ref ), $uri );
	}
	$real = array(
		'/contact-us'    => '',
		'/about-us'      => '',
		'/product/powerology-qx-45w-gan-adapter/' => '',
		'/uploads/image/rootimage/451/bc6f.jpg' => god_404_bare( '/uploads/image/rootimage/451/bc6f.jpg' ),
		'/product/%DA%AF%D9%88%D8%B4%DB%8C' => god_404_bare( '/product/%DA%AF%D9%88%D8%B4%DB%8C' ),
		'/news'          => '',
		'/en/'           => home_url( '/' ),
		'/backup'        => home_url( '/about/' ),
		'/old'           => 'https://blog.example/old',
		'/2023'          => 'https://www.google.com/',
	);
	foreach ( $real as $uri => $ref ) {
		god_assert_same( false, God_Seo_Monitor_404::is_probe( $uri, $ref ), $uri );
	}
} );

god_test( '404 scanners: only the very same address counts as its own referrer', function () {
	god_assert_same( '', God_Seo_Monitor_404::source_page( '/x/', god_404_bare( '/X' ) ) );
	god_assert_same( '', God_Seo_Monitor_404::source_page( '/x?a=1', home_url( '/x?a=1' ) ) );
	god_assert_same( home_url( '/' ), God_Seo_Monitor_404::source_page( '/?p=999', home_url( '/' ) ), 'front page linking to a plain permalink' );
	god_assert_same( home_url( '/shop/' ), God_Seo_Monitor_404::source_page( '/shop/?color=red', home_url( '/shop/' ) ) );
	god_assert_same( 'https://blog.example/x/', God_Seo_Monitor_404::source_page( '/x/', 'https://blog.example/x/' ), 'same path on another site' );
	god_assert_same( '', God_Seo_Monitor_404::source_page( '/x/', 'http://www.google.com' ), 'browsers always send a path' );
	$long = '/product/' . str_repeat( '%DA%AF', 50 ) . '/';
	god_assert_same( '', God_Seo_Monitor_404::source_page( substr( $long, 0, 250 ), substr( home_url( $long ), 0, 250 ) ), 'both cut to the column size' );
	god_assert_same( '', God_Seo_Monitor_404::source_page( substr( $long, 0, 250 ), home_url( $long ) ), 'at logging time only the address is cut' );
	god_assert_same( home_url( '/product/' ), God_Seo_Monitor_404::source_page( substr( $long, 0, 250 ), home_url( '/product/' ) ), 'a parent page linking to a long address' );
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/news', substr( home_url( '/news' . $long ), 0, 250 ) ), 'a long page linking to a short address' );
} );

god_test( '404 scanners: a scanner does not replace the page known to link here', function () {
	god_404_clean( function ( $table ) {
		global $wpdb;
		$ref = function () use ( $wpdb, $table ) {
			return $wpdb->get_var( "SELECT referer FROM {$table} WHERE uri = '/news'" ); // phpcs:ignore
		};
		god_404_hit( '/news', home_url( '/news' ) );
		god_assert_same( 1, God_Seo_Monitor_404::query_logs()['counts']['bot'] );
		god_404_hit( '/news' );
		god_assert_same( 1, God_Seo_Monitor_404::query_logs()['counts']['real'], 'a later visitor makes it a real error' );
		god_404_hit( '/news', home_url( '/about/' ) );
		god_404_hit( '/news', home_url( '/news' ) );
		god_404_hit( '/news' );
		god_assert_same( home_url( '/about/' ), $ref() );
		god_assert_same( 1, God_Seo_Monitor_404::query_logs()['counts']['real'] );
	} );
} );

god_test( '404 scanners: the list does not name an address as its own source page', function () {
	god_404_clean( function ( $table ) {
		god_404_seed( $table, array(
			'/backup'        => array( 5, god_404_bare( '/BACKUP' ) ),
			'/uploads/a.jpg' => array( 2, god_404_bare( '/uploads/a.jpg' ) ),
			'/contact-us'    => array( 1, home_url( '/about/' ) ),
		) );
		$real = God_Seo_Monitor_404::query_logs( array( 'sort' => 'hits' ) );
		god_assert_same( array( '', home_url( '/about/' ) ), wp_list_pluck( $real['rows'], 'referer' ) );
		$bot = God_Seo_Monitor_404::query_logs( array( 'view' => 'bot' ) );
		god_assert_same( array( '/backup' ), wp_list_pluck( $bot['rows'], 'uri' ) );
		god_assert_same( '', $bot['rows'][0]['referer'] );
	} );
} );

// 2.7.12: scans for secret files, server tools and other CMSs, taken from all 638 "real" rows of a live log.

god_test( '404 scanners: secret files, server tools and other CMSs are scans', function () {
	$scans = array(
		'/credentials.json', '/docker-compose.yml', '/config/database.yml', '/debug.php', '/server-status.php', '/app/etc/env.php',
		'/storage/logs/laravel.log', '/server.key', '/settings.py', '/secrets.toml', '/config/master.key', '/config.xml',
		'/.npmrc', '/.bash_history', '/.claude/agents/', '/.vault-token', '/.well-knownold/', '/.streamlit/secrets.toml', '/sub/.env.production',
		'/wp-content/plugins/ninja-forms/', '/wp-content/mu-plugins/', '/wp-admin/meta/', '/wp-includes/random_compat/',
		'/wp-content/plugins/apikey/apikey.php?test=1', '/plugins/content/apismtp/apismtp.php.suspected',
		'/administrator/components/com_zoo/zoo.xml', '/components/com_fabrik/', '/modules/mod_simplefileuploadv1.3/elements',
		'/actuator/health', '/actuator', '/_ignition/execute-solution', '/_profiler/phpinfo', '/vendor/phpunit/phpunit/src/Util/PHP/', '/vault/v1/secret/', '/CVS/Root',
		'/api/v1/config/', '/api/settings', '/api/admin/settings/email', '/api/session/properties', '/admin/settings/smtp', '/admin/uploads/images/',
		'/aws/credentials', '/bedrock-api-key.txt', '/id_rsa', '/secrets', '/server-info', '/Dockerfile', '/application.properties',
		'/assets/', '/vendor/', '/Public/', '/upload/image/', '/images/stories/', '/sites/default/files/', '/ALFA_DATA/',
		'/www.zip', '/public_html.zip', '/dump.zip',
	);
	foreach ( $scans as $uri ) {
		god_assert_same( true, God_Seo_Monitor_404::is_probe( $uri ), $uri );
	}
	// Scanners also name the front page as their referrer; nothing ever links to these files.
	god_assert_same( true, God_Seo_Monitor_404::is_probe( '/aws.env', home_url( '/' ) ) );
	god_assert_same( true, God_Seo_Monitor_404::is_probe( '/.flaskenv', home_url( '/' ) ) );
} );

god_test( '404 scanners: pages, shop addresses and old-platform links stay real errors', function () {
	$real = array(
		'/contact-us', '/login', '/admin', '/home', '/support', '/tamas/', '/repairs/', '/search?q=linex', '/category/news/page/2/',
		'/product/hdci-wallet-case-for-iphone-17-2', '/product/%DA%AF%D9%88%D8%B4%DB%8C', '/product/secrets', '/product/config', '/blog/api-key',
		'/online/index.html?t=1770681600020', '/online/tamas.html', '/online/images/logo.png', '/uploads/image/rootimage/451/bc6f.jpg',
		'/page03.aspx?codea=1', '/Default.aspx', '/vendor/acme', '/telescope/', '/shop/.925-silver', '/product.php?id=5', '/sitemap_index.xml', '/page-sitemap.xml', '/llms-full.txt',
		'/files/manual.zip', '/wp-content/uploads/2026/catalog.pdf', '/.well-known/assetlinks.json', '/assets-guide/', '/api-docs',
	);
	foreach ( $real as $uri ) {
		god_assert_same( false, God_Seo_Monitor_404::is_probe( $uri ), $uri );
	}
	// A page that links to it makes it a real error.
	$page = home_url( '/about/' );
	foreach ( array( '/manifest.json', '/old-form.php', '/assets/', '/wp-content/themes/shop/data.json', '/www.zip' ) as $uri ) {
		god_assert_same( false, God_Seo_Monitor_404::is_probe( $uri, $page ), $uri . ' linked from a page' );
	}
	god_assert_same( false, God_Seo_Monitor_404::is_probe( '/old-form.php', 'https://www.google.com/' ) );
} );
