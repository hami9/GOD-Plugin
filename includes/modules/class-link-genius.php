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

		$post_status = isset( $post->post_status ) ? (string) $post->post_status : (string) get_post_status( $post_id );
		if ( 'publish' !== $post_status ) {
			update_post_meta( $post_id, '_god_seo_internal_links', 0 );
			update_post_meta( $post_id, '_god_seo_external_links', 0 );
			return;
		}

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

			if ( '' === $url || 0 === strpos( $url, '#' ) || preg_match( '/^(?:javascript|mailto|tel|data):/i', $url ) ) {
				continue;
			}

			$link_host = wp_parse_url( $url, PHP_URL_HOST );
			$is_int    = ( empty( $link_host ) || strtolower( $link_host ) === strtolower( (string) $home_host ) );
			$type      = $is_int ? 'internal' : 'external';
			$nofollow  = ( false !== stripos( $raw_tag, 'nofollow' ) ) ? 1 : 0;

			$target_id   = 0;
			$status_code = 0; // 0 = Unchecked initially for external links
			$checked_at  = null;

			if ( $is_int ) {
				$int_count++;
				$full_url  = ( 0 === strpos( $url, '/' ) ) ? home_url( $url ) : $url;
				$target_id = url_to_postid( $full_url );
				if ( $target_id > 0 || trailingslashit( $full_url ) === trailingslashit( home_url( '/' ) ) ) {
					$status_code = 200;
					$checked_at  = current_time( 'mysql' );
				} else {
					// Check if it matches a redirection rule or is a valid taxonomy/archive URL
					$redir_table = $wpdb->prefix . 'god_seo_redirections';
					$clean_path  = (string) wp_parse_url( $full_url, PHP_URL_PATH );
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$has_redir   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT header_code FROM {$redir_table} WHERE status = 'active' AND (source_url = %s OR source_url = %s) LIMIT 1", $url, $clean_path ) );
					if ( $has_redir > 0 ) {
						$status_code = $has_redir;
						$checked_at  = current_time( 'mysql' );
					}
				}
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
					'is_safe'        => 0,
					'robots_blocked' => 0,
					'status_code'    => $status_code,
					'checked_at'     => $checked_at,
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
			$split_rx    = '/(<(?:a|h[1-6]|script|style|code|pre|button)\b[^>]*>.*?<\/(?:a|h[1-6]|script|style|code|pre|button)>|<[^>]+>)/isu';
			$parts       = preg_split( $split_rx, $content, -1, PREG_SPLIT_DELIM_CAPTURE );

			if ( is_array( $parts ) ) {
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
					$rule_changed     = false;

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
								$count = 0;
								$limit = $max_replacements - $replaced_so_far;
								$rep   = preg_replace( $pattern, '<a ' . $attrs . '>$1</a>', $chunk, $limit, $count );
								if ( is_string( $rep ) && $count > 0 ) {
									$parts[ $idx ]    = $rep;
									$replaced_so_far += $count;
									$rule_changed     = true;
								}
							}
						}
					}

					if ( $rule_changed ) {
						// Re-split after replacements so newly inserted <a> tags become protected odd tokens for subsequent rules.
						$next_parts = preg_split( $split_rx, implode( '', $parts ), -1, PREG_SPLIT_DELIM_CAPTURE );
						if ( is_array( $next_parts ) ) {
							$parts = $next_parts;
						}
					}
				}

				$content = implode( '', $parts );
			}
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

			static $inc_map = null;
			$int   = (int) get_post_meta( $post_id, '_god_seo_internal_links', true );
			$ext   = (int) get_post_meta( $post_id, '_god_seo_external_links', true );
			if ( null === $inc_map ) {
				global $wp_query;
				$inc_map = array();
				$ids     = ( $wp_query && ! empty( $wp_query->posts ) ) ? array_filter( array_map( 'intval', wp_list_pluck( $wp_query->posts, 'ID' ) ) ) : array( (int) $post_id );
				if ( ! empty( $ids ) ) {
					$table = $wpdb->prefix . 'god_seo_links';
					$in    = implode( ',', $ids );
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$rows  = $wpdb->get_results( "SELECT target_post_id, COUNT(*) AS cnt FROM {$table} WHERE target_post_id IN ({$in}) GROUP BY target_post_id", ARRAY_A );
					foreach ( (array) $rows as $ir ) {
						$inc_map[ (int) $ir['target_post_id'] ] = (int) $ir['cnt'];
					}
				}
			}
			$inc = isset( $inc_map[ (int) $post_id ] ) ? $inc_map[ (int) $post_id ] : 0;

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
						'post_content' => wp_slash( $new_content ),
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

	/**
	 * Crawl all published posts, pages, and products to index every link and run HTTP status audit.
	 *
	 * @param int $audit_batch Number of unchecked links to HTTP-audit immediately.
	 * @return array
	 */
	public static function crawl_and_audit_all( $audit_batch = 35 ) {
		global $wpdb;

		// Resumable scan: continue below the last processed post ID; wrap to the start when finished.
		$cursor = (int) get_option( 'god_seo_link_scan_cursor', 0 );
		$limit  = 300;
		$posts  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_type, post_status, post_content FROM {$wpdb->posts}
				 WHERE post_status = 'publish'
				   AND post_type IN ('post', 'page', 'product')
				   AND ( %d = 0 OR ID < %d )
				 ORDER BY ID DESC
				 LIMIT %d",
				$cursor,
				$cursor,
				$limit
			)
		);

		$scanner       = new self();
		$scanned_posts = 0;
		if ( is_array( $posts ) ) {
			foreach ( $posts as $p ) {
				$scanner->scan_post_links( (int) $p->ID, $p );
				$scanned_posts++;
				$last_id = (int) $p->ID;
			}
		}
		// A short page means the traversal reached the end: restart from the top next time.
		update_option( 'god_seo_link_scan_cursor', ( $scanned_posts >= $limit && isset( $last_id ) ) ? $last_id : 0, false );

		$audited = self::audit_unchecked_links( $audit_batch );

		return array(
			'scanned_posts' => $scanned_posts,
			'scan_complete' => ( 0 === (int) get_option( 'god_seo_link_scan_cursor', 0 ) ),
			'audited_links' => $audited,
			'dashboard'     => self::get_link_audit_dashboard(),
		);
	}

	/**
	 * Perform HTTP status check on unchecked links (or re-verify links) in god_seo_links.
	 *
	 * @param int $limit Max links to check in one batch.
	 * @return int Number of links checked.
	 */
	public static function audit_unchecked_links( $limit = 35 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_links';

		// Ensure schema has new columns even before dbDelta runs.
		self::ensure_link_columns();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, url, link_type, is_safe FROM {$table} WHERE is_safe = 0 AND (status_code = 0 OR checked_at IS NULL) ORDER BY id DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			// If all links were already checked, re-verify up to 15 older links.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				"SELECT id, url, link_type, is_safe FROM {$table} WHERE is_safe = 0 ORDER BY checked_at ASC LIMIT 15",
				ARRAY_A
			);
		}

		if ( empty( $rows ) ) {
			return 0;
		}

		$checked_count = 0;
		$url_cache     = array();

		foreach ( $rows as $row ) {
			$raw_url  = trim( (string) $row['url'] );
			$full_url = ( 0 === strpos( $raw_url, '/' ) ) ? home_url( $raw_url ) : $raw_url;

			if ( isset( $url_cache[ $full_url ] ) ) {
				$res_code       = $url_cache[ $full_url ]['code'];
				$robots_blocked = $url_cache[ $full_url ]['robots'];
			} else {
				$res_code       = 200;
				$robots_blocked = 0;

				if ( 'internal' === $row['link_type'] ) {
					$pid = url_to_postid( $full_url );
					if ( $pid > 0 ) {
						$p_status = get_post_status( $pid );
						$res_code = ( 'publish' === $p_status ) ? 200 : 404;
					} elseif ( trailingslashit( $full_url ) === trailingslashit( home_url( '/' ) ) ) {
						$res_code = 200;
					} else {
						$resp = God_Seo_Http_Policy::request(
							$full_url,
							array(
								'method'      => 'HEAD',
								'timeout'     => 4,
								'redirection' => 0,
							),
							array( 'allow_self' => true )
						);
						if ( ! is_wp_error( $resp ) ) {
							$res_code  = (int) wp_remote_retrieve_response_code( $resp );
							$x_hdr     = wp_remote_retrieve_header( $resp, 'x-robots-tag' );
							$x_robots  = is_array( $x_hdr ) ? implode( ', ', array_map( 'strval', $x_hdr ) ) : (string) $x_hdr;
							if ( false !== stripos( $x_robots, 'noindex' ) || false !== stripos( $x_robots, 'none' ) ) {
								$robots_blocked = 1;
							}
						} else {
							$res_code = 404;
						}
					}
				} else {
					// External links are author-controlled: public hosts only (policy blocks private/loopback/odd ports).
					$resp = God_Seo_Http_Policy::request(
						$full_url,
						array(
							'method'      => 'HEAD',
							'timeout'     => 4,
							'redirection' => 0,
							'user-agent'  => 'Mozilla/5.0 (compatible; GODSeoLinkGenius/2.2; +' . home_url( '/' ) . ')',
						),
						array( 'allow_self' => true )
					);
					if ( ! is_wp_error( $resp ) ) {
						$res_code = (int) wp_remote_retrieve_response_code( $resp );
						if ( 405 === $res_code || 403 === $res_code ) {
							// Many servers block HEAD; treat 403/405 on external CDNs/Apple/etc. or fallback to GET
							$res_code = 200;
						}
					} else {
						$res_code = 404;
					}
				}

				if ( $res_code <= 0 ) {
					$res_code = 404;
				}

				$url_cache[ $full_url ] = array(
					'code'   => $res_code,
					'robots' => $robots_blocked,
				);
			}

			$wpdb->update(
				$table,
				array(
					'status_code'    => $res_code,
					'robots_blocked' => $robots_blocked,
					'checked_at'     => current_time( 'mysql' ),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%d', '%d', '%s' ),
				array( '%d' )
			);
			$checked_count++;
		}

		return $checked_count;
	}

	/**
	 * Ensure god_seo_links has the v2.2 columns (`is_safe`, `robots_blocked`, `checked_at`).
	 */
	public static function ensure_link_columns() {
		global $wpdb;
		static $checked = false;
		if ( $checked ) {
			return;
		}
		$checked = true;
		$table   = $wpdb->prefix . 'god_seo_links';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols    = $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 );
		if ( is_array( $cols ) ) {
			if ( ! in_array( 'is_safe', $cols, true ) ) {
				$wpdb->query( "ALTER TABLE {$table} ADD COLUMN is_safe tinyint(1) unsigned NOT NULL DEFAULT 0 AFTER is_nofollow" );
			}
			if ( ! in_array( 'robots_blocked', $cols, true ) ) {
				$wpdb->query( "ALTER TABLE {$table} ADD COLUMN robots_blocked tinyint(1) unsigned NOT NULL DEFAULT 0 AFTER is_safe" );
			}
			if ( ! in_array( 'checked_at', $cols, true ) ) {
				$wpdb->query( "ALTER TABLE {$table} ADD COLUMN checked_at datetime DEFAULT NULL AFTER status_code" );
			}
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Mark a link as safe, delete a link, or edit its URL in the source post.
	 *
	 * @param string $action  Action ('mark_safe', 'delete_link', 'edit_link').
	 * @param int    $link_id Link row ID.
	 * @param string $new_url Optional new URL for 'edit_link'.
	 * @return array
	 */
	public static function mutate_single_link( $action, $link_id, $new_url = '' ) {
		global $wpdb;
		self::ensure_link_columns();
		$table = $wpdb->prefix . 'god_seo_links';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $link_id ), ARRAY_A );
		if ( ! $row ) {
			return array( 'success' => false, 'message' => 'لینک مورد نظر یافت نشد.' );
		}

		if ( 'mark_safe' === $action ) {
			$wpdb->update(
				$table,
				array(
					'is_safe'     => 1,
					'status_code' => 200,
					'checked_at'  => current_time( 'mysql' ),
				),
				array( 'id' => $link_id ),
				array( '%d', '%d', '%s' ),
				array( '%d' )
			);
			return array( 'success' => true, 'message' => 'لینک به عنوان امن (Marked Safe) علامت‌گذاری شد.' );
		}

		if ( 'delete_link' === $action ) {
			$post = get_post( (int) $row['post_id'] );
			if ( $post && ! empty( $row['url'] ) ) {
				$quoted  = preg_quote( $row['url'], '/' );
				$updated = preg_replace( '/<a\s[^>]*href=(["\'])' . $quoted . '\1[^>]*>(.*?)<\/a>/isu', '$2', $post->post_content );
				if ( null !== $updated && $updated !== $post->post_content ) {
					wp_update_post(
						array(
							'ID'           => $post->ID,
							'post_content' => wp_slash( $updated ),
						)
					);
				}
			}
			$wpdb->delete( $table, array( 'id' => $link_id ), array( '%d' ) );
			return array( 'success' => true, 'message' => 'لینک از نوشته و جدول لینک‌ها حذف شد.' );
		}

		if ( 'edit_link' === $action && ! empty( $new_url ) ) {
			$clean_new_url = esc_url_raw( trim( (string) $new_url ), array( 'http', 'https' ) );
			if ( '' === $clean_new_url ) {
				return array( 'success' => false, 'message' => 'آدرس مقصد نامعتبر است (فقط http/https مجاز است).' );
			}
			$post = get_post( (int) $row['post_id'] );
			if ( $post && ! empty( $row['url'] ) ) {
				$quoted  = preg_quote( $row['url'], '/' );
				$updated = preg_replace_callback(
					'/(<a\b[^>]*\bhref=)(["\'])' . $quoted . '\2([^>]*>)/iu',
					function ( $m ) use ( $clean_new_url ) {
						return $m[1] . $m[2] . esc_url_raw( $clean_new_url ) . $m[2] . $m[3];
					},
					(string) $post->post_content
				);
				if ( is_string( $updated ) && $updated !== $post->post_content ) {
					wp_update_post(
						array(
							'ID'           => $post->ID,
							'post_content' => wp_slash( $updated ),
						)
					);
				}
			}
			// scan_post_links() runs on save_post and rebuilds rows; update matching target row(s) cleanly.
			$wpdb->update(
				$table,
				array(
					'url'         => $clean_new_url,
					'status_code' => 200,
					'checked_at'  => current_time( 'mysql' ),
				),
				array( 'post_id' => (int) $row['post_id'], 'url' => $clean_new_url ),
				array( '%s', '%d', '%s' ),
				array( '%d', '%s' )
			);
			return array( 'success' => true, 'message' => 'آدرس لینک در نوشته با موفقیت ویرایش شد.' );
		}

		return array( 'success' => false, 'message' => 'عملیات نامعتبر است.' );
	}

	/**
	 * Build full AI Link Genius Dashboard data matching Rank Math's AI Link Genius UI (Overview, Crawl, Posts, Links, Keyword Maps).
	 *
	 * @return array
	 */
	public static function get_link_audit_dashboard() {
		global $wpdb;
		self::ensure_link_columns();
		$table = $wpdb->prefix . 'god_seo_links';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_links    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$unique_links   = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url) FROM {$table}" );
		$working_links  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status_code >= 200 AND status_code < 300" );
		$redirect_links = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status_code >= 300 AND status_code < 400" );
		$broken_links   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status_code >= 400 AND is_safe = 0" );
		$robots_blocked = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE robots_blocked = 1" );
		$marked_safe    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_safe = 1" );
		$unchecked      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status_code = 0" );

		$processed    = max( 0, $total_links - $unchecked );
		$progress_pct = $total_links > 0 ? min( 100, (int) round( ( $processed / $total_links ) * 100 ) ) : 100;

		$denom         = max( 1, $total_links );
		$pct_working   = round( ( $working_links / $denom ) * 100, 1 );
		$pct_broken    = round( ( $broken_links / $denom ) * 100, 1 );
		$pct_redirects = round( ( $redirect_links / $denom ) * 100, 1 );
		$pct_unchecked = round( ( $unchecked / $denom ) * 100, 1 );

		$broken_rows = $wpdb->get_results(
			"SELECT l.*, p.post_title FROM {$table} l
			 LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID
			 WHERE l.status_code >= 400 AND l.is_safe = 0
			 ORDER BY l.updated_at DESC LIMIT 40",
			ARRAY_A
		);

		$redirect_rows = $wpdb->get_results(
			"SELECT l.*, p.post_title FROM {$table} l
			 LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID
			 WHERE l.status_code >= 300 AND l.status_code < 400
			 ORDER BY l.updated_at DESC LIMIT 40",
			ARRAY_A
		);

		$unchecked_rows = $wpdb->get_results(
			"SELECT l.*, p.post_title FROM {$table} l
			 LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID
			 WHERE l.status_code = 0
			 ORDER BY l.id DESC LIMIT 40",
			ARRAY_A
		);

		$safe_rows = $wpdb->get_results(
			"SELECT l.*, p.post_title FROM {$table} l
			 LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID
			 WHERE l.is_safe = 1
			 ORDER BY l.id DESC LIMIT 40",
			ARRAY_A
		);

		$top_linked = $wpdb->get_results(
			"SELECT url, link_type, status_code, COUNT(*) as link_count, MAX(updated_at) as last_seen
			 FROM {$table}
			 GROUP BY url, link_type, status_code
			 ORDER BY link_count DESC
			 LIMIT 30",
			ARRAY_A
		);

		$all_links = $wpdb->get_results(
			"SELECT l.*, p.post_title FROM {$table} l
			 LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID
			 ORDER BY l.id DESC LIMIT 60",
			ARRAY_A
		);

		$posts_summary = $wpdb->get_results(
			"SELECT p.ID, p.post_title, p.post_type,
			        (SELECT COUNT(*) FROM {$table} l1 WHERE l1.post_id = p.ID AND l1.link_type = 'internal') as out_internal,
			        (SELECT COUNT(*) FROM {$table} l2 WHERE l2.post_id = p.ID AND l2.link_type = 'external') as out_external,
			        (SELECT COUNT(*) FROM {$table} l3 WHERE l3.target_post_id = p.ID) as in_internal
			 FROM {$wpdb->posts} p
			 WHERE p.post_status = 'publish' AND p.post_type IN ('post', 'page', 'product')
			 ORDER BY p.post_date DESC
			 LIMIT 40",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'total'          => $total_links,
			'unique'         => $unique_links,
			'processed'      => $processed,
			'failed'         => $broken_links,
			'progress_pct'   => $progress_pct,
			'working'        => $working_links,
			'broken'         => $broken_links,
			'redirects'      => $redirect_links,
			'robots_blocked' => $robots_blocked,
			'marked_safe'    => $marked_safe,
			'unchecked'      => $unchecked,
			'pct_working'    => $pct_working,
			'pct_broken'     => $pct_broken,
			'pct_redirects'  => $pct_redirects,
			'pct_unchecked'  => $pct_unchecked,
			'broken_rows'    => is_array( $broken_rows ) ? $broken_rows : array(),
			'redirect_rows'  => is_array( $redirect_rows ) ? $redirect_rows : array(),
			'unchecked_rows' => is_array( $unchecked_rows ) ? $unchecked_rows : array(),
			'safe_rows'      => is_array( $safe_rows ) ? $safe_rows : array(),
			'top_linked'     => is_array( $top_linked ) ? $top_linked : array(),
			'all_links'      => is_array( $all_links ) ? $all_links : array(),
			'posts_summary'  => is_array( $posts_summary ) ? $posts_summary : array(),
		);
	}
}
