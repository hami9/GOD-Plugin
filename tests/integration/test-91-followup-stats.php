<?php
/**
 * GOD Statistics follow-up: atomic buffer rotation (no double counting on a crash) and the
 * file-based collector rate limiter. Synthetic data uses the day 2001-02-05 / paths /godtest91-*.
 */

const GOD91_DAY = '2001-02-05';

/** Run $fn with an empty, isolated buffer dir; the real buffer is restored afterwards. */
function god91_sandbox( $fn ) {
	global $wpdb;
	$dir = God_Seo_Growth_Tracker::buffer_dir();
	wp_mkdir_p( $dir );
	$bak = $dir . 'bak91-' . wp_generate_password( 8, false ) . '/';
	mkdir( $bak );
	foreach ( array_merge( (array) glob( $dir . 'processing-*.php' ), array( $dir . 'buffer.php' ) ) as $f ) {
		if ( file_exists( $f ) ) {
			rename( $f, $bak . basename( $f ) );
		}
	}
	$live = get_option( 'god_seo_growth_live', null );
	$wpdb->suppress_errors( true );
	try {
		$fn( $dir );
	} finally {
		god91_cleanup();
		foreach ( (array) glob( $dir . 'processing-*.php' ) as $f ) {
			unlink( $f );
		}
		if ( file_exists( $dir . 'buffer.php' ) ) {
			unlink( $dir . 'buffer.php' );
		}
		foreach ( (array) glob( $bak . '*' ) as $f ) {
			rename( $f, $dir . basename( $f ) );
		}
		rmdir( $bak );
		null === $live ? delete_option( 'god_seo_growth_live' ) : update_option( 'god_seo_growth_live', $live, false );
		$wpdb->suppress_errors( false );
	}
}

function god91_cleanup() {
	global $wpdb;
	$p = $wpdb->prefix;
	foreach ( array( 'traffic', 'vitals', 'stats_dims', 'stats_goals' ) as $t ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$p}god_seo_{$t} WHERE day = %s", GOD91_DAY ) ); // phpcs:ignore
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'god\\_seo\\_growth\\_done\\_%'" ); // phpcs:ignore
}

function god91_row( $over ) {
	return array_merge(
		array(
			't'   => 'pv',
			'day' => GOD91_DAY,
			'ts'  => time(),
			'p'   => '/godtest91-a',
			'd'   => 'd',
			'c'   => 'organic',
			's'   => 'google',
			'sid' => 'tsid9101',
			'l'   => 1,
			'nv'  => 0,
			'u'   => 0,
			'ns'  => 0,
		),
		$over
	);
}

/** 5 pageviews + 2 exits (1000 ms total). */
function god91_load( $n_pv = 5 ) {
	for ( $i = 0; $i < $n_pv; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer( god91_row( array( 'sid' => 'tsid910' . ( $i % 3 ) ) ) );
	}
	for ( $i = 0; $i < 2; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer( god91_row( array( 't' => 'x', 'dur' => 500, 'ex' => 1, 'vv' => 0 ) ) );
	}
}

function god91_totals() {
	global $wpdb;
	$p = $wpdb->prefix;
	$d = GOD91_DAY;
	return array(
		'views'   => (int) $wpdb->get_var( "SELECT SUM(views) FROM {$p}god_seo_traffic WHERE day = '{$d}'" ), // phpcs:ignore
		'exits'   => (int) $wpdb->get_var( "SELECT SUM(exits) FROM {$p}god_seo_traffic WHERE day = '{$d}'" ), // phpcs:ignore
		'time_ms' => (int) $wpdb->get_var( "SELECT SUM(time_ms) FROM {$p}god_seo_traffic WHERE day = '{$d}'" ), // phpcs:ignore
	);
}

function god91_options_count() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ); // phpcs:ignore
}

god_test( 'F91: crash after rotation counts every event exactly once', function () {
	god91_sandbox(
		function ( $dir ) {
			god91_load();
			$work = God_Seo_Growth_Tracker::rotate_buffer(); // "Crash": the worker dies right after the rename.
			god_assert( $work && file_exists( $work ), 'processing file created' );
			clearstatcache();
			god_assert( ! file_exists( $dir . 'buffer.php' ), 'buffer is gone right after rotation (no copy left behind)' );
			god_assert_same( 7, count( file( $work ) ) - 1, 'processing file holds all 7 events' );

			// Fresh events arrive before the next run.
			God_Seo_Growth_Tracker::append_buffer( god91_row( array( 'p' => '/godtest91-b' ) ) );

			$n = God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( 8, $n, 'recovered file (7) + new buffer (1) processed' );
			god_assert_same( array( 'views' => 6, 'exits' => 2, 'time_ms' => 1000 ), god91_totals(), 'each event counted once' );
			god_assert_same( 0, count( (array) glob( $dir . 'processing-*.php' ) ), 'no processing files left' );

			$again = God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( 0, $again, 'nothing left to process' );
			god_assert_same( array( 'views' => 6, 'exits' => 2, 'time_ms' => 1000 ), god91_totals(), 'extra run does not double count' );
		}
	);
} );

god_test( 'F91: crash after commit before unlink is not replayed', function () {
	god91_sandbox(
		function ( $dir ) {
			god91_load();
			$work = God_Seo_Growth_Tracker::rotate_buffer();
			$copy = file_get_contents( $work );
			God_Seo_Growth_Tracker::aggregate_buffer();
			$t = god91_totals();
			god_assert_same( 5, $t['views'], 'counted once after commit' );
			file_put_contents( $work, $copy ); // The unlink "never happened".
			God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( $t, god91_totals(), 'ledger prevents replay' );
			god_assert( ! file_exists( $work ), 'replayed file acknowledged and removed' );
		}
	);
} );

god_test( 'F91: rotation is a rename and leaves nothing to double count; empty buffer is not rotated', function () {
	god91_sandbox(
		function ( $dir ) {
			god_assert_same( null, God_Seo_Growth_Tracker::rotate_buffer(), 'no buffer, nothing to rotate' );
			file_put_contents( $dir . 'buffer.php', God_Seo_Growth_Tracker::BUFFER_HEADER );
			god_assert_same( null, God_Seo_Growth_Tracker::rotate_buffer(), 'header-only buffer is not rotated' );
			unlink( $dir . 'buffer.php' );

			God_Seo_Growth_Tracker::append_buffer( god91_row( array() ) );
			clearstatcache();
			$ino  = fileinode( $dir . 'buffer.php' );
			$work = God_Seo_Growth_Tracker::rotate_buffer();
			clearstatcache();
			god_assert_same( $ino, fileinode( $work ), 'same inode: renamed, not copied' );
			god_assert( ! file_exists( $dir . 'buffer.php' ), 'buffer path absent after rotation' );
		}
	);
} );

god_test( 'F91: an appender holding a pre-rotation handle writes into the new buffer, not the processing file', function () {
	god91_sandbox(
		function ( $dir ) {
			$path = $dir . 'buffer.php';
			God_Seo_Growth_Tracker::append_buffer( god91_row( array( 'sid' => 'tsid9100' ) ) );
			$stale = fopen( $path, 'ab' ); // Opened before the rotation, written after it.
			$work  = God_Seo_Growth_Tracker::rotate_buffer();
			god_assert( $work, 'rotated' );

			$res = God_Seo_Growth_Tracker::write_locked( $stale, $path, god91_row( array( 'sid' => 'tsidlate' ) ) );
			fclose( $stale );
			god_assert_same( null, $res, 'stale handle detected' );
			god_assert_not_contains( 'tsidlate', file_get_contents( $work ), 'nothing written into the processing file' );

			// The public appender recovers the same way (reopens the buffer path).
			God_Seo_Growth_Tracker::append_buffer( god91_row( array( 'sid' => 'tsidlate' ) ) );
			god_assert_not_contains( 'tsidlate', file_get_contents( $work ), 'processing file still untouched' );
			$buf = file_get_contents( $path );
			god_assert( 0 === strpos( $buf, God_Seo_Growth_Tracker::BUFFER_HEADER ), 'new buffer starts with the guard header' );
			god_assert_contains( 'tsidlate', $buf, 'event landed in the new buffer' );

			$n = God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( 2, $n, 'old + late event each processed once' );
			god_assert_same( 2, god91_totals()['views'], 'two views total' );
		}
	);
} );

god_test( 'F91: file rate limiter blocks per IP without any DB write and never stores the IP', function () {
	if ( wp_using_ext_object_cache() ) {
		return; // The object-cache path is used instead.
	}
	$dir = God_Seo_Growth_Tracker::buffer_dir();
	wp_mkdir_p( $dir );
	$win  = $dir . 'rl-' . gmdate( 'YmdHi' ) . '.php';
	$old  = $dir . 'rl-197001010000.php';
	$prev = file_exists( $win ) ? file_get_contents( $win ) : null;
	if ( file_exists( $win ) ) {
		unlink( $win );
	}
	file_put_contents( $old, 'stale' );
	touch( $old, time() - 600 );
	$cap = function () {
		return 5;
	};
	add_filter( 'god_seo_collect_rate_limit', $cap );
	try {
		$ip     = '203.0.113.' . wp_rand( 1, 250 ) . '-godtest91';
		$before = god91_options_count();
		for ( $i = 0; $i < 5; $i++ ) {
			god_assert( ! God_Seo_Growth_Tracker::rate_limited( $ip ), 'under the limit #' . $i );
		}
		god_assert( God_Seo_Growth_Tracker::rate_limited( $ip ), 'blocked after N beacons' );
		god_assert( God_Seo_Growth_Tracker::rate_limited( $ip ), 'stays blocked in the window' );
		god_assert( ! God_Seo_Growth_Tracker::rate_limited( $ip . 'other' ), 'different IP unaffected' );
		god_assert_same( $before, god91_options_count(), 'no wp_options rows written' );
		god_assert( file_exists( $win ), 'counter file exists in the buffer dir' );
		god_assert_not_contains( $ip, file_get_contents( $win ), 'raw IP not stored' );
		god_assert( ! file_exists( $old ), 'counter files older than 2 minutes are deleted' );
	} finally {
		remove_filter( 'god_seo_collect_rate_limit', $cap );
		@unlink( $win ); // phpcs:ignore
		@unlink( $old ); // phpcs:ignore
		if ( null !== $prev ) {
			file_put_contents( $win, $prev );
		}
	}
} );
