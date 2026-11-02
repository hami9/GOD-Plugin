<?php
/**
 * Follow-up: atomic AI daily cap reservation, release on pre-provider failure, provider-aware cache key.
 */

function god_t94_with_ai( $ai, $cap, $fn ) {
	$orig_ai  = get_option( 'god_seo_ai', null );
	$orig_g   = get_option( 'god_seo_growth_settings', null );
	update_option( 'god_seo_ai', $ai );
	God_Seo_Growth_Data::save_settings( array( 'ai_daily_cap' => $cap, 'ai_mode' => 'economy' ) );
	delete_option( 'god_seo_ai_day_' . current_time( 'Ymd' ) );
	try {
		$fn();
	} finally {
		null === $orig_ai ? delete_option( 'god_seo_ai' ) : update_option( 'god_seo_ai', $orig_ai );
		null === $orig_g ? delete_option( 'god_seo_growth_settings' ) : update_option( 'god_seo_growth_settings', $orig_g );
		delete_option( 'god_seo_ai_day_' . current_time( 'Ymd' ) );
		remove_all_filters( 'pre_http_request' );
	}
}

function &god_t94_mock() {
	static $calls;
	$calls = 0;
	add_filter(
		'pre_http_request',
		function () use ( &$calls ) {
			$calls++;
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => 'ok' ) ) ), 'usage' => array( 'prompt_tokens' => 1, 'completion_tokens' => 1 ) ) ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		},
		10,
		3
	);
	return $calls;
}

$god_t94_ai = array( 'api_key' => 'sk-test-94', 'base_url' => 'https://api.avalai.ir/v1' );

god_test( 'AI cap: 5 reservation attempts with cap=3 -> exactly 3 succeed', function () use ( $god_t94_ai ) {
	god_t94_with_ai(
		$god_t94_ai,
		3,
		function () {
			$ok = 0;
			for ( $i = 0; $i < 5; $i++ ) {
				if ( God_Seo_Growth_Ai::reserve() ) {
					$ok++;
				}
			}
			god_assert_same( 3, $ok, 'reservations granted' );
			god_assert_same( 3, God_Seo_Growth_Ai::today_count(), 'counter stops at cap' );
			god_assert( God_Seo_Growth_Ai::daily_cap_reached(), 'cap reached' );
			// A stale object-cache copy must not let extra requests through.
			wp_cache_set( 'god_seo_ai_day_' . current_time( 'Ymd' ), '0', 'options' );
			god_assert( ! God_Seo_Growth_Ai::reserve(), 'stale cache cannot bypass the SQL gate' );
			God_Seo_Growth_Ai::release();
			god_assert( God_Seo_Growth_Ai::reserve(), 'released slot can be reused' );
			god_assert( ! God_Seo_Growth_Ai::reserve(), 'and only once' );
		}
	);
} );

god_test( 'AI cap: chat()/ask() stop at the cap and only provider calls are counted', function () use ( $god_t94_ai ) {
	god_t94_with_ai(
		$god_t94_ai,
		2,
		function () {
			$calls = &god_t94_mock();
			$r     = array();
			for ( $i = 0; $i < 4; $i++ ) {
				$r[] = God_Seo_Growth_Ai::ask( 'keywords', 'prompt number ' . $i . ' ' . wp_generate_password( 8, false ) );
			}
			god_assert_same( 2, $calls, 'provider reached twice' );
			god_assert( $r[0]['success'] && $r[1]['success'] && ! $r[2]['success'] && ! $r[3]['success'], 'third and fourth blocked' );
			god_assert_same( 2, God_Seo_Growth_Ai::today_count(), 'counter == provider calls' );
			$c = god_seo()->ai->chat( 'direct call' );
			god_assert( ! $c['success'] && 2 === $calls, 'direct chat() also blocked by the shared cap' );
		}
	);
} );

god_test( 'AI cap: pre-provider failure releases the reservation', function () {
	god_t94_with_ai(
		array( 'api_key' => 'sk-test-94', 'base_url' => 'http://127.0.0.1/v1' ), // blocked endpoint
		3,
		function () {
			$calls = &god_t94_mock();
			$r     = God_Seo_Growth_Ai::ask( 'keywords', 'blocked endpoint prompt' );
			god_assert( ! $r['success'], 'call fails' );
			god_assert_same( 0, $calls, 'provider never reached' );
			god_assert_same( 0, God_Seo_Growth_Ai::today_count(), 'reservation released' );
			$c = god_seo()->ai->chat( 'direct blocked' );
			god_assert( ! $c['success'] && 0 === God_Seo_Growth_Ai::today_count(), 'direct chat() never reserves for a blocked endpoint' );
		}
	);
} );

god_test( 'AI cache key differs per provider and model', function () {
	$a = God_Seo_Growth_Ai::cache_key( 'keywords', 'm1', 'p', 'https://api.avalai.ir/v1' );
	$b = God_Seo_Growth_Ai::cache_key( 'keywords', 'm1', 'p', 'https://api.openai.com/v1' );
	$c = God_Seo_Growth_Ai::cache_key( 'keywords', 'm2', 'p', 'https://api.avalai.ir/v1' );
	god_assert( $a !== $b && $a !== $c && $b !== $c, 'distinct keys' );
	god_assert_same( $a, God_Seo_Growth_Ai::cache_key( 'keywords', 'm1', 'p', 'https://api.avalai.ir/v1/' ), 'trailing slash normalised' );
} );
