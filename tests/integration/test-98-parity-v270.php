<?php

// Flagship Parity v2.7.0 integration tests: GOD Rocket PRO, GOD Security AIOS+, GOD SEO Rank Math PRO+, GOD Coder WPCode+.

god_test( 'Parity v2.7.0 Rocket: CSS/JS minifier, RUCSS pruner, BG lazyload, CPCSS & advanced-cache drop-in', function () {
	$raw_css = "/* header */\n.used-card { color: #ff0000; background: url('../img/bg.png'); }\n.unused-garbage { display: none; padding: 20px; }\n@media (min-width:600px){ .used-card { margin: 0px; } }";
	$min_css = God_Seo_Rocket_Optimizer::minify_css_string( $raw_css, 'https://example.com/wp-content/themes/t/css/style.css' );
	god_assert( false === strpos( $min_css, '/* header */' ), 'CSS comments stripped' );
	god_assert( false !== strpos( $min_css, 'https://example.com/wp-content/themes/t/img/bg.png' ), 'Relative CSS url() resolved against stylesheet URL' );

	$html_doc = '<html><head><style id="test-inline">.used-card{color:red;}.unused-only{display:none;}#hero-box{padding:10px;}</style></head><body><div id="hero-box" class="used-card">Hello</div></body></html>';
	$rucss    = God_Seo_Rocket_Optimizer::apply_remove_unused_css( $html_doc, array( 'remove_unused_css' => 1 ) );
	god_assert( false !== strpos( $rucss, '.used-card' ), 'Used class kept by DOM pruner' );
	god_assert( false !== strpos( $rucss, '#hero-box' ), 'Used ID kept by DOM pruner' );
	god_assert( false === strpos( $rucss, '.unused-only' ), 'Unused class pruned from inline style' );

	// Real local CSS/JS minify & combine via test files in uploads.
	$up   = wp_upload_dir();
	$tdir = trailingslashit( $up['basedir'] ) . 'god-rocket-test-assets';
	wp_mkdir_p( $tdir );
	file_put_contents( $tdir . '/a.css', ".alpha { color: #ffffff; }\n/* comment */" );
	file_put_contents( $tdir . '/b.css', '.beta { margin: 0px; }' );
	file_put_contents( $tdir . '/a.js', "/* js */\nwindow.godTestA = 1;\n" );
	$a_url = trailingslashit( $up['baseurl'] ) . 'god-rocket-test-assets/a.css';
	$b_url = trailingslashit( $up['baseurl'] ) . 'god-rocket-test-assets/b.css';
	$j_url = trailingslashit( $up['baseurl'] ) . 'god-rocket-test-assets/a.js';
	$in    = '<html><head><link rel="stylesheet" href="' . esc_url( $a_url ) . '"><link rel="stylesheet" href="' . esc_url( $b_url ) . '"><script src="' . esc_url( $j_url ) . '"></script></head><body>Hi</body></html>';
	$opt   = God_Seo_Rocket_Optimizer::optimize_css_and_js_files(
		$in,
		array(
			'minify_css_files'  => 1,
			'combine_css_files' => 1,
			'minify_js_files'  => 1,
		)
	);
	god_assert( false !== strpos( $opt, 'god-seo-rocket/min/bundle-' ) && false !== strpos( $opt, '.css' ), 'Combined/minified CSS file served locally' );
	god_assert( false !== strpos( $opt, 'god-seo-rocket/min/' ) && false !== strpos( $opt, '.js' ), 'Minified JS file served locally' );

	// BG LazyLoad & Hover Preload.
	// The first background-image is intentionally preserved (possible above-the-fold hero); the second is lazy-loaded.
	$bg_in  = '<html><body><div style="background-image:url(https://example.com/hero.jpg);color:#000">Hero</div><div style="background-image:url(https://example.com/banner.jpg);color:#000">Banner</div></body></html>';
	$bg_out = God_Seo_Rocket_Optimizer::apply_bg_lazyload_and_hover_preload( $bg_in, array( 'lazyload_bg_images' => 1, 'preload_links_hover' => 1 ) );
	god_assert( false !== strpos( $bg_out, 'data-god-bg="https://example.com/banner.jpg"' ), 'Below-the-fold inline background-image converted to data-god-bg' );
	god_assert( false !== strpos( $bg_out, 'url(https://example.com/hero.jpg)' ), 'First (hero) background-image preserved for LCP' );
	god_assert( false !== strpos( $bg_out, 'god-rocket-hover-prefetch' ), 'Hover link prefetch runtime injected' );

	// Early advanced-cache.php drop-in sync & cleanup.
	$sync = God_Seo_Rocket_Optimizer::sync_advanced_cache( array( 'enable_page_cache' => 1, 'enable_advanced_cache' => 1, 'cache_query_strings' => "currency\nlang" ) );
	god_assert( ! empty( $sync['ok'] ) && file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ), 'advanced-cache.php drop-in written cleanly' );
	$dropin_src = (string) file_get_contents( WP_CONTENT_DIR . '/advanced-cache.php' );
	god_assert( false !== strpos( $dropin_src, God_Seo_Rocket_Optimizer::DROPIN_MARKER ), 'Drop-in owns GOD marker' );
	God_Seo_Rocket_Optimizer::sync_advanced_cache( array( 'enable_page_cache' => 1, 'enable_advanced_cache' => 1 ), true );
	god_assert( ! file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ), 'Marker-owned advanced-cache.php removed cleanly' );

	// Real Critical Path CSS extractor on published post.
	$pid = wp_insert_post( array( 'post_title' => 'CPCSS Test', 'post_content' => '<p>Body</p>', 'post_status' => 'publish' ) );
	$cp  = God_Seo_Rocket_Optimizer::extract_critical_css_for_post( $pid );
	god_assert( ! empty( $cp['ok'] ) && '' !== trim( (string) $cp['css'] ), 'CPCSS extractor returns real CSS for published post' );
	wp_delete_post( $pid, true );
	God_Seo_Rocket_Optimizer::purge_min_dir();
} );

god_test( 'Parity v2.7.0 Security: 6G WAF, Geo-IP block, CAPTCHA verification, .htaccess snapshot & SQL dump', function () {
	God_Seo_Security_Data::save_settings(
		array(
			'waf_enabled'           => 1,
			'waf_6g_php_filter'     => 1,
			'geo_blocked_countries' => 'KP,SY',
			'captcha_provider'      => 'math',
			'captcha_on_login'      => 1,
		)
	);

	// 6G dangerous method & query checks.
	$d_trace = God_Seo_Security_Firewall::evaluate_request(
		array(
			'ip'     => '198.51.100.9',
			'method' => 'TRACE',
			'uri'    => '/',
			'query'  => '',
			'ua'     => 'Mozilla/5.0',
		)
	);
	god_assert( empty( $d_trace['allow'] ) && 'waf_6g_method' === $d_trace['code'], '6G TRACE method rejected' );

	$d_geo = God_Seo_Security_Firewall::evaluate_request(
		array(
			'ip'      => '198.51.100.10',
			'method'  => 'GET',
			'uri'     => '/',
			'query'   => '',
			'ua'      => 'Mozilla/5.0',
			'country' => 'KP',
		)
	);
	god_assert( empty( $d_geo['allow'] ) && 'waf_geo_block' === $d_geo['code'], 'CF-IPCountry Geo-block enforced' );

	// Math CAPTCHA multi-surface helper.
	god_assert_same( 'math', God_Seo_Security_Hardening_Pro::active_provider(), 'Active CAPTCHA provider detected' );
	$pair = God_Seo_Security_Login::create_math_challenge();
	$ans  = get_transient( 'god_sec_math_' . $pair['token'] );
	$_POST['god_sec_math_token'] = $pair['token'];
	$_POST['god_sec_math_ans']   = (string) $ans;
	$ok_cap = God_Seo_Security_Hardening_Pro::verify_captcha_submission( 'register' );
	god_assert( true === $ok_cap, 'Math CAPTCHA verifies cleanly via Pro helper' );
	unset( $_POST['god_sec_math_token'], $_POST['god_sec_math_ans'] );

	// .htaccess rules build & atomic snapshot/restore.
	$rules = God_Seo_Security_Hardening_Pro::build_root_htaccess_rules(
		array(
			'htaccess_disable_indexes'   => 1,
			'htaccess_block_debug_log'   => 1,
			'htaccess_protect_sys_files' => 1,
			'htaccess_6g_rules'          => 1,
		)
	);
	god_assert( false !== strpos( $rules, 'Options -Indexes' ) && false !== strpos( $rules, '6G Bad Query Strings' ), 'AIOS 6G .htaccess rules generated' );

	$hta_path  = ABSPATH . '.htaccess';
	$had_hta   = file_exists( $hta_path );
	$orig_hta  = $had_hta ? (string) file_get_contents( $hta_path ) : null;
	delete_option( God_Seo_Security_Hardening_Pro::HTACCESS_BACKUP );
	$app_res = God_Seo_Security_Hardening_Pro::apply_root_htaccess();
	god_assert( ! empty( $app_res['ok'] ) && false !== strpos( (string) file_get_contents( $hta_path ), God_Seo_Security_Hardening_Pro::HTACCESS_MARKER ), '.htaccess marker block written' );
	$rest_res = God_Seo_Security_Hardening_Pro::restore_root_htaccess();
	god_assert( ! empty( $rest_res['ok'] ), '.htaccess restored from snapshot cleanly' );
	if ( ! $had_hta && file_exists( $hta_path ) && '' === trim( (string) file_get_contents( $hta_path ) ) ) {
		@unlink( $hta_path );
	} elseif ( null !== $orig_hta ) {
		file_put_contents( $hta_path, $orig_hta );
	}

	// Pure-PHP SQL database export.
	$sql = God_Seo_Security_Hardening_Pro::export_database_sql();
	god_assert( false !== strpos( $sql, 'CREATE TABLE' ) && false !== strpos( $sql, 'INSERT INTO' ), 'SQL backup dump contains valid table schemas & data' );
} );

god_test( 'Parity v2.7.0 SEO: Schema conditions & importer, Headless API, CSV Redirects, RSS & OAuth2', function () {
	$pid = wp_insert_post(
		array(
			'post_title'   => 'Headless Galaxy S26',
			'post_content' => '<p>First paragraph of product guide.</p>',
			'post_status'  => 'publish',
			'post_type'    => 'post',
		)
	);
	update_post_meta( $pid, '_god_seo_title', 'سئو تایتل اختصاصی S26' );
	update_post_meta( $pid, '_god_seo_description', 'توضیح متا هدلس' );

	// Schema Display Conditions (include + exclude).
	$post = get_post( $pid );
	god_assert(
		God_Seo_Parity_Pro::matches_schema_template(
			array(
				'condition'     => 'all_posts',
				'include_rules' => array( array( 'type' => 'post_id', 'value' => (string) $pid ) ),
				'exclude_rules' => array( array( 'type' => 'post_id', 'value' => '999999' ) ),
			),
			$post
		),
		'Schema template include rule matches target post ID'
	);
	god_assert(
		! God_Seo_Parity_Pro::matches_schema_template(
			array(
				'condition'     => 'entire_site',
				'exclude_rules' => array( array( 'type' => 'post_id', 'value' => (string) $pid ) ),
			),
			$post
		),
		'Schema template exclude rule suppresses target post ID'
	);

	// Live HTML/JSON-LD Schema Importer.
	$imp = God_Seo_Parity_Pro::import_schema_from_source( '<html><script type="application/ld+json">{"@context":"https://schema.org","@type":"Course","name":"SEO 101"}</script></html>' );
	god_assert( ! empty( $imp['ok'] ) && 1 === count( $imp['nodes'] ) && 'Course' === $imp['nodes'][0]['@type'], 'Schema Importer extracts JSON-LD from HTML cleanly' );

	// Headless REST endpoint.
	$req  = new WP_REST_Request( 'GET', '/god-seo/v1/headless' );
	$req->set_param( 'id', $pid );
	$resp = rest_do_request( $req );
	god_assert_same( 200, $resp->get_status(), 'Headless GET endpoint returns 200' );
	$hdata = $resp->get_data();
	god_assert( ! empty( $hdata['found'] ) && false !== strpos( $hdata['title'], 'S26' ), 'Headless endpoint returns resolved SEO meta & JSON-LD' );

	// Redirections CSV import.
	$csv_res = God_Seo_Redirections::import_csv( "source,target,code,match_type\n/legacy-v27,/new-v27,301,exact\n" );
	god_assert( ! empty( $csv_res['ok'] ) && 1 === (int) $csv_res['imported'], 'CSV redirection importer creates rule cleanly' );
	global $wpdb;
	$wpdb->delete( $wpdb->prefix . 'god_seo_redirections', array( 'source_url' => '/legacy-v27' ) );
	God_Seo_Redirections::flush_rules_cache();

	// HTML Sitemap shortcode renders published post.
	$hs_html = God_Seo_Parity_Pro::render_html_sitemap_shortcode( array( 'limit' => 20 ) );
	god_assert( false !== strpos( $hs_html, 'Headless Galaxy S26' ), 'HTML Sitemap shortcode outputs published post link' );

	// Google OAuth2 config persistence (autoload=no).
	$gcfg = God_Seo_Parity_Pro::save_google_oauth_config(
		array(
			'client_id'     => '12345.apps.googleusercontent.com',
			'client_secret' => 'sec_test_999',
			'ga4_property_id' => '987654321',
		)
	);
	god_assert_same( '12345.apps.googleusercontent.com', $gcfg['client_id'], 'Google OAuth client saved' );
	$auth_url = God_Seo_Parity_Pro::build_google_authorize_url();
	god_assert( false !== strpos( $auth_url, 'accounts.google.com/o/oauth2/v2/auth' ) && false !== strpos( $auth_url, 'webmasters.readonly' ), 'Google OAuth2 authorize URL built properly' );

	wp_delete_post( $pid, true );
} );

god_test( 'Parity v2.7.0 Coder: Universal/Text snippets, Paragraph N inject, Revisions & Test Mode', function () {
	wp_set_current_user( 1 );
	$admin = wp_get_current_user();
	$admin->add_cap( 'unfiltered_html' );

	// Paragraph N injection.
	$body     = '<p>First paragraph.</p><p>Second paragraph.</p><p>Third paragraph.</p>';
	$injected = God_Seo_Growth_Coder_Pro::inject_at_paragraph( $body, '<div class="ad-slot">AD</div>', 2, false );
	god_assert( false !== strpos( $injected, 'Second paragraph.</p><div class="ad-slot">AD</div><p>Third paragraph.</p>' ), 'Snippet injected accurately after paragraph 2' );

	// Save Universal snippet -> Edit -> Revision recorded -> Restore revision.
	$s1 = God_Seo_Growth_Snippets::save(
		array(
			'title'     => 'Universal Banner',
			'type'      => 'universal',
			'location'  => 'footer',
			'code'      => '<div><?php echo "v1"; ?></div>',
			'active'    => 0,
			'test_mode' => 1,
		)
	);
	god_assert( ! empty( $s1['ok'] ), 'Universal snippet lints and saves cleanly' );
	$all = God_Seo_Growth_Snippets::all();
	$sid = '';
	foreach ( $all as $k => $row ) {
		if ( 'Universal Banner' === $row['title'] ) {
			$sid = $k;
			break;
		}
	}
	god_assert( '' !== $sid, 'Saved snippet ID located' );

	// Test Mode condition: admin allowed when active=0, guest blocked.
	god_assert( God_Seo_Growth_Coder_Pro::advanced_conditions_ok( $all[ $sid ] ), 'Test Mode snippet executes for logged-in administrator' );
	wp_set_current_user( 0 );
	god_assert( ! God_Seo_Growth_Coder_Pro::advanced_conditions_ok( $all[ $sid ] ), 'Test Mode snippet blocked for anonymous guests' );
	wp_set_current_user( 1 );

	// Update code to trigger revision snapshot, then restore v1!
	God_Seo_Growth_Snippets::save(
		array(
			'id'       => $sid,
			'title'    => 'Universal Banner v2',
			'type'     => 'universal',
			'location' => 'footer',
			'code'     => '<div><?php echo "v2"; ?></div>',
			'active'   => 0,
		)
	);
	$restored = God_Seo_Growth_Coder_Pro::restore_revision( $sid, 0 );
	god_assert( ! empty( $restored['ok'] ), 'Snippet revision restored cleanly' );
	$all_after = God_Seo_Growth_Snippets::all();
	god_assert( false !== strpos( $all_after[ $sid ]['code'], '"v1"' ), 'Restored snippet matches v1 code' );

	// Virtual Files & Conversion Pixels.
	God_Seo_Growth_Coder_Pro::save_virtual_files( array( 'ads_txt' => 'google.com, pub-0000, DIRECT, f08c47fec0942fa0' ) );
	$vf = God_Seo_Growth_Coder_Pro::get_virtual_files();
	god_assert( false !== strpos( $vf['ads_txt'], 'pub-0000' ), 'Virtual ads.txt persisted' );

	God_Seo_Growth_Coder_Pro::save_pixels( array( 'meta_pixel_id' => '1234567890123', 'ga4_pixel_id' => 'G-TESTPIXEL' ) );
	$px = God_Seo_Growth_Coder_Pro::get_pixels();
	god_assert_same( '1234567890123', $px['meta_pixel_id'], 'Meta Pixel ID persisted' );
	god_assert_same( 'G-TESTPIXEL', $px['ga4_pixel_id'], 'GA4 Pixel ID persisted' );

	God_Seo_Growth_Snippets::mutate( 'delete', $sid );
} );
