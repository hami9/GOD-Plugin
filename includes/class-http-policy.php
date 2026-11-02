<?php
/**
 * Shared outbound HTTP policy.
 *
 * Every server-side request whose destination can be influenced by a user,
 * by post content or by settings goes through this class. It enforces:
 *  - http/https only, no embedded credentials, standard ports;
 *  - the destination (and every redirect hop) must resolve to public IPs,
 *    unless it is this site's own host and the caller allows that;
 *  - TLS verification is always on (a development escape hatch exists via
 *    the GOD_SEO_HTTP_INSECURE_LOCAL constant, for this site's own host only);
 *  - bounded response size.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Http_Policy {

	const ALLOWED_PORTS = array( 80, 443, 8080, 8443 );

	/**
	 * Is the host this WordPress site's own host (ignoring a leading www.)?
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	public static function is_own_host( $host ) {
		$own  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$norm = function ( $h ) {
			return strtolower( preg_replace( '/^www\./i', '', trim( (string) $h, '[]' ) ) );
		};
		return '' !== (string) $host && $norm( $host ) === $norm( $own );
	}

	/**
	 * Is the IP a public, routable address?
	 *
	 * @param string $ip IPv4/IPv6.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		$ip = trim( (string) $ip, '[]' );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		// Ranges PHP does not flag on every version: CGNAT, benchmark, IPv4-mapped/ULA/link-local IPv6, 0/8.
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			$deny = array(
				array( '0.0.0.0', 8 ),
				array( '100.64.0.0', 10 ),
				array( '127.0.0.0', 8 ),
				array( '169.254.0.0', 16 ),
				array( '198.18.0.0', 15 ),
				array( '224.0.0.0', 4 ),
				array( '240.0.0.0', 4 ),
			);
			foreach ( $deny as $range ) {
				$mask = -1 << ( 32 - $range[1] );
				if ( ( $long & $mask ) === ( ip2long( $range[0] ) & $mask ) ) {
					return false;
				}
			}
			return true;
		}
		return self::is_public_ipv6( $ip );
	}

	/**
	 * IPv6 check on the packed address, so every textual form is handled.
	 * Embedded IPv4 (mapped, compatible, NAT64, 6to4) is unpacked and re-checked.
	 *
	 * @param string $ip IPv6 address.
	 * @return bool
	 */
	private static function is_public_ipv6( $ip ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $bin || 16 !== strlen( $bin ) ) {
			return false;
		}
		$b      = array_values( unpack( 'C16', $bin ) );
		$v4_at  = function ( $offset ) use ( $bin ) {
			return inet_ntop( substr( $bin, $offset, 4 ) );
		};
		$zero10 = str_repeat( "\0", 10 );

		// ::/96 (unspecified, loopback, IPv4-compatible) and ::ffff:0:0/96 (IPv4-mapped).
		if ( str_repeat( "\0", 12 ) === substr( $bin, 0, 12 ) || ( $zero10 === substr( $bin, 0, 10 ) && 0xff === $b[10] && 0xff === $b[11] ) ) {
			return self::is_public_ip( $v4_at( 12 ) );
		}
		// 64:ff9b::/96 NAT64 and 64:ff9b:1::/48 local-use NAT64.
		if ( 0x00 === $b[0] && 0x64 === $b[1] && 0xff === $b[2] && 0x9b === $b[3] ) {
			return ( 0 === $b[4] && 0 === $b[5] ) ? self::is_public_ip( $v4_at( 12 ) ) : false;
		}
		// 2002::/16 6to4: IPv4 in bytes 2-5.
		if ( 0x20 === $b[0] && 0x02 === $b[1] ) {
			return self::is_public_ip( $v4_at( 2 ) );
		}
		// 2001::/32 Teredo (obfuscated IPv4) and 2001:db8::/32 documentation.
		if ( 0x20 === $b[0] && 0x01 === $b[1] && ( ( 0 === $b[2] && 0 === $b[3] ) || ( 0x0d === $b[2] && 0xb8 === $b[3] ) ) ) {
			return false;
		}
		// fc00::/7 unique-local, fe80::/10 link-local, fec0::/10 site-local, ff00::/8 multicast.
		if ( 0xfc === ( $b[0] & 0xfe ) || 0xfe === $b[0] || 0xff === $b[0] ) {
			return false;
		}
		// 100::/64 discard-only.
		if ( 0x01 === $b[0] && 0x00 === $b[1] && str_repeat( "\0", 6 ) === substr( $bin, 2, 6 ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Resolve a host to its IPs (A + AAAA). Filterable for tests.
	 *
	 * @param string $host Host.
	 * @return string[]
	 */
	public static function resolve( $host ) {
		$host = trim( (string) $host, '[]' );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		$pre = apply_filters( 'god_seo_http_policy_resolve', null, $host );
		if ( is_array( $pre ) ) {
			return $pre;
		}
		$ips = array();
		$v4  = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( is_array( $v4 ) ) {
			$ips = $v4;
		}
		if ( function_exists( 'dns_get_record' ) && defined( 'DNS_AAAA' ) ) {
			$v6 = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( is_array( $v6 ) ) {
				foreach ( $v6 as $rec ) {
					if ( ! empty( $rec['ipv6'] ) ) {
						$ips[] = $rec['ipv6'];
					}
				}
			}
		}
		return array_values( array_unique( $ips ) );
	}

	/**
	 * Validate a destination URL.
	 *
	 * @param string $url    URL.
	 * @param array  $policy allow_self (bool, default true), require_https (bool, default false).
	 * @return true|WP_Error
	 */
	public static function validate( $url, $policy = array() ) {
		$policy = wp_parse_args(
			$policy,
			array(
				'allow_self'    => true,
				'require_https' => false,
			)
		);
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'god_seo_url_invalid', 'آدرس نامعتبر است.' );
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'god_seo_url_scheme', 'فقط آدرس‌های http/https مجاز است.' );
		}
		if ( $policy['require_https'] && 'https' !== $scheme ) {
			return new WP_Error( 'god_seo_url_https', 'این آدرس باید https باشد.' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new WP_Error( 'god_seo_url_userinfo', 'آدرس نباید شامل نام کاربری یا رمز باشد.' );
		}
		$host = $parts['host'];
		if ( $policy['allow_self'] && self::is_own_host( $host ) ) {
			return true;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $port, (array) apply_filters( 'god_seo_http_policy_ports', self::ALLOWED_PORTS ), true ) ) {
			return new WP_Error( 'god_seo_url_port', 'پورت مقصد مجاز نیست.' );
		}
		$ips = self::resolve( $host );
		if ( empty( $ips ) ) {
			return new WP_Error( 'god_seo_url_dns', 'نام میزبان قابل شناسایی نیست.' );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new WP_Error( 'god_seo_url_private', 'درخواست به آدرس‌های داخلی/خصوصی مجاز نیست.' );
			}
		}
		return true;
	}

	/**
	 * TLS verification for a URL. Always true, except this site's own host
	 * when GOD_SEO_HTTP_INSECURE_LOCAL is defined (local development only).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function ssl_verify( $url ) {
		if ( defined( 'GOD_SEO_HTTP_INSECURE_LOCAL' ) && GOD_SEO_HTTP_INSECURE_LOCAL && self::is_own_host( wp_parse_url( $url, PHP_URL_HOST ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Policy-checked wp_remote_request. Redirects are followed manually and
	 * every hop is re-validated.
	 *
	 * @param string $url    URL.
	 * @param array  $args   wp_remote_request args (sslverify is forced by policy).
	 * @param array  $policy See validate(); plus max_redirects (int, default 5).
	 * @return array|WP_Error Response array; $response['god_seo_final_url'] and ['god_seo_redirects'] added.
	 */
	public static function request( $url, $args = array(), $policy = array() ) {
		$max_redirects = isset( $policy['max_redirects'] ) ? (int) $policy['max_redirects'] : 5;
		$follow        = ! isset( $args['redirection'] ) || (int) $args['redirection'] > 0;
		$args          = wp_parse_args(
			$args,
			array(
				'timeout'             => 15,
				'limit_response_size' => 5 * MB_IN_BYTES,
			)
		);
		$args['redirection'] = 0;
		$hops                = array();
		$current             = $url;
		for ( $i = 0; $i <= $max_redirects; $i++ ) {
			$ok = self::validate( $current, $policy );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$args['sslverify'] = self::ssl_verify( $current );
			$pin               = self::pin_resolved_ip( $current );
			$resp              = wp_remote_request( $current, $args );
			if ( $pin ) {
				remove_action( 'http_api_curl', $pin, 10 );
			}
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$loc  = wp_remote_retrieve_header( $resp, 'location' );
			if ( $follow && $code >= 300 && $code < 400 && $loc ) {
				$next   = WP_Http::make_absolute_url( is_array( $loc ) ? end( $loc ) : $loc, $current );
				$hops[] = array(
					'url'    => $current,
					'status' => $code,
				);
				$current = $next;
				continue;
			}
			$resp['god_seo_final_url'] = $current;
			$resp['god_seo_redirects'] = $hops;
			return $resp;
		}
		return new WP_Error( 'god_seo_too_many_redirects', 'تعداد ریدایرکت‌ها بیش از حد مجاز است.' );
	}

	/**
	 * DNS-rebinding guard: when cURL performs the request, connect to the IP that
	 * validate() just approved instead of resolving the name a second time.
	 * Returns the hooked callback (to remove after the request) or null.
	 *
	 * @param string $url Validated URL.
	 * @return callable|null
	 */
	private static function pin_resolved_ip( $url ) {
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? trim( $parts['host'], '[]' ) : '';
		if ( '' === $host || filter_var( $host, FILTER_VALIDATE_IP ) || self::is_own_host( $host ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return null;
		}
		$ips = self::resolve( $host );
		if ( empty( $ips ) ) {
			return null;
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return null; // validate() will reject on the next hop; never pin a private IP.
			}
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === strtolower( (string) $parts['scheme'] ) ? 443 : 80 );
		$ip   = $ips[0];
		$pin  = function ( $handle ) use ( $host, $port, $ip ) {
			$addr = false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip;
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':' . $port . ':' . $addr ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		add_action( 'http_api_curl', $pin, 10, 1 );
		return $pin;
	}

	/**
	 * Validate a custom AI provider base URL: https, public host, never this site.
	 *
	 * @param string $url Base URL.
	 * @return true|WP_Error
	 */
	public static function validate_ai_endpoint( $url ) {
		$require_https = (bool) apply_filters( 'god_seo_ai_endpoint_require_https', true );
		return self::validate(
			$url,
			array(
				'allow_self'    => false,
				'require_https' => $require_https,
			)
		);
	}
}
