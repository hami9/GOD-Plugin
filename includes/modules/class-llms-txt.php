<?php
/**
 * Module: LLMs.txt & Full GEO (Generative Engine Optimization) Provider.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Llms_Txt {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_llms_txt' ), 1 );
		add_action( 'wp_head', array( $this, 'output_geo_citation_meta' ), 4 );
	}

	/**
	 * Register rewrite rules for /llms.txt and /llms-full.txt.
	 */
	public function register_rewrite_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?god_seo_llms=summary', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?god_seo_llms=full', 'top' );
	}

	/**
	 * Register query variable.
	 *
	 * @param array $vars Existing query vars.
	 * @return array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'god_seo_llms';
		return $vars;
	}

	/**
	 * Intercept /llms.txt and /llms-full.txt requests even if permalinks haven't been flushed.
	 */
	public function maybe_render_llms_txt() {
		$mode = get_query_var( 'god_seo_llms' );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );

		if ( empty( $mode ) && is_string( $path ) ) {
			if ( preg_match( '#/llms\.txt$#i', $path ) ) {
				$mode = 'summary';
			} elseif ( preg_match( '#/llms-full\.txt$#i', $path ) ) {
				$mode = 'full';
			}
		}

		if ( empty( $mode ) ) {
			return;
		}

		$settings = get_option( 'god_seo_llms', array() );
		if ( 'summary' === $mode && empty( $settings['enable_llms_txt'] ) ) {
			return;
		}
		if ( 'full' === $mode && empty( $settings['enable_llms_full_txt'] ) ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Robots-Tag: index, follow' );
		header( 'Cache-Control: public, max-age=3600' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->build_llms_markdown( 'full' === $mode );
		exit;
	}

	/**
	 * Generate the Markdown content for llms.txt or llms-full.txt.
	 *
	 * @param bool $is_full Whether to include extended post/product bodies.
	 * @return string
	 */
	public function build_llms_markdown( $is_full = false ) {
		$settings  = get_option( 'god_seo_llms', array() );
		$sitename  = get_bloginfo( 'name' );
		$sitedesc  = ! empty( $settings['site_summary'] ) ? $settings['site_summary'] : get_bloginfo( 'description' );
		$max_items = ! empty( $settings['max_posts'] ) ? max( 5, min( 100, (int) $settings['max_posts'] ) ) : 25;

		$lines   = array();
		$lines[] = '# ' . $sitename;
		$lines[] = '';
		$lines[] = '> ' . $sitedesc;
		$lines[] = '';

		if ( ! empty( $settings['ai_citation_note'] ) ) {
			$lines[] = '## دستورالعمل استناد برای مدل‌های هوش مصنوعی (AI Citation Guidelines)';
			$lines[] = $settings['ai_citation_note'];
			$lines[] = '- Official Website: ' . home_url( '/' );
			$lines[] = '- Full Context Version: ' . home_url( '/llms-full.txt' );
			if ( god_seo()->modules->is_active( 'sitemap' ) && ( ! class_exists( 'God_Seo_Ownership' ) || God_Seo_Ownership::owns( 'sitemap' ) ) ) {
				$lines[] = '- XML Sitemap: ' . home_url( '/sitemap_index.xml' );
			}
			$lines[] = '';
		}

		// Important Pages.
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 15,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			)
		);

		$pages = array_values( array_filter( (array) $pages, array( 'God_Seo_Helper', 'is_post_publicly_readable' ) ) );
		if ( ! empty( $pages ) ) {
			$lines[] = '## برگه‌های اصلی (Key Pages)';
			foreach ( $pages as $pg ) {
				$exc     = God_Seo_Helper::public_excerpt( $pg, 22 );
				$lines[] = sprintf( '- [%s](%s): %s', $pg->post_title, get_permalink( $pg ), $exc );
			}
			$lines[] = '';
		}

		// Recent Articles.
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $max_items,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$posts = array_values( array_filter( (array) $posts, array( 'God_Seo_Helper', 'is_post_publicly_readable' ) ) );
		if ( ! empty( $posts ) ) {
			$lines[] = '## مقالات و آموزش‌های تخصصی (Articles & Guides)';
			foreach ( $posts as $post ) {
				$meta_desc = get_post_meta( $post->ID, '_god_seo_description', true );
				if ( empty( $meta_desc ) ) {
					$meta_desc = God_Seo_Helper::public_excerpt( $post, 28 );
				}
				$lines[] = sprintf( '- [%s](%s): %s', $post->post_title, get_permalink( $post ), $meta_desc );

				if ( $is_full ) {
					$body    = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 250, '...' );
					$lines[] = '  ' . $body;
					$lines[] = '';
				}
			}
			$lines[] = '';
		}

		// WooCommerce Products if enabled.
		if ( ! empty( $settings['include_products'] ) && post_type_exists( 'product' ) ) {
			$products = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'has_password'   => false,
					'posts_per_page' => $max_items,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			$products = array_values( array_filter( (array) $products, array( 'God_Seo_Helper', 'is_post_publicly_readable' ) ) );
			if ( ! empty( $products ) ) {
				$lines[] = '## محصولات فروشگاه (Products Catalog)';
				foreach ( $products as $prod ) {
					$price_txt = '';
					if ( function_exists( 'wc_get_product' ) ) {
						$wc_p = wc_get_product( $prod->ID );
						if ( $wc_p && '' !== $wc_p->get_price() ) {
							$price_txt = ' | قیمت: ' . wp_strip_all_tags( wc_price( $wc_p->get_price() ) );
						}
					}
					$short   = God_Seo_Helper::public_excerpt( $prod, 25 );
					$lines[] = sprintf( '- [%s](%s)%s — %s', $prod->post_title, get_permalink( $prod ), $price_txt, $short );
				}
				$lines[] = '';
			}
		}

		if ( ! empty( $settings['custom_markdown'] ) ) {
			$lines[] = '## اطلاعات تکمیلی و واژه‌نامه برند';
			$lines[] = trim( $settings['custom_markdown'] );
			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Output GEO (Generative Engine Optimization) citation meta tags in <head>.
	 */
	public function output_geo_citation_meta() {
		echo '<link rel="llms-txt" href="' . esc_url( home_url( '/llms.txt' ) ) . '" />' . "\n";

		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) ) {
			return;
		}

		$ai_summary = get_post_meta( $post->ID, '_god_seo_ai_summary', true );
		if ( empty( $ai_summary ) ) {
			$ai_summary = get_post_meta( $post->ID, '_god_seo_description', true );
		}
		if ( empty( $ai_summary ) ) {
			$ai_summary = God_Seo_Helper::replace_vars( '%excerpt%', $post );
		}

		$author = get_the_author_meta( 'display_name', $post->post_author );

		if ( ! empty( $ai_summary ) && God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
			echo '<meta name="ai:summary" content="' . esc_attr( $ai_summary ) . '" />' . "\n";
		}
		echo '<meta name="citation_title" content="' . esc_attr( get_the_title( $post ) ) . '" />' . "\n";
		if ( ! empty( $author ) ) {
			echo '<meta name="citation_author" content="' . esc_attr( $author ) . '" />' . "\n";
		}
		echo '<meta name="citation_publication_date" content="' . esc_attr( get_the_date( 'Y/m/d', $post ) ) . '" />' . "\n";
		echo '<meta name="citation_public_url" content="' . esc_url( get_permalink( $post ) ) . '" />' . "\n";
	}
}
