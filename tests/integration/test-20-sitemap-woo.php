<?php
/**
 * F20 sitemap eligibility/dispatch and F21 product-schema pure helpers.
 */

/** Call a private sitemap render method. */
function god_sitemap_call( $method, $args = array() ) {
	$sm = new God_Seo_Sitemap();
	$rm = new ReflectionMethod( 'God_Seo_Sitemap', $method );
	$rm->setAccessible( true );
	return $rm->invokeArgs( $sm, $args );
}

god_test( 'F20: password-protected posts are excluded from post and news sitemaps', function () {
	$open = wp_insert_post( array( 'post_title' => 'Sm Open', 'post_content' => 'x', 'post_status' => 'publish' ) );
	$prot = wp_insert_post( array( 'post_title' => 'Sm Protected', 'post_content' => 'x', 'post_status' => 'publish', 'post_password' => 'pw' ) );
	$xml  = god_sitemap_call( 'render_post_type_sitemap', array( 'post', 1 ) );
	$news = god_sitemap_call( 'render_news_sitemap' );
	$url  = get_permalink( $open );
	$purl = get_permalink( $prot );
	wp_delete_post( $open, true );
	wp_delete_post( $prot, true );
	god_assert_contains( $url, $xml, 'open post listed' );
	god_assert_not_contains( $purl, $xml, 'protected post must not be listed' );
	god_assert_not_contains( $purl, $news, 'protected post must not be in news' );
} );

god_test( 'F20: unknown sitemap names are not routed', function () {
	god_assert_same( null, God_Seo_Sitemap::resolve_route( 'bogus' ) );
	god_assert_same( null, God_Seo_Sitemap::resolve_route( 'attachment' ) );
	god_assert_same( null, God_Seo_Sitemap::resolve_route( 'post0' ) );
	god_assert_same( null, God_Seo_Sitemap::resolve_route( 'nav_menu_item' ) );
	$r = God_Seo_Sitemap::resolve_route( 'post2' );
	god_assert_same( 'post', $r['name'] );
	god_assert_same( 2, $r['page'] );
	god_assert_same( 'taxonomy', God_Seo_Sitemap::resolve_route( 'category' )['kind'] );
	god_assert_same( 3, God_Seo_Sitemap::resolve_route( 'category3' )['page'] );
	god_assert_same( 'news', God_Seo_Sitemap::resolve_route( 'news' )['kind'] );
	god_assert_same( '', god_sitemap_call( 'render_post_type_sitemap', array( 'attachment', 1 ) ), 'renderer does not fall back to posts' );
} );

god_test( 'F20: news sitemap only lists posts from the last 2 days', function () {
	$fresh = wp_insert_post( array( 'post_title' => 'News Fresh', 'post_content' => 'x', 'post_status' => 'publish' ) );
	$old   = wp_insert_post(
		array(
			'post_title'    => 'News Old',
			'post_content'  => 'x',
			'post_status'   => 'publish',
			'post_date'     => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ),
		)
	);
	$noidx = wp_insert_post( array( 'post_title' => 'News Noindex', 'post_content' => 'x', 'post_status' => 'publish' ) );
	update_post_meta( $noidx, '_god_seo_robots_rules', array( 'noindex' ) );
	$news = god_sitemap_call( 'render_news_sitemap' );
	$urls = array( get_permalink( $fresh ), get_permalink( $old ), get_permalink( $noidx ) );
	foreach ( array( $fresh, $old, $noidx ) as $id ) {
		wp_delete_post( $id, true );
	}
	god_assert_contains( $urls[0], $news, 'fresh post listed' );
	god_assert_not_contains( $urls[1], $news, 'old post excluded' );
	god_assert_not_contains( $urls[2], $news, 'noindexed post excluded' );
} );

god_test( 'F20: lastmod comes from post_modified_gmt and video sitemap has no missing asset', function () {
	$id = wp_insert_post( array( 'post_title' => 'Lm', 'post_content' => 'https://youtu.be/abcdefghijk', 'post_status' => 'publish' ) );
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2020-01-02 03:04:05' ), array( 'ID' => $id ) );
	clean_post_cache( $id );
	$xml   = god_sitemap_call( 'render_post_type_sitemap', array( 'post', 1 ) );
	$video = god_sitemap_call( 'render_video_sitemap' );
	$link  = get_permalink( $id );
	wp_delete_post( $id, true );
	god_assert_contains( '2020-01-02T03:04:05+00:00', $xml, 'real lastmod' );
	god_assert_not_contains( 'default-video-thumb', $video );
	god_assert_not_contains( $link, $video, 'video without thumbnail omitted' );
} );

god_test( 'F21 helper: GTIN type selection and check digit validation', function () {
	god_assert_same( 'gtin13', God_Seo_Woocommerce::gtin_property( '4006381333931' ) );
	god_assert_same( 'gtin13', God_Seo_Woocommerce::gtin_property( '4006381-333931' ) );
	god_assert_same( 'gtin12', God_Seo_Woocommerce::gtin_property( '036000291452' ) );
	god_assert_same( 'gtin8', God_Seo_Woocommerce::gtin_property( '96385074' ) );
	god_assert_same( 'gtin14', God_Seo_Woocommerce::gtin_property( '10012345678902' ) );
	god_assert_same( '', God_Seo_Woocommerce::gtin_property( '4006381333932' ), 'bad check digit' );
	god_assert_same( '', God_Seo_Woocommerce::gtin_property( '12345' ), 'bad length' );
	god_assert_same( '', God_Seo_Woocommerce::gtin_property( 'abcdefgh' ) );
} );

god_test( 'F21 helper: price precision, IRT->IRR and availability mapping', function () {
	god_assert_same( '19.99', God_Seo_Woocommerce::format_price( '19.99', 2 ) );
	god_assert_same( '1000', God_Seo_Woocommerce::format_price( 999.6, 0 ) );
	god_assert_same( '', God_Seo_Woocommerce::format_price( '', 2 ), 'empty price stays empty' );
	$irt = God_Seo_Woocommerce::schema_price_and_currency( '1500', 'IRT', true );
	god_assert_same( 'IRR', $irt['currency'] );
	god_assert_same( '15000.00', $irt['price'] );
	$usd = God_Seo_Woocommerce::schema_price_and_currency( '', 'USD', true );
	god_assert_same( '', $usd['price'], 'no price -> no offer price' );
	god_assert_same( 'USD', $usd['currency'] );
	god_assert_same( 'https://schema.org/BackOrder', God_Seo_Woocommerce::availability_url( 'onbackorder' ) );
	god_assert_same( 'https://schema.org/OutOfStock', God_Seo_Woocommerce::availability_url( 'outofstock' ) );
	god_assert_same( 'https://schema.org/InStock', God_Seo_Woocommerce::availability_url( 'instock' ) );
} );
