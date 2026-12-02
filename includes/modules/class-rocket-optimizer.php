<?php
/**
 * GOD Rocket Optimizer: early advanced-cache.php drop-in, real CSS/JS minification & combination,
 * DOM-guided Unused CSS pruning, real Critical Path CSS extraction, local Google Fonts hosting,
 * background-image LazyLoad, hover link prefetch fallback, and Cloudflare / Varnish upstream purge.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Rocket_Optimizer {

	const DROPIN_MARKER = 'GOD-SEO-ROCKET-ADVANCED-CACHE';

	/**
	 * Minified asset directory (inside disk cache base).
	 *
	 * @return string
	 */
	public static function min_dir() {
		return God_Seo_Speed_Engine::cache_base_dir() . 'min/';
	}

	/**
	 * Public URL corresponding to minified asset directory.
	 *
	 * @return string
	 */
	public static function min_url() {
		return content_url( 'cache/god-seo-rocket/min/' );
	}

	/**
	 * Ensure directory exists with index.php (and optionally .htaccess).
	 *
	 * @param string $dir      Directory path.
	 * @param bool   $deny_all Add Require all denied .htaccess.
	 * @return bool
	 */
	public static function ensure_dir( $dir, $deny_all = false ) {
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			@file_put_contents( $dir . 'index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore
		}
		if ( $deny_all && ! file_exists( $dir . '.htaccess' ) ) {
			@file_put_contents( $dir . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore
		}
		return is_dir( $dir ) && wp_is_writable( $dir );
	}

	/**
	 * Atomic file write helper.
	 *
	 * @param string $path File path.
	 * @param string $data File contents.
	 * @return bool
	 */
	public static function write_atomic( $path, $data ) {
		$dir = dirname( $path ) . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$tmp = $dir . '.' . uniqid( 'tmp', true );
		if ( false === @file_put_contents( $tmp, $data ) ) { // phpcs:ignore
			@unlink( $tmp ); // phpcs:ignore
			return false;
		}
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore
			@unlink( $tmp ); // phpcs:ignore
			return false;
		}
		return true;
	}

	/**
	 * Sync standalone config & install/remove wp-content/advanced-cache.php safely.
	 * Never touches third-party advanced-cache.php files lacking our marker.
	 *
	 * @param array $settings Speed settings.
	 * @param bool  $remove   Remove drop-in if owned by GOD Rocket.
	 * @return array{ok:bool,installed:bool,wp_cache:bool,message:string}
	 */
	public static function sync_advanced_cache( array $settings, $remove = false ) {
		$dropin = WP_CONTENT_DIR . '/advanced-cache.php';
		$cfg    = God_Seo_Speed_Engine::cache_base_dir() . 'adv-config.php';
		$wp_c   = defined( 'WP_CACHE' ) && WP_CACHE;

		$want = ! $remove && ! empty( $settings['enable_page_cache'] ) && ! empty( $settings['enable_advanced_cache'] );
		if ( ! $want ) {
			if ( file_exists( $dropin ) ) {
				$cur = (string) @file_get_contents( $dropin ); // phpcs:ignore
				if ( false !== strpos( $cur, self::DROPIN_MARKER ) ) {
					@unlink( $dropin ); // phpcs:ignore
				}
			}
			return array(
				'ok'        => true,
				'installed' => false,
				'wp_cache'  => $wp_c,
				'message'   => 'کش پیش‌بارگذاری (advanced-cache.php) غیرفعال شد.',
			);
		}

		if ( file_exists( $dropin ) ) {
			$cur = (string) @file_get_contents( $dropin ); // phpcs:ignore
			if ( false === strpos( $cur, self::DROPIN_MARKER ) ) {
				return array(
					'ok'        => false,
					'installed' => false,
					'wp_cache'  => $wp_c,
					'message'   => 'فایل advanced-cache.php توسط افزونه دیگری مدیریت می‌شود و جایگزین نشد.',
				);
			}
		}

		$base_dir = God_Seo_Speed_Engine::cache_base_dir();
		self::ensure_dir( $base_dir, true );

		$host = strtolower( sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( '' === $host ) {
			$host = 'default';
		}

		$snapshot = array(
			'enabled'               => 1,
			'cache_dir'             => $base_dir,
			'host'                  => $host,
			'separate_mobile_cache' => ! empty( $settings['separate_mobile_cache'] ) ? 1 : 0,
			'lifespan_sec'          => max( 1, (int) ( $settings['cache_lifespan_hours'] ?? 10 ) ) * HOUR_IN_SECONDS,
			'exclude_uris'          => array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $settings['exclude_cache_uris'] ?? '' ) ) ) ) ),
			'exclude_cookies'       => array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $settings['exclude_cache_cookies'] ?? '' ) ) ) ) ),
			'exclude_user_agents'   => array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $settings['exclude_user_agents'] ?? '' ) ) ) ) ),
			'cache_query_strings'   => array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $settings['cache_query_strings'] ?? '' ) ) ) ) ),
		);
		// Add active security slugs so login / staff portals are never early-cached.
		if ( class_exists( 'God_Seo_Security_Data' ) ) {
			$sec = God_Seo_Security_Data::settings();
			foreach ( array( 'custom_login_slug', 'staff_portal_prefix' ) as $sk ) {
				if ( ! empty( $sec[ $sk ] ) ) {
					$snapshot['exclude_uris'][] = '/' . trim( (string) $sec[ $sk ], '/' );
				}
			}
		}

		$cfg_php = "<?php\n// Generated by GOD Rocket PRO\nreturn " . var_export( $snapshot, true ) . ";\n";
		self::write_atomic( $cfg, $cfg_php );

		$dropin_php = self::finalize_dropin( self::build_dropin_code( $cfg ) );
		$written    = self::write_atomic( $dropin, $dropin_php );
		if ( $written && ! $wp_c ) {
			$wp_c = self::ensure_wp_cache_constant( true );
		}

		return array(
			'ok'        => $written,
			'installed' => $written,
			'wp_cache'  => $wp_c,
			'message'   => $written
				? ( $wp_c ? 'فایل advanced-cache.php و ثابت WP_CACHE با موفقیت فعال شدند.' : 'فایل advanced-cache.php ساخته شد (برای تحویل پیش‌ازبوت، define(\'WP_CACHE\', true); را در wp-config.php اضافه کنید).' )
				: 'مسیر wp-content قابل نوشتن نیست.',
		);
	}

	/**
	 * Safely add WP_CACHE constant to wp-config.php if missing and writable.
	 *
	 * @param bool $enable True to set true.
	 * @return bool
	 */
	public static function ensure_wp_cache_constant( $enable ) {
		if ( ! $enable ) {
			return false;
		}
		if ( defined( 'WP_CACHE' ) ) {
			return (bool) WP_CACHE;
		}
		$config = ABSPATH . 'wp-config.php';
		if ( ! file_exists( $config ) && file_exists( dirname( ABSPATH ) . '/wp-config.php' ) ) {
			$config = dirname( ABSPATH ) . '/wp-config.php';
		}
		if ( ! is_file( $config ) || ! wp_is_writable( $config ) ) {
			return false;
		}
		$raw = (string) @file_get_contents( $config ); // phpcs:ignore
		if ( '' === $raw || preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]/', $raw ) ) {
			return false;
		}
		$line    = "define( 'WP_CACHE', true ); // Added by GOD Rocket\n";
		$updated = preg_replace( '/<\?php\s*/', "<?php\n" . $line, $raw, 1 );
		if ( is_string( $updated ) && $updated !== $raw ) {
			return self::write_atomic( $config, $updated );
		}
		return false;
	}

	/**
	 * Build standalone PHP code for wp-content/advanced-cache.php.
	 *
	 * @param string $cfg_file Path to adv-config.php.
	 * @return string
	 */
	private static function build_dropin_code( $cfg_file ) {
		$cfg_export = var_export( $cfg_file, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		$lines      = array(
			'<?php',
			'/* {MARKER} */',
			"if ( ! defined( 'ABSPATH' ) ) {",
			"\texit;",
			'}',
			'(function () {',
			"\tif ( 'cli' === PHP_SAPI || defined( 'DOING_CRON' ) || defined( 'DOING_AJAX' ) ) {",
			"\t\treturn;",
			"\t}",
			"\t\$method = isset( \$_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) \$_SERVER['REQUEST_METHOD'] ) : 'GET';",
			"\tif ( 'GET' !== \$method && 'HEAD' !== \$method ) {",
			"\t\treturn;",
			"\t}",
			"\t\$cfg_path = " . $cfg_export . ';',
			"\tif ( ! is_file( \$cfg_path ) ) {",
			"\t\treturn;",
			"\t}",
			"\t\$cfg = @include \$cfg_path;",
			"\tif ( ! is_array( \$cfg ) || empty( \$cfg['enabled'] ) || empty( \$cfg['cache_dir'] ) ) {",
			"\t\treturn;",
			"\t}",
			"\t\$req_host = isset( \$_SERVER['HTTP_HOST'] ) ? strtolower( preg_replace( '/:\\d+$/', '', (string) \$_SERVER['HTTP_HOST'] ) ) : '';",
			"\t\$req_host = preg_replace( '/[^a-z0-9.\\-]/', '', \$req_host );",
			"\tif ( '' === \$req_host || \$req_host !== \$cfg['host'] ) {",
			"\t\treturn;",
			"\t}",
			"\t\$uri = isset( \$_SERVER['REQUEST_URI'] ) ? (string) preg_replace( '/[\\x00-\\x1F\\x7F]/', '', (string) \$_SERVER['REQUEST_URI'] ) : '/';",
			"\tif ( preg_match( '#^/(?:wp-admin|wp-json|wp-login\\.php|xmlrpc\\.php)#i', \$uri ) || preg_match( '#\\.(?:xml|xsl|txt|json|php)$#i', (string) parse_url( \$uri, PHP_URL_PATH ) ) ) {",
			"\t\treturn;",
			"\t}",
			"\tforeach ( (array) \$cfg['exclude_uris'] as \$ex ) {",
			"\t\tif ( '' !== \$ex && false !== stripos( \$uri, \$ex ) ) {",
			"\t\t\treturn;",
			"\t\t}",
			"\t}",
			"\tif ( ! empty( \$_COOKIE ) ) {",
			"\t\t\$priv = array( 'wordpress_logged_in_', 'comment_author_', 'wp-postpass_', 'wp_woocommerce_session_', 'woocommerce_cart_hash' );",
			"\t\tforeach ( array_keys( \$_COOKIE ) as \$cname ) {",
			"\t\t\tif ( 'woocommerce_items_in_cart' === \$cname && '0' !== (string) \$_COOKIE[ \$cname ] ) {",
			"\t\t\t\treturn;",
			"\t\t\t}",
			"\t\t\tforeach ( \$priv as \$p ) {",
			"\t\t\t\tif ( 0 === strpos( (string) \$cname, \$p ) ) {",
			"\t\t\t\t\treturn;",
			"\t\t\t\t}",
			"\t\t\t}",
			"\t\t\tforeach ( (array) \$cfg['exclude_cookies'] as \$rc ) {",
			"\t\t\t\tif ( 'woocommerce_items_in_cart' !== \$rc && '' !== \$rc && false !== stripos( (string) \$cname, \$rc ) ) {",
			"\t\t\t\t\treturn;",
			"\t\t\t\t}",
			"\t\t\t}",
			"\t\t}",
			"\t}",
			"\t\$ua = isset( \$_SERVER['HTTP_USER_AGENT'] ) ? (string) \$_SERVER['HTTP_USER_AGENT'] : '';",
			"\tforeach ( (array) \$cfg['exclude_user_agents'] as \$ru ) {",
			"\t\tif ( '' !== \$ru && false !== stripos( \$ua, \$ru ) ) {",
			"\t\t\treturn;",
			"\t\t}",
			"\t}",
			"\t\$variant = '';",
			"\tif ( ! empty( \$_GET ) ) {",
			"\t\t\$utm   = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'ynsrc' );",
			"\t\t\$allow = array_flip( array_merge( \$utm, (array) ( \$cfg['cache_query_strings'] ?? array() ) ) );",
			"\t\t\$extra = array();",
			"\t\tforeach ( \$_GET as \$gk => \$gv ) {",
			"\t\t\tif ( ! isset( \$allow[ \$gk ] ) ) {",
			"\t\t\t\treturn;",
			"\t\t\t}",
			"\t\t\tif ( ! in_array( \$gk, \$utm, true ) && is_scalar( \$gv ) ) {",
			"\t\t\t\t\$extra[ 'qs_' . \$gk ] = (string) \$gv;",
			"\t\t\t}",
			"\t\t}",
			"\t\tif ( ! empty( \$extra ) ) {",
			"\t\t\tksort( \$extra );",
			"\t\t\t\$variant = '-' . substr( md5( json_encode( \$extra ) ), 0, 12 );",
			"\t\t}",
			"\t}",
			"\t\$path = '/' . ltrim( (string) parse_url( \$uri, PHP_URL_PATH ), '/' );",
			"\t\$path = preg_replace_callback( '/%[0-9a-f]{2}/i', function ( \$m ) { return strtoupper( \$m[0] ); }, \$path );",
			"\t\$device = 'desktop';",
			"\tif ( ! empty( \$cfg['separate_mobile_cache'] ) && preg_match( '/Mobile|Android|Silk\\/|Kindle|BlackBerry|Opera Mini|Opera Mobi/i', \$ua ) ) {",
			"\t\t\$device = 'mobile';",
			"\t}",
			"\t\$file = rtrim( \$cfg['cache_dir'], '/' ) . '/' . md5( \$cfg['host'] . '|' . \$path ) . '-' . \$device . \$variant . '.html';",
			"\tif ( ! is_file( \$file ) || ! is_readable( \$file ) ) {",
			"\t\treturn;",
			"\t}",
			"\t\$mtime = @filemtime( \$file );",
			"\tif ( ! \$mtime || ( time() - \$mtime ) > (int) \$cfg['lifespan_sec'] ) {",
			"\t\treturn;",
			"\t}",
			"\t\$html = @file_get_contents( \$file );",
			"\tif ( ! is_string( \$html ) || strlen( \$html ) < 250 || false === stripos( substr( \$html, -2048 ), '</html>' ) ) {",
			"\t\treturn;",
			"\t}",
			"\tif ( ! headers_sent() ) {",
			"\t\theader( 'X-GOD-Rocket-Cache: EARLY-HIT' );",
			"\t\theader( 'Content-Type: text/html; charset=UTF-8' );",
			"\t}",
			"\tif ( 'HEAD' !== \$method ) {",
			"\t\techo \$html;",
			"\t}",
			"\texit;",
			'})();',
		);
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Replace marker placeholder in build_dropin_code safely.
	 */
	private static function finalize_dropin( $raw ) {
		return str_replace( '{MARKER}', self::DROPIN_MARKER, $raw );
	}

	/**
	 * Wrapper called externally to generate drop-in text cleanly.
	 *
	 * @param array $settings Speed settings.
	 * @param bool  $remove   Remove flag.
	 * @return array
	 */
	public static function update_dropin( array $settings, $remove = false ) {
		return self::sync_advanced_cache( $settings, $remove );
	}

	/**
	 * Purge external min/rucss cache directory.
	 *
	 * @return int Files deleted.
	 */
	public static function purge_min_dir() {
		$dir = self::min_dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$deleted = 0;
		$files   = array_merge( (array) glob( $dir . '*.css' ), (array) glob( $dir . '*.js' ) );
		foreach ( $files as $f ) {
			if ( is_string( $f ) && is_file( $f ) && @unlink( $f ) ) { // phpcs:ignore
				$deleted++;
			}
		}
		return $deleted;
	}

	/**
	 * Map a local URL to a filesystem path inside ABSPATH/WP_CONTENT_DIR.
	 *
	 * @param string $url Asset URL.
	 * @return string|null Absolute path or null if external/outside root.
	 */
	public static function local_path_from_url( $url ) {
		$url = trim( preg_replace( '/[?#].*$/', '', (string) $url ) );
		if ( '' === $url ) {
			return null;
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		} elseif ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		}
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$u_host    = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $u_host !== $site_host ) {
			return null;
		}
		$rel  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = wp_normalize_path( ABSPATH . ltrim( $rel, '/' ) );
		$root = wp_normalize_path( ABSPATH );
		if ( 0 !== strpos( $path, $root ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		return $path;
	}

	/**
	 * Minify CSS content and rewrite relative url(...) paths against its source URL directory.
	 *
	 * @param string $css      Raw CSS.
	 * @param string $base_url URL directory of original CSS file (with trailing slash).
	 * @return string
	 */
	public static function minify_css_string( $css, $base_url = '' ) {
		// Resolve relative url(...) before combining/moving file to /cache/min/.
		if ( '' !== $base_url ) {
			$css = preg_replace_callback(
				'/url\(\s*(["\']?)([^)"\'\s]+)\1\s*\)/i',
				function ( $m ) use ( $base_url ) {
					$u = trim( $m[2] );
					if ( '' === $u || 0 === strpos( $u, 'data:' ) || 0 === strpos( $u, '#' ) || 0 === strpos( $u, 'http' ) || 0 === strpos( $u, '//' ) || 0 === strpos( $u, '/' ) ) {
						return $m[0];
					}
					$abs = class_exists( 'WP_Http' ) ? WP_Http::make_absolute_url( $u, $base_url ) : ( trailingslashit( $base_url ) . ltrim( $u, './' ) );
					return 'url("' . $abs . '")';
				},
				$css
			);
		}
		$css = preg_replace( '!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', (string) $css );
		$css = preg_replace( '/\s+/', ' ', (string) $css );
		$css = preg_replace( '/\s*([\{\}:;,])\s*/', '$1', (string) $css );
		return trim( str_replace( ';}', '}', (string) $css ) );
	}

	/**
	 * Safe JS whitespace & line/block-comment trimmer (string/regex safe enough for non-minified local scripts).
	 *
	 * @param string $js Raw JS.
	 * @return string
	 */
	public static function minify_js_string( $js ) {
		// Strip multi-line /* ... */ outside strings via token-aware loop.
		$len  = strlen( $js );
		$out  = '';
		$in_q = '';
		$i    = 0;
		while ( $i < $len ) {
			$c = $js[ $i ];
			if ( '' !== $in_q ) {
				$out .= $c;
				if ( '\\' === $c && $i + 1 < $len ) {
					$out .= $js[ $i + 1 ];
					$i   += 2;
					continue;
				}
				if ( $c === $in_q ) {
					$in_q = '';
				}
				$i++;
				continue;
			}
			if ( "'" === $c || '"' === $c || '`' === $c ) {
				$in_q = $c;
				$out .= $c;
				$i++;
				continue;
			}
			if ( '/' === $c && $i + 1 < $len && '*' === $js[ $i + 1 ] ) {
				$end = strpos( $js, '*/', $i + 2 );
				$i   = ( false === $end ) ? $len : $end + 2;
				$out .= ' ';
				continue;
			}
			$out .= $c;
			$i++;
		}
		$out = preg_replace( '/[ \t]+/', ' ', $out );
		$out = preg_replace( '/\R{2,}/', "\n", (string) $out );
		return trim( (string) $out );
	}

	/**
	 * Check whether an asset attribute/URL matches an exclusion list.
	 *
	 * @param string $haystack Tag string or URL.
	 * @param string $rules_raw Newline-separated patterns.
	 * @return bool
	 */
	private static function is_excluded( $haystack, $rules_raw ) {
		foreach ( array_filter( array_map( 'trim', explode( "\n", (string) $rules_raw ) ) ) as $rule ) {
			if ( '' !== $rule && false !== stripos( $haystack, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Optimize local CSS and JS tags (Minify / Combine to disk cache).
	 *
	 * @param string $html     Page HTML.
	 * @param array  $settings Speed settings.
	 * @return string
	 */
	public static function optimize_css_and_js_files( $html, array $settings ) {
		$min_css  = ! empty( $settings['minify_css_files'] );
		$comb_css = $min_css && ! empty( $settings['combine_css_files'] );
		$min_js   = ! empty( $settings['minify_js_files'] );
		$comb_js  = $min_js && ! empty( $settings['combine_js_files'] );

		if ( ! $min_css && ! $min_js ) {
			return $html;
		}
		if ( ! self::ensure_dir( self::min_dir(), false ) ) {
			return $html;
		}

		$ex_css = (string) ( $settings['exclude_css_files'] ?? '' );
		$ex_js  = (string) ( $settings['exclude_js_files'] ?? '' );

		if ( $min_css ) {
			$combined_css_parts = array();
			$combined_tags      = array();
			$html               = preg_replace_callback(
				'/<link\b[^>]*rel=(["\'])stylesheet\1[^>]*>/i',
				function ( $m ) use ( $ex_css, $comb_css, &$combined_css_parts, &$combined_tags ) {
					$tag = $m[0];
					if ( self::is_excluded( $tag, $ex_css ) || self::is_excluded( $tag, "admin-bar\ndashicons" ) ) {
						return $tag;
					}
					if ( ! preg_match( '/href=(["\'])([^"\']+\.css[^"\']*)\1/i', $tag, $hm ) ) {
						return $tag;
					}
					$href  = html_entity_decode( $hm[2], ENT_QUOTES );
					$local = self::local_path_from_url( $href );
					if ( ! $local || filesize( $local ) > 1024 * 1024 ) {
						return $tag;
					}
					$base_url = preg_replace( '/[^\/]+(?:\?.*)?$/', '', $href );
					$raw_css  = (string) @file_get_contents( $local ); // phpcs:ignore
					$min      = self::minify_css_string( $raw_css, $base_url );
					if ( '' === $min ) {
						return $tag;
					}
					// Safe CSS combine: only combine unrestricted screen/all sheets lacking integrity/disabled/inline hooks.
					$media_ok = ! preg_match( '/media=(["\'])(?!all\1|screen\1)[^"\']+\1/i', $tag );
					if ( $comb_css && $media_ok && false === stripos( $tag, 'integrity=' ) ) {
						$combined_css_parts[] = $min;
						$combined_tags[]      = $tag;
						return '<!--GOD_CSS_SLOT_' . ( count( $combined_tags ) - 1 ) . '-->';
					}
					$fname = md5( $local . '|' . @filemtime( $local ) ) . '.css'; // phpcs:ignore
					$dest  = self::min_dir() . $fname;
					if ( ! file_exists( $dest ) ) {
						self::write_atomic( $dest, $min );
					}
					if ( file_exists( $dest ) ) {
						$new_url = self::min_url() . $fname;
						return str_replace( $hm[2], esc_url( $new_url ), $tag );
					}
					return $tag;
				},
				$html
			);
			if ( $comb_css && ! empty( $combined_css_parts ) ) {
				$bundle      = implode( "\n", $combined_css_parts );
				$bundle_name = 'bundle-' . md5( $bundle ) . '.css';
				$bundle_path = self::min_dir() . $bundle_name;
				if ( ! file_exists( $bundle_path ) ) {
					self::write_atomic( $bundle_path, $bundle );
				}
				if ( file_exists( $bundle_path ) ) {
					$html = str_replace(
						'<!--GOD_CSS_SLOT_0-->',
						'<link rel="stylesheet" id="god-rocket-combined-css" href="' . esc_url( self::min_url() . $bundle_name ) . '" media="all" />',
						$html
					);
					for ( $i = 1; $i < count( $combined_tags ); $i++ ) {
						$html = str_replace( '<!--GOD_CSS_SLOT_' . $i . '-->', '', $html );
					}
				} else {
					for ( $i = 0; $i < count( $combined_tags ); $i++ ) {
						$html = str_replace( '<!--GOD_CSS_SLOT_' . $i . '-->', $combined_tags[ $i ], $html );
					}
				}
			}
		}

		if ( $min_js ) {
			$combined_js_parts = array();
			$combined_js_tags  = array();
			$html              = preg_replace_callback(
				'/<script\b([^>]*)\ssrc=(["\'])([^"\']+\.js[^"\']*)\2([^>]*)><\/script>/i',
				function ( $m ) use ( $ex_js, $comb_js, &$combined_js_parts, &$combined_js_tags ) {
					$full  = $m[0];
					$attrs = $m[1] . ' ' . $m[4];
					$src   = html_entity_decode( $m[3], ENT_QUOTES );
					if ( preg_match( '/type=(["\'])module\1/i', $attrs ) || self::is_excluded( $full, $ex_js ) || self::is_excluded( $full, "jquery\nadmin-bar" ) ) {
						return $full;
					}
					$local = self::local_path_from_url( $src );
					if ( ! $local || filesize( $local ) > 1024 * 1024 ) {
						return $full;
					}
					$is_already_min = false !== stripos( $local, '.min.js' );
					$raw_js         = (string) @file_get_contents( $local ); // phpcs:ignore
					$min            = $is_already_min ? $raw_js : self::minify_js_string( $raw_js );
					if ( '' === trim( $min ) ) {
						return $full;
					}
					// Safe JS combine: skip inline-coupled WP handles (often rely on wp_add_inline_script right after).
					if ( $comb_js && false === stripos( $attrs, 'integrity=' ) && false === stripos( $attrs, 'async' ) && false === stripos( $attrs, 'id=' ) ) {
						$combined_js_parts[] = $min . ";\n";
						$combined_js_tags[]  = $full;
						return '<!--GOD_JS_SLOT_' . ( count( $combined_js_tags ) - 1 ) . '-->';
					}
					if ( ! $is_already_min ) {
						$fname = md5( $local . '|' . @filemtime( $local ) ) . '.js'; // phpcs:ignore
						$dest  = self::min_dir() . $fname;
						if ( ! file_exists( $dest ) ) {
							self::write_atomic( $dest, $min );
						}
						if ( file_exists( $dest ) ) {
							return str_replace( $m[3], esc_url( self::min_url() . $fname ), $full );
						}
					}
					return $full;
				},
				$html
			);
			if ( $comb_js && ! empty( $combined_js_parts ) ) {
				$bundle      = implode( '', $combined_js_parts );
				$bundle_name = 'bundle-' . md5( $bundle ) . '.js';
				$bundle_path = self::min_dir() . $bundle_name;
				if ( ! file_exists( $bundle_path ) ) {
					self::write_atomic( $bundle_path, $bundle );
				}
				if ( file_exists( $bundle_path ) ) {
					$html = str_replace(
						'<!--GOD_JS_SLOT_0-->',
						'<script id="god-rocket-combined-js" defer src="' . esc_url( self::min_url() . $bundle_name ) . '"></script>',
						$html
					);
					for ( $i = 1; $i < count( $combined_js_tags ); $i++ ) {
						$html = str_replace( '<!--GOD_JS_SLOT_' . $i . '-->', '', $html );
					}
				} else {
					for ( $i = 0; $i < count( $combined_js_tags ); $i++ ) {
						$html = str_replace( '<!--GOD_JS_SLOT_' . $i . '-->', $combined_js_tags[ $i ], $html );
					}
				}
			}
		}

		return $html;
	}

	/**
	 * Server-side DOM-guided Unused CSS pruning (RUCSS).
	 * Extracts all classes, IDs, and tags present in this exact HTML response and strips
	 * non-matching CSS rules from local stylesheets (preserving @font-face/@keyframes/:root).
	 *
	 * @param string $html     Page HTML.
	 * @param array  $settings Speed settings.
	 * @return string
	 */
	public static function apply_remove_unused_css( $html, array $settings ) {
		if ( empty( $settings['remove_unused_css'] ) || ! self::ensure_dir( self::min_dir(), false ) ) {
			return $html;
		}
		$tokens   = self::collect_dom_tokens( $html );
		$safelist = array_filter( array_map( 'trim', explode( "\n", (string) ( $settings['rucss_safelist'] ?? '' ) ) ) );

		// Prune inline <style> blocks cleanly as well as external <link> stylesheets.
		$html = (string) preg_replace_callback(
			'/(<style\b([^>]*)>)(.*?)(<\/style>)/is',
			function ( $m ) use ( $tokens, $safelist ) {
				if ( false !== stripos( $m[2], 'data-no-rucss' ) ) {
					return $m[0];
				}
				$pruned = self::prune_css_by_tokens( $m[3], $tokens, $safelist );
				return $m[1] . $pruned . $m[4];
			},
			$html
		);

		return (string) preg_replace_callback(
			'/<link\b[^>]*rel=(["\'])stylesheet\1[^>]*>/i',
			function ( $m ) use ( $tokens, $safelist ) {
				$tag = $m[0];
				if ( self::is_excluded( $tag, implode( "\n", $safelist ) ) || self::is_excluded( $tag, "admin-bar\ndashicons" ) ) {
					return $tag;
				}
				if ( ! preg_match( '/href=(["\'])([^"\']+\.css[^"\']*)\1/i', $tag, $hm ) ) {
					return $tag;
				}
				$href  = html_entity_decode( $hm[2], ENT_QUOTES );
				$local = self::local_path_from_url( $href );
				if ( ! $local || filesize( $local ) > 1024 * 1024 ) {
					return $tag;
				}
				$base_url = preg_replace( '/[^\/]+(?:\?.*)?$/', '', $href );
				$raw_css  = self::minify_css_string( (string) @file_get_contents( $local ), $base_url ); // phpcs:ignore
				if ( strlen( $raw_css ) < 2048 ) {
					return $tag;
				}
				$pruned = self::prune_css_by_tokens( $raw_css, $tokens, $safelist );
				if ( '' === $pruned || strlen( $pruned ) >= strlen( $raw_css ) ) {
					return $tag;
				}
				$fname = 'rucss-' . md5( $local . '|' . md5( $pruned ) ) . '.css';
				$dest  = self::min_dir() . $fname;
				if ( ! file_exists( $dest ) ) {
					self::write_atomic( $dest, $pruned );
				}
				if ( file_exists( $dest ) ) {
					return str_replace( $hm[2], esc_url( self::min_url() . $fname ), $tag );
				}
				return $tag;
			},
			$html
		);
	}

	/**
	 * Collect all tags, class names, and IDs present in an HTML string.
	 *
	 * @param string $html   Page HTML.
	 * @param int    $limit  Optional max number of elements (0 = unlimited).
	 * @return array{tags:array,classes:array,ids:array}
	 */
	public static function collect_dom_tokens( $html, $limit = 0 ) {
		$tags    = array();
		$classes = array();
		$ids     = array();
		$n       = 0;
		if ( preg_match_all( '/<([a-z][a-z0-9:-]*)\b([^>]*)>/i', (string) $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$tags[ strtolower( $m[1] ) ] = true;
				if ( preg_match( '/\bclass\s*=\s*(["\'])([^"\']+)\1/i', $m[2], $cm ) ) {
					foreach ( preg_split( '/\s+/', trim( $cm[2] ) ) as $c ) {
						if ( '' !== $c ) {
							$classes[ $c ] = true;
						}
					}
				}
				if ( preg_match( '/\bid\s*=\s*(["\'])([^"\']+)\1/i', $m[2], $im ) ) {
					$ids[ trim( $im[2] ) ] = true;
				}
				$n++;
				if ( $limit > 0 && $n >= $limit ) {
					break;
				}
			}
		}
		return array(
			'tags'    => $tags,
			'classes' => $classes,
			'ids'     => $ids,
		);
	}

	/**
	 * Keep CSS rules matching collected DOM tokens + structural @-rules/safelist.
	 *
	 * @param string $css      Minified CSS.
	 * @param array  $tokens   Collected DOM tokens.
	 * @param array  $safelist Safelist substrings.
	 * @return string
	 */
	public static function prune_css_by_tokens( $css, array $tokens, array $safelist = array() ) {
		$kept = array();
		$len  = strlen( $css );
		$i    = 0;
		while ( $i < $len ) {
			$open = strpos( $css, '{', $i );
			if ( false === $open ) {
				break;
			}
			$head  = trim( substr( $css, $i, $open - $i ) );
			$depth = 1;
			$j     = $open + 1;
			while ( $j < $len && $depth > 0 ) {
				if ( '{' === $css[ $j ] ) {
					$depth++;
				} elseif ( '}' === $css[ $j ] ) {
					$depth--;
				}
				$j++;
			}
			$block = substr( $css, $i, $j - $i );
			$i     = $j;

			if ( '' === $head ) {
				continue;
			}
			// Always preserve @font-face, @keyframes, @charset, @import, @layer, :root.
			if ( 0 === strpos( $head, '@media' ) || 0 === strpos( $head, '@supports' ) ) {
				$inner      = substr( $css, $open + 1, $j - $open - 2 );
				$sub_pruned = self::prune_css_by_tokens( $inner, $tokens, $safelist );
				if ( '' !== $sub_pruned ) {
					$kept[] = $head . '{' . $sub_pruned . '}';
				}
				continue;
			}
			if ( '@' === $head[0] || false !== strpos( $head, ':root' ) || '*' === $head ) {
				$kept[] = $block;
				continue;
			}
			foreach ( $safelist as $sf ) {
				if ( '' !== $sf && false !== strpos( $head, $sf ) ) {
					$kept[] = $block;
					continue 2;
				}
			}
			if ( self::selector_matches_tokens( $head, $tokens ) ) {
				$kept[] = $block;
			}
		}
		return implode( '', $kept );
	}

	/**
	 * Evaluate whether any comma-separated CSS selector can match the collected DOM tokens.
	 *
	 * @param string $selector_list Selector string.
	 * @param array  $tokens        DOM tokens.
	 * @return bool
	 */
	private static function selector_matches_tokens( $selector_list, array $tokens ) {
		foreach ( explode( ',', $selector_list ) as $sel ) {
			$sel = trim( preg_replace( '/::?[a-zA-Z0-9_-]+(?:\([^)]*\))?/', '', $sel ) );
			if ( '' === $sel || '*' === $sel ) {
				return true;
			}
			$ok = true;
			if ( preg_match_all( '/\.([a-zA-Z0-9_-]+)/', $sel, $cm ) ) {
				foreach ( $cm[1] as $c ) {
					if ( ! isset( $tokens['classes'][ $c ] ) ) {
						$ok = false;
						break;
					}
				}
			}
			if ( $ok && preg_match_all( '/#([a-zA-Z0-9_-]+)/', $sel, $im ) ) {
				foreach ( $im[1] as $id ) {
					if ( ! isset( $tokens['ids'][ $id ] ) ) {
						$ok = false;
						break;
					}
				}
			}
			if ( $ok ) {
				// Tag check for simple leading/segment tags.
				$clean_tags = preg_replace( '/\[[^\]]+\]|[#\.][a-zA-Z0-9_-]+/', ' ', $sel );
				if ( preg_match_all( '/\b([a-z][a-z0-9]*)\b/i', (string) $clean_tags, $tm ) ) {
					foreach ( $tm[1] as $t ) {
						if ( ! isset( $tokens['tags'][ strtolower( $t ) ] ) ) {
							$ok = false;
							break;
						}
					}
				}
			}
			if ( $ok ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Real server-side Critical Path CSS extractor for a post or page.
	 * Inspects the rendered page's top DOM fold (~45 elements) + local stylesheets.
	 *
	 * @param int $post_id Post ID.
	 * @return array{ok:bool,css:string,message:string}
	 */
	public static function extract_critical_css_for_post( $post_id ) {
		$post_id = (int) $post_id;
		$url     = $post_id > 0 ? get_permalink( $post_id ) : home_url( '/' );
		if ( ! $url ) {
			return array( 'ok' => false, 'css' => '', 'message' => 'آدرس صفحه معتبر نیست.' );
		}

		$html = '';
		if ( class_exists( 'God_Seo_Http_Policy' ) ) {
			$res = God_Seo_Http_Policy::request( $url, array( 'timeout' => 8 ) );
			if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
				$html = (string) wp_remote_retrieve_body( $res );
			}
		}

		$collected = array();
		if ( '' !== $html ) {
			// Focus above-the-fold tokens from first 50 elements.
			$tokens = self::collect_dom_tokens( $html, 50 );
			// Collect local stylesheet links + inline style blocks.
			if ( preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $html, $sm ) ) {
				foreach ( $sm[1] as $inline_css ) {
					$pruned = self::prune_css_by_tokens( self::minify_css_string( $inline_css ), $tokens, array( 'header', 'nav', 'hero' ) );
					if ( '' !== $pruned ) {
						$collected[] = $pruned;
					}
				}
			}
			if ( preg_match_all( '/<link\b[^>]*rel=(["\'])stylesheet\1[^>]*href=(["\'])([^"\']+\.css[^"\']*)\2/is', $html, $lm ) ) {
				foreach ( $lm[3] as $href ) {
					$local = self::local_path_from_url( html_entity_decode( $href, ENT_QUOTES ) );
					if ( ! $local || filesize( $local ) > 512 * 1024 ) {
						continue;
					}
					$base_url = preg_replace( '/[^\/]+(?:\?.*)?$/', '', $href );
					$raw      = self::minify_css_string( (string) @file_get_contents( $local ), $base_url ); // phpcs:ignore
					$pruned   = self::prune_css_by_tokens( $raw, $tokens, array( 'site-header', 'product_title', 'entry-title', 'woocommerce-product-gallery' ) );
					if ( '' !== $pruned ) {
						$collected[] = $pruned;
					}
				}
			}
		}

		$css = implode( '', $collected );
		if ( '' === trim( $css ) ) {
			// Fallback to active theme style.css above-the-fold layout rules.
			$theme_css = get_stylesheet_directory() . '/style.css';
			if ( is_file( $theme_css ) && is_readable( $theme_css ) ) {
				$fallback_tokens = array(
					'tags'    => array( 'html' => 1, 'body' => 1, 'header' => 1, 'nav' => 1, 'h1' => 1, 'img' => 1, 'a' => 1 ),
					'classes' => array( 'site-header' => 1, 'entry-title' => 1, 'product_title' => 1, 'woocommerce-product-gallery' => 1 ),
					'ids'     => array( 'masthead' => 1, 'main' => 1 ),
				);
				$css = self::prune_css_by_tokens( self::minify_css_string( (string) @file_get_contents( $theme_css ), get_stylesheet_directory_uri() . '/' ), $fallback_tokens ); // phpcs:ignore
			}
		}

		$css = trim( substr( $css, 0, 24000 ) );
		if ( '' === $css ) {
			return array( 'ok' => false, 'css' => '', 'message' => 'قوانین CSS قابل استخراج در صفحه یافت نشد.' );
		}
		if ( $post_id > 0 ) {
			update_post_meta( $post_id, '_god_rocket_post_cpcss', $css );
		}
		return array(
			'ok'      => true,
			'css'     => $css,
			'message' => sprintf( 'مسیر قطعی CSS واقعی (%d بایت) از DOM صفحه استخراج شد.', strlen( $css ) ),
		);
	}

	/**
	 * Download and serve Google Fonts stylesheets locally (.woff2 inside uploads/god-seo-fonts/).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function localize_google_fonts( $html ) {
		if ( false === stripos( $html, 'fonts.googleapis.com' ) ) {
			return $html;
		}
		$uploads = wp_upload_dir();
		if ( empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return $html;
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'god-seo-fonts/';
		$url = trailingslashit( $uploads['baseurl'] ) . 'god-seo-fonts/';
		if ( ! self::ensure_dir( $dir, false ) ) {
			return $html;
		}

		return preg_replace_callback(
			'#<link\b[^>]*href=(["\'])(https://fonts\.googleapis\.com/css2?\?[^"\']+)\1[^>]*>#i',
			function ( $m ) use ( $dir, $url ) {
				$font_url  = html_entity_decode( $m[2], ENT_QUOTES );
				$hash      = md5( $font_url );
				$css_file  = $dir . 'gf-' . $hash . '.css';
				$css_href  = $url . 'gf-' . $hash . '.css';

				if ( ! file_exists( $css_file ) || ( time() - (int) @filemtime( $css_file ) ) > 30 * DAY_IN_SECONDS ) {
					if ( ! class_exists( 'God_Seo_Http_Policy' ) ) {
						return $m[0];
					}
					$resp = God_Seo_Http_Policy::request(
						$font_url,
						array(
							'timeout'    => 8,
							'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36',
						)
					);
					if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
						return $m[0];
					}
					$css_body = (string) wp_remote_retrieve_body( $resp );
					if ( false === stripos( $css_body, '@font-face' ) ) {
						return $m[0];
					}
					$css_body = preg_replace_callback(
						'#url\((https://fonts\.gstatic\.com/[^)]+\.(?:woff2?|ttf))\)#i',
						function ( $fm ) use ( $dir, $url ) {
							$src  = $fm[1];
							$ext  = pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_EXTENSION ) ?: 'woff2';
							$fn   = md5( $src ) . '.' . preg_replace( '/[^a-z0-9]/i', '', $ext );
							$path = $dir . $fn;
							if ( ! file_exists( $path ) ) {
								$bin = God_Seo_Http_Policy::request( $src, array( 'timeout' => 8 ) );
								if ( ! is_wp_error( $bin ) && 200 === (int) wp_remote_retrieve_response_code( $bin ) ) {
									$bytes = (string) wp_remote_retrieve_body( $bin );
									if ( strlen( $bytes ) > 200 && strlen( $bytes ) <= 1024 * 1024 ) {
										self::write_atomic( $path, $bytes );
									}
								}
							}
							return file_exists( $path ) ? 'url("' . esc_url_raw( $url . $fn ) . '")' : $fm[0];
						},
						$css_body
					);
					self::write_atomic( $css_file, self::minify_css_string( $css_body ) );
				}

				if ( file_exists( $css_file ) ) {
					return '<link rel="stylesheet" id="god-rocket-local-font-' . esc_attr( substr( $hash, 0, 8 ) ) . '" href="' . esc_url( $css_href ) . '" media="all" />';
				}
				return $m[0];
			},
			$html
		);
	}

	/**
	 * Apply CSS background-image LazyLoad (data-god-bg) and hover link prefetch fallback script.
	 *
	 * @param string $html     Page HTML.
	 * @param array  $settings Speed settings.
	 * @return string
	 */
	public static function apply_bg_lazyload_and_hover_preload( $html, array $settings ) {
		$need_observer = false;
		if ( ! empty( $settings['lazyload_bg_images'] ) ) {
			$bg_idx = 0;
			$html   = preg_replace_callback(
				'/(<[a-z][a-z0-9-]*\b[^>]*\sstyle\s*=\s*)(["\'])([^"\']*background-image\s*:\s*url\(([^)]+)\)[^"\']*)\2/i',
				function ( $m ) use ( &$bg_idx, &$need_observer ) {
					$bg_idx++;
					// Preserve first background-image element (possible above-the-fold hero banner).
					if ( 1 === $bg_idx || false !== stripos( $m[1], 'data-god-bg=' ) ) {
						return $m[0];
					}
					$bg_url = trim( trim( $m[4] ), "\"' \t\n\r" );
					if ( '' === $bg_url || 0 === strpos( $bg_url, 'data:' ) ) {
						return $m[0];
					}
					$new_style     = preg_replace( '/background-image\s*:\s*url\([^)]+\)\s*;?/i', '', $m[3] );
					$need_observer = true;
					return $m[1] . $m[2] . esc_attr( trim( (string) $new_style ) ) . $m[2] . ' data-god-bg="' . esc_url( $bg_url ) . '"';
				},
				$html
			);
		}

		$footer_js = '';
		if ( $need_observer ) {
			$footer_js .= '<script id="god-rocket-bg-lazy">!function(){var o=document.querySelectorAll("[data-god-bg]");if(!o.length)return;var s=function(e){var u=e.getAttribute("data-god-bg");u&&(e.style.backgroundImage="url(\'"+u.replace(/[\'\\\\]/g,"")+"\')",e.removeAttribute("data-god-bg"))};if(!("IntersectionObserver"in window)){o.forEach(s);return}var i=new IntersectionObserver(function(en){en.forEach(function(x){x.isIntersecting&&(s(x.target),i.unobserve(x.target))})},{rootMargin:"250px"});o.forEach(function(el){i.observe(el)})}();</script>';
		}
		if ( ! empty( $settings['preload_links_hover'] ) && ( function_exists( 'is_user_logged_in' ) ? ! is_user_logged_in() : true ) ) {
			$footer_js .= '<script id="god-rocket-hover-prefetch">!function(){var c={};function p(u){if(!u||c[u]||u.indexOf(location.origin)!==0||/[?#].*(?:add-to-cart|logout|wp-login|cart|checkout)/i.test(u))return;c[u]=1;var l=document.createElement("link");l.rel="prefetch";l.href=u;document.head.appendChild(l)}document.addEventListener("pointerover",function(e){var a=e.target&&e.target.closest?e.target.closest("a[href]"):null;a&&p(a.href)},{passive:!0})}();</script>';
		}
		if ( '' !== $footer_js ) {
			$html = str_ireplace( '</body>', $footer_js . "\n</body>", $html );
		}
		return $html;
	}

	/**
	 * Fire upstream cache purge (Cloudflare API and/or Varnish HTTP PURGE).
	 *
	 * @param array $settings Speed settings.
	 * @param array $urls     Optional list of specific URLs (empty = purge everything).
	 */
	public static function purge_upstream_caches( array $settings, array $urls = array() ) {
		if ( ! class_exists( 'God_Seo_Http_Policy' ) ) {
			return;
		}
		$cf_zone  = preg_replace( '/[^a-f0-9]/i', '', (string) ( $settings['cloudflare_zone_id'] ?? '' ) );
		$cf_token = trim( (string) ( $settings['cloudflare_api_token'] ?? '' ) );
		if ( '' !== $cf_zone && '' !== $cf_token ) {
			$endpoint = 'https://api.cloudflare.com/client/v4/zones/' . $cf_zone . '/purge_cache';
			$body     = ( ! empty( $urls ) && count( $urls ) <= 30 )
				? array( 'files' => array_values( array_unique( array_map( 'esc_url_raw', $urls ) ) ) )
				: array( 'purge_everything' => true );
			God_Seo_Http_Policy::request(
				$endpoint,
				array(
					'method'   => 'POST',
					'timeout'  => 4,
					'blocking' => false,
					'headers'  => array(
						'Authorization' => 'Bearer ' . $cf_token,
						'Content-Type'  => 'application/json',
					),
					'body'     => wp_json_encode( $body ),
				)
			);
		}
		if ( ! empty( $settings['varnish_purge'] ) ) {
			$targets = ! empty( $urls ) ? array_slice( $urls, 0, 10 ) : array( ! empty( $settings['varnish_purge_url'] ) ? $settings['varnish_purge_url'] : home_url( '/' ) );
			foreach ( $targets as $tu ) {
				God_Seo_Http_Policy::request(
					$tu,
					array(
						'method'   => 'PURGE',
						'timeout'  => 3,
						'blocking' => false,
					)
				);
			}
		}
	}
}
