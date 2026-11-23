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
		add_action( 'save_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate_cache' ) );
		foreach ( array( 'edited_term', 'delete_term', 'set_object_terms' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'invalidate_cache' ) );
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'invalidate_meta_cache' ), 10, 3 );
		}
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'invalidate_option_cache' ) );
		}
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
	 * Resolve only this site's root files, including installations in a subdirectory.
	 *
	 * @param string $uri Request URI.
	 * @return string
	 */
	public static function mode_from_uri( $uri ) {
		$path = wp_parse_url( (string) $uri, PHP_URL_PATH );
		$root = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		foreach ( array( 'llms.txt' => 'summary', 'llms-full.txt' => 'full' ) as $file => $mode ) {
			if ( is_string( $path ) && 0 === strcasecmp( $root . $file, $path ) ) {
				return $mode;
			}
		}
		return '';
	}

	/** Serve after WordPress content policies have initialized, with query-var compatibility. */
	public function maybe_render_llms_txt( $wp = null ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( is_admin() || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( is_object( $wp ) && ! empty( $wp->query_vars['rest_route'] ) ) ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$mode = self::mode_from_uri( $uri );
		if ( '' === $mode ) {
			$mode = is_object( $wp ) && isset( $wp->query_vars['god_seo_llms'] ) ? $wp->query_vars['god_seo_llms'] : get_query_var( 'god_seo_llms' );
		}
		if ( ! in_array( $mode, array( 'summary', 'full' ), true ) || ! god_seo()->modules->is_active( 'llms-txt' ) ) {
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
		// The server body cache is invalidated immediately. Do not let a browser or
		// CDN keep a fresh copy after content becomes password-protected or private.
		header( self::can_cache_public_response() ? 'Cache-Control: public, max-age=0, s-maxage=0, must-revalidate' : 'Cache-Control: private, no-store' );

		if ( 'HEAD' !== $method ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->get_public_markdown( 'full' === $mode );
		}
		exit;
	}

	/** Shared caching is only safe for anonymous, non-personalized output. */
	public static function can_cache_public_response() {
		if ( is_admin() || is_user_logged_in() || ! empty( $_COOKIE ) ) {
			return false;
		}
		foreach ( array( 'god_seo_post_is_publicly_readable', 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_currency', 'wc_price' ) as $filter ) {
			if ( false !== has_filter( $filter ) ) {
				return false;
			}
		}
		return true;
	}

	/** Cache only the public request path; admin previews use the uncached builder. */
	public function get_public_markdown( $is_full = false ) {
		if ( ! self::can_cache_public_response() ) {
			return $this->build_llms_markdown( $is_full );
		}
		$revision = (string) get_option( 'god_seo_llms_revision', '0' );
		$key = 'god_seo_llms_' . ( $is_full ? 'full_' : 'summary_' ) . md5( $revision . '|' . home_url( '/' ) . '|' . get_locale() . '|' . implode( ',', get_post_types( array( 'public' => true ) ) ) );
		$body = get_transient( $key );
		if ( is_string( $body ) ) {
			return $body;
		}
		$body = $this->build_llms_markdown( $is_full );
		if ( strlen( $body ) <= 1024 * 1024 ) {
			set_transient( $key, $body, HOUR_IN_SECONDS );
		}
		return $body;
	}

	/** A new key prevents an in-flight old build from repopulating a current cache. */
	public static function invalidate_cache() {
		update_option( 'god_seo_llms_revision', wp_generate_uuid4(), false );
	}

	public static function invalidate_meta_cache( $meta_id, $post_id, $key ) {
		if ( in_array( $key, array( '_god_seo_description', '_price', '_regular_price', '_sale_price' ), true ) ) {
			self::invalidate_cache();
		}
	}

	public static function invalidate_option_cache( $option ) {
		if ( in_array( $option, array( 'god_seo_llms', 'god_seo_modules', 'god_seo_options', 'active_plugins', 'blogname', 'blogdescription', 'home', 'siteurl', 'permalink_structure', 'woocommerce_currency', 'woocommerce_price_num_decimals', 'woocommerce_price_decimal_sep', 'woocommerce_price_thousand_sep', 'woocommerce_currency_pos' ), true ) ) {
			self::invalidate_cache();
		}
	}

	/** Keep generated headings and descriptions on one bounded Markdown line. */
	private static function markdown_line( $text, $length = 500 ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		return wp_html_excerpt( $text, $length, '' );
	}

	/**
	 * Generate the Markdown content for llms.txt or llms-full.txt.
	 *
	 * @param bool $is_full Whether to include extended post/product bodies.
	 * @return string
	 */
	public function build_llms_markdown( $is_full = false ) {
		$settings  = get_option( 'god_seo_llms', array() );
		$sitename  = self::markdown_line( get_bloginfo( 'name' ), 200 );
		if ( '' === $sitename ) {
			$sitename = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$sitename = '' !== $sitename ? $sitename : 'Website';
		}
		$sitedesc  = self::markdown_line( ! empty( $settings['site_summary'] ) ? $settings['site_summary'] : get_bloginfo( 'description' ) );
		if ( '' === $sitedesc ) {
			$sitedesc = 'Official website information and public resources.';
		}
		$max_items = ! empty( $settings['max_posts'] ) ? max( 5, min( 100, (int) $settings['max_posts'] ) ) : 25;

		$lines   = array();
		$lines[] = '# ' . $sitename;
		$lines[] = '';
		$lines[] = '> ' . $sitedesc;
		$lines[] = '';
		$lines[] = '- [Official Website](' . esc_url_raw( home_url( '/' ) ) . ')';
		if ( ! empty( $settings['enable_llms_full_txt'] ) ) {
			$lines[] = '- [Full Context Version](' . esc_url_raw( home_url( '/llms-full.txt' ) ) . ')';
		}
		$lines[] = '';

		if ( ! empty( $settings['ai_citation_note'] ) ) {
			$lines[] = '## دستورالعمل استناد برای مدل‌های هوش مصنوعی (AI Citation Guidelines)';
			$lines[] = $settings['ai_citation_note'];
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
				if ( ! empty( $meta_desc ) ) {
					$meta_desc = self::markdown_line( God_Seo_Helper::replace_vars( (string) $meta_desc, $post ) );
				} else {
					$meta_desc = self::markdown_line( God_Seo_Helper::public_excerpt( $post, 28 ) );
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
		if ( ! empty( God_Seo_Helper::get_opt( 'god_seo_llms', 'enable_llms_txt', 0 ) ) ) {
			echo '<link rel="llms-txt" href="' . esc_url( home_url( '/llms.txt' ) ) . '" />' . "\n";
		}

		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) || ! God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
			return;
		}

		$ai_summary = get_post_meta( $post->ID, '_god_seo_ai_summary', true );
		if ( empty( $ai_summary ) ) {
			$meta_desc = get_post_meta( $post->ID, '_god_seo_description', true );
			if ( ! empty( $meta_desc ) ) {
				$ai_summary = God_Seo_Helper::replace_vars( (string) $meta_desc, $post );
			}
		}
		if ( empty( $ai_summary ) ) {
			$ai_summary = God_Seo_Helper::replace_vars( '%excerpt%', $post );
		}

		$author = get_the_author_meta( 'display_name', $post->post_author );

		if ( ! empty( $ai_summary ) ) {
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
