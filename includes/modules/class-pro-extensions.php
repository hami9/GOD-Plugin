<?php
/**
 * Module: PRO Extensions (Taxonomy/Category SEO, Quick Edit, Bulk Actions, Bulk AI Meta/Alt Generator, CSV Export/Import, System Status).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Pro_Extensions {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_taxonomy_metaboxes' ) );

		// Quick Edit & Bulk Actions for Posts, Pages, and WooCommerce Products.
		add_action( 'quick_edit_custom_box', array( $this, 'render_quick_edit_fields' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_quick_edit_fields' ), 20 );

		foreach ( array( 'post', 'page', 'product' ) as $pt ) {
			add_filter( "bulk_actions-edit-{$pt}", array( $this, 'register_bulk_seo_actions' ) );
			add_filter( "handle_bulk_actions-edit-{$pt}", array( $this, 'handle_bulk_seo_actions' ), 10, 3 );
		}

		// Custom robots.txt rules appended from Admin Tools.
		add_filter( 'robots_txt', array( $this, 'append_custom_robots_rules' ), 50, 2 );
	}

	/**
	 * Register SEO fields on Category, Tag, and WooCommerce Product Category edit screens.
	 */
	public function register_taxonomy_metaboxes() {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
		foreach ( $taxonomies as $tax ) {
			add_action( "{$tax}_edit_form_fields", array( $this, 'render_term_seo_fields' ), 10, 2 );
			add_action( "edited_{$tax}", array( $this, 'save_term_seo_fields' ), 10, 2 );
		}
	}

	/**
	 * Render SEO Title, Meta Description, Focus Keyword, Robots & Canonical on Term Edit screen.
	 *
	 * @param WP_Term $term     Term object.
	 * @param string  $taxonomy Taxonomy slug.
	 */
	public function render_term_seo_fields( $term, $taxonomy ) {
		wp_nonce_field( 'god_seo_save_term', 'god_seo_term_nonce' );
		$title     = get_term_meta( $term->term_id, '_god_seo_title', true );
		$desc      = get_term_meta( $term->term_id, '_god_seo_description', true );
		$kw        = get_term_meta( $term->term_id, '_god_seo_keywords', true );
		$robots    = get_term_meta( $term->term_id, '_god_seo_robots', true );
		$canonical = get_term_meta( $term->term_id, '_god_seo_canonical', true );
		?>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_term_title">عنوان سئو دسته‌بندی (GOD SEO)</label></th>
			<td>
				<input type="text" name="god_seo_term_title" id="god_seo_term_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $term->name . ' | ' . get_bloginfo( 'name' ) ); ?>" />
				<p class="description">عنوان سئو اختصاصی این دسته‌بندی در نتایج گوگل (پشتیبانی از <code>%jyear%</code> و <code>%sitename%</code>).</p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_term_desc">توضیحات متا سئو دسته‌بندی</label></th>
			<td>
				<textarea name="god_seo_term_desc" id="god_seo_term_desc" rows="3"><?php echo esc_textarea( $desc ); ?></textarea>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_term_kw">کلمه کلیدی اصلی دسته‌بندی</label></th>
			<td>
				<input type="text" name="god_seo_term_kw" id="god_seo_term_kw" value="<?php echo esc_attr( $kw ); ?>" />
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_term_robots">وضعیت نمایه‌سازی (Robots)</label></th>
			<td>
				<select name="god_seo_term_robots" id="god_seo_term_robots">
					<option value="" <?php selected( $robots, '' ); ?>>خودکار (پیشنهادی: سیاست هوشمند GOD SEO)</option>
					<option value="index,follow" <?php selected( $robots, 'index,follow' ); ?>>Index, Follow</option>
					<option value="noindex,follow" <?php selected( $robots, 'noindex,follow' ); ?>>NoIndex, Follow</option>
					<option value="noindex,nofollow" <?php selected( $robots, 'noindex,nofollow' ); ?>>NoIndex, NoFollow</option>
				</select>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_term_canonical">URL متعارف (Canonical)</label></th>
			<td>
				<input type="url" name="god_seo_term_canonical" id="god_seo_term_canonical" value="<?php echo esc_attr( $canonical ); ?>" dir="ltr" />
			</td>
		</tr>
		<?php
	}

	/**
	 * Save Taxonomy Term SEO Meta.
	 *
	 * @param int $term_id Term ID.
	 */
	public function save_term_seo_fields( $term_id ) {
		if ( ! isset( $_POST['god_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['god_seo_term_nonce'] ) ), 'god_seo_save_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		$map = array(
			'god_seo_term_title'     => '_god_seo_title',
			'god_seo_term_desc'      => '_god_seo_description',
			'god_seo_term_kw'        => '_god_seo_keywords',
			'god_seo_term_robots'    => '_god_seo_robots',
			'god_seo_term_canonical' => '_god_seo_canonical',
		);

		foreach ( $map as $input => $meta_key ) {
			if ( isset( $_POST[ $input ] ) ) {
				$raw_val = wp_unslash( $_POST[ $input ] );
				if ( '_god_seo_canonical' === $meta_key ) {
					update_term_meta( $term_id, $meta_key, esc_url_raw( trim( (string) $raw_val ) ) );
				} elseif ( '_god_seo_robots' === $meta_key ) {
					$rb = sanitize_text_field( (string) $raw_val );
					if ( ! in_array( $rb, array( '', 'index,follow', 'noindex,follow', 'noindex,nofollow' ), true ) ) {
						$rb = '';
					}
					update_term_meta( $term_id, $meta_key, $rb );
				} else {
					update_term_meta( $term_id, $meta_key, sanitize_textarea_field( (string) $raw_val ) );
				}
			}
		}
	}

	/**
	 * Render Quick Edit SEO fields inside WP_List_Table.
	 *
	 * @param string $column_name Column slug.
	 * @param string $post_type   Post type.
	 */
	public function render_quick_edit_fields( $column_name, $post_type ) {
		if ( 'god_seo_score' !== $column_name ) {
			return;
		}
		wp_nonce_field( 'god_seo_quick_edit_action', 'god_seo_qe_nonce' );
		?>
		<fieldset class="inline-edit-col-right" dir="rtl">
			<div class="inline-edit-col" style="background:#f8fafc;padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-top:8px;">
				<span class="title" style="font-weight:700;color:#4f46e5;">ویرایش سریع سئو (GOD SEO)</span>
				<label>
					<span class="title">کلمه کلیدی</span>
					<span class="input-text-wrap"><input type="text" name="god_seo_qe_keywords" value="" placeholder="کلمه کلیدی اصلی..." /></span>
				</label>
				<label>
					<span class="title">عنوان سئو</span>
					<span class="input-text-wrap"><input type="text" name="god_seo_qe_title" value="" placeholder="عنوان سئو سفارشی..." /></span>
				</label>
				<label>
					<span class="title">توضیحات متا</span>
					<span class="input-text-wrap"><textarea name="god_seo_qe_desc" rows="2" placeholder="توضیحات متا..."></textarea></span>
				</label>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Save Quick Edit SEO fields when non-empty.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_quick_edit_fields( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( empty( $_POST['god_seo_qe_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['god_seo_qe_nonce'] ) ), 'god_seo_quick_edit_action' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['god_seo_qe_keywords'] ) ) {
			update_post_meta( $post_id, '_god_seo_keywords', sanitize_text_field( wp_unslash( $_POST['god_seo_qe_keywords'] ) ) );
		}
		if ( ! empty( $_POST['god_seo_qe_title'] ) ) {
			update_post_meta( $post_id, '_god_seo_title', sanitize_text_field( wp_unslash( $_POST['god_seo_qe_title'] ) ) );
		}
		if ( ! empty( $_POST['god_seo_qe_desc'] ) ) {
			update_post_meta( $post_id, '_god_seo_description', sanitize_textarea_field( wp_unslash( $_POST['god_seo_qe_desc'] ) ) );
		}
	}

	/**
	 * Register Bulk SEO Actions in Posts, Pages & WooCommerce Products dropdown.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array
	 */
	public function register_bulk_seo_actions( $actions ) {
		$actions['god_seo_bulk_index']   = 'GOD SEO: تنظیم روی Index (نمایه‌سازی)';
		$actions['god_seo_bulk_noindex']        = 'GOD SEO: تنظیم روی NoIndex';
		$actions['god_seo_bulk_canonical_self'] = 'GOD SEO: پاک‌کردن Canonical سفارشی';
		$actions['god_seo_bulk_indexnow']       = 'GOD SEO: ارسال فوری به IndexNow';
		$actions['god_seo_bulk_ai_meta']        = 'GOD SEO: تولید خودکار عنوان و متا با AvalAI';
		return $actions;
	}

	/**
	 * Handle Bulk SEO Actions.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Selected bulk action.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string
	 */
	public function handle_bulk_seo_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! in_array( $doaction, array( 'god_seo_bulk_index', 'god_seo_bulk_noindex', 'god_seo_bulk_canonical_self', 'god_seo_bulk_indexnow', 'god_seo_bulk_ai_meta' ), true ) ) {
			return $redirect_to;
		}

		$cai           = new God_Seo_Content_Ai();
		$indexnow_urls = array();

		foreach ( $post_ids as $pid ) {
			$pid = (int) $pid;
			if ( ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}
			if ( 'god_seo_bulk_index' === $doaction ) {
				update_post_meta( $pid, '_god_seo_robots_rules', array( 'index' ) );
			} elseif ( 'god_seo_bulk_noindex' === $doaction ) {
				update_post_meta( $pid, '_god_seo_robots_rules', array( 'noindex' ) );
			} elseif ( 'god_seo_bulk_canonical_self' === $doaction ) {
				delete_post_meta( $pid, '_god_seo_canonical' );
			} elseif ( 'god_seo_bulk_indexnow' === $doaction ) {
				$perm = get_permalink( $pid );
				if ( $perm ) {
					$indexnow_urls[] = $perm;
				}
			} elseif ( 'god_seo_bulk_ai_meta' === $doaction ) {
				$p = get_post( $pid );
				if ( $p ) {
					$kw  = get_post_meta( $pid, '_god_seo_keywords', true );
					$res = $cai->generate_seo_content( $p->post_title, $p->post_content, $kw ? $kw : $p->post_title, 'meta' );
					if ( ! empty( $res['data']['seo_title'] ) ) {
						update_post_meta( $pid, '_god_seo_title', sanitize_text_field( $res['data']['seo_title'] ) );
					}
					if ( ! empty( $res['data']['meta_description'] ) ) {
						update_post_meta( $pid, '_god_seo_description', sanitize_textarea_field( $res['data']['meta_description'] ) );
					}
				}
			}
		}

		if ( ! empty( $indexnow_urls ) && class_exists( 'God_Seo_Instant_Indexing' ) ) {
			God_Seo_Instant_Indexing::submit_urls( array_slice( $indexnow_urls, 0, 50 ) );
		}

		return add_query_arg( 'god_seo_bulk_done', count( $post_ids ), $redirect_to );
	}

	/**
	 * Bulk generate missing SEO Meta Titles & Descriptions across published posts/products via AvalAI.
	 *
	 * @param int $limit Max items per batch.
	 * @return array Summary.
	 */
	public static function bulk_generate_missing_meta( $limit = 10 ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$posts = get_posts(
			array(
				'post_type'      => array( 'post', 'product', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, min( 25, (int) $limit ) ),
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_god_seo_description',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_god_seo_description',
						'value'   => '',
						'compare' => '=',
					),
				),
			)
		);

		$cai   = new God_Seo_Content_Ai();
		$count = 0;

		foreach ( $posts as $p ) {
			$existing_desc = get_post_meta( $p->ID, '_god_seo_description', true );
			if ( ! empty( $existing_desc ) ) {
				continue;
			}

			$kw  = get_post_meta( $p->ID, '_god_seo_keywords', true );
			$res = $cai->generate_seo_content( $p->post_title, $p->post_content, $kw ? $kw : $p->post_title, 'meta' );
			if ( ! empty( $res['data'] ) ) {
				if ( ! empty( $res['data']['seo_title'] ) ) {
					update_post_meta( $p->ID, '_god_seo_title', sanitize_text_field( $res['data']['seo_title'] ) );
				}
				if ( ! empty( $res['data']['meta_description'] ) ) {
					update_post_meta( $p->ID, '_god_seo_description', sanitize_textarea_field( $res['data']['meta_description'] ) );
				}
				if ( ! empty( $res['data']['ai_summary'] ) ) {
					update_post_meta( $p->ID, '_god_seo_ai_summary', sanitize_textarea_field( $res['data']['ai_summary'] ) );
				}
				if ( empty( $kw ) ) {
					update_post_meta( $p->ID, '_god_seo_keywords', sanitize_text_field( $p->post_title ) );
				}
				$count++;
			}
		}

		return array(
			'success' => true,
			'count'   => $count,
			'message' => sprintf( 'تولید دسته‌جمعی متا سئو و خلاصه GEO برای %d نوشته/محصول فاقد متا با موفقیت انجام شد.', $count ),
		);
	}

	/**
	 * Bulk generate missing Image Alt text across Media Library attachments.
	 *
	 * @param int $limit Max attachments per batch.
	 * @return array Summary.
	 */
	public static function bulk_generate_missing_alt( $limit = 20 ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => max( 1, min( 50, (int) $limit ) ),
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_wp_attachment_image_alt',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_wp_attachment_image_alt',
						'value'   => '',
						'compare' => '=',
					),
				),
			)
		);

		$count    = 0;
		$sitename = get_bloginfo( 'name' );

		foreach ( $attachments as $att ) {
			$existing = get_post_meta( $att->ID, '_wp_attachment_image_alt', true );
			if ( ! empty( $existing ) ) {
				continue;
			}

			$clean_title = str_replace( array( '-', '_' ), ' ', $att->post_title );
			$alt_text    = trim( $clean_title ) . ' - ' . $sitename;
			update_post_meta( $att->ID, '_wp_attachment_image_alt', sanitize_text_field( $alt_text ) );
			$count++;
		}

		return array(
			'success' => true,
			'count'   => $count,
			'message' => sprintf( 'متن جایگزین (Alt) برای %d تصویر در کتابخانه رسانه با موفقیت تولید و ذخیره شد.', $count ),
		);
	}

	/**
	 * Append custom user-defined robots.txt rules.
	 *
	 * @param string $output Existing robots.txt content.
	 * @param bool   $public Public flag.
	 * @return string
	 */
	public function append_custom_robots_rules( $output, $public ) {
		$custom = God_Seo_Helper::get_opt( 'god_seo_options', 'custom_robots_txt', '' );
		if ( ! empty( $custom ) ) {
			$output .= "\n# --- Custom Rules ---\n" . trim( $custom ) . "\n";
		}
		return $output;
	}

	/**
	 * Export all Redirections as CSV string.
	 *
	 * @return string
	 */
	public static function export_redirections_csv() {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_redirections';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( "SELECT source_url, match_type, target_url, header_code, hits, status FROM {$table} ORDER BY id ASC", ARRAY_A );

		$lines   = array( 'source_url,match_type,target_url,header_code,hits,status' );
		$safe_csv = function ( $v ) {
			$s = str_replace( array( "\r\n", "\r", "\n" ), ' ', (string) $v );
			if ( '' !== $s && in_array( $s[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				$s = "'" . $s;
			}
			return '"' . str_replace( '"', '""', $s ) . '"';
		};
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$lines[] = sprintf(
					'%s,%s,%s,%d,%d,%s',
					$safe_csv( $r['source_url'] ),
					$safe_csv( $r['match_type'] ),
					$safe_csv( $r['target_url'] ),
					(int) $r['header_code'],
					(int) $r['hits'],
					$safe_csv( $r['status'] )
				);
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Return System Status & Environment Diagnostics.
	 *
	 * @return array
	 */
	public static function get_system_status() {
		global $wpdb;
		$cache_stats = God_Seo_Speed_Engine::get_cache_stats();

		return array(
			'plugin_version'  => GOD_SEO_VERSION,
			'wp_version'      => get_bloginfo( 'version' ),
			'php_version'     => PHP_VERSION,
			'mysql_version'   => $wpdb->db_version(),
			'memory_limit'    => WP_MEMORY_LIMIT,
			'is_ssl'          => is_ssl() ? 'فعال (HTTPS)' : 'غیرفعال (HTTP)',
			'woocommerce'     => class_exists( 'WooCommerce' ) ? 'فعال' : 'نصب نشده',
			'cache_writable'  => wp_is_writable( WP_CONTENT_DIR ) ? 'قابل نوشتن (Ready)' : 'محدودیت دسترسی',
			'cached_pages'    => $cache_stats['count'] . ' صفحه (' . $cache_stats['size'] . ')',
		);
	}
}
