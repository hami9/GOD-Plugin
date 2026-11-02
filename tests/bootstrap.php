<?php
/**
 * Minimal test framework for GOD SEO integration tests.
 *
 * Runs inside a real WordPress via `wp eval-file`, so no Composer/PHPUnit is
 * needed. Each file in tests/integration/ registers tests with god_test().
 *
 *   god_test( 'F01: JSON-LD cannot close the script element', function () {
 *       god_assert( false === strpos( $html, '</script><b>' ), 'payload escaped' );
 *   } );
 *
 * Helpers: god_assert, god_assert_same, god_assert_contains,
 * god_assert_not_contains, god_make_user( $role ), god_as_user( $role ),
 * god_capture( callable ) (returns echoed output), god_rest( $method, $route, $params ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 'Run with wp eval-file' );
}

$GLOBALS['god_tests'] = array();

class God_Test_Failure extends Exception {}

function god_test( $name, $fn ) {
	$GLOBALS['god_tests'][] = array( $name, $fn );
}

function god_assert( $cond, $msg = 'assertion failed' ) {
	if ( ! $cond ) {
		throw new God_Test_Failure( $msg );
	}
}

function god_assert_same( $expected, $actual, $msg = '' ) {
	if ( $expected !== $actual ) {
		throw new God_Test_Failure( trim( $msg . ' expected ' . var_export( $expected, true ) . ' got ' . var_export( $actual, true ) ) );
	}
}

function god_assert_contains( $needle, $haystack, $msg = '' ) {
	if ( false === strpos( (string) $haystack, (string) $needle ) ) {
		throw new God_Test_Failure( trim( $msg . ' expected to find ' . var_export( $needle, true ) ) );
	}
}

function god_assert_not_contains( $needle, $haystack, $msg = '' ) {
	if ( false !== strpos( (string) $haystack, (string) $needle ) ) {
		throw new God_Test_Failure( trim( $msg . ' did not expect ' . var_export( $needle, true ) ) );
	}
}

/** Create (once) and return a user ID for a role. */
function god_make_user( $role ) {
	$login = 'god_test_' . $role;
	$user  = get_user_by( 'login', $login );
	if ( $user ) {
		return $user->ID;
	}
	return wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password( 24 ),
			'user_email' => $login . '@example.test',
			'role'       => $role,
		)
	);
}

/** Switch the current user to a (created) user of the given role; 0 = logged out. */
function god_as_user( $role ) {
	wp_set_current_user( $role ? god_make_user( $role ) : 0 );
}

/** Capture echoed output of a callable. */
function god_capture( $fn ) {
	ob_start();
	try {
		$fn();
	} finally {
		$out = ob_get_clean();
	}
	return $out;
}

/** Dispatch a REST request in-process; returns WP_REST_Response. */
function god_rest( $method, $route, $params = array() ) {
	$req = new WP_REST_Request( $method, $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	return rest_get_server()->dispatch( $req );
}

/** Run all registered tests; returns exit code. */
function god_run_tests() {
	$pass = 0;
	$fail = 0;
	foreach ( $GLOBALS['god_tests'] as $t ) {
		list( $name, $fn ) = $t;
		$prev_user = get_current_user_id();
		try {
			$fn();
			$pass++;
			echo "  PASS  {$name}\n";
		} catch ( Throwable $e ) {
			$fail++;
			echo "  FAIL  {$name}\n        " . get_class( $e ) . ': ' . $e->getMessage() . "\n";
			if ( ! $e instanceof God_Test_Failure ) {
				echo '        at ' . $e->getFile() . ':' . $e->getLine() . "\n";
			}
		}
		wp_set_current_user( $prev_user );
	}
	echo "\n{$pass} passed, {$fail} failed\n";
	return $fail ? 1 : 0;
}
