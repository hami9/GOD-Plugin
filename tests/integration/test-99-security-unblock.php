<?php

// GOD Security: exact blocked-IP list, one-tap unblock, unblock + whitelist and IP lookup sheet.

god_test( 'Security: unblock clears block rule, login lockout and strike history', function () {
	God_Seo_Security_Loader::maybe_upgrade();
	$ip   = '203.0.113.150';
	$hash = God_Seo_Security_Loader::ip_hash( $ip );
	God_Seo_Security_Data::unblock_ip( $ip, false );
	God_Seo_Security_Data::save_settings( array( 'brute_force_enabled' => 1 ) );

	// Employee mistypes the password enough times -> lockout transient + bruteforce block rule.
	God_Seo_Security_Login::apply_lockout( $ip, 'staff typo' );
	$st = God_Seo_Security_Data::ip_status( $ip );
	god_assert( $st['blocked'], 'IP is blocked after lockout' );
	god_assert( $st['lockout_secs'] > 0, 'Login lockout is active' );
	god_assert_same( 'bruteforce', $st['block_rules'][0]['source'] );

	$found = false;
	foreach ( God_Seo_Security_Data::rules_detailed( 'block' ) as $r ) {
		if ( $r['ip_cidr'] === $ip ) {
			$found = true;
			god_assert( ! empty( $r['created_at'] ), 'Detailed rule exposes created_at' );
		}
	}
	god_assert( $found, 'Blocked IP appears in exact block list' );

	$res = God_Seo_Security_Reports::handle_action( 'sec_ip_unblock', array( 'ip' => $ip ) );
	god_assert( ! empty( $res['ok'] ), 'Unblock action succeeds' );
	$st = God_Seo_Security_Data::ip_status( $ip );
	god_assert( ! $st['blocked'], 'IP no longer blocked' );
	god_assert_same( 0, $st['lockout_secs'], 'Login lockout cleared' );
	god_assert_same( 0, (int) get_transient( 'god_sec_esc_' . $hash ), 'Strike ladder reset' );
	god_assert( ! $st['whitelisted'], 'Plain unblock does not whitelist' );

	$_SERVER['REMOTE_ADDR'] = $ip;
	God_Seo_Security_Loader::reset_ip_cache();
	$auth = God_Seo_Security_Login::check_brute_force_before_auth( null, 'staff', 'pass' );
	god_assert( ! is_wp_error( $auth ), 'Unblocked employee can log in again' );
} );

god_test( 'Security: deleting a block rule by ID also lifts the login lockout', function () {
	$ip = '203.0.113.151';
	God_Seo_Security_Data::unblock_ip( $ip, false );
	God_Seo_Security_Login::apply_lockout( $ip, 'typo' );
	$rule_id = 0;
	foreach ( God_Seo_Security_Data::rules_detailed( 'block' ) as $r ) {
		if ( $r['ip_cidr'] === $ip ) {
			$rule_id = (int) $r['id'];
		}
	}
	god_assert( $rule_id > 0, 'Lockout created a block rule' );
	God_Seo_Security_Data::delete_rule( $rule_id );
	god_assert_same( 0, God_Seo_Security_Login::lockout_remaining( $ip ), 'delete_rule clears lockout transient' );
} );

god_test( 'Security: unblock + whitelist by rule ID, ranges are never whitelisted', function () {
	$ip = '203.0.113.152';
	God_Seo_Security_Data::unblock_ip( $ip, false );
	God_Seo_Security_Firewall::record_suspicious_hit( $ip, 50, 'test autoban' );
	$st = God_Seo_Security_Data::ip_status( $ip );
	god_assert( $st['blocked'], 'WAF auto-ban blocked the IP' );
	$rule_id = (int) $st['block_rules'][0]['id'];

	$res = God_Seo_Security_Reports::handle_action( 'sec_ip_unblock_allow', array( 'id' => $rule_id ) );
	god_assert( ! empty( $res['ok'] ), 'Unblock + whitelist succeeds' );
	$st = God_Seo_Security_Data::ip_status( $ip );
	god_assert( $st['whitelisted'] && ! $st['blocked'], 'IP is whitelisted and free' );
	god_assert( empty( $st['block_rules'] ), 'Block rule removed' );

	// Whitelisted IP is never auto-banned again.
	$again = God_Seo_Security_Firewall::record_suspicious_hit( $ip, 50, 'again' );
	god_assert( ! $again['banned'], 'Whitelisted IP is not re-banned' );

	// A range block cannot be bulk-whitelisted.
	God_Seo_Security_Data::add_rule( 'block', '198.51.100.0/24', 'range test', 'manual' );
	$range = God_Seo_Security_Data::unblock_ip( '198.51.100.0/24', true );
	god_assert( empty( $range['ok'] ), 'Range is refused for whitelist' );
	$plain = God_Seo_Security_Data::unblock_ip( '198.51.100.0/24', false );
	god_assert( ! empty( $plain['ok'] ) && 1 === (int) $plain['removed'], 'Range can be unblocked' );

	foreach ( God_Seo_Security_Data::rules_detailed( 'allow' ) as $r ) {
		if ( $r['ip_cidr'] === $ip ) {
			God_Seo_Security_Data::delete_rule( (int) $r['id'] );
		}
	}
} );

god_test( 'Security: IP lookup returns detail sheet and report lists exact blocked IPs', function () {
	$ip = '203.0.113.153';
	God_Seo_Security_Data::unblock_ip( $ip, false );
	God_Seo_Security_Data::add_rule( 'block', $ip, 'manual review', 'manual', 60 );

	$res = God_Seo_Security_Reports::handle_action( 'sec_ip_lookup', array( 'ip' => $ip ) );
	god_assert( ! empty( $res['ok'] ) && ! empty( $res['sheet']['items'] ), 'Lookup returns sheet items' );
	$acts = wp_list_pluck( $res['sheet']['actions'], 'action' );
	god_assert( in_array( 'sec_ip_unblock', $acts, true ), 'Sheet offers unblock' );
	god_assert( in_array( 'sec_ip_unblock_allow', $acts, true ), 'Sheet offers unblock + whitelist' );

	$bad = God_Seo_Security_Reports::handle_action( 'sec_ip_lookup', array( 'ip' => '1.2.3.***' ) );
	god_assert( empty( $bad['ok'] ), 'Masked IP rejected by lookup' );

	$report = God_Seo_Security_Reports::report_ips();
	$hit    = false;
	foreach ( $report['sections'] as $sec ) {
		if ( 'table' === $sec['type'] && 'blocked-ips' === $sec['id'] ) {
			foreach ( $sec['rows'] as $row ) {
				if ( $row['ip'] === $ip ) {
					$hit = true;
					god_assert( ! empty( $row['_detail'] ), 'Row has detail pairs for mobile sheet' );
					god_assert( (int) $row['_args']['id'] > 0, 'Row action args carry rule id' );
				}
			}
		}
	}
	god_assert( $hit, 'Exact blocked IP listed in report' );
	God_Seo_Security_Data::unblock_ip( $ip, false );
} );
