<?php
/**
 * HTTP + HTML helpers for audits: timed fetches (real TTFB via cURL when
 * available), parallel HEAD requests and a tolerant UTF-8 DOM parser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Http {

	const MOBILE_UA  = 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 GODSEO-Audit';
	const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 GODSEO-Audit';

	/**
	 * Is the URL on this site?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_internal( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$own  = wp_parse_url( home_url(), PHP_URL_HOST );
		return ! $host || strtolower( preg_replace( '/^www\./', '', $host ) ) === strtolower( preg_replace( '/^www\./', '', (string) $own ) );
	}

	/**
	 * Fetch a URL and return status, headers, body and timings.
	 *
	 * @param string $url     URL.
	 * @param array  $args    mobile (bool), method, follow (bool), timeout, max_bytes, bypass_cache (bool).
	 * @return array{ok:bool,status:int,headers:array,body:string,ttfb:int,total:int,size:int,final_url:string,redirects:array,error:string}
	 */
	public static function fetch( $url, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'mobile'       => true,
				'method'       => 'GET',
				'follow'       => true,
				'timeout'      => 20,
				'max_bytes'    => 3 * MB_IN_BYTES,
				'bypass_cache' => false,
			)
		);

		if ( $args['bypass_cache'] ) {
			$url = add_query_arg( 'god_nocache', wp_rand( 1000, 999999 ), $url );
		}

		$result = array(
			'ok'             => false,
			'status'         => 0,
			'headers'        => array(),
			'body'           => '',
			'ttfb'           => 0,
			'ttfb_available' => false, // True only when a real TTFB was measured (cURL).
			'total'          => 0,
			'size'           => 0,
			'final_url'      => $url,
			'redirects'      => array(),
			'error'          => '',
		);

		// Both paths below validate every hop and connect only to the IP approved
		// in that same check (one DNS lookup per hop: no rebinding window).
		if ( function_exists( 'curl_init' ) ) {
			return self::fetch_curl( $url, $args, $result );
		}

		$start = microtime( true );
		$resp  = God_Seo_Http_Policy::request(
			$url,
			array(
				'method'              => $args['method'],
				'timeout'             => $args['timeout'],
				'redirection'         => $args['follow'] ? 5 : 0,
				'user-agent'          => $args['mobile'] ? self::MOBILE_UA : self::DESKTOP_UA,
				'limit_response_size' => $args['max_bytes'],
				'headers'             => array( 'Accept-Encoding' => 'gzip, deflate' ),
			),
			array( 'allow_self' => true )
		);
		$elapsed = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $resp ) ) {
			$result['error'] = $resp->get_error_message();
			return $result;
		}
		$headers = array();
		foreach ( wp_remote_retrieve_headers( $resp ) as $k => $v ) {
			$headers[ strtolower( $k ) ] = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
		}
		$result['ok']        = true;
		$result['status']    = (int) wp_remote_retrieve_response_code( $resp );
		$result['headers']   = $headers;
		$result['body']      = (string) wp_remote_retrieve_body( $resp );
		$result['ttfb']      = 0; // Total time includes the body download; TTFB is not measurable without cURL.
		$result['total']     = $elapsed;
		$result['size']      = strlen( $result['body'] );
		$result['final_url'] = isset( $resp['god_seo_final_url'] ) ? $resp['god_seo_final_url'] : $url;
		if ( ! empty( $resp['god_seo_redirects'] ) ) {
			$result['redirects'] = array_fill( 0, count( $resp['god_seo_redirects'] ), 'redirect' );
		}
		return $result;
	}

	/**
	 * cURL implementation (real TTFB = CURLINFO_STARTTRANSFER_TIME of the final hop).
	 * Redirects are followed manually so every hop is validated; the body is capped
	 * during transfer; the validated IP is pinned to defeat DNS rebinding.
	 *
	 * @param string $url    URL.
	 * @param array  $args   Args.
	 * @param array  $result Result skeleton.
	 * @return array
	 */
	private static function fetch_curl( $url, $args, $result ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions
		$current   = $url;
		$total_ms  = 0;
		$redirects = array();
		for ( $hop = 0; $hop <= 5; $hop++ ) {
			$target = God_Seo_Http_Policy::check( $current, array( 'allow_self' => true ) );
			if ( is_wp_error( $target ) ) {
				$result['error'] = $target->get_error_message();
				return $result;
			}
			if ( $target['pin'] && ( ! defined( 'CURLOPT_RESOLVE' ) || ( defined( 'WP_PROXY_HOST' ) && WP_PROXY_HOST ) ) ) {
				$result['error'] = God_Seo_Http_Policy::pin_unavailable_error()->get_error_message();
				return $result;
			}
			$headers   = array();
			$body      = '';
			$truncated = false;
			$max       = (int) $args['max_bytes'];
			$verify    = God_Seo_Http_Policy::ssl_verify( $current );
			$ch        = curl_init( $current );
			if ( false === $ch ) {
				$result['error'] = 'خطا در مقداردهی اولیه cURL برای آدرس درخواستی.';
				return $result;
			}
			curl_setopt_array(
				$ch,
				array(
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_FOLLOWLOCATION => false,
					CURLOPT_TIMEOUT        => (int) $args['timeout'],
					CURLOPT_CONNECTTIMEOUT => 8,
					CURLOPT_USERAGENT      => $args['mobile'] ? self::MOBILE_UA : self::DESKTOP_UA,
					CURLOPT_SSL_VERIFYPEER => $verify,
					CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
					CURLOPT_ENCODING       => '',
					CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
					CURLOPT_NOBODY         => ( 'HEAD' === $args['method'] ),
					CURLOPT_WRITEFUNCTION  => function ( $curl, $chunk ) use ( &$body, &$truncated, $max ) {
						$len = strlen( $chunk );
						if ( strlen( $body ) + $len > $max ) {
							$body     .= substr( $chunk, 0, max( 0, $max - strlen( $body ) ) );
							$truncated = true;
							return 0; // Abort the transfer once the limit is passed.
						}
						$body .= $chunk;
						return $len;
					},
					CURLOPT_HEADERFUNCTION => function ( $curl, $line ) use ( &$headers ) {
						$len = strlen( $line );
						if ( 0 === stripos( $line, 'HTTP/' ) ) {
							$headers = array();
							return $len;
						}
						$parts = explode( ':', $line, 2 );
						if ( 2 === count( $parts ) ) {
							$headers[ strtolower( trim( $parts[0] ) ) ] = trim( $parts[1] );
						}
						return $len;
					},
				)
			);
			// Connect only to the address check() approved: never resolve the name again.
			if ( $target['pin'] ) {
				curl_setopt( $ch, CURLOPT_RESOLVE, array( $target['pin'] ) );
			}
			if ( ! $target['pin'] && defined( 'WP_PROXY_HOST' ) && WP_PROXY_HOST ) {
				curl_setopt( $ch, CURLOPT_PROXY, WP_PROXY_HOST . ( defined( 'WP_PROXY_PORT' ) ? ':' . WP_PROXY_PORT : '' ) );
			}
			$exec = curl_exec( $ch );
			if ( false === $exec && ! $truncated ) {
				$result['error']      = curl_error( $ch );
				$result['primary_ip'] = (string) curl_getinfo( $ch, CURLINFO_PRIMARY_IP );
				curl_close( $ch );
				return $result;
			}
			$info = curl_getinfo( $ch );
			curl_close( $ch );

			$total_ms += (int) round( $info['total_time'] * 1000 );
			$status    = (int) $info['http_code'];
			if ( $args['follow'] && in_array( $status, array( 301, 302, 303, 307, 308 ), true ) && ! empty( $headers['location'] ) ) {
				$redirects[] = $current;
				$current     = WP_Http::make_absolute_url( $headers['location'], $current );
				continue;
			}
			$result['ok']             = true;
			$result['status']         = $status;
			$result['headers']        = $headers;
			$result['body']           = $body;
			$result['ttfb']           = (int) round( $info['starttransfer_time'] * 1000 );
			$result['ttfb_available'] = true;
			$result['primary_ip']     = isset( $info['primary_ip'] ) ? (string) $info['primary_ip'] : '';
			$result['total']          = $total_ms;
			$result['size']           = strlen( $body );
			$result['final_url']      = $current;
			$result['redirects']      = array_fill( 0, count( $redirects ), 'redirect' );
			return $result;
		}
		// phpcs:enable
		$result['error'] = 'تعداد ریدایرکت‌ها بیش از حد مجاز است.';
		return $result;
	}

	/**
	 * Follow a redirect chain manually (status of each hop).
	 *
	 * @param string $url URL.
	 * @param int    $max Max hops.
	 * @return array{chain:array,final_status:int,loop:bool}
	 */
	public static function trace_redirects( $url, $max = 6 ) {
		$chain = array();
		$seen  = array();
		$loop  = false;
		$cur   = $url;
		$final = 0;
		for ( $i = 0; $i < $max; $i++ ) {
			if ( isset( $seen[ $cur ] ) ) {
				$loop = true;
				break;
			}
			$seen[ $cur ] = true;
			// One validated, IP-pinned hop at a time (redirects are not followed here).
			$r = God_Seo_Http_Policy::request(
				$cur,
				array(
					'method'      => 'HEAD',
					'redirection' => 0,
					'timeout'     => 10,
					'user-agent'  => self::DESKTOP_UA,
				),
				array( 'allow_self' => true )
			);
			if ( is_wp_error( $r ) ) {
				$chain[] = array(
					'url'    => $cur,
					'status' => 0,
				);
				break;
			}
			$code    = (int) wp_remote_retrieve_response_code( $r );
			$chain[] = array(
				'url'    => $cur,
				'status' => $code,
			);
			$final   = $code;
			if ( $code >= 300 && $code < 400 ) {
				$loc = wp_remote_retrieve_header( $r, 'location' );
				if ( ! $loc ) {
					break;
				}
				$cur = WP_Http::make_absolute_url( $loc, $cur );
				continue;
			}
			break;
		}
		return array(
			'chain'        => $chain,
			'final_status' => $final,
			'loop'         => $loop,
		);
	}

	/**
	 * Parallel HEAD requests (falls back to GET size when Content-Length is absent).
	 *
	 * @param array $urls URLs.
	 * @return array url => {status, bytes, type, encoding}
	 */
	public static function head_many( $urls ) {
		$urls = array_values( array_unique( array_filter( $urls ) ) );
		$out  = array();
		if ( empty( $urls ) ) {
			return $out;
		}
		$requests = array();
		$map      = array();
		$bundle   = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		foreach ( $urls as $u ) {
			// Policy: public hosts (or this site) only; blocked URLs are never requested.
			// Third-party hosts are pinned to the approved IP via a cURL hook; if this
			// PHP cannot pin, they are not requested at all.
			$target = God_Seo_Http_Policy::check( $u, array( 'allow_self' => true ) );
			if ( is_wp_error( $target ) || ( $target['pin'] && ! God_Seo_Http_Policy::can_pin() ) ) {
				$out[ $u ] = array(
					'status'   => 0,
					'bytes'    => 0,
					'type'     => '',
					'encoding' => '',
					'blocked'  => true,
				);
				continue;
			}
			$req_options = array(
				'verify' => God_Seo_Http_Policy::ssl_verify( $u ) ? ( file_exists( $bundle ) ? $bundle : true ) : false,
			);
			if ( $target['pin'] ) {
				$hooks_class = class_exists( '\WpOrg\Requests\Hooks' ) ? '\WpOrg\Requests\Hooks' : 'Requests_Hooks';
				$hooks       = new $hooks_class();
				$entry       = $target['pin'];
				$hooks->register(
					'curl.before_request',
					function ( &$handle ) use ( $entry ) {
						curl_setopt( $handle, CURLOPT_RESOLVE, array( $entry ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					}
				);
				$req_options['hooks'] = $hooks;
			}
			$map[]                         = $u;
			$requests[ count( $map ) - 1 ] = array(
				'url'     => $u,
				'type'    => 'HEAD',
				'headers' => array( 'Accept-Encoding' => 'gzip, br' ),
				'options' => $req_options,
			);
		}
		if ( empty( $requests ) ) {
			return $out;
		}
		$urls    = $map;
		$options = array(
			'timeout'          => 10,
			'useragent'        => self::DESKTOP_UA,
			'follow_redirects' => false, // A redirect could point at an internal address; report the 3xx instead.
		);
		$class = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( 'Requests' ) ? 'Requests' : '' );
		if ( '' === $class ) {
			return $out;
		}
		try {
			$responses = self::can_parallel()
				? call_user_func( array( $class, 'request_multiple' ), $requests, $options )
				: self::request_sequential( $class, $requests, $options );
		} catch ( Throwable $e ) {
			return $out;
		}
		foreach ( $responses as $i => $resp ) {
			$u = $urls[ $i ];
			if ( ! is_object( $resp ) || ! isset( $resp->status_code ) ) {
				$out[ $u ] = array(
					'status'   => 0,
					'bytes'    => 0,
					'type'     => '',
					'encoding' => '',
				);
				continue;
			}
			$out[ $u ] = array(
				'status'   => (int) $resp->status_code,
				'bytes'    => isset( $resp->headers['content-length'] ) ? (int) $resp->headers['content-length'] : 0,
				'type'     => isset( $resp->headers['content-type'] ) ? (string) $resp->headers['content-type'] : '',
				'encoding' => isset( $resp->headers['content-encoding'] ) ? (string) $resp->headers['content-encoding'] : '',
			);
		}
		return $out;
	}

	/**
	 * Whether Requests can run parallel requests. Many shared hosts disable
	 * curl_multi_* in disable_functions, and Requests::request_multiple() then
	 * dies with "Call to undefined function curl_multi_init()".
	 *
	 * @return bool
	 */
	public static function can_parallel() {
		$ok = function_exists( 'curl_multi_init' ) && function_exists( 'curl_multi_exec' ) && function_exists( 'curl_multi_select' );
		return (bool) apply_filters( 'god_seo_http_parallel', $ok );
	}

	/**
	 * One-by-one fallback for request_multiple(), with a shorter timeout and a
	 * total time budget so a long asset list cannot hang the report.
	 *
	 * @param string $class    Requests class name.
	 * @param array  $requests Index => {url, type, headers, options}.
	 * @param array  $options  Shared options.
	 * @return array Index => response object or null.
	 */
	private static function request_sequential( $class, $requests, $options ) {
		$out      = array();
		$deadline = microtime( true ) + 30;
		$options['timeout'] = min( 5, (int) $options['timeout'] );
		foreach ( $requests as $i => $r ) {
			if ( microtime( true ) > $deadline ) {
				$out[ $i ] = null;
				continue;
			}
			try {
				$out[ $i ] = call_user_func( array( $class, 'request' ), $r['url'], $r['headers'], array(), $r['type'], array_merge( $options, $r['options'] ) );
			} catch ( Throwable $e ) {
				$out[ $i ] = null;
			}
		}
		return $out;
	}

	/**
	 * Parse HTML into DOMDocument (UTF-8 safe, silent).
	 *
	 * @param string $html HTML.
	 * @return DOMDocument|null
	 */
	public static function dom( $html ) {
		if ( '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $doc;
	}

	/**
	 * Visible text of a DOM node (drops scripts, styles, nav, header, footer, forms).
	 *
	 * @param DOMDocument $doc Document.
	 * @return string
	 */
	public static function main_text( $doc ) {
		$xp   = new DOMXPath( $doc );
		$main = $xp->query( '//main | //article | //*[@role="main"]' );
		$root = ( $main && $main->length ) ? $main->item( 0 ) : $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $root ) {
			return '';
		}
		$clone = $root->cloneNode( true );
		$tmp   = new DOMDocument();
		$tmp->appendChild( $tmp->importNode( $clone, true ) );
		$txp = new DOMXPath( $tmp );
		foreach ( array( 'script', 'style', 'noscript', 'nav', 'header', 'footer', 'form', 'svg', 'template' ) as $tag ) {
			$nodes = $txp->query( '//' . $tag );
			for ( $i = $nodes->length - 1; $i >= 0; $i-- ) {
				$n = $nodes->item( $i );
				if ( $n->parentNode ) {
					$n->parentNode->removeChild( $n );
				}
			}
		}
		return trim( preg_replace( '/\s+/u', ' ', $tmp->textContent ) );
	}

	/**
	 * Extract JSON-LD blocks (decoded) and parse errors.
	 *
	 * @param DOMDocument $doc Document.
	 * @return array{nodes:array,errors:int,types:array}
	 */
	public static function json_ld( $doc ) {
		$xp     = new DOMXPath( $doc );
		$blocks = $xp->query( '//script[@type="application/ld+json"]' );
		$nodes  = array();
		$errors = 0;
		$types  = array();
		foreach ( $blocks as $b ) {
			$data = json_decode( trim( $b->textContent ), true );
			if ( ! is_array( $data ) ) {
				$errors++;
				continue;
			}
			$list = isset( $data['@graph'] ) && is_array( $data['@graph'] ) ? $data['@graph'] : ( isset( $data[0] ) ? $data : array( $data ) );
			foreach ( $list as $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				$nodes[] = $node;
				$t       = isset( $node['@type'] ) ? $node['@type'] : 'Thing';
				foreach ( (array) $t as $one ) {
					$types[] = (string) $one;
				}
			}
		}
		return array(
			'nodes'  => $nodes,
			'errors' => $errors,
			'types'  => array_values( array_unique( $types ) ),
		);
	}

	/**
	 * Format bytes.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function kb( $bytes ) {
		return "\u{2066}" . ( $bytes >= MB_IN_BYTES ? round( $bytes / MB_IN_BYTES, 2 ) . ' MB' : round( $bytes / KB_IN_BYTES ) . ' KB' ) . "\u{2069}";
	}
}
