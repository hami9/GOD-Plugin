<?php
/**
 * GOD Statistics: durable aggregation, collector hardening, CSV export, privacy settings.
 * All synthetic data uses the day 2001-02-03 / paths /godtest-* and is removed afterwards.
 */

const GOD_T_DAY = '2001-02-03';

/** Run $fn with an empty, isolated buffer dir; the real buffer is restored afterwards. */
function god_stats_sandbox( $fn ) {
	global $wpdb;
	$dir = God_Seo_Growth_Tracker::buffer_dir();
	wp_mkdir_p( $dir );
	$bak = $dir . 'bak-' . wp_generate_password( 8, false ) . '/';
	mkdir( $bak );
	foreach ( array_merge( (array) glob( $dir . 'processing-*.php' ), array( $dir . 'buffer.php' ) ) as $f ) {
		if ( file_exists( $f ) ) {
			rename( $f, $bak . basename( $f ) );
		}
	}
	$live  = get_option( 'god_seo_growth_live', null );
	$goals = get_option( 'god_seo_stats_goals', null );
	$wpdb->suppress_errors( true );
	try {
		$fn( $dir );
	} finally {
		god_stats_cleanup();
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
		null === $goals ? delete_option( 'god_seo_stats_goals' ) : update_option( 'god_seo_stats_goals', $goals );
		$wpdb->suppress_errors( false );
	}
}

function god_stats_cleanup() {
	global $wpdb;
	$p = $wpdb->prefix;
	foreach ( array( 'traffic', 'vitals', 'stats_dims', 'stats_goals' ) as $t ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$p}god_seo_{$t} WHERE day IN (%s, %s)", GOD_T_DAY, '2001-02-04' ) ); // phpcs:ignore
	}
	$wpdb->query( "DELETE FROM {$p}god_seo_traffic WHERE path LIKE '%godtest%'" ); // phpcs:ignore
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'god\\_seo\\_growth\\_done\\_%'" ); // phpcs:ignore
}

/** Base synthetic row. */
function god_stats_row( $over ) {
	return array_merge(
		array(
			't'   => 'pv',
			'day' => GOD_T_DAY,
			'ts'  => time(),
			'p'   => '/godtest-a',
			'd'   => 'd',
			'c'   => 'organic',
			's'   => 'google',
			'sid' => 'tsid0001',
			'l'   => 1,
			'nv'  => 0,
			'u'   => 0,
			'ns'  => 0,
		),
		$over
	);
}

/** 8 pageviews, 3 exits, 2 events, 4 goals. Returns the expected totals. */
function god_stats_load_events() {
	for ( $i = 0; $i < 6; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer(
			god_stats_row(
				array(
					'sid' => 'tsid000' . ( $i % 3 ),
					'ns'  => $i < 2 ? 1 : 0,
					'nv'  => $i < 2 ? 1 : 0,
					'u'   => 1,
					'br'  => 'Chrome',
				)
			)
		);
	}
	for ( $i = 0; $i < 2; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 'p' => '/godtest-b' ) ) );
	}
	for ( $i = 0; $i < 3; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 't' => 'x', 'dur' => 1000, 'b' => 0, 'ex' => 1, 'vv' => 0 ) ) );
	}
	for ( $i = 0; $i < 2; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 't' => 'e', 'k' => 'tel', 'v' => '' ) ) );
	}
	for ( $i = 0; $i < 4; $i++ ) {
		God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 't' => 'g', 'g' => 'tg1' ) ) );
	}
	return array(
		'rows'     => 6 + 2 + 3 + 2 + 4,
		'views'    => 8,
		'exits'    => 3,
		'time_ms'  => 3000,
		'goals'    => 4,
		'events'   => 2,
		'sessions' => 2,
	);
}

function god_stats_totals() {
	global $wpdb;
	$p = $wpdb->prefix;
	$d = GOD_T_DAY;
	return array(
		'views'    => (int) $wpdb->get_var( "SELECT SUM(views) FROM {$p}god_seo_traffic WHERE day = '{$d}'" ), // phpcs:ignore
		'exits'    => (int) $wpdb->get_var( "SELECT SUM(exits) FROM {$p}god_seo_traffic WHERE day = '{$d}'" ), // phpcs:ignore
		'time_ms'  => (int) $wpdb->get_var( "SELECT SUM(time_ms) FROM {$p}god_seo_traffic WHERE day = '{$d}'" ), // phpcs:ignore
		'goals'    => (int) $wpdb->get_var( "SELECT SUM(hits) FROM {$p}god_seo_stats_goals WHERE day = '{$d}'" ), // phpcs:ignore
		'events'   => (int) $wpdb->get_var( "SELECT SUM(hits) FROM {$p}god_seo_stats_dims WHERE day = '{$d}' AND dim = 'event'" ), // phpcs:ignore
		'sessions' => (int) $wpdb->get_var( "SELECT SUM(hits) FROM {$p}god_seo_stats_dims WHERE day = '{$d}' AND dim = 'site' AND val = 'sessions'" ), // phpcs:ignore
	);
}

function god_stats_expected( $e ) {
	unset( $e['rows'] );
	return $e;
}

god_test( 'F09: schema has unique aggregate keys', function () {
	global $wpdb;
	God_Seo_Growth_Loader::maybe_upgrade();
	god_assert_same( God_Seo_Growth_Loader::DB_VERSION, get_option( 'god_seo_growth_db' ), 'db version recorded' );
	foreach ( array( 'god_seo_stats_dims' => 'uniq_dim', 'god_seo_stats_goals' => 'uniq_goal', 'god_seo_vitals' => 'uniq_pid', 'god_seo_traffic' => 'uniq_row' ) as $t => $k ) {
		$has = $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM {$wpdb->prefix}{$t} WHERE Key_name = %s AND Non_unique = 0", $k ) ); // phpcs:ignore
		god_assert( $has, "unique key {$k} on {$t}" );
	}
} );

god_test( 'F09: migration merges duplicate dims/goals before adding the unique key', function () {
	global $wpdb;
	$wpdb->suppress_errors( true );
	$p = $wpdb->prefix;
	try {
		$wpdb->query( "ALTER TABLE {$p}god_seo_stats_dims DROP INDEX uniq_dim" ); // phpcs:ignore
		$wpdb->query( "ALTER TABLE {$p}god_seo_stats_goals DROP INDEX uniq_goal" ); // phpcs:ignore
		foreach ( array( 3, 4 ) as $h ) {
			$wpdb->insert( "{$p}god_seo_stats_dims", array( 'day' => '2001-02-04', 'dim' => 'site', 'val' => 'dup', 'hits' => $h ) );
			$wpdb->insert( "{$p}god_seo_stats_goals", array( 'day' => '2001-02-04', 'goal' => 'tg1', 'path' => '/godtest-a', 'hits' => $h ) );
		}
		god_assert_same( 2, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}god_seo_stats_dims WHERE day = '2001-02-04'" ), 'precondition: duplicates' ); // phpcs:ignore
		god_assert( true === God_Seo_Growth_Data::create_tables(), 'migration succeeded' );
		god_assert_same( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}god_seo_stats_dims WHERE day = '2001-02-04'" ), 'dims merged' ); // phpcs:ignore
		god_assert_same( 7, (int) $wpdb->get_var( "SELECT hits FROM {$p}god_seo_stats_dims WHERE day = '2001-02-04'" ), 'dims hits summed' ); // phpcs:ignore
		god_assert_same( 7, (int) $wpdb->get_var( "SELECT hits FROM {$p}god_seo_stats_goals WHERE day = '2001-02-04'" ), 'goals hits summed' ); // phpcs:ignore
		god_assert( $wpdb->get_var( "SHOW INDEX FROM {$p}god_seo_stats_dims WHERE Key_name = 'uniq_dim'" ), 'unique key restored' ); // phpcs:ignore
	} finally {
		god_stats_cleanup();
		God_Seo_Growth_Data::create_tables();
		$wpdb->suppress_errors( false );
	}
} );

god_test( 'F09: DB failure keeps the batch, retry counts every event exactly once', function () {
	god_stats_sandbox(
		function ( $dir ) {
			global $wpdb;
			update_option( 'god_seo_stats_goals', array( array( 'id' => 'tg1', 'title' => 't', 'type' => 'click', 'target' => 'a' ) ) );
			$exp = god_stats_load_events();

			$break = function ( $q ) use ( $wpdb ) {
				return 0 === strpos( ltrim( $q ), 'INSERT INTO ' . $wpdb->prefix . 'god_seo_stats_goals' ) ? 'INSERT INTO god_seo_missing_table_xyz VALUES (1)' : $q;
			};
			add_filter( 'query', $break );
			$n = God_Seo_Growth_Tracker::aggregate_buffer();
			remove_filter( 'query', $break );

			god_assert_same( 0, $n, 'failed run reports nothing processed' );
			god_assert_same( 1, count( (array) glob( $dir . 'processing-*.php' ) ), 'processing file kept for retry' );
			god_assert_same( array_fill_keys( array_keys( god_stats_expected( $exp ) ), 0 ), god_stats_totals(), 'rolled back: nothing partially written' );

			$n = God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( $exp['rows'], $n, 'retry processes all rows' );
			god_assert_same( god_stats_expected( $exp ), god_stats_totals(), 'totals equal synthetic events' );
			god_assert_same( 0, count( (array) glob( $dir . 'processing-*.php' ) ), 'file removed after commit' );

			God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( god_stats_expected( $exp ), god_stats_totals(), 'extra run does not double count' );
		}
	);
} );

god_test( 'F09: leftover processing file from a crash is recovered; replay after commit is not double counted', function () {
	god_stats_sandbox(
		function ( $dir ) {
			update_option( 'god_seo_stats_goals', array( array( 'id' => 'tg1', 'title' => 't', 'type' => 'click', 'target' => 'a' ) ) );
			$exp = god_stats_load_events();
			// Simulate a crashed run: the buffer was rotated but never processed.
			rename( $dir . 'buffer.php', $dir . 'processing-1-crashed.php' );
			$copy = file_get_contents( $dir . 'processing-1-crashed.php' );
			// New events arrive meanwhile.
			God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 'p' => '/godtest-b' ) ) );

			$n = God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( $exp['rows'] + 1, $n, 'recovered file + fresh buffer processed' );
			$t = god_stats_totals();
			god_assert_same( $exp['views'] + 1, $t['views'], 'views include recovered batch' );

			// Crash after COMMIT but before unlink: the same-named file reappears.
			file_put_contents( $dir . 'processing-1-crashed.php', $copy );
			God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert_same( $t, god_stats_totals(), 'replayed committed batch ignored' );
			god_assert_same( 0, count( (array) glob( $dir . 'processing-*.php' ) ), 'replayed file acknowledged and removed' );
		}
	);
} );

god_test( 'F09: dims/goals upserts never create duplicate rows; worker lock excludes a second run', function () {
	god_stats_sandbox(
		function ( $dir ) {
			global $wpdb;
			update_option( 'god_seo_stats_goals', array( array( 'id' => 'tg1', 'title' => 't', 'type' => 'click', 'target' => 'a' ) ) );
			god_stats_load_events();
			God_Seo_Growth_Tracker::aggregate_buffer();
			god_stats_load_events();
			God_Seo_Growth_Tracker::aggregate_buffer();
			$p = $wpdb->prefix;
			god_assert_same( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT 1 FROM {$p}god_seo_stats_dims WHERE day = '" . GOD_T_DAY . "' GROUP BY dim, val HAVING COUNT(*) > 1) x" ), 'no duplicate dims' ); // phpcs:ignore
			god_assert_same( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT 1 FROM {$p}god_seo_stats_goals WHERE day = '" . GOD_T_DAY . "' GROUP BY goal, path HAVING COUNT(*) > 1) x" ), 'no duplicate goals' ); // phpcs:ignore
			god_assert_same( 8, (int) $wpdb->get_var( "SELECT SUM(hits) FROM {$p}god_seo_stats_goals WHERE day = '" . GOD_T_DAY . "'" ), 'goal hits accumulated across batches' ); // phpcs:ignore

			// A concurrent worker (lock held elsewhere) does nothing and leaves the buffer alone.
			god_stats_load_events();
			$lock = fopen( $dir . 'aggregate.lock', 'c' );
			flock( $lock, LOCK_EX | LOCK_NB );
			$n = God_Seo_Growth_Tracker::aggregate_buffer();
			flock( $lock, LOCK_UN );
			fclose( $lock );
			god_assert_same( 0, $n, 'second worker bails out' );
			god_assert( file_exists( $dir . 'buffer.php' ) && filesize( $dir . 'buffer.php' ) > 100, 'buffer untouched' );
		}
	);
} );

god_test( 'F16: realtime activity survives aggregation (bounded independent window)', function () {
	god_stats_sandbox(
		function ( $dir ) {
			update_option( 'god_seo_stats_goals', array( array( 'id' => 'tg1', 'title' => 't', 'type' => 'click', 'target' => 'a' ) ) );
			delete_option( 'god_seo_growth_live' );
			god_stats_load_events(); // sessions tsid0000..tsid0002
			God_Seo_Growth_Tracker::aggregate_buffer();
			god_assert( ! file_exists( $dir . 'buffer.php' ) || filesize( $dir . 'buffer.php' ) < 30, 'buffer drained' );
			$rt = God_Seo_Growth_Tracker::realtime();
			god_assert_same( 3, $rt['visitors'], 'recent sessions still visible after aggregation' );
			god_assert( isset( $rt['pages']['/godtest-a'] ), 'page shown' );
			$live = get_option( 'god_seo_growth_live' );
			god_assert( count( $live ) <= God_Seo_Growth_Tracker::LIVE_MAX, 'window bounded' );
		}
	);
} );

god_test( 'F17: vitals use a bounded uniform reservoir, one sample per page view, NULL for unsupported CLS', function () {
	god_stats_sandbox(
		function ( $dir ) {
			global $wpdb;
			for ( $i = 0; $i < 100; $i++ ) {
				God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 't' => 'x', 'dur' => 0, 'ex' => 0, 'vv' => 1, 'pid' => 'pid' . $i, 'lcp' => 1000 + $i, 'cls' => 5, 'inp' => 0, 'ttfb' => 100, 'fcp' => 500, 'fin' => 0 ) ) );
			}
			// Same page view reported twice (hidden, then final): only the final value is kept.
			God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 'p' => '/godtest-c', 't' => 'x', 'dur' => 0, 'ex' => 0, 'vv' => 1, 'pid' => 'again', 'lcp' => 1000, 'cls' => null, 'inp' => 0, 'ttfb' => 1, 'fcp' => 1, 'fin' => 0 ) ) );
			God_Seo_Growth_Tracker::append_buffer( god_stats_row( array( 'p' => '/godtest-c', 't' => 'x', 'dur' => 0, 'ex' => 0, 'vv' => 1, 'pid' => 'again', 'lcp' => 2000, 'cls' => null, 'inp' => 0, 'ttfb' => 1, 'fcp' => 1, 'fin' => 1 ) ) );
			God_Seo_Growth_Tracker::aggregate_buffer();
			$p = $wpdb->prefix;
			god_assert_same( God_Seo_Growth_Tracker::VITALS_PER_KEY, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}god_seo_vitals WHERE day = '" . GOD_T_DAY . "' AND path = '/godtest-a'" ), 'reservoir cap' ); // phpcs:ignore
			$late = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}god_seo_vitals WHERE day = '" . GOD_T_DAY . "' AND path = '/godtest-a' AND lcp >= 1040" ); // phpcs:ignore
			god_assert( $late > 0, 'sample is not just the first 40 events' );
			$row = $wpdb->get_row( "SELECT lcp, cls FROM {$p}god_seo_vitals WHERE day = '" . GOD_T_DAY . "' AND path = '/godtest-c'", ARRAY_A ); // phpcs:ignore
			god_assert_same( 2000, (int) $row['lcp'], 'final value wins' );
			god_assert_same( null, $row['cls'], 'unsupported CLS stored as NULL' );
			$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}god_seo_vitals WHERE day = '" . GOD_T_DAY . "' AND path = '/godtest-c'" ); // phpcs:ignore
			god_assert_same( 1, $n, 'one row per page view' );
		}
	);
} );

god_test( 'F15: collector validates goal IDs, session IDs and cls', function () {
	$goals = get_option( 'god_seo_stats_goals', null );
	update_option( 'god_seo_stats_goals', array( array( 'id' => 'tg1', 'title' => 't', 'type' => 'click', 'target' => 'a' ) ) );
	try {
		$ok = array( 't' => 'g', 'p' => '/x', 'sid' => 'abcd1234', 'g' => 'tg1' );
		god_assert( is_array( God_Seo_Growth_Tracker::sanitize_beacon( $ok ) ), 'configured goal accepted' );
		god_assert_same( null, God_Seo_Growth_Tracker::sanitize_beacon( array_merge( $ok, array( 'g' => 'forged' ) ) ), 'unknown goal rejected' );
		god_assert_same( null, God_Seo_Growth_Tracker::sanitize_beacon( array_merge( $ok, array( 'g' => 'wc_checkout' ) ) ), 'server-side goals cannot be forged' );
		god_assert_same( null, God_Seo_Growth_Tracker::sanitize_beacon( array_merge( $ok, array( 'sid' => '' ) ) ), 'missing session id rejected' );
		god_assert_same( null, God_Seo_Growth_Tracker::sanitize_beacon( array_merge( $ok, array( 'sid' => 'bad id!' ) ) ), 'malformed session id rejected' );
		god_assert_same( null, God_Seo_Growth_Tracker::sanitize_beacon( array_merge( $ok, array( 'sid' => array( 'x' ) ) ) ), 'array session id rejected' );
		$x = array( 't' => 'x', 'p' => '/x', 'sid' => 'abcd1234', 'vv' => 1, 'lcp' => 1200, 'pid' => 'p1p1p1p1', 'fin' => 1 );
		$r = God_Seo_Growth_Tracker::sanitize_beacon( $x );
		god_assert_same( null, $r['cls'], 'absent CLS is missing, not 0' );
		god_assert_same( 1, $r['fin'], 'final flag kept' );
		god_assert_same( 0, God_Seo_Growth_Tracker::sanitize_beacon( array_merge( $x, array( 'cls' => 0 ) ) )['cls'], 'real zero CLS kept' );
	} finally {
		null === $goals ? delete_option( 'god_seo_stats_goals' ) : update_option( 'god_seo_stats_goals', $goals );
	}
} );

god_test( 'F15: collector rejects cross-origin beacons and floods', function () {
	global $wpdb;
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	god_assert( God_Seo_Growth_Tracker::origin_allowed( '', '' ), 'no headers allowed' );
	god_assert( God_Seo_Growth_Tracker::origin_allowed( 'https://' . $host, '' ), 'own origin allowed' );
	god_assert( God_Seo_Growth_Tracker::origin_allowed( '', 'https://' . $host . '/page/' ), 'own referer allowed' );
	god_assert( ! God_Seo_Growth_Tracker::origin_allowed( 'https://evil.example', '' ), 'foreign origin rejected' );
	god_assert( ! God_Seo_Growth_Tracker::origin_allowed( '', 'https://evil.example/p' ), 'foreign referer rejected' );
	god_assert( ! God_Seo_Growth_Tracker::origin_allowed( 'null', '' ), 'opaque origin rejected' );

	$ip = 'godtest-ip-' . wp_generate_password( 6, false );
	// Without a persistent object cache the limiter is file-based (no DB write per beacon).
	for ( $i = 0; $i < God_Seo_Growth_Tracker::RATE_LIMIT; $i++ ) {
		god_assert( ! God_Seo_Growth_Tracker::rate_limited( $ip ), 'under the limit #' . $i );
	}
	god_assert( God_Seo_Growth_Tracker::rate_limited( $ip ), 'over the limit blocked' );
	god_assert( ! God_Seo_Growth_Tracker::rate_limited( $ip . 'other' ), 'other IP unaffected' );
	$stored = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%god_seo_rl_%'" ); // phpcs:ignore
	foreach ( $stored as $name ) {
		god_assert_not_contains( $ip, $name, 'raw IP is not stored' );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%god_seo_rl_%'" ); // phpcs:ignore
	wp_cache_flush();
} );

god_test( 'F15: buffer size cap is enforced under the append lock', function () {
	god_stats_sandbox(
		function ( $dir ) {
			$f = $dir . 'buffer.php';
			file_put_contents( $f, God_Seo_Growth_Tracker::BUFFER_HEADER . str_repeat( 'x', God_Seo_Growth_Tracker::MAX_BUFFER_BYTES ) . "\n" );
			$before = filesize( $f );
			God_Seo_Growth_Tracker::append_buffer( god_stats_row( array() ) );
			clearstatcache();
			god_assert_same( $before, filesize( $f ), 'full buffer rejects more rows' );
			unlink( $f );
			God_Seo_Growth_Tracker::append_buffer( god_stats_row( array() ) );
			god_assert( 0 === strpos( file_get_contents( $f ), God_Seo_Growth_Tracker::BUFFER_HEADER ), 'new buffer starts with the guard header' );
		}
	);
} );

god_test( 'F15: CSV export quotes hostile paths and neutralizes formulas', function () {
	global $wpdb;
	$hostile = '/godtest-a"' . "\n" . '=HYPERLINK("x")';
	$today   = current_time( 'Y-m-d' );
	$post_id = wp_insert_post( array( 'post_title' => '=HYPERLINK("http://evil.example","x")', 'post_status' => 'publish' ) );
	$wpdb->insert( $wpdb->prefix . 'god_seo_traffic', array( 'day' => $today, 'path' => rawurlencode( $hostile ), 'source' => 'godtest', 'device' => 'desktop', 'views' => 5000, 'post_id' => 0 ) );
	$wpdb->insert( $wpdb->prefix . 'god_seo_traffic', array( 'day' => $today, 'path' => '/godtest-title', 'source' => 'godtest', 'device' => 'desktop', 'views' => 4999, 'post_id' => $post_id ) );
	try {
		$csv = God_Seo_Growth_Statistics::export_csv();
		$raw = substr( $csv['download']['content'], 3 ); // Strip BOM.
		$fh  = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $raw );
		rewind( $fh );
		$rows = array();
		while ( false !== ( $r = fgetcsv( $fh ) ) ) {
			$rows[] = $r;
		}
		fclose( $fh );
		$hit = null;
		$ttl = null;
		foreach ( $rows as $r ) {
			if ( isset( $r[0] ) && false !== strpos( $r[0], 'HYPERLINK("x")' ) ) {
				$hit = $r;
			}
			if ( isset( $r[0] ) && '/godtest-title' === $r[0] ) {
				$ttl = $r;
			}
		}
		god_assert( $hit, 'hostile path present as one record' );
		god_assert_same( 8, count( $hit ), 'row did not split into extra cells' );
		god_assert_same( $hostile, $hit[0], 'cell round-trips exactly' );
		god_assert_contains( '""', $raw, 'embedded quotes doubled' );
		god_assert_same( '5000', $hit[2], 'metrics stay in their own columns' );
		god_assert( $ttl && 0 === strpos( $ttl[1], "'=HYPERLINK(" ), 'formula title prefixed with a single quote' );

		foreach ( array( '=1+1', '+1', '-1', '@SUM(A1)', "\tx", "\rx" ) as $f ) {
			god_assert_same( "'" . $f, God_Seo_Growth_Statistics::csv_safe_cell( $f ), 'neutralized ' . json_encode( $f ) );
		}
		god_assert_same( '/normal', God_Seo_Growth_Statistics::csv_safe_cell( '/normal' ), 'plain cell untouched' );
		god_assert_same( 5, God_Seo_Growth_Statistics::csv_safe_cell( 5 ), 'numbers untouched' );
	} finally {
		wp_delete_post( $post_id, true );
		god_stats_cleanup();
	}
} );

god_test( 'F18: cookieless mode ignores the attribution cookie', function () {
	$saved   = get_option( 'god_seo_growth', null );
	$cookie  = isset( $_COOKIE['god_seo_src'] ) ? $_COOKIE['god_seo_src'] : null;
	$order   = new class() {
		public $meta = array();
		public function update_meta_data( $k, $v ) {
			$this->meta[ $k ] = $v;
		}
		public function save_meta_data() {}
	};
	$_COOKIE['god_seo_src'] = rawurlencode( 'organic|google|/landing' );
	try {
		update_option( 'god_seo_growth', array( 'stats_cookieless' => 1 ), false );
		God_Seo_Growth_Tracker::attribute_order( $order );
		god_assert_same( array(), $order->meta, 'cookieless: cookie not consumed' );
		update_option( 'god_seo_growth', array( 'stats_cookieless' => 0 ), false );
		God_Seo_Growth_Tracker::attribute_order( $order );
		god_assert_same( 'organic', $order->meta['_god_seo_channel'], 'normal mode attributes the order' );
	} finally {
		null === $saved ? delete_option( 'god_seo_growth' ) : update_option( 'god_seo_growth', $saved, false );
		null === $cookie ? ( function () {
			unset( $_COOKIE['god_seo_src'] );
		} )() : $_COOKIE['god_seo_src'] = $cookie;
	}
} );

god_test( 'F18: 404 log has time-based retention', function () {
	global $wpdb;
	if ( ! class_exists( 'God_Seo_Monitor_404' ) ) {
		require_once GOD_SEO_PATH . 'includes/modules/class-monitor-404.php';
	}
	$table = $wpdb->prefix . 'god_seo_404_logs';
	if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
		return; // Table not installed in this environment.
	}
	$old = gmdate( 'Y-m-d H:i:s', time() - 200 * DAY_IN_SECONDS );
	$new = gmdate( 'Y-m-d H:i:s' );
	$wpdb->insert( $table, array( 'uri' => '/godtest-old-404', 'hits' => 1, 'created_at' => $old, 'accessed_at' => $old ) );
	$wpdb->insert( $table, array( 'uri' => '/godtest-new-404', 'hits' => 1, 'created_at' => $new, 'accessed_at' => $new ) );
	try {
		God_Seo_Monitor_404::prune_old();
		god_assert_same( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE uri = '/godtest-old-404'" ), 'old row removed' ); // phpcs:ignore
		god_assert_same( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE uri = '/godtest-new-404'" ), 'recent row kept' ); // phpcs:ignore
	} finally {
		$wpdb->query( "DELETE FROM {$table} WHERE uri LIKE '/godtest-%'" ); // phpcs:ignore
	}
} );

god_test( 'dashboard widget renders 6 balanced KPIs and bidi-isolated top pages', function () {
	global $wpdb;
	$today   = current_time( 'Y-m-d' );
	$t_traf  = $wpdb->prefix . 'god_seo_traffic';
	$post_id = wp_insert_post(
		array(
			'post_title'  => 'کاور Silicone Cover مناسب گوشی Galaxy A52',
			'post_status' => 'publish',
			'post_type'   => 'post',
		)
	);
	try {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t_traf} WHERE day = %s AND path IN ('/godtest-shop/', '/godtest-mixed/')", $today ) ); // phpcs:ignore
		$wpdb->insert(
			$t_traf,
			array(
				'day'     => $today,
				'path'    => '/godtest-shop/',
				'post_id' => 0,
				'channel' => 'organic',
				'views'   => 12,
				'entries' => 4,
			)
		);
		$wpdb->insert(
			$t_traf,
			array(
				'day'     => $today,
				'path'    => '/godtest-mixed/',
				'post_id' => (int) $post_id,
				'channel' => 'ai',
				'views'   => 6,
				'entries' => 2,
			)
		);
		ob_start();
		God_Seo_Growth_Statistics::dashboard_widget();
		$html = (string) ob_get_clean();

		god_assert_same( 6, substr_count( $html, 'class="god-dw-kpi"' ), '6 balanced KPI tiles rendered' );
		god_assert( 1 === preg_match( '/امروز\s+[۰-۹]{4}\/[۰-۹]{2}\/[۰-۹]{2}/u', $html ), 'Jalali date rendered cleanly in Persian digits' );
		god_assert_contains( '<bdi dir="ltr">AI</bdi>', $html, 'AI label isolated cleanly against RTL digits' );
		god_assert_contains( '<code class="god-dw-path" dir="ltr">/godtest-shop/</code>', $html, 'raw path isolated LTR' );
		god_assert_contains( '<bdi dir="auto">کاور Silicone Cover مناسب گوشی Galaxy A52</bdi>', $html, 'mixed post title isolated with bdi' );
		god_assert_contains( 'page=god-statistics', $html, 'canonical statistics workspace CTA link' );
	} finally {
		if ( $post_id && ! is_wp_error( $post_id ) ) {
			wp_delete_post( (int) $post_id, true );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t_traf} WHERE day = %s AND path IN ('/godtest-shop/', '/godtest-mixed/')", $today ) ); // phpcs:ignore
	}
} );
