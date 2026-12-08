<?php

// Settings & Help page and the simpler editor labels.

god_test( 'Settings & Help: menu route opens the help view', function () {
	god_assert_same( array( 'help', '' ), God_Seo_Admin_Navigation::resolve_route( 'god-seo-help' ) );
	god_assert_same( 'plugins', God_Seo_Admin_Navigation::workspace_for( 'help' ) );
} );

god_test( 'Settings & Help: admins see every settings link, editors only what they can open', function () {
	// A fresh editor: other tests add capabilities to the shared test editor.
	$ed = get_user_by( 'login', 'god_test_help_editor' );
	$ed = $ed ? $ed->ID : wp_insert_user( array( 'user_login' => 'god_test_help_editor', 'user_pass' => wp_generate_password( 24 ), 'user_email' => 'god_test_help_editor@example.test', 'role' => 'editor' ) );
	foreach ( array( 'editor', 'administrator' ) as $role ) {
		if ( 'editor' === $role ) {
			wp_set_current_user( $ed );
			god_assert( ! current_user_can( 'manage_options' ), 'fresh editor is not an admin' );
		} else {
			god_as_user( $role );
		}
		$_GET['page'] = 'god-seo-help';
		$html         = god_capture( function () {
			( new God_Seo_Admin() )->render_admin_app();
		} );
		unset( $_GET['page'] );
		god_assert_contains( 'id="god-seo-view-help"', $html, "{$role} gets the help view" );
		god_assert_contains( 'data-initial-tab="help"', $html, "{$role} lands on help" );
		god_assert_contains( 'GOD_SECURITY_SAFE_MODE', $html, "{$role} sees the lockout answer" );
		god_assert_contains( 'god-seo-card-ai-chat', $html, "{$role} sees the content assistant link" );
		if ( 'administrator' === $role ) {
			god_assert_contains( 'god-seo-card-speed-cache', $html );
			god_assert_contains( 'data-god-growth="security"', $html );
		} else {
			god_assert_not_contains( 'god-seo-view-speed', $html, 'editor must not get admin views' );
			god_assert_not_contains( 'data-god-growth="security"', $html, 'editor must not get admin links' );
		}
	}
} );

god_test( 'Settings & Help: help is in the tool search for editors', function () {
	god_as_user( 'editor' );
	$views = array_column( God_Seo_Admin_Navigation::tools(), 'view' );
	god_assert( in_array( 'help', $views, true ), 'help tool listed for editors' );
} );

god_test( 'Editor SEO box: one-click wording is gone', function () {
	god_as_user( 'administrator' );
	$id   = wp_insert_post( array( 'post_title' => 'labels', 'post_status' => 'publish' ) );
	$html = god_capture( function () use ( $id ) {
		( new God_Seo_Metabox() )->render_metabox( get_post( $id ) );
	} );
	god_assert_contains( 'تکمیل خودکار سئو', $html );
	god_assert_not_contains( '۱ کلیکی', $html );
	god_assert_not_contains( 'رتبه ۱ گوگل', $html );
} );
