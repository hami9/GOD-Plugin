<?php
/**
 * Module: GOD SEO Parity PRO (Breadcrumbs, RSS, Attachment/Category Base, HTML/KML Sitemap,
 * Headless CMS API, Schema Conditions & Importer, Google OAuth2 Search Console & GA4).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Parity_Pro {

	const OAUTH_OPTION = 'god_seo_google_oauth';

	/**
	 * Constructor — registers all Rank Math PRO+ runtime hooks.
	 */
	public function __construct() {
		add_shortcode( 'god_seo_breadcrumb', array( __CLASS__, 'render_breadcrumbs_html' ) );
		add_shortcode( 'god_seo_html_sitemap', array( __CLASS__, 'render_html_sitemap_shortcode' ) );

		// Permalink cleaners, attachment redirects & ?replytocom cleanup.
		add_action( 'template_redirect', array( __CLASS__, 'handle_frontend_redirects_and_kml' ), 2 );
		add_filter( 'the_content_feed', array( __CLASS__, 'filter_rss_content' ), 20 );
		add_filter( 'the_excerpt_rss', array( __CLASS__, 'filter_rss_content' ), 20 );

		if ( God_Seo_Helper::get_opt( 'god_seo_options', 'remove_category_base', 0 ) ) {
			add_filter( 'category_link', array( __CLASS__, 'strip_category_base_link' ), 10, 2 );
			add_action( 'created_category', 'flush_rewrite_rules' );
			add_action( 'edited_category', 'flush_rewrite_rules' );
			add_action( 'delete_category', 'flush_rewrite_rules' );
		}

		// Always hooked: the request that switches the option on or off also rebuilds the rules.
		add_filter( 'category_rewrite_rules', array( __CLASS__, 'category_without_base_rewrite_rules' ) );

		// Google OAuth callback handler in wp-admin.
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_handle_google_oauth_callback' ) );
		}
	}

	/* ==================================================================
	 * 1. Breadcrumbs, Attachment Redirects, ?replytocom & Category Base
	 * ================================================================== */

	/**
	 * Render breadcrumbs HTML using active Local/Schema breadcrumb graph.
	 *
	 * @return string
	 */
	public static function render_breadcrumbs_html() {
		if ( class_exists( 'God_Seo_Local_Seo' ) ) {
			$local = new God_Seo_Local_Seo();
			return $local->render_breadcrumbs_shortcode();
		}
		return '';
	}

	/**
	 * Handle Attachment Page 301 Redirects, ?replytocom cleanup, legacy /category/ redirect, and /locations.kml.
	 */
	public static function handle_frontend_redirects_and_kml() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

		if ( preg_match( '#/locations\.kml$#i', $path ) ) {
			self::render_locations_kml();
			exit;
		}

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		// Strip ?replytocom=N spam/crawl-trap URLs.
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['replytocom'] ) && God_Seo_Helper::get_opt( 'god_seo_options', 'strip_replytocom', 1 ) ) {
			$clean = remove_query_arg( 'replytocom' );
			wp_safe_redirect( $clean, 301 );
			exit;
		}

		// Redirect attachment pages to parent post or file URL.
		if ( is_attachment() && God_Seo_Helper::get_opt( 'god_seo_options', 'redirect_attachments', 1 ) ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$target = $post->post_parent > 0 ? get_permalink( $post->post_parent ) : wp_get_attachment_url( $post->ID );
				if ( empty( $target ) ) {
					$target = home_url( '/' );
				}
				wp_safe_redirect( esc_url_raw( $target ), 301 );
				exit;
			}
		}

		// Redirect legacy /category/{slug}/ -> /{slug}/ when category base stripping is enabled.
		if ( God_Seo_Helper::get_opt( 'god_seo_options', 'remove_category_base', 0 ) && is_category() ) {
			$cat_base = trim( (string) get_option( 'category_base' ), '/' );
			$cat_base = '' !== $cat_base ? $cat_base : 'category';
			if ( 0 === strpos( ltrim( $path, '/' ), $cat_base . '/' ) ) {
				$term = get_queried_object();
				if ( $term instanceof WP_Term ) {
					$clean_link = get_term_link( $term );
					if ( ! is_wp_error( $clean_link ) && untrailingslashit( $clean_link ) !== untrailingslashit( home_url( $path ) ) ) {
						wp_safe_redirect( $clean_link, 301 );
						exit;
					}
				}
			}
		}
	}

	/**
	 * Strip `/category/` base from category term links cleanly.
	 *
	 * @param string $termlink Term URL.
	 * @param int    $term_id  Term ID.
	 * @return string
	 */
	public static function strip_category_base_link( $termlink, $term_id = 0 ) {
		$cat_base = trim( (string) get_option( 'category_base' ), '/' );
		$cat_base = '' !== $cat_base ? $cat_base : 'category';
		return str_replace( '/' . $cat_base . '/', '/', (string) $termlink );
	}

	/**
	 * Generate top-level rewrite rules for categories without `/category/` base.
	 *
	 * @param array $rules Existing category rules.
	 * @return array
	 */
	public static function category_without_base_rewrite_rules( $rules ) {
		if ( ! God_Seo_Helper::get_opt( 'god_seo_options', 'remove_category_base', 0 ) ) {
			return $rules;
		}
		$categories = get_categories( array( 'hide_empty' => false ) );
		if ( empty( $categories ) || is_wp_error( $categories ) ) {
			return $rules;
		}
		$out = array();
		foreach ( $categories as $cat ) {
			$nicename = $cat->slug;
			if ( $cat->parent > 0 ) {
				$parents = get_category_parents( $cat->parent, false, '/', true );
				if ( is_string( $parents ) ) {
					$nicename = $parents . $nicename;
				}
			}
			$slug_rx = God_Seo_Helper::rewrite_path_regex( $nicename );
			$out[ "({$slug_rx})/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$" ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
			$out[ "({$slug_rx})/page/?([0-9]{1,})/?$" ]                 = 'index.php?category_name=$matches[1]&paged=$matches[2]';
			$out[ "({$slug_rx})/?$" ]                                   = 'index.php?category_name=$matches[1]';
		}
		return $out + $rules;
	}

	/* ==================================================================
	 * 2. RSS Before / After Content
	 * ================================================================== */

	/**
	 * Prepend & append configured Rank Math style RSS attribution blocks.
	 *
	 * @param string $content Feed item HTML.
	 * @return string
	 */
	public static function filter_rss_content( $content ) {
		if ( ! is_feed() ) {
			return $content;
		}
		$before = (string) God_Seo_Helper::get_opt( 'god_seo_options', 'rss_before_content', '' );
		$after  = (string) God_Seo_Helper::get_opt( 'god_seo_options', 'rss_after_content', '<p>مطلب <a href="%POSTLINK%">%POSTLINK%</a> اولین بار در <a href="%BLOGLINK%">%BLOGLINK%</a> منتشر شد.</p>' );
		if ( '' === trim( $before ) && '' === trim( $after ) ) {
			return $content;
		}

		$post          = get_post();
		$post_link     = $post ? get_permalink( $post ) : home_url( '/' );
		$post_title    = $post ? get_the_title( $post ) : get_bloginfo( 'name' );
		$author_id     = $post ? (int) $post->post_author : 0;
		$author_link   = $author_id ? get_author_posts_url( $author_id ) : home_url( '/' );
		$author_name   = $author_id ? get_the_author_meta( 'display_name', $author_id ) : get_bloginfo( 'name' );
		$thumb_url     = $post ? (string) get_the_post_thumbnail_url( $post, 'medium' ) : '';
		$featured_html = '' !== $thumb_url ? '<p><img src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $post_title ) . '" /></p>' : '';

		$vars = array(
			'%AUTHORLINK%'    => '<a href="' . esc_url( $author_link ) . '">' . esc_html( $author_name ) . '</a>',
			'%POSTLINK%'      => '<a href="' . esc_url( $post_link ) . '">' . esc_html( $post_title ) . '</a>',
			'%BLOGLINK%'      => '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>',
			'%BLOGDESCLINK%'  => '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) . ' — ' . get_bloginfo( 'description' ) ) . '</a>',
			'%FEATUREDIMAGE%' => $featured_html,
		);

		$b = '' !== trim( $before ) ? wp_kses_post( strtr( $before, $vars ) ) . "\n" : '';
		$a = '' !== trim( $after ) ? "\n" . wp_kses_post( strtr( $after, $vars ) ) : '';
		return $b . $content . $a;
	}

	/* ==================================================================
	 * 3. Local SEO KML Sitemap (/locations.kml) & HTML Sitemap Shortcode
	 * ================================================================== */

	/**
	 * Render valid Google KML sitemap for primary business & extra branches.
	 */
	public static function render_locations_kml() {
		$local     = get_option( 'god_seo_local', array() );
		$local     = is_array( $local ) ? $local : array();
		$locations = array();

		if ( ! empty( $local['street_address'] ) || ( ! empty( $local['latitude'] ) && ! empty( $local['longitude'] ) ) ) {
			$locations[] = array(
				'name'    => ! empty( $local['business_name'] ) ? $local['business_name'] : get_bloginfo( 'name' ),
				'address' => trim( (string) ( isset( $local['city'] ) ? $local['city'] : '' ) . ' ' . ( isset( $local['street_address'] ) ? $local['street_address'] : '' ) ),
				'phone'   => isset( $local['phone'] ) ? $local['phone'] : '',
				'lat'     => isset( $local['latitude'] ) ? (string) $local['latitude'] : '35.6892',
				'lng'     => isset( $local['longitude'] ) ? (string) $local['longitude'] : '51.3890',
			);
		}
		if ( ! empty( $local['extra_locations'] ) && is_array( $local['extra_locations'] ) ) {
			foreach ( $local['extra_locations'] as $loc ) {
				if ( is_array( $loc ) && ! empty( $loc['name'] ) ) {
					$locations[] = $loc;
				}
			}
		}

		status_header( 200 );
		header( 'Content-Type: application/vnd.google-earth.kml+xml; charset=utf-8' );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<kml xmlns="http://www.opengis.net/kml/2.2">' . "\n<Document>\n";
		echo "\t<name>" . esc_xml( get_bloginfo( 'name' ) . ' Locations' ) . "</name>\n";
		foreach ( $locations as $loc ) {
			$lat = preg_replace( '/[^0-9.\-]/', '', (string) ( isset( $loc['lat'] ) ? $loc['lat'] : '35.6892' ) );
			$lng = preg_replace( '/[^0-9.\-]/', '', (string) ( isset( $loc['lng'] ) ? $loc['lng'] : '51.3890' ) );
			echo "\t<Placemark>\n";
			echo "\t\t<name>" . esc_xml( (string) $loc['name'] ) . "</name>\n";
			if ( ! empty( $loc['address'] ) ) {
				echo "\t\t<address>" . esc_xml( (string) $loc['address'] ) . "</address>\n";
			}
			if ( ! empty( $loc['phone'] ) ) {
				echo "\t\t<phoneNumber>" . esc_xml( (string) $loc['phone'] ) . "</phoneNumber>\n";
			}
			echo "\t\t<Point><coordinates>" . esc_xml( $lng . ',' . $lat . ',0' ) . "</coordinates></Point>\n";
			echo "\t</Placemark>\n";
		}
		echo "</Document>\n</kml>";
	}

	/**
	 * Render [god_seo_html_sitemap] shortcode cleanly grouped by content type.
	 *
	 * @param array $atts Optional attributes (`post_types`).
	 * @return string
	 */
	public static function render_html_sitemap_shortcode( $atts = array() ) {
		$atts  = shortcode_atts( array( 'limit' => 50 ), $atts );
		$limit = max( 5, min( 200, (int) $atts['limit'] ) );
		$sections = array(
			'page'    => 'برگه‌ها',
			'post'    => 'مقالات و نوشته‌ها',
			'product' => 'محصولات',
		);

		$html = '<div class="god-seo-html-sitemap" dir="rtl">';
		foreach ( $sections as $pt => $label ) {
			if ( ! post_type_exists( $pt ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'      => $pt,
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			);
			$links = array();
			foreach ( $posts as $p ) {
				if ( God_Seo_Ownership::post_in_sitemap( $p ) ) {
					$links[] = '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></li>';
				}
			}
			if ( ! empty( $links ) ) {
				$html .= '<section class="god-seo-html-sitemap-group"><h3>' . esc_html( $label ) . '</h3><ul>' . implode( '', $links ) . '</ul></section>';
			}
		}

		$cats = get_categories( array( 'hide_empty' => true, 'number' => $limit ) );
		if ( is_array( $cats ) && ! empty( $cats ) ) {
			$c_links = array();
			foreach ( $cats as $c ) {
				if ( God_Seo_Ownership::term_in_sitemap( $c ) ) {
					$c_links[] = '<li><a href="' . esc_url( get_category_link( $c->term_id ) ) . '">' . esc_html( $c->name ) . '</a></li>';
				}
			}
			if ( ! empty( $c_links ) ) {
				$html .= '<section class="god-seo-html-sitemap-group"><h3>دسته‌بندی‌ها</h3><ul>' . implode( '', $c_links ) . '</ul></section>';
			}
		}
		$html .= '</div>';
		return $html;
	}

	/* ==================================================================
	 * 4. Schema Template Display Conditions + URL/HTML/JSON Importer
	 * ================================================================== */

	/**
	 * Evaluate Rank Math PRO style Include/Exclude rules for a Schema Template on a post.
	 *
	 * @param array   $template Template config row.
	 * @param WP_Post $post     Target post.
	 * @return bool
	 */
	public static function matches_schema_template( $template, $post ) {
		if ( ! is_array( $template ) || ! ( $post instanceof WP_Post ) ) {
			return false;
		}
		$cond = isset( $template['condition'] ) ? (string) $template['condition'] : '';
		$base = ( 'entire_site' === $cond )
			|| ( 'all_products' === $cond && 'product' === $post->post_type )
			|| ( 'all_posts' === $cond && 'post' === $post->post_type )
			|| ( 'all_pages' === $cond && 'page' === $post->post_type );

		if ( ! empty( $template['include_rules'] ) && is_array( $template['include_rules'] ) ) {
			$base = false;
			foreach ( $template['include_rules'] as $rule ) {
				if ( self::eval_single_schema_rule( $rule, $post ) ) {
					$base = true;
					break;
				}
			}
		}

		if ( ! $base ) {
			return false;
		}

		if ( ! empty( $template['exclude_rules'] ) && is_array( $template['exclude_rules'] ) ) {
			foreach ( $template['exclude_rules'] as $rule ) {
				if ( self::eval_single_schema_rule( $rule, $post ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Evaluate one schema display condition rule (`type` + `value`).
	 *
	 * @param array   $rule Rule array.
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private static function eval_single_schema_rule( $rule, $post ) {
		$type = isset( $rule['type'] ) ? (string) $rule['type'] : '';
		$val  = isset( $rule['value'] ) ? (string) $rule['value'] : '';

		if ( 'entire_site' === $type ) {
			return true;
		}
		if ( 'post_type' === $type ) {
			return $post->post_type === $val;
		}
		if ( 'post_id' === $type ) {
			$ids = array_map( 'intval', preg_split( '/[\s,]+/', $val ) );
			return in_array( (int) $post->ID, $ids, true );
		}
		if ( 'category' === $type && '' !== $val ) {
			return has_term( is_numeric( $val ) ? (int) $val : $val, 'product' === $post->post_type ? 'product_cat' : 'category', $post->ID );
		}
		if ( 'is_front_page' === $type ) {
			return (int) get_option( 'page_on_front' ) === (int) $post->ID;
		}
		return false;
	}

	/**
	 * Extract valid JSON-LD Schema nodes from a URL, raw HTML page, or JSON-LD snippet.
	 *
	 * @param string $source HTTP URL, HTML `<script>` markup, or raw JSON string.
	 * @return array{ok:bool,nodes:array,json:string,message:string}
	 */
	public static function import_schema_from_source( $source ) {
		$source = trim( (string) $source );
		if ( '' === $source ) {
			return array( 'ok' => false, 'nodes' => array(), 'json' => '', 'message' => 'آدرس URL، کد HTML یا JSON-LD وارد نشده است.' );
		}

		$raw = $source;
		if ( preg_match( '#^https?://#i', $source ) ) {
			$res = God_Seo_Http_Policy::request( $source, array( 'timeout' => 10 ) );
			if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) >= 400 ) {
				return array( 'ok' => false, 'nodes' => array(), 'json' => '', 'message' => 'دریافت صفحه مقصد ناموفق بود.' );
			}
			$raw = (string) wp_remote_retrieve_body( $res );
		}

		$candidates = array();
		if ( preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $raw, $m ) ) {
			$candidates = $m[1];
		} else {
			$candidates[] = $raw;
		}

		$nodes = array();
		foreach ( $candidates as $cand ) {
			$decoded = json_decode( trim( html_entity_decode( (string) $cand, ENT_QUOTES, 'UTF-8' ) ), true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
				foreach ( $decoded['@graph'] as $item ) {
					if ( is_array( $item ) && ! empty( $item['@type'] ) ) {
						unset( $item['@context'] );
						$nodes[] = $item;
					}
				}
			} elseif ( isset( $decoded['@type'] ) ) {
				unset( $decoded['@context'] );
				$nodes[] = $decoded;
			} elseif ( array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) ) {
				foreach ( $decoded as $item ) {
					if ( is_array( $item ) && ! empty( $item['@type'] ) ) {
						unset( $item['@context'] );
						$nodes[] = $item;
					}
				}
			}
		}

		if ( empty( $nodes ) ) {
			return array( 'ok' => false, 'nodes' => array(), 'json' => '', 'message' => 'هیچ اسکیمای JSON-LD معتبری در ورودی یافت نشد.' );
		}

		return array(
			'ok'      => true,
			'nodes'   => $nodes,
			'json'    => wp_json_encode( 1 === count( $nodes ) ? $nodes[0] : $nodes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'message' => sprintf( '%d اسکیما با موفقیت استخراج و آماده اعمال شد.', count( $nodes ) ),
		);
	}

	/* ==================================================================
	 * 5. Headless CMS Endpoint Payload Builder
	 * ================================================================== */

	/**
	 * Build complete SEO head payload for a URL or post ID (Headless Next.js/Nuxt consumption).
	 *
	 * @param string $url     Target URL or relative path.
	 * @param int    $post_id Optional post ID.
	 * @return array
	 */
	public static function build_headless_payload( $url = '', $post_id = 0 ) {
		$pid = (int) $post_id;
		if ( $pid <= 0 && '' !== (string) $url ) {
			$pid = url_to_postid( esc_url_raw( $url ) );
		}

		if ( $pid > 0 ) {
			$post = get_post( $pid );
			if ( ! ( $post instanceof WP_Post ) || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
				return array( 'found' => false, 'message' => 'صفحه منتشرشده‌ای با این شناسه/آدرس یافت نشد.' );
			}
			$title_raw   = get_post_meta( $post->ID, '_god_seo_title', true ) ?: God_Seo_Helper::get_opt( 'god_seo_titles', $post->post_type . '_title', '%title% %sep% %sitename%' );
			$desc_raw    = get_post_meta( $post->ID, '_god_seo_description', true ) ?: God_Seo_Helper::get_opt( 'god_seo_titles', $post->post_type . '_description', '%excerpt%' );
			$title       = God_Seo_Helper::replace_vars( $title_raw, $post );
			$description = God_Seo_Helper::replace_vars( $desc_raw, $post );
			$state       = God_Seo_Ownership::post_index_state( $post, 1 );
			$og_img      = get_post_meta( $post->ID, '_god_seo_og_image', true ) ?: (string) get_the_post_thumbnail_url( $post, 'full' );
			$schema      = class_exists( 'God_Seo_Schema' ) ? ( new God_Seo_Schema() )->build_singular_node( $post ) : array();

			return array(
				'found'       => true,
				'id'          => $post->ID,
				'type'        => $post->post_type,
				'title'       => $title,
				'description' => $description,
				'robots'      => implode( ', ', $state['rules'] ),
				'canonical'   => $state['canonical'],
				'og'          => array(
					'title'       => get_post_meta( $post->ID, '_god_seo_og_title', true ) ?: $title,
					'description' => get_post_meta( $post->ID, '_god_seo_og_description', true ) ?: $description,
					'image'       => $og_img,
					'url'         => $state['canonical'],
				),
				'json_ld'     => $schema ? array( '@context' => 'https://schema.org', '@graph' => array( $schema ) ) : array(),
			);
		}

		// Home fallback.
		$title = God_Seo_Helper::replace_vars( God_Seo_Helper::get_opt( 'god_seo_titles', 'home_title', '%sitename% %sep% %sitedesc%' ) );
		$desc  = God_Seo_Helper::replace_vars( God_Seo_Helper::get_opt( 'god_seo_titles', 'home_description', get_bloginfo( 'description' ) ) );
		return array(
			'found'       => true,
			'type'        => 'home',
			'title'       => $title,
			'description' => $desc,
			'robots'      => '0' === (string) get_option( 'blog_public' ) ? 'noindex, nofollow' : 'index, follow',
			'canonical'   => home_url( '/' ),
			'og'          => array(
				'title'       => $title,
				'description' => $desc,
				'image'       => (string) God_Seo_Helper::get_opt( 'god_seo_titles', 'default_og_image', '' ),
				'url'         => home_url( '/' ),
			),
			'json_ld'     => array(),
		);
	}

	/* ==================================================================
	 * 6. Google OAuth2 Client (Search Console & GA4 API)
	 * ================================================================== */

	/**
	 * Load non-autoloaded Google OAuth2 config & tokens.
	 *
	 * @return array
	 */
	public static function get_google_oauth_config() {
		$saved = get_option( self::OAUTH_OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'client_id'       => '',
				'client_secret'   => '',
				'gsc_site_url'    => home_url( '/' ),
				'ga4_property_id' => '',
				'access_token'    => '',
				'refresh_token'   => '',
				'expires_at'      => 0,
				'last_sync'       => '',
				'ga4_summary'     => array(),
			)
		);
	}

	/**
	 * Save sanitized Google OAuth2 configuration with autoload=false.
	 *
	 * @param array $vals Partial config values.
	 * @return array
	 */
	public static function save_google_oauth_config( $vals ) {
		$cur = self::get_google_oauth_config();
		foreach ( array( 'client_id', 'client_secret', 'gsc_site_url', 'ga4_property_id', 'access_token', 'refresh_token', 'last_sync' ) as $k ) {
			if ( isset( $vals[ $k ] ) ) {
				$v = trim( sanitize_text_field( (string) $vals[ $k ] ) );
				if ( 'client_secret' === $k && '' === $v ) {
					continue;
				}
				$cur[ $k ] = $v;
			}
		}
		if ( isset( $vals['expires_at'] ) ) {
			$cur['expires_at'] = (int) $vals['expires_at'];
		}
		if ( isset( $vals['ga4_summary'] ) && is_array( $vals['ga4_summary'] ) ) {
			$cur['ga4_summary'] = $vals['ga4_summary'];
		}
		delete_option( self::OAUTH_OPTION );
		add_option( self::OAUTH_OPTION, $cur, '', false );
		return $cur;
	}

	/**
	 * Build Google OAuth2 authorization URL with CSRF state.
	 *
	 * @return string
	 */
	public static function build_google_authorize_url() {
		$cfg = self::get_google_oauth_config();
		if ( empty( $cfg['client_id'] ) ) {
			return '';
		}
		$state = wp_generate_password( 24, false, false );
		set_transient( 'god_seo_g_oauth_' . $state, get_current_user_id(), 15 * MINUTE_IN_SECONDS );
		$redirect_uri = admin_url( 'admin.php?page=god-seo-analytics&god_g_oauth=1' );

		return add_query_arg(
			array(
				'client_id'     => $cfg['client_id'],
				'redirect_uri'  => $redirect_uri,
				'response_type' => 'code',
				'scope'         => 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly',
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
	}

	/**
	 * Handle OAuth2 callback code in wp-admin and exchange for tokens.
	 */
	public static function maybe_handle_google_oauth_callback() {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( empty( $_GET['god_g_oauth'] ) || empty( $_GET['code'] ) || empty( $_GET['state'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$uid   = (int) get_transient( 'god_seo_g_oauth_' . $state );
		delete_transient( 'god_seo_g_oauth_' . $state );
		if ( $uid !== get_current_user_id() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification
		$code         = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		$redirect_uri = admin_url( 'admin.php?page=god-seo-analytics&god_g_oauth=1' );
		self::exchange_oauth_code( $code, $redirect_uri );
		wp_safe_redirect( admin_url( 'admin.php?page=god-seo-analytics&oauth_done=1' ) );
		exit;
	}

	/**
	 * Exchange Google OAuth2 authorization code or refresh token for an access token.
	 *
	 * @param string $code         Auth code.
	 * @param string $redirect_uri Redirect URI.
	 * @return array{ok:bool,message:string}
	 */
	public static function exchange_oauth_code( $code, $redirect_uri ) {
		$cfg = self::get_google_oauth_config();
		if ( empty( $cfg['client_id'] ) || empty( $cfg['client_secret'] ) ) {
			return array( 'ok' => false, 'message' => 'Client ID و Client Secret گوگل ثبت نشده‌اند.' );
		}
		$res = God_Seo_Http_Policy::request(
			'https://oauth2.googleapis.com/token',
			array(
				'method'  => 'POST',
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $cfg['client_id'],
					'client_secret' => $cfg['client_secret'],
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'message' => $res->get_error_message() );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			return array( 'ok' => false, 'message' => isset( $body['error_description'] ) ? (string) $body['error_description'] : 'دریافت توکن گوگل ناموفق بود.' );
		}

		self::save_google_oauth_config(
			array(
				'access_token'  => (string) $body['access_token'],
				'refresh_token' => ! empty( $body['refresh_token'] ) ? (string) $body['refresh_token'] : $cfg['refresh_token'],
				'expires_at'    => time() + max( 300, (int) ( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) ) - 60,
			)
		);
		return array( 'ok' => true, 'message' => 'اتصال رسمی به Google Search Console و GA4 با موفقیت برقرار شد.' );
	}

	/**
	 * Error text of a Google API answer, or '' when the call worked.
	 *
	 * @param array|WP_Error $res HTTP response.
	 * @return string
	 */
	private static function google_error( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 === $code && is_array( $body ) && empty( $body['error'] ) ) {
			return '';
		}
		$msg = '';
		if ( is_array( $body ) ) {
			if ( isset( $body['error_description'] ) && is_string( $body['error_description'] ) ) {
				$msg = $body['error_description'];
			} elseif ( isset( $body['error']['message'] ) && is_string( $body['error']['message'] ) ) {
				$msg = $body['error']['message'];
			} elseif ( isset( $body['error'] ) && is_string( $body['error'] ) ) {
				$msg = $body['error'];
			}
		}
		$msg = sanitize_text_field( $msg );
		return '' !== $msg ? sprintf( '%s (HTTP %d)', $msg, $code ) : sprintf( 'پاسخ نامعتبر گوگل (HTTP %d)', $code );
	}

	/**
	 * Obtain valid access token, refreshing automatically when expired.
	 *
	 * @param string $error Set to the error of Google when refreshing fails.
	 * @return string
	 */
	public static function get_valid_access_token( &$error = '' ) {
		$cfg = self::get_google_oauth_config();
		if ( ! empty( $cfg['access_token'] ) && (int) $cfg['expires_at'] > time() ) {
			return (string) $cfg['access_token'];
		}
		if ( empty( $cfg['refresh_token'] ) || empty( $cfg['client_id'] ) || empty( $cfg['client_secret'] ) ) {
			return '';
		}
		$res = God_Seo_Http_Policy::request(
			'https://oauth2.googleapis.com/token',
			array(
				'method'  => 'POST',
				'timeout' => 15,
				'body'    => array(
					'client_id'     => $cfg['client_id'],
					'client_secret' => $cfg['client_secret'],
					'refresh_token' => $cfg['refresh_token'],
					'grant_type'    => 'refresh_token',
				),
			)
		);
		$error = self::google_error( $res );
		if ( '' !== $error ) {
			return '';
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			return '';
		}
		self::save_google_oauth_config(
			array(
				'access_token' => (string) $body['access_token'],
				'expires_at'   => time() + max( 300, (int) ( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) ) - 60,
			)
		);
		return (string) $body['access_token'];
	}

	/**
	 * Pull top Search Console queries & pages + GA4 metrics via Google APIs.
	 *
	 * @param int $days Lookback window in days.
	 * @return array{ok:bool,synced_keywords:int,ga4:array,message:string}
	 */
	public static function sync_google_search_console_and_ga4( $days = 28 ) {
		$error = '';
		$token = self::get_valid_access_token( $error );
		if ( '' === $token ) {
			return array(
				'ok'              => false,
				'synced_keywords' => 0,
				'ga4'             => array(),
				'message'         => '' !== $error ? 'اتصال به گوگل تمدید نشد؛ دوباره متصل شوید. پاسخ گوگل: ' . $error : 'ابتدا اتصال Google OAuth2 را برقرار کنید.',
			);
		}
		$cfg   = self::get_google_oauth_config();
		$site  = ! empty( $cfg['gsc_site_url'] ) ? $cfg['gsc_site_url'] : home_url( '/' );
		$start = gmdate( 'Y-m-d', time() - ( max( 1, (int) $days ) * DAY_IN_SECONDS ) );
		$end   = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );

		$synced = 0;
		$gsc_ep = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query';
		$res    = God_Seo_Http_Policy::request(
			$gsc_ep,
			array(
				'method'  => 'POST',
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'startDate'  => $start,
						'endDate'    => $end,
						'dimensions' => array( 'query', 'page' ),
						'rowLimit'   => 100,
					)
				),
			)
		);

		$errors    = array();
		$gsc_error = self::google_error( $res );
		if ( '' !== $gsc_error ) {
			$errors[] = 'Search Console: ' . $gsc_error;
		} else {
			$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $data['rows'] ) && is_array( $data['rows'] ) ) {
				foreach ( $data['rows'] as $row ) {
					$kw   = isset( $row['keys'][0] ) ? (string) $row['keys'][0] : '';
					$page = isset( $row['keys'][1] ) ? (string) $row['keys'][1] : $site;
					if ( '' !== $kw && class_exists( 'God_Seo_Analytics' ) ) {
						God_Seo_Analytics::add_tracked_keyword(
							$kw,
							$page,
							isset( $row['position'] ) ? round( (float) $row['position'], 1 ) : 0.0,
							isset( $row['clicks'] ) ? (int) $row['clicks'] : 0,
							isset( $row['impressions'] ) ? (int) $row['impressions'] : 0
						);
						$synced++;
					}
				}
			}
		}

		$ga4_summary = array();
		if ( ! empty( $cfg['ga4_property_id'] ) ) {
			$prop   = preg_replace( '/[^0-9]/', '', (string) $cfg['ga4_property_id'] );
			$ga_ep  = 'https://analyticsdata.googleapis.com/v1beta/properties/' . $prop . ':runReport';
			$ga_res = God_Seo_Http_Policy::request(
				$ga_ep,
				array(
					'method'  => 'POST',
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'dateRanges' => array( array( 'startDate' => $start, 'endDate' => 'today' ) ),
							'metrics'    => array(
								array( 'name' => 'activeUsers' ),
								array( 'name' => 'sessions' ),
								array( 'name' => 'screenPageViews' ),
							),
						)
					),
				)
			);
			$ga_error = self::google_error( $ga_res );
			if ( '' !== $ga_error ) {
				$errors[]    = 'GA4: ' . $ga_error;
				$ga4_summary = null; // Keep the numbers of the last good sync.
			} else {
				$ga_data = json_decode( (string) wp_remote_retrieve_body( $ga_res ), true );
				$vals    = isset( $ga_data['rows'][0]['metricValues'] ) ? $ga_data['rows'][0]['metricValues'] : array();
				$ga4_summary = array(
					'active_users' => isset( $vals[0]['value'] ) ? (int) $vals[0]['value'] : 0,
					'sessions'     => isset( $vals[1]['value'] ) ? (int) $vals[1]['value'] : 0,
					'page_views'   => isset( $vals[2]['value'] ) ? (int) $vals[2]['value'] : 0,
				);
			}
		}

		$save = null !== $ga4_summary ? array( 'ga4_summary' => $ga4_summary ) : array();
		if ( ! $errors ) {
			$save['last_sync'] = current_time( 'mysql' );
		}
		if ( $save ) {
			self::save_google_oauth_config( $save );
		}

		if ( $errors ) {
			return array(
				'ok'              => false,
				'synced_keywords' => $synced,
				'ga4'             => null !== $ga4_summary ? $ga4_summary : array(),
				'message'         => 'همگام‌سازی کامل نشد. پاسخ گوگل: ' . implode( ' | ', $errors ),
			);
		}

		return array(
			'ok'              => true,
			'synced_keywords' => $synced,
			'ga4'             => $ga4_summary,
			'message'         => sprintf( 'همگام‌سازی سرچ کنسول (%d کلیدواژه) و GA4 با موفقیت انجام شد.', $synced ),
		);
	}
}

if ( ! function_exists( 'god_seo_the_breadcrumbs' ) ) {
	/**
	 * Public PHP theme template helper for GOD SEO breadcrumbs (`if (function_exists('god_seo_the_breadcrumbs'))`).
	 *
	 * @param bool $echo Echo HTML or return string.
	 * @return string
	 */
	function god_seo_the_breadcrumbs( $echo = true ) {
		$html = God_Seo_Parity_Pro::render_breadcrumbs_html();
		if ( $echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		return $html;
	}
}
