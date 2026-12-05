<?php
/** Run with wp eval-file on a disposable site. Seed with the full plugin active,
 * then check "full" and "directory" in separate WP boots on the same database.
 */
$mode   = $args[0] ?? '';
$marker = 'god_package_legacy_fixture';
$record = array(
	'id'       => 'edition-fixture',
	'title'    => 'Harmless edition fixture',
	'type'     => 'js',
	'code'     => '/* ' . $marker . ' */',
	'active'   => 1,
	'location' => 'head',
	'priority' => 10,
);
if ( 'seed' === $mode ) {
	foreach ( array( 'god_seo_snippets', 'god_seo_snippets_runtime' ) as $option ) {
		$records = get_option( $option, array() );
		$records[ $record['id'] ] = $record;
		update_option( $option, $records );
	}
	return;
}

$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$directory = 'directory' === $mode;
$check( $directory || 'full' === $mode, 'Specify full or directory.' );
foreach ( array( 'god_seo_snippets', 'god_seo_snippets_runtime' ) as $option ) {
	$records = get_option( $option );
	$check( $record === ( $records[ $record['id'] ] ?? null ), "Fixture changed in $option" );
}
ob_start();
do_action( 'wp_head' );
$html = ob_get_clean();
$check( ( false !== strpos( $html, $marker ) ) === ! $directory, 'Legacy head output mismatch.' );
$check( shortcode_exists( 'god_coder' ) === ! $directory, 'Shortcode registration mismatch.' );
foreach ( array( 'God_Seo_Growth_Snippets', 'God_Seo_Growth_Coder_Pro', 'God_Seo_Github_Updater' ) as $class ) {
	$check( class_exists( $class ) === ! $directory, "Unexpected availability of $class" );
}
if ( $directory ) {
	$check( ! isset( god_seo()->modules->get_all_modules()['code-snippets'] ), 'Coder module advertised.' );
	$report = rest_do_request( '/god-seo/v1/growth/report/snippets' );
	$check( 404 === $report->get_status(), 'Coder report reachable. Run as an administrator.' );
	foreach ( array( 'snippet_save', 'snippet_toggle', 'snippet_delete', 'snippet_edit', 'snippet_library', 'snippet_restore_rev', 'snippet_save_virtual', 'snippet_save_pixels', 'snippet_import_third_party' ) as $action ) {
		$request = new WP_REST_Request( 'POST', '/god-seo/v1/growth/action' );
		$request->set_param( 'action', $action );
		$response = rest_do_request( $request )->get_data();
		$check( false === $response['ok'] && 'عملیات ناشناخته: ' . $action === $response['message'], "Action $action registered." );
	}
}
echo "Passed $mode edition checks.\n";
