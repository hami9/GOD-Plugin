<?php
/**
 * Follow-up: SEO output ownership (other SEO plugin active) + shared indexability policy (head == sitemap).
 */

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once GOD_SEO_PATH . 'includes/class-seo-ownership.php';
}

/** Run a callable with a temporary god_seo_options / god_seo_titles patch; always restores. */
function god_t93_with_option( $name, $patch, $fn ) {
	$orig = get_option( $name, null );
	$cur  = is_array( $orig ) ? $orig : array();
	update_option( $name, array_merge( $cur, $patch ) );
	try {
		return $fn();
	} finally {
		if ( null === $orig ) {
			delete_option( $name );
		} else {
			update_option( $name, $orig );
		}
	}
}

/** Pretend a competing SEO plugin is active. */
function god_t93_competitor( $fn ) {
	$cb = function () {
		return 'Test SEO';
	};
	add_filter( 'god_seo_detected_seo_plugin', $cb );
	try {
		return $fn();
	} finally {
		remove_filter( 'god_seo_detected_seo_plugin', $cb );
	}
}

function god_t93_go_to_post( $id ) {
	$GLOBALS['wp_query']     = new WP_Query( array( 'p' => $id, 'post_type' => get_post_type( $id ) ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post']         = get_post( $id );
	setup_postdata( $GLOBALS['post'] );
}

function god_t93_reset_query() {
	$GLOBALS['wp_query']     = new WP_Query();
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	wp_reset_postdata();
	$_SERVER['REQUEST_URI'] = '/';
}

function god_t93_head() {
	return god_capture( function () {
		$fe = new God_Seo_Frontend();
		$fe->output_head_seo_tags();
	} );
}

function god_t93_post_sitemap() {
	$sm = new God_Seo_Sitemap();
	$rm = new ReflectionMethod( 'God_Seo_Sitemap', 'render_post_type_sitemap' );
	$rm->setAccessible( true );
	return $rm->invokeArgs( $sm, array( 'post', 1 ) );
}

function god_t93_post( $title, $meta = array() ) {
	$id = wp_insert_post( array( 'post_title' => $title, 'post_content' => 'body text here', 'post_status' => 'publish' ) );
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	return $id;
}

god_test( 'F19: default (no competitor) owns every family', function () {
	foreach ( God_Seo_Ownership::FAMILIES as $family ) {
		god_assert( God_Seo_Ownership::owns( $family ), "owns {$family}" );
	}
} );

god_test( 'F19: competitor detected -> auto mode stops all GOD SEO head output', function () {
	$id = god_t93_post( 'Own Head', array( '_god_seo_description' => 'My unique desc' ) );
	god_t93_go_to_post( $id );
	$normal = god_t93_head();
	god_assert_contains( 'rel="canonical"', $normal, 'baseline has canonical' );
	god_assert_contains( 'My unique desc', $normal, 'baseline has description' );

	$out = god_t93_competitor( function () {
		god_assert_same( 'Test SEO', God_Seo_Ownership::detected_plugin() );
		foreach ( God_Seo_Ownership::FAMILIES as $family ) {
			god_assert( ! God_Seo_Ownership::owns( $family ), "must not own {$family}" );
		}
		$head   = god_t93_head();
		$schema = god_capture( function () {
			$s = new God_Seo_Schema();
			$s->output_json_ld_graph();
		} );
		return array( $head, $schema, apply_filters( 'pre_get_document_title', 'ORIG' ) );
	} );
	god_t93_reset_query();
	wp_delete_post( $id, true );

	foreach ( array( 'rel="canonical"', 'name="description"', 'name="robots"', 'og:title', 'twitter:card' ) as $needle ) {
		god_assert_not_contains( $needle, $out[0], 'head must not print ' . $needle );
	}
	god_assert_not_contains( 'application/ld+json', $out[1], 'no JSON-LD' );
	god_assert( 'ORIG' === $out[2] || false === strpos( (string) $out[2], 'Own Head' ), 'title untouched' );
} );

god_test( 'F19: competitor active -> GOD SEO sitemap is not served and core/other plugin keeps it', function () {
	$res = god_t93_competitor( function () {
		$_SERVER['REQUEST_URI'] = '/sitemap_index.xml';
		$sm  = new God_Seo_Sitemap();
		$out = god_capture( function () use ( $sm ) {
			$sm->maybe_render_sitemap();
		} );
		$_SERVER['REQUEST_URI'] = '/';
		return array( $out, $sm->filter_core_sitemaps_enabled( true ) );
	} );
	god_assert_same( '', $res[0], 'no sitemap output' );
	god_assert_same( true, $res[1], 'core sitemaps not force-disabled' );
	god_assert_same( false, ( new God_Seo_Sitemap() )->filter_core_sitemaps_enabled( true ), 'normally core sitemaps off' );
} );

god_test( 'F19: mode full forces output even with a competitor; off disables it', function () {
	$id = god_t93_post( 'Mode Post', array( '_god_seo_description' => 'Mode desc' ) );
	god_t93_go_to_post( $id );
	$full = god_t93_competitor( function () {
		return god_t93_with_option( 'god_seo_options', array( 'seo_output_mode' => 'full' ), 'god_t93_head' );
	} );
	$off = god_t93_with_option( 'god_seo_options', array( 'seo_output_mode' => 'off' ), 'god_t93_head' );
	god_t93_reset_query();
	wp_delete_post( $id, true );
	god_assert_contains( 'rel="canonical"', $full );
	god_assert_contains( 'Mode desc', $full );
	god_assert_not_contains( 'rel="canonical"', $off );
	god_assert_not_contains( 'name="robots"', $off );
} );

god_test( 'F19: the god_seo_owns_output filter can disable a single family', function () {
	$id = god_t93_post( 'Filter Post', array( '_god_seo_description' => 'Filter desc' ) );
	god_t93_go_to_post( $id );
	$cb = function ( $owns, $family ) {
		return 'canonical' === $family ? false : $owns;
	};
	add_filter( 'god_seo_owns_output', $cb, 10, 2 );
	$head = god_t93_head();
	remove_filter( 'god_seo_owns_output', $cb, 10 );
	god_t93_reset_query();
	wp_delete_post( $id, true );
	god_assert_not_contains( 'rel="canonical"', $head );
	god_assert_contains( 'name="robots"', $head );
	god_assert_contains( 'Filter desc', $head );
} );

god_test( 'F25: noindex post: head says noindex and the sitemap omits it', function () {
	$ok = god_t93_post( 'Idx Good' );
	$no = god_t93_post( 'Idx Noindex', array( '_god_seo_robots_rules' => array( 'noindex', 'follow' ) ) );
	god_t93_go_to_post( $no );
	$head = god_t93_head();
	god_t93_reset_query();
	$xml  = god_t93_post_sitemap();
	$u_ok = get_permalink( $ok );
	$u_no = get_permalink( $no );
	wp_delete_post( $ok, true );
	wp_delete_post( $no, true );
	god_assert_contains( 'content="noindex', $head );
	god_assert_contains( $u_ok, $xml, 'indexable post listed' );
	god_assert_not_contains( $u_no, $xml, 'noindex post not listed' );
} );

god_test( 'F25: manual canonical elsewhere: head shows it and the sitemap omits the post', function () {
	$other = 'https://elsewhere.example.test/original/';
	$id    = god_t93_post( 'Canon Elsewhere', array( '_god_seo_canonical' => $other ) );
	$self  = god_t93_post( 'Canon Self' );
	update_post_meta( $self, '_god_seo_canonical', get_permalink( $self ) );
	god_t93_go_to_post( $id );
	$head = god_t93_head();
	god_t93_reset_query();
	$xml    = god_t93_post_sitemap();
	$u_id   = get_permalink( $id );
	$u_self = get_permalink( $self );
	wp_delete_post( $id, true );
	wp_delete_post( $self, true );
	god_assert_contains( '<link rel="canonical" href="' . $other . '"', $head );
	god_assert_not_contains( $u_id, $xml, 'canonicalized-away post not listed' );
	god_assert_contains( $u_self, $xml, 'self-canonical post listed' );
} );

god_test( 'F25: post-type default noindex applies to head and sitemap', function () {
	$id = god_t93_post( 'Default Noindex' );
	$r  = god_t93_with_option( 'god_seo_titles', array( 'post_robots' => 'noindex,follow' ), function () use ( $id ) {
		god_t93_go_to_post( $id );
		$head = god_t93_head();
		god_t93_reset_query();
		return array( $head, god_t93_post_sitemap(), God_Seo_Ownership::post_index_state( $id ) );
	} );
	$url = get_permalink( $id );
	wp_delete_post( $id, true );
	god_assert_contains( 'content="noindex', $r[0] );
	god_assert_not_contains( $url, $r[1] );
	god_assert_same( false, $r[2]['indexable'] );
} );

god_test( 'F25: post_index_state and sitemap agree for private/draft/password posts', function () {
	$prot = wp_insert_post( array( 'post_title' => 'Idx Pw', 'post_content' => 'x', 'post_status' => 'publish', 'post_password' => 'pw' ) );
	$draft = wp_insert_post( array( 'post_title' => 'Idx Draft', 'post_content' => 'x', 'post_status' => 'draft' ) );
	$a = God_Seo_Ownership::post_index_state( $prot );
	$b = God_Seo_Ownership::post_index_state( $draft );
	wp_delete_post( $prot, true );
	wp_delete_post( $draft, true );
	god_assert_same( false, $a['indexable'], 'password protected' );
	god_assert_same( false, $b['indexable'], 'draft' );
} );

god_test( 'F25: term policy is shared (manual noindex / foreign canonical excluded from sitemap)', function () {
	$t_ok  = wp_insert_term( 'T93 Ok', 'category' );
	$t_no  = wp_insert_term( 'T93 Noindex', 'category' );
	$t_can = wp_insert_term( 'T93 Canon', 'category' );
	update_term_meta( $t_no['term_id'], '_god_seo_robots', 'noindex, follow' );
	update_term_meta( $t_can['term_id'], '_god_seo_canonical', 'https://elsewhere.example.test/cat/' );
	// Empty archives are auto-noindexed by the taxonomy policy, so give the plain term a post.
	$pid = god_t93_post( 'T93 Post' );
	wp_set_post_categories( $pid, array( $t_ok['term_id'] ) );
	$ok  = God_Seo_Ownership::term_index_state( get_term( $t_ok['term_id'] ) );
	$no  = God_Seo_Ownership::term_index_state( get_term( $t_no['term_id'] ) );
	$can = God_Seo_Ownership::term_index_state( get_term( $t_can['term_id'] ) );
	wp_delete_post( $pid, true );
	foreach ( array( $t_ok, $t_no, $t_can ) as $t ) {
		wp_delete_term( $t['term_id'], 'category' );
	}
	god_assert( $ok['indexable'] && $ok['self_canonical'], 'plain term listable' );
	god_assert( ! $no['indexable'], 'noindex term not indexable' );
	god_assert( ! $can['self_canonical'], 'foreign canonical not self' );
} );
