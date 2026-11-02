<?php
/**
 * Test entry point: wp eval-file wp-content/plugins/god-seo/tests/run.php [filter]
 */
require __DIR__ . '/bootstrap.php';

// Make sure REST routes are registered for in-process dispatch.
rest_get_server();
do_action( 'rest_api_init', rest_get_server() );

$filter = isset( $args[0] ) ? (string) $args[0] : '';
$files  = glob( __DIR__ . '/integration/*.php' );
sort( $files );
foreach ( $files as $file ) {
	if ( '' !== $filter && false === strpos( basename( $file ), $filter ) ) {
		continue;
	}
	echo basename( $file ) . "\n";
	require $file;
}
exit( god_run_tests() );
