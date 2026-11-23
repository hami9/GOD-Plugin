<?php
/**
 * Regression suite for v2.6.2 full audit fixes (helper JSON escaping, Link Genius nesting,
 * Persian %XX redirections, REST capability scopes, WAF path normalization, Growth UI/UX & nav).
 */

god_test( 'Audit v2.6.2: json_for_script escapes U+2028/U+2029 and </script>', function () {
	$payload = array(
		'text' => "line1\xe2\x80\xa8line2\xe2\x80\xa9</script><script>alert(1)</script>",
	);
	$json = God_Seo_Helper::json_for_script( $payload );
	god_assert_not_contains( "\xe2\x80\xa8", $json, 'raw U+2028 stripped/escaped' );
	god_assert_not_contains( "\xe2\x80\xa9", $json, 'raw U+2029 stripped/escaped' );
	god_assert_contains( '\\u2028', $json, 'U+2028 hex-escaped' );
	god_assert_contains( '\\u2029', $json, 'U+2029 hex-escaped' );
	god_assert_not_contains( '</script>', $json, 'closing script tag escaped' );
} );

god_test( 'Audit v2.6.2: Link Genius does not nest auto-links across sequential rules', function () {
	global $wpdb;
	$table = $wpdb->prefix . 'god_seo_auto_links';
	$pid   = wp_insert_post(
		array(
			'post_title'   => 'AutoLink Test Post',
			'post_content' => '<p>بررسی تخصصی گوشی سامسونگ و خرید اینترنتی امروز.</p>',
			'post_status'  => 'publish',
		)
	);
	$wpdb->insert(
		$table,
		array(
			'keyword'    => 'گوشی سامسونگ',
			'variations' => '',
			'target_url' => home_url( '/samsung-phones/' ),
			'max_links'  => 1,
			'new_tab'    => 0,
			'nofollow'   => 0,
			'status'     => 'active',
			'created_at' => current_time( 'mysql' ),
		)
	);
	$r1 = (int) $wpdb->insert_id;
	$wpdb->insert(
		$table,
		array(
			'keyword'    => 'سامسونگ',
			'variations' => '',
			'target_url' => home_url( '/samsung-brand/' ),
			'max_links'  => 1,
			'new_tab'    => 0,
			'nofollow'   => 0,
			'status'     => 'active',
			'created_at' => current_time( 'mysql' ),
		)
	);
	$r2 = (int) $wpdb->insert_id;

	$prev_query              = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null;
	$prev_the_query          = isset( $GLOBALS['wp_the_query'] ) ? $GLOBALS['wp_the_query'] : null;
	$prev_post               = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
	$GLOBALS['wp_query']     = new WP_Query( array( 'p' => $pid ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post']         = get_post( $pid );
	setup_postdata( $GLOBALS['post'] );

	try {
		$lg  = new God_Seo_Link_Genius();
		$out = $lg->apply_auto_links_and_attributes( '<p>بررسی تخصصی گوشی سامسونگ و خرید اینترنتی امروز.</p>' );
		god_assert_contains( '/samsung-phones/', $out, 'first rule linked full phrase' );
		god_assert_not_contains( '/samsung-brand/', $out, 'second overlapping rule did not nest inside first <a>' );
		god_assert( 1 === preg_match_all( '/<a\b/i', $out ), 'exact single <a> element emitted' );
	} finally {
		$wpdb->delete( $table, array( 'id' => $r1 ), array( '%d' ) );
		$wpdb->delete( $table, array( 'id' => $r2 ), array( '%d' ) );
		wp_delete_post( $pid, true );
		$GLOBALS['wp_query']     = $prev_query;
		$GLOBALS['wp_the_query'] = $prev_the_query;
		$GLOBALS['post']         = $prev_post;
		wp_reset_postdata();
	}
} );

god_test( 'Audit v2.6.2: Percent-encoded Persian source_url preserved and AI credit masked for editors', function () {
	global $wpdb;
	god_as_user( 'administrator' );
	$encoded_src = '/%D8%B3%D9%84%D8%A7%D9%85-%D8%AF%D9%86%DB%8C%D8%A7/';
	$res         = god_rest(
		'POST',
		'/god-seo/v1/redirections',
		array(
			'source_url'  => $encoded_src,
			'target_url'  => home_url( '/target-page/' ),
			'header_code' => 301,
			'match_type'  => 'exact',
		)
	);
	god_assert_same( 200, $res->get_status() );
	$data = $res->get_data();
	god_assert( ! empty( $data['success'] ) && ! empty( $data['id'] ), 'redirect created' );
	$rid = (int) $data['id'];
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT source_url FROM {$wpdb->prefix}god_seo_redirections WHERE id = %d", $rid ), ARRAY_A );
	god_assert_same( $encoded_src, $row['source_url'], '%XX sequences preserved verbatim in redirection rule' );
	$wpdb->delete( $wpdb->prefix . 'god_seo_redirections', array( 'id' => $rid ), array( '%d' ) );

	// Editor with god_seo_use_content_ai can check AI status but never receives billing/credit payload.
	$ed_id = god_make_user( 'editor' );
	$ed_u  = new WP_User( $ed_id );
	$ed_u->add_cap( 'god_seo_use_content_ai' );
	wp_set_current_user( $ed_id );
	$ai_res  = god_rest( 'POST', '/god-seo/v1/avalai-check', array() );
	$ai_data = $ai_res->get_data();
	god_assert_same( 200, $ai_res->get_status(), 'editor with content AI cap allowed to ping avalai-check' );
	god_assert( array_key_exists( 'credit', $ai_data ) && null === $ai_data['credit'], 'billing credit masked for non-admin user' );
	wp_set_current_user( 0 );
} );

god_test( 'Audit v2.6.2: GEO blank AI source labeled cleanly & Statistics shows 12 balanced KPIs', function () {
	global $wpdb;
	god_as_user( 'administrator' );
	$today = current_time( 'Y-m-d' );
	$t     = $wpdb->prefix . 'god_seo_traffic';
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$t} (day, channel, source, path, post_id, views, visitors, entries, bounces) VALUES (%s, 'ai', '', '/test-ai-blank/', 0, 5, 4, 3, 1)", $today ) );
	try {
		$geo  = God_Seo_Growth_Content::report_geo();
		$bars = array();
		foreach ( (array) $geo['sections'] as $sec ) {
			if ( isset( $sec['type'] ) && 'bars' === $sec['type'] && ! empty( $sec['items'] ) ) {
				$bars = array_merge( $bars, $sec['items'] );
			}
		}
		god_assert( ! empty( $bars ), 'GEO bar chart populated' );
		foreach ( $bars as $b ) {
			god_assert( '' !== trim( (string) $b['label'] ), 'GEO AI engine label never blank' );
		}

		$stats = God_Seo_Growth_Statistics::report();
		god_assert_same( 12, count( $stats['kpis'] ), 'Statistics report emits 12 balanced KPI cards' );
	} finally {
		$wpdb->delete( $t, array( 'day' => $today, 'channel' => 'ai', 'path' => '/test-ai-blank/' ) );
	}
} );

god_test( 'Audit v2.6.2: Non-admin navigation avoids 403 titles slug, active menu covers god-security, WAF normalizes ///', function () {
	god_as_user( 'editor' );
	$sec_ed = God_Seo_Admin_Navigation::sections();
	god_assert_same( 'god-seo-ai', $sec_ed['seo'][1], 'Editor SEO section points to editor-accessible god-seo-ai' );

	god_as_user( 'administrator' );
	$old_get      = $_GET;
	$_GET['page'] = 'god-security';
	$admin        = new God_Seo_Admin();
	god_assert_same( 'god-security', $admin->active_admin_menu( '' ), 'active_admin_menu highlights god-security' );
	$_GET         = $old_get;

	$fw_res = God_Seo_Security_Firewall::evaluate_request(
		array(
			'ip'            => '198.51.100.88',
			'uri'           => '///wp-content/.env',
			'query'         => '',
			'method'        => 'GET',
			'ua'            => 'Mozilla/5.0',
			'post_raw'      => '',
			'is_user_admin' => false,
			'is_editor'     => false,
			'is_login_path' => false,
		)
	);
	god_assert( empty( $fw_res['allow'] ), 'WAF catches multi-slash obfuscated .env probe' );
} );
