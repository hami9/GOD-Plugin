<?php
/**
 * v2.7.14: Index coverage compares Persian canonicals like the sitemap does,
 * and the shop archive follows the robots and canonical set on the Shop page.
 * Uses the HTTP and stub helpers of test-99-seo-fixes-2713.php.
 *
 * @package GOD_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reasons the Index coverage report gives for one URL, or null when the URL is not listed. */
function god_t_2714_index_reasons( $url ) {
	$data = God_Seo_Growth_Audits::report_index_coverage();
	$data = is_array( $data ) ? $data : $data->to_array();
	foreach ( (array) ( $data['sections'] ?? array() ) as $section ) {
		foreach ( (array) ( $section['rows'] ?? array() ) as $row ) {
			if ( isset( $row['_args']['url'] ) && $row['_args']['url'] === $url ) {
				return (string) $row['reasons'];
			}
		}
	}
	return null;
}

god_test( '2714 index: a Persian canonical to the page itself is not reported as another address', function () {
	$id   = wp_insert_post( array( 'post_title' => 'قاب گوشی سامسونگ', 'post_name' => 'قاب-گوشی-سامسونگ', 'post_content' => 'x', 'post_status' => 'publish' ) );
	$url  = get_permalink( $id );
	$raw  = rawurldecode( $url );
	$self = array(
		'raw Persian'          => $raw,
		'lowercase % codes'    => preg_replace_callback( '/%[0-9A-F]{2}/', function ( $m ) {
			return strtolower( $m[0] );
		}, $url ),
		'no trailing slash'    => untrailingslashit( $raw ),
		'other scheme'         => preg_replace( '#^https?://#', 0 === strpos( $url, 'https' ) ? 'http://' : 'https://', $url ),
	);
	$other = wp_insert_post( array( 'post_title' => 'صفحه دیگر', 'post_content' => 'x', 'post_status' => 'publish' ) );
	$flag  = 'کنونیکال به آدرس دیگر';
	try {
		god_assert( $url !== $raw, 'the permalink is percent-encoded' );
		foreach ( $self as $what => $canonical ) {
			update_post_meta( $id, '_god_seo_canonical', $canonical );
			$reasons = god_t_2714_index_reasons( $url );
			god_assert( null !== $reasons, "$what: the thin page is listed" );
			god_assert_not_contains( $flag, $reasons, $what );
		}
		update_post_meta( $id, '_god_seo_canonical', get_permalink( $other ) );
		god_assert_contains( $flag, (string) god_t_2714_index_reasons( $url ), 'a canonical to another page is still reported' );
	} finally {
		wp_delete_post( $id, true );
		wp_delete_post( $other, true );
	}
} );

god_test( '2714 shop: the shop archive follows the robots and canonical of the Shop page', function () {
	$shop = wp_insert_post( array( 'post_title' => 'Shop page', 'post_name' => 'shop', 'post_type' => 'page', 'post_status' => 'publish' ) );
	$prod = array();
	$stub = 'function wc_get_page_id( $p ) { return "shop" === $p ? ' . (int) $shop . ' : -1; }' . "\n" .
		"add_action( 'init', function () { register_post_type( 'product', array( 'public' => true, 'label' => 'Products', 'has_archive' => 'shop', 'rewrite' => array( 'slug' => 'product' ) ) ); }, 5 );\n";
	register_post_type( 'product', array( 'public' => true ) );
	for ( $i = 0; $i < 2; $i++ ) {
		$prod[] = wp_insert_post( array( 'post_title' => 'Robots item ' . $i, 'post_type' => 'product', 'post_status' => 'publish' ) );
	}
	$robots = function ( $html ) {
		return preg_match( '#<meta name="robots" content="([^"]*)"#', $html, $m ) ? $m[1] : '';
	};
	$canonical = function ( $html ) {
		return preg_match( '#<link rel="canonical" href="([^"]*)"#', $html, $m ) ? $m[1] : '';
	};
	try {
		god_t_2713_with_mu_plugin( $stub, function () use ( $shop, $robots, $canonical ) {
			god_t_2713_with_options( array( 'posts_per_page' => 1 ), function () use ( $shop, $robots, $canonical ) {
				$shop_url = home_url( '/shop/' );

				$r = god_t_2713_get( '/shop/' );
				god_assert_contains( 'post-type-archive-product', $r[2], 'this is the shop archive' );
				god_assert_contains( 'index, follow', $robots( $r[2] ), 'without settings the shop stays indexable' );
				god_assert_same( $shop_url, $canonical( $r[2] ), 'without settings the canonical is the shop' );

				update_post_meta( $shop, '_god_seo_robots_rules', array( 'noindex', 'nofollow' ) );
				God_Seo_Speed_Engine::purge_all();
				$r = god_t_2713_get( '/shop/' );
				god_assert_contains( 'noindex, nofollow', $robots( $r[2] ), 'noindex and nofollow of the Shop page' );
				$p2 = god_t_2713_get( '/shop/page/2/' );
				god_assert_contains( 'noindex', $robots( $p2[2] ), 'page 2 is noindex too' );
				$s = god_t_2713_get( '/shop/?s=item' );
				god_assert_contains( 'noindex, follow', $robots( $s[2] ), 'product search keeps its own robots' );

				delete_post_meta( $shop, '_god_seo_robots_rules' );
				update_post_meta( $shop, '_god_seo_robots', 'noindex, follow' );
				God_Seo_Speed_Engine::purge_all();
				$r = god_t_2713_get( '/shop/' );
				god_assert_contains( 'noindex, follow', $robots( $r[2] ), 'robots saved by an older version' );
				delete_post_meta( $shop, '_god_seo_robots' );

				update_post_meta( $shop, '_god_seo_canonical', '   ' );
				God_Seo_Speed_Engine::purge_all();
				$r = god_t_2713_get( '/shop/' );
				god_assert_same( $shop_url, $canonical( $r[2] ), 'a canonical of only spaces is ignored' );

				$target = home_url( '/دسته-قاب/' );
				update_post_meta( $shop, '_god_seo_canonical', $target );
				God_Seo_Speed_Engine::purge_all();
				$r = god_t_2713_get( '/shop/' );
				god_assert_same( esc_url( $target ), $canonical( $r[2] ), 'canonical of the Shop page' );
				god_assert_contains( 'index, follow', $robots( $r[2] ), 'a canonical alone does not noindex' );
				$p2 = god_t_2713_get( '/shop/page/2/' );
				god_assert_contains( '/shop/page/2', $canonical( $p2[2] ), 'page 2 keeps its own canonical' );
			} );
		} );
	} finally {
		foreach ( array_merge( $prod, array( $shop ) ) as $id ) {
			wp_delete_post( $id, true );
		}
		unregister_post_type( 'product' );
		delete_option( 'rewrite_rules' );
	}
} );
