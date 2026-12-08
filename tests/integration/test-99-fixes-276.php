<?php

// v2.7.6: CDN client IP, lockdown + payment callbacks, purchase pixel, paged canonical,
// .htaccess restore and snippet revision restore.

god_test( 'Security: real visitor IP is read from Cloudflare / ArvanCloud edges only', function () {
	God_Seo_Security_Loader::maybe_upgrade();
	God_Seo_Security_Data::save_settings( array( 'trust_proxy_headers' => 0, 'cdn_auto_detect' => 1 ) );
	$cf = God_Seo_Security_Loader::client_ip( array( 'REMOTE_ADDR' => '162.158.10.20', 'HTTP_CF_CONNECTING_IP' => '198.51.100.7' ) );
	god_assert_same( '198.51.100.7', $cf, 'Cloudflare edge -> CF-Connecting-IP' );
	$ar = God_Seo_Security_Loader::client_ip( array( 'REMOTE_ADDR' => '185.143.233.5', 'HTTP_AR_REAL_IP' => '198.51.100.8' ) );
	god_assert_same( '198.51.100.8', $ar, 'ArvanCloud edge -> AR-Real-IP' );
	$spoof = God_Seo_Security_Loader::client_ip( array( 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1' ) );
	god_assert_same( '203.0.113.9', $spoof, 'Header from a non-CDN address is ignored' );
	$cross = God_Seo_Security_Loader::client_ip( array( 'REMOTE_ADDR' => '185.143.233.5', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1' ) );
	god_assert_same( '185.143.233.5', $cross, 'Arvan edge does not trust a Cloudflare header' );

	God_Seo_Security_Data::save_settings( array( 'cdn_auto_detect' => 0 ) );
	$off = God_Seo_Security_Loader::client_ip( array( 'REMOTE_ADDR' => '162.158.10.20', 'HTTP_CF_CONNECTING_IP' => '198.51.100.7' ) );
	god_assert_same( '162.158.10.20', $off, 'Auto-detect can be turned off' );
	God_Seo_Security_Data::save_settings( array( 'cdn_auto_detect' => 1 ) );
} );

god_test( 'Security: a CDN edge IP is never auto-banned or locked', function () {
	$res = God_Seo_Security_Data::add_rule( 'block', '162.158.10.21', 'auto', 'bruteforce', 30 );
	god_assert( empty( $res['ok'] ), 'Auto block of a Cloudflare edge refused' );
	god_assert_same( 0, God_Seo_Security_Login::apply_lockout( '185.143.233.6', 'test' ), 'No lockout for an Arvan edge' );
	god_assert( ! God_Seo_Security_Data::ip_status( '185.143.233.6' )['blocked'], 'Edge IP not blocked' );
} );

god_test( 'Security: panic lockdown lets bank callbacks and shop managers through', function () {
	God_Seo_Security_Data::save_settings( array( 'panic_lockdown' => 1 ) );
	$base = array( 'ip' => '198.51.100.73', 'method' => 'POST', 'ua' => 'Mozilla', 'is_user_admin' => false );
	$cb   = God_Seo_Security_Firewall::evaluate_request( $base + array( 'uri' => '/?wc-api=WC_Gateway_Mellat', 'path' => '/', 'query' => 'wc-api=WC_Gateway_Mellat' ) );
	god_assert( $cb['allow'], 'wc-api query callback allowed' );
	$cb2  = God_Seo_Security_Firewall::evaluate_request( $base + array( 'uri' => '/wc-api/zarinpal/', 'path' => '/wc-api/zarinpal/', 'query' => '' ) );
	god_assert( $cb2['allow'], 'wc-api path callback allowed' );
	$mgr  = God_Seo_Security_Firewall::evaluate_request( $base + array( 'uri' => '/wp-admin/post.php', 'path' => '/wp-admin/post.php', 'query' => '', 'is_shop_mgr' => true ) );
	god_assert( $mgr['allow'], 'Shop manager keeps working' );
	$guest = God_Seo_Security_Firewall::evaluate_request( $base + array( 'uri' => '/wp-comments-post.php', 'path' => '/wp-comments-post.php', 'query' => '' ) );
	god_assert( ! $guest['allow'] && 503 === $guest['status'], 'Other guest writes still blocked' );
	God_Seo_Security_Data::save_settings( array( 'panic_lockdown' => 0 ) );
} );

god_test( 'Coder: purchase pixel only for paid orders, with a shared event ID', function () {
	$src = file_get_contents( dirname( __DIR__, 2 ) . '/includes/growth/class-growth-coder-pro.php' );
	god_assert_contains( '$order->is_paid()', $src, 'Paid-order check' );
	god_assert_contains( '{eventID:', $src, 'Browser pixel sends eventID' );
	god_assert_contains( "'event_id'         => \$event_id", $src, 'CAPI uses the same event ID' );
	god_assert_contains( 'wp_remote_retrieve_response_code( $resp )', $src, 'Sent flag depends on the response' );
	if ( function_exists( 'wc_create_order' ) ) {
		$order = wc_create_order();
		$order->set_status( 'failed' );
		$order->save();
		ob_start();
		God_Seo_Growth_Coder_Pro::fire_wc_purchase_event( $order->get_id() );
		god_assert_same( '', ob_get_clean(), 'Nothing fired for a failed order' );
	}
} );

god_test( 'SEO: canonical of page 2+ drops sort and filter parameters', function () {
	global $wp_rewrite;
	$old_struct = get_option( 'permalink_structure' );
	$old_uri    = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	$_SERVER['REQUEST_URI'] = '/shop/page/2/?orderby=price&filter_color=red';
	$link = God_Seo_Helper::clean_paged_link( 2 );
	god_assert( false === strpos( $link, '?' ), 'No query string: ' . $link );
	god_assert( false !== strpos( $link, '/page/2' ), 'Still points at page 2: ' . $link );
	$wp_rewrite->set_permalink_structure( (string) $old_struct );
	$_SERVER['REQUEST_URI'] = $old_uri;
} );

god_test( 'Security: restoring .htaccess removes only the GOD block', function () {
	$path = ABSPATH . '.htaccess';
	$orig = file_exists( $path ) ? file_get_contents( $path ) : null;
	delete_option( God_Seo_Security_Hardening_Pro::HTACCESS_BACKUP );
	file_put_contents( $path, "# own rule\nOptions -Indexes\n" );
	God_Seo_Security_Hardening_Pro::apply_root_htaccess();
	// Something else (permalinks, a cache plugin) adds rules after GOD Security was applied.
	file_put_contents( $path, file_get_contents( $path ) . "\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n" );
	$res = God_Seo_Security_Hardening_Pro::restore_root_htaccess();
	$now = file_get_contents( $path );
	god_assert( ! empty( $res['ok'] ), 'Restore ok' );
	god_assert_contains( 'Options -Indexes', $now, 'Original rule kept' );
	god_assert_contains( '# BEGIN WordPress', $now, 'Later rules kept' );
	god_assert( false === strpos( $now, 'GOD-SEO-SECURITY' ), 'GOD block removed' );
	if ( null === $orig ) {
		wp_delete_file( $path );
	} else {
		file_put_contents( $path, $orig );
	}
} );

god_test( 'Coder: restoring a snippet revision keeps its conditions', function () {
	god_as_user( 'administrator' );
	$res = God_Seo_Growth_Snippets::save( array( 'title' => 't276 rev', 'type' => 'html', 'location' => 'footer', 'code' => '<!-- v1 -->', 'active' => 1, 'priority' => 5, 'users' => 'logged_in', 'ids' => '12,34' ) );
	god_assert( ! empty( $res['ok'] ), 'First save' );
	$id = '';
	foreach ( God_Seo_Growth_Snippets::all() as $sid => $sn ) {
		if ( 't276 rev' === $sn['title'] ) {
			$id = $sid;
		}
	}
	God_Seo_Growth_Snippets::save( array( 'id' => $id, 'title' => 't276 rev', 'type' => 'html', 'location' => 'footer', 'code' => '<!-- v2 -->', 'active' => 1, 'priority' => 5, 'users' => 'logged_in', 'ids' => '12,34' ) );
	$r  = God_Seo_Growth_Coder_Pro::restore_revision( $id, 0 );
	$sn = God_Seo_Growth_Snippets::all()[ $id ];
	god_assert( ! empty( $r['ok'] ), 'Restore ok' );
	god_assert_same( '<!-- v1 -->', $sn['code'], 'Old code back' );
	god_assert_same( 'logged_in', $sn['conditions']['users'], 'User condition kept' );
	god_assert_same( array( 12, 34 ), $sn['conditions']['ids'], 'Post ID condition kept' );
	god_assert_same( 5, (int) $sn['priority'], 'Priority kept' );
	god_assert_same( 1, (int) $sn['active'], 'HTML snippet stays active' );
} );
