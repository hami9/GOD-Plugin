<?php
/**
 * Follow-up audit: deferred GOD Coder failures. A snippet callback that calls
 * into another plugin which throws must still be attributed to the snippet;
 * unrelated resource fatals must not.
 */

god_test( 'Coder: fatals raised in snippet code or thrown through it are attributed to snippets', function () {
	$f = array( 'God_Seo_Growth_Snippets', 'fatal_from_snippet_code' );

	god_assert( call_user_func( $f, array( 'type' => E_ERROR, 'file' => "/x/class-growth-snippets.php(260) : eval()'d code", 'line' => 3, 'message' => 'Call to undefined function nope()' ) ), 'error inside snippet code' );

	$thrown = "Uncaught TypeError: wc_get_product(): Argument #1 must be of type int in /wp/plugins/woocommerce/includes/wc-product-functions.php:12\nStack trace:\n#0 /wp/plugins/god-seo/includes/growth/class-growth-snippets.php(260) : eval()'d code(4): wc_get_product('x')\n#1 /wp/wp-includes/class-wp-hook.php(324): {closure}('')\n#2 {main}\n  thrown";
	god_assert( call_user_func( $f, array( 'type' => E_ERROR, 'file' => '/wp/plugins/woocommerce/includes/wc-product-functions.php', 'line' => 12, 'message' => $thrown ) ), 'exception thrown through a snippet callback' );

	god_assert( ! call_user_func( $f, array( 'type' => E_ERROR, 'file' => '/wp/plugins/heavy/heavy.php', 'line' => 9, 'message' => 'Maximum execution time of 30 seconds exceeded' ) ), 'timeout elsewhere not blamed' );
	god_assert( ! call_user_func( $f, array( 'type' => E_ERROR, 'file' => '/wp/plugins/other/x.php', 'line' => 1, 'message' => "Uncaught Exception: boom in /wp/plugins/other/x.php:1\nStack trace:\n#0 {main}\n  thrown" ) ), 'exception without snippet frames not blamed' );
	god_assert( ! call_user_func( $f, array( 'type' => E_ERROR, 'file' => '/x.php', 'line' => 1, 'message' => "Allowed memory size exhausted ... eval()'d code mentioned in text" ) ), 'non-exception message mentioning eval is not a trace' );
} );

god_test( 'Coder: an exception message cannot fake a snippet stack frame', function () {
	$f     = array( 'God_Seo_Growth_Snippets', 'fatal_from_snippet_code' );
	$spoof = "Uncaught Exception: bad input x\nStack trace:\n#0 /a(1) : eval()'d code(2): fake() in /wp/plugins/other/x.php:9\nStack trace:\n#0 /wp/plugins/other/x.php(9): handler()\n#1 {main}\n  thrown";
	god_assert( ! call_user_func( $f, array( 'type' => E_ERROR, 'file' => '/wp/plugins/other/x.php', 'line' => 9, 'message' => $spoof ) ), 'request data before the real trace is ignored' );
} );
