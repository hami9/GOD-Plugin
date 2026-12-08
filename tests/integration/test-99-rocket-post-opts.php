<?php

// 2.7.7: per-post GOD Rocket options follow the global settings unless explicitly overridden.

function god_t_rpo_metabox_save( $post_id, $fields ) {
	god_as_user( 'administrator' );
	$_POST = array_merge( array( 'god_seo_metabox_nonce' => wp_create_nonce( 'god_seo_save_metabox' ) ), wp_slash( $fields ) );
	$mb    = new God_Seo_Metabox();
	$mb->save_metabox_data( $post_id, get_post( $post_id ) );
	$_POST = array();
}

god_test( 'Rocket post opts: old 9-key snapshot normalises to the honoured keys', function () {
	$old = array( 'minify_css' => 1, 'rucss' => 1, 'async_css' => 0, 'minify_js' => 0, 'defer_js' => 1, 'delay_js' => 0, 'lazyload_images' => 1, 'lazyload_iframes' => 1, 'lazyload_bg_css' => 1 );
	$n   = God_Seo_Speed_Engine::normalize_post_opts( $old );
	god_assert_same( array( 'minify' => 1, 'async_css' => 0, 'defer_js' => 1, 'delay_js' => 0 ), $n );
} );

god_test( 'Rocket post opts: saving the box stores only explicit overrides', function () {
	$id = wp_insert_post( array( 'post_title' => 'rpo save', 'post_status' => 'publish' ) );
	god_t_rpo_metabox_save( $id, array( 'god_rocket_side_present' => 1, 'god_rocket_post_opts' => array( 'minify' => '', 'async_css' => '', 'defer_js' => '0', 'delay_js' => '' ) ) );
	god_assert_same( array( 'defer_js' => 0 ), get_post_meta( $id, '_god_rocket_post_opts', true ), 'Only the override is stored' );

	god_t_rpo_metabox_save( $id, array( 'god_rocket_side_present' => 1, 'god_rocket_post_opts' => array( 'minify' => '', 'async_css' => '', 'defer_js' => '', 'delay_js' => '' ) ) );
	god_assert_same( '', get_post_meta( $id, '_god_rocket_post_opts', true ), 'All "follow global" removes the meta' );
} );

god_test( 'Rocket post opts: migration turns snapshots of the global settings into "follow global"', function () {
	$g = God_Seo_Speed_Engine::get_settings();
	$on = function ( $k ) use ( $g ) {
		return ! empty( $g[ $k ] ) ? 1 : 0;
	};
	$snapshot = array(
		'minify_css' => $on( 'minify_html' ), 'minify_js' => $on( 'minify_html' ), 'rucss' => 1,
		'async_css' => $on( 'optimize_css_delivery' ), 'defer_js' => $on( 'defer_js' ), 'delay_js' => $on( 'delay_js_execution' ),
		'lazyload_images' => 1, 'lazyload_iframes' => 1, 'lazyload_bg_css' => 1,
	);
	$a = wp_insert_post( array( 'post_title' => 'rpo a', 'post_status' => 'publish' ) );
	$b = wp_insert_post( array( 'post_title' => 'rpo b', 'post_status' => 'publish' ) );
	update_post_meta( $a, '_god_rocket_post_opts', $snapshot );
	$override             = $snapshot;
	$override['delay_js'] = $on( 'delay_js_execution' ) ? 0 : 1;
	update_post_meta( $b, '_god_rocket_post_opts', $override );

	God_Seo_Speed_Engine::migrate_post_opts();
	god_assert_same( '', get_post_meta( $a, '_god_rocket_post_opts', true ), 'Snapshot equal to globals now follows globals' );
	god_assert_same( array( 'delay_js' => $override['delay_js'] ), get_post_meta( $b, '_god_rocket_post_opts', true ), 'A real override is kept' );
} );
