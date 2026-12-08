<?php
/** Admin tool coverage, legacy routes and capability boundaries. */
god_test( 'Navigation: umbrella and product identities match the selected tool', function () {
	$cases = array(
		array( 'modules', '', 'plugins' ), array( 'titles', '', 'seo' ),
		array( 'speed', '', 'rocket' ), array( 'growth:assets', '', 'rocket' ),
		array( 'growth:snippets', '', 'coder' ), array( 'growth:statistics', '', 'statistics' ),
		array( 'growth:security', '', 'security' ), array( 'growth:security-staff', '', 'security' ),
		array( 'growth:strategy', '', 'seo' ), array( 'growth:settings', '', 'plugins' ),
		array( 'seo-audit', 'god-seo-card-role-manager', 'plugins' ), array( 'seo-audit', 'god-seo-card-robots', 'seo' ),
		array( 'ai-visibility', '', 'seo' ), array( 'content-ai', '', 'seo' ), array( 'llms-txt', '', 'seo' ),
		array( 'growth:keywords', '', 'seo' ), array( 'growth:geo', '', 'seo' ), array( 'system', '', 'plugins' ),
	);
	foreach ( $cases as $case ) {
		god_assert_same( $case[2], God_Seo_Admin_Navigation::brand_for( $case[0], $case[1] ), $case[0] );
	}
	$brands = God_Seo_Admin_Navigation::brands();
	god_assert_same( 'GOD Plugins', $brands['plugins']['label'] );
	god_assert_same( 7, count( $brands ) );
	god_assert_same( array( 'system', 'god-seo-card-role-manager' ), God_Seo_Admin_Navigation::resolve_route( 'god-seo-role-manager' ) );
	god_assert_same( array( 'system', 'god-seo-card-system' ), God_Seo_Admin_Navigation::resolve_route( 'god-seo', 'seo-audit', 'god-seo-card-system' ) );
} );

god_test( 'Navigation: every Growth report has a direct tool link', function () {
	god_as_user( 'administrator' );
	$views = array_column( God_Seo_Admin_Navigation::tools(), 'view' );
	foreach ( God_Seo_Growth_Admin::nav() as $items ) {
		foreach ( $items as $tab => $label ) {
			god_assert( in_array( 'growth:' . $tab, $views, true ), 'missing ' . $tab );
		}
	}
} );

god_test( 'Navigation: SEO settings and reports belong to one product workspace', function () {
	god_as_user( 'administrator' );
	$special = array(
		'growth:statistics'       => 'statistics',
		'growth:speed'            => 'rocket',
		'growth:assets'           => 'rocket',
		'growth:snippets'         => 'coder',
		'growth:security'         => 'security',
		'growth:security-login'   => 'security',
		'growth:security-staff'   => 'security',
		'growth:security-ips'     => 'security',
		'growth:security-headers' => 'security',
		'growth:security-seo'     => 'security',
		'growth:security-audit'   => 'security',
		'growth:settings'         => 'plugins',
		'growth:updates'          => 'plugins',
	);
	foreach ( God_Seo_Admin_Navigation::tools() as $tool ) {
		if ( 0 === strpos( $tool['view'], 'growth:' ) ) {
			god_assert_same( isset( $special[ $tool['view'] ] ) ? $special[ $tool['view'] ] : 'seo', $tool['workspace'], $tool['view'] );
		}
		if ( in_array( $tool['view'], array( 'titles', 'links-redirects', 'ai-visibility', 'content-ai', 'llms-txt', 'seo-audit' ), true ) ) {
			god_assert_same( 'seo', $tool['workspace'], $tool['label'] );
		}
	}
} );

god_test( 'Navigation: editors see content tools without administrator settings', function () {
	foreach ( array( 'author', 'editor' ) as $role ) {
		god_as_user( $role );
		foreach ( God_Seo_Admin_Navigation::tools() as $tool ) {
			god_assert( in_array( $tool['view'], array( 'ai-visibility', 'content-ai', 'help' ), true ), $role . ': ' . $tool['view'] );
		}
		$html = god_capture( function () { God_Seo_Admin_Navigation::render( 'content-ai' ); } );
		god_assert_not_contains( 'data-god-view="system"', $html );
		god_assert_not_contains( 'data-god-growth=', $html );
	}
} );

god_test( 'Navigation: grouped menus keep dedicated products and legacy callbacks', function () {
	global $menu, $submenu, $_registered_pages, $_parent_pages, $admin_page_hooks;
	god_as_user( 'administrator' );
	$before = array( $menu, $submenu, $_registered_pages, $_parent_pages, $admin_page_hooks );
	try {
		$admin = new God_Seo_Admin();
		$admin->register_admin_menus();
		( new God_Seo_Growth_Admin() )->menu();
		$hooks = array();
		foreach ( array( 'god-seo-sitemap', 'god-seo-404-monitor', 'god-seo-role-manager', 'god-statistics', 'god-seo-speed-doctor', 'god-seo-snippets' ) as $page ) {
			$hooks[ $page ] = get_plugin_page_hookname( $page, 'god-seo' );
		}
		$admin->compact_admin_menus();
		god_assert_same( array( 'plugins', 'seo', 'rocket', 'coder', 'statistics', 'security' ), array_keys( God_Seo_Admin_Navigation::sections() ) );
		god_assert_same( array( 'god-seo', 'god-seo-titles', 'god-seo-speed', 'god-seo-snippets', 'god-statistics', 'god-security', 'god-seo-help' ), array_column( $submenu['god-seo'], 2 ) );
		foreach ( $hooks as $page => $hook ) {
			god_assert( isset( $_registered_pages[ $hook ] ) && has_action( $hook ), 'legacy callback lost: ' . $page );
		}
	} finally {
		list( $menu, $submenu, $_registered_pages, $_parent_pages, $admin_page_hooks ) = $before;
	}
} );

god_test( 'Navigation: invalid Growth tabs fall back and aliases still open their tool', function () {
	god_as_user( 'administrator' );
	$before = $_GET;
	try {
		foreach ( array( 'god-statistics' => 'statistics', 'god-seo-speed-doctor' => 'speed', 'god-seo-snippets' => 'snippets', 'god-seo-updates' => 'updates', 'god-seo-growth' => 'strategy' ) as $page => $tab ) {
			$_GET = array( 'page' => $page, 'tab' => 'unknown-tool' );
			$html = god_capture( function () { ( new God_Seo_Growth_Admin() )->render(); } );
			god_assert_contains( 'data-tab="' . $tab . '"', $html );
		}
	} finally {
		$_GET = $before;
	}
} );
