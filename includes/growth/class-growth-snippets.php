<?php
/**
 * Code Snippets (WPCode-style): PHP / JS / CSS / HTML snippets with
 * locations, conditions, a curated SEO & speed library, syntax checking,
 * automatic deactivation on errors and a safe-mode URL switch.
 *
 * Safety:
 * - Saving requires manage_options + unfiltered_html; PHP snippets are
 *   disabled entirely when DISALLOW_FILE_EDIT or GOD_SEO_DISABLE_PHP_SNIPPETS is true.
 * - PHP is syntax-checked (token_get_all TOKEN_PARSE) before saving.
 * - Throwables deactivate the snippet; fatal errors are caught on shutdown.
 * - Safe mode (skips all PHP snippets) is operator/admin controlled only: the
 *   GOD_SEO_SNIPPETS_SAFE_MODE constant, a nonce'd ?god-seo-safe-mode=<nonce> link used by a
 *   logged-in administrator, or a temporary recovery flag set after ambiguous repeated fatals.
 *   A bare/anonymous ?god-seo-safe-mode=1 (or =0) has NO effect.
 * - Deferred failures: a snippet may register a callback that fails later (outside the
 *   eval). Arbitrary callbacks cannot be wrapped, so the shutdown handler attributes a fatal
 *   to the PHP snippets that ran in that request (recently activated ones first), deactivates
 *   a recently activated snippet at once and others after 3 fatal requests. Limits: attribution
 *   is heuristic; a fatal that skips shutdown handlers (timeout/OOM kill) is not seen; code
 *   that only runs in a context nobody requests is not exercised by the health check.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Snippets {

	/**
	 * Snippet currently executing (for the fatal-error handler).
	 *
	 * @var string
	 */
	private static $running = '';

	/**
	 * Shutdown handler registered?
	 *
	 * @var bool
	 */
	private static $shutdown = false;

	/**
	 * IDs of PHP snippets executed during this request.
	 *
	 * @var string[]
	 */
	private static $ran = array();

	const HEALTH_OPTION   = 'god_seo_snippets_health';
	const RECOVERY_OPTION = 'god_seo_snippets_recovery';
	const RECENT_WINDOW   = 600; // Seconds a snippet counts as recently activated.
	const FATAL_LIMIT     = 3;   // Fatal requests before an older snippet is deactivated.

	/**
	 * Location labels.
	 *
	 * @return array
	 */
	public static function locations() {
		$base = array(
			'php_everywhere' => "PHP — اجرا در همه جا (مثل \u{2066}functions.php\u{2069})",
			'php_frontend'   => 'PHP — فقط سایت (با شرط‌ها)',
			'php_admin'      => 'PHP — فقط پیشخوان',
			'head'           => 'سربرگ سایت (wp_head)',
			'body_open'      => 'ابتدای body',
			'footer'         => 'فوتر سایت (wp_footer)',
			'before_content' => 'قبل از محتوای نوشته',
			'after_content'  => 'بعد از محتوای نوشته',
			'shortcode'      => 'فقط شورت‌کد [god_coder id="..."]',
		);
		if ( class_exists( 'God_Seo_Growth_Coder_Pro' ) ) {
			return array_merge( $base, God_Seo_Growth_Coder_Pro::extra_locations() );
		}
		return $base;
	}

	/**
	 * All snippets.
	 *
	 * @return array
	 */
	public static function all() {
		$s = get_option( 'god_seo_snippets', array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Are PHP snippets allowed on this install?
	 *
	 * @return bool
	 */
	public static function php_allowed() {
		return ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) && ! ( defined( 'GOD_SEO_DISABLE_PHP_SNIPPETS' ) && GOD_SEO_DISABLE_PHP_SNIPPETS );
	}

	/**
	 * Safe mode for this request?
	 *
	 * Active only when (a) GOD_SEO_SNIPPETS_SAFE_MODE is true, (c) the persisted recovery flag
	 * has not expired, or (b) the request carries a valid non-empty nonce AND the current user
	 * can manage_options. Evaluated lazily at execution time so the user is known.
	 *
	 * @return bool
	 */
	public static function safe_mode() {
		if ( defined( 'GOD_SEO_SNIPPETS_SAFE_MODE' ) && GOD_SEO_SNIPPETS_SAFE_MODE ) {
			return true;
		}
		if ( (int) get_option( self::RECOVERY_OPTION, 0 ) > time() ) {
			return true;
		}
		if ( ! isset( $_GET['god-seo-safe-mode'] ) || ! is_string( $_GET['god-seo-safe-mode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( $_GET['god-seo-safe-mode'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $nonce || '0' === $nonce ) {
			return false;
		}
		return current_user_can( 'manage_options' ) && (bool) wp_verify_nonce( $nonce, 'god_seo_safe_mode' );
	}

	/**
	 * Nonce'd safe-mode URL for the current administrator.
	 *
	 * @return string
	 */
	public static function safe_mode_url() {
		return add_query_arg( 'god-seo-safe-mode', wp_create_nonce( 'god_seo_safe_mode' ), home_url( '/' ) );
	}

	/* ==================================================================
	 * Runtime
	 * ================================================================== */

	/**
	 * Boot runtime hooks from the compact autoloaded runtime option.
	 */
	public static function boot_runtime() {
		$active = get_option( 'god_seo_snippets_runtime', array() );
		if ( empty( $active ) || ! is_array( $active ) ) {
			return;
		}
		usort(
			$active,
			function ( $a, $b ) {
				return (int) $a['priority'] - (int) $b['priority'];
			}
		);
		foreach ( $active as $sn ) {
			switch ( $sn['location'] ) {
				case 'php_everywhere':
					if ( self::user_ok( $sn ) && ( ! empty( $sn['active'] ) || ( ! empty( $sn['test_mode'] ) && current_user_can( 'manage_options' ) ) ) ) {
						self::run_php( $sn );
					}
					break;
				case 'php_admin':
					if ( is_admin() ) {
						add_action(
							'admin_init',
							function () use ( $sn ) {
								if ( ! empty( $sn['active'] ) || ( ! empty( $sn['test_mode'] ) && current_user_can( 'manage_options' ) ) ) {
									self::run_php( $sn );
								}
							},
							(int) $sn['priority']
						);
					}
					break;
				case 'php_frontend':
					if ( ! is_admin() ) {
						add_action(
							'wp',
							function () use ( $sn ) {
								if ( self::conditions_ok( $sn ) ) {
									self::run_php( $sn );
								}
							},
							(int) $sn['priority']
						);
					}
					break;
				case 'head':
				case 'footer':
				case 'body_open':
					$hook = 'head' === $sn['location'] ? 'wp_head' : ( 'footer' === $sn['location'] ? 'wp_footer' : 'wp_body_open' );
					add_action(
						$hook,
						function () use ( $sn ) {
							if ( self::conditions_ok( $sn ) ) {
								echo self::render( $sn ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
						},
						(int) $sn['priority']
					);
					break;
				case 'before_content':
				case 'after_content':
					add_filter(
						'the_content',
						function ( $content ) use ( $sn ) {
							if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || ! self::conditions_ok( $sn ) ) {
								return $content;
							}
							$html = self::render( $sn );
							return 'before_content' === $sn['location'] ? $html . $content : $content . $html;
						},
						(int) $sn['priority']
					);
					break;
				default:
					if ( class_exists( 'God_Seo_Growth_Coder_Pro' ) ) {
						God_Seo_Growth_Coder_Pro::attach_extended_location( $sn );
					}
					break;
			}
		}
		add_shortcode( 'god_seo_snippet', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'god_coder', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * User condition (safe to evaluate early).
	 *
	 * @param array $sn Snippet.
	 * @return bool
	 */
	private static function user_ok( $sn ) {
		$u = isset( $sn['conditions']['users'] ) ? $sn['conditions']['users'] : 'all';
		if ( 'logged_in' === $u ) {
			return is_user_logged_in();
		}
		if ( 'logged_out' === $u ) {
			return ! is_user_logged_in();
		}
		return true;
	}

	/**
	 * Full condition check (needs the main query).
	 *
	 * @param array $sn Snippet.
	 * @return bool
	 */
	public static function conditions_ok( $sn ) {
		if ( class_exists( 'God_Seo_Growth_Coder_Pro' ) && ! God_Seo_Growth_Coder_Pro::advanced_conditions_ok( $sn ) ) {
			return false;
		}
		$c = isset( $sn['conditions'] ) ? $sn['conditions'] : array();
		if ( ! self::user_ok( $sn ) ) {
			return false;
		}
		$device = isset( $c['device'] ) ? $c['device'] : 'all';
		if ( 'mobile' === $device && ! wp_is_mobile() ) {
			return false;
		}
		if ( 'desktop' === $device && wp_is_mobile() ) {
			return false;
		}
		if ( ! empty( $c['post_types'] ) && ! is_singular( (array) $c['post_types'] ) ) {
			return false;
		}
		if ( ! empty( $c['ids'] ) && ! in_array( (int) get_queried_object_id(), array_map( 'intval', (array) $c['ids'] ), true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Public PHP runner wrapper for WooCommerce/extended snippet locations.
	 *
	 * @param array $sn Snippet.
	 */
	public static function execute_php_snippet( $sn ) {
		self::run_php( $sn );
	}

	/**
	 * Render a JS/CSS/HTML/Universal/Text snippet.
	 *
	 * @param array $sn Snippet.
	 * @return string
	 */
	private static function render( $sn ) {
		if ( class_exists( 'God_Seo_Growth_Coder_Pro' ) && in_array( $sn['type'], array( 'universal', 'text' ), true ) ) {
			return God_Seo_Growth_Coder_Pro::render_extended( $sn );
		}
		$code = (string) $sn['code'];
		if ( 'js' === $sn['type'] && false === stripos( $code, '<script' ) ) {
			return "<script>\n" . $code . "\n</script>\n";
		}
		if ( 'css' === $sn['type'] && false === stripos( $code, '<style' ) ) {
			return "<style>\n" . $code . "\n</style>\n";
		}
		return $code . "\n";
	}

	/**
	 * Shortcode output.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts   = shortcode_atts( array( 'id' => '' ), $atts );
		$active = get_option( 'god_seo_snippets_runtime', array() );
		foreach ( (array) $active as $sn ) {
			if ( $sn['id'] === $atts['id'] && 'php' !== $sn['type'] && self::conditions_ok( $sn ) ) {
				return self::render( $sn );
			}
		}
		return '';
	}

	/**
	 * Execute a PHP snippet with error capture.
	 *
	 * @param array $sn Snippet.
	 */
	private static function run_php( $sn ) {
		if ( ! self::php_allowed() || self::safe_mode() ) {
			return;
		}
		if ( ! self::$shutdown ) {
			register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
			self::$shutdown = true;
		}
		self::$running         = $sn['id'];
		self::$ran[ $sn['id'] ] = $sn['id'];
		$code                  = preg_replace( '/^\s*<\?php/i', '', (string) $sn['code'] );
		$code                  = preg_replace( '/\?>\s*$/', '', $code );
		try {
			eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Admin-authored snippet, syntax-checked on save.
		} catch ( Throwable $e ) {
			self::deactivate( $sn['id'], $e->getMessage() . ' (خط ' . $e->getLine() . ')' );
		}
		self::$running = '';
	}

	/**
	 * Shutdown: a fatal inside the running snippet deactivates it at once; a fatal
	 * after snippets ran (e.g. a deferred callback) is counted; clean requests
	 * expire stale counters.
	 */
	public static function on_shutdown() {
		$err   = error_get_last();
		$fatal = $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true );
		if ( ! $fatal ) {
			self::record_clean();
			return;
		}
		$msg = $err['message'] . ' (خط ' . $err['line'] . ')';
		if ( '' !== self::$running ) {
			self::deactivate( self::$running, $msg );
			return;
		}
		// Only blame snippets for fatals raised in snippet code. Functions/closures a
		// snippet defines (including deferred hook callbacks) report "eval()'d code"
		// as their file, so deferred failures are still caught, while a timeout or
		// memory fatal elsewhere (which anyone could provoke by hitting a heavy URL)
		// can never switch off healthy snippets.
		$in_eval = self::fatal_from_snippet_code( $err );
		if ( ! $in_eval ) {
			return;
		}
		self::record_fatal( array_values( self::$ran ), $msg, $in_eval );
	}

	/**
	 * Did this fatal originate in snippet code? True when the error is raised in
	 * eval'd code, or when it is an uncaught Throwable whose stack trace passes
	 * through eval'd code (a snippet callback calling into another plugin that
	 * throws). Resource fatals (timeouts, memory) carry no trace and are only
	 * blamed when raised inside snippet code itself. Public for tests.
	 *
	 * @param array $err error_get_last() result.
	 * @return bool
	 */
	public static function fatal_from_snippet_code( $err ) {
		if ( ! is_array( $err ) ) {
			return false;
		}
		$marker = "eval()'d code";
		if ( false !== strpos( (string) ( isset( $err['file'] ) ? $err['file'] : '' ), $marker ) ) {
			return true;
		}
		$msg = (string) ( isset( $err['message'] ) ? $err['message'] : '' );
		if ( 0 !== strpos( $msg, 'Uncaught ' ) ) {
			return false;
		}
		// Use PHP's own trace (the LAST "Stack trace:"; the exception message, which
		// may contain request data, comes before it) and require a real frame line
		// "#N /path(LINE) : eval()'d code(LINE): ...".
		$pos = strrpos( $msg, "\nStack trace:\n" );
		if ( false === $pos ) {
			return false;
		}
		return 1 === preg_match( "/^#\d+ [^\n]*\(\d+\) : eval\(\)'d code\(\d+\): /m", substr( $msg, $pos ) );
	}

	/**
	 * Count a fatal request against the snippets that ran in it and deactivate
	 * offenders: recently activated/edited snippets immediately, others after
	 * FATAL_LIMIT fatal requests. Public for unit tests.
	 *
	 * @param string[] $ids     Snippet IDs that ran in the failing request.
	 * @param string   $message Error text.
	 * @param bool     $in_eval Whether the fatal originated in eval'd snippet code.
	 * @return string[] IDs deactivated.
	 */
	public static function record_fatal( $ids, $message, $in_eval = true ) {
		$all    = self::all();
		$health = get_option( self::HEALTH_OPTION, array() );
		$health = is_array( $health ) ? $health : array();
		$now    = time();
		$ids    = array_values(
			array_filter(
				(array) $ids,
				function ( $id ) use ( $all ) {
					return isset( $all[ $id ] ) && ! empty( $all[ $id ]['active'] );
				}
			)
		);
		if ( empty( $ids ) ) {
			return array();
		}
		// Prefer blaming recently activated/edited snippets when there are any.
		$recent      = array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $all, $now ) {
					return ! empty( $all[ $id ]['activated_at'] ) && ( $now - (int) $all[ $id ]['activated_at'] ) <= self::RECENT_WINDOW;
				}
			)
		);
		$blamed      = $recent ? $recent : $ids;
		$deactivated = array();
		foreach ( $blamed as $id ) {
			$n = ( isset( $health[ $id ]['n'] ) ? (int) $health[ $id ]['n'] : 0 ) + 1;
			if ( $recent || $n >= self::FATAL_LIMIT ) {
				$deactivated[] = $id;
				unset( $health[ $id ] );
			} else {
				$health[ $id ] = array(
					'n' => $n,
					't' => $now,
				);
			}
		}
		update_option( self::HEALTH_OPTION, $health, true );
		foreach ( $deactivated as $id ) {
			self::deactivate( $id, ( $in_eval ? '' : 'خطای مرگبار پس از اجرای اسنیپت: ' ) . $message );
		}
		if ( count( $deactivated ) > 1 && ! $recent ) {
			// Culprit could not be isolated: suspend PHP snippets briefly as a safety net.
			update_option( self::RECOVERY_OPTION, $now + self::RECENT_WINDOW, true );
		}
		return $deactivated;
	}

	/**
	 * Clean request: expire stale failure counters (at most once a minute).
	 */
	public static function record_clean() {
		$health = get_option( self::HEALTH_OPTION, array() );
		if ( empty( $health ) || ! is_array( $health ) ) {
			return;
		}
		$now = time();
		if ( get_transient( 'god_seo_snip_health_gc' ) ) {
			return;
		}
		set_transient( 'god_seo_snip_health_gc', 1, 60 );
		foreach ( $health as $id => $h ) {
			if ( $now - (int) ( isset( $h['t'] ) ? $h['t'] : 0 ) > self::RECENT_WINDOW ) {
				unset( $health[ $id ] );
			}
		}
		update_option( self::HEALTH_OPTION, $health, true );
	}

	/**
	 * Staged health check after activating a PHP snippet: loopback requests run the
	 * snippets; a 5xx or fatal marker deactivates it. An unreachable loopback is
	 * inconclusive (the snippet stays active; shutdown tracking still protects).
	 *
	 * @param string $id Snippet ID.
	 * @return string Error message, or '' when healthy/inconclusive.
	 */
	public static function health_check( $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) || empty( $all[ $id ]['active'] ) || 'php' !== $all[ $id ]['type'] ) {
			return '';
		}
		$token = wp_generate_password( 12, false );
		if ( 'php_admin' === $all[ $id ]['location'] ) {
			$url = add_query_arg(
				array(
					'action'     => 'god_seo_hc',
					'god_seo_hc' => $token,
				),
				admin_url( 'admin-ajax.php' )
			);
		} else {
			$url = add_query_arg( 'god_seo_hc', $token, home_url( '/' ) );
		}
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'sslverify'   => God_Seo_Http_Policy::ssl_verify( $url ),
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return '';
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = (string) wp_remote_retrieve_body( $resp );
		if ( $code >= 500 || preg_match( '/Fatal error:|Parse error:|There has been a critical error on this website/i', $body ) ) {
			$msg = 'بررسی سلامت ناموفق بود (HTTP ' . $code . ')؛ اسنیپت خودکار غیرفعال شد.';
			self::deactivate( $id, $msg );
			return $msg;
		}
		return '';
	}

	/**
	 * Deactivate a snippet and store its error.
	 *
	 * @param string $id    Snippet ID.
	 * @param string $error Error message.
	 */
	public static function deactivate( $id, $error ) {
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			$all[ $id ]['active']    = 0;
			$all[ $id ]['test_mode'] = 0;
			$all[ $id ]['error']     = sanitize_text_field( mb_substr( $error, 0, 300 ) );
			update_option( 'god_seo_snippets', $all, false );
			self::compile( $all );
			$admin_email = get_option( 'admin_email' );
			if ( is_email( $admin_email ) && function_exists( 'wp_mail' ) ) {
				@wp_mail( // phpcs:ignore
					$admin_email,
					'[GOD Coder] غیرفعال‌سازی خودکار اسنیپت خطادار: ' . ( isset( $all[ $id ]['title'] ) ? $all[ $id ]['title'] : $id ),
					"اسنیپت «{$all[$id]['title']}» به‌دلیل خطای اجرایی به‌صورت خودکار غیرفعال شد تا سایت از کار نیفتد.\nخطا: {$all[$id]['error']}"
				);
			}
		}
	}

	/**
	 * Build the compact runtime option from active (or Test Mode) snippets.
	 *
	 * @param array $all Snippets.
	 */
	private static function compile( $all ) {
		$runtime = array();
		foreach ( $all as $sn ) {
			if ( ! empty( $sn['active'] ) || ! empty( $sn['test_mode'] ) ) {
				$runtime[] = array(
					'id'         => $sn['id'],
					'type'       => $sn['type'],
					'location'   => $sn['location'],
					'code'       => $sn['code'],
					'priority'   => (int) $sn['priority'],
					'active'     => ! empty( $sn['active'] ) ? 1 : 0,
					'test_mode'  => ! empty( $sn['test_mode'] ) ? 1 : 0,
					'conditions' => $sn['conditions'],
				);
			}
		}
		update_option( 'god_seo_snippets_runtime', $runtime, true );
	}

	/* ==================================================================
	 * Admin operations
	 * ================================================================== */

	/**
	 * Can the current user save snippets?
	 *
	 * @param string $type Snippet type.
	 * @return true|string True or error message.
	 */
	private static function can_save( $type ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
			return 'برای ذخیره کد به دسترسی مدیر کل و unfiltered_html نیاز دارید.';
		}
		if ( in_array( $type, array( 'php', 'universal' ), true ) && ! self::php_allowed() ) {
			return 'کد PHP روی این سایت غیرفعال است (DISALLOW_FILE_EDIT یا GOD_SEO_DISABLE_PHP_SNIPPETS).';
		}
		return true;
	}

	/**
	 * Lint PHP (or mixed Universal HTML+PHP) code.
	 *
	 * @param string $code Code.
	 * @param bool   $universal Whether code starts in HTML mode.
	 * @return string Error or ''.
	 */
	public static function lint_php( $code, $universal = false ) {
		$src = $universal ? ( '<?php ?>' . (string) $code ) : ( '<?php ' . preg_replace( '/^\s*<\?php/i', '', (string) $code ) );
		try {
			token_get_all( $src, TOKEN_PARSE );
		} catch ( ParseError $e ) {
			return 'خطای نحوی PHP: ' . $e->getMessage() . ' (خط ' . $e->getLine() . ')';
		}
		return '';
	}

	/**
	 * Save (create/update) a snippet.
	 *
	 * @param array $a Fields.
	 * @return array{ok:bool,message:string}
	 */
	public static function save( $a ) {
		$type = isset( $a['type'] ) && in_array( $a['type'], array( 'php', 'universal', 'text', 'js', 'css', 'html' ), true ) ? $a['type'] : 'html';
		$can  = self::can_save( $type );
		if ( true !== $can ) {
			return array(
				'ok'      => false,
				'message' => $can,
			);
		}
		$locs = self::locations();
		$loc  = isset( $a['location'] ) && isset( $locs[ $a['location'] ] ) ? $a['location'] : 'footer';
		$code = isset( $a['code'] ) ? (string) $a['code'] : '';
		if ( 'php' === $type && 0 !== strpos( $loc, 'php_' ) && 0 !== strpos( $loc, 'wc_' ) ) {
			$loc = 'php_frontend';
		}
		if ( 'php' !== $type && 0 === strpos( $loc, 'php_' ) ) {
			$loc = 'footer';
		}
		if ( '' === trim( $code ) ) {
			return array(
				'ok'      => false,
				'message' => 'کد خالی است.',
			);
		}
		if ( in_array( $type, array( 'php', 'universal' ), true ) ) {
			$err = self::lint_php( $code, 'universal' === $type );
			if ( $err ) {
				return array(
					'ok'      => false,
					'message' => $err,
				);
			}
		}
		$all = self::all();
		$id  = ! empty( $a['id'] ) && isset( $all[ $a['id'] ] ) ? sanitize_key( $a['id'] ) : 'sn' . substr( md5( uniqid( '', true ) ), 0, 8 );
		if ( isset( $all[ $id ] ) && class_exists( 'God_Seo_Growth_Coder_Pro' ) ) {
			God_Seo_Growth_Coder_Pro::record_revision( $all[ $id ] );
		}
		$pts = array_values( array_intersect( (array) ( isset( $a['post_types'] ) ? $a['post_types'] : array() ), God_Seo_Growth_Data::post_types() ) );
		$all[ $id ] = array(
			'id'           => $id,
			'title'        => sanitize_text_field( ! empty( $a['title'] ) ? $a['title'] : 'اسنیپت بدون عنوان' ),
			'type'         => $type,
			'location'     => $loc,
			'code'         => $code,
			'priority'     => isset( $a['priority'] ) ? (int) $a['priority'] : 10,
			'active'       => ! empty( $a['active'] ) ? 1 : 0,
			'test_mode'    => ! empty( $a['test_mode'] ) ? 1 : 0,
			'error'        => '',
			'updated'      => time(),
			'activated_at' => ! empty( $a['active'] ) ? time() : 0,
			'conditions'   => array(
				'device'         => isset( $a['device'] ) && in_array( $a['device'], array( 'all', 'mobile', 'desktop' ), true ) ? $a['device'] : 'all',
				'users'          => isset( $a['users'] ) && in_array( $a['users'], array( 'all', 'logged_in', 'logged_out' ), true ) ? $a['users'] : 'all',
				'post_types'     => $pts,
				'ids'            => array_values( array_filter( array_map( 'intval', preg_split( '/[\s,،]+/', (string) ( isset( $a['ids'] ) ? $a['ids'] : '' ) ) ) ) ),
				'paragraph_num'  => isset( $a['paragraph_num'] ) ? max( 1, (int) $a['paragraph_num'] ) : 2,
				'css_selector'   => isset( $a['css_selector'] ) ? sanitize_text_field( (string) $a['css_selector'] ) : '',
				'roles'          => isset( $a['roles'] ) ? sanitize_text_field( (string) $a['roles'] ) : '',
				'schedule_from'  => isset( $a['schedule_from'] ) ? sanitize_text_field( (string) $a['schedule_from'] ) : '',
				'schedule_until' => isset( $a['schedule_until'] ) ? sanitize_text_field( (string) $a['schedule_until'] ) : '',
				'url_pattern'    => isset( $a['url_pattern'] ) ? sanitize_text_field( (string) $a['url_pattern'] ) : '',
				'wc_min_cart'    => isset( $a['wc_min_cart'] ) ? (float) $a['wc_min_cart'] : 0,
			),
		);
		update_option( 'god_seo_snippets', $all, false );
		self::compile( $all );
		delete_transient( 'god_seo_snip_edit_' . get_current_user_id() );
		self::purge();
		if ( 'php' === $type && $all[ $id ]['active'] ) {
			delete_option( self::RECOVERY_OPTION );
			$hc = self::health_check( $id );
			if ( '' !== $hc ) {
				return array(
					'ok'      => false,
					'message' => $hc,
				);
			}
		}
		return array(
			'ok'      => true,
			'message' => 'اسنیپت ذخیره شد' . ( $all[ $id ]['active'] ? ' و فعال است.' : ' (غیرفعال).' ),
		);
	}

	/**
	 * Toggle / delete / edit.
	 *
	 * @param string $op Operation.
	 * @param string $id Snippet ID.
	 * @return array{ok:bool,message:string}
	 */
	public static function mutate( $op, $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return array(
				'ok'      => false,
				'message' => 'اسنیپت پیدا نشد.',
			);
		}
		if ( 'edit' === $op ) {
			set_transient( 'god_seo_snip_edit_' . get_current_user_id(), $id, HOUR_IN_SECONDS );
			return array(
				'ok'      => true,
				'message' => 'اسنیپت در فرم ویرایش بارگذاری شد.',
			);
		}
		$can = self::can_save( $all[ $id ]['type'] );
		if ( true !== $can ) {
			return array(
				'ok'      => false,
				'message' => $can,
			);
		}
		if ( 'delete' === $op ) {
			unset( $all[ $id ] );
			$msg = 'اسنیپت حذف شد.';
		} else {
			$all[ $id ]['active'] = empty( $all[ $id ]['active'] ) ? 1 : 0;
			$all[ $id ]['error']  = '';
			$all[ $id ]['activated_at'] = $all[ $id ]['active'] ? time() : 0;
			$msg                  = $all[ $id ]['active'] ? 'اسنیپت فعال شد.' : 'اسنیپت غیرفعال شد.';
		}
		update_option( 'god_seo_snippets', $all, false );
		self::compile( $all );
		self::purge();
		if ( 'delete' !== $op && ! empty( $all[ $id ]['active'] ) && 'php' === $all[ $id ]['type'] ) {
			delete_option( self::RECOVERY_OPTION );
			$hc = self::health_check( $id );
			if ( '' !== $hc ) {
				return array(
					'ok'      => false,
					'message' => $hc,
				);
			}
		}
		return array(
			'ok'      => true,
			'message' => $msg,
		);
	}

	/**
	 * Purge caches after changes.
	 */
	private static function purge() {
		if ( god_seo()->modules->get_module( 'wp-rocket' ) ) {
			god_seo()->modules->get_module( 'wp-rocket' )->purge_all_cache();
		}
		God_Seo_Growth_Data::flush_cache();
	}

	/**
	 * Curated SEO / speed / security / WooCommerce library.
	 *
	 * @return array
	 */
	public static function library() {
		return array(
			'disable_xmlrpc'    => array(
				'title'    => 'غیرفعال‌سازی کامل XML-RPC (امنیت و کاهش بار)',
				'type'     => 'php',
				'location' => 'php_everywhere',
				'code'     => "add_filter( 'xmlrpc_enabled', '__return_false' );\nadd_filter( 'wp_headers', function ( \$h ) { unset( \$h['X-Pingback'] ); return \$h; } );",
			),
			'wc_filter_noindex' => array(
				'title'    => 'noindex برای URLهای فیلتر و مرتب‌سازی ووکامرس',
				'type'     => 'php',
				'location' => 'php_frontend',
				'code'     => "add_action( 'wp_head', function () {\n\tforeach ( array_keys( \$_GET ) as \$k ) {\n\t\tif ( preg_match( '/^(orderby|filter_|min_price|max_price|rating_filter|query_type_|add-to-cart)/', \$k ) ) {\n\t\t\techo '<meta name=\"robots\" content=\"noindex, follow\" />' . \"\\n\";\n\t\t\treturn;\n\t\t}\n\t}\n}, 0 );",
			),
			'attachment_redir'  => array(
				'title'    => 'ریدایرکت ۳۰۱ صفحات پیوست به نوشته والد',
				'type'     => 'php',
				'location' => 'php_frontend',
				'code'     => "add_action( 'template_redirect', function () {\n\tif ( is_attachment() ) {\n\t\t\$parent = wp_get_post_parent_id( get_queried_object_id() );\n\t\twp_safe_redirect( \$parent ? get_permalink( \$parent ) : home_url( '/' ), 301 );\n\t\texit;\n\t}\n}, 1 );",
			),
			'no_self_pingback'  => array(
				'title'    => 'جلوگیری از پینگ‌بک داخلی (Self Pingbacks)',
				'type'     => 'php',
				'location' => 'php_everywhere',
				'code'     => "add_action( 'pre_ping', function ( &\$links ) {\n\t\$home = home_url();\n\tforeach ( \$links as \$i => \$link ) {\n\t\tif ( 0 === strpos( \$link, \$home ) ) {\n\t\t\tunset( \$links[ \$i ] );\n\t\t}\n\t}\n} );",
			),
			'limit_revisions'   => array(
				'title'    => 'محدود کردن رونوشت‌ها به ۵ (سبک ماندن دیتابیس)',
				'type'     => 'php',
				'location' => 'php_everywhere',
				'code'     => "add_filter( 'wp_revisions_to_keep', function () { return 5; } );",
			),
			'jquery_migrate'    => array(
				'title'    => 'حذف jQuery Migrate در سایت (سرعت)',
				'type'     => 'php',
				'location' => 'php_everywhere',
				'code'     => "add_action( 'wp_default_scripts', function ( \$scripts ) {\n\tif ( ! is_admin() && isset( \$scripts->registered['jquery'] ) ) {\n\t\t\$scripts->registered['jquery']->deps = array_diff( \$scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );\n\t}\n} );",
			),
			'security_headers'  => array(
				'title'    => "هدرهای امنیتی پایه (اعتماد / \u{2066}E-E-A-T\u{2069})",
				'type'     => 'php',
				'location' => 'php_frontend',
				'code'     => "add_action( 'send_headers', function () {\n\theader( 'X-Content-Type-Options: nosniff' );\n\theader( 'Referrer-Policy: strict-origin-when-cross-origin' );\n\theader( 'X-Frame-Options: SAMEORIGIN' );\n} );",
			),
			'heartbeat_front'   => array(
				'title'    => 'غیرفعال‌سازی Heartbeat در سایت برای مهمانان',
				'type'     => 'php',
				'location' => 'php_frontend',
				'code'     => "add_action( 'wp_enqueue_scripts', function () {\n\tif ( ! is_user_logged_in() ) {\n\t\twp_deregister_script( 'heartbeat' );\n\t}\n}, 1 );",
			),
			'preload_lcp'       => array(
				'title'    => 'Preload تصویر بنر اصلی (LCP) — آدرس را جایگزین کنید',
				'type'     => 'html',
				'location' => 'head',
				'code'     => '<link rel="preload" as="image" href="' . esc_url( home_url( '/wp-content/uploads/hero-banner.webp' ) ) . '" fetchpriority="high" />',
			),
			'gtm_head'          => array(
				'title'    => 'Google Tag Manager — سربرگ (GTM-XXXX را جایگزین کنید)',
				'type'     => 'html',
				'location' => 'head',
				'code'     => "<!-- Google Tag Manager -->\n<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','GTM-XXXX');</script>",
			),
			'clarity'           => array(
				'title'    => 'Microsoft Clarity (نقشه حرارتی برای تحلیل UX) — شناسه را جایگزین کنید',
				'type'     => 'js',
				'location' => 'footer',
				'code'     => "(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src=\"https://www.clarity.ms/tag/\"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window, document, \"clarity\", \"script\", \"CLARITY_ID\");",
			),
			'cv_footer'         => array(
				'title'    => 'content-visibility برای فوتر و بخش‌های پایینی (رندر سریع‌تر)',
				'type'     => 'css',
				'location' => 'head',
				'code'     => "footer, .site-footer, .related.products, .upsells.products {\n\tcontent-visibility: auto;\n\tcontain-intrinsic-size: auto 600px;\n}",
			),
			'comment_reply'     => array(
				'title'    => 'بارگذاری comment-reply فقط وقتی دیدگاه باز است',
				'type'     => 'php',
				'location' => 'php_frontend',
				'code'     => "add_action( 'wp_enqueue_scripts', function () {\n\tif ( ! is_singular() || ! comments_open() || ! get_option( 'thread_comments' ) ) {\n\t\twp_dequeue_script( 'comment-reply' );\n\t}\n}, 100 );",
			),
		);
	}

	/**
	 * Import a library snippet (inactive by default).
	 *
	 * @param string $key Library key.
	 * @return array{ok:bool,message:string}
	 */
	public static function import_library( $key ) {
		$lib = self::library();
		if ( ! isset( $lib[ $key ] ) ) {
			return array(
				'ok'      => false,
				'message' => 'مورد کتابخانه پیدا نشد.',
			);
		}
		$item           = $lib[ $key ];
		$item['active'] = 0;
		$res            = self::save( $item );
		if ( $res['ok'] ) {
			$res['message'] = 'به اسنیپت‌های شما اضافه شد (غیرفعال). کد را بررسی و سپس فعال کنید.';
		}
		return $res;
	}

	/**
	 * Snippets report.
	 *
	 * @return array
	 */
	public static function report() {
		$r    = new God_Seo_Growth_Report( 'GOD Coder — مدیریت قطعه کدها', "افزودن کد PHP، JS، CSS و HTML بدون ویرایش \u{2066}functions.php\u{2069}؛ با شرط نمایش، اولویت، کتابخانه آماده سئو/سرعت و غیرفعال‌سازی خودکار در صورت خطا." );
		$all  = self::all();
		$locs = self::locations();
		$rows = array();
		foreach ( $all as $id => $sn ) {
			$status = ! empty( $sn['error'] )
				? God_Seo_Growth_Report::badge( 'غیرفعال به‌دلیل خطا: ' . $sn['error'], 'bad' )
				: ( $sn['active']
					? God_Seo_Growth_Report::badge( 'فعال', 'good' )
					: ( ! empty( $sn['test_mode'] ) ? God_Seo_Growth_Report::badge( 'حالت تست مدیر (Test Mode)', 'warn' ) : God_Seo_Growth_Report::badge( 'غیرفعال', 'neutral' ) ) );
			$rows[] = array(
				'title'    => $sn['title'],
				'type'     => strtoupper( $sn['type'] ),
				'location' => isset( $locs[ $sn['location'] ] ) ? $locs[ $sn['location'] ] : $sn['location'],
				'status'   => $status,
				'code'     => 'shortcode' === $sn['location'] ? '[god_coder id="' . $id . '"]' : '—',
				'_args'    => array( 'id' => $id ),
			);
		}
		$r->kpi( 'اسنیپت‌ها', count( $all ) );
		$r->kpi( 'فعال', count( array_filter( $all, function ( $s ) {
			return ! empty( $s['active'] );
		} ) ), 'good' );
		$r->kpi( 'خطادار', count( array_filter( $all, function ( $s ) {
			return ! empty( $s['error'] );
		} ) ), 'bad' );
		$r->kpi( 'اجرای PHP', self::php_allowed() ? 'مجاز' : 'غیرفعال (DISALLOW_FILE_EDIT)', self::php_allowed() ? 'good' : 'warn' );

		$r->table(
			'اسنیپت‌های من',
			array(
				'title'    => 'عنوان',
				'type'     => 'نوع',
				'location' => 'محل اجرا',
				'status'   => 'وضعیت',
				'code'     => 'شورت‌کد',
			),
			$rows,
			'هنوز اسنیپتی ندارید؛ از کتابخانه یا فرم زیر اضافه کنید.',
			'',
			array(
				array(
					'label'  => 'فعال/غیرفعال',
					'action' => 'snippet_toggle',
				),
				array(
					'label'  => 'ویرایش',
					'action' => 'snippet_edit',
				),
				array(
					'label'   => 'حذف',
					'action'  => 'snippet_delete',
					'confirm' => 'این اسنیپت حذف شود؟',
				),
			)
		);

		$edit_id = get_transient( 'god_seo_snip_edit_' . get_current_user_id() );
		$e       = ( $edit_id && isset( $all[ $edit_id ] ) ) ? $all[ $edit_id ] : array();
		$cond    = isset( $e['conditions'] ) ? $e['conditions'] : array();
		$types   = array();
		foreach ( God_Seo_Growth_Data::post_types() as $pt ) {
			$obj          = get_post_type_object( $pt );
			$types[ $pt ] = $obj ? $obj->labels->singular_name : $pt;
		}
		$r->form(
			$e ? 'ویرایش اسنیپت: ' . $e['title'] : 'افزودن اسنیپت جدید',
			'snippet_save',
			array(
				array(
					'name'  => 'id',
					'type'  => 'hidden',
					'value' => $e ? $e['id'] : '',
				),
				array(
					'name'  => 'title',
					'label' => 'عنوان',
					'type'  => 'text',
					'value' => $e ? $e['title'] : '',
				),
				array(
					'name'    => 'type',
					'label'   => 'نوع کد',
					'type'    => 'select',
					'value'   => $e ? $e['type'] : 'html',
					'options' => array(
						'html'      => 'HTML',
						'js'        => 'JavaScript',
						'css'       => 'CSS',
						'php'       => 'PHP',
						'universal' => 'Universal (ترکیبی HTML + PHP)',
						'text'      => 'متن و شورت‌کد (Text)',
					),
				),
				array(
					'name'    => 'location',
					'label'   => 'محل اجرا',
					'type'    => 'select',
					'value'   => $e ? $e['location'] : 'footer',
					'options' => $locs,
				),
				array(
					'name'  => 'code',
					'label' => 'کد',
					'type'  => 'code',
					'value' => $e ? $e['code'] : '',
				),
				array(
					'name'    => 'device',
					'label'   => 'دستگاه',
					'type'    => 'select',
					'value'   => isset( $cond['device'] ) ? $cond['device'] : 'all',
					'options' => array(
						'all'     => 'همه',
						'mobile'  => 'فقط موبایل',
						'desktop' => 'فقط دسکتاپ',
					),
				),
				array(
					'name'    => 'users',
					'label'   => 'کاربران',
					'type'    => 'select',
					'value'   => isset( $cond['users'] ) ? $cond['users'] : 'all',
					'options' => array(
						'all'        => 'همه',
						'logged_out' => 'فقط مهمان',
						'logged_in'  => 'فقط واردشده',
					),
				),
				array(
					'name'    => 'post_types',
					'label'   => 'فقط در این انواع محتوا (خالی = همه صفحات)',
					'type'    => 'checkboxes',
					'value'   => isset( $cond['post_types'] ) ? $cond['post_types'] : array(),
					'options' => $types,
				),
				array(
					'name'  => 'ids',
					'label' => 'فقط این شناسه‌ها (اختیاری)',
					'type'  => 'text',
					'value' => isset( $cond['ids'] ) ? implode( ',', $cond['ids'] ) : '',
				),
				array(
					'name'  => 'paragraph_num',
					'label' => 'شماره پاراگراف (فقط برای محل «قبل/بعد از پاراگراف N»)',
					'type'  => 'number',
					'value' => isset( $cond['paragraph_num'] ) ? (int) $cond['paragraph_num'] : 2,
				),
				array(
					'name'  => 'css_selector',
					'label' => 'سلکتور CSS هدف (فقط برای «قبل/بعد از سلکتور CSS»، مثلاً .entry-header)',
					'type'  => 'text',
					'dir'   => 'ltr',
					'value' => isset( $cond['css_selector'] ) ? $cond['css_selector'] : '',
				),
				array(
					'name'  => 'roles',
					'label' => 'محدودیت نقش کاربری (مثلاً administrator,shop_manager — خالی = همه)',
					'type'  => 'text',
					'dir'   => 'ltr',
					'value' => isset( $cond['roles'] ) ? $cond['roles'] : '',
				),
				array(
					'name'  => 'url_pattern',
					'label' => 'فقط اگر آدرس URL شامل این عبارت باشد (اختیاری)',
					'type'  => 'text',
					'dir'   => 'ltr',
					'value' => isset( $cond['url_pattern'] ) ? $cond['url_pattern'] : '',
				),
				array(
					'name'  => 'schedule_from',
					'label' => 'تاریخ شروع زمان‌بندی (YYYY-MM-DD، اختیاری)',
					'type'  => 'text',
					'dir'   => 'ltr',
					'value' => isset( $cond['schedule_from'] ) ? $cond['schedule_from'] : '',
				),
				array(
					'name'  => 'schedule_until',
					'label' => 'تاریخ پایان زمان‌بندی (YYYY-MM-DD، اختیاری)',
					'type'  => 'text',
					'dir'   => 'ltr',
					'value' => isset( $cond['schedule_until'] ) ? $cond['schedule_until'] : '',
				),
				array(
					'name'  => 'wc_min_cart',
					'label' => 'حداقل مبلغ سبد خرید ووکامرس برای نمایش (۰ = غیرفعال)',
					'type'  => 'number',
					'value' => isset( $cond['wc_min_cart'] ) ? (float) $cond['wc_min_cart'] : 0,
				),
				array(
					'name'  => 'priority',
					'label' => 'اولویت (عدد کمتر = زودتر)',
					'type'  => 'number',
					'value' => $e ? $e['priority'] : 10,
				),
				array(
					'name'  => 'test_mode',
					'label' => 'حالت تست (Test Mode — در صورت غیرفعال‌بودن، فقط برای مدیران سایت اجرا شود)',
					'type'  => 'checkbox',
					'value' => $e && ! empty( $e['test_mode'] ) ? 1 : 0,
				),
				array(
					'name'  => 'active',
					'label' => 'فعال باشد',
					'type'  => 'checkbox',
					'value' => $e ? (int) $e['active'] : 0,
				),
			),
			'ذخیره اسنیپت',
			'کد PHP و Universal قبل از ذخیره از نظر نحوی بررسی می‌شود. در صورت خطای مرگبار، اسنیپت خودکار غیرفعال و ایمیل هشدار ارسال می‌شود. حالت امن: ' . self::safe_mode_url()
		);

		if ( class_exists( 'God_Seo_Growth_Coder_Pro' ) ) {
			$revs_all = get_option( God_Seo_Growth_Coder_Pro::REVISIONS_OPT, array() );
			$rev_rows = array();
			if ( is_array( $revs_all ) ) {
				foreach ( $revs_all as $sid => $rlist ) {
					if ( ! is_array( $rlist ) ) {
						continue;
					}
					foreach ( array_slice( $rlist, 0, 3 ) as $ridx => $rv ) {
						$rev_rows[] = array(
							'title'   => $rv['title'],
							'type'    => strtoupper( $rv['type'] ),
							'saved'   => $rv['saved_at'],
							'author'  => $rv['author'],
							'_args'   => array( 'id' => $sid, 'rev_index' => $ridx ),
						);
					}
				}
			}
			$r->table(
				'تاریخچه نسخه‌های قبلی اسنیپت‌ها (Revisions — بازگردانی یک‌کلیکی)',
				array( 'title' => 'عنوان', 'type' => 'نوع', 'saved' => 'زمان ذخیره (UTC)', 'author' => 'ویرایشگر' ),
				$rev_rows,
				'پس از ویرایش اسنیپت‌ها، ۱۰ نسخه قبلی هر اسنیپت به‌صورت خودکار اینجا نگهداری می‌شود.',
				'',
				array( array( 'label' => 'بازگردانی این نسخه', 'action' => 'snippet_restore_rev', 'confirm' => 'نسخه فعلی اسنیپت با این نسخه آرشیو جایگزین شود؟' ) )
			);

			$vf = God_Seo_Growth_Coder_Pro::get_virtual_files();
			$r->form(
				'مدیریت فایل‌های مجازی سایت (ads.txt / app-ads.txt / service-worker.js)',
				'snippet_save_virtual',
				array(
					array( 'name' => 'ads_txt', 'label' => 'محتوای /ads.txt', 'type' => 'code', 'value' => $vf['ads_txt'] ),
					array( 'name' => 'app_ads_txt', 'label' => 'محتوای /app-ads.txt', 'type' => 'code', 'value' => $vf['app_ads_txt'] ),
					array( 'name' => 'service_worker_js', 'label' => 'محتوای /service-worker.js', 'type' => 'code', 'value' => $vf['service_worker_js'] ),
				),
				'ذخیره فایل‌های مجازی'
			);

			$px = God_Seo_Growth_Coder_Pro::get_pixels();
			$r->form(
				'پیکسل‌های تبدیل و ردیابی پیشرفته (Meta Pixel + Conversions API، GA4 و TikTok)',
				'snippet_save_pixels',
				array(
					array( 'name' => 'meta_pixel_id', 'label' => 'Meta (Facebook) Pixel ID', 'type' => 'text', 'dir' => 'ltr', 'value' => $px['meta_pixel_id'] ),
					array( 'name' => 'meta_capi_token', 'label' => 'Meta Conversions API (CAPI) Access Token (ارسال سمت سرور خرید)', 'type' => 'text', 'dir' => 'ltr', 'value' => '' ),
					array( 'name' => 'ga4_pixel_id', 'label' => 'Google Analytics 4 Measurement ID (G-XXXXXXXXXX)', 'type' => 'text', 'dir' => 'ltr', 'value' => $px['ga4_pixel_id'] ),
					array( 'name' => 'tiktok_pixel_id', 'label' => 'TikTok Pixel ID', 'type' => 'text', 'dir' => 'ltr', 'value' => $px['tiktok_pixel_id'] ),
					array( 'name' => 'track_wc_events', 'label' => 'ارسال خودکار رویدادهای خرید ووکامرس (Purchase) به پیکسل‌ها و CAPI', 'type' => 'checkbox', 'value' => $px['track_wc_events'] ),
				),
				'ذخیره پیکسل‌های تبدیل'
			);

			$r->actions(
				array(
					array( 'label' => 'انتقال خودکار اسنیپت‌ها از WPCode و Code Snippets', 'action' => 'snippet_import_third_party' ),
				)
			);
		}

		$lib_rows = array();
		foreach ( self::library() as $key => $item ) {
			$lib_rows[] = array(
				'title' => $item['title'],
				'type'  => strtoupper( $item['type'] ),
				'where' => isset( $locs[ $item['location'] ] ) ? $locs[ $item['location'] ] : $item['location'],
				'_args' => array( 'key' => $key ),
			);
		}
		$r->table(
			'کتابخانه اسنیپت‌های آماده (سئو، سرعت، امنیت، ووکامرس)',
			array(
				'title' => 'اسنیپت',
				'type'  => 'نوع',
				'where' => 'محل',
			),
			$lib_rows,
			'',
			'پس از افزودن، اسنیپت غیرفعال است تا مقادیر نمونه (شناسه‌ها/آدرس‌ها) را ویرایش کنید.',
			array(
				array(
					'label'  => 'افزودن به اسنیپت‌های من',
					'action' => 'snippet_library',
				),
			)
		);
		return $r->to_array();
	}
}
