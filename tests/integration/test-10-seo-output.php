<?php
/**
 * SEO output: JSON-LD safety, protected content, schema correctness, canonical/robots.
 */

/** Point the main query at a post / page and set up globals like a singular request. */
function god_t_go_to_post( $id ) {
	$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id, 'post_type' => get_post_type( $id ) ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post']         = get_post( $id );
	setup_postdata( $GLOBALS['post'] );
}

function god_t_reset_query() {
	$GLOBALS['wp_query']     = new WP_Query();
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	wp_reset_postdata();
	$_SERVER['REQUEST_URI'] = '/';
}

function god_t_schema_output() {
	return god_capture( function () {
		$schema = new God_Seo_Schema();
		$schema->output_json_ld_graph();
	} );
}

function god_t_head_output() {
	return god_capture( function () {
		$fe = new God_Seo_Frontend();
		$fe->output_head_seo_tags();
	} );
}

/** Save metabox POST data for a post as an administrator. */
function god_t_metabox_save( $post_id, $fields ) {
	god_as_user( 'administrator' );
	$_POST = array_merge( array( 'god_seo_metabox_nonce' => wp_create_nonce( 'god_seo_save_metabox' ) ), wp_slash( $fields ) );
	$mb    = new God_Seo_Metabox();
	$mb->save_metabox_data( $post_id, get_post( $post_id ) );
	$_POST = array();
}

function god_t_decode_graph( $html ) {
	if ( ! preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m ) ) {
		return array();
	}
	$data = json_decode( $m[1], true );
	return isset( $data['@graph'] ) ? $data['@graph'] : array();
}

function god_t_find_type( $graph, $type ) {
	foreach ( $graph as $node ) {
		if ( isset( $node['@type'] ) && $node['@type'] === $type ) {
			return $node;
		}
	}
	return null;
}

god_test( 'F01: custom JSON-LD with a script-closing payload is stored normalized and rendered escaped', function () {
	$payload = '</script><img src=x onerror=alert(1)>';
	$id      = wp_insert_post( array( 'post_title' => 'XSS test', 'post_content' => 'body', 'post_status' => 'publish' ) );
	$raw     = '{ "@type": "Thing", "name": ' . wp_json_encode( $payload ) . ' }';
	god_t_metabox_save( $id, array( 'god_seo_custom_schema' => $raw ) );

	$stored = get_post_meta( $id, '_god_seo_custom_schema', true );
	god_assert( $stored !== $raw, 'raw string must not be stored verbatim' );
	$decoded = json_decode( $stored, true );
	god_assert_same( $payload, $decoded['name'], 'stored value round-trips' );

	god_t_go_to_post( $id );
	$out = god_t_schema_output();
	god_assert_not_contains( '<img src=x', $out, 'payload must not appear raw' );
	god_assert_same( 1, substr_count( strtolower( $out ), '</script' ), 'only our own closing tag' );
	$graph = god_t_decode_graph( $out );
	$thing = god_t_find_type( $graph, 'Thing' );
	god_assert( $thing && $thing['name'] === $payload, 'payload survives as data' );

	god_t_reset_query();
	wp_delete_post( $id, true );
} );

god_test( 'F01: metabox rejects scalar, invalid and oversized custom JSON', function () {
	$id = wp_insert_post( array( 'post_title' => 'JSON validation', 'post_content' => 'x', 'post_status' => 'publish' ) );
	god_t_metabox_save( $id, array( 'god_seo_custom_schema' => '{"@type":"Thing"}' ) );
	$good = get_post_meta( $id, '_god_seo_custom_schema', true );
	god_assert( '' !== $good, 'valid JSON stored' );

	foreach ( array( '"just a string"', '12345', '{not json', '{"@type":"Thing","x":"' . str_repeat( 'a', 25000 ) . '"}' ) as $bad ) {
		god_t_metabox_save( $id, array( 'god_seo_custom_schema' => $bad ) );
		god_assert_same( $good, get_post_meta( $id, '_god_seo_custom_schema', true ), 'rejected: ' . substr( $bad, 0, 20 ) );
	}

	god_t_metabox_save( $id, array( 'god_seo_custom_schema' => '' ) );
	god_assert_same( '', get_post_meta( $id, '_god_seo_custom_schema', true ), 'empty clears' );
	wp_delete_post( $id, true );
} );

god_test( 'F04: llms markdown excludes password-protected posts, pages and their text', function () {
	$prot = wp_insert_post( array( 'post_title' => 'Protected post', 'post_content' => 'PROT-MARKER-POST secret body', 'post_status' => 'publish', 'post_password' => 'pw' ) );
	$page = wp_insert_post( array( 'post_title' => 'Protected page', 'post_type' => 'page', 'post_content' => 'PROT-MARKER-PAGE secret body', 'post_status' => 'publish', 'post_password' => 'pw' ) );
	$open = wp_insert_post( array( 'post_title' => 'Open post', 'post_content' => 'OPEN-MARKER-POST visible body', 'post_status' => 'publish' ) );

	$llms = new God_Seo_Llms_Txt();
	foreach ( array( false, true ) as $full ) {
		$md = $llms->build_llms_markdown( $full );
		god_assert_not_contains( 'PROT-MARKER-POST', $md, 'protected post text (full=' . (int) $full . ')' );
		god_assert_not_contains( 'PROT-MARKER-PAGE', $md, 'protected page text' );
		god_assert_not_contains( 'Protected post', $md, 'protected title excluded' );
		god_assert_contains( 'OPEN-MARKER-POST', $md, 'open post still listed' );
	}

	foreach ( array( $prot, $page, $open ) as $pid ) {
		wp_delete_post( $pid, true );
	}
} );

god_test( 'F04: protected singular outputs no excerpt-based description in head or schema', function () {
	$prot = wp_insert_post( array( 'post_title' => 'Prot head', 'post_content' => 'HEAD-SECRET-MARKER text', 'post_status' => 'publish', 'post_password' => 'pw' ) );
	god_t_go_to_post( $prot );
	$head   = god_t_head_output();
	$schema = god_t_schema_output();
	god_assert_not_contains( 'HEAD-SECRET-MARKER', $head, 'head' );
	god_assert_not_contains( 'HEAD-SECRET-MARKER', $schema, 'schema' );
	god_assert_not_contains( 'name="description"', $head, 'no description tag' );
	god_t_reset_query();
	wp_delete_post( $prot, true );

	$open = wp_insert_post( array( 'post_title' => 'Open head', 'post_content' => 'HEAD-OPEN-MARKER text', 'post_status' => 'publish' ) );
	god_t_go_to_post( $open );
	god_assert_contains( 'HEAD-OPEN-MARKER', god_t_head_output(), 'public post keeps description' );
	god_t_reset_query();
	wp_delete_post( $open, true );
} );

god_test( 'F22: ClaimReview has no reviewRating unless the author supplied one', function () {
	$id = wp_insert_post( array( 'post_title' => 'Claim', 'post_content' => 'c', 'post_status' => 'publish' ) );
	update_post_meta( $id, '_god_seo_schema_type', 'FactCheck' );

	god_t_go_to_post( $id );
	$node = god_t_find_type( god_t_decode_graph( god_t_schema_output() ), 'ClaimReview' );
	god_assert( null !== $node, 'ClaimReview emitted' );
	god_assert( ! isset( $node['reviewRating'] ), 'no fabricated rating' );

	update_post_meta( $id, '_god_seo_claim_rating', '2' );
	$node = god_t_find_type( god_t_decode_graph( god_t_schema_output() ), 'ClaimReview' );
	god_assert_same( 2, $node['reviewRating']['ratingValue'], 'author rating used' );

	god_t_reset_query();
	wp_delete_post( $id, true );
} );

god_test( 'F22: global schema templates produce a node (id/headline mapping)', function () {
	$prev = get_option( 'god_seo_schema_templates', null );
	update_option( 'god_seo_schema_templates', array( array( 'name' => 'Tpl Recipe', 'condition' => 'entire_site', 'schema_type' => 'Recipe' ) ) );
	$id = wp_insert_post( array( 'post_title' => 'Tpl post', 'post_content' => 'c', 'post_status' => 'publish' ) );
	god_t_go_to_post( $id );
	$node = god_t_find_type( god_t_decode_graph( god_t_schema_output() ), 'Recipe' );
	god_assert( null !== $node, 'template Recipe node emitted' );
	god_assert_same( 'Tpl Recipe', $node['name'], 'template name used' );
	god_t_reset_query();
	wp_delete_post( $id, true );
	if ( null === $prev ) {
		delete_option( 'god_seo_schema_templates' );
	} else {
		update_option( 'god_seo_schema_templates', $prev );
	}
} );

god_test( 'F22: local SEO does not publish installer placeholder data', function () {
	$prev = get_option( 'god_seo_local', null );
	update_option(
		'god_seo_local',
		array(
			'business_type' => 'LocalBusiness', 'business_name' => 'Acme', 'email' => get_option( 'admin_email' ),
			'street_address' => '', 'city' => 'تهران', 'province' => 'تهران', 'country' => 'IR',
			'latitude' => '35.6892', 'longitude' => '51.3890', 'price_range' => '$$',
			'opening_days' => 'Saturday,Sunday,Monday,Tuesday,Wednesday,Thursday', 'opens' => '09:00', 'closes' => '18:00',
		)
	);
	$node = God_Seo_Local_Seo::build_organization_node();
	god_assert_same( 'Organization', $node['@type'], 'no real address => plain Organization' );
	foreach ( array( 'address', 'geo', 'openingHoursSpecification', 'priceRange', 'email' ) as $k ) {
		god_assert( ! isset( $node[ $k ] ), $k . ' must be omitted' );
	}
	$meta = god_capture( function () {
		$l = new God_Seo_Local_Seo();
		$l->output_geo_location_meta();
	} );
	god_assert_same( '', trim( $meta ), 'placeholder coordinates not output as geo meta' );

	update_option( 'god_seo_local', array_merge( get_option( 'god_seo_local' ), array( 'street_address' => 'خیابان ولیعصر ۱', 'city' => 'شیراز', 'latitude' => '29.59', 'longitude' => '52.58' ) ) );
	$node = God_Seo_Local_Seo::build_organization_node();
	god_assert_same( 'LocalBusiness', $node['@type'], 'real address => LocalBusiness' );
	god_assert_same( 'شیراز', $node['address']['addressLocality'] );
	god_assert( isset( $node['geo'] ), 'real geo kept' );
	god_assert( ! isset( $node['openingHoursSpecification'] ), 'default hours still omitted' );

	if ( null === $prev ) {
		delete_option( 'god_seo_local' );
	} else {
		update_option( 'god_seo_local', $prev );
	}
} );

god_test( 'F19: posts page canonicalizes to itself, page 2 is self-canonical, tracking params stripped', function () {
	$prev_show  = get_option( 'show_on_front' );
	$prev_posts = get_option( 'page_for_posts' );
	$prev_front = get_option( 'page_on_front' );

	$front = wp_insert_post( array( 'post_title' => 'Front', 'post_type' => 'page', 'post_status' => 'publish' ) );
	$blog  = wp_insert_post( array( 'post_title' => 'Blog', 'post_type' => 'page', 'post_status' => 'publish' ) );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $front );
	update_option( 'page_for_posts', $blog );

	$_SERVER['REQUEST_URI'] = '/?page_id=' . $blog;
	$GLOBALS['wp_query']     = new WP_Query( array( 'page_id' => $blog ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	god_assert( is_home() && ! is_front_page(), 'setup: posts page' );
	$head = god_t_head_output();
	god_assert_contains( 'rel="canonical" href="' . esc_url( get_permalink( $blog ) ) . '"', $head, 'posts page canonical' );

	// Page 2 of the posts page with tracking params.
	$_SERVER['REQUEST_URI']  = wp_parse_url( get_permalink( $blog ), PHP_URL_PATH ) . ( get_option( 'permalink_structure' ) ? 'page/2/?utm_source=x&gclid=abc&keep=1' : '&paged=2&utm_source=x&gclid=abc&keep=1' );
	if ( ! get_option( 'permalink_structure' ) ) {
		$_SERVER['REQUEST_URI'] = '/?page_id=' . $blog . '&paged=2&utm_source=x&gclid=abc&keep=1';
	}
	$GLOBALS['wp_query']     = new WP_Query( array( 'page_id' => $blog, 'paged' => 2 ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$head = god_t_head_output();
	preg_match( '#rel="canonical" href="([^"]+)"#', $head, $m );
	god_assert( ! empty( $m[1] ), 'canonical present on page 2' );
	god_assert_not_contains( 'utm_source', $m[1], 'utm stripped' );
	god_assert_not_contains( 'gclid', $m[1], 'gclid stripped' );
	god_assert( false !== strpos( $m[1], '/page/2' ) || false !== strpos( $m[1], 'paged=2' ), 'page 2 self canonical: ' . $m[1] );

	god_t_reset_query();
	update_option( 'show_on_front', $prev_show ? $prev_show : 'posts' );
	update_option( 'page_for_posts', $prev_posts ? $prev_posts : 0 );
	update_option( 'page_on_front', $prev_front ? $prev_front : 0 );
	wp_delete_post( $front, true );
	wp_delete_post( $blog, true );
} );

god_test( 'F19: multipage post canonical is self for page N; search is noindex; blog_public=0 forces noindex', function () {
	$id = wp_insert_post( array( 'post_title' => 'Multi', 'post_content' => "one<!--nextpage-->two", 'post_status' => 'publish' ) );
	$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $id, 'page' => 2 ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post'] = get_post( $id );
	setup_postdata( $GLOBALS['post'] );
	set_query_var( 'page', 2 );
	preg_match( '#rel="canonical" href="([^"]+)"#', god_t_head_output(), $m );
	god_assert( ! empty( $m[1] ) && $m[1] !== get_permalink( $id ), 'page 2 differs from page 1 canonical: ' . ( isset( $m[1] ) ? $m[1] : '' ) );
	god_assert( false !== strpos( $m[1], '/2' ) || false !== strpos( $m[1], 'page=2' ), 'page 2 self canonical' );

	// Search results.
	$GLOBALS['wp_query'] = new WP_Query( array( 's' => 'anything' ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	god_assert_contains( 'content="noindex', god_t_head_output(), 'search noindex' );

	// Discourage search engines.
	$prev = get_option( 'blog_public' );
	update_option( 'blog_public', '0' );
	god_t_go_to_post( $id );
	god_assert_contains( 'name="robots" content="noindex, nofollow"', god_t_head_output(), 'blog_public=0' );
	update_option( 'blog_public', $prev );
	god_assert_not_contains( 'content="noindex', god_t_head_output(), 'restored => indexable' );

	god_t_reset_query();
	wp_delete_post( $id, true );
} );

god_test( 'F19: author and date archives get canonical URLs', function () {
	$uid = god_make_user( 'author' );
	$GLOBALS['wp_query']     = new WP_Query( array( 'author' => $uid ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	god_assert( is_author(), 'setup: author archive' );
	god_assert_contains( 'rel="canonical" href="' . esc_url( get_author_posts_url( $uid ) ) . '"', god_t_head_output(), 'author canonical' );

	$GLOBALS['wp_query']     = new WP_Query( array( 'year' => 2024, 'monthnum' => 5 ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	god_assert( is_month(), 'setup: month archive' );
	god_assert_contains( 'rel="canonical" href="' . esc_url( get_month_link( 2024, 5 ) ) . '"', god_t_head_output(), 'date canonical' );
	god_t_reset_query();
} );
