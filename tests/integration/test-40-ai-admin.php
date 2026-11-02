<?php
/**
 * F02/F03/F18/F28: AI configuration privileges, endpoint policy, IndexNow outcomes.
 */

define( 'GOD_T40_KEY', 'sk-test-SECRET1234' );

/** Run $fn with god_seo_ai / IndexNow options set, restoring them afterwards. */
function god_t40_with_options( $ai, $fn ) {
	$orig_ai  = get_option( 'god_seo_ai', null );
	$orig_idx = get_option( 'god_seo_instant_indexing', null );
	update_option( 'god_seo_ai', $ai );
	try {
		$fn();
	} finally {
		null === $orig_ai ? delete_option( 'god_seo_ai' ) : update_option( 'god_seo_ai', $orig_ai );
		null === $orig_idx ? delete_option( 'god_seo_instant_indexing' ) : update_option( 'god_seo_instant_indexing', $orig_idx );
		remove_all_filters( 'pre_http_request' );
	}
}

/** Record every outbound request and answer with $code. Returns a reference to the call log. */
function &god_t40_http_mock( $code = 200, $body = '{}' ) {
	static $calls;
	$calls = array();
	add_filter(
		'pre_http_request',
		function ( $pre, $args, $url ) use ( &$calls, $code, $body ) {
			$calls[] = array(
				'url'  => $url,
				'auth' => isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '',
			);
			return array(
				'headers'  => array(),
				'body'     => $body,
				'response' => array( 'code' => $code, 'message' => 'Mock' ),
				'cookies'  => array(),
				'filename' => null,
			);
		},
		10,
		3
	);
	return $calls;
}

god_test( 'F02: stored AI key is never printed into the admin page (author and admin)', function () {
	god_t40_with_options(
		array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://api.avalai.ir/v1' ),
		function () {
			foreach ( array( 'author', 'editor', 'administrator' ) as $role ) {
				god_as_user( $role );
				$_GET['page'] = 'god-seo';
				$html         = god_capture( function () {
					( new God_Seo_Admin() )->render_admin_app();
				} );
				unset( $_GET['page'] );
				god_assert( strlen( $html ) > 500, "page rendered for {$role}" );
				god_assert_not_contains( GOD_T40_KEY, $html, "{$role}:" );
				if ( 'administrator' !== $role ) {
					god_assert_not_contains( 'god-seo-avalai-key', $html, "{$role} must not see key field:" );
					god_assert_not_contains( 'god-seo-view-speed', $html, "{$role} must not see admin views:" );
				} else {
					god_assert_contains( 'god-seo-avalai-key', $html );
					god_assert_contains( 'ذخیره شده', $html, 'admin sees masked placeholder' );
				}
			}
		}
	);
} );

god_test( 'F02: contributor/author avalai-check cannot persist credentials or use submitted ones', function () {
	$orig = array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://api.avalai.ir/v1' );
	god_t40_with_options(
		$orig,
		function () use ( $orig ) {
			$calls = &god_t40_http_mock( 401 );
			foreach ( array( 'contributor', 'author' ) as $role ) {
				god_as_user( $role );
				$res = god_rest( 'POST', '/god-seo/v1/avalai-check', array( 'api_key' => 'sk-evil-0000', 'base_url' => 'https://evil.example.com/v1' ) );
				god_assert_same( $orig['api_key'], get_option( 'god_seo_ai' )['api_key'], "{$role} key unchanged" );
				god_assert_same( $orig['base_url'], get_option( 'god_seo_ai' )['base_url'], "{$role} base unchanged" );
				god_assert_not_contains( 'sk-evil-0000', wp_json_encode( $res->get_data() ), 'response' );
			}
			foreach ( $calls as $c ) {
				god_assert_not_contains( 'sk-evil-0000', $c['auth'], 'submitted key must not be used' );
				god_assert_not_contains( 'evil.example.com', $c['url'], 'submitted base must not be used' );
			}
		}
	);
} );

god_test( 'F02: administrator avalai-check tests without saving', function () {
	$orig = array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://api.avalai.ir/v1' );
	god_t40_with_options(
		$orig,
		function () use ( $orig ) {
			god_t40_http_mock( 401 );
			god_as_user( 'administrator' );
			god_rest( 'POST', '/god-seo/v1/avalai-check', array( 'api_key' => 'sk-new-99999999', 'base_url' => 'https://example.com/v1' ) );
			god_assert_same( $orig['api_key'], get_option( 'god_seo_ai' )['api_key'], 'key unchanged' );
			god_assert_same( $orig['base_url'], get_option( 'god_seo_ai' )['base_url'], 'base unchanged' );
			$res = god_rest( 'POST', '/god-seo/v1/avalai-check', array( 'api_key' => 'sk-new-99999999', 'base_url' => 'http://127.0.0.1:8080/v1' ) );
			god_assert_same( false, $res->get_data()['connected'], 'private base rejected' );
		}
	);
} );

god_test( 'F02: contributor cannot reach settings, module, role or import routes', function () {
	god_t40_with_options(
		array( 'api_key' => GOD_T40_KEY ),
		function () {
			foreach ( array( 'contributor', 'author', 'editor' ) as $role ) {
				god_as_user( $role );
				$checks = array(
					array( '/god-seo/v1/save-settings', array( 'group' => 'god_seo_ai', 'values' => array( 'api_key' => 'x-hacked-key' ) ) ),
					array( '/god-seo/v1/toggle-module', array( 'module_id' => 'sitemap', 'enabled' => false ) ),
					array( '/god-seo/v1/tools-action', array( 'tool' => 'save_roles', 'matrix' => array( 'contributor' => array( 'god_seo_manage_roles' ) ) ) ),
					array( '/god-seo/v1/tools-action', array( 'tool' => 'import_settings_json', 'json_data' => '{"god_seo_options":{"x":1}}' ) ),
					array( '/god-seo/v1/tools-action', array( 'tool' => 'export_settings_json' ) ),
				);
				foreach ( $checks as $c ) {
					$res = god_rest( 'POST', $c[0], $c[1] );
					god_assert_same( 403, $res->get_status(), "{$role} {$c[0]}" );
				}
			}
			god_assert_same( GOD_T40_KEY, get_option( 'god_seo_ai' )['api_key'], 'key untouched' );
			god_assert( ! get_role( 'contributor' )->has_cap( 'god_seo_manage_roles' ), 'role cap not granted' );
		}
	);
} );

god_test( 'F03: saving a private/loopback/metadata AI base_url is rejected', function () {
	god_t40_with_options(
		array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://api.avalai.ir/v1' ),
		function () {
			god_as_user( 'administrator' );
			foreach ( array( 'http://127.0.0.1:8080/v1', 'https://169.254.169.254/', 'https://localhost/v1' ) as $bad ) {
				$res = god_rest( 'POST', '/god-seo/v1/save-settings', array( 'group' => 'god_seo_ai', 'values' => array( 'base_url' => $bad ) ) );
				god_assert_same( false, $res->get_data()['success'], "rejected {$bad}" );
				god_assert_same( 'https://api.avalai.ir/v1', get_option( 'god_seo_ai' )['base_url'], "unchanged after {$bad}" );
			}
		}
	);
} );

god_test( 'F18: AI save keeps the key on empty submit, is non-autoload and never echoed', function () {
	global $wpdb;
	god_t40_with_options(
		array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://api.avalai.ir/v1' ),
		function () use ( $wpdb ) {
			god_as_user( 'administrator' );
			$res = god_rest( 'POST', '/god-seo/v1/save-settings', array( 'group' => 'god_seo_ai', 'values' => array( 'api_key' => '', 'brand_name' => 'Acme' ) ) );
			god_assert_same( true, $res->get_data()['success'] );
			god_assert_same( GOD_T40_KEY, get_option( 'god_seo_ai' )['api_key'], 'empty key keeps existing' );
			god_assert_same( 'Acme', get_option( 'god_seo_ai' )['brand_name'] );
			god_assert_not_contains( GOD_T40_KEY, wp_json_encode( $res->get_data() ) );
			wp_cache_delete( 'alloptions', 'options' );
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'god_seo_ai' ) );
			god_assert( in_array( $autoload, array( 'no', 'off' ), true ), 'autoload is ' . $autoload );
		}
	);
} );

god_test( 'F03: AvalAI client sends nothing to a private base_url', function () {
	god_t40_with_options(
		array( 'api_key' => GOD_T40_KEY, 'base_url' => 'http://127.0.0.1:8080/v1' ),
		function () {
			$calls = &god_t40_http_mock( 200, '{"choices":[{"message":{"content":"x"}}]}' );
			$chat  = god_seo()->ai->chat( 'hello' );
			god_assert_same( false, $chat['success'], 'chat refused' );
			$credit = god_seo()->ai->check_credit();
			god_assert_same( false, $credit['connected'], 'check_credit refused' );
			update_option( 'god_seo_ai', array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://169.254.169.254/latest' ) );
			god_seo()->ai->chat( 'hello' );
			god_seo()->ai->check_credit();
			god_assert_same( array(), $calls, 'no outbound request was made' );
		}
	);
} );

god_test( 'F03: a custom provider key is never sent to the fixed AvalAI credit endpoint', function () {
	god_t40_with_options(
		array( 'api_key' => GOD_T40_KEY, 'base_url' => 'https://example.com/v1' ),
		function () {
			$calls = &god_t40_http_mock( 401 );
			god_seo()->ai->check_credit();
			foreach ( $calls as $c ) {
				god_assert( God_Seo_Avalai_Client::CREDIT_URL !== $c['url'], 'credit URL contacted for custom provider' );
			}
		}
	);
} );

god_test( 'F28: IndexNow 403 is reported as failed, not success', function () {
	god_t40_with_options(
		array(),
		function () {
			update_option( 'god_seo_instant_indexing', array( 'api_key' => 'abc123abc123abc123abc123abc123ab' ) );
			god_t40_http_mock( 403 );
			$res = God_Seo_Instant_Indexing::submit_urls( array( home_url( '/a/' ) ), true );
			god_assert_same( false, $res['success'] );
			god_assert_same( 'failed', $res['status'] );
			god_assert_same( 403, $res['code'] );
			god_assert_same( 'failed', get_option( 'god_seo_instant_indexing' )['history'][0]['status'] );

			remove_all_filters( 'pre_http_request' );
			god_t40_http_mock( 200 );
			$ok = God_Seo_Instant_Indexing::submit_urls( array( home_url( '/b/' ) ), true );
			god_assert_same( 'accepted', $ok['status'] );
			god_assert_same( true, $ok['success'] );

			remove_all_filters( 'pre_http_request' );
			add_filter( 'pre_http_request', function () {
				return new WP_Error( 'http_request_failed', 'boom' );
			} );
			$err = God_Seo_Instant_Indexing::submit_urls( array( home_url( '/c/' ) ), true );
			god_assert_same( 'failed', $err['status'] );
			god_assert_contains( 'boom', $err['message'] );
		}
	);
} );

god_test( 'F28: non-blocking IndexNow submit is "sent", never a fabricated 202', function () {
	god_t40_with_options(
		array(),
		function () {
			update_option( 'god_seo_instant_indexing', array( 'api_key' => 'abc123abc123abc123abc123abc123ab' ) );
			god_t40_http_mock( 200 );
			$res = God_Seo_Instant_Indexing::submit_urls( array( home_url( '/d/' ) ), false );
			god_assert_same( 'sent', $res['status'] );
			god_assert_same( 0, $res['code'] );
			god_assert_not_contains( 'queued', $res['message'] );
		}
	);
} );
