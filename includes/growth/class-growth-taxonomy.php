<?php
/**
 * Taxonomy SEO (categories, brands, tags) for posts and WooCommerce,
 * following current Google guidance and WooCommerce conventions:
 *
 *  - Primary category / brand per post or product (radio next to each term,
 *    as in Yoast/Rank Math) used for permalinks (%category% / %product_cat%),
 *    breadcrumbs, product schema and display order. Imports Yoast/Rank Math primaries.
 *  - Paginated archives stay indexable with a self-referencing canonical and a
 *    "page N" title suffix (Google no longer uses rel=prev/next and recommends
 *    against canonicalising page 2+ to page 1).
 *  - Automatic noindex for empty/thin tag & brand archives and for filtered /
 *    sorted URLs (faceted navigation), with canonical to the clean term URL.
 *  - Term fields: SEO content below the product grid, FAQ (FAQPage schema),
 *    brand logo + official site (Brand schema, sameAs).
 *  - CollectionPage + ItemList schema for archives, Brand node for brand pages,
 *    hierarchical breadcrumbs based on the primary term.
 *  - WooCommerce Brands (core since 9.6, product_brand) and popular brand plugins.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Taxonomy {

	/**
	 * Query args that create faceted / sorted duplicate URLs.
	 */
	const FACET_RE = '/^(orderby|order|filter_|min_price|max_price|rating_filter|query_type_|product_view|per_page|wc_query|swoof|yith_wcan)/';

	/**
	 * Boot hooks.
	 */
	public static function boot() {
		add_filter( 'post_link_category', array( __CLASS__, 'filter_post_link_category' ), 10, 3 );
		add_filter( 'wc_product_post_type_link_product_cat', array( __CLASS__, 'filter_product_link_cat' ), 10, 3 );
		add_filter( 'woocommerce_breadcrumb_main_term', array( __CLASS__, 'filter_wc_breadcrumb_term' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'register_term_fields' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_primary_metabox' ) );
			add_action( 'save_post', array( __CLASS__, 'save_primary' ), 15, 2 );
			add_action( 'admin_footer-post.php', array( __CLASS__, 'primary_radio_script' ) );
			add_action( 'admin_footer-post-new.php', array( __CLASS__, 'primary_radio_script' ) );
			return;
		}
		add_filter( 'get_the_terms', array( __CLASS__, 'primary_first' ), 10, 3 );
		add_action( 'woocommerce_after_shop_loop', array( __CLASS__, 'render_bottom_content' ), 40 );
		add_action( 'woocommerce_no_products_found', array( __CLASS__, 'render_bottom_content' ), 40 );
		add_action( 'loop_end', array( __CLASS__, 'maybe_render_blog_bottom' ) );
	}

	/* ==================================================================
	 * Taxonomy discovery
	 * ================================================================== */

	/**
	 * Brand taxonomy (WooCommerce core Brands or a popular brand plugin).
	 *
	 * @return string
	 */
	public static function brand_taxonomy() {
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'berocket_brand', 'brand' ) as $t ) {
			if ( taxonomy_exists( $t ) ) {
				return $t;
			}
		}
		return '';
	}

	/**
	 * Taxonomies managed here: slug => [label, kind].
	 *
	 * @return array
	 */
	public static function taxonomies() {
		$out = array(
			'category' => array( 'دسته نوشته', 'category' ),
			'post_tag' => array( 'برچسب نوشته', 'tag' ),
		);
		if ( taxonomy_exists( 'product_cat' ) ) {
			$out['product_cat'] = array( 'دسته محصول', 'category' );
			$out['product_tag'] = array( 'برچسب محصول', 'tag' );
		}
		$brand = self::brand_taxonomy();
		if ( $brand ) {
			$out[ $brand ] = array( 'برند', 'brand' );
		}
		return $out;
	}

	/**
	 * Taxonomies that support a primary term, per post type.
	 *
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function primary_taxonomies( $post_type ) {
		if ( 'post' === $post_type ) {
			return array( 'category' );
		}
		if ( 'product' === $post_type ) {
			$t     = array( 'product_cat' );
			$brand = self::brand_taxonomy();
			if ( $brand ) {
				$t[] = $brand;
			}
			return $t;
		}
		return array();
	}

	/* ==================================================================
	 * Primary term
	 * ================================================================== */

	/**
	 * Primary term of a post for a taxonomy.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @param bool   $fallback Pick the deepest assigned term when none is set.
	 * @return WP_Term|null
	 */
	public static function primary_term( $post_id, $taxonomy, $fallback = true ) {
		static $cache = array();
		$key = $post_id . '|' . $taxonomy . '|' . (int) $fallback;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}
		$terms = wp_get_post_terms( $post_id, $taxonomy );
		if ( is_wp_error( $terms ) || ! $terms ) {
			$cache[ $key ] = null;
			return null;
		}
		$by_id = array();
		foreach ( $terms as $t ) {
			$by_id[ (int) $t->term_id ] = $t;
		}
		$short = 'category' === $taxonomy ? 'category' : $taxonomy;
		foreach ( array( '_god_seo_primary_' . $taxonomy, '_yoast_wpseo_primary_' . $taxonomy, 'rank_math_primary_' . $short ) as $meta ) {
			$id = (int) get_post_meta( $post_id, $meta, true );
			if ( $id && isset( $by_id[ $id ] ) ) {
				$cache[ $key ] = $by_id[ $id ];
				return $by_id[ $id ];
			}
		}
		if ( ! $fallback ) {
			$cache[ $key ] = null;
			return null;
		}
		$best = null;
		$best_depth = -1;
		foreach ( $terms as $t ) {
			$depth = count( get_ancestors( $t->term_id, $taxonomy, 'taxonomy' ) );
			if ( $depth > $best_depth || ( $depth === $best_depth && $best && $t->count > $best->count ) ) {
				$best       = $t;
				$best_depth = $depth;
			}
		}
		$cache[ $key ] = $best;
		return $best;
	}

	/**
	 * Term + ancestors from top to bottom.
	 *
	 * @param WP_Term $term Term.
	 * @return array
	 */
	public static function term_path( $term ) {
		$chain = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
			$t = get_term( $id, $term->taxonomy );
			if ( $t && ! is_wp_error( $t ) ) {
				$chain[] = $t;
			}
		}
		$chain[] = $term;
		return $chain;
	}

	/**
	 * Permalink %category% → primary category.
	 *
	 * @param WP_Term $cat  Chosen category.
	 * @param array   $cats Assigned categories.
	 * @param WP_Post $post Post.
	 * @return WP_Term
	 */
	public static function filter_post_link_category( $cat, $cats, $post ) {
		$p = self::primary_term( $post->ID, 'category', false );
		return $p ? $p : $cat;
	}

	/**
	 * Product permalink %product_cat% → primary product category.
	 *
	 * @param WP_Term $term  Chosen term.
	 * @param array   $terms Assigned terms.
	 * @param WP_Post $post  Product.
	 * @return WP_Term
	 */
	public static function filter_product_link_cat( $term, $terms, $post ) {
		$p = self::primary_term( $post->ID, 'product_cat', false );
		return $p ? $p : $term;
	}

	/**
	 * WooCommerce breadcrumb → primary product category.
	 *
	 * @param WP_Term $main  Main term.
	 * @param array   $terms Terms.
	 * @return WP_Term
	 */
	public static function filter_wc_breadcrumb_term( $main, $terms ) {
		$id = get_the_ID();
		$p  = $id ? self::primary_term( $id, 'product_cat', false ) : null;
		return $p ? $p : $main;
	}

	/**
	 * Show the primary term first wherever themes print "the first category".
	 *
	 * @param array|WP_Error $terms    Terms.
	 * @param int            $post_id  Post ID.
	 * @param string         $taxonomy Taxonomy.
	 * @return array|WP_Error
	 */
	public static function primary_first( $terms, $post_id, $taxonomy ) {
		if ( ! is_array( $terms ) || count( $terms ) < 2 || ! in_array( $taxonomy, array( 'category', 'product_cat', self::brand_taxonomy() ), true ) ) {
			return $terms;
		}
		$primary = (int) get_post_meta( $post_id, '_god_seo_primary_' . $taxonomy, true );
		if ( ! $primary ) {
			return $terms;
		}
		usort(
			$terms,
			function ( $a, $b ) use ( $primary ) {
				return ( (int) $b->term_id === $primary ) - ( (int) $a->term_id === $primary );
			}
		);
		return $terms;
	}

	/**
	 * Side metabox with the primary term selects (works in block & classic editor).
	 */
	public static function add_primary_metabox() {
		foreach ( array( 'post', 'product' ) as $pt ) {
			if ( post_type_exists( $pt ) ) {
				add_meta_box( 'god-seo-primary-terms', 'دسته‌بندی اصلی (GOD SEO)', array( __CLASS__, 'render_primary_metabox' ), $pt, 'side', 'default' );
			}
		}
	}

	/**
	 * Render the primary metabox.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_primary_metabox( $post ) {
		wp_nonce_field( 'god_seo_primary', 'god_seo_primary_nonce' );
		$labels = self::taxonomies();
		foreach ( self::primary_taxonomies( $post->post_type ) as $tax ) {
			$terms   = wp_get_post_terms( $post->ID, $tax );
			$current = self::primary_term( $post->ID, $tax, false );
			$label   = isset( $labels[ $tax ] ) ? $labels[ $tax ][0] : $tax;
			echo '<p class="god-seo-primary-row" data-tax="' . esc_attr( $tax ) . '"><label for="god-seo-primary-' . esc_attr( $tax ) . '"><strong>' . esc_html( $label ) . ' اصلی</strong></label><br />';
			echo '<select style="width:100%" name="god_seo_primary[' . esc_attr( $tax ) . ']" id="god-seo-primary-' . esc_attr( $tax ) . '">';
			echo '<option value="">خودکار (عمیق‌ترین زیرشاخه)</option>';
			foreach ( is_array( $terms ) ? $terms : array() as $t ) {
				echo '<option value="' . esc_attr( $t->term_id ) . '" ' . selected( $current && (int) $current->term_id === (int) $t->term_id, true, false ) . '>' . esc_html( $t->name ) . '</option>';
			}
			echo '</select></p>';
		}
		echo '<p class="description">دسته اصلی در آدرس، بردکرامب، اسکیمای محصول و برچسب نمایش داده‌شده در قالب استفاده می‌شود. در ویرایشگر کلاسیک می‌توانید مستقیم با دکمه دایره‌ای کنار هر دسته انتخاب کنید.</p>';
	}

	/**
	 * Save primary terms.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_primary( $post_id, $post ) {
		if ( empty( $_POST['god_seo_primary_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['god_seo_primary_nonce'] ) ), 'god_seo_primary' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$input = isset( $_POST['god_seo_primary'] ) && is_array( $_POST['god_seo_primary'] ) ? wp_unslash( $_POST['god_seo_primary'] ) : array(); // phpcs:ignore
		foreach ( self::primary_taxonomies( $post->post_type ) as $tax ) {
			$id = isset( $input[ $tax ] ) ? (int) $input[ $tax ] : 0;
			if ( ! $id ) {
				delete_post_meta( $post_id, '_god_seo_primary_' . $tax );
				continue;
			}
			if ( ! term_exists( $id, $tax ) ) {
				continue;
			}
			if ( ! has_term( $id, $tax, $post_id ) ) {
				$set_res = wp_set_object_terms( $post_id, array( $id ), $tax, true );
				if ( is_wp_error( $set_res ) ) {
					continue;
				}
			}
			update_post_meta( $post_id, '_god_seo_primary_' . $tax, $id );
		}
	}

	/**
	 * Classic-editor enhancement: radio "primary" buttons inside the category checklists.
	 */
	public static function primary_radio_script() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, array( 'post', 'product' ), true ) ) {
			return;
		}
		?>
		<style>
			.god-seo-primary-radio{margin-inline-start:8px!important;accent-color:#2271b1;cursor:pointer}
			.god-seo-primary-radio[disabled]{opacity:.25;cursor:default}
			li.god-seo-is-primary > label{font-weight:700}
			li.god-seo-is-primary > label::after{content:"اصلی";font-size:10px;background:#2271b1;color:#fff;border-radius:3px;padding:0 4px;margin-inline-start:6px}
		</style>
		<script>
		(function(){
			document.querySelectorAll('.god-seo-primary-row').forEach(function(row){
				var tax = row.getAttribute('data-tax');
				var list = document.getElementById(tax + 'checklist');
				var select = row.querySelector('select');
				if (!list || !select) return; // Block editor: keep the select.
				function sync(){
					var chosen = select.value;
					list.querySelectorAll('li').forEach(function(li){
						var cb = li.querySelector(':scope > label > input[type=checkbox]');
						if (!cb) return;
						var radio = li.querySelector(':scope > label > .god-seo-primary-radio');
						if (!radio) {
							radio = document.createElement('input');
							radio.type = 'radio';
							radio.name = 'god_seo_primary_ui_' + tax;
							radio.className = 'god-seo-primary-radio';
							radio.title = 'انتخاب به‌عنوان دسته اصلی';
							radio.setAttribute('aria-label', 'دسته اصلی');
							radio.addEventListener('change', function(){ setPrimary(cb.value); });
							cb.parentNode.appendChild(radio);
						}
						radio.disabled = !cb.checked;
						radio.checked = cb.checked && cb.value === chosen;
						li.classList.toggle('god-seo-is-primary', radio.checked);
					});
				}
				function setPrimary(id){
					if (!select.querySelector('option[value="' + id + '"]')) {
						var cb = list.querySelector('input[type=checkbox][value="' + id + '"]');
						var o = document.createElement('option');
						o.value = id; o.textContent = cb ? cb.parentNode.textContent.trim() : id;
						select.appendChild(o);
					}
					select.value = id; sync();
				}
				list.addEventListener('change', function(e){
					var cb = e.target;
					if (cb.type !== 'checkbox') return;
					if (!cb.checked && cb.value === select.value) { select.value = ''; }
					if (cb.checked && !select.value) { setPrimary(cb.value); return; }
					sync();
				});
				select.addEventListener('change', sync);
				select.closest('p').style.display = 'none';
				new MutationObserver(sync).observe(list, { childList: true, subtree: true });
				sync();
			});
		})();
		</script>
		<?php
	}

	/* ==================================================================
	 * Term fields (bottom content, FAQ, brand info)
	 * ================================================================== */

	/**
	 * Register extra term fields.
	 */
	public static function register_term_fields() {
		foreach ( array_keys( self::taxonomies() ) as $tax ) {
			add_action( "{$tax}_edit_form_fields", array( __CLASS__, 'render_term_fields' ), 20, 2 );
			add_action( "edited_{$tax}", array( __CLASS__, 'save_term_fields' ), 20 );
		}
	}

	/**
	 * Render extra term fields.
	 *
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 */
	public static function render_term_fields( $term, $taxonomy ) {
		wp_nonce_field( 'god_seo_tax_fields', 'god_seo_tax_nonce' );
		$bottom = (string) get_term_meta( $term->term_id, '_god_seo_bottom_content', true );
		$faq    = (string) get_term_meta( $term->term_id, '_god_seo_term_faq', true );
		$robots = self::term_robots( $term, true );
		?>
		<tr class="form-field"><th scope="row" colspan="2"><h2 style="margin:10px 0 0;">سئو پیشرفته دسته/برند/برچسب (GOD SEO)</h2></th></tr>
		<tr class="form-field">
			<th scope="row">وضعیت ایندکس مؤثر</th>
			<td><code><?php echo esc_html( $robots ); ?></code>
				<p class="description">اگر وضعیت Robots بالا را دستی تنظیم نکنید، سیاست خودکار اعمال می‌شود: آرشیو خالی یا برچسب/برند کم‌محتوا noindex می‌شود، صفحات فیلتر/مرتب‌سازی noindex با کنونیکال به آدرس اصلی، و صفحات ۲ به بعد ایندکس‌پذیر با کنونیکال خودارجاع.</p></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_bottom_content">متن سئو پایین صفحه</label></th>
			<td>
				<textarea name="god_seo_bottom_content" id="god_seo_bottom_content" rows="8" placeholder="راهنمای خرید، مقایسه، نکات انتخاب… (HTML مجاز)"><?php echo esc_textarea( $bottom ); ?></textarea>
				<p class="description">بعد از لیست محصولات/نوشته‌ها و فقط در صفحه اول نمایش داده می‌شود؛ متن توضیحات بالای دسته را کوتاه (۴۰-۶۰ کلمه) نگه دارید تا محصولات بالاتر دیده شوند.</p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="god_seo_term_faq">سوالات متداول (FAQ)</label></th>
			<td>
				<textarea name="god_seo_term_faq" id="god_seo_term_faq" rows="5" placeholder="قیمت این محصولات چقدر است؟ | قیمت‌ها روزانه به‌روزرسانی می‌شود و …"><?php echo esc_textarea( $faq ); ?></textarea>
				<p class="description">هر خط: «سوال | پاسخ». زیر محتوا نمایش داده می‌شود و اسکیمای FAQPage می‌سازد.</p>
			</td>
		</tr>
		<?php if ( self::brand_taxonomy() === $taxonomy ) : ?>
			<tr class="form-field">
				<th scope="row"><label for="god_seo_brand_logo">لوگوی برند (URL)</label></th>
				<td><input type="url" dir="ltr" name="god_seo_brand_logo" id="god_seo_brand_logo" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, '_god_seo_brand_logo', true ) ); ?>" /></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="god_seo_brand_url">وب‌سایت/پروفایل رسمی برند</label></th>
				<td><input type="url" dir="ltr" name="god_seo_brand_url" id="god_seo_brand_url" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, '_god_seo_brand_url', true ) ); ?>" />
					<p class="description">در اسکیمای Brand به‌عنوان sameAs استفاده می‌شود (اتصال به موجودیت برند در گراف دانش).</p></td>
			</tr>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save extra term fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_term_fields( $term_id ) {
		if ( empty( $_POST['god_seo_tax_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['god_seo_tax_nonce'] ) ), 'god_seo_tax_fields' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		if ( isset( $_POST['god_seo_bottom_content'] ) ) {
			update_term_meta( $term_id, '_god_seo_bottom_content', wp_kses_post( wp_unslash( $_POST['god_seo_bottom_content'] ) ) );
		}
		if ( isset( $_POST['god_seo_term_faq'] ) ) {
			update_term_meta( $term_id, '_god_seo_term_faq', sanitize_textarea_field( wp_unslash( $_POST['god_seo_term_faq'] ) ) );
		}
		foreach ( array( 'god_seo_brand_logo' => '_god_seo_brand_logo', 'god_seo_brand_url' => '_god_seo_brand_url' ) as $in => $meta ) {
			if ( isset( $_POST[ $in ] ) ) {
				update_term_meta( $term_id, $meta, esc_url_raw( wp_unslash( $_POST[ $in ] ) ) );
			}
		}
	}

	/**
	 * Parsed FAQ pairs of a term.
	 *
	 * @param int $term_id Term ID.
	 * @return array [[q, a]]
	 */
	public static function term_faq( $term_id ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) get_term_meta( $term_id, '_god_seo_term_faq', true ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( 2 === count( $parts ) && '' !== $parts[0] && '' !== $parts[1] ) {
				$out[] = $parts;
			}
		}
		return $out;
	}

	/* ==================================================================
	 * Front-end SEO for archives
	 * ================================================================== */

	/**
	 * Is the current request a faceted / sorted variant?
	 *
	 * @return bool
	 */
	public static function is_faceted() {
		foreach ( array_keys( $_GET ) as $k ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( preg_match( self::FACET_RE, (string) $k ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Effective robots for a term archive.
	 *
	 * @param WP_Term $term     Term.
	 * @param bool    $ignore_request Ignore current URL (admin preview).
	 * @return string
	 */
	public static function term_robots( $term, $ignore_request = false ) {
		$manual = (string) get_term_meta( $term->term_id, '_god_seo_robots', true );
		if ( '' !== $manual ) {
			return $manual;
		}
		$s     = God_Seo_Growth_Data::settings();
		$taxes = self::taxonomies();
		$kind  = isset( $taxes[ $term->taxonomy ] ) ? $taxes[ $term->taxonomy ][1] : 'category';
		if ( ! $ignore_request && self::is_faceted() ) {
			return 'noindex, follow';
		}
		if ( ! empty( $s['tax_auto_noindex'] ) ) {
			if ( 0 === (int) $term->count ) {
				return 'noindex, follow';
			}
			if ( in_array( $kind, array( 'tag', 'brand' ), true ) && (int) $term->count < (int) $s['tax_thin_threshold'] ) {
				return 'noindex, follow';
			}
		}
		return 'index, follow, max-snippet:-1, max-video-preview:-1, max-image-preview:large';
	}

	/**
	 * Canonical for a term archive: self for page N; clean term URL for faceted variants.
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function term_canonical( $term ) {
		$manual = (string) get_term_meta( $term->term_id, '_god_seo_canonical', true );
		if ( '' !== $manual ) {
			return $manual;
		}
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			return '';
		}
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		if ( $paged > 1 && ! self::is_faceted() ) {
			return God_Seo_Helper::clean_paged_link( $paged );
		}
		return $link;
	}

	/**
	 * Default title templates.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private static function title_template( $taxonomy ) {
		$custom = God_Seo_Helper::get_opt( 'god_seo_titles', $taxonomy . '_title', '' );
		if ( '' !== $custom ) {
			return $custom;
		}
		$taxes = self::taxonomies();
		$kind  = isset( $taxes[ $taxonomy ] ) ? $taxes[ $taxonomy ][1] : 'category';
		if ( 'product_cat' === $taxonomy ) {
			return 'خرید %term% با بهترین قیمت %jyear% %sep% %sitename%';
		}
		if ( 'brand' === $kind ) {
			return 'محصولات %term% | خرید اصل با گارانتی %sep% %sitename%';
		}
		return '%term% %sep% %sitename%';
	}

	/**
	 * SEO title for a term archive (with "page N" suffix to avoid duplicate titles).
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function term_title( $term ) {
		$custom = (string) get_term_meta( $term->term_id, '_god_seo_title', true );
		$tpl    = '' !== $custom ? $custom : self::title_template( $term->taxonomy );
		$title  = God_Seo_Helper::replace_vars( str_replace( '%term%', $term->name, $tpl ) );
		$paged  = max( 1, (int) get_query_var( 'paged' ) );
		if ( $paged > 1 ) {
			$title .= ' - صفحه ' . number_format_i18n( $paged );
		}
		return $title;
	}

	/**
	 * Meta description fallback for a term archive.
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function term_description( $term ) {
		$custom = (string) get_term_meta( $term->term_id, '_god_seo_description', true );
		if ( '' !== $custom ) {
			return God_Seo_Helper::replace_vars( str_replace( '%term%', $term->name, $custom ) );
		}
		$desc = trim( wp_strip_all_tags( term_description( $term->term_id ) ) );
		if ( '' !== $desc ) {
			return mb_substr( preg_replace( '/\s+/u', ' ', $desc ), 0, 158 );
		}
		$taxes = self::taxonomies();
		$kind  = isset( $taxes[ $term->taxonomy ] ) ? $taxes[ $term->taxonomy ][1] : 'category';
		if ( 'product_cat' === $term->taxonomy || 'brand' === $kind ) {
			return sprintf( 'خرید اینترنتی %1$s از %2$s: مقایسه قیمت و مشخصات %3$s محصول، ضمانت اصالت و ارسال سریع.', $term->name, get_bloginfo( 'name' ), number_format_i18n( $term->count ) );
		}
		return sprintf( 'همه مطالب %1$s در %2$s؛ راهنماها، آموزش‌ها و تازه‌ترین مقالات.', $term->name, get_bloginfo( 'name' ) );
	}

	/**
	 * Render SEO bottom content + FAQ (first page only).
	 */
	public static function render_bottom_content() {
		static $done = false;
		$term = get_queried_object();
		if ( $done || ! ( $term instanceof WP_Term ) || is_paged() || self::is_faceted() ) {
			return;
		}
		$done    = true;
		$content = (string) get_term_meta( $term->term_id, '_god_seo_bottom_content', true );
		$faq     = self::term_faq( $term->term_id );
		if ( '' === trim( $content ) && ! $faq ) {
			return;
		}
		echo '<section class="god-seo-term-content" style="margin-top:2em">';
		if ( '' !== trim( $content ) ) {
			echo wp_kses_post( wpautop( $content ) );
		}
		if ( $faq ) {
			echo '<h2>سوالات متداول ' . esc_html( $term->name ) . '</h2>';
			foreach ( $faq as $qa ) {
				echo '<details class="god-seo-faq"><summary>' . esc_html( $qa[0] ) . '</summary><p>' . esc_html( $qa[1] ) . '</p></details>';
			}
		}
		echo '</section>';
	}

	/**
	 * Blog category/tag archives: render bottom content after the main loop.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function maybe_render_blog_bottom( $query ) {
		if ( $query->is_main_query() && ( is_category() || is_tag() ) && ! did_action( 'woocommerce_after_shop_loop' ) ) {
			self::render_bottom_content();
		}
	}

	/**
	 * Extra JSON-LD nodes for term archives.
	 *
	 * @return array
	 */
	public static function schema_nodes() {
		$term = get_queried_object();
		if ( ! ( $term instanceof WP_Term ) ) {
			return array();
		}
		$url   = self::term_canonical( $term );
		$nodes = array();
		$items = array();
		global $wp_query;
		$pos = 1;
		foreach ( array_slice( (array) $wp_query->posts, 0, 20 ) as $p ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $pos++,
				'url'      => get_permalink( $p ),
				'name'     => God_Seo_Helper::decode_entities( get_the_title( $p ) ),
			);
		}
		$page = array(
			'@type'       => 'CollectionPage',
			'@id'         => $url . '#webpage',
			'url'         => $url,
			'name'        => God_Seo_Helper::decode_entities( self::term_title( $term ) ),
			'description' => God_Seo_Helper::decode_entities( self::term_description( $term ) ),
			'isPartOf'    => array( '@id' => home_url( '/#website' ) ),
			'breadcrumb'  => array( '@id' => home_url( '/' ) . '#breadcrumb' ),
		);
		if ( $items ) {
			$page['mainEntity'] = array(
				'@type'           => 'ItemList',
				'numberOfItems'   => (int) $term->count,
				'itemListElement' => $items,
			);
		}
		$nodes[] = $page;
		if ( self::brand_taxonomy() === $term->taxonomy ) {
			$brand = array(
				'@type' => 'Brand',
				'@id'   => $url . '#brand',
				'name'  => God_Seo_Helper::decode_entities( $term->name ),
				'url'   => $url,
			);
			$logo  = (string) get_term_meta( $term->term_id, '_god_seo_brand_logo', true );
			if ( '' === $logo ) {
				$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
				$logo  = $thumb ? (string) wp_get_attachment_image_url( $thumb, 'full' ) : '';
			}
			if ( $logo ) {
				$brand['logo'] = $logo;
			}
			$same = (string) get_term_meta( $term->term_id, '_god_seo_brand_url', true );
			if ( $same ) {
				$brand['sameAs'] = array( $same );
			}
			$nodes[] = $brand;
		}
		$faq = self::term_faq( $term->term_id );
		if ( $faq && ! is_paged() ) {
			$main = array();
			foreach ( $faq as $qa ) {
				$main[] = array(
					'@type'          => 'Question',
					'name'           => God_Seo_Helper::decode_entities( $qa[0] ),
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $qa[1],
					),
				);
			}
			$nodes[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'mainEntity' => $main,
			);
		}
		return $nodes;
	}

	/* ==================================================================
	 * Hub report & bulk actions
	 * ================================================================== */

	/**
	 * Assign a primary term to posts/products with several terms and none chosen.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function auto_primary() {
		global $wpdb;
		$n = 0;
		foreach ( array( 'post' => 'category', 'product' => 'product_cat' ) as $pt => $tax ) {
			if ( ! post_type_exists( $pt ) ) {
				continue;
			}
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT tr.object_id FROM {$wpdb->term_relationships} tr
					 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
					 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s AND p.post_status = 'publish'
					 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = tr.object_id AND m.meta_key = %s
					 WHERE m.meta_id IS NULL GROUP BY tr.object_id HAVING COUNT(*) > 1 LIMIT 500",
					$tax,
					$pt,
					'_god_seo_primary_' . $tax
				)
			);
			foreach ( $ids as $id ) {
				$t = self::primary_term( (int) $id, $tax, true );
				if ( $t ) {
					update_post_meta( (int) $id, '_god_seo_primary_' . $tax, (int) $t->term_id );
					$n++;
				}
			}
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => $n . ' نوشته/محصول دسته اصلی گرفت (عمیق‌ترین زیرشاخه؛ قابل تغییر در ویرایشگر).',
		);
	}

	/**
	 * Taxonomy SEO report.
	 *
	 * @return array
	 */
	public static function report() {
		global $wpdb;
		$r     = new God_Seo_Growth_Report( 'سئو دسته‌بندی، برند و برچسب (استاندارد گوگل و ووکامرس)', 'دسته اصلی محصولات، سیاست ایندکس آرشیوها، متن لندینگ دسته‌ها، اسکیمای CollectionPage/Brand/FAQ و تشخیص رقابت بین دسته و برچسب.' );
		$taxes = self::taxonomies();
		$s     = God_Seo_Growth_Data::settings();
		$rows  = array();
		$names = array();
		$stats = array(
			'terms'   => 0,
			'no_desc' => 0,
			'no_text' => 0,
			'noindex' => 0,
		);
		foreach ( $taxes as $tax => $info ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
					'number'     => 400,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $t ) {
				$stats['terms']++;
				$names[ God_Seo_Growth_Data::norm( $t->name ) ][] = $info[0];
				$issues = array();
				$robots = self::term_robots( $t, true );
				$noidx  = false !== strpos( $robots, 'noindex' );
				if ( $noidx ) {
					$stats['noindex']++;
				}
				if ( '' === (string) get_term_meta( $t->term_id, '_god_seo_description', true ) && '' === trim( $t->description ) ) {
					$issues[] = 'بدون متا/توضیح';
					$stats['no_desc']++;
				}
				if ( ! $noidx && 'tag' !== $info[1] && $t->count >= 3 && God_Seo_Helper::word_count( $t->description . ' ' . get_term_meta( $t->term_id, '_god_seo_bottom_content', true ) ) < 120 ) {
					$issues[] = 'متن لندینگ کمتر از ۱۲۰ کلمه';
					$stats['no_text']++;
				}
				if ( 'brand' === $info[1] && ! get_term_meta( $t->term_id, '_god_seo_brand_logo', true ) && ! get_term_meta( $t->term_id, 'thumbnail_id', true ) ) {
					$issues[] = 'بدون لوگوی برند';
				}
				if ( ! $issues ) {
					continue;
				}
				$link   = get_edit_term_link( $t->term_id, $tax );
				$rows[] = array(
					'term'   => God_Seo_Growth_Report::link( $t->name, $link ? $link : '' ),
					'tax'    => $info[0],
					'count'  => (int) $t->count,
					'robots' => God_Seo_Growth_Report::badge( $noidx ? 'noindex' : 'index', $noidx ? 'warn' : 'good' ),
					'issues' => implode( ' • ', $issues ),
					'_args'  => array(
						'term_id' => $t->term_id,
						'tax'     => $tax,
					),
				);
			}
		}
		$overlap = array();
		foreach ( $names as $name => $where ) {
			$where = array_unique( $where );
			if ( count( $where ) > 1 ) {
				$overlap[] = array(
					'name'   => $name,
					'where'  => implode( ' + ', $where ),
					'advice' => 'یک صفحه هدف انتخاب کنید (معمولاً دسته یا برند)؛ برچسب هم‌نام را noindex یا حذف کنید.',
				);
			}
		}
		$no_primary = 0;
		foreach ( array( 'post' => 'category', 'product' => 'product_cat' ) as $pt => $tax ) {
			if ( post_type_exists( $pt ) ) {
				$no_primary += (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM (SELECT tr.object_id FROM {$wpdb->term_relationships} tr
						 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
						 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s AND p.post_status = 'publish'
						 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = tr.object_id AND m.meta_key = %s
						 WHERE m.meta_id IS NULL GROUP BY tr.object_id HAVING COUNT(*) > 1) x",
						$tax,
						$pt,
						'_god_seo_primary_' . $tax
					)
				);
			}
		}
		$r->kpi( 'دسته/برند/برچسب', $stats['terms'] );
		$r->kpi( 'بدون متا/توضیح', $stats['no_desc'], $stats['no_desc'] ? 'warn' : 'good' );
		$r->kpi( 'دسته بدون متن لندینگ کافی', $stats['no_text'], $stats['no_text'] ? 'warn' : 'good' );
		$r->kpi( 'noindex خودکار/دستی', $stats['noindex'] );
		$r->kpi( 'چنددسته‌ای بدون دسته اصلی', $no_primary, $no_primary ? 'warn' : 'good' );

		$c        = array();
		$brand    = self::brand_taxonomy();
		$perm     = get_option( 'woocommerce_permalinks', array() );
		$prod_base = is_array( $perm ) && isset( $perm['product_base'] ) ? $perm['product_base'] : '';
		if ( post_type_exists( 'product' ) ) {
			$c[] = God_Seo_Growth_Report::check( $brand ? 'pass' : 'warn', 'تاکسونومی برند', $brand ? 'برند فعال است (' . $brand . ').' : 'برند تعریف نشده.', 'از «برندها»ی هسته ووکامرس (نسخه ۹.۶ به بعد) استفاده کنید تا صفحه برند، اسکیمای Brand و فیلتر برند داشته باشید.', array( 'priority' => 'high' ) );
			$c[] = God_Seo_Growth_Report::check( 0 === $no_primary ? 'pass' : 'warn', 'دسته اصلی محصولات', 0 === $no_primary ? 'همه محصولات چنددسته‌ای دسته اصلی دارند.' : $no_primary . ' محصول/نوشته چند دسته دارند و دسته اصلی مشخص نشده (آدرس و بردکرامب تصادفی انتخاب می‌شود).', 'دکمه «تعیین خودکار دسته اصلی» را بزنید یا در ویرایشگر انتخاب کنید.', array( 'priority' => false !== strpos( $prod_base, '%product_cat%' ) ? 'very_high' : 'high', 'action' => array( 'label' => 'تعیین خودکار دسته اصلی', 'action' => 'primary_auto' ) ) );
		}
		$c[] = God_Seo_Growth_Report::check( ! empty( $s['tax_auto_noindex'] ) ? 'pass' : 'warn', 'noindex خودکار آرشیوهای کم‌محتوا', ! empty( $s['tax_auto_noindex'] ) ? 'آرشیو خالی و برچسب/برند با کمتر از ' . (int) $s['tax_thin_threshold'] . ' آیتم noindex می‌شوند.' : 'غیرفعال', 'صفحات کم‌محتوا کیفیت کلی سایت را از دید گوگل پایین می‌آورند.', array( 'priority' => 'high' ) );
		$c[] = God_Seo_Growth_Report::check( 'pass', 'صفحه‌بندی آرشیوها', 'صفحات ۲ به بعد ایندکس‌پذیر با کنونیکال خودارجاع و پسوند «صفحه N» در عنوان (مطابق توصیه فعلی گوگل).', '', array( 'priority' => 'medium' ) );
		$c[] = God_Seo_Growth_Report::check( 'pass', 'URLهای فیلتر و مرتب‌سازی', 'noindex, follow با کنونیکال به آدرس اصلی دسته.', '', array( 'priority' => 'high' ) );
		$c[] = God_Seo_Growth_Report::check( empty( $overlap ) ? 'pass' : 'warn', 'رقابت دسته، برند و برچسب هم‌نام', empty( $overlap ) ? 'تداخلی نیست.' : count( $overlap ) . ' نام در چند تاکسونومی تکرار شده است.', 'برای هر موضوع یک صفحه هدف داشته باشید.', array( 'priority' => 'medium' ) );
		$bc  = (int) God_Seo_Helper::get_opt( 'god_seo_options', 'breadcrumbs_enable', 1 );
		$c[] = God_Seo_Growth_Report::check( $bc ? 'pass' : 'warn', 'بردکرامب سلسله‌مراتبی بر اساس دسته اصلی', $bc ? 'فعال' : 'غیرفعال', 'بردکرامب را فعال کنید.', array( 'priority' => 'medium' ) );
		$r->checks( 'سیاست‌های سئو تاکسونومی', $c );

		$r->table(
			'دسته‌ها، برندها و برچسب‌های نیازمند بهبود',
			array(
				'term'   => 'نام',
				'tax'    => 'نوع',
				'count'  => 'تعداد آیتم',
				'robots' => 'ایندکس',
				'issues' => 'مشکل',
			),
			array_slice( $rows, 0, 80 ),
			'همه دسته‌ها و برندها کامل هستند.',
			'متن لندینگ را در ویرایش هر دسته (بخش «متن سئو پایین صفحه» و FAQ) بنویسید.',
			array(
				array(
					'label'  => 'بریف متن',
					'action' => 'content_brief',
				),
				array(
					'label'  => 'پیش‌نویس با AI',
					'action' => 'ai_content_brief',
					'ai'     => true,
				),
			)
		);
		$r->table(
			'نام‌های تکراری بین تاکسونومی‌ها (کنیبالیزیشن آرشیو)',
			array(
				'name'   => 'نام',
				'where'  => 'در',
				'advice' => 'راهکار',
			),
			array_slice( $overlap, 0, 40 ),
			'نام تکراری وجود ندارد.'
		);
		$r->form(
			'تنظیمات سئو تاکسونومی',
			'settings_save',
			array(
				array(
					'name'  => 'tax_auto_noindex',
					'label' => 'noindex خودکار آرشیوهای خالی و برچسب/برند کم‌محتوا',
					'type'  => 'checkbox',
					'value' => $s['tax_auto_noindex'],
				),
				array(
					'name'  => 'tax_thin_threshold',
					'label' => 'حداقل آیتم برای ایندکس برچسب/برند',
					'type'  => 'number',
					'value' => $s['tax_thin_threshold'],
				),
			),
			'ذخیره'
		);
		$r->score_from_checks();
		return $r->to_array();
	}
}
