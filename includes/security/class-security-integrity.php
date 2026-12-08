<?php
/**
 * GOD Security — Anti-Corruption (Integrity, Uploads Guard, .htaccess Rollback) & New Routes Security Auditor.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Integrity {

	/**
	 * Boot integrity & AJAX quarantine hooks cleanly.
	 */
	public static function boot() {
		add_action( 'admin_init', array( __CLASS__, 'enforce_ajax_quarantine' ), 0 );
	}

	/**
	 * Block quarantined unauthenticated wp_ajax_nopriv actions during AJAX execution.
	 */
	public static function enforce_ajax_quarantine() {
		if ( ! wp_doing_ajax() || is_user_logged_in() || God_Seo_Security_Loader::is_safe_mode() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$action = ( isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( '' === $action ) {
			return;
		}
		$s    = God_Seo_Security_Data::settings();
		$list = array_filter( array_map( 'sanitize_key', preg_split( '/[\r\n,]+/', (string) $s['quarantined_ajax_actions'] ) ) );
		if ( in_array( $action, $list, true ) ) {
			God_Seo_Security_Data::log_event( 'ajax_quarantine', 'high', 'درخواست به اکشن AJAX قرنطینه‌شده مسدود شد: ' . $action );
			wp_die( 'این مسیر AJAX توسط مدیر امنیتی قرنطینه شده است.', 'Forbidden', array( 'response' => 403 ) );
		}
	}

	/* ==================================================================
	 * 1. Core Plugin File Checksums & Anti-Tamper Integrity
	 * ================================================================== */

	/**
	 * Compute SHA-256 hashes of all GOD Plugin PHP & JS source files.
	 *
	 * @return array relative_path => sha256
	 */
	public static function compute_plugin_hashes() {
		$hashes = array();
		$root   = untrailingslashit( GOD_SEO_PATH );
		$scan   = array( $root . '/god-seo.php', $root . '/uninstall.php' );

		foreach ( array( $root . '/includes', $root . '/assets/js' ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( $file->isFile() && preg_match( '/\.(php|js)$/i', $file->getFilename() ) ) {
					$scan[] = $file->getPathname();
				}
			}
		}

		sort( $scan );
		foreach ( $scan as $abs ) {
			if ( is_readable( $abs ) ) {
				$rel            = ltrim( str_replace( array( $root, '\\' ), array( '', '/' ), $abs ), '/' );
				$hashes[ $rel ] = hash_file( 'sha256', $abs );
			}
		}
		return $hashes;
	}

	/**
	 * Persist current plugin file hashes as verified integrity baseline.
	 *
	 * @return array{ok:bool,count:int,message:string}
	 */
	public static function save_file_baseline() {
		$hashes = self::compute_plugin_hashes();
		update_option(
			God_Seo_Security_Data::FILE_BASE_OPT,
			array(
				'version' => GOD_SEO_VERSION,
				'saved'   => time(),
				'hashes'  => $hashes,
			),
			false
		);
		return array(
			'ok'      => true,
			'count'   => count( $hashes ),
			'message' => sprintf( 'اثر انگشت امنیتی (SHA-256) برای %d فایل اصلی افزونه ثبت شد.', count( $hashes ) ),
		);
	}

	/**
	 * Scan plugin files against saved SHA-256 baseline + scan uploads directory for rogue PHP scripts.
	 *
	 * @return array Full integrity report.
	 */
	public static function scan_integrity() {
		$current  = self::compute_plugin_hashes();
		$baseline = get_option( God_Seo_Security_Data::FILE_BASE_OPT, array() );
		$modified = array();
		$added    = array();
		$missing  = array();

		if ( is_array( $baseline ) && ! empty( $baseline['hashes'] ) && ( ! isset( $baseline['version'] ) || GOD_SEO_VERSION === $baseline['version'] ) ) {
			$prev = (array) $baseline['hashes'];
			foreach ( $current as $file => $hash ) {
				if ( ! isset( $prev[ $file ] ) ) {
					$added[] = $file;
				} elseif ( ! hash_equals( (string) $prev[ $file ], (string) $hash ) ) {
					$modified[] = $file;
				}
			}
			foreach ( $prev as $file => $hash ) {
				if ( ! isset( $current[ $file ] ) ) {
					$missing[] = $file;
				}
			}
		}

		$uploads      = wp_upload_dir();
		$uploads_dir  = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
		$rogue_php    = self::scan_uploads_for_php( $uploads_dir );
		$hta_path     = trailingslashit( $uploads_dir ) . '.htaccess';
		$hta_content  = is_readable( $hta_path ) ? (string) file_get_contents( $hta_path ) : '';
		$uploads_hard = ( '' !== $hta_content && false !== stripos( $hta_content, 'god-security-uploads' ) );

		$admins = get_users( array( 'role' => 'administrator', 'fields' => array( 'ID', 'user_login', 'user_registered' ) ) );

		return array(
			'has_baseline'     => ! empty( $baseline['hashes'] ) && isset( $baseline['version'] ) && GOD_SEO_VERSION === $baseline['version'],
			'total_files'      => count( $current ),
			'modified_files'   => $modified,
			'added_files'      => $added,
			'missing_files'    => $missing,
			'rogue_uploads_php'=> $rogue_php,
			'uploads_protected'=> $uploads_hard,
			'has_htaccess_bak' => false !== get_option( God_Seo_Security_Data::HTA_BAK_OPT, false ),
			'admin_count'      => count( $admins ),
			'admins'           => $admins,
			'debug_display'    => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
			'file_edit_locked' => ! current_user_can( 'edit_plugins' ) || ! empty( God_Seo_Security_Data::settings()['disallow_file_edit'] ),
		);
	}

	/**
	 * Scan wp-content/uploads (bounded) for unexpected PHP/executable scripts.
	 *
	 * @param string $dir Uploads directory path.
	 * @return array List of relative paths.
	 */
	public static function scan_uploads_for_php( $dir ) {
		$found = array();
		if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return $found;
		}
		$real_base = realpath( $dir );
		if ( false === $real_base ) {
			return $found;
		}
		$seen = 0;
		$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real_base, FilesystemIterator::SKIP_DOTS ) );
		$it->setMaxDepth( 6 );
		foreach ( $it as $file ) {
			if ( ++$seen > 2000 ) {
				break;
			}
			if ( $file->isFile() && preg_match( '/\.(?:php[0-9]?|phtml|phar|phps)$/i', $file->getFilename() ) ) {
				if ( 'index.php' === $file->getFilename() ) {
					$size    = (int) $file->getSize();
					$snippet = is_readable( $file->getPathname() ) ? (string) @file_get_contents( $file->getPathname(), false, null, 0, 4096 ) : ''; // phpcs:ignore
					$suspect = ( $size > 128 ) || (bool) preg_match( '/\b(?:eval|assert|base64_decode|gzinflate|shell_exec|system|passthru|proc_open)\s*\(|\$_(?:POST|GET|REQUEST|COOKIE)\b/i', $snippet );
					if ( ! $suspect ) {
						continue;
					}
				}
				$found[] = ltrim( str_replace( array( $real_base, '\\' ), array( '', '/' ), $file->getPathname() ), '/' );
				if ( count( $found ) >= 25 ) {
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Safely apply PHP execution block inside wp-content/uploads/.htaccess after taking an exact backup snapshot.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function apply_uploads_protection() {
		$uploads = wp_upload_dir();
		$dir     = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
		if ( ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) ) {
			return array( 'ok' => false, 'message' => 'پوشه uploads قابل نوشتن نیست.' );
		}

		$hta     = trailingslashit( $dir ) . '.htaccess';
		$prev    = file_exists( $hta ) && is_readable( $hta ) ? (string) file_get_contents( $hta ) : '__MISSING__';
		$marker  = '# BEGIN god-security-uploads';
		$markerE = '# END god-security-uploads';

		if ( false === get_option( God_Seo_Security_Data::HTA_BAK_OPT, false ) ) {
			update_option( God_Seo_Security_Data::HTA_BAK_OPT, $prev, false );
		}

		$rule = implode(
			"\n",
			array(
				$marker,
				'<FilesMatch "\.(?:php[0-9]?|phtml|phar|phps)$">',
				'  <IfModule mod_authz_core.c>',
				'    Require all denied',
				'  </IfModule>',
				'  <IfModule !mod_authz_core.c>',
				'    Order deny,allow',
				'    Deny from all',
				'  </IfModule>',
				'</FilesMatch>',
				$markerE,
			)
		);

		$clean = ( '__MISSING__' === $prev ) ? '' : preg_replace( '/# BEGIN god-security-uploads.*?# END god-security-uploads\s*/s', '', $prev );
		$next  = rtrim( $clean ) . ( '' !== trim( $clean ) ? "\n\n" : '' ) . $rule . "\n";

		if ( file_exists( $hta ) && ! wp_is_writable( $hta ) ) {
			@chmod( $hta, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}
		if ( false === @file_put_contents( $hta, $next ) ) { // phpcs:ignore
			return array( 'ok' => false, 'message' => 'خطا در نوشتن فایل .htaccess در پوشه آپلودها (سطح دسترسی فایل یا پوشه uploads را بررسی کنید).' );
		}

		God_Seo_Security_Data::log_event( 'uploads_hardened', 'low', 'قانون مسدودسازی اجرای PHP در پوشه uploads اعمال و نسخه پشتیبان ذخیره شد.' );
		return array( 'ok' => true, 'message' => 'دیوار دفاعی .htaccess در پوشه uploads فعال شد و بکاپ قبلی ذخیره گردید.' );
	}

	/**
	 * Rollback wp-content/uploads/.htaccess cleanly to its exact pre-protection state (anti-corruption guarantee).
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function restore_uploads_htaccess() {
		$bak = get_option( God_Seo_Security_Data::HTA_BAK_OPT, false );
		if ( false === $bak ) {
			return array( 'ok' => false, 'message' => 'نسخه پشتیبانی از .htaccess قبلی یافت نشد.' );
		}
		$uploads = wp_upload_dir();
		$dir     = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
		$hta     = trailingslashit( $dir ) . '.htaccess';
		if ( file_exists( $hta ) && ! wp_is_writable( $hta ) ) {
			@chmod( $hta, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache( true, $hta );
		}

		// Remove only the GOD block; other rules added since stay.
		$cur   = file_exists( $hta ) && is_readable( $hta ) ? (string) file_get_contents( $hta ) : ''; // phpcs:ignore
		$clean = trim( (string) preg_replace( '/# BEGIN god-security-uploads.*?# END god-security-uploads\s*/s', '', $cur ) );
		if ( '' === $clean && ( '__MISSING__' === $bak || '' === trim( (string) $bak ) ) ) {
			if ( file_exists( $hta ) ) {
				wp_delete_file( $hta );
				if ( file_exists( $hta ) ) {
					return array( 'ok' => false, 'message' => 'امکان حذف فایل .htaccess ساخته شده نبود.' );
				}
			}
		} elseif ( file_exists( $hta ) && false === @file_put_contents( $hta, $clean . "\n" ) ) { // phpcs:ignore
			return array( 'ok' => false, 'message' => 'خطا در بازگردانی محتوای قبلی .htaccess.' );
		}
		delete_option( God_Seo_Security_Data::HTA_BAK_OPT );
		return array( 'ok' => true, 'message' => 'فایل .htaccess پوشه uploads با موفقیت به وضعیت قبل بازگردانده شد.' );
	}

	/* ==================================================================
	 * 2. New Routes & Endpoints Security Auditor (بررسی امنیت مسیرهای جدید)
	 * ================================================================== */

	/**
	 * Audit ALL registered REST routes, unauthenticated wp_ajax_nopriv handlers,
	 * rewrite rules and compare against saved Route Baseline to flag new routes immediately.
	 *
	 * @return array Full route security inventory & diff metrics.
	 */
	public static function audit_routes() {
		$server   = rest_get_server();
		$routes   = $server->get_routes();
		$baseline = get_option( God_Seo_Security_Data::BASELINE_OPT, array() );
		$has_base = is_array( $baseline ) && ! empty( $baseline['keys'] );
		$base_map = $has_base ? array_flip( (array) $baseline['keys'] ) : array();

		$rest_rows      = array();
		$all_keys       = array();
		$risky_count    = 0;
		$new_count      = 0;
		$current_routes = array();

		$known_public_safe = array(
			'/oembed/1.0/embed',
			'/oembed/1.0/proxy',
		);

		foreach ( $routes as $route => $handlers ) {
			if ( ! is_array( $handlers ) ) {
				continue;
			}
			$methods     = array();
			$perm_state  = 'protected';
			$risk        = 'low';
			$note        = 'دارای بررسی سطح دسترسی اختصاصی';

			foreach ( $handlers as $handler ) {
				if ( ! is_array( $handler ) ) {
					continue;
				}
				$handler_methods = array();
				if ( ! empty( $handler['methods'] ) ) {
					foreach ( (array) $handler['methods'] as $m => $on ) {
						if ( $on ) {
							$upper             = strtoupper( (string) $m );
							$methods[]         = $upper;
							$handler_methods[] = $upper;
						}
					}
				}
				$cb = isset( $handler['permission_callback'] ) ? $handler['permission_callback'] : null;
				if ( null === $cb || '__return_true' === $cb ) {
					$has_mutation = (bool) array_intersect( $handler_methods, array( 'POST', 'PUT', 'PATCH', 'DELETE' ) );
					if ( in_array( $route, $known_public_safe, true ) && ! $has_mutation ) {
						$perm_state = 'public_read';
						$note       = 'مسیر خواندنی عمومی استاندارد';
					} elseif ( $has_mutation ) {
						$perm_state = 'public_write';
						$risk       = 'high';
						$note       = 'درخواست تغییر وضعیت عمومی (__return_true / بدون permission_callback)';
					} else {
						$perm_state = 'public_read';
						$risk       = ( 0 === strpos( $route, '/wp/v2/users' ) ) ? 'high' : 'medium';
						$note       = ( 0 === strpos( $route, '/wp/v2/users' ) ) ? 'افشای لیست کاربران (تحت محافظت GOD Security)' : 'بدون قفل احراز هویت (عمومی)';
					}
				}
			}

			$methods    = array_values( array_unique( $methods ) );
			$key        = 'rest:' . $route . '|' . implode( ',', $methods );
			$all_keys[] = $key;
			$is_new     = $has_base && ! isset( $base_map[ $key ] );
			if ( $is_new ) {
				$new_count++;
			}
			if ( 'high' === $risk ) {
				$risky_count++;
			}

			// Keep table focused on custom plugin/theme/user routes or newly discovered / risky ones (skip core noisy taxonomies unless new/risky).
			$is_core_noise = ( 0 === strpos( $route, '/wp/v2/' ) && 'low' === $risk && ! $is_new ) || '/' === $route;
			if ( ! $is_core_noise ) {
				$rest_rows[] = array(
					'key'        => $key,
					'route'      => $route,
					'methods'    => implode( ', ', $methods ),
					'permission' => $perm_state,
					'risk'       => $risk,
					'is_new'     => $is_new,
					'note'       => $note,
				);
			}
		}

		// Audit unauthenticated wp_ajax_nopriv_* hooks.
		$ajax_rows = array();
		global $wp_filter;
		if ( is_array( $wp_filter ) ) {
			foreach ( $wp_filter as $hook => $hook_obj ) {
				if ( 0 !== strpos( (string) $hook, 'wp_ajax_nopriv_' ) ) {
					continue;
				}
				$action_name = substr( $hook, 15 );
				$key         = 'ajax:' . $action_name;
				$all_keys[]  = $key;
				$is_new      = $has_base && ! isset( $base_map[ $key ] );
				if ( $is_new ) {
					$new_count++;
				}
				$ajax_rows[] = array(
					'key'    => $key,
					'action' => $action_name,
					'is_new' => $is_new,
					'source' => self::describe_hook_origin( $hook_obj ),
				);
			}
		}

		// Track custom rewrite endpoints count cleanly.
		$rewrites    = get_option( 'rewrite_rules', array() );
		$rw_count    = is_array( $rewrites ) ? count( $rewrites ) : 0;
		$base_rw     = ( $has_base && isset( $baseline['rewrite_count'] ) ) ? (int) $baseline['rewrite_count'] : $rw_count;

		return array(
			'has_baseline'  => $has_base,
			'baseline_time' => $has_base && ! empty( $baseline['saved'] ) ? (int) $baseline['saved'] : 0,
			'total_rest'    => count( $routes ),
			'total_ajax'    => count( $ajax_rows ),
			'rewrite_count' => $rw_count,
			'rewrite_delta' => $rw_count - $base_rw,
			'risky_count'   => $risky_count,
			'new_count'     => $new_count,
			'all_keys'      => $all_keys,
			'rest_rows'     => $rest_rows,
			'ajax_rows'     => $ajax_rows,
		);
	}

	/**
	 * Persist the current REST + AJAX route inventory as the approved safe baseline.
	 *
	 * @return array{ok:bool,count:int,message:string}
	 */
	public static function save_route_baseline() {
		$audit = self::audit_routes();
		update_option(
			God_Seo_Security_Data::BASELINE_OPT,
			array(
				'saved'         => time(),
				'keys'          => $audit['all_keys'],
				'rewrite_count' => $audit['rewrite_count'],
			),
			false
		);
		God_Seo_Security_Data::log_event( 'route_baseline', 'low', sprintf( 'مبنای امن مسیرهای جدید ثبت شد (%d مسیر REST/AJAX).', count( $audit['all_keys'] ) ) );
		return array(
			'ok'      => true,
			'count'   => count( $audit['all_keys'] ),
			'message' => sprintf( 'مبنای امن %d مسیر ثبت شد؛ هر مسیر جدید از این پس بلافاصله علامت‌گذاری می‌شود.', count( $audit['all_keys'] ) ),
		);
	}

	/**
	 * Add or remove a REST route prefix or AJAX action in Quarantine settings cleanly.
	 *
	 * @param string $kind   'rest'|'ajax'.
	 * @param string $target Prefix (e.g. /foo/v1) or ajax action name.
	 * @return array{ok:bool,message:string}
	 */
	public static function toggle_route_quarantine( $kind, $target ) {
		$s      = God_Seo_Security_Data::settings();
		$target = trim( sanitize_text_field( (string) $target ) );
		if ( '' === $target ) {
			return array( 'ok' => false, 'message' => 'مسیر نامعتبر است.' );
		}
		if ( 'ajax' === $kind ) {
			$target = sanitize_key( $target );
			$cur    = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['quarantined_ajax_actions'] ) ) );
			if ( in_array( $target, $cur, true ) ) {
				$cur = array_diff( $cur, array( $target ) );
				$msg = 'اکشن AJAX از قرنطینه خارج شد: ' . $target;
			} else {
				$cur[] = $target;
				$msg   = 'اکشن AJAX قرنطینه شد (دسترسی مهمان مسدود): ' . $target;
			}
			God_Seo_Security_Data::save_settings( array( 'quarantined_ajax_actions' => implode( "\n", $cur ) ) );
			return array( 'ok' => true, 'message' => $msg );
		}

		// Protect GOD SEO's own admin routes (and root REST index) from accidental quarantine!
		$norm = '/' . ltrim( $target, '/' );
		if ( 0 === stripos( $norm, '/god-seo/' ) || '/' === $norm ) {
			return array( 'ok' => false, 'message' => 'مسیرهای داخلی GOD Plugins قابل قرنطینه نیستند.' );
		}
		$cur = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $s['quarantined_rest_prefixes'] ) ) );
		if ( in_array( $target, $cur, true ) ) {
			$cur = array_diff( $cur, array( $target ) );
			$msg = 'مسیر REST از قرنطینه خارج شد: ' . $target;
		} else {
			$cur[] = $target;
			$msg   = 'مسیر REST قرنطینه شد (برای غیرادمین مسدود): ' . $target;
		}
		God_Seo_Security_Data::save_settings( array( 'quarantined_rest_prefixes' => implode( "\n", $cur ) ) );
		return array( 'ok' => true, 'message' => $msg );
	}

	/**
	 * Safely inspect the file/class defining the first callback on a WP_Hook.
	 *
	 * @param mixed $hook_obj WP_Hook instance.
	 * @return string
	 */
	private static function describe_hook_origin( $hook_obj ) {
		if ( ! is_object( $hook_obj ) || empty( $hook_obj->callbacks ) ) {
			return '—';
		}
		foreach ( $hook_obj->callbacks as $cbs ) {
			foreach ( $cbs as $cb ) {
				if ( empty( $cb['function'] ) ) {
					continue;
				}
				try {
					$fn = $cb['function'];
					if ( is_array( $fn ) && 2 === count( $fn ) ) {
						$ref  = new ReflectionMethod( $fn[0], $fn[1] );
						$name = ( is_object( $fn[0] ) ? get_class( $fn[0] ) : $fn[0] ) . '::' . $fn[1];
					} elseif ( is_string( $fn ) || $fn instanceof Closure ) {
						$ref  = new ReflectionFunction( $fn );
						$name = $fn instanceof Closure ? 'Closure' : $fn;
					} else {
						continue;
					}
					$file = str_replace( array( WP_CONTENT_DIR, '\\' ), array( 'wp-content', '/' ), (string) $ref->getFileName() );
					return $name . ' (' . $file . ':' . $ref->getStartLine() . ')';
				} catch ( Throwable $e ) {
					return 'Callable';
				}
			}
		}
		return '—';
	}
}
