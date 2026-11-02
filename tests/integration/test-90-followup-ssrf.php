<?php
/**
 * Follow-up audit P1: DNS rebinding. validate() approved one lookup, then the
 * transport resolved the name again and connected to whatever came back.
 * The stub resolver below answers a public IP first and 127.0.0.1 afterwards.
 */

/** Install a rebinding resolver; returns [callback, &calls]. */
function god_test_rebind_resolver( &$calls ) {
	$calls = 0;
	$cb    = function ( $pre, $host ) use ( &$calls ) {
		if ( 'rebind.test' !== $host ) {
			return $pre;
		}
		$calls++;
		return 1 === $calls ? array( '1.1.1.1' ) : array( '127.0.0.1' );
	};
	add_filter( 'god_seo_http_policy_resolve', $cb, 10, 2 );
	return $cb;
}

god_test( 'SSRF: check() returns the approved IP as a cURL pin; validate() still works', function () {
	$calls = 0;
	$cb    = god_test_rebind_resolver( $calls );
	$t     = God_Seo_Http_Policy::check( 'https://rebind.test/x' );
	remove_filter( 'god_seo_http_policy_resolve', $cb, 10 );
	god_assert( ! is_wp_error( $t ), 'public first answer approved' );
	god_assert_same( 'rebind.test:443:1.1.1.1', $t['pin'], 'pin is the approved IP' );
	god_assert_same( 1, $calls, 'resolved exactly once' );
	god_assert( true === God_Seo_Http_Policy::validate( 'https://8.8.8.8/' ), 'validate wrapper' );
	$own = God_Seo_Http_Policy::check( home_url( '/' ) );
	god_assert( ! is_wp_error( $own ) && null === $own['pin'], 'own host needs no pin' );
} );

god_test( 'SSRF: audit fetch connects to the approved IP, never to the rebound 127.0.0.1', function () {
	$calls = 0;
	$cb    = god_test_rebind_resolver( $calls );
	$res   = God_Seo_Growth_Http::fetch( 'http://rebind.test/', array( 'timeout' => 4, 'follow' => false ) );
	remove_filter( 'god_seo_http_policy_resolve', $cb, 10 );
	god_assert_same( 1, $calls, 'no second lookup' );
	$ip = isset( $res['primary_ip'] ) ? $res['primary_ip'] : '';
	god_assert( '127.0.0.1' !== $ip, 'did not connect to the rebound address' );
	god_assert( '' === $ip || '1.1.1.1' === $ip, 'connected (or tried) only the approved IP, got ' . $ip );
} );

god_test( 'SSRF: Policy::request resolves once per hop and accepts short-circuited responses', function () {
	$calls = 0;
	$cb    = god_test_rebind_resolver( $calls );
	$fake  = function ( $pre, $args, $url ) {
		return false !== strpos( $url, 'rebind.test' ) ? array( 'headers' => array(), 'body' => 'ok', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null ) : $pre;
	};
	add_filter( 'pre_http_request', $fake, 10, 3 );
	$resp = God_Seo_Http_Policy::request( 'https://rebind.test/a' );
	remove_filter( 'pre_http_request', $fake, 10 );
	remove_filter( 'god_seo_http_policy_resolve', $cb, 10 );
	god_assert( ! is_wp_error( $resp ), 'short-circuited response accepted: ' . ( is_wp_error( $resp ) ? $resp->get_error_message() : '' ) );
	god_assert_same( 1, $calls, 'one lookup for one hop' );
} );

god_test( 'SSRF: redirect tracer and batch HEAD resolve each URL once (pinned, no second lookup)', function () {
	$calls = 0;
	$cb    = god_test_rebind_resolver( $calls );
	God_Seo_Growth_Http::trace_redirects( 'http://rebind.test/', 1 );
	god_assert_same( 1, $calls, 'trace_redirects: one lookup' );

	remove_filter( 'god_seo_http_policy_resolve', $cb, 10 );
	$cb  = god_test_rebind_resolver( $calls );
	$out = God_Seo_Growth_Http::head_many( array( 'http://rebind.test/r.css' ) );
	remove_filter( 'god_seo_http_policy_resolve', $cb, 10 );
	god_assert_same( 1, $calls, 'head_many: one lookup' );
	god_assert( isset( $out['http://rebind.test/r.css'] ), 'result reported' );
} );

god_test( 'SSRF: no request goes out unpinned when the transport cannot pin', function () {
	$src = file_get_contents( GOD_SEO_PATH . 'includes/class-http-policy.php' );
	god_assert_contains( 'if ( ! $pinned && ! $short ) {', $src, 'unpinned real responses are discarded' );
	god_assert_contains( 'return self::pin_unavailable_error();', $src );
} );

god_test( 'SSRF: own host is only reachable on web ports or the site port', function () {
	$home = wp_parse_url( home_url() );
	$host = $home['host'];
	god_assert( is_wp_error( God_Seo_Http_Policy::check( 'http://' . $host . ':6379/' ) ), 'own-host:6379 blocked' );
	god_assert( is_wp_error( God_Seo_Http_Policy::check( 'http://' . $host . ':22/' ) ), 'own-host:22 blocked' );
	god_assert( ! is_wp_error( God_Seo_Http_Policy::check( home_url( '/' ) ) ), 'site URL itself allowed' );
} );

god_test( 'Ownership: robots.txt/llms.txt stop advertising GOD sitemap and Woo schema is kept when another plugin owns them', function () {
	$deny = function ( $owns, $family ) {
		return in_array( $family, array( 'sitemap', 'schema' ), true ) ? false : $owns;
	};
	add_filter( 'god_seo_owns_output', $deny, 10, 2 );
	$robots = apply_filters( 'robots_txt', '', true );
	$src    = file_get_contents( GOD_SEO_PATH . 'includes/modules/class-woocommerce.php' );
	remove_filter( 'god_seo_owns_output', $deny, 10 );
	god_assert_not_contains( 'sitemap_index.xml', $robots, 'robots.txt has no GOD sitemap line' );
	god_assert_contains( "God_Seo_Ownership::owns( 'schema' )", $src, 'Woo product schema only suppressed when GOD owns schema' );
} );
