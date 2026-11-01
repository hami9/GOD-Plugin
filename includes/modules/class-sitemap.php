<?php
/**
 * Module: XML Sitemap, Google News Sitemap & Video Sitemap (YouTube + Aparat).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Sitemap {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ), 1 );
		// Disable default WordPress core simple sitemap so GOD SEO Sitemap takes over cleanly.
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
	}

	/**
	 * Register rewrite rules for XML sitemaps and XSL stylesheet.
	 */
	public function register_rewrite_rules() {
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

		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->is_404 = false;
		}
		status_header( 200 );
		header( 'X-Robots-Tag: noindex, follow', true );

		if ( 'xsl' === $type ) {
			header( 'Content-Type: text/xsl; charset=utf-8' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_xsl_stylesheet();
			exit;
		}

		header( 'Content-Type: application/xml; charset=utf-8' );

		if ( 'index' === $type ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_sitemap_index();
		} elseif ( 'news' === $type ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_news_sitemap();
		} elseif ( 'video' === $type ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_video_sitemap();
		} elseif ( in_array( $type, array( 'category', 'post_tag', 'product_cat' ), true ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_taxonomy_sitemap( $type );
		} else {
			// post, page, product — paginated as post-sitemap.xml, post2-sitemap.xml, ...
			$page = 1;
			if ( preg_match( '/^(post|page|product)(\d+)$/', $type, $pm ) ) {
				$type = $pm[1];
				$page = max( 1, (int) $pm[2] );
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_post_type_sitemap( $type, $page );
		}
		exit;
	}

	/**
	 * Check if a post is set to noindex in GOD SEO meta.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_post_noindexed( $post_id ) {
		$rules = get_post_meta( $post_id, '_god_seo_robots_rules', true );
		if ( is_array( $rules ) && in_array( 'noindex', $rules, true ) ) {
			return true;
		}
		$legacy = get_post_meta( $post_id, '_god_seo_robots', true );
		return ( false !== stripos( (string) $legacy, 'noindex' ) );
	}

	/**
	 * Render root sitemap_index.xml.
	 *
	 * @return string
	 */
	private function render_sitemap_index() {
		$cfg   = get_option( 'god_seo_sitemap', array() );
		$xsl   = home_url( '/god-seo-sitemap.xsl' );
		$now   = gmdate( 'c' );
		$items = array();

		$limit = self::items_per_page();
		foreach ( array( 'post' => 'include_posts', 'page' => 'include_pages', 'product' => 'include_products' ) as $pt => $flag ) {
			if ( empty( $cfg[ $flag ] ) || ! post_type_exists( $pt ) ) {
				continue;
			}
			$count = (int) wp_count_posts( $pt )->publish;
			$pages = max( 1, (int) ceil( $count / $limit ) );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = home_url( '/' . $pt . ( $i > 1 ? $i : '' ) . '-sitemap.xml' );
			}
		}
		if ( ! empty( $cfg['include_categories'] ) ) {
			$items[] = home_url( '/category-sitemap.xml' );
			if ( taxonomy_exists( 'product_cat' ) ) {
				$items[] = home_url( '/product_cat-sitemap.xml' );
			}
		}
		if ( god_seo()->modules->is_active( 'news-sitemap' ) ) {
			$items[] = home_url( '/news-sitemap.xml' );
		}
		if ( god_seo()->modules->is_active( 'video-sitemap' ) ) {
			$items[] = home_url( '/video-sitemap.xml' );
		}

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $items as $loc ) {
			$xml .= "\t<sitemap>\n";
			$xml .= "\t\t<loc>" . esc_url( $loc ) . "</loc>\n";
			$xml .= "\t\t<lastmod>" . esc_html( $now ) . "</lastmod>\n";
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
		if ( ! in_array( $post_type, array( 'post', 'page', 'product' ), true ) ) {
			$post_type = 'post';
		}

		$cfg            = get_option( 'god_seo_sitemap', array() );
		$limit          = self::items_per_page();
		$include_images = ! empty( $cfg['include_images'] );
		$xsl            = home_url( '/god-seo-sitemap.xsl' );

		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'paged'          => max( 1, (int) $page ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		foreach ( $posts as $p ) {
			if ( $this->is_post_noindexed( $p->ID ) ) {
				continue;
			}

			$xml .= "\t<url>\n";
			$xml .= "\t\t<loc>" . esc_url( get_permalink( $p ) ) . "</loc>\n";
			$xml .= "\t\t<lastmod>" . esc_html( get_the_modified_date( 'c', $p ) ) . "</lastmod>\n";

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
	private function render_taxonomy_sitemap( $taxonomy = 'category' ) {
		$xsl   = home_url( '/god-seo-sitemap.xsl' );
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => 1000,
			)
		);

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$t_robots = get_term_meta( $term->term_id, '_god_seo_robots', true );
				if ( false !== stripos( (string) $t_robots, 'noindex' ) ) {
					continue;
				}
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$xml .= "\t<url>\n";
					$xml .= "\t\t<loc>" . esc_url( $link ) . "</loc>\n";
					$xml .= "\t\t<lastmod>" . esc_html( gmdate( 'c' ) ) . "</lastmod>\n";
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
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

		foreach ( $posts as $p ) {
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
		$posts = get_posts(
			array(
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 200,
			)
		);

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

			if ( empty( $video_url ) ) {
				continue;
			}

			$thumb = get_the_post_thumbnail_url( $p, 'full' );
			if ( empty( $thumb ) ) {
				$thumb = GOD_SEO_URL . 'assets/default-video-thumb.png';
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
