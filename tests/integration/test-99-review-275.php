<?php

// v2.7.5 fixes found on the live site review.

class God_T_Fake_Requests {
	public static $calls = array();
	public static function request( $url, $headers = array(), $data = array(), $type = 'GET', $options = array() ) {
		self::$calls[] = array( $url, $type, $options['timeout'] );
		if ( false !== strpos( $url, 'boom' ) ) {
			throw new Error( 'transport died' );
		}
		$r              = new stdClass();
		$r->status_code = 200;
		$r->headers     = array( 'content-length' => '123' );
		return $r;
	}
}

god_test( 'Speed: HEAD checks work on hosts without curl_multi (sequential fallback)', function () {
	add_filter( 'god_seo_http_parallel', '__return_false' );
	god_assert( ! God_Seo_Growth_Http::can_parallel(), 'Filter forces the sequential path' );
	remove_filter( 'god_seo_http_parallel', '__return_false' );

	$m = new ReflectionMethod( 'God_Seo_Growth_Http', 'request_sequential' );
	$m->setAccessible( true );
	God_T_Fake_Requests::$calls = array();
	$res = $m->invoke(
		null,
		'God_T_Fake_Requests',
		array(
			0 => array( 'url' => 'https://example.com/a.js', 'type' => 'HEAD', 'headers' => array(), 'options' => array() ),
			1 => array( 'url' => 'https://example.com/boom.css', 'type' => 'HEAD', 'headers' => array(), 'options' => array() ),
		),
		array( 'timeout' => 10 )
	);
	god_assert_same( 200, $res[0]->status_code, 'First URL answered' );
	god_assert_same( null, $res[1], 'A transport Error on one URL does not abort the report' );
	god_assert_same( 5, God_T_Fake_Requests::$calls[0][2], 'Fallback uses a shorter timeout' );

	$src = file_get_contents( dirname( __DIR__, 2 ) . '/includes/growth/class-growth-http.php' );
	god_assert( ! preg_match( '/request_multiple[^;]*;\s*\}\s*catch\s*\(\s*Exception/s', $src ), 'request_multiple failures are caught as Throwable' );
} );

god_test( 'AI bots: saving the policy keeps exact bot names so Disallow works', function () {
	god_as_user( 'administrator' );
	$res = god_rest(
		'POST',
		'/god-seo/v1/save-settings',
		array(
			'group'  => 'god_seo_options',
			'values' => array(
				'ai_bots_policy' => array(
					'GPTBot' => 'disallow',
					'CCBot'  => 'disallow',
					'ClaudeBot' => 'allow',
					'EvilBot' => 'disallow',
				),
			),
		)
	);
	$pol = get_option( 'god_seo_options' )['ai_bots_policy'];
	god_assert_same( 'disallow', isset( $pol['GPTBot'] ) ? $pol['GPTBot'] : 'missing', 'GPTBot kept its case' );
	god_assert( ! isset( $pol['gptbot'] ), 'No lowercased key stored' );
	god_assert( ! isset( $pol['EvilBot'] ), 'Unknown bots are dropped' );

	$robots = apply_filters( 'robots_txt', '', '1' );
	god_assert( false !== strpos( $robots, "User-agent: GPTBot\nDisallow: /" ), 'robots.txt disallows GPTBot' );
	god_assert( false !== strpos( $robots, "User-agent: ClaudeBot\nAllow: /" ), 'robots.txt allows ClaudeBot' );
} );

god_test( 'AI bots: upgrade repairs policies saved lowercased by older versions', function () {
	$opts                   = get_option( 'god_seo_options' );
	$opts['ai_bots_policy'] = array( 'gptbot' => 'allow', 'ccbot' => 'disallow', 'bytespider' => 'disallow', 'oai-searchbot' => 'allow' );
	update_option( 'god_seo_options', $opts );
	God_Seo_Installer::repair_ai_bots_policy();
	$pol = get_option( 'god_seo_options' )['ai_bots_policy'];
	god_assert_same( 'disallow', $pol['CCBot'] );
	god_assert_same( 'disallow', $pol['Bytespider'] );
	god_assert_same( 'allow', $pol['OAI-SearchBot'] );
	god_assert( ! isset( $pol['ccbot'] ), 'Lowercased keys removed' );
} );

god_test( 'Security: trap usernames on the WooCommerce login form do not ban the IP', function () {
	God_Seo_Security_Loader::maybe_upgrade();
	God_Seo_Security_Data::save_settings( array( 'brute_force_enabled' => 1, 'brute_honey_usernames' => "root\ntest\nuser" ) );
	$ip = '203.0.113.177';
	God_Seo_Security_Data::unblock_ip( $ip, false );
	$_SERVER['REMOTE_ADDR'] = $ip;
	God_Seo_Security_Loader::reset_ip_cache();

	// Front-end form (my-account): not a bot surface.
	add_filter( 'god_sec_is_bot_login_surface', '__return_false' );
	$res = God_Seo_Security_Login::check_brute_force_before_auth( null, 'user', 'x' );
	remove_filter( 'god_sec_is_bot_login_surface', '__return_false' );
	god_assert( ! is_wp_error( $res ) || 'god_sec_honey_user' !== $res->get_error_code(), 'Trap not triggered on WooCommerce login' );
	god_assert( ! God_Seo_Security_Data::ip_status( $ip )['blocked'], 'Shared office IP stays unblocked' );

	// wp-login.php: still trapped.
	add_filter( 'god_sec_is_bot_login_surface', '__return_true' );
	$res = God_Seo_Security_Login::check_brute_force_before_auth( null, 'user', 'x' );
	remove_filter( 'god_sec_is_bot_login_surface', '__return_true' );
	god_assert( is_wp_error( $res ) && 'god_sec_honey_user' === $res->get_error_code(), 'Trap still works on wp-login.php' );
	God_Seo_Security_Data::unblock_ip( $ip, false );
} );

god_test( 'Security: 2FA code field is also shown on the WooCommerce login form', function () {
	god_assert( false !== has_action( 'woocommerce_login_form', array( 'God_Seo_Security_Totp', 'render_login_totp_field' ) ), 'Field hooked on woocommerce_login_form' );
} );

god_test( 'Rocket: changing Rocket settings purges cached pages', function () {
	$dir = God_Seo_Speed_Engine::cache_base_dir();
	wp_mkdir_p( $dir );
	$file = $dir . 'god-t-stale-page.html';
	file_put_contents( $file, '<html>old</html>' );
	$opts = get_option( 'god_seo_speed', array() );
	$opts = is_array( $opts ) ? $opts : array();
	$opts['god_t_marker'] = wp_generate_password( 8, false );
	update_option( 'god_seo_speed', $opts );
	god_assert( ! file_exists( $file ), 'Stale cached page removed after a settings change' );
} );

god_test( 'Rocket: WooCommerce CRUD product updates purge the product cache', function () {
	foreach ( array( 'woocommerce_update_product', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product_variation' ) as $hook ) {
		god_assert( (bool) has_action( $hook ), $hook . ' is hooked' );
	}
} );

god_test( 'SEO: sitemap pages use a stable order and WooCommerce private pages are excluded', function () {
	$root = dirname( __DIR__, 2 ) . '/includes/';
	god_assert_contains( "'ID'       => 'DESC'", file_get_contents( $root . 'modules/class-sitemap.php' ), 'ID tiebreak in sitemap query' );
	god_assert( method_exists( 'God_Seo_Ownership', 'is_wc_private_page' ), 'Helper exists' );
	if ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'cart' ) > 0 ) {
		$st = God_Seo_Ownership::post_index_state( wc_get_page_id( 'cart' ) );
		god_assert( ! $st['indexable'], 'Cart page is not indexable' );
	}
} );
