<?php
/**
 * Shared helpers: script-safe JSON, public excerpts, outbound URL policy.
 */

god_test( 'helpers: plugin is active and core classes load', function () {
	god_assert( class_exists( 'God_Seo_Main' ), 'God_Seo_Main missing' );
	god_assert( class_exists( 'God_Seo_Http_Policy' ), 'God_Seo_Http_Policy missing' );
} );

god_test( 'F01 helper: json_for_script escapes script-closing payloads', function () {
	$payloads = array( '</script><img src=x onerror=alert(1)>', '</SCRIPT >', '<!--<script>', "a'b\"c&d", "\xe2\x80\xa8" );
	foreach ( $payloads as $p ) {
		$json = God_Seo_Helper::json_for_script( array( 'name' => $p ) );
		god_assert( false === stripos( $json, '</script' ), 'closing tag leaked: ' . $json );
		god_assert( false === strpos( $json, '<' ), '< not escaped: ' . $json );
		god_assert_same( $p, json_decode( $json, true )['name'], 'round-trip' );
	}
	god_assert_same( '{"a":"تست"}', God_Seo_Helper::json_for_script( array( 'a' => 'تست' ) ), 'unicode kept readable' );
} );

god_test( 'F04 helper: public_excerpt is empty for password-protected posts', function () {
	$id = wp_insert_post(
		array(
			'post_title'    => 'Protected',
			'post_content'  => 'SECRET-MARKER-123 body text',
			'post_status'   => 'publish',
			'post_password' => 'pw',
		)
	);
	god_assert_same( '', God_Seo_Helper::public_excerpt( $id ) );
	god_assert( ! God_Seo_Helper::is_post_publicly_readable( $id ), 'protected post must not be public' );
	god_assert_not_contains( 'SECRET-MARKER-123', God_Seo_Helper::replace_vars( '%excerpt%', get_post( $id ) ) );
	wp_delete_post( $id, true );

	$id = wp_insert_post(
		array(
			'post_title'   => 'Open',
			'post_content' => 'OPEN-MARKER body text',
			'post_status'  => 'publish',
		)
	);
	god_assert_contains( 'OPEN-MARKER', God_Seo_Helper::public_excerpt( $id ) );
	wp_delete_post( $id, true );
} );

god_test( 'F03/F23 helper: URL policy blocks private, loopback, metadata and odd schemes', function () {
	$bad = array(
		'http://127.0.0.1/x',
		'http://10.0.0.5/',
		'http://192.168.1.1/',
		'http://169.254.169.254/latest/meta-data/',
		'http://[::1]/',
		'http://100.64.1.1/',
		'file:///etc/passwd',
		'gopher://example.com/',
		'http://user:pass@example.com/',
		'http://8.8.8.8:22/',
	);
	foreach ( $bad as $u ) {
		god_assert( is_wp_error( God_Seo_Http_Policy::validate( $u, array( 'allow_self' => false ) ) ), 'should block ' . $u );
	}
	god_assert( true === God_Seo_Http_Policy::validate( 'https://8.8.8.8/' ), 'public IP allowed' );

	// Hostname that resolves to a private address is blocked (resolver stubbed).
	$stub = function ( $pre, $host ) {
		return 'internal.example' === $host ? array( '10.1.2.3' ) : $pre;
	};
	add_filter( 'god_seo_http_policy_resolve', $stub, 10, 2 );
	god_assert( is_wp_error( God_Seo_Http_Policy::validate( 'https://internal.example/' ) ), 'DNS to private blocked' );
	remove_filter( 'god_seo_http_policy_resolve', $stub, 10 );

	god_assert( is_wp_error( God_Seo_Http_Policy::validate_ai_endpoint( 'http://8.8.8.8/v1' ) ), 'AI endpoint requires https' );
	god_assert( is_wp_error( God_Seo_Http_Policy::validate_ai_endpoint( home_url( '/v1' ) ) ), 'AI endpoint cannot be this site' );
	god_assert( true === God_Seo_Http_Policy::ssl_verify( 'https://example.com/' ), 'TLS verify on' );
} );
