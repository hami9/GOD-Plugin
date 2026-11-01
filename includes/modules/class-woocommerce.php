<?php
/**
 * Module: WooCommerce SEO + Iranian Marketplaces (Torob & Emalls + IRT/IRR Schema Fix).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Woocommerce {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output_torob_and_woocommerce_meta' ), 6 );
		add_action( 'template_redirect', array( $this, 'maybe_render_torob_json_feed' ), 2 );
		add_action( 'init', array( $this, 'remove_wc_generator_and_clean_urls' ) );
	}

	/**
	 * Remove redundant WooCommerce generator tag and optionally clean product/category base slugs.
	 */
	public function remove_wc_generator_and_clean_urls() {
		remove_action( 'wp_head', 'wc_generator_tag' );

		// Prevent duplicate/conflicting IRT Product Schema from WooCommerce core when GOD SEO Schema is active.
		if ( god_seo()->modules->is_active( 'schema' ) ) {
			add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
		}
	}

	/**
	 * Output Torob (ترب), Emalls (ایمالز), and OpenGraph Product meta tags on single product pages.
	 */
	public function output_torob_and_woocommerce_meta() {
		if ( ! is_singular( 'product' ) ) {
			return;
		}

		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) ) {
			return;
		}

		$enable_torob = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_torob_emalls_meta', 1 );
		if ( ! $enable_torob ) {
			return;
		}

		$product_id  = $post->ID;
		$title       = get_the_title( $post );
		$price       = get_post_meta( $product_id, '_price', true );
		$reg_price   = get_post_meta( $product_id, '_regular_price', true );
		$stock_state = get_post_meta( $product_id, '_stock_status', true );
		$guarantee   = get_post_meta( $product_id, '_god_seo_product_guarantee', true );

		if ( function_exists( 'wc_get_product' ) ) {
			$wc_prod = wc_get_product( $product_id );
			if ( $wc_prod ) {
				$price       = $wc_prod->get_price();
				$reg_price   = $wc_prod->get_regular_price();
				$stock_state = $wc_prod->is_in_stock() ? 'instock' : 'outofstock';
			}
		}

		$availability = ( 'instock' === $stock_state ) ? 'instock' : 'outofstock';
		$currency     = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT';
		$fix_irr      = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_fix_irr_currency', 1 );
		$og_price     = ( $fix_irr && in_array( strtoupper( (string) $currency ), array( 'IRT', 'TOMAN', 'IRHT' ), true ) ) ? ( (float) $price * 10 ) : (float) $price;

		echo "\n<!-- GOD SEO: WooCommerce, Torob & Emalls Product Meta -->\n";
		echo '<meta name="product_id" content="' . esc_attr( (string) $product_id ) . '" />' . "\n";
		echo '<meta name="product_name" content="' . esc_attr( $title ) . '" />' . "\n";
		echo '<meta name="product_price" content="' . esc_attr( (string) $price ) . '" />' . "\n";
		if ( ! empty( $reg_price ) ) {
			echo '<meta name="product_old_price" content="' . esc_attr( (string) $reg_price ) . '" />' . "\n";
		}
		echo '<meta name="availability" content="' . esc_attr( $availability ) . '" />' . "\n";
		if ( ! empty( $guarantee ) ) {
			echo '<meta name="guarantee" content="' . esc_attr( $guarantee ) . '" />' . "\n";
		}
		echo '<meta property="product:price:amount" content="' . esc_attr( (string) round( $og_price ) ) . '" />' . "\n";
		echo '<meta property="product:price:currency" content="IRR" />' . "\n";
		echo '<meta property="product:availability" content="' . esc_attr( 'instock' === $availability ? 'in stock' : 'out of stock' ) . '" />' . "\n";
	}

	/**
	 * Build complete Schema.org Product JSON-LD with automatic IRT (Toman) -> IRR (Rial) conversion.
	 *
	 * @param WP_Post $post Product post object.
	 * @return array
	 */
	public static function build_product_schema( $post ) {
		$permalink  = get_permalink( $post );
		$title      = get_the_title( $post );
		$desc       = get_post_meta( $post->ID, '_god_seo_description', true );
		$desc       = ! empty( $desc ) ? God_Seo_Helper::replace_vars( $desc, $post ) : God_Seo_Helper::replace_vars( '%excerpt%', $post );
		$thumb_url  = get_the_post_thumbnail_url( $post, 'full' );

		$sku        = get_post_meta( $post->ID, '_sku', true );
		$gtin       = get_post_meta( $post->ID, '_god_seo_product_gtin', true );
		$mpn        = get_post_meta( $post->ID, '_god_seo_product_mpn', true );
		$brand_name = get_post_meta( $post->ID, '_god_seo_product_brand', true );
		if ( empty( $brand_name ) && class_exists( 'God_Seo_Growth_Taxonomy' ) && God_Seo_Growth_Taxonomy::brand_taxonomy() ) {
			$brand_term = God_Seo_Growth_Taxonomy::primary_term( $post->ID, God_Seo_Growth_Taxonomy::brand_taxonomy() );
			$brand_name = $brand_term ? $brand_term->name : '';
		}
		if ( empty( $brand_name ) ) {
			$brand_name = God_Seo_Helper::get_opt( 'god_seo_options', 'wc_default_brand', get_bloginfo( 'name' ) );
		}

		$raw_price  = (float) get_post_meta( $post->ID, '_price', true );
		$stock      = get_post_meta( $post->ID, '_stock_status', true );
		$rating_avg = (float) get_post_meta( $post->ID, '_wc_average_rating', true );
		$rating_cnt = (int) get_post_meta( $post->ID, '_wc_review_count', true );

		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT';
		$fix_irr  = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_fix_irr_currency', 1 );

		// Convert Iranian Toman (IRT / TOMAN / تومان) to ISO-4217 Rial (IRR) for Google Schema compliance!
		$schema_price    = $raw_price;
		$schema_currency = $currency;
		if ( $fix_irr && in_array( strtoupper( (string) $currency ), array( 'IRT', 'TOMAN', 'IRHT' ), true ) ) {
			$schema_price    = $raw_price * 10;
			$schema_currency = 'IRR';
		} elseif ( empty( $schema_currency ) ) {
			$schema_currency = 'IRR';
		}

		$node = array(
			'@type'       => 'Product',
			'@id'         => $permalink . '#product',
			'name'        => $title,
			'description' => $desc,
			'url'         => $permalink,
			'sku'         => ! empty( $sku ) ? (string) $sku : 'PROD-' . $post->ID,
			'brand'       => array(
				'@type' => 'Brand',
				'name'  => $brand_name,
			),
			'offers'      => array(
				'@type'           => 'Offer',
				'url'             => $permalink,
				'priceCurrency'   => $schema_currency,
				'price'           => (string) round( $schema_price ),
				'priceValidUntil' => gmdate( 'Y-12-31', strtotime( '+1 year' ) ),
				'itemCondition'   => 'https://schema.org/NewCondition',
				'availability'    => ( 'outofstock' === $stock ) ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
				'seller'          => array(
					'@type' => 'Organization',
					'name'  => get_bloginfo( 'name' ),
				),
			),
		);

		if ( ! empty( $thumb_url ) ) {
			$node['image'] = array( $thumb_url );
		}
		if ( class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
			$primary_cat = God_Seo_Growth_Taxonomy::primary_term( $post->ID, 'product_cat' );
			if ( $primary_cat ) {
				$node['category'] = implode( ' > ', wp_list_pluck( God_Seo_Growth_Taxonomy::term_path( $primary_cat ), 'name' ) );
			}
		}
		if ( ! empty( $gtin ) ) {
			$node['gtin13'] = (string) $gtin;
		}
		if ( ! empty( $mpn ) ) {
			$node['mpn'] = (string) $mpn;
		}

		if ( $rating_avg > 0 && $rating_cnt > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) $rating_avg,
				'reviewCount' => (string) $rating_cnt,
				'bestRating'  => '5',
				'worstRating' => '1',
			);
		}

		return $node;
	}

	/**
	 * Serve /torob-products.json feed for Iranian price comparison crawlers (Torob & Emalls).
	 */
	public function maybe_render_torob_json_feed() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );

		if ( ! is_string( $path ) || ! preg_match( '#/torob-products\.json$#i', $path ) ) {
			return;
		}

		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->is_404 = false;
		}

		$paged    = isset( $_GET['page'] ) ? max( 1, (int) $_GET['page'] ) : 1;
		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'paged'          => $paged,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$items = array();
		foreach ( $products as $p ) {
			$price     = get_post_meta( $p->ID, '_price', true );
			$old_price = get_post_meta( $p->ID, '_regular_price', true );
			$stock     = get_post_meta( $p->ID, '_stock_status', true );
			$items[]   = array(
				'product_id'   => (string) $p->ID,
				'page_url'     => get_permalink( $p ),
				'title'        => $p->post_title,
				'current_price'=> (int) $price,
				'old_price'    => (int) $old_price,
				'availability' => ( 'instock' === $stock ) ? 'instock' : 'outofstock',
				'image_link'   => (string) get_the_post_thumbnail_url( $p, 'full' ),
			);
		}

		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode(
			array(
				'count'    => count( $items ),
				'products' => $items,
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		exit;
	}
}
