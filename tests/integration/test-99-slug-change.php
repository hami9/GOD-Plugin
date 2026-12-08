<?php

// Permalink edits: a slug changed with WordPress's own permalink editor must not be reverted by the
// GOD metabox's slug field (which still holds the slug the page was loaded with).

function god_t_slug_metabox_save( $post_id, $fields ) {
	god_as_user( 'administrator' );
	$_POST = array_merge( array( 'god_seo_metabox_nonce' => wp_create_nonce( 'god_seo_save_metabox' ) ), wp_slash( $fields ) );
	$mb    = new God_Seo_Metabox();
	$mb->save_metabox_data( $post_id, get_post( $post_id ) );
	$_POST = array();
}

function god_t_slug_redirect_rows( $source ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT source_url, target_url FROM {$wpdb->prefix}god_seo_redirections WHERE source_url = %s", $source ), ARRAY_A );
}

god_test( 'Slug: native permalink edit is kept when the GOD slug box was not touched', function () {
	god_as_user( 'administrator' );
	$id = wp_insert_post( array( 'post_title' => 'Slug keep', 'post_name' => 'old-frame-slug', 'post_status' => 'publish' ) );

	// Core saves the new slug from the "Edit" permalink button...
	wp_update_post( array( 'ID' => $id, 'post_name' => 'new-frame-slug' ) );
	// ...then the metabox runs with the slug box still holding the slug the page was rendered with.
	god_t_slug_metabox_save(
		$id,
		array(
			'god_seo_post_slug'      => 'old-frame-slug',
			'god_seo_post_slug_orig' => 'old-frame-slug',
		)
	);

	god_assert_same( 'new-frame-slug', get_post( $id )->post_name, 'New slug survives the metabox save' );
	god_assert_same( array(), god_t_slug_redirect_rows( '/new-frame-slug/' ), 'No redirect points the new URL back to the old one' );
} );

god_test( 'Slug: editing the GOD slug box still changes the permalink', function () {
	god_as_user( 'administrator' );
	$id = wp_insert_post( array( 'post_title' => 'Slug box', 'post_name' => 'box-before', 'post_status' => 'publish' ) );
	god_t_slug_metabox_save(
		$id,
		array(
			'god_seo_post_slug'      => 'box-after',
			'god_seo_post_slug_orig' => 'box-before',
		)
	);
	god_assert_same( 'box-after', get_post( $id )->post_name, 'Slug box edit is applied' );
} );

god_test( 'Slug: a form without the original-slug marker never rewrites the slug', function () {
	god_as_user( 'administrator' );
	$id = wp_insert_post( array( 'post_title' => 'Slug legacy', 'post_name' => 'legacy-before', 'post_status' => 'publish' ) );
	wp_update_post( array( 'ID' => $id, 'post_name' => 'legacy-after' ) );
	god_t_slug_metabox_save( $id, array( 'god_seo_post_slug' => 'legacy-before' ) );
	god_assert_same( 'legacy-after', get_post( $id )->post_name, 'Stale form cannot revert the slug' );
} );

god_test( 'Slug: renaming to a slug that has a stale redirect removes that redirect', function () {
	god_as_user( 'administrator' );
	$id = wp_insert_post( array( 'post_title' => 'Slug stale', 'post_name' => 'stale-current', 'post_status' => 'publish' ) );
	// Left behind by the old bug: the wanted URL was redirected back to the current one.
	God_Seo_Redirections::create_redirect( '/stale-wanted/', home_url( '/stale-current/' ), 301, 'exact' );

	wp_update_post( array( 'ID' => $id, 'post_name' => 'stale-wanted' ) );
	god_t_slug_metabox_save(
		$id,
		array(
			'god_seo_post_slug'      => 'stale-current',
			'god_seo_post_slug_orig' => 'stale-current',
		)
	);

	god_assert_same( 'stale-wanted', get_post( $id )->post_name, 'Slug changed' );
	god_assert_same( array(), god_t_slug_redirect_rows( '/stale-wanted/' ), 'Stale redirect on the new URL is gone' );
	$back = god_t_slug_redirect_rows( '/stale-current/' );
	god_assert( ! empty( $back ) && false !== strpos( $back[0]['target_url'], 'stale-wanted' ), 'Old URL now redirects to the new one' );
} );
