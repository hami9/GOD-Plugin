<?php
/**
 * GOD Rocket: paginated archive pages are purged together with their base URL.
 */

/** Write a cache file for a URL path the way the engine does, and index it if paginated. */
function god_purge_cache_page( $path ) {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$file = God_Seo_Speed_Engine::cache_file_for_parts( array( 'host' => strtolower( $host ), 'path' => $path, 'device' => 'desktop' ) );
	$html = "<html>\n" . str_repeat( 'x', 300 ) . "\n</html>";
	$ref  = new ReflectionMethod( 'God_Seo_Speed_Engine', 'write_cache_file' );
	$ref->setAccessible( true );
	$ref->invoke( null, $file, $html );
	$reg = new ReflectionMethod( 'God_Seo_Speed_Engine', 'register_paginated_path' );
	$reg->setAccessible( true );
	$reg->invoke( null, strtolower( $host ), $path );
	return $file;
}

god_test( 'purge: saving a post purges its archives and their paginated pages, not unrelated ones', function () {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$cat  = wp_insert_term( 'god purge cat a', 'category' );
	$oth  = wp_insert_term( 'god purge cat b', 'category' );
	god_assert( ! is_wp_error( $cat ) && ! is_wp_error( $oth ), 'terms created' );
	$cat_id = (int) $cat['term_id'];
	$oth_id = (int) $oth['term_id'];

	$post_id = wp_insert_post( array( 'post_title' => 'god purge page post', 'post_status' => 'publish', 'post_category' => array( $cat_id ) ) );
	$cat_path = (string) wp_parse_url( get_term_link( $cat_id, 'category' ), PHP_URL_PATH );
	$oth_path = (string) wp_parse_url( get_term_link( $oth_id, 'category' ), PHP_URL_PATH );
	$home     = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$home     = '' === $home ? '/' : $home;

	// Pretty permalink pagination (the test site may use plain permalinks; build /page/N/ explicitly).
	$cat_base = trailingslashit( $cat_path );
	$oth_base = trailingslashit( $oth_path );
	$files    = array(
		'cat1'  => god_purge_cache_page( $cat_base ),
		'cat2'  => god_purge_cache_page( $cat_base . 'page/2/' ),
		'cat3'  => god_purge_cache_page( $cat_base . 'page/3/' ),
		'home2' => god_purge_cache_page( trailingslashit( $home ) . 'page/2/' ),
	);
	$keep = array(
		'oth1' => god_purge_cache_page( $oth_base ),
		'oth2' => god_purge_cache_page( $oth_base . 'page/2/' ),
	);
	foreach ( array_merge( $files, $keep ) as $k => $f ) {
		god_assert( is_file( $f ), 'precondition cached: ' . $k );
	}

	// The category link may lack pretty permalinks; only run the assertion on terms with pretty paths.
	if ( false !== strpos( $cat_base, '?' ) || '/' === $cat_base ) {
		throw new God_Test_Failure( 'unexpected category path ' . $cat_base );
	}

	$engine = new God_Seo_Speed_Engine();
	$engine->on_content_change_purge( $post_id );

	foreach ( $files as $k => $f ) {
		god_assert( ! file_exists( $f ), 'purged: ' . $k );
	}
	foreach ( $keep as $k => $f ) {
		god_assert( file_exists( $f ), 'unrelated kept: ' . $k );
	}

	// Cleanup.
	foreach ( $keep as $f ) {
		@unlink( $f );
	}
	foreach ( glob( God_Seo_Speed_Engine::cache_base_dir() . '*.pages' ) as $idx ) {
		@unlink( $idx );
	}
	wp_delete_post( $post_id, true );
	wp_delete_term( $cat_id, 'category' );
	wp_delete_term( $oth_id, 'category' );
} );
