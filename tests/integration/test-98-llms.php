<?php
/** LLM export latency, invalidation and public-content boundaries. */

function god_t98_with_options( $fn ) {
	$names = array( 'god_seo_llms', 'blogname', 'blogdescription', 'home' );
	$before = array();
	foreach ( $names as $name ) {
		$before[ $name ] = get_option( $name );
	}
	$cookies = $_COOKIE;
	$_COOKIE = array();
	god_as_user( 0 );
	try {
		$fn();
	} finally {
		foreach ( $before as $name => $value ) {
			false === $value ? delete_option( $name ) : update_option( $name, $value );
		}
		$_COOKIE = $cookies;
		God_Seo_Llms_Txt::invalidate_cache();
	}
}

god_test( 'LLMs: empty-site output always has a clean H1, Markdown link and useful body', function () {
	god_t98_with_options( function () {
		update_option( 'blogname', '' );
		update_option( 'blogdescription', '' );
		update_option( 'god_seo_llms', array( 'enable_llms_txt' => 1, 'enable_llms_full_txt' => 0 ) );
		$empty = function () { return array(); };
		add_filter( 'posts_pre_query', $empty );
		try {
			$body = ( new God_Seo_Llms_Txt() )->build_llms_markdown();
			god_assert( (bool) preg_match( '/^#\s+\S.+$/m', $body ), 'nonempty H1' );
			god_assert( (bool) preg_match( '/\[.+\]\(.+\)/', $body ), 'Markdown link' );
			god_assert( strlen( $body ) >= 50, 'body must not be suspiciously short' );
			god_assert_not_contains( 'llms-full.txt', $body, 'disabled export is not advertised' );
			update_option( 'blogname', "Example\n\n## Unwanted heading" );
			$body = ( new God_Seo_Llms_Txt() )->build_llms_markdown();
			god_assert_not_contains( "\n## Unwanted heading", $body, 'site name stays on one line' );
		} finally {
			remove_filter( 'posts_pre_query', $empty );
		}
	} );
} );

god_test( 'LLMs: anonymous response cache avoids rebuilding both export modes', function () {
	god_t98_with_options( function () {
		God_Seo_Llms_Txt::invalidate_cache();
		$build_queries = 0;
		$counter = function ( $pre ) use ( &$build_queries ) { $build_queries++; return $pre; };
		add_filter( 'posts_pre_query', $counter );
		try {
			$module = new God_Seo_Llms_Txt();
			god_assert( God_Seo_Llms_Txt::can_cache_public_response(), 'anonymous request can cache' );
			foreach ( array( false, true ) as $full ) {
				$first = $module->get_public_markdown( $full );
				$count = $build_queries;
				god_assert( $count > 0, 'cold response builds content' );
				god_assert_same( $first, $module->get_public_markdown( $full ) );
				god_assert_same( $count, $build_queries, 'warm response does not query content again' );
			}
		} finally {
			remove_filter( 'posts_pre_query', $counter );
		}
	} );
} );

god_test( 'LLMs: content, privacy and description edits invalidate summary and full caches', function () {
	god_t98_with_options( function () {
		$title = 'LLM cache fixture ' . wp_generate_uuid4();
		$content = 'LLM98 PUBLIC BODY ' . wp_generate_uuid4();
		$description = 'LLM98 UPDATED DESCRIPTION ' . wp_generate_uuid4();
		$id = wp_insert_post( array( 'post_title' => $title, 'post_content' => $content, 'post_status' => 'publish' ) );
		$module = new God_Seo_Llms_Txt();
		try {
			foreach ( array( false, true ) as $full ) {
				god_assert_contains( $title, $module->get_public_markdown( $full ) );
			}
			update_post_meta( $id, '_god_seo_description', $description );
			foreach ( array( false, true ) as $full ) {
				god_assert_contains( $description, $module->get_public_markdown( $full ), 'description invalidates' );
			}
			wp_update_post( array( 'ID' => $id, 'post_password' => 'private-now' ) );
			foreach ( array( false, true ) as $full ) {
				$body = $module->get_public_markdown( $full );
				god_assert_not_contains( $title, $body, 'protected title must leave cached exports' );
				god_assert_not_contains( $description, $body, 'protected description must leave cached exports' );
				god_assert_not_contains( $content, $body, 'protected body must leave cached exports' );
			}
			wp_update_post( array( 'ID' => $id, 'post_password' => '', 'post_status' => 'draft' ) );
			god_assert_not_contains( $title, $module->get_public_markdown( true ), 'draft is excluded' );
			update_option( 'god_seo_llms', array( 'site_summary' => 'LLM98 NEW SUMMARY' ) );
			god_assert_contains( 'LLM98 NEW SUMMARY', $module->get_public_markdown(), 'settings invalidate' );
		} finally {
			wp_delete_post( $id, true );
		}
	} );
} );

god_test( 'LLMs: personalized requests and custom content policies bypass shared caches', function () {
	god_t98_with_options( function () {
		$title = 'LLM98 policy fixture ' . wp_generate_uuid4();
		$id = wp_insert_post( array( 'post_title' => $title, 'post_content' => 'LLM98 POLICY BODY', 'post_status' => 'publish' ) );
		$module = new God_Seo_Llms_Txt();
		try {
			god_assert_contains( $title, $module->get_public_markdown() );
			$policy = function ( $ok, $post ) use ( $id ) { return $post->ID === $id ? false : $ok; };
			add_filter( 'god_seo_post_is_publicly_readable', $policy, 0, 2 );
			try {
				god_assert_same( false, God_Seo_Llms_Txt::can_cache_public_response(), 'priority-zero policy is detected' );
				god_assert_not_contains( $title, $module->get_public_markdown(), 'cached public content must not bypass a new policy' );
			} finally {
				remove_filter( 'god_seo_post_is_publicly_readable', $policy, 0 );
			}
			$_COOKIE['example_session'] = 'visitor';
			god_assert_same( false, God_Seo_Llms_Txt::can_cache_public_response(), 'visitor cookie disables cache' );
			$_COOKIE = array();
			god_as_user( 'administrator' );
			god_assert_same( false, God_Seo_Llms_Txt::can_cache_public_response(), 'admin requests do not seed a public cache' );
		} finally {
			wp_delete_post( $id, true );
		}
	} );
} );

god_test( 'LLMs: root routes retain the WordPress policy lifecycle without catching nested paths', function () {
	god_t98_with_options( function () {
		$module = new God_Seo_Llms_Txt();
		god_assert_same( false, has_action( 'parse_request', array( $module, 'maybe_render_llms_txt' ) ), 'do not exit before wp policies run' );
		god_assert_same( 1, has_action( 'template_redirect', array( $module, 'maybe_render_llms_txt' ) ) );
		god_assert_same( 'summary', God_Seo_Llms_Txt::mode_from_uri( '/llms.txt?check=1' ) );
		god_assert_same( 'full', God_Seo_Llms_Txt::mode_from_uri( '/llms-full.txt' ) );
		god_assert_same( '', God_Seo_Llms_Txt::mode_from_uri( '/article/llms.txt' ) );
		update_option( 'home', 'https://example.test/store' );
		god_assert_same( 'summary', God_Seo_Llms_Txt::mode_from_uri( '/store/llms.txt' ) );
		god_assert_same( '', God_Seo_Llms_Txt::mode_from_uri( '/llms.txt' ) );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
		try {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_SERVER['REQUEST_URI'] = '/store/llms.txt';
			god_assert_same( '', god_capture( array( $module, 'maybe_render_llms_txt' ) ), 'non-GET/HEAD requests are not intercepted' );
		} finally {
			if ( null === $method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $method;
			}
			if ( null === $uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $uri;
			}
		}
	} );
} );

god_test( 'LLMs: a visibility policy installed on wp still protects cached content', function () {
	god_t98_with_options( function () {
		$title = 'LLM98 late policy ' . wp_generate_uuid4();
		$id = wp_insert_post( array( 'post_title' => $title, 'post_content' => 'LLM98 LATE BODY', 'post_status' => 'publish' ) );
		$module = new God_Seo_Llms_Txt();
		$policy = function ( $ok, $post ) use ( $id ) { return $post->ID === $id ? false : $ok; };
		$install = function () use ( $policy ) { add_filter( 'god_seo_post_is_publicly_readable', $policy, 10, 2 ); };
		try {
			god_assert_contains( $title, $module->get_public_markdown(), 'public response is cached before the policy exists' );
			add_action( 'wp', $install );
			do_action( 'wp', $GLOBALS['wp'] );
			god_assert_same( false, God_Seo_Llms_Txt::can_cache_public_response(), 'late custom policy bypasses shared body cache' );
			god_assert_not_contains( $title, $module->get_public_markdown(), 'wp-installed policy excludes formerly cached title' );
		} finally {
			remove_action( 'wp', $install );
			remove_filter( 'god_seo_post_is_publicly_readable', $policy, 10 );
			wp_delete_post( $id, true );
		}
	} );
} );

god_test( 'LLMs: disabled summary is not advertised in page discovery', function () {
	god_t98_with_options( function () {
		update_option( 'god_seo_llms', array( 'enable_llms_txt' => 0 ) );
		$module = new God_Seo_Llms_Txt();
		god_assert_not_contains( 'rel="llms-txt"', god_capture( array( $module, 'output_geo_citation_meta' ) ) );
		update_option( 'god_seo_llms', array( 'enable_llms_txt' => 1 ) );
		god_assert_contains( 'rel="llms-txt"', god_capture( array( $module, 'output_geo_citation_meta' ) ) );
	} );
} );
