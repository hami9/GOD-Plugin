<?php
/** Admin tool coverage, legacy routes and capability boundaries. */
god_test( 'Navigation: umbrella and product identities match the selected tool', function () {
	$cases = array(
		array( 'modules', '', 'plugins' ), array( 'titles', '', 'seo' ),
		array( 'speed', '', 'rocket' ), array( 'growth:assets', '', 'rocket' ),
		array( 'growth:snippets', '', 'coder' ), array( 'growth:statistics', '', 'statistics' ),
		array( 'growth:strategy', '', 'seo' ), array( 'growth:settings', '', 'plugins' ),
		array( 'seo-audit', 'god-seo-card-role-manager', 'plugins' ), array( 'seo-audit', 'god-seo-card-robots', 'seo' ),
	);
	foreach ( $cases as $case ) {
		god_assert_same( $case[2], God_Seo_Admin_Navigation::brand_for( $case[0], $case[1] ), $case[0] );
	}
	$brands = God_Seo_Admin_Navigation::brands();
	god_assert_same( 'GOD Plugins', $brands['plugins']['label'] );
	god_assert_same( 7, count( $brands ) );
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

god_test( 'Navigation: editors see content tools without administrator settings', function () {
	foreach ( array( 'author', 'editor' ) as $role ) {
		god_as_user( $role );
		foreach ( God_Seo_Admin_Navigation::tools() as $tool ) {
			god_assert( in_array( $tool['view'], array( 'ai-visibility', 'content-ai' ), true ), $role . ': ' . $tool['view'] );
		}
		$html = god_capture( function () { God_Seo_Admin_Navigation::render( 'content-ai' ); } );
		god_assert_not_contains( 'data-god-section="tools"', $html );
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
		god_assert_same( array_keys( God_Seo_Admin_Navigation::sections() ), array( 'overview', 'seo', 'growth', 'ai', 'speed', 'tools' ) );
		god_assert_same( array( 'god-seo', 'god-seo-titles', 'god-seo-growth', 'god-statistics', 'god-seo-ai', 'god-seo-speed', 'god-seo-speed-doctor', 'god-seo-tools', 'god-seo-snippets' ), array_column( $submenu['god-seo'], 2 ) );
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
		foreach ( array( 'god-statistics' => 'statistics', 'god-seo-speed-doctor' => 'speed', 'god-seo-snippets' => 'snippets', 'god-seo-growth' => 'strategy' ) as $page => $tab ) {
			$_GET = array( 'page' => $page, 'tab' => 'unknown-tool' );
			$html = god_capture( function () { ( new God_Seo_Growth_Admin() )->render(); } );
			god_assert_contains( 'data-tab="' . $tab . '"', $html );
		}
	} finally {
		$_GET = $before;
	}
} );
