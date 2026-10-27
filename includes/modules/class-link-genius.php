<?php
/**
 * Module: AI Link Genius & Link Counter (شمارنده پیوند و لینک‌سازی هوشمند PRO).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Link_Genius {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'save_post', array( $this, 'scan_post_links' ), 25, 2 );
		add_filter( 'the_content', array( $this, 'apply_auto_links_and_attributes' ), 20 );

		// Add SEO Score & Link Counter column to post, page, and product list tables.
		add_filter( 'manage_post_posts_columns', array( $this, 'add_link_columns' ) );
		add_action( 'manage_post_posts_custom_column', array( $this, 'render_link_column' ), 10, 2 );
		add_filter( 'manage_page_posts_columns', array( $this, 'add_link_columns' ) );
		add_action( 'manage_page_posts_custom_column', array( $this, 'render_link_column' ), 10, 2 );
		add_filter( 'manage_product_posts_columns', array( $this, 'add_link_columns' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_link_column' ), 10, 2 );
		add_action( 'admin_head-edit.php', array( $this, 'output_list_table_column_css' ) );
	}

	/**
	 * Output fixed width CSS for the GOD SEO column in Posts/Pages/WooCommerce Products tables so it never squishes vertically.
	 */
	public function output_list_table_column_css() {
		echo '<style id="god-seo-list-table-css">
			.wp-list-table th#god_seo_score,
			.wp-list-table td.column-god_seo_score {
				width: 135px !important;
				min-width: 125px !important;
				white-space: normal !important;
				vertical-align: middle !important;
			}
			.god-seo-col-links {
				display: flex;
				align-items: center;
				gap: 8px;
				margin-top: 5px;
				font-size: 11.5px;
				color: #475569;
			}
			.god-seo-col-links span {
				display: inline-flex;
				align-items: center;
				gap: 2px;
			}
			.god-seo-col-links .dashicons {
				font-size: 14px;
				width: 14px;
				height: 14px;
			}
		</style>';
	}

	/**
	 * Parse post content on save and record internal/external links in {$wpdb->prefix}god_seo_links.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function scan_post_links( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_links';

		$wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );

		$content = (string) $post->post_content;
		// Include ACF text fields if ACF module is active.
		if ( class_exists( 'God_Seo_Integrations' ) ) {
			$content .= ' ' . God_Seo_Integrations::get_extra_post_content( $post_id );
		}

		$matches = array();
		preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $content, $matches, PREG_SET_ORDER );

		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$int_count = 0;
		$ext_count = 0;

		foreach ( $matches as $m ) {
			$raw_tag = $m[0];
			$url     = trim( $m[2] );
			$anchor  = wp_strip_all_tags( $m[3] );

			if ( '' === $url || 0 === strpos( $url, '#' ) || 0 === strpos( $url, 'javascript:' ) || 0 === strpos( $url, 'mailto:' ) || 0 === strpos( $url, 'tel:' ) ) {
				continue;
			}

			$link_host = wp_parse_url( $url, PHP_URL_HOST );
			$is_int    = ( empty( $link_host ) || strtolower( $link_host ) === strtolower( (string) $home_host ) );
			$type      = $is_int ? 'internal' : 'external';
			$nofollow  = ( false !== stripos( $raw_tag, 'nofollow' ) ) ? 1 : 0;

			$target_id = 0;
			if ( $is_int ) {
				$int_count++;
				$full_url  = ( 0 === strpos( $url, '/' ) ) ? home_url( $url ) : $url;
				$target_id = url_to_postid( $full_url );
			} else {
				$ext_count++;
			}

			$wpdb->insert(
				$table,
				array(
					'post_id'        => $post_id,
					'target_post_id' => $target_id,
					'url'            => esc_url_raw( $url ),
					'anchor'         => mb_substr( sanitize_text_field( $anchor ), 0, 250, 'UTF-8' ),
					'link_type'      => $type,
					'is_nofollow'    => $nofollow,
					'status_code'    => 200,
					'updated_at'     => current_time( 'mysql' ),
				)
			);
		}

		update_post_meta( $post_id, '_god_seo_internal_links', $int_count );
		update_post_meta( $post_id, '_god_seo_external_links', $ext_count );
	}

	/**
	 * Apply Auto-Link Keyword Variations and external link attributes (new tab / nofollow) on frontend content.
	 *
	 * @param string $content Post HTML content.
	 * @return string
	 */
	public function apply_auto_links_and_attributes( $content ) {
		if ( is_admin() || empty( $content ) || ! is_singular() ) {
			return $content;
		}

		$post_id          = (int) get_the_ID();
		$exclude_autolink = (bool) get_post_meta( $post_id, '_god_seo_exclude_autolink', true );

		global $wpdb;
		$auto_table = $wpdb->prefix . 'god_seo_auto_links';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rules      = $exclude_autolink ? array() : $wpdb->get_results( "SELECT * FROM {$auto_table} WHERE status = 'active' ORDER BY id ASC", ARRAY_A );

		if ( ! empty( $rules ) ) {
			$current_url = get_permalink();
			// Split HTML tags from text nodes so we never corrupt existing <a>, <h1-h6>, <script>, or attributes.
			$parts       = preg_split( '/(<(?:a|h[1-6]|script|style|code|pre|button)\b[^>]*>.*?<\/(?:a|h[1-6]|script|style|code|pre|button)>|<[^>]+>)/isu', $content, -1, PREG_SPLIT_DELIM_CAPTURE );

			foreach ( $rules as $rule ) {
				if ( trailingslashit( $rule['target_url'] ) === trailingslashit( (string) $current_url ) ) {
					continue;
				}

				$terms = array( trim( $rule['keyword'] ) );
				if ( ! empty( $rule['variations'] ) ) {
					$vars  = array_filter( array_map( 'trim', explode( ',', $rule['variations'] ) ) );
					$terms = array_merge( $terms, $vars );
				}

				$max_replacements = max( 1, (int) $rule['max_links'] );
				$replaced_so_far  = 0;

				foreach ( $terms as $term ) {
					if ( '' === $term || $replaced_so_far >= $max_replacements ) {
						continue;
					}

					$pattern = '/(?<![\p{L}\p{N}_])(' . preg_quote( $term, '/' ) . ')(?![\p{L}\p{N}_])/iu';
					$attrs   = 'href="' . esc_url( $rule['target_url'] ) . '" class="god-seo-autolink"';
					if ( ! empty( $rule['new_tab'] ) ) {
						$attrs .= ' target="_blank"';
					}
					if ( ! empty( $rule['nofollow'] ) ) {
						$attrs .= ' rel="nofollow noopener"';
					}

					foreach ( $parts as $idx => $chunk ) {
						if ( $replaced_so_far >= $max_replacements ) {
							break;
						}
						// Odd indices are captured HTML tags/protected blocks; only replace inside plain text nodes (even indices).
						if ( 0 === $idx % 2 && '' !== trim( $chunk ) ) {
							$count          = 0;
							$limit          = $max_replacements - $replaced_so_far;
							$parts[ $idx ]  = preg_replace( $pattern, '<a ' . $attrs . '>$1</a>', $chunk, $limit, $count );
							$replaced_so_far += $count;
						}
					}
				}
			}

			$content = implode( '', $parts );
		}

		// External link new-tab & nofollow automation.
		$open_new_tab = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'open_external_new_tab', 1 );
		$nofollow_ext = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'nofollow_external_links', 0 );

		if ( $open_new_tab || $nofollow_ext ) {
			$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
			$content   = preg_replace_callback(
				'/<a\s([^>]*href=(["\'])(https?:\/\/[^"\']+)\2[^>]*)>/i',
				function( $m ) use ( $home_host, $open_new_tab, $nofollow_ext ) {
					$attrs     = $m[1];
					$url       = $m[3];
					$link_host = wp_parse_url( $url, PHP_URL_HOST );

					if ( empty( $link_host ) || strtolower( $link_host ) === strtolower( (string) $home_host ) ) {
						return $m[0];
					}
					if ( $open_new_tab && false === stripos( $attrs, 'target=' ) ) {
						$attrs .= ' target="_blank"';
					}
					if ( $nofollow_ext && false === stripos( $attrs, 'rel=' ) ) {
						$attrs .= ' rel="nofollow noopener"';
					}
					return '<a ' . $attrs . '>';
				},
				$content
			);
		}

		return $content;
	}

	/**
	 * Add GOD SEO Score & Link Counter columns to WP_List_Table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_link_columns( $columns ) {
		$columns['god_seo_score'] = 'جزئیات سئو';
		return $columns;
	}

	/**
	 * Render custom column content in post list table (Score + Keyword + Link Counts with Dashicons).
	 *
	 * @param string $column  Column ID.
	 * @param int    $post_id Post ID.
	 */
	public function render_link_column( $column, $post_id ) {
		global $wpdb;

		if ( 'god_seo_score' === $column ) {
			$score = (int) get_post_meta( $post_id, '_god_seo_score', true );
			$kw    = get_post_meta( $post_id, '_god_seo_keywords', true );
			$color = $score >= 80 ? '#10b981' : ( $score >= 50 ? '#f59e0b' : '#ef4444' );
			echo '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:' . esc_attr( $color ) . '1a;color:' . esc_attr( $color ) . ';font-weight:700;font-size:11.5px;">' . esc_html( $score . ' / 100' ) . '</span>';
			if ( ! empty( $kw ) ) {
				echo '<div style="font-size:11px;color:#475569;margin-top:3px;line-height:1.3;">' . esc_html( explode( ',', $kw )[0] ) . '</div>';
			}

			$int   = (int) get_post_meta( $post_id, '_god_seo_internal_links', true );
			$ext   = (int) get_post_meta( $post_id, '_god_seo_external_links', true );
			$table = $wpdb->prefix . 'god_seo_links';
			$inc   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE target_post_id = %d", $post_id ) );

			echo '<div class="god-seo-col-links">';
			echo '<span title="پیوندهای داخلی خروجی" style="color:#3b82f6;font-weight:600;"><i class="dashicons dashicons-admin-links"></i>' . esc_html( (string) $int ) . '</span>';
			echo '<span title="پیوندهای خارجی" style="color:#8b5cf6;font-weight:600;"><i class="dashicons dashicons-external"></i>' . esc_html( (string) $ext ) . '</span>';
			echo '<span title="پیوندهای داخلی ورودی" style="color:' . ( 0 === $inc ? '#ef4444' : '#10b981' ) . ';font-weight:600;"><i class="dashicons dashicons-migrate"></i>' . esc_html( (string) $inc ) . '</span>';
			echo '</div>';
		}
	}

	/**
	 * Bulk update/replace a link URL across all published posts/pages/products.
	 *
	 * @param string $old_url Source URL to find.
	 * @param string $new_url Replacement URL.
	 * @return int Number of updated posts.
	 */
	public static function bulk_replace_links( $old_url, $new_url ) {
		global $wpdb;
		$old_url = trim( $old_url );
		$new_url = trim( $new_url );
		if ( empty( $old_url ) || empty( $new_url ) ) {
			return 0;
		}

		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s LIMIT 500",
				'%' . $wpdb->esc_like( $old_url ) . '%'
			)
		);

		$updated = 0;
		foreach ( $posts as $p ) {
			$new_content = str_replace( $old_url, $new_url, $p->post_content );
			if ( $new_content !== $p->post_content ) {
				wp_update_post(
					array(
						'ID'           => $p->ID,
						'post_content' => $new_content,
					)
				);
				$updated++;
			}
		}
		return $updated;
	}

	/**
	 * Get Orphan Pages (published posts/pages/products with zero incoming internal links).
	 *
	 * @return array
	 */
	public static function get_orphan_pages() {
		global $wpdb;
		$links_table = $wpdb->prefix . 'god_seo_links';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT p.ID, p.post_title, p.post_type, p.post_date
			 FROM {$wpdb->posts} p
			 LEFT JOIN {$links_table} l ON p.ID = l.target_post_id
			 WHERE p.post_status = 'publish'
			   AND p.post_type IN ('post', 'page', 'product')
			   AND l.id IS NULL
			 ORDER BY p.post_date DESC
			 LIMIT 50",
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		foreach ( $rows as &$r ) {
			$r['url'] = get_permalink( (int) $r['ID'] );
		}
		return $rows;
	}
}
