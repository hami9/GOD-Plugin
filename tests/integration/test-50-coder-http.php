<?php
/**
 * F05 / F07 (GOD Coder safe mode + recovery) and F23 / F29 (audit HTTP policy,
 * Link Genius, Google token_uri).
 */

/** Snapshot of options touched by the Coder tests. */
function god_t50_snapshot() {
	$snap = array();
	foreach ( array( 'god_seo_snippets', 'god_seo_snippets_runtime', 'god_seo_snippets_health', 'god_seo_snippets_recovery' ) as $o ) {
		$snap[ $o ] = get_option( $o, '__missing__' );
	}
	return $snap;
}

function god_t50_restore( $snap ) {
	foreach ( $snap as $o => $v ) {
		if ( '__missing__' === $v ) {
			delete_option( $o );
		} else {
			update_option( $o, $v );
		}
	}
	delete_transient( 'god_seo_snip_health_gc' );
}

function god_t50_snippet( $id, $active, $activated_at ) {
	return array(
		'id'           => $id,
		'title'        => 'T ' . $id,
		'type'         => 'php',
		'location'     => 'php_frontend',
		'code'         => '// noop',
		'priority'     => 10,
		'active'       => $active,
		'error'        => '',
		'updated'      => time(),
		'activated_at' => $activated_at,
		'conditions'   => array(),
	);
}

god_test( 'F05: anonymous ?god-seo-safe-mode=1/0/empty does not enable safe mode', function () {
	if ( defined( 'GOD_SEO_SNIPPETS_SAFE_MODE' ) && GOD_SEO_SNIPPETS_SAFE_MODE ) {
		return; // Constant path (operator control) is on for this site; nothing to assert.
	}
	$snap = god_t50_snapshot();
	delete_option( 'god_seo_snippets_recovery' );
	god_as_user( '' );
	foreach ( array( '1', '0', '', 'abc', 'true' ) as $v ) {
		$_GET['god-seo-safe-mode'] = $v;
		god_assert_same( false, God_Seo_Growth_Snippets::safe_mode(), 'anonymous value ' . var_export( $v, true ) );
	}
	// An anonymous request with a nonce created for logged-out visitors is still rejected.
	$_GET['god-seo-safe-mode'] = wp_create_nonce( 'god_seo_safe_mode' );
	god_assert_same( false, God_Seo_Growth_Snippets::safe_mode(), 'anonymous with nonce' );
	unset( $_GET['god-seo-safe-mode'] );
	god_assert_same( false, God_Seo_Growth_Snippets::safe_mode(), 'no param' );
	god_t50_restore( $snap );
} );

god_test( 'F05: admin with valid nonce enables safe mode; wrong nonce, "0" and non-admin do not', function () {
	if ( defined( 'GOD_SEO_SNIPPETS_SAFE_MODE' ) && GOD_SEO_SNIPPETS_SAFE_MODE ) {
		return;
	}
	$snap = god_t50_snapshot();
	delete_option( 'god_seo_snippets_recovery' );
	god_as_user( 'administrator' );
	$_GET['god-seo-safe-mode'] = wp_create_nonce( 'god_seo_safe_mode' );
	god_assert_same( true, God_Seo_Growth_Snippets::safe_mode(), 'admin + valid nonce' );
	god_assert_contains( 'god-seo-safe-mode=' . $_GET['god-seo-safe-mode'], God_Seo_Growth_Snippets::safe_mode_url(), 'admin link carries the nonce' );
	foreach ( array( '1', '0', '', 'badnonce' ) as $v ) {
		$_GET['god-seo-safe-mode'] = $v;
		god_assert_same( false, God_Seo_Growth_Snippets::safe_mode(), 'admin value ' . var_export( $v, true ) );
	}
	god_as_user( 'editor' );
	$_GET['god-seo-safe-mode'] = wp_create_nonce( 'god_seo_safe_mode' );
	god_assert_same( false, God_Seo_Growth_Snippets::safe_mode(), 'editor cannot use safe mode' );
	unset( $_GET['god-seo-safe-mode'] );
	god_as_user( '' );
	god_t50_restore( $snap );
} );

god_test( 'F05: persisted recovery flag enables safe mode until it expires; constant path is operator-only', function () {
	if ( defined( 'GOD_SEO_SNIPPETS_SAFE_MODE' ) && GOD_SEO_SNIPPETS_SAFE_MODE ) {
		return;
	}
	$snap = god_t50_snapshot();
	god_as_user( '' );
	update_option( 'god_seo_snippets_recovery', time() + 300 );
	god_assert_same( true, God_Seo_Growth_Snippets::safe_mode(), 'recovery flag active' );
	update_option( 'god_seo_snippets_recovery', time() - 5 );
	god_assert_same( false, God_Seo_Growth_Snippets::safe_mode(), 'recovery flag expired' );
	// The constant cannot be defined in-process without affecting the whole run; document the contract.
	$src = file_get_contents( dirname( __DIR__, 2 ) . '/includes/growth/class-growth-snippets.php' );
	god_assert_contains( "defined( 'GOD_SEO_SNIPPETS_SAFE_MODE' ) && GOD_SEO_SNIPPETS_SAFE_MODE", $src, 'constant path present' );
	god_assert_not_contains( "return isset( \$_GET['god-seo-safe-mode'] )", $src, 'no bare isset() bypass' );
	god_t50_restore( $snap );
} );

god_test( 'F07: recently activated snippet is deactivated on its first deferred fatal', function () {
	$snap = god_t50_snapshot();
	update_option(
		'god_seo_snippets',
		array(
			't50new' => god_t50_snippet( 't50new', 1, time() - 30 ),
			't50old' => god_t50_snippet( 't50old', 1, time() - 86400 ),
		)
	);
	delete_option( 'god_seo_snippets_health' );
	$dead = God_Seo_Growth_Snippets::record_fatal( array( 't50new', 't50old' ), 'Uncaught Error in callback', false );
	god_assert_same( array( 't50new' ), $dead, 'only the recent one is blamed' );
	$all = God_Seo_Growth_Snippets::all();
	god_assert_same( 0, (int) $all['t50new']['active'] );
	god_assert_contains( 'Uncaught Error', $all['t50new']['error'] );
	god_assert_same( 1, (int) $all['t50old']['active'], 'old one untouched' );
	god_t50_restore( $snap );
} );

god_test( 'F07: older snippet is deactivated after 3 fatal requests; clean requests expire stale counters', function () {
	$snap = god_t50_snapshot();
	update_option( 'god_seo_snippets', array( 't50old' => god_t50_snippet( 't50old', 1, 0 ) ) );
	delete_option( 'god_seo_snippets_health' );
	god_assert_same( array(), God_Seo_Growth_Snippets::record_fatal( array( 't50old' ), 'boom 1' ) );
	god_assert_same( array(), God_Seo_Growth_Snippets::record_fatal( array( 't50old' ), 'boom 2' ) );
	god_assert_same( 1, (int) God_Seo_Growth_Snippets::all()['t50old']['active'], 'still active after 2' );
	god_assert_same( array( 't50old' ), God_Seo_Growth_Snippets::record_fatal( array( 't50old' ), 'boom 3' ) );
	god_assert_same( 0, (int) God_Seo_Growth_Snippets::all()['t50old']['active'], 'deactivated after 3' );

	// Stale counters are expired by a clean request (rate-limited to once a minute).
	update_option( 'god_seo_snippets', array( 't50old' => god_t50_snippet( 't50old', 1, 0 ) ) );
	update_option( 'god_seo_snippets_health', array( 't50old' => array( 'n' => 2, 't' => time() - 7200 ) ) );
	delete_transient( 'god_seo_snip_health_gc' );
	God_Seo_Growth_Snippets::record_clean();
	god_assert_same( array(), get_option( 'god_seo_snippets_health' ), 'stale counter cleared' );
	god_t50_restore( $snap );
} );

god_test( 'F07: health check after activating a PHP snippet deactivates it on HTTP 500 / fatal marker', function () {
	$snap = god_t50_snapshot();
	god_as_user( 'administrator' );
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		god_t50_restore( $snap );
		return;
	}
	$status = 500;
	$body   = 'ok';
	$stub   = function ( $pre, $args, $url ) use ( &$status, &$body ) {
		if ( false === strpos( $url, 'god_seo_hc=' ) ) {
			return $pre;
		}
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => $status, 'message' => '' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$res = God_Seo_Growth_Snippets::save( array( 'title' => 't50 hc', 'type' => 'php', 'location' => 'php_frontend', 'code' => '// noop', 'active' => 1 ) );
	god_assert_same( false, $res['ok'], '500 fails the save' );
	$mine = array_filter( God_Seo_Growth_Snippets::all(), function ( $s ) {
		return 't50 hc' === $s['title'];
	} );
	god_assert_same( 1, count( $mine ) );
	god_assert_same( 0, (int) reset( $mine )['active'], 'auto-deactivated' );

	$status = 200;
	$body   = '<b>Fatal error:</b> Uncaught Error';
	$res    = God_Seo_Growth_Snippets::save( array( 'title' => 't50 hc2', 'type' => 'php', 'location' => 'php_frontend', 'code' => '// noop', 'active' => 1 ) );
	god_assert_same( false, $res['ok'], 'fatal marker fails the save' );

	$body = '<html>fine</html>';
	$res  = God_Seo_Growth_Snippets::save( array( 'title' => 't50 hc3', 'type' => 'php', 'location' => 'php_frontend', 'code' => '// noop', 'active' => 1 ) );
	god_assert_same( true, $res['ok'], 'healthy response keeps the snippet' );
	remove_filter( 'pre_http_request', $stub, 10 );
	god_as_user( '' );
	god_t50_restore( $snap );
} );

god_test( 'F23: Growth_Http::fetch blocks metadata/private/odd URLs without any network call', function () {
	$calls = 0;
	$spy   = function ( $pre ) use ( &$calls ) {
		$calls++;
		return $pre;
	};
	add_filter( 'pre_http_request', $spy );
	foreach ( array( 'http://169.254.169.254/', 'http://127.0.0.1:8080/', 'http://10.0.0.5/', 'file:///etc/passwd', 'http://user:pw@8.8.8.8/' ) as $u ) {
		$r = God_Seo_Growth_Http::fetch( $u );
		god_assert_same( false, $r['ok'], 'blocked ' . $u );
		god_assert( '' !== $r['error'], 'error message for ' . $u );
	}
	remove_filter( 'pre_http_request', $spy );
	god_assert_same( 0, $calls, 'no WP HTTP request issued' );
} );

god_test( 'F23: redirect hops are validated (trace_redirects stops at a private target)', function () {
	$hits = array();
	$stub = function ( $pre, $args, $url ) use ( &$hits ) {
		$hits[] = $url;
		return array(
			'headers'  => array( 'location' => 'http://169.254.169.254/latest/meta-data/' ),
			'body'     => '',
			'response' => array( 'code' => 302, 'message' => 'Found' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$t = God_Seo_Growth_Http::trace_redirects( 'https://8.8.8.8/start' );
	remove_filter( 'pre_http_request', $stub, 10 );
	god_assert_same( array( 'https://8.8.8.8/start' ), $hits, 'only the public hop was requested' );
	god_assert_same( 2, count( $t['chain'] ) );
	god_assert_same( 0, $t['chain'][1]['status'], 'private hop not fetched' );

	// The shared policy (used by the non-cURL fetch path) blocks the same redirect.
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$resp = God_Seo_Http_Policy::request( 'https://8.8.8.8/start' );
	remove_filter( 'pre_http_request', $stub, 10 );
	god_assert( is_wp_error( $resp ), 'policy request blocks redirect to private IP' );
} );

god_test( 'F23: head_many does not request private/loopback URLs', function () {
	$r = God_Seo_Growth_Http::head_many( array( 'http://10.0.0.5/a.js', 'http://169.254.169.254/x', 'http://127.0.0.1/y.css' ) );
	god_assert_same( 3, count( $r ) );
	foreach ( $r as $u => $row ) {
		god_assert_same( 0, $row['status'], 'blocked ' . $u );
		god_assert( ! empty( $row['blocked'] ), 'flagged blocked ' . $u );
	}
} );

god_test( 'F23: TLS verification is not disabled in audit code', function () {
	$root = dirname( __DIR__, 2 ) . '/includes/';
	$lg   = file_get_contents( $root . 'modules/class-link-genius.php' );
	$http = file_get_contents( $root . 'growth/class-growth-http.php' );
	god_assert( ! preg_match( "/'sslverify'\s*=>\s*false/", $lg ), 'link-genius sslverify false removed' );
	god_assert( ! preg_match( "/'verify'\s*=>\s*false/", $http ), "growth-http 'verify' => false removed" );
	god_assert( ! preg_match( '/CURLOPT_FOLLOWLOCATION\s*=>\s*\(bool\)/', $http ), 'cURL no longer auto-follows redirects' );
	god_assert_contains( 'CURLOPT_WRITEFUNCTION', $http, 'transfer-time size cap' );
} );

god_test( 'F29: link scan keeps a cursor so repeated runs continue', function () {
	$src = file_get_contents( dirname( __DIR__, 2 ) . '/includes/modules/class-link-genius.php' );
	god_assert_contains( 'god_seo_link_scan_cursor', $src );
	$before = get_option( 'god_seo_link_scan_cursor', '__missing__' );
	update_option( 'god_seo_link_scan_cursor', 0 );
	$res = God_Seo_Link_Genius::crawl_and_audit_all( 0 );
	delete_option( 'god_seo_link_audit_started' );
	god_assert( isset( $res['scanned_posts'] ), 'scan ran' );
	god_assert( 0 === (int) get_option( 'god_seo_link_scan_cursor' ) || $res['scanned_posts'] >= 300, 'cursor resets when the end is reached' );
	if ( '__missing__' === $before ) {
		delete_option( 'god_seo_link_scan_cursor' );
	} else {
		update_option( 'god_seo_link_scan_cursor', $before );
	}
} );

god_test( 'F23: Google service-account token_uri must be a Google endpoint', function () {
	god_assert_same( true, God_Seo_Growth_Search::valid_token_uri( 'https://oauth2.googleapis.com/token' ) );
	god_assert_same( true, God_Seo_Growth_Search::valid_token_uri( 'https://accounts.google.com/o/oauth2/token' ) );
	foreach ( array( 'https://evil.example/token', 'http://oauth2.googleapis.com/token', 'https://oauth2.googleapis.com.evil.example/token', 'https://oauth2.googleapis.com/token/../x', '' ) as $bad ) {
		god_assert_same( false, God_Seo_Growth_Search::valid_token_uri( $bad ), 'rejects ' . $bad );
	}

	$prev = get_option( 'god_seo_growth', '__missing__' );
	update_option(
		'god_seo_growth',
		array(
			'gsc_service_json' => wp_json_encode(
				array(
					'client_email' => 'x@y.iam.gserviceaccount.com',
					'private_key'  => 'not-a-real-key',
					'token_uri'    => 'https://evil.example/token',
				)
			),
		)
	);
	delete_transient( 'god_seo_gsc_token' );
	$m = new ReflectionMethod( 'God_Seo_Growth_Search', 'api_token' );
	$m->setAccessible( true );
	$out = $m->invoke( null );
	if ( '__missing__' === $prev ) {
		delete_option( 'god_seo_growth' );
	} else {
		update_option( 'god_seo_growth', $prev );
	}
	god_assert( is_wp_error( $out ), 'api_token rejects foreign token_uri' );
	god_assert_same( 'bad_token_uri', $out->get_error_code() );
} );
