<?php
/**
 * Regressions for issues found in the post-fix security review.
 */

/** Call the private cache gate with a given request context. */
function god_test_cache_gate( $post_id, $cookies = array(), $host = null ) {
	$engine = new ReflectionClass( 'God_Seo_Speed_Engine' );
	$obj    = $engine->newInstanceWithoutConstructor();
	$prop   = $engine->getProperty( 'settings' );
	$prop->setAccessible( true );
	$prop->setValue( $obj, array_merge( God_Seo_Speed_Engine::get_settings(), array( 'enable_page_cache' => 1 ) ) );

	$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $post_id ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post']     = get_post( $post_id );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI']    = wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH );
	$_SERVER['HTTP_HOST']      = null === $host ? wp_parse_url( home_url(), PHP_URL_HOST ) : $host;
	$saved_cookie              = $_COOKIE;
	$saved_get                 = $_GET;
	$_COOKIE                   = $cookies;
	$_GET                      = array();

	$m = $engine->getMethod( 'is_cacheable_request' );
	$m->setAccessible( true );
	$out = $m->invoke( $obj );

	$_COOKIE = $saved_cookie;
	$_GET    = $saved_get;
	wp_reset_query();
	return $out;
}

god_test( 'review: unlocked password posts, commenter and Woo session cookies, foreign Host are never cached', function () {
	god_as_user( 0 );
	$open = wp_insert_post( array( 'post_title' => 'Cache open', 'post_content' => 'x', 'post_status' => 'publish' ) );
	$prot = wp_insert_post( array( 'post_title' => 'Cache prot', 'post_content' => 'secret', 'post_status' => 'publish', 'post_password' => 'pw' ) );

	god_assert( god_test_cache_gate( $open ), 'plain guest page is cacheable (sanity)' );
	god_assert( ! god_test_cache_gate( $prot ), 'password post not cached' );
	// Even with a valid unlock cookie (post_password_required() === false) it must not be cached.
	require_once ABSPATH . WPINC . '/class-phpass.php';
	$hasher = new PasswordHash( 8, true );
	god_assert( ! god_test_cache_gate( $prot, array( 'wp-postpass_' . COOKIEHASH => $hasher->HashPassword( 'pw' ) ) ), 'unlocked password post not cached' );
	god_assert( ! god_test_cache_gate( $open, array( 'comment_author_' . COOKIEHASH => 'Bob' ) ), 'commenter cookie bypasses cache' );
	god_assert( ! god_test_cache_gate( $open, array( 'wp_woocommerce_session_abc' => '1' ) ), 'Woo session bypasses cache' );
	god_assert( ! god_test_cache_gate( $open, array( 'wordpress_logged_in_x' => 'stale' ) ), 'stale login cookie bypasses cache' );
	god_assert( ! god_test_cache_gate( $open, array(), 'attacker.example' ), 'foreign Host header not cached' );

	wp_delete_post( $open, true );
	wp_delete_post( $prot, true );
} );

god_test( 'review: IPv6 forms that embed or reach private space are blocked', function () {
	$bad = array( 'fec0::1', '::127.0.0.1', '::ffff:10.0.0.1', '::ffff:7f00:1', '64:ff9b::a9fe:a9fe', '2002:7f00:1::', '2002:a00:1::1', 'fe80::1', 'fd00::1', 'ff02::1', '2001:db8::1', '2001:0:4136:e378::1', '::', '::1', '0:0:0:0:0:0:0:1' );
	foreach ( $bad as $ip ) {
		god_assert( ! God_Seo_Http_Policy::is_public_ip( $ip ), 'should be blocked: ' . $ip );
	}
	foreach ( array( '2606:4700:4700::1111', '2001:4860:4860::8888', '64:ff9b::808:808', '2002:808:808::1' ) as $ip ) {
		god_assert( God_Seo_Http_Policy::is_public_ip( $ip ), 'should be public: ' . $ip );
	}
} );

god_test( 'review: fatals outside snippet code never deactivate snippets', function () {
	$before = get_option( 'god_seo_snippets' );
	$ref    = new ReflectionClass( 'God_Seo_Growth_Snippets' );
	$src    = file_get_contents( $ref->getFileName() );
	god_assert_contains( 'if ( ! $in_eval ) {', $src, 'non-eval fatals are ignored in on_shutdown' );
	god_assert_same( $before, get_option( 'god_seo_snippets' ), 'snippets unchanged' );
} );

god_test( 'review: delegated link managers without edit_others_posts cannot bulk-rewrite content', function () {
	$uid = god_make_user( 'author' );
	$u   = get_user_by( 'id', $uid );
	$u->add_cap( 'god_seo_manage_general' );
	wp_set_current_user( $uid );
	foreach ( array( 'bulk_replace', 'edit_link', 'delete_link' ) as $action ) {
		$res = god_rest( 'POST', '/god-seo/v1/auto-links', array( 'sub_action' => $action, 'old_url' => 'https://a.example/', 'new_url' => 'https://b.example/', 'link_id' => 1 ) );
		god_assert_same( 403, $res->get_status(), $action . ' must be forbidden' );
	}
	$u->remove_cap( 'god_seo_manage_general' );
} );

god_test( 'review: statistics config is emitted as script-safe JSON', function () {
	$src = file_get_contents( GOD_SEO_PATH . 'includes/growth/class-growth-tracker.php' );
	god_assert_contains( "God_Seo_Helper::json_for_script( \$cfg )", $src );
} );
