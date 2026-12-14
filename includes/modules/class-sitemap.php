<?php
/**
 * Module: XML Sitemap, Google News Sitemap & Video Sitemap (YouTube + Aparat).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once dirname( __DIR__ ) . '/class-seo-ownership.php';
}

class God_Seo_Sitemap {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ), 1 );
		// Disable default WordPress core simple sitemap so GOD SEO Sitemap takes over cleanly
		// (only when GOD SEO owns sitemaps; otherwise another SEO plugin / core serves them).
		add_filter( 'wp_sitemaps_enabled', array( $this, 'filter_core_sitemaps_enabled' ) );
	}

	/**
	 * Keep WordPress core sitemaps off only while GOD SEO serves its own.
	 *
	 * @param bool $enabled Current value.
	 * @return bool
	 */
	public function filter_core_sitemaps_enabled( $enabled ) {
		return God_Seo_Ownership::owns( 'sitemap' ) ? false : $enabled;
	}

	/**
	 * Register rewrite rules for XML sitemaps and XSL stylesheet.
	 */
	public function register_rewrite_rules() {
		if ( ! God_Seo_Ownership::owns( 'sitemap' ) ) {
			return;
		}
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?god_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^([a-z0-9_-]+)-sitemap\.xml$', 'index.php?god_seo_sitemap=$matches[1]', 'top' );
		add_rewrite_rule( '^god-seo-sitemap\.xsl$', 'index.php?god_seo_sitemap=xsl', 'top' );
	}

	/**
	 * Register query variable.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'god_seo_sitemap';
		return $vars;
	}

	/**
	 * Intercept sitemap XML/XSL requests.
	 */
	public function maybe_render_sitemap() {
		if ( ! God_Seo_Ownership::owns( 'sitemap' ) ) {
			return;
		}

		$type = get_query_var( 'god_seo_sitemap' );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );

		if ( empty( $type ) && is_string( $path ) ) {
			if ( preg_match( '#/(sitemap_index|sitemap)\.xml$#i', $path ) ) {
				$type = 'index';
			} elseif ( preg_match( '#/([a-z0-9_-]+)-sitemap\.xml$#i', $path, $m ) ) {
				$type = strtolower( $m[1] );
			} elseif ( preg_match( '#/god-seo-sitemap\.xsl$#i', $path ) ) {
				$type = 'xsl';
			}
		}

		if ( empty( $type ) ) {
			return;
		}

		$route = self::resolve_route( $type );
		global $wp_query;
		if ( null === $route ) {
			// Unknown sitemap name: let WordPress serve a real 404.
			if ( $wp_query instanceof WP_Query ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();
			return;
		}

		$mods = function_exists( 'god_seo' ) && god_seo()->modules ? god_seo()->modules : null;
		$allowed_route = true;
		if ( 'news' === $route['kind'] && $mods && ! $mods->is_active( 'news-sitemap' ) ) {
			$allowed_route = false;
		} elseif ( 'video' === $route['kind'] && $mods && ! $mods->is_active( 'video-sitemap' ) ) {
			$allowed_route = false;
		} elseif ( in_array( $route['kind'], array( 'post', 'taxonomy' ), true ) && ! self::is_listed_route( $route ) ) {
			$allowed_route = false;
		}
		if ( ! $allowed_route ) {
			if ( $wp_query instanceof WP_Query ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();
			return;
		}

		if ( $wp_query instanceof WP_Query ) {
			$wp_query->is_404 = false;
		}
		status_header( 200 );
		header( 'X-Robots-Tag: noindex, follow', true );

		if ( 'xsl' === $route['kind'] ) {
			header( 'Content-Type: text/xsl; charset=utf-8' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_xsl_stylesheet();
			exit;
		}

		header( 'Content-Type: application/xml; charset=utf-8' );

		if ( 'index' === $route['kind'] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_sitemap_index();
		} elseif ( 'news' === $route['kind'] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_news_sitemap();
		} elseif ( 'video' === $route['kind'] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_video_sitemap();
		} elseif ( 'taxonomy' === $route['kind'] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_taxonomy_sitemap( $route['name'], $route['page'] );
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_post_type_sitemap( $route['name'], $route['page'] );
		}
		exit;
	}

	/**
	 * Map a sitemap name (e.g. "post2", "category", "news") to a route, or null when unknown.
	 *
	 * @param string $type Sitemap name from the URL.
	 * @return array|null array( kind, name, page )
	 */
	public static function resolve_route( $type ) {
		$type = strtolower( (string) $type );
		if ( in_array( $type, array( 'index', 'xsl', 'news', 'video' ), true ) ) {
			return array( 'kind' => $type, 'name' => $type, 'page' => 1 );
		}
		if ( preg_match( '/^(post_tag|product_cat|category)(\d*)$/', $type, $m ) ) {
			$page = '' === $m[2] ? 1 : (int) $m[2];
			if ( $page < 1 || ! taxonomy_exists( $m[1] ) ) {
				return null;
			}
			return array( 'kind' => 'taxonomy', 'name' => $m[1], 'page' => $page );
		}
		if ( preg_match( '/^(post|page|product)(\d*)$/', $type, $m ) ) {
			$page = '' === $m[2] ? 1 : (int) $m[2];
			if ( $page < 1 || ! post_type_exists( $m[1] ) ) {
				return null;
			}
			return array( 'kind' => 'post', 'name' => $m[1], 'page' => $page );
		}
		return null;
	}

	/**
	 * Is this post-type/taxonomy sitemap switched on, and does this page number exist?
	 *
	 * @param array $route Route from resolve_route().
	 * @return bool
	 */
	private static function is_listed_route( $route ) {
		$flags = array(
			'post'        => 'include_posts',
			'page'        => 'include_pages',
			'product'     => 'include_products',
			'category'    => 'include_categories',
			'product_cat' => 'include_categories',
		);
		$cfg  = get_option( 'god_seo_sitemap', array() );
		$flag = isset( $flags[ $route['name'] ] ) ? $flags[ $route['name'] ] : '';
		if ( '' !== $flag && is_array( $cfg ) && isset( $cfg[ $flag ] ) && empty( $cfg[ $flag ] ) ) {
			return false;
		}
		if ( $route['page'] < 2 ) {
			return true;
		}
		return $route['page'] <= ( 'taxonomy' === $route['kind'] ? self::taxonomy_pages( $route['name'] ) : self::post_type_pages( $route['name'] ) );
	}

	/**
	 * Number of sitemap files of a post type (at least 1).
	 *
	 * @param string $post_type Post type.
	 * @return int
	 */
	private static function post_type_pages( $post_type ) {
		return max( 1, (int) ceil( self::count_listable( $post_type ) / self::items_per_page() ) );
	}

	/**
	 * Number of sitemap files of a taxonomy (at least 1).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private static function taxonomy_pages( $taxonomy ) {
		$total = wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
		return is_wp_error( $total ) ? 1 : max( 1, (int) ceil( (int) $total / self::items_per_page() ) );
	}

	/**
	 * Format a GMT MySQL datetime as an ISO 8601 lastmod, or '' when unusable.
	 *
	 * @param string $gmt post_modified_gmt value.
	 * @return string
	 */
	private static function lastmod_from_gmt( $gmt ) {
		if ( empty( $gmt ) || '0000-00-00 00:00:00' === $gmt ) {
			return '';
		}
		$ts = strtotime( $gmt . ' UTC' );
		return $ts ? gmdate( 'c', $ts ) : '';
	}

	/**
	 * Count published, non password-protected posts of a type.
	 *
	 * @param string $post_type Post type.
	 * @return int
	 */
	private static function count_listable( $post_type ) {
		$q = new WP_Query(
			array(
				'post_type'           => $post_type,
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => 1,
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * lastmod (ISO 8601) of the newest listable post matching extra query args; '' if none.
	 *
	 * @param array $args WP_Query args (post_type, tax_query, offset...).
	 * @return string
	 */
	private static function newest_lastmod( $args ) {
		$posts = get_posts(
			array_merge(
				array(
					'post_status'    => 'publish',
					'has_password'   => false,
					'posts_per_page' => 1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				),
				$args
			)
		);
		return $posts ? self::lastmod_from_gmt( $posts[0]->post_modified_gmt ) : '';
	}

	/**
	 * Render root sitemap_index.xml.
	 *
	 * @return string
	 */
	private function render_sitemap_index() {
		$cfg   = get_option( 'god_seo_sitemap', array() );
		$xsl   = home_url( '/god-seo-sitemap.xsl' );
		$items = array(); // Each: array( loc, lastmod ).

		$limit = self::items_per_page();
		foreach ( array( 'post' => 'include_posts', 'page' => 'include_pages', 'product' => 'include_products' ) as $pt => $flag ) {
			if ( empty( $cfg[ $flag ] ) || ! post_type_exists( $pt ) ) {
				continue;
			}
			$pages = self::post_type_pages( $pt );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = array(
					home_url( '/' . $pt . ( $i > 1 ? $i : '' ) . '-sitemap.xml' ),
					self::newest_lastmod( array( 'post_type' => $pt, 'offset' => ( $i - 1 ) * $limit ) ),
				);
			}
		}
		if ( ! empty( $cfg['include_categories'] ) ) {
			foreach ( array( 'category' => 'post', 'product_cat' => 'product' ) as $tax => $pt ) {
				if ( ! taxonomy_exists( $tax ) ) {
					continue;
				}
				$pages = self::taxonomy_pages( $tax );
				$last  = self::newest_lastmod(
					array(
						'post_type' => $pt,
						'tax_query' => array( array( 'taxonomy' => $tax, 'operator' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					)
				);
				for ( $i = 1; $i <= $pages; $i++ ) {
					$items[] = array( home_url( '/' . $tax . ( $i > 1 ? $i : '' ) . '-sitemap.xml' ), $last );
				}
			}
		}
		if ( god_seo()->modules->is_active( 'news-sitemap' ) ) {
			$items[] = array( home_url( '/news-sitemap.xml' ), self::newest_lastmod( array( 'post_type' => 'post' ) ) );
		}
		if ( god_seo()->modules->is_active( 'video-sitemap' ) ) {
			$items[] = array( home_url( '/video-sitemap.xml' ), '' );
		}
		if ( god_seo()->modules->is_active( 'local-seo' ) ) {
			$local = get_option( 'god_seo_local', array() );
			if ( is_array( $local ) && ( ! empty( $local['street_address'] ) || ! empty( $local['extra_locations'] ) ) ) {
				$items[] = array( home_url( '/locations.kml' ), '' );
			}
		}

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $items as $item ) {
			$xml .= "\t<sitemap>\n";
			$xml .= "\t\t<loc>" . esc_url( $item[0] ) . "</loc>\n";
			if ( '' !== $item[1] ) {
				$xml .= "\t\t<lastmod>" . esc_html( $item[1] ) . "</lastmod>\n";
			}
			$xml .= "\t</sitemap>\n";
		}

		$xml .= '</sitemapindex>';
		return $xml;
	}

	/**
	 * Render post-sitemap.xml, page-sitemap.xml, or product-sitemap.xml with images.
	 *
	 * @param string $post_type Post type slug.
	 * @param int    $page      Sitemap page (1-based).
	 * @return string
	 */
	private function render_post_type_sitemap( $post_type, $page = 1 ) {
		if ( ! in_array( $post_type, array( 'post', 'page', 'product' ), true ) || ! post_type_exists( $post_type ) ) {
			return '';
		}

		$cfg            = get_option( 'god_seo_sitemap', array() );
		$limit          = self::items_per_page();
		$include_images = ! empty( $cfg['include_images'] );
		$xsl            = home_url( '/god-seo-sitemap.xsl' );

		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => $limit,
				'paged'          => max( 1, (int) $page ),
				// ID tiebreak: bulk imports share one modified time, and MySQL orders ties
				// arbitrarily across pages (URLs duplicated or missing between sitemap pages).
				'orderby'        => array(
					'modified' => 'DESC',
					'ID'       => 'DESC',
				),
				'no_found_rows'  => true,
			)
		);

		if ( ! empty( $posts ) ) {
			$post_ids = wp_list_pluck( $posts, 'ID' );
			update_meta_cache( 'post', $post_ids );
			if ( $include_images ) {
				$thumb_ids = array();
				foreach ( $post_ids as $pid ) {
					$tid = (int) get_post_meta( $pid, '_thumbnail_id', true );
					if ( $tid > 0 ) {
						$thumb_ids[] = $tid;
					}
				}
				if ( ! empty( $thumb_ids ) ) {
					_prime_post_caches( array_unique( $thumb_ids ), false, true );
				}
			}
		}

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		foreach ( $posts as $p ) {
			if ( ! God_Seo_Ownership::post_in_sitemap( $p ) ) {
				continue;
			}

			$xml .= "\t<url>\n";
			$xml .= "\t\t<loc>" . esc_url( get_permalink( $p ) ) . "</loc>\n";
			$lastmod = self::lastmod_from_gmt( $p->post_modified_gmt );
			if ( '' !== $lastmod ) {
				$xml .= "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
			}

			if ( $include_images ) {
				$thumb = get_the_post_thumbnail_url( $p, 'full' );
				if ( ! empty( $thumb ) ) {
					$xml .= "\t\t<image:image>\n";
					$xml .= "\t\t\t<image:loc>" . esc_url( $thumb ) . "</image:loc>\n";
					$xml .= "\t\t\t<image:title>" . esc_xml( $p->post_title ) . "</image:title>\n";
					$xml .= "\t\t</image:image>\n";
				}
			}

			$xml .= "\t</url>\n";
		}

		$xml .= '</urlset>';
		return $xml;
	}

	/**
	 * URLs per post-type sitemap file (larger sites get extra numbered files).
	 *
	 * @return int
	 */
	public static function items_per_page() {
		$cfg = get_option( 'god_seo_sitemap', array() );
		return ! empty( $cfg['items_per_page'] ) ? max( 10, min( 1000, (int) $cfg['items_per_page'] ) ) : 200;
	}

	/**
	 * Render category-sitemap.xml.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return string
	 */
	private function render_taxonomy_sitemap( $taxonomy = 'category', $page = 1 ) {
		$xsl   = home_url( '/god-seo-sitemap.xsl' );
		$limit = self::items_per_page();
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
				'number'     => $limit,
				'offset'     => ( max( 1, (int) $page ) - 1 ) * $limit,
			)
		);

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		if ( ! is_wp_error( $terms ) && is_array( $terms ) && ! empty( $terms ) ) {
			global $wpdb;
			$term_ids    = array_values( array_filter( array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) ) );
			$term_mod    = array();
			if ( ! empty( $term_ids ) ) {
				update_meta_cache( 'term', $term_ids );
				$in_ids   = implode( ',', $term_ids );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$mod_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT tt.term_id, MAX(p.post_modified_gmt) AS lastmod
						 FROM {$wpdb->term_taxonomy} tt
						 INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
						 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
						 WHERE tt.taxonomy = %s AND tt.term_id IN ({$in_ids})
						   AND p.post_status = 'publish' AND p.post_password = ''
						 GROUP BY tt.term_id",
						$taxonomy
					),
					ARRAY_A
				);
				foreach ( (array) $mod_rows as $mr ) {
					$term_mod[ (int) $mr['term_id'] ] = self::lastmod_from_gmt( (string) $mr['lastmod'] );
				}
			}

			foreach ( $terms as $term ) {
				// Same policy as the <head>: indexable AND canonical to itself.
				if ( ! God_Seo_Ownership::term_in_sitemap( $term ) ) {
					continue;
				}
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$xml    .= "\t<url>\n";
					$xml    .= "\t\t<loc>" . esc_url( $link ) . "</loc>\n";
					$lastmod = isset( $term_mod[ (int) $term->term_id ] ) ? $term_mod[ (int) $term->term_id ] : '';
					if ( '' !== $lastmod ) {
						$xml .= "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
					}
					$xml .= "\t</url>\n";
				}
			}
		}

		$xml .= '</urlset>';
		return $xml;
	}

	/**
	 * Render Google News Sitemap (news-sitemap.xml).
	 *
	 * @return string
	 */
	private function render_news_sitemap() {
		$cfg      = get_option( 'god_seo_sitemap', array() );
		$pub_name = ! empty( $cfg['news_publication'] ) ? $cfg['news_publication'] : get_bloginfo( 'name' );
		$lang     = ! empty( $cfg['news_language'] ) ? $cfg['news_language'] : 'fa';

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'date_query'     => array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => '2 days ago',
						'inclusive' => true,
					),
				),
			)
		);

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

		foreach ( $posts as $p ) {
			if ( ! God_Seo_Ownership::post_in_sitemap( $p ) ) {
				continue;
			}
			$xml .= "\t<url>\n";
			$xml .= "\t\t<loc>" . esc_url( get_permalink( $p ) ) . "</loc>\n";
			$xml .= "\t\t<news:news>\n";
			$xml .= "\t\t\t<news:publication>\n";
			$xml .= "\t\t\t\t<news:name>" . esc_xml( $pub_name ) . "</news:name>\n";
			$xml .= "\t\t\t\t<news:language>" . esc_xml( $lang ) . "</news:language>\n";
			$xml .= "\t\t\t</news:publication>\n";
			$xml .= "\t\t\t<news:publication_date>" . esc_html( get_the_date( 'c', $p ) ) . "</news:publication_date>\n";
			$xml .= "\t\t\t<news:title>" . esc_xml( $p->post_title ) . "</news:title>\n";
			$xml .= "\t\t</news:news>\n";
			$xml .= "\t</url>\n";
		}

		$xml .= '</urlset>';
		return $xml;
	}

	/**
	 * Render Video Sitemap (video-sitemap.xml) supporting Aparat (آپارات), YouTube, and direct MP4s.
	 *
	 * @return string
	 */
	private function render_video_sitemap() {
		global $wpdb;
		$video_ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_type IN ('post', 'page', 'product')
			   AND post_status = 'publish'
			   AND post_password = ''
			   AND (post_content LIKE '%aparat.com%' OR post_content LIKE '%youtube.com%' OR post_content LIKE '%youtu.be%' OR post_content LIKE '%.mp4%')
			 ORDER BY post_modified_gmt DESC
			 LIMIT 200"
		);
		$posts = ! empty( $video_ids ) ? get_posts(
			array(
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'post__in'       => array_map( 'intval', $video_ids ),
				'posts_per_page' => count( $video_ids ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		) : array();

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";

		foreach ( $posts as $p ) {
			$content = (string) $p->post_content;
			$video_url = '';

			// Detect Aparat, YouTube, or direct MP4 video embeds.
			if ( preg_match( '#https?://(?:www\.)?aparat\.com/(?:v/|video/video/embed/videohash/)([a-zA-Z0-9]+)#i', $content, $m ) ) {
				$video_url = 'https://www.aparat.com/video/video/embed/videohash/' . $m[1] . '/vt/frame';
			} elseif ( preg_match( '#https?://(?:www\.)?(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([a-zA-Z0-9_-]+)#i', $content, $m ) ) {
				$video_url = 'https://www.youtube.com/embed/' . $m[1];
			} elseif ( preg_match( '#(https?://[^\s"\'<>]+\.mp4)#i', $content, $m ) ) {
				$video_url = $m[1];
			}

			if ( empty( $video_url ) || ! God_Seo_Ownership::post_in_sitemap( $p ) ) {
				continue;
			}

			// The spec requires a thumbnail; omit the entry rather than point at a missing file.
			$thumb = get_the_post_thumbnail_url( $p, 'full' );
			if ( empty( $thumb ) ) {
				continue;
			}
			$desc = wp_trim_words( wp_strip_all_tags( $content ), 30, '...' );

			$xml .= "\t<url>\n";
			$xml .= "\t\t<loc>" . esc_url( get_permalink( $p ) ) . "</loc>\n";
			$xml .= "\t\t<video:video>\n";
			$xml .= "\t\t\t<video:thumbnail_loc>" . esc_url( $thumb ) . "</video:thumbnail_loc>\n";
			$xml .= "\t\t\t<video:title>" . esc_xml( $p->post_title ) . "</video:title>\n";
			$xml .= "\t\t\t<video:description>" . esc_xml( $desc ? $desc : $p->post_title ) . "</video:description>\n";
			$xml .= "\t\t\t<video:player_loc>" . esc_url( $video_url ) . "</video:player_loc>\n";
			$xml .= "\t\t</video:video>\n";
			$xml .= "\t</url>\n";
		}

		$xml .= '</urlset>';
		return $xml;
	}

	/**
	 * Render Persian RTL XSL stylesheet for browser viewing.
	 *
	 * @return string
	 */
	private function render_xsl_stylesheet() {
		return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="2.0"
	xmlns:html="http://www.w3.org/TR/REC-html40"
	xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
	xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
<xsl:output method="html" version="1.0" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html xmlns="http://www.w3.org/1999/xhtml" dir="rtl" lang="fa-IR">
<head>
	<title>نقشه سایت هوشمند XML — GOD SEO</title>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<style type="text/css">
		body { font-family: Tahoma, Vazirmatn, sans-serif; background: #0f172a; color: #f8fafc; margin: 0; padding: 32px; }
		.container { max-width: 1060px; margin: 0 auto; background: #1e293b; border-radius: 16px; padding: 28px; border: 1px solid #334155; }
		h1 { margin-top: 0; color: #818cf8; font-size: 22px; }
		p { color: #94a3b8; font-size: 13px; line-height: 1.7; }
		table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 13px; }
		th { background: #334155; color: #e2e8f0; text-align: right; padding: 12px; }
		td { padding: 10px 12px; border-bottom: 1px solid #334155; direction: ltr; text-align: left; }
		a { color: #38bdf8; text-decoration: none; }
		a:hover { text-decoration: underline; }
	</style>
</head>
<body>
	<div class="container">
		<h1>نقشه سایت هوشمند XML (تولید شده توسط افزونه GOD SEO — <a href="https://hami9.ir" target="_blank">hami9.ir</a>)</h1>
		<p>این نقشه سایت برای خزنده‌های گوگل، بینگ و موتورهای جستجوی هوش مصنوعی (ChatGPT Search، Perplexity و Gemini) بهینه‌سازی شده است.</p>
		<xsl:if test="count(sitemap:sitemapindex/sitemap:sitemap) &gt; 0">
			<table>
				<thead><tr><th>آدرس نقشه سایت (Sitemap URL)</th><th>آخرین بروزرسانی</th></tr></thead>
				<tbody>
					<xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap">
						<tr>
							<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
							<td><xsl:value-of select="sitemap:lastmod"/></td>
						</tr>
					</xsl:for-each>
				</tbody>
			</table>
		</xsl:if>
		<xsl:if test="count(sitemap:urlset/sitemap:url) &gt; 0">
			<table>
				<thead><tr><th>آدرس صفحه (Page URL)</th><th>آخرین بروزرسانی</th></tr></thead>
				<tbody>
					<xsl:for-each select="sitemap:urlset/sitemap:url">
						<tr>
							<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
							<td><xsl:value-of select="sitemap:lastmod"/></td>
						</tr>
					</xsl:for-each>
				</tbody>
			</table>
		</xsl:if>
	</div>
</body>
</html>
</xsl:template>
</xsl:stylesheet>';
	}
}
