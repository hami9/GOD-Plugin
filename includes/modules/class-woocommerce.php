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
		add_action( 'template_redirect', array( $this, 'maybe_redirect_old_wc_urls' ), 3 );
		add_action( 'init', array( $this, 'remove_wc_generator_and_clean_urls' ) );

		// Native WooCommerce Inventory / General Product Data SEO fields (GTIN, MPN, Brand, Guarantee).
		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_sku', array( $this, 'render_wc_product_seo_fields' ) );
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_wc_product_seo_fields' ) );
		}
	}

	/**
	 * Remove redundant WooCommerce generator tag and optionally clean product/category base slugs.
	 */
	public function remove_wc_generator_and_clean_urls() {
		remove_action( 'wp_head', 'wc_generator_tag' );

		// Prevent duplicate/conflicting IRT Product Schema from WooCommerce core when GOD SEO Schema is active.
		// Only when GOD SEO actually prints the JSON-LD graph; otherwise keep WooCommerce's own Product schema.
		if ( god_seo()->modules->is_active( 'schema' ) && ( ! class_exists( 'God_Seo_Ownership' ) || God_Seo_Ownership::owns( 'schema' ) ) ) {
			add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
		}

		if ( God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_product_base', 0 ) ) {
			add_filter( 'post_type_link', array( $this, 'strip_product_base_link' ), 10, 2 );
			add_filter( 'request', array( $this, 'resolve_stripped_product_request' ), 1 );
		}
		// Always hooked: the request that switches the option on or off also rebuilds the rules.
		add_filter( 'product_cat_rewrite_rules', array( $this, 'product_cat_without_base_rewrite_rules' ) );
		if ( God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_category_base', 0 ) ) {
			add_filter( 'term_link', array( $this, 'strip_product_cat_base_link' ), 10, 3 );
			add_action( 'created_product_cat', 'flush_rewrite_rules' );
			add_action( 'edited_product_cat', 'flush_rewrite_rules' );
			add_action( 'delete_product_cat', 'flush_rewrite_rules' );
		}
	}

	/**
	 * Strip WooCommerce `/product/` base from single product permalinks when enabled.
	 *
	 * @param string  $post_link Post permalink.
	 * @param WP_Post $post      Post object.
	 * @return string
	 */
	public function strip_product_base_link( $post_link, $post ) {
		if ( ! ( $post instanceof WP_Post ) || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
			return $post_link;
		}
		$permalinks = function_exists( 'wc_get_permalink_structure' ) ? wc_get_permalink_structure() : array();
		$prod_base  = ! empty( $permalinks['product_base'] ) ? trim( (string) $permalinks['product_base'], '/' ) : 'product';
		$first_seg  = explode( '/', $prod_base )[0];
		if ( '' !== $first_seg && false !== strpos( $first_seg, '%' ) ) {
			return $post_link;
		}
		return '' !== $first_seg ? str_replace( '/' . $first_seg . '/', '/', $post_link ) : $post_link;
	}

	/**
	 * Resolve top-level `/%slug%/` request to WooCommerce `product` when product base is stripped.
	 *
	 * @param array $query_vars WP query vars.
	 * @return array
	 */
	public function resolve_stripped_product_request( $query_vars ) {
		if ( is_admin() || empty( $query_vars['name'] ) || ! empty( $query_vars['post_type'] ) ) {
			return $query_vars;
		}
		$slug  = sanitize_title( (string) $query_vars['name'] );
		$posts = get_posts(
			array(
				'name'           => $slug,
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 2,
				'no_found_rows'  => true,
			)
		);
		if ( 1 === count( $posts ) && 'product' === $posts[0]->post_type ) {
			$query_vars['product']   = $slug;
			$query_vars['post_type'] = 'product';
		}
		return $query_vars;
	}

	/**
	 * Strip `/product-category/` (and optional parent category slugs) from product_cat links.
	 *
	 * @param string  $termlink Term URL.
	 * @param WP_Term $term     Term object.
	 * @param string  $taxonomy Taxonomy slug.
	 * @return string
	 */
	public function strip_product_cat_base_link( $termlink, $term, $taxonomy ) {
		if ( 'product_cat' !== $taxonomy ) {
			return $termlink;
		}
		$permalinks = function_exists( 'wc_get_permalink_structure' ) ? wc_get_permalink_structure() : array();
		$cat_base   = ! empty( $permalinks['category_base'] ) ? trim( (string) $permalinks['category_base'], '/' ) : 'product-category';
		$termlink   = str_replace( '/' . $cat_base . '/', '/', (string) $termlink );

		if ( God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_parent_slugs', 0 ) && $term instanceof WP_Term && $term->parent > 0 ) {
			$termlink = home_url( '/' . user_trailingslashit( $term->slug, 'category' ) );
		}
		return $termlink;
	}

	/**
	 * Register top-level rewrite rules for `product_cat` when base is removed.
	 *
	 * @param array $rules Existing rewrite rules.
	 * @return array
	 */
	public function product_cat_without_base_rewrite_rules( $rules ) {
		if ( ! God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_category_base', 0 ) ) {
			return $rules;
		}
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return $rules;
		}
		$flat_parents = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_parent_slugs', 0 );
		$out          = array();
		foreach ( $terms as $term ) {
			$path = $term->slug;
			if ( ! $flat_parents && $term->parent > 0 ) {
				$ancestors = array_reverse( get_ancestors( $term->term_id, 'product_cat' ) );
				$segs      = array();
				foreach ( $ancestors as $aid ) {
					$at = get_term( $aid, 'product_cat' );
					if ( $at && ! is_wp_error( $at ) ) {
						$segs[] = $at->slug;
					}
				}
				if ( ! empty( $segs ) ) {
					$path = implode( '/', $segs ) . '/' . $path;
				}
			}
			$rx = God_Seo_Helper::rewrite_path_regex( $path );
			$out[ "({$rx})/page/?([0-9]{1,})/?$" ] = 'index.php?product_cat=$matches[1]&paged=$matches[2]';
			$out[ "({$rx})/?$" ]                   = 'index.php?product_cat=$matches[1]';
		}
		return $out + $rules;
	}

	/**
	 * 301-redirect legacy `/product/` or `/product-category/` URLs to clean canonical URLs when base stripping is on.
	 */
	public function maybe_redirect_old_wc_urls() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = ltrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );

		if ( is_singular( 'product' ) && God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_product_base', 0 ) ) {
			$permalinks = function_exists( 'wc_get_permalink_structure' ) ? wc_get_permalink_structure() : array();
			$prod_base  = ! empty( $permalinks['product_base'] ) ? trim( (string) $permalinks['product_base'], '/' ) : 'product';
			$first_seg  = explode( '/', $prod_base )[0];
			if ( '' !== $first_seg && 0 === strpos( $path, $first_seg . '/' ) ) {
				$clean = get_permalink( get_queried_object_id() );
				if ( $clean && untrailingslashit( $clean ) !== untrailingslashit( home_url( '/' . $path ) ) ) {
					wp_safe_redirect( $clean, 301 );
					exit;
				}
			}
		}

		if ( is_tax( 'product_cat' ) && God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_category_base', 0 ) ) {
			$permalinks = function_exists( 'wc_get_permalink_structure' ) ? wc_get_permalink_structure() : array();
			$cat_base   = ! empty( $permalinks['category_base'] ) ? trim( (string) $permalinks['category_base'], '/' ) : 'product-category';
			if ( 0 === strpos( $path, $cat_base . '/' ) ) {
				$clean = get_term_link( get_queried_object() );
				if ( ! is_wp_error( $clean ) && untrailingslashit( $clean ) !== untrailingslashit( home_url( '/' . $path ) ) ) {
					wp_safe_redirect( $clean, 301 );
					exit;
				}
			}
		}
	}

	/**
	 * Render GTIN, MPN, Brand & Guarantee inputs inside WooCommerce Inventory tab.
	 */
	public function render_wc_product_seo_fields() {
		global $post;
		if ( ! ( $post instanceof WP_Post ) ) {
			return;
		}
		echo '<div class="options_group god-seo-wc-fields">';
		if ( function_exists( 'woocommerce_wp_text_input' ) ) {
			woocommerce_wp_text_input(
				array(
					'id'          => '_god_seo_product_gtin',
					'label'       => 'GTIN / بارکد محصول (GOD SEO)',
					'description' => 'بارکد GS1 8/12/13/14 رقمی برای اسکیمای گوگل و ترب.',
					'desc_tip'    => true,
					'value'       => (string) get_post_meta( $post->ID, '_god_seo_product_gtin', true ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'    => '_god_seo_product_mpn',
					'label' => 'کد مدل سازنده MPN (GOD SEO)',
					'value' => (string) get_post_meta( $post->ID, '_god_seo_product_mpn', true ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'    => '_god_seo_product_brand',
					'label' => 'نام برند (GOD SEO)',
					'value' => (string) get_post_meta( $post->ID, '_god_seo_product_brand', true ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'    => '_god_seo_product_guarantee',
					'label' => 'گارانتی / ضمانت (ترب/ایمالز)',
					'value' => (string) get_post_meta( $post->ID, '_god_seo_product_guarantee', true ),
				)
			);
		}
		echo '</div>';
	}

	/**
	 * Save GOD SEO GTIN, MPN, Brand & Guarantee fields on WooCommerce product save.
	 *
	 * @param WC_Product $product Product object.
	 */
	public function save_wc_product_seo_fields( $product ) {
		if ( ! $product || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$pid = (int) $product->get_id();
		foreach ( array( '_god_seo_product_gtin', '_god_seo_product_mpn', '_god_seo_product_brand', '_god_seo_product_guarantee' ) as $mk ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			if ( isset( $_POST[ $mk ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification
				update_post_meta( $pid, $mk, sanitize_text_field( wp_unslash( $_POST[ $mk ] ) ) );
			}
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
		$display     = $price;

		if ( function_exists( 'wc_get_product' ) ) {
			$wc_prod = wc_get_product( $product_id );
			if ( $wc_prod ) {
				$price       = $wc_prod->get_price();
				$reg_price   = $wc_prod->get_regular_price();
				$stock_state = $wc_prod->is_in_stock() ? 'instock' : 'outofstock';
				$display     = ( '' !== (string) $price && function_exists( 'wc_get_price_to_display' ) ) ? wc_get_price_to_display( $wc_prod ) : $price;
			}
		}

		$availability = ( 'instock' === $stock_state ) ? 'instock' : 'outofstock';
		$currency     = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT';
		$fix_irr      = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_fix_irr_currency', 1 );
		$og           = self::schema_price_and_currency( $display, $currency, $fix_irr );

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
		if ( '' !== $og['price'] ) {
			echo '<meta property="product:price:amount" content="' . esc_attr( $og['price'] ) . '" />' . "\n";
			echo '<meta property="product:price:currency" content="' . esc_attr( $og['currency'] ) . '" />' . "\n";
		}
		echo '<meta property="product:availability" content="' . esc_attr( 'instock' === $availability ? 'in stock' : 'out of stock' ) . '" />' . "\n";
	}

	/**
	 * Decimal places for prices (WooCommerce setting, 2 when WooCommerce is absent).
	 *
	 * @return int
	 */
	private static function price_decimals() {
		return function_exists( 'wc_get_price_decimals' ) ? max( 0, (int) wc_get_price_decimals() ) : 2;
	}

	/**
	 * Format a price for schema/meta output: dot decimal separator, no thousands separator,
	 * rounded only to the given decimal precision. '' for non-numeric/empty input.
	 *
	 * @param mixed $amount   Numeric price.
	 * @param int   $decimals Decimal places.
	 * @return string
	 */
	public static function format_price( $amount, $decimals = 2 ) {
		if ( '' === $amount || null === $amount || ! is_numeric( $amount ) ) {
			return '';
		}
		return number_format( round( (float) $amount, (int) $decimals ), (int) $decimals, '.', '' );
	}

	/**
	 * Convert a store price/currency to the schema price/currency, applying the Toman -> Rial
	 * (x10) conversion when enabled. Price is '' when no usable price was given.
	 *
	 * @param mixed  $amount   Price in store currency.
	 * @param string $currency Store currency code.
	 * @param bool   $fix_irr  Convert IRT/Toman to IRR.
	 * @return array array( 'price' => string, 'currency' => string )
	 */
	public static function schema_price_and_currency( $amount, $currency, $fix_irr = true ) {
		$decimals = self::price_decimals();
		$code     = (string) $currency;
		$numeric  = ( '' !== $amount && null !== $amount && is_numeric( $amount ) );

		if ( $fix_irr && in_array( strtoupper( $code ), array( 'IRT', 'TOMAN', 'IRHT' ), true ) ) {
			return array(
				'price'    => $numeric ? self::format_price( (float) $amount * 10, $decimals ) : '',
				'currency' => 'IRR',
			);
		}
		return array(
			'price'    => $numeric ? self::format_price( $amount, $decimals ) : '',
			'currency' => '' === $code ? 'IRR' : $code,
		);
	}

	/**
	 * Is the digit string a valid GTIN (length 8, 12, 13 or 14 with a correct GS1 check digit)?
	 *
	 * @param string $code Digits only.
	 * @return bool
	 */
	public static function gtin_is_valid( $code ) {
		$code = (string) $code;
		if ( ! preg_match( '/^\d+$/', $code ) || ! in_array( strlen( $code ), array( 8, 12, 13, 14 ), true ) ) {
			return false;
		}
		$digits = array_map( 'intval', str_split( $code ) );
		$check  = array_pop( $digits );
		$sum    = 0;
		$weight = 3;
		for ( $i = count( $digits ) - 1; $i >= 0; $i-- ) {
			$sum   += $digits[ $i ] * $weight;
			$weight = ( 3 === $weight ) ? 1 : 3;
		}
		return ( ( 10 - ( $sum % 10 ) ) % 10 ) === $check;
	}

	/**
	 * Schema.org property for a GTIN ('gtin8'|'gtin12'|'gtin13'|'gtin14'), or '' when invalid.
	 * Spaces and hyphens are ignored.
	 *
	 * @param string $raw Raw identifier.
	 * @return string
	 */
	public static function gtin_property( $raw ) {
		$code = preg_replace( '/[\s-]+/', '', (string) $raw );
		return self::gtin_is_valid( $code ) ? 'gtin' . strlen( $code ) : '';
	}

	/**
	 * Map a stock status to a schema.org availability URL.
	 *
	 * @param string $status instock|outofstock|onbackorder.
	 * @return string
	 */
	public static function availability_url( $status ) {
		if ( 'onbackorder' === $status ) {
			return 'https://schema.org/BackOrder';
		}
		return ( 'outofstock' === $status ) ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock';
	}

	/**
	 * Build complete Schema.org Product JSON-LD with automatic IRT (Toman) -> IRR (Rial) conversion.
	 *
	 * @param WP_Post $post Product post object.
	 * @return array
	 */
	public static function build_product_schema( $post ) {
		if ( ! ( $post instanceof WP_Post ) || ! God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
			return array();
		}
		$permalink  = get_permalink( $post );
		$title      = God_Seo_Helper::decode_entities( get_the_title( $post ) );
		$desc       = get_post_meta( $post->ID, '_god_seo_description', true );
		$desc       = God_Seo_Helper::decode_entities( God_Seo_Helper::replace_vars( ! empty( $desc ) ? $desc : '%excerpt%', $post ) );
		$thumb_url  = get_the_post_thumbnail_url( $post, 'full' );

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
		$product = ( $product && is_object( $product ) ) ? $product : null;

		$sku        = $product ? $product->get_sku() : get_post_meta( $post->ID, '_sku', true );
		$gtin       = get_post_meta( $post->ID, '_god_seo_product_gtin', true );
		$mpn        = get_post_meta( $post->ID, '_god_seo_product_mpn', true );
		$brand_name = get_post_meta( $post->ID, '_god_seo_product_brand', true );
		if ( empty( $brand_name ) && class_exists( 'God_Seo_Growth_Taxonomy' ) && God_Seo_Growth_Taxonomy::brand_taxonomy() ) {
			$brand_term = God_Seo_Growth_Taxonomy::primary_term( $post->ID, God_Seo_Growth_Taxonomy::brand_taxonomy() );
			$brand_name = $brand_term ? $brand_term->name : '';
		}
		if ( empty( $brand_name ) ) {
			// Only an explicitly configured default brand; never fall back to the site name.
			$brand_name = God_Seo_Helper::get_opt( 'god_seo_options', 'wc_default_brand', '' );
		}

		if ( $product ) {
			$rating_avg = (float) $product->get_average_rating();
			$rating_cnt = (int) $product->get_review_count();
		} else {
			$rating_avg = (float) get_post_meta( $post->ID, '_wc_average_rating', true );
			$rating_cnt = (int) get_post_meta( $post->ID, '_wc_review_count', true );
		}

		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT';
		$fix_irr  = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_fix_irr_currency', 1 );
		$seller   = array(
			'@type' => 'Organization',
			'name'  => God_Seo_Helper::decode_entities( get_bloginfo( 'name' ) ),
		);

		$node = array(
			'@type'       => 'Product',
			'@id'         => $permalink . '#product',
			'name'        => $title,
			'description' => $desc,
			'url'         => $permalink,
		);
		if ( ! empty( $sku ) ) {
			$node['sku'] = (string) $sku;
		}
		if ( ! empty( $brand_name ) ) {
			$node['brand'] = array(
				'@type' => 'Brand',
				'name'  => God_Seo_Helper::decode_entities( $brand_name ),
			);
		}

		// Offers: only when a real price exists.
		$stock_status = $product ? (string) $product->get_stock_status() : (string) get_post_meta( $post->ID, '_stock_status', true );
		$availability = self::availability_url( $stock_status );
		$is_variable  = $product && method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_prices' );

		$offer = null;
		if ( $is_variable ) {
			$vp     = $product->get_variation_prices( true );
			$prices = ( is_array( $vp ) && ! empty( $vp['price'] ) ) ? array_values( array_filter( $vp['price'], 'is_numeric' ) ) : array();
			if ( $prices ) {
				$low  = self::schema_price_and_currency( min( $prices ), $currency, $fix_irr );
				$high = self::schema_price_and_currency( max( $prices ), $currency, $fix_irr );
				if ( '' !== $low['price'] && '' !== $high['price'] ) {
					$offer = array(
						'@type'         => 'AggregateOffer',
						'url'           => $permalink,
						'priceCurrency' => $low['currency'],
						'lowPrice'      => $low['price'],
						'highPrice'     => $high['price'],
						'offerCount'    => count( $prices ),
						'availability'  => $availability,
						'seller'        => $seller,
					);
					if ( God_Seo_Helper::get_opt( 'god_seo_options', 'wc_variation_offers', 0 ) && method_exists( $product, 'get_children' ) ) {
						$var_offers = array();
						foreach ( array_slice( (array) $product->get_children(), 0, 20 ) as $vid ) {
							$var = function_exists( 'wc_get_product' ) ? wc_get_product( $vid ) : null;
							if ( $var && '' !== (string) $var->get_price() ) {
								$vc = self::schema_price_and_currency( $var->get_price(), $currency, $fix_irr );
								if ( '' !== $vc['price'] ) {
									$var_offers[] = array(
										'@type'         => 'Offer',
										'sku'           => (string) $var->get_sku(),
										'url'           => get_permalink( $vid ) ?: $permalink,
										'priceCurrency' => $vc['currency'],
										'price'         => $vc['price'],
										'availability'  => self::availability_url( (string) $var->get_stock_status() ),
									);
								}
							}
						}
						if ( ! empty( $var_offers ) ) {
							$offer['offers'] = $var_offers;
						}
					}
				}
			}
		} else {
			if ( $product ) {
				$raw_price = $product->get_price();
				if ( '' !== (string) $raw_price && function_exists( 'wc_get_price_to_display' ) ) {
					$raw_price = wc_get_price_to_display( $product );
				}
			} else {
				$raw_price = get_post_meta( $post->ID, '_price', true );
			}
			$conv = self::schema_price_and_currency( $raw_price, $currency, $fix_irr );
			if ( '' !== $conv['price'] ) {
				$offer = array(
					'@type'         => 'Offer',
					'url'           => $permalink,
					'priceCurrency' => $conv['currency'],
					'price'         => $conv['price'],
					'availability'  => $availability,
					'seller'        => $seller,
				);
				if ( $product && $product->is_on_sale() && method_exists( $product, 'get_date_on_sale_to' ) ) {
					$sale_to = $product->get_date_on_sale_to();
					if ( $sale_to && method_exists( $sale_to, 'date' ) ) {
						$offer['priceValidUntil'] = $sale_to->date( 'Y-m-d' );
					}
				}
				$condition = strtolower( (string) get_post_meta( $post->ID, '_god_seo_product_condition', true ) );
				$cond_map  = array(
					'new'         => 'https://schema.org/NewCondition',
					'used'        => 'https://schema.org/UsedCondition',
					'refurbished' => 'https://schema.org/RefurbishedCondition',
					'damaged'     => 'https://schema.org/DamagedCondition',
				);
				if ( isset( $cond_map[ $condition ] ) ) {
					$offer['itemCondition'] = $cond_map[ $condition ];
				}
			}
		}
		if ( $offer ) {
			$node['offers'] = $offer;
		}

		if ( ! empty( $thumb_url ) ) {
			$node['image'] = array( $thumb_url );
		}
		if ( class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
			$primary_cat = God_Seo_Growth_Taxonomy::primary_term( $post->ID, 'product_cat' );
			if ( $primary_cat ) {
				$node['category'] = God_Seo_Helper::decode_entities( implode( ' > ', wp_list_pluck( God_Seo_Growth_Taxonomy::term_path( $primary_cat ), 'name' ) ) );
			}
		}
		if ( ! empty( $gtin ) ) {
			$gtin_prop = self::gtin_property( $gtin );
			if ( '' !== $gtin_prop ) {
				$node[ $gtin_prop ] = preg_replace( '/[\s-]+/', '', (string) $gtin );
			}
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
				'has_password'   => false,
				'posts_per_page' => 100,
				'paged'          => $paged,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		if ( ! empty( $products ) ) {
			$p_ids = wp_list_pluck( $products, 'ID' );
			update_meta_cache( 'post', $p_ids );
			$t_ids = array();
			foreach ( $p_ids as $pid ) {
				$tid = (int) get_post_meta( $pid, '_thumbnail_id', true );
				if ( $tid > 0 ) {
					$t_ids[] = $tid;
				}
			}
			if ( ! empty( $t_ids ) ) {
				_prime_post_caches( array_unique( $t_ids ), false, true );
			}
		}

		$items = array();
		foreach ( $products as $p ) {
			$wc_prod   = function_exists( 'wc_get_product' ) ? wc_get_product( $p->ID ) : null;
			$price     = $wc_prod ? $wc_prod->get_price() : get_post_meta( $p->ID, '_price', true );
			$old_price = $wc_prod ? $wc_prod->get_regular_price() : get_post_meta( $p->ID, '_regular_price', true );
			$stock     = $wc_prod ? $wc_prod->get_stock_status() : get_post_meta( $p->ID, '_stock_status', true );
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
