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
 * - ?god-seo-safe-mode=1 skips all PHP snippets for that request.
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
	 * Location labels.
	 *
	 * @return array
	 */
	public static function locations() {
		return array(
			'php_everywhere' => 'PHP — اجرا در همه جا (مثل functions.php)',
			'php_frontend'   => 'PHP — فقط سایت (با شرط‌ها)',
			'php_admin'      => 'PHP — فقط پیشخوان',
			'head'           => 'سربرگ سایت (wp_head)',
			'body_open'      => 'ابتدای body',
			'footer'         => 'فوتر سایت (wp_footer)',
			'before_content' => 'قبل از محتوای نوشته',
			'after_content'  => 'بعد از محتوای نوشته',
			'shortcode'      => 'فقط شورت‌کد [god_coder id="..."]',
		);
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
	 * @return bool
	 */
	private static function safe_mode() {
		return isset( $_GET['god-seo-safe-mode'] ) || ( defined( 'GOD_SEO_SNIPPETS_SAFE_MODE' ) && GOD_SEO_SNIPPETS_SAFE_MODE ); // phpcs:ignore WordPress.Security.NonceVerification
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
					if ( self::user_ok( $sn ) ) {
						self::run_php( $sn );
					}
					break;
				case 'php_admin':
					if ( is_admin() ) {
						add_action(
							'admin_init',
							function () use ( $sn ) {
								self::run_php( $sn );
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
	private static function conditions_ok( $sn ) {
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
	 * Render a JS/CSS/HTML snippet.
	 *
	 * @param array $sn Snippet.
	 * @return string
	 */
	private static function render( $sn ) {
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
		self::$running = $sn['id'];
		$code          = preg_replace( '/^\s*<\?php/i', '', (string) $sn['code'] );
		$code          = preg_replace( '/\?>\s*$/', '', $code );
		try {
			eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Admin-authored snippet, syntax-checked on save.
		} catch ( Throwable $e ) {
			self::deactivate( $sn['id'], $e->getMessage() . ' (خط ' . $e->getLine() . ')' );
		}
		self::$running = '';
	}

	/**
	 * Catch fatal errors from the running snippet and deactivate it.
	 */
	public static function on_shutdown() {
		if ( '' === self::$running ) {
			return;
		}
		$err = error_get_last();
		if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true ) ) {
			self::deactivate( self::$running, $err['message'] . ' (خط ' . $err['line'] . ')' );
		}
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
			$all[ $id ]['active'] = 0;
			$all[ $id ]['error']  = sanitize_text_field( mb_substr( $error, 0, 300 ) );
			update_option( 'god_seo_snippets', $all, false );
			self::compile( $all );
		}
	}

	/**
	 * Build the compact runtime option from active snippets.
	 *
	 * @param array $all Snippets.
	 */
	private static function compile( $all ) {
		$runtime = array();
		foreach ( $all as $sn ) {
			if ( ! empty( $sn['active'] ) ) {
				$runtime[] = array(
					'id'         => $sn['id'],
					'type'       => $sn['type'],
					'location'   => $sn['location'],
					'code'       => $sn['code'],
					'priority'   => (int) $sn['priority'],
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
		if ( 'php' === $type && ! self::php_allowed() ) {
			return 'کد PHP روی این سایت غیرفعال است (DISALLOW_FILE_EDIT یا GOD_SEO_DISABLE_PHP_SNIPPETS).';
		}
		return true;
	}

	/**
	 * Lint PHP code.
	 *
	 * @param string $code Code.
	 * @return string Error or ''.
	 */
	public static function lint_php( $code ) {
		$code = preg_replace( '/^\s*<\?php/i', '', (string) $code );
		try {
			token_get_all( '<?php ' . $code, TOKEN_PARSE );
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
		$type = isset( $a['type'] ) && in_array( $a['type'], array( 'php', 'js', 'css', 'html' ), true ) ? $a['type'] : 'html';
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
		if ( 'php' === $type && 0 !== strpos( $loc, 'php_' ) ) {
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
		if ( 'php' === $type ) {
			$err = self::lint_php( $code );
			if ( $err ) {
				return array(
					'ok'      => false,
					'message' => $err,
				);
			}
		}
		$all = self::all();
		$id  = ! empty( $a['id'] ) && isset( $all[ $a['id'] ] ) ? sanitize_key( $a['id'] ) : 'sn' . substr( md5( uniqid( '', true ) ), 0, 8 );
		$pts = array_values( array_intersect( (array) ( isset( $a['post_types'] ) ? $a['post_types'] : array() ), God_Seo_Growth_Data::post_types() ) );
		$all[ $id ] = array(
			'id'         => $id,
			'title'      => sanitize_text_field( ! empty( $a['title'] ) ? $a['title'] : 'اسنیپت بدون عنوان' ),
			'type'       => $type,
			'location'   => $loc,
			'code'       => $code,
			'priority'   => isset( $a['priority'] ) ? (int) $a['priority'] : 10,
			'active'     => ! empty( $a['active'] ) ? 1 : 0,
			'error'      => '',
			'updated'    => time(),
			'conditions' => array(
				'device'     => isset( $a['device'] ) && in_array( $a['device'], array( 'all', 'mobile', 'desktop' ), true ) ? $a['device'] : 'all',
				'users'      => isset( $a['users'] ) && in_array( $a['users'], array( 'all', 'logged_in', 'logged_out' ), true ) ? $a['users'] : 'all',
				'post_types' => $pts,
				'ids'        => array_values( array_filter( array_map( 'intval', preg_split( '/[\s,،]+/', (string) ( isset( $a['ids'] ) ? $a['ids'] : '' ) ) ) ) ),
			),
		);
		update_option( 'god_seo_snippets', $all, false );
		self::compile( $all );
		delete_transient( 'god_seo_snip_edit_' . get_current_user_id() );
		self::purge();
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
			$msg                  = $all[ $id ]['active'] ? 'اسنیپت فعال شد.' : 'اسنیپت غیرفعال شد.';
		}
		update_option( 'god_seo_snippets', $all, false );
		self::compile( $all );
		self::purge();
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
				'title'    => 'هدرهای امنیتی پایه (اعتماد / E-E-A-T)',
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
		$r    = new God_Seo_Growth_Report( 'GOD Coder — مدیریت قطعه کدها', 'افزودن کد PHP، JS، CSS و HTML بدون ویرایش functions.php؛ با شرط نمایش، اولویت، کتابخانه آماده سئو/سرعت و غیرفعال‌سازی خودکار در صورت خطا.' );
		$all  = self::all();
		$locs = self::locations();
		$rows = array();
		foreach ( $all as $id => $sn ) {
			$status = ! empty( $sn['error'] ) ? God_Seo_Growth_Report::badge( 'غیرفعال به‌دلیل خطا: ' . $sn['error'], 'bad' ) : ( $sn['active'] ? God_Seo_Growth_Report::badge( 'فعال', 'good' ) : God_Seo_Growth_Report::badge( 'غیرفعال', 'neutral' ) );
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
						'html' => 'HTML',
						'js'   => 'JavaScript',
						'css'  => 'CSS',
						'php'  => 'PHP',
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
					'name'  => 'priority',
					'label' => 'اولویت (عدد کمتر = زودتر)',
					'type'  => 'number',
					'value' => $e ? $e['priority'] : 10,
				),
				array(
					'name'  => 'active',
					'label' => 'فعال باشد',
					'type'  => 'checkbox',
					'value' => $e ? (int) $e['active'] : 0,
				),
			),
			'ذخیره اسنیپت',
			'کد PHP قبل از ذخیره از نظر نحوی بررسی می‌شود. در صورت خطای مرگبار، اسنیپت خودکار غیرفعال می‌شود. حالت امن: ' . home_url( '/?god-seo-safe-mode=1' ) . ' — شرط دستگاه فقط وقتی دقیق است که «کش جداگانه موبایل» فعال باشد.'
		);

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
