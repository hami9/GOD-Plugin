<?php

// SEO fixes of v2.7.13, part 1: Persian category URLs, text output, JSON-LD entities, shop archive.
// The URL tests send real requests to the web container, so the whole WordPress routing is covered.

/** GET a path exactly as given (no URL normalisation) from the web server; returns array( status, location, body ). */
function god_t_2713_get( $path ) {
	$fp = fsockopen( 'wordpress', 80, $errno, $errstr, 10 );
	god_assert( false !== $fp, 'Web container not reachable: ' . $errstr );
	stream_set_timeout( $fp, 30 );
	// These tests ask for many missing pages; GOD Security must not take this container for a scanner.
	God_Seo_Security_Data::clear_ip_counters( preg_replace( '/:\d+$/', '', stream_socket_get_name( $fp, false ) ) );
	$host = wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT );
	fwrite( $fp, "GET {$path} HTTP/1.0\r\nHost: {$host}\r\nUser-Agent: Mozilla/5.0 GodTest\r\nAccept: text/html\r\nConnection: close\r\n\r\n" );
	$raw = stream_get_contents( $fp );
	fclose( $fp );
	list( $head, $body ) = array_pad( explode( "\r\n\r\n", (string) $raw, 2 ), 2, '' );
	$status   = preg_match( '#^HTTP/\S+ (\d+)#', $head, $m ) ? (int) $m[1] : 0;
	$location = preg_match( '#^Location:\s*(.+)$#mi', $head, $m ) ? trim( $m[1] ) : '';
	return array( $status, $location, $body );
}

/** Run $fn with options changed, then restore them. The web container rebuilds its URL rules by itself. */
function god_t_2713_with_options( $changes, $fn ) {
	$old = array();
	foreach ( $changes as $name => $value ) {
		$old[ $name ] = get_option( $name );
		update_option( $name, is_array( $value ) && is_array( $old[ $name ] ) ? array_merge( $old[ $name ], $value ) : $value );
	}
	delete_option( 'rewrite_rules' );
	God_Seo_Speed_Engine::purge_all();
	try {
		$fn();
	} finally {
		foreach ( $old as $name => $value ) {
			if ( false === $value ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}
		delete_option( 'rewrite_rules' );
		God_Seo_Speed_Engine::purge_all();
	}
}

/** The same path as a browser, a crawler or a pasted link may send it. */
function god_t_2713_path_variants( $path ) {
	$lower = strtolower( $path );
	return array(
		'lowercase'   => $lower,
		'uppercase'   => preg_replace_callback(
			'/%[0-9a-f]{2}/',
			function ( $m ) {
				return strtoupper( $m[0] );
			},
			$lower
		),
		'raw Persian' => rawurldecode( $path ),
	);
}

/** Temporary must-use plugin, for the web container only, with what WooCommerce would register. */
function god_t_2713_with_mu_plugin( $code, $fn ) {
	$dir  = WP_CONTENT_DIR . '/mu-plugins';
	$made = ! is_dir( $dir ) && wp_mkdir_p( $dir );
	// One name per stub: the web server's opcache keeps running the old code of a reused name for 2 seconds.
	$file = $dir . '/god-test-2713-' . md5( $code ) . '.php';
	file_put_contents( $file, "<?php\n" . $code );
	try {
		$fn();
	} finally {
		unlink( $file );
		if ( $made ) {
			rmdir( $dir );
		}
	}
}

/* ---------- 1. Category base removal ---------- */

god_test( '2713 base: Persian, child and Latin categories open without the base, in every URL spelling', function () {
	$parent = wp_insert_term( 'گوشی موبایل', 'category' );
	$child  = wp_insert_term( 'قاب گوشی', 'category', array( 'parent' => $parent['term_id'] ) );
	$latin  = wp_insert_term( 'Latin Base 2713', 'category' );
	$terms  = array( 'parent' => $parent['term_id'], 'child' => $child['term_id'], 'latin' => $latin['term_id'] );
	$posts  = array();
	foreach ( $terms as $tid ) {
		for ( $i = 0; $i < 2; $i++ ) {
			$posts[] = wp_insert_post( array( 'post_title' => 'Base ' . $tid . ' ' . $i, 'post_content' => 'x', 'post_status' => 'publish', 'post_category' => array( $tid ) ) );
		}
	}
	try {
		god_t_2713_with_options(
			array( 'god_seo_options' => array( 'remove_category_base' => 1 ), 'posts_per_page' => 1 ),
			function () use ( $terms ) {
				$fails = array();
				foreach ( $terms as $label => $tid ) {
					$path = '/' . get_category_parents( $tid, false, '/', true );
					foreach ( god_t_2713_path_variants( $path ) as $kind => $variant ) {
						foreach ( array( '', 'page/2/' ) as $suffix ) {
							$r = god_t_2713_get( $variant . $suffix );
							if ( 200 !== $r[0] || false === strpos( $r[2], 'category-' . $tid ) ) {
								$fails[] = "{$label} {$kind} {$suffix}: {$r[0]} {$r[1]}";
							}
						}
						$r  = god_t_2713_get( '/category' . $variant );
						$r2 = god_t_2713_get( (string) wp_parse_url( $r[1], PHP_URL_PATH ) );
						if ( 301 !== $r[0] || 200 !== $r2[0] ) {
							$fails[] = "{$label} old {$kind}: {$r[0]} {$r[1]} then {$r2[0]}";
						}
					}
				}
				god_assert_same( array(), $fails );
			}
		);
	} finally {
		foreach ( $posts as $pid ) {
			wp_delete_post( $pid, true );
		}
		foreach ( array_reverse( $terms ) as $tid ) {
			wp_delete_term( $tid, 'category' );
		}
	}
} );

god_test( '2713 base: turning the option on or off in Settings changes the URL rules at once', function () {
	$term = wp_insert_term( 'fast rules 2713', 'category' );
	$old  = get_option( 'god_seo_options' );
	$top  = $GLOBALS['wp_rewrite']->extra_rules_top;
	$save = function ( $on ) use ( $top ) {
		// WordPress collects rules for the rest of the request; every real save is a new request.
		$GLOBALS['wp_rewrite']->extra_rules_top = $top;
		god_as_user( 'administrator' );
		$req = new WP_REST_Request( 'POST', '/god-seo/v1/save-settings' );
		$req->set_param( 'group', 'god_seo_options' );
		$req->set_param( 'values', array( 'remove_category_base' => $on ) );
		( new ReflectionClass( 'God_Seo_Rest_Api' ) )->newInstanceWithoutConstructor()->handle_save_settings( $req );
		return count( preg_grep( '/fast\\\\-rules\\\\-2713/', array_keys( (array) get_option( 'rewrite_rules' ) ) ) );
	};
	try {
		god_assert_same( 3, $save( 1 ), 'rules stored when switched on' );
		god_assert_same( 0, $save( 0 ), 'rules gone when switched off' );
	} finally {
		update_option( 'god_seo_options', $old );
		wp_delete_term( $term['term_id'], 'category' );
		flush_rewrite_rules();
	}
} );

god_test( '2713 base: Persian product categories open without the base, in every URL spelling', function () {
	$stub = "add_action( 'init', function () {
		register_post_type( 'product', array( 'public' => true, 'has_archive' => 'shop', 'rewrite' => array( 'slug' => 'product' ) ) );
		register_taxonomy( 'product_cat', 'product', array( 'public' => true, 'hierarchical' => true, 'rewrite' => array( 'slug' => 'product-category', 'hierarchical' => true, 'with_front' => false ) ) );
	}, 5 );";
	register_post_type( 'product', array( 'public' => true ) );
	register_taxonomy( 'product_cat', 'product', array( 'public' => true, 'hierarchical' => true ) );
	$parent = wp_insert_term( 'لوازم جانبی', 'product_cat' );
	$child  = wp_insert_term( 'شارژر فندکی', 'product_cat', array( 'parent' => $parent['term_id'] ) );
	$ps     = get_term( $parent['term_id'], 'product_cat' )->slug;
	$cs     = get_term( $child['term_id'], 'product_cat' )->slug;
	$posts  = array();
	foreach ( array( $parent['term_id'], $child['term_id'] ) as $tid ) {
		for ( $i = 0; $i < 2; $i++ ) {
			$pid = wp_insert_post( array( 'post_title' => 'WBase ' . $tid . ' ' . $i, 'post_type' => 'product', 'post_status' => 'publish' ) );
			wp_set_object_terms( $pid, array( $tid ), 'product_cat' );
			$posts[] = $pid;
		}
	}
	$fails = array();
	try {
		god_t_2713_with_mu_plugin( $stub, function () use ( $parent, $child, $ps, $cs, &$fails ) {
			foreach ( array( 0, 1 ) as $flat ) {
				$paths = array(
					$parent['term_id'] => '/' . $ps . '/',
					$child['term_id']  => $flat ? '/' . $cs . '/' : '/' . $ps . '/' . $cs . '/',
				);
				god_t_2713_with_options(
					array( 'god_seo_options' => array( 'wc_remove_category_base' => 1, 'wc_remove_parent_slugs' => $flat ), 'posts_per_page' => 1 ),
					function () use ( $paths, $flat, $ps, $cs, &$fails ) {
						foreach ( $paths as $tid => $path ) {
							foreach ( god_t_2713_path_variants( $path ) as $kind => $variant ) {
								foreach ( array( '', 'page/2/' ) as $suffix ) {
									$r = god_t_2713_get( $variant . $suffix );
									if ( 200 !== $r[0] || false === strpos( $r[2], 'term-' . $tid ) ) {
										$fails[] = "flat={$flat} " . rawurldecode( $path ) . " {$kind} {$suffix}: {$r[0]} {$r[1]}";
									}
								}
							}
						}
						foreach ( array( 'product', 'product_cat' ) as $type ) {
							foreach ( array( '' => 200, '99' => 404 ) as $n => $code ) {
								$r = god_t_2713_get( "/{$type}{$n}-sitemap.xml" );
								if ( $code !== $r[0] ) {
									$fails[] = "{$type}{$n}-sitemap.xml: {$r[0]}";
								}
							}
						}
						foreach ( god_t_2713_path_variants( "/product-category/{$ps}/{$cs}/" ) as $kind => $variant ) {
							$r  = god_t_2713_get( $variant );
							$r2 = god_t_2713_get( (string) wp_parse_url( $r[1], PHP_URL_PATH ) );
							if ( 301 !== $r[0] || 200 !== $r2[0] ) {
								$fails[] = "flat={$flat} old child {$kind}: {$r[0]} {$r[1]} then {$r2[0]}";
							}
						}
					}
				);
			}
			god_t_2713_with_options(
				array( 'god_seo_sitemap' => array( 'include_products' => 0, 'include_categories' => 0 ) ),
				function () use ( &$fails ) {
					foreach ( array( 'product', 'product_cat' ) as $type ) {
						$r = god_t_2713_get( "/{$type}-sitemap.xml" );
						if ( 404 !== $r[0] ) {
							$fails[] = "disabled {$type}-sitemap.xml: {$r[0]}";
						}
					}
				}
			);
		} );
		god_assert_same( array(), $fails );
	} finally {
		foreach ( $posts as $pid ) {
			wp_delete_post( $pid, true );
		}
		wp_delete_term( $child['term_id'], 'product_cat' );
		wp_delete_term( $parent['term_id'], 'product_cat' );
		unregister_taxonomy( 'product_cat' );
		unregister_post_type( 'product' );
		delete_option( 'rewrite_rules' );
	}
} );

god_test( '2713 base: updating the plugin drops stored URL rules built by the old version', function () {
	$old_ver = get_option( 'god_seo_db_version' );
	$old_opt = get_option( 'god_seo_options' );
	try {
		foreach ( array( 'remove_category_base', 'wc_remove_category_base' ) as $key ) {
			update_option( 'god_seo_options', array_merge( $old_opt, array( $key => 1 ) ) );
			update_option( 'rewrite_rules', array( 'stale-rule' => 'index.php' ) );
			update_option( 'god_seo_db_version', '2.7.12-old' );
			God_Seo_Installer::maybe_upgrade();
			$rules = get_option( 'rewrite_rules' );
			god_assert( empty( $rules ) || ! isset( $rules['stale-rule'] ), $key . ': stale rules are gone' );
		}
	} finally {
		update_option( 'god_seo_options', $old_opt );
		update_option( 'god_seo_db_version', $old_ver );
		delete_option( 'rewrite_rules' );
	}
} );

/* ---------- 2. Text output ---------- */

god_test( '2713 text: output keeps hamza letters and Persian digits', function () {
	god_assert_same( 'رئیس مسئول ۱۲ عدد', God_Seo_Helper::replace_vars( 'رئیس مسئول ۱۲ عدد' ) );
	god_assert_same( 'مؤسسه أمین ۴٥ خانۀ مرأة', God_Seo_Helper::replace_vars( 'مؤسسه أمین ۴٥ خانۀ مرأة' ) );
} );

god_test( '2713 text: output fixes Arabic yeh and kaf and tidies spaces', function () {
	god_assert_same( 'کیف پول علی', God_Seo_Helper::replace_vars( "  كيف   پول\n علي " ) );
	god_assert_same( "می\u{200C}شود", God_Seo_Helper::replace_vars( "می\u{200C}\u{200C}شود" ), 'a doubled half-space becomes one' );
} );

god_test( '2713 text: keyword matching still ignores hamza and digit differences', function () {
	god_assert_same( 'رییس مسیول 12 عدد', God_Seo_Helper::normalize_persian( 'رئیس مسئول ۱۲ عدد' ) );
	god_assert_same( 1, God_Seo_Helper::count_keyword_matches( 'قیمت ۱۲ عدد مسئول', '12 عدد مسیول' ) );
} );

/* ---------- 3. JSON-LD entities ---------- */

god_test( '2713 schema: post, product and breadcrumb names have no HTML entities', function () {
	$cat = wp_insert_term( 'Cases & Covers', 'category' );
	$id  = wp_insert_post( array( 'post_title' => 'Case & "Cover" &lt;b&gt;', 'post_content' => 'Fish &amp; chips &hellip; body', 'post_status' => 'publish', 'post_category' => array( $cat['term_id'] ) ) );
	update_post_meta( $id, '_god_seo_extra_schemas', wp_json_encode( array( array( 'id' => 'Course' ) ) ) );
	$old_name = get_option( 'blogname' );
	update_option( 'blogname', 'Shop & Co' );
	try {
		god_t_go_to_post( $id );
		$html  = god_t_schema_output();
		$graph = god_t_decode_graph( $html );
		$json  = wp_json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$left  = preg_match_all( '/.{0,30}&(?:#\d+|#x[0-9a-f]+|[a-z]+);/iu', $json, $m ) ? $m[0] : array();
		god_assert_same( array(), $left, 'entities left in JSON-LD' );
		god_assert_contains( 'Case & “Cover” <b>', god_t_find_type( $graph, 'Article' )['headline'] );
		god_assert_same( 'Shop & Co', god_t_find_type( $graph, 'WebSite' )['name'] );
		god_assert_contains( 'Case & “Cover”', god_t_find_type( $graph, 'Course' )['name'] );
		$crumbs = wp_list_pluck( god_t_find_type( $graph, 'BreadcrumbList' )['itemListElement'], 'name' );
		god_assert( in_array( 'Cases & Covers', $crumbs, true ), 'term name decoded in breadcrumbs' );
		god_assert_contains( 'Case & “Cover”', end( $crumbs ) );
		god_assert_not_contains( '<b>', $html, 'decoded text stays escaped inside the script element' );

		$crumb_html = ( new ReflectionClass( 'God_Seo_Local_Seo' ) )->newInstanceWithoutConstructor()->render_breadcrumbs_shortcode();
		god_assert_contains( 'Cases &amp; Covers', $crumb_html, 'visible breadcrumb stays escaped' );
		god_assert_not_contains( '<b>', $crumb_html, 'visible breadcrumb cannot inject HTML' );

		$product = God_Seo_Woocommerce::build_product_schema( get_post( $id ) );
		god_assert_contains( 'Case & “Cover”', $product['name'], 'product name' );
		god_assert_contains( 'Fish & chips', $product['description'], 'product description' );
	} finally {
		update_option( 'blogname', html_entity_decode( $old_name ) );
		god_t_reset_query();
		wp_delete_post( $id, true );
		wp_delete_term( $cat['term_id'], 'category' );
	}
} );

god_test( '2713 schema: category archive nodes have no HTML entities', function () {
	$cat = wp_insert_term( 'Glass & Film', 'category' );
	$id  = wp_insert_post( array( 'post_title' => 'One & Two', 'post_content' => 'x', 'post_status' => 'publish', 'post_category' => array( $cat['term_id'] ) ) );
	try {
		$GLOBALS['wp_query']     = new WP_Query( array( 'cat' => $cat['term_id'] ) );
		$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
		$json = wp_json_encode( god_t_decode_graph( god_t_schema_output() ), JSON_UNESCAPED_UNICODE );
		$left = preg_match_all( '/.{0,30}&(?:#\d+|amp);/iu', $json, $m ) ? $m[0] : array();
		god_assert_same( array(), $left, 'entities left in archive JSON-LD' );
		god_assert_contains( 'Glass & Film', $json );
		god_assert_contains( 'One & Two', $json );
	} finally {
		god_t_reset_query();
		wp_delete_post( $id, true );
		wp_delete_term( $cat['term_id'], 'category' );
	}
} );

/* ---------- 8. Shop archive ---------- */

god_test( '2713 shop: the shop archive uses the SEO title and description of the Shop page', function () {
	$shop = wp_insert_post( array( 'post_title' => 'Shop page', 'post_name' => 'shop', 'post_type' => 'page', 'post_status' => 'publish' ) );
	$prod = array();
	$stub = 'function wc_get_page_id( $p ) { return "shop" === $p ? ' . (int) $shop . ' : -1; }' . "\n" .
		"add_action( 'init', function () { register_post_type( 'product', array( 'public' => true, 'label' => 'Products', 'has_archive' => 'shop', 'rewrite' => array( 'slug' => 'product' ) ) ); }, 5 );\n";
	register_post_type( 'product', array( 'public' => true ) );
	for ( $i = 0; $i < 2; $i++ ) {
		$prod[] = wp_insert_post( array( 'post_title' => 'Shop item ' . $i, 'post_type' => 'product', 'post_status' => 'publish' ) );
	}
	$title = function ( $html ) {
		return preg_match( '#<title>(.*?)</title>#s', $html, $m ) ? html_entity_decode( $m[1] ) : '';
	};
	try {
		god_t_2713_with_mu_plugin( $stub, function () use ( $shop, $title ) {
			god_t_2713_with_options( array( 'posts_per_page' => 1 ), function () use ( $shop, $title ) {
				$plain = god_t_2713_get( '/shop/' );
				god_assert_same( 200, $plain[0] );
				god_assert_contains( 'post-type-archive-product', $plain[2], 'this is the shop archive' );
				god_assert_contains( 'Products', $title( $plain[2] ), 'without SEO data the title stays as before' );
				god_assert_not_contains( '<meta name="description"', $plain[2] );

				update_post_meta( $shop, '_god_seo_title', 'خرید قاب %sep% %sitename%' );
				update_post_meta( $shop, '_god_seo_description', 'توضیح فروشگاه ۱۲ مدل' );
				God_Seo_Speed_Engine::purge_all();
				$r = god_t_2713_get( '/shop/' );
				god_assert_contains( 'خرید قاب', $title( $r[2] ), 'title' );
				god_assert_contains( '<meta name="description" content="توضیح فروشگاه ۱۲ مدل" />', $r[2], 'description' );
				god_assert( 1 === preg_match( '#property="og:title" content="خرید قاب#u', $r[2] ), 'og:title' );
				god_assert_contains( 'property="og:description" content="توضیح فروشگاه ۱۲ مدل"', $r[2], 'og:description' );

				$p2 = god_t_2713_get( '/shop/page/2/' );
				god_assert_contains( 'خرید قاب', $title( $p2[2] ), 'page 2 title' );
				god_assert( $title( $p2[2] ) !== $title( $r[2] ), 'page 2 has its own title' );

				$s = god_t_2713_get( '/shop/?s=item' );
				god_assert_not_contains( 'خرید قاب', $title( $s[2] ), 'product search keeps its own title' );
			} );
		} );
	} finally {
		foreach ( array_merge( $prod, array( $shop ) ) as $id ) {
			wp_delete_post( $id, true );
		}
		unregister_post_type( 'product' );
		delete_option( 'rewrite_rules' );
	}
} );
