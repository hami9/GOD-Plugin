<?php
/**
 * 2.4.2 follow-up review: AI quota initialization race; static front page
 * bypassing the shared indexability policy.
 */

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once GOD_SEO_PATH . 'includes/class-seo-ownership.php';
}

/** Run with a temporary daily cap and a clean counter for today. */
function god_t96_with_cap( $cap, $fn ) {
	global $wpdb;
	$growth_before = get_option( 'god_seo_growth' );
	$growth        = is_array( $growth_before ) ? $growth_before : array();
	$growth['ai_daily_cap'] = $cap;
	update_option( 'god_seo_growth', $growth, false );
	$key = 'god_seo_ai_day_' . current_time( 'Ymd' );
	$wpdb->delete( $wpdb->options, array( 'option_name' => $key ) );
	wp_cache_delete( $key, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	try {
		$fn( $key );
	} finally {
		$wpdb->delete( $wpdb->options, array( 'option_name' => $key ) );
		wp_cache_delete( $key, 'options' );
		if ( false === $growth_before ) {
			delete_option( 'god_seo_growth' );
		} else {
			update_option( 'god_seo_growth', $growth_before, false );
		}
	}
}

god_test( 'AI quota: racing initialization of a missing counter cannot reset a reservation (cap=1)', function () {
	$ref = new ReflectionMethod( 'God_Seo_Growth_Ai', 'cap' );
	$ref->setAccessible( true );
	god_t96_with_cap(
		1,
		function ( $key ) use ( $ref ) {
			global $wpdb;
			if ( 1 !== (int) $ref->invoke( null ) ) {
				god_assert( false, 'test setup: cap option name differs, got cap ' . $ref->invoke( null ) );
			}
			// Interleave exactly as reported: when request B is about to run its
			// initialization INSERT, request A has already created and incremented
			// the counter.
			$injected = false;
			$hook     = function ( $sql ) use ( &$injected, $key, $wpdb ) {
				if ( ! $injected && false !== strpos( $sql, $key ) && preg_match( '/^\s*INSERT/i', $sql ) ) {
					$injected = true;
					$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')", $key ) );
				}
				return $sql;
			};
			add_filter( 'query', $hook );
			$b = God_Seo_Growth_Ai::reserve(); // Request B, racing A.
			remove_filter( 'query', $hook );
			god_assert( $injected, 'interleaving was exercised' );
			god_assert( ! $b, 'second reservation refused: A already holds the only slot' );
			god_assert_same( 1, God_Seo_Growth_Ai::today_count(), 'counter not reset by initialization' );
		}
	);
} );

god_test( 'AI quota: initialization never overwrites an existing counter; release and unlimited mode still work', function () {
	god_t96_with_cap(
		3,
		function ( $key ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '2', 'no')", $key ) );
			god_assert( God_Seo_Growth_Ai::reserve(), 'third slot' );
			god_assert_same( 3, God_Seo_Growth_Ai::today_count(), 'existing count kept and incremented' );
			god_assert( ! God_Seo_Growth_Ai::reserve(), 'cap reached' );
			God_Seo_Growth_Ai::release();
			god_assert_same( 2, God_Seo_Growth_Ai::today_count(), 'release gives a slot back' );
		}
	);
	god_t96_with_cap(
		0,
		function () {
			for ( $i = 0; $i < 5; $i++ ) {
				god_assert( God_Seo_Growth_Ai::reserve(), 'unlimited mode reserves #' . $i );
			}
			god_assert_same( 5, God_Seo_Growth_Ai::today_count(), 'unlimited still counts' );
		}
	);
} );

/** Make $id the static front page, render head and sitemap, restore. */
function god_t96_front_page( $id, $fn ) {
	$show  = get_option( 'show_on_front' );
	$front = get_option( 'page_on_front' );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $id );
	$GLOBALS['wp_query']     = new WP_Query( array( 'page_id' => $id ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post']         = get_post( $id );
	setup_postdata( $GLOBALS['post'] );
	try {
		$head = god_capture( function () {
			$fe = new God_Seo_Frontend();
			$fe->output_head_seo_tags();
		} );
		$fn( $head );
	} finally {
		update_option( 'show_on_front', $show );
		update_option( 'page_on_front', $front );
		$GLOBALS['wp_query']     = new WP_Query();
		$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
		wp_reset_postdata();
	}
}

god_test( 'Front page: explicit noindex and manual canonical on a static front page reach the head (matches sitemap)', function () {
	$id = wp_insert_post( array( 'post_title' => 'Front96', 'post_content' => 'x', 'post_status' => 'publish', 'post_type' => 'page' ) );
	update_post_meta( $id, '_god_seo_robots_rules', array( 'noindex' ) );
	update_post_meta( $id, '_god_seo_canonical', 'https://example.com/elsewhere/' );
	god_t96_front_page(
		$id,
		function ( $head ) use ( $id ) {
			god_assert( is_front_page(), 'is_front_page' );
			god_assert_contains( 'noindex', $head, 'head says noindex' );
			god_assert_contains( 'href="https://example.com/elsewhere/"', $head, 'manual canonical used' );
			god_assert( ! God_Seo_Ownership::post_in_sitemap( get_post( $id ) ), 'sitemap agrees: excluded' );
		}
	);
	wp_delete_post( $id, true );
} );

god_test( 'Front page: post-type default noindex applies; an ordinary front page stays indexable and self-canonical', function () {
	$id = wp_insert_post( array( 'post_title' => 'Front96b', 'post_content' => 'x', 'post_status' => 'publish', 'post_type' => 'page' ) );
	$titles_before = get_option( 'god_seo_titles' );
	$titles        = is_array( $titles_before ) ? $titles_before : array();

	unset( $titles['page_robots'] );
	try {
		update_option( 'god_seo_titles', array_merge( $titles, array( 'page_robots' => 'noindex,follow' ) ) );
		god_t96_front_page(
			$id,
			function ( $head ) {
				god_assert_contains( 'noindex', $head, 'post-type default noindex reaches the front page head' );
			}
		);

		update_option( 'god_seo_titles', $titles );
		god_t96_front_page(
			$id,
			function ( $head ) use ( $id ) {
				god_assert_not_contains( 'noindex', $head, 'ordinary front page indexable' );
				god_assert_contains( 'rel="canonical" href="' . esc_url( home_url( '/' ) ) . '"', $head, 'self canonical is the home URL' );
				god_assert( God_Seo_Ownership::post_in_sitemap( get_post( $id ) ), 'sitemap agrees: included' );
			}
		);
	} finally {
		if ( false === $titles_before ) {
			delete_option( 'god_seo_titles' );
		} else {
			update_option( 'god_seo_titles', $titles_before );
		}
		wp_delete_post( $id, true );
	}
} );
