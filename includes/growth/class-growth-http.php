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
			'ok'        => false,
			'status'    => 0,
			'headers'   => array(),
			'body'      => '',
			'ttfb'      => 0,
			'total'     => 0,
			'size'      => 0,
			'final_url' => $url,
			'redirects' => array(),
			'error'     => '',
		);

		if ( ! wp_http_validate_url( $url ) && ! self::is_internal( $url ) ) {
			$result['error'] = 'آدرس نامعتبر است.';
			return $result;
		}

		$ssl_verify = self::is_internal( $url ) ? (bool) apply_filters( 'https_local_ssl_verify', false ) : true;

		if ( function_exists( 'curl_init' ) ) {
			return self::fetch_curl( $url, $args, $ssl_verify, $result );
		}

		$start = microtime( true );
		$resp  = wp_remote_request(
			$url,
			array(
				'method'              => $args['method'],
				'timeout'             => $args['timeout'],
				'redirection'         => $args['follow'] ? 5 : 0,
				'user-agent'          => $args['mobile'] ? self::MOBILE_UA : self::DESKTOP_UA,
				'sslverify'           => $ssl_verify,
				'limit_response_size' => $args['max_bytes'],
				'headers'             => array( 'Accept-Encoding' => 'gzip, deflate' ),
			)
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
		$result['ok']      = true;
		$result['status']  = (int) wp_remote_retrieve_response_code( $resp );
		$result['headers'] = $headers;
		$result['body']    = (string) wp_remote_retrieve_body( $resp );
		$result['ttfb']    = $elapsed;
		$result['total']   = $elapsed;
		$result['size']    = strlen( $result['body'] );
		return $result;
	}

	/**
	 * cURL implementation (gives real TTFB = CURLINFO_STARTTRANSFER_TIME).
	 *
	 * @param string $url        URL.
	 * @param array  $args       Args.
	 * @param bool   $ssl_verify Verify TLS.
	 * @param array  $result     Result skeleton.
	 * @return array
	 */
	private static function fetch_curl( $url, $args, $ssl_verify, $result ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions
		$headers = array();
		$ch      = curl_init( $url );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => (bool) $args['follow'],
				CURLOPT_MAXREDIRS      => 5,
				CURLOPT_TIMEOUT        => (int) $args['timeout'],
				CURLOPT_CONNECTTIMEOUT => 8,
				CURLOPT_USERAGENT      => $args['mobile'] ? self::MOBILE_UA : self::DESKTOP_UA,
				CURLOPT_SSL_VERIFYPEER => $ssl_verify,
				CURLOPT_SSL_VERIFYHOST => $ssl_verify ? 2 : 0,
				CURLOPT_ENCODING       => '',
				CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
				CURLOPT_NOBODY         => ( 'HEAD' === $args['method'] ),
				CURLOPT_HEADERFUNCTION => function ( $curl, $line ) use ( &$headers ) {
					$len = strlen( $line );
					if ( 0 === stripos( $line, 'HTTP/' ) ) {
						$headers = array(); // Reset on each redirect hop; keep the final response only.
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
		if ( defined( 'WP_PROXY_HOST' ) && WP_PROXY_HOST ) {
			curl_setopt( $ch, CURLOPT_PROXY, WP_PROXY_HOST . ( defined( 'WP_PROXY_PORT' ) ? ':' . WP_PROXY_PORT : '' ) );
		}
		$body = curl_exec( $ch );
		if ( false === $body ) {
			$result['error'] = curl_error( $ch );
			curl_close( $ch );
			return $result;
		}
		$info = curl_getinfo( $ch );
		curl_close( $ch );
		// phpcs:enable

		$body                = (string) $body;
		$result['ok']        = true;
		$result['status']    = (int) $info['http_code'];
		$result['headers']   = $headers;
		$result['body']      = strlen( $body ) > $args['max_bytes'] ? substr( $body, 0, $args['max_bytes'] ) : $body;
		$result['ttfb']      = (int) round( ( $info['starttransfer_time'] - ( isset( $info['redirect_time'] ) ? $info['redirect_time'] : 0 ) ) * 1000 );
		$result['total']     = (int) round( $info['total_time'] * 1000 );
		$result['size']      = isset( $info['size_download'] ) ? (int) $info['size_download'] : strlen( $body );
		$result['final_url'] = ! empty( $info['url'] ) ? $info['url'] : $result['final_url'];
		if ( ! empty( $info['redirect_count'] ) ) {
			$result['redirects'] = array_fill( 0, (int) $info['redirect_count'], 'redirect' );
		}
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
			$r            = wp_remote_head(
				$cur,
				array(
					'redirection' => 0,
					'timeout'     => 10,
					'sslverify'   => self::is_internal( $cur ) ? (bool) apply_filters( 'https_local_ssl_verify', false ) : true,
					'user-agent'  => self::DESKTOP_UA,
				)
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
		foreach ( $urls as $i => $u ) {
			$requests[ $i ] = array(
				'url'     => $u,
				'type'    => 'HEAD',
				'headers' => array( 'Accept-Encoding' => 'gzip, br' ),
			);
		}
		$options = array(
			'timeout'   => 10,
			'verify'    => false,
			'useragent' => self::DESKTOP_UA,
		);
		$class = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( 'Requests' ) ? 'Requests' : '' );
		if ( '' === $class ) {
			return $out;
		}
		try {
			$responses = call_user_func( array( $class, 'request_multiple' ), $requests, $options );
		} catch ( Exception $e ) {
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
			if ( null === $data ) {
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
		return $bytes >= MB_IN_BYTES ? round( $bytes / MB_IN_BYTES, 2 ) . ' MB' : round( $bytes / KB_IN_BYTES ) . ' KB';
	}
}
