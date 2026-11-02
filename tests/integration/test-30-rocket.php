<?php
/**
 * GOD Rocket (speed/cache) module: F06, F08, F10-F14, F22 (installer), F23, F29.
 */

/** Build a speed engine with overridden saved settings (read once by the constructor). */
function god_rocket_engine( $overrides = array() ) {
	$cb = function () use ( $overrides ) {
		return $overrides;
	};
	add_filter( 'pre_option_god_seo_speed', $cb );
	$engine = new God_Seo_Speed_Engine();
	remove_filter( 'pre_option_god_seo_speed', $cb );
	return $engine;
}

/** Call a private/protected method. */
function god_rocket_call( $class, $method, $args = array(), $object = null ) {
	$m = new ReflectionMethod( $class, $method );
	$m->setAccessible( true );
	return $m->invokeArgs( $object, $args );
}

const GOD_ROCKET_HOOK = 'god_rocket_scheduled_db_cleanup';

god_test( 'F06: fresh defaults have DB cleanup off and no scheduled event', function () {
	$had = get_option( 'god_seo_speed', '__none__' );
	delete_option( 'god_seo_speed' );
	wp_clear_scheduled_hook( GOD_ROCKET_HOOK );

	god_assert_same( 'none', God_Seo_Speed_Engine::get_settings()['schedule_db_cleanup'], 'default none' );
	god_rocket_engine( array() );
	God_Seo_Speed_Engine::reconcile_cleanup_schedule();
	god_assert( ! wp_next_scheduled( GOD_ROCKET_HOOK ), 'no cleanup event on fresh defaults' );

	if ( '__none__' !== $had ) {
		update_option( 'god_seo_speed', $had );
	}
} );

god_test( 'F06: weekly schedules cleanup, daily reschedules, none clears it', function () {
	$had = get_option( 'god_seo_speed', '__none__' );
	update_option( 'god_seo_speed', array( 'schedule_db_cleanup' => 'none' ) );
	wp_clear_scheduled_hook( GOD_ROCKET_HOOK );
	god_rocket_engine( array() ); // Registers the update_option hooks.

	update_option( 'god_seo_speed', array( 'schedule_db_cleanup' => 'weekly' ) );
	$ev = wp_get_scheduled_event( GOD_ROCKET_HOOK );
	god_assert( $ev && 'weekly' === $ev->schedule, 'weekly scheduled' );

	update_option( 'god_seo_speed', array( 'schedule_db_cleanup' => 'daily' ) );
	$ev = wp_get_scheduled_event( GOD_ROCKET_HOOK );
	god_assert( $ev && 'daily' === $ev->schedule, 'rescheduled to daily' );

	update_option( 'god_seo_speed', array( 'schedule_db_cleanup' => 'none' ) );
	god_assert( ! wp_next_scheduled( GOD_ROCKET_HOOK ), 'none clears the event' );

	// Cheap init reconcile also fixes drift.
	wp_schedule_event( time() + 60, 'daily', GOD_ROCKET_HOOK );
	God_Seo_Speed_Engine::reconcile_cleanup_schedule();
	god_assert( ! wp_next_scheduled( GOD_ROCKET_HOOK ), 'reconcile clears a stray event when setting is none' );

	if ( '__none__' === $had ) {
		delete_option( 'god_seo_speed' );
	} else {
		update_option( 'god_seo_speed', $had );
	}
	God_Seo_Speed_Engine::reconcile_cleanup_schedule();
} );

god_test( 'F06: deactivate clears the cleanup event', function () {
	wp_clear_scheduled_hook( GOD_ROCKET_HOOK );
	wp_schedule_event( time() + 3600, 'weekly', GOD_ROCKET_HOOK );
	god_assert( wp_next_scheduled( GOD_ROCKET_HOOK ), 'precondition' );
	God_Seo_Installer::deactivate();
	god_assert( ! wp_next_scheduled( GOD_ROCKET_HOOK ), 'cleared by deactivate' );
	if ( class_exists( 'God_Seo_Growth_Loader' ) ) {
		God_Seo_Growth_Loader::schedule_events(); // Restore what deactivate() removed.
	}
} );

god_test( 'F06: optimize_database honours the retention window and reports per-category results', function () {
	global $wpdb;
	$old = wp_insert_post( array( 'post_title' => 'god old trash', 'post_status' => 'publish' ) );
	$new = wp_insert_post( array( 'post_title' => 'god new trash', 'post_status' => 'publish' ) );
	wp_trash_post( $old );
	wp_trash_post( $new );
	$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ), array( 'ID' => $old ) );
	clean_post_cache( $old );

	$res = God_Seo_Speed_Engine::optimize_database();
	god_assert( isset( $res['errors'] ) && is_array( $res['errors'] ), 'errors list returned' );
	god_assert_same( array(), $res['errors'], 'no db errors: ' . implode( '|', $res['errors'] ) );
	god_assert( true === $res['success'], 'success' );
	foreach ( array( 'revisions', 'autodrafts', 'trashed', 'comments', 'orphan_meta', 'transients', 'total' ) as $k ) {
		god_assert( isset( $res[ $k ] ), 'count ' . $k );
	}
	god_assert( null === get_post( $old ), 'trash older than retention removed' );
	god_assert( null !== get_post( $new ), 'recently trashed post kept' );
	wp_delete_post( $new, true );
} );

god_test( 'F08: DONOTCACHEPAGE, Set-Cookie, private/no-store/no-cache and non-200 are not cacheable', function () {
	god_assert( true === God_Seo_Speed_Engine::response_allows_cache( 200, array( 'Content-Type: text/html' ), false ), 'plain 200 cacheable' );
	god_assert( true === God_Seo_Speed_Engine::response_allows_cache( 200, array( 'Cache-Control: public, max-age=60' ), false ), 'public ok' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 200, array(), true ), 'DONOTCACHEPAGE' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 200, array( 'Set-Cookie: a=b; path=/' ), false ), 'Set-Cookie' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 200, array( 'Cache-Control: private, max-age=0' ), false ), 'private' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 200, array( 'cache-control: no-store' ), false ), 'no-store' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 200, array( 'Cache-Control: no-cache, must-revalidate' ), false ), 'no-cache' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 404, array(), false ), '404' );
	god_assert( false === God_Seo_Speed_Engine::response_allows_cache( 302, array(), false ), '302' );
} );

god_test( 'F08/F10: cache dir is protected, writes are atomic, per-user path is non-guessable, purge is targeted', function () {
	$base  = God_Seo_Speed_Engine::cache_base_dir();
	$parts = array( 'host' => 'godtest.example', 'path' => '/foo/', 'device' => 'desktop' );
	$other = array( 'host' => 'godtest.example', 'path' => '/bar/', 'device' => 'desktop' );

	$guest = God_Seo_Speed_Engine::cache_file_for_parts( $parts );
	$user  = God_Seo_Speed_Engine::cache_file_for_parts( $parts, 7 );
	$keep  = God_Seo_Speed_Engine::cache_file_for_parts( $other );
	$lang  = God_Seo_Speed_Engine::cache_file_for_parts( $parts + array( 'lang' => 'fa' ) );
	god_assert( $guest !== $lang, 'extra key parts vary the file' );
	god_assert_contains( '/users/', $user, 'user files live in users/' );
	god_assert( 1 === preg_match( '#/users/[0-9a-f]{32}/#', $user ), 'user dir is a salted hash' );
	god_assert_not_contains( '-u7', $user );

	$html = "<html>\n" . str_repeat( 'x', 300 ) . "\n</html>";
	foreach ( array( $guest, $user, $keep, $lang ) as $f ) {
		god_assert( true === god_rocket_call( 'God_Seo_Speed_Engine', 'write_cache_file', array( $f, $html ) ), 'write ' . basename( $f ) );
		god_assert_same( $html, file_get_contents( $f ), 'content' );
	}
	god_assert_same( array(), array_merge( glob( $base . '.*.tmp' ), glob( $base . 'users/*/.*.tmp' ) ), 'no leftover temp files' );
	foreach ( array( $base, $base . 'users/', dirname( $user ) . '/' ) as $d ) {
		god_assert( file_exists( $d . 'index.php' ), 'index.php in ' . $d );
		god_assert_contains( 'Require all denied', (string) file_get_contents( $d . '.htaccess' ), '.htaccess in ' . $d );
	}

	// Missing / partial files are treated as a miss.
	god_assert( null === god_rocket_call( 'God_Seo_Speed_Engine', 'read_cache_file', array( $base . 'nope.html', 3600 ) ), 'missing -> null' );
	file_put_contents( $base . 'godtest-partial.html', '<html><body>cut' );
	god_assert( null === god_rocket_call( 'God_Seo_Speed_Engine', 'read_cache_file', array( $base . 'godtest-partial.html', 3600 ) ), 'partial -> null' );
	@unlink( $base . 'godtest-partial.html' );
	god_assert_same( $html, god_rocket_call( 'God_Seo_Speed_Engine', 'read_cache_file', array( $guest, 3600 ) ), 'complete file read' );

	$n = God_Seo_Speed_Engine::purge_urls( array( 'http://godtest.example/foo/' ) );
	god_assert( $n >= 3, "purge removed guest, user and variant copies (got $n)" );
	god_assert( ! file_exists( $guest ) && ! file_exists( $user ) && ! file_exists( $lang ), 'targeted files gone' );
	god_assert( file_exists( $keep ), 'other URL untouched' );
	@unlink( $keep );
} );

god_test( 'F10: purge hooks exist and save purge does not flush the object cache', function () {
	$engine = god_rocket_engine( array() );
	foreach ( array( 'deleted_post', 'edited_term', 'delete_term', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock' ) as $hook ) {
		god_assert( false !== has_action( $hook, array( $engine, 'on_stock_change_purge' ) ) || has_action( $hook ), 'hook registered: ' . $hook );
	}
	wp_cache_set( 'god_rocket_marker', 'alive', 'god_rocket_test' );
	$id = wp_insert_post( array( 'post_title' => 'god purge post', 'post_status' => 'publish' ) );
	$engine->on_content_change_purge( $id );
	god_assert_same( 'alive', wp_cache_get( 'god_rocket_marker', 'god_rocket_test' ), 'wp_cache_flush not called' );
	wp_delete_post( $id, true );
} );

god_test( 'F12: async CSS keeps media/integrity/crossorigin/id and has a noscript fallback', function () {
	$engine = god_rocket_engine( array() );
	$tag    = '<link rel="stylesheet" id="theme-css" href="https://cdn.example.com/a.css" media="screen and (min-width:600px)" integrity="sha384-abc" crossorigin="anonymous" referrerpolicy="no-referrer" data-x="1" />';
	$out    = $engine->apply_async_css_delivery( '<head>' . $tag . '</head>' );
	foreach ( array( 'media="screen and (min-width:600px)"', 'integrity="sha384-abc"', 'crossorigin="anonymous"', 'referrerpolicy="no-referrer"', 'id="theme-css"', 'data-x="1"', 'rel="preload"', 'as="style"', 'onload=' ) as $needle ) {
		god_assert_contains( $needle, $out );
	}
	god_assert_contains( '<noscript>' . $tag . '</noscript>', $out, 'original in noscript' );
	god_assert_same( 2, substr_count( $out, 'media="screen' ), 'media once in preload, once in noscript (no duplicates)' );
	god_assert_same( 1, substr_count( $out, 'rel="preload"' ), 'single preload link' );

	// Already-async / print / non-stylesheet links are untouched.
	$print = '<link rel="stylesheet" href="/p.css" media="print">';
	god_assert_same( $print, $engine->apply_async_css_delivery( $print ) );
	$icon = '<link rel="icon" href="/f.ico">';
	god_assert_same( $icon, $engine->apply_async_css_delivery( $icon ) );
} );

god_test( 'F13: defer honors exclude_defer_js and skips async/defer/module/jQuery', function () {
	$engine = god_rocket_engine( array( 'exclude_defer_js' => "analytics.js\nvendor/keep" ) );
	$html   = implode(
		"\n",
		array(
			'<script src="https://x.test/a.js"></script>',
			'<script src="https://x.test/analytics.js"></script>',
			'<script src="https://x.test/vendor/keep/b.js"></script>',
			'<script async src="https://x.test/c.js"></script>',
			'<script src="https://x.test/d.js" defer></script>',
			'<script type="module" src="https://x.test/e.js"></script>',
			'<script src="https://x.test/wp-includes/js/jquery/jquery.min.js?ver=3.7"></script>',
			'<script src="https://x.test/wp-includes/js/jquery/jquery.js"></script>',
			'<script data-src="x" src="https://x.test/f.js" data-defer="1"></script>',
		)
	);
	$out = $engine->apply_defer_js( $html );
	god_assert_contains( '<script src="https://x.test/a.js" defer></script>', $out, 'plain script deferred' );
	god_assert_contains( '<script src="https://x.test/analytics.js"></script>', $out, 'excluded by setting' );
	god_assert_contains( '<script src="https://x.test/vendor/keep/b.js"></script>', $out, 'excluded by path' );
	god_assert_contains( '<script async src="https://x.test/c.js"></script>', $out );
	god_assert_same( 1, substr_count( $out, 'd.js" defer>' ), 'no duplicate defer' );
	god_assert_contains( '<script type="module" src="https://x.test/e.js"></script>', $out );
	god_assert_contains( 'jquery.min.js?ver=3.7"></script>', $out, 'jquery core untouched' );
	god_assert_contains( 'jquery/jquery.js"></script>', $out, 'jquery core untouched' );
	god_assert_contains( 'f.js" data-defer="1" defer>', $out, 'data-defer is not the defer attribute' );
} );

god_test( 'F13: strip_ver_query_arg is off by default and only strips when enabled', function () {
	$off = god_rocket_engine( array() );
	add_filter( 'pre_option_god_seo_speed', '__return_empty_array' );
	god_assert_same( 0, (int) God_Seo_Speed_Engine::get_settings()['remove_query_strings'], 'default off' );
	remove_filter( 'pre_option_god_seo_speed', '__return_empty_array' );
	god_assert_same( 'https://x.test/a.js?ver=1.2', $off->strip_ver_query_arg( 'https://x.test/a.js?ver=1.2' ), 'untouched when off' );
	$on = god_rocket_engine( array( 'remove_query_strings' => 1 ) );
	god_assert_same( 'https://x.test/a.js', $on->strip_ver_query_arg( 'https://x.test/a.js?ver=1.2' ), 'stripped when on' );
} );

god_test( 'F13: minify leaves <pre>, <textarea>, <script> and <style> content untouched', function () {
	$engine = god_rocket_engine( array() );
	$pre    = "<pre>\n  x   y\n\n\n    <b>z</b>   \n</pre>";
	$ta     = "<textarea>\n   keep    this\n\n\n   </textarea>";
	$js     = "<script>var s = '<!-- not a comment -->';\n\n\n   var t = 1;   </script>";
	$css    = "<style>a   {  color : red;  }\n\n\n   b{margin:0}</style>";
	$html   = "<div>a</div>\n\n   <div>b</div>\n   " . $pre . "\n   " . $ta . "\n   " . $js . "\n   " . $css . "\n<!-- drop me --><div>c</div>";
	$out    = $engine->minify_html_document( $html );
	foreach ( array( $pre, $ta, $js, $css ) as $block ) {
		god_assert_contains( $block, $out, 'protected block intact' );
	}
	god_assert_not_contains( 'drop me', $out, 'ordinary comment removed' );
	god_assert_contains( '</div> <div>b</div>', $out, 'whitespace between tags collapsed' );
	god_assert_not_contains( 'GODRKEEP', $out, 'no placeholder leaked' );
} );

god_test( 'F11: images are never given invented 800x450 dimensions; no duplicate attributes', function () {
	$engine = god_rocket_engine( array() );
	$out    = $engine->optimize_content_media_and_lcp( '<p><img src="https://example.com/a.jpg" alt="a"><img src="https://example.com/b.jpg" alt="b"></p>' );
	god_assert_not_contains( '800', $out );
	god_assert_not_contains( '450', $out );
	god_assert_not_contains( 'width=', $out, 'no dimensions invented' );

	$out = $engine->optimize_content_media_and_lcp( '<img width="100" src="https://example.com/c.jpg">' );
	god_assert_same( 1, substr_count( $out, 'width=' ), 'width not duplicated' );
	god_assert_not_contains( 'height=', $out, 'no height invented next to a real width' );

	// Real attachment metadata is used when available.
	$att = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'god rocket img', 'post_status' => 'inherit' ), 'god-rocket-test.jpg' );
	wp_update_attachment_metadata( $att, array( 'width' => 640, 'height' => 480, 'file' => 'god-rocket-test.jpg', 'sizes' => array() ) );
	$url = trailingslashit( wp_upload_dir()['baseurl'] ) . 'god-rocket-test.jpg';
	$out = $engine->optimize_content_media_and_lcp( '<img class="wp-image-' . $att . '" src="' . $url . '">' );
	god_assert_contains( 'width="640" height="480"', $out, 'real attachment dimensions' );
	wp_delete_attachment( $att, true );
} );

god_test( 'F11: Image SEO preserves intentional empty alt and only adds a missing alt', function () {
	$seo = new God_Seo_Image_Seo();
	$out = $seo->inject_missing_image_attributes( '<p><img src="https://example.com/deco.png" alt=""></p>' );
	god_assert_contains( 'alt=""', $out, 'empty alt preserved' );
	god_assert_same( 1, substr_count( $out, 'alt=' ), 'no second alt' );
	$out = $seo->inject_missing_image_attributes( '<p><img src="https://example.com/some-photo.png"></p>' );
	god_assert_contains( 'alt="', $out, 'missing alt added' );
	$out = $seo->inject_missing_image_attributes( '<img src="https://example.com/x.png" alt="Mine">' );
	god_assert_contains( 'alt="Mine"', $out, 'authored alt kept' );
} );

god_test( 'F14: speculation rules are script-safe, exclude query URLs and follow configured eagerness', function () {
	god_as_user( 0 );
	$engine = god_rocket_engine( array( 'speculation_eagerness' => 'conservative' ) );
	$out    = god_capture( array( $engine, 'output_speculation_rules' ) );
	god_assert_contains( '<script type="speculationrules">', $out );
	god_assert( 1 === preg_match( '#<script type="speculationrules">(.*)</script>#s', $out, $m ), 'script tag' );
	god_assert_not_contains( '<', $m[1], 'no unescaped < inside JSON' );
	$rules = json_decode( $m[1], true );
	god_assert( is_array( $rules ), 'valid JSON' );

	$patterns = array();
	array_walk_recursive(
		$rules,
		function ( $v, $k ) use ( &$patterns ) {
			if ( 'href_matches' === $k ) {
				$patterns[] = $v;
			}
		}
	);
	god_assert( in_array( '/*\\?*', $patterns, true ), 'query-string URLs excluded' );
	foreach ( array( '/wp-admin/*', '/wp-login.php*', '/*logout*', '/cart/*', '/checkout/*', '/my-account/*' ) as $p ) {
		god_assert( in_array( $p, $patterns, true ), 'excludes ' . $p );
	}
	god_assert_same( 'conservative', $rules['prefetch'][0]['eagerness'], 'prefetch follows configured eagerness' );
	god_assert_same( 'conservative', $rules['prerender'][0]['eagerness'], 'prerender follows configured eagerness' );

	// Logged-in users get no rules at all.
	god_as_user( 'subscriber' );
	god_assert_same( '', god_capture( array( $engine, 'output_speculation_rules' ) ) );
	god_as_user( 0 );
} );

god_test( 'F22: installer no longer invents Tehran local-business defaults', function () {
	$had = get_option( 'god_seo_local', '__none__' );
	delete_option( 'god_seo_local' );
	God_Seo_Installer::set_default_options();
	$local = get_option( 'god_seo_local' );
	foreach ( array( 'latitude', 'longitude', 'opens', 'closes', 'opening_days', 'street_address', 'phone', 'city', 'province' ) as $k ) {
		god_assert_same( '', $local[ $k ], 'default ' . $k . ' empty' );
	}
	if ( '__none__' === $had ) {
		delete_option( 'god_seo_local' );
	} else {
		update_option( 'god_seo_local', $had );
	}
} );

god_test( 'F23: preload uses the TLS policy instead of sslverify=false', function () {
	$seen = array();
	$cb   = function ( $pre, $args, $url ) use ( &$seen ) {
		$seen[] = $args['sslverify'];
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	};
	add_filter( 'pre_http_request', $cb, 10, 3 );
	god_rocket_engine( array() )->preload_sitemap_cache();
	remove_filter( 'pre_http_request', $cb, 10 );
	god_assert( $seen, 'requests were issued' );
	foreach ( $seen as $v ) {
		god_assert_same( God_Seo_Http_Policy::ssl_verify( home_url( '/' ) ), $v, 'sslverify follows policy' );
	}
} );

god_test( 'F29: redirections cache active rules, invalidate on write, and purge statically', function () {
	global $wpdb;
	god_assert( is_callable( array( 'God_Seo_Speed_Engine', 'purge_all' ) ), 'static purge exists' );

	God_Seo_Redirections::flush_rules_cache();
	god_assert( false === get_transient( God_Seo_Redirections::RULES_CACHE_KEY ), 'flushed' );
	$id1 = God_Seo_Redirections::create_redirect( '/god-rocket-src-1', home_url( '/god-rocket-dst-1/' ), 301, 'exact' );
	$rules = god_rocket_call( 'God_Seo_Redirections', 'get_active_rules' );
	god_assert( in_array( '/god-rocket-src-1', wp_list_pluck( $rules, 'source_url' ), true ), 'rule loaded' );
	god_assert( is_array( get_transient( God_Seo_Redirections::RULES_CACHE_KEY ) ), 'rules cached in transient' );

	$id2 = God_Seo_Redirections::create_redirect( '/god-rocket-src-2', home_url( '/god-rocket-dst-2/' ), 301, 'exact' );
	god_assert( false === get_transient( God_Seo_Redirections::RULES_CACHE_KEY ), 'create invalidates cache' );
	god_rocket_call( 'God_Seo_Redirections', 'get_active_rules' );
	$wpdb->delete( $wpdb->prefix . 'god_seo_redirections', array( 'id' => $id1 ) );
	god_assert( false === get_transient( God_Seo_Redirections::RULES_CACHE_KEY ), 'delete (any writer) invalidates cache' );
	$wpdb->delete( $wpdb->prefix . 'god_seo_redirections', array( 'id' => $id2 ) );
	God_Seo_Redirections::flush_rules_cache();
} );
