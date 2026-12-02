<?php
/**
 * Growth Hub REST API.
 *
 * GET  /god-seo/v1/growth/report/{id}?refresh=1
 * POST /god-seo/v1/growth/action   { action, args }
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Rest {

	/**
	 * Report registry: id => [callable, cache ttl seconds (0 = never cache)].
	 *
	 * @return array
	 */
	public static function reports() {
		$list = array(
			'strategy'       => array( array( 'God_Seo_Growth_Strategy', 'report' ), 900 ),
			'statistics'     => array( array( 'God_Seo_Growth_Statistics', 'report' ), 300 ),
			'taxonomy'       => array( array( 'God_Seo_Growth_Taxonomy', 'report' ), HOUR_IN_SECONDS ),
			'ai-usage'       => array( array( 'God_Seo_Growth_Ai', 'report' ), 0 ),
			'performance'    => array( array( 'God_Seo_Growth_Search', 'report_performance' ), 900 ),
			'ctr'            => array( array( 'God_Seo_Growth_Search', 'report_ctr' ), 6 * HOUR_IN_SECONDS ),
			'mapping'        => array( array( 'God_Seo_Growth_Search', 'report_mapping' ), 6 * HOUR_IN_SECONDS ),
			'cannibal'       => array( array( 'God_Seo_Growth_Search', 'report_cannibalization' ), 6 * HOUR_IN_SECONDS ),
			'keywords'       => array( array( 'God_Seo_Growth_Search', 'report_keywords' ), 0 ),
			'index'          => array( array( 'God_Seo_Growth_Audits', 'report_index_coverage' ), 6 * HOUR_IN_SECONDS ),
			'crawl'          => array( array( 'God_Seo_Growth_Audits', 'report_crawl_errors' ), 0 ),
			'architecture'   => array( array( 'God_Seo_Growth_Audits', 'report_architecture' ), 6 * HOUR_IN_SECONDS ),
			'page-audit'     => array( array( 'God_Seo_Growth_Page_Audit', 'report' ), 0 ),
			'content'        => array( array( 'God_Seo_Growth_Content', 'report_content' ), 3 * HOUR_IN_SECONDS ),
			'ai-strategy'    => array( array( 'God_Seo_Growth_Content', 'report_ai_strategy' ), 0 ),
			'eeat'           => array( array( 'God_Seo_Growth_Content', 'report_eeat' ), 12 * HOUR_IN_SECONDS ),
			'images'         => array( array( 'God_Seo_Growth_Content', 'report_images' ), 6 * HOUR_IN_SECONDS ),
			'schema'         => array( array( 'God_Seo_Growth_Content', 'report_schema' ), 6 * HOUR_IN_SECONDS ),
			'geo'            => array( array( 'God_Seo_Growth_Content', 'report_geo' ), HOUR_IN_SECONDS ),
			'ecommerce'      => array( array( 'God_Seo_Growth_Commerce', 'report_ecommerce' ), 6 * HOUR_IN_SECONDS ),
			'revenue'        => array( array( 'God_Seo_Growth_Commerce', 'report_revenue' ), HOUR_IN_SECONDS ),
			'links'          => array( array( 'God_Seo_Growth_Offpage', 'report_links' ), 0 ),
			'local'          => array( array( 'God_Seo_Growth_Offpage', 'report_local' ), 0 ),
			'speed'          => array( array( 'God_Seo_Growth_Speed_Doctor', 'report' ), 6 * HOUR_IN_SECONDS ),
			'assets'         => array( array( 'God_Seo_Growth_Assets', 'report' ), 0 ),
			'snippets'         => array( array( 'God_Seo_Growth_Snippets', 'report' ), 0 ),
			'settings'         => array( array( 'God_Seo_Growth_Strategy', 'report_settings' ), 0 ),
			'updates'          => array( array( 'God_Seo_Github_Updater', 'report' ), 0 ),
			'security'         => array( array( 'God_Seo_Security_Reports', 'report_overview' ), 0 ),
			'security-login'   => array( array( 'God_Seo_Security_Reports', 'report_login' ), 0 ),
			'security-staff'   => array( array( 'God_Seo_Security_Reports', 'report_staff' ), 0 ),
			'security-ips'     => array( array( 'God_Seo_Security_Reports', 'report_ips' ), 0 ),
			'security-headers' => array( array( 'God_Seo_Security_Reports', 'report_headers' ), 0 ),
			'security-seo'     => array( array( 'God_Seo_Security_Reports', 'report_seo' ), 0 ),
			'security-audit'   => array( array( 'God_Seo_Security_Reports', 'report_audit' ), 0 ),
		);
		if ( defined( 'GOD_SEO_WPORG_BUILD' ) && GOD_SEO_WPORG_BUILD ) {
			unset( $list['updates'] );
		}
		return $list;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'wp_ajax_god_seo_growth_action', array( $this, 'ajax_action' ) );
		add_action( 'wp_ajax_god_seo_growth_report', array( $this, 'ajax_report' ) );
	}

	/**
	 * Fallback admin-ajax handler when host WAF/ModSecurity blocks REST POST /growth/action.
	 */
	public function ajax_action() {
		check_ajax_referer( 'wp_rest', 'nonce' );
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ), 403 );
		}
		$raw  = isset( $_POST['payload'] ) ? (string) wp_unslash( $_POST['payload'] ) : ''; // phpcs:ignore
		$body = json_decode( $raw, true );
		if ( ! is_array( $body ) ) {
			$body = array(
				'action' => isset( $_POST['action_key'] ) ? sanitize_key( wp_unslash( $_POST['action_key'] ) ) : '', // phpcs:ignore
				'args'   => array(),
			);
		}
		$action = sanitize_key( (string) ( $body['action'] ?? '' ) );
		$args   = isset( $body['args'] ) && is_array( $body['args'] ) ? $body['args'] : array();
		God_Seo_Growth_Loader::maybe_upgrade();
		try {
			$res = $this->dispatch( $action, $args );
		} catch ( Throwable $e ) {
			$res = array( 'ok' => false, 'message' => 'خطا: ' . $e->getMessage() );
		}
		wp_send_json( $res );
	}

	/**
	 * Fallback admin-ajax handler when host WAF/cache blocks REST GET /growth/report/*.
	 */
	public function ajax_report() {
		check_ajax_referer( 'wp_rest', 'nonce' );
		if ( ! $this->can() ) {
			wp_send_json_error( array( 'message' => 'دسترسی کافی ندارید.' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$id      = isset( $_GET['report_id'] ) ? sanitize_key( wp_unslash( $_GET['report_id'] ) ) : '';
		$reports = self::reports();
		if ( ! isset( $reports[ $id ] ) ) {
			wp_send_json_error( array( 'message' => 'گزارش ناشناخته' ), 404 );
		}
		God_Seo_Growth_Loader::maybe_upgrade();
		list( $cb, $ttl ) = $reports[ $id ];
		// phpcs:ignore WordPress.Security.NonceVerification
		$refresh = ! empty( $_GET['refresh'] );
		// phpcs:ignore WordPress.Security.NonceVerification
		$range = isset( $_GET['range'] ) ? (int) $_GET['range'] : 30;
		if ( in_array( $range, array( 1, 7, 30, 90 ), true ) ) {
			God_Seo_Growth_Data::$range = $range;
		}
		try {
			$data = $ttl > 0 ? God_Seo_Growth_Data::cached( 'report_' . $id . '_' . God_Seo_Growth_Data::$range, $cb, $refresh, $ttl ) : call_user_func( $cb );
			$data['cached_ttl'] = $ttl;
			wp_send_json( $data );
		} catch ( Throwable $e ) {
			wp_send_json_error( array( 'message' => 'خطا در ساخت گزارش: ' . $e->getMessage() ), 500 );
		}
	}

	/**
	 * Register routes.
	 */
	public function routes() {
		register_rest_route(
			'god-seo/v1',
			'/growth/report/(?P<id>[a-z0-9\-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_report' ),
				'permission_callback' => array( $this, 'can' ),
			)
		);
		register_rest_route(
			'god-seo/v1',
			'/growth/action',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'post_action' ),
				'permission_callback' => array( $this, 'can' ),
			)
		);
	}

	/**
	 * Admins only (Growth Hub reads site-wide data and changes settings).
	 *
	 * @return bool
	 */
	public function can() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Return a report.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_report( $req ) {
		$id      = sanitize_key( $req['id'] );
		$reports = self::reports();
		if ( ! isset( $reports[ $id ] ) ) {
			return new WP_Error( 'god_seo_report', 'گزارش ناشناخته', array( 'status' => 404 ) );
		}
		God_Seo_Growth_Loader::maybe_upgrade();
		list( $cb, $ttl ) = $reports[ $id ];
		$refresh          = (bool) $req->get_param( 'refresh' );
		$range            = (int) $req->get_param( 'range' );
		if ( in_array( $range, array( 1, 7, 30, 90 ), true ) ) {
			God_Seo_Growth_Data::$range = $range;
		}
		try {
			$data = $ttl > 0 ? God_Seo_Growth_Data::cached( 'report_' . $id . '_' . God_Seo_Growth_Data::$range, $cb, $refresh, $ttl ) : call_user_func( $cb );
		} catch ( Throwable $e ) {
			return new WP_Error( 'god_seo_report_error', 'خطا در ساخت گزارش: ' . $e->getMessage(), array( 'status' => 500 ) );
		}
		$data['cached_ttl'] = $ttl;
		return rest_ensure_response( $data );
	}

	/**
	 * Dispatch an action.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public function post_action( $req ) {
		$action = sanitize_key( (string) $req->get_param( 'action' ) );
		$args   = $req->get_param( 'args' );
		$args   = is_array( $args ) ? $args : array(); // JSON bodies are not slashed; keep code snippets intact.
		God_Seo_Growth_Loader::maybe_upgrade();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore
		}
		try {
			$res = $this->dispatch( $action, $args );
		} catch ( Throwable $e ) {
			$res = array(
				'ok'      => false,
				'message' => 'خطا: ' . $e->getMessage(),
			);
		}
		return rest_ensure_response( $res );
	}

	/**
	 * Action router.
	 *
	 * @param string $action Action.
	 * @param array  $a      Args.
	 * @return array{ok:bool,message:string,output?:string,refresh?:bool}
	 */
	private function dispatch( $action, $a ) {
		$s = function ( $k, $d = '' ) use ( $a ) {
			return isset( $a[ $k ] ) ? $a[ $k ] : $d;
		};
		switch ( $action ) {
			/* Search & keywords */
			case 'gsc_import':
				return God_Seo_Growth_Search::import_csv( (string) $s( 'csv' ), ! empty( $a['replace'] ) );
			case 'gsc_api_save':
				God_Seo_Growth_Data::save_settings(
					array(
						'gsc_property'     => $s( 'gsc_property' ),
						'gsc_service_json' => $s( 'gsc_service_json' ),
					)
				);
				delete_transient( 'god_seo_gsc_token' );
				return God_Seo_Growth_Search::sync_api();
			case 'gsc_inspect':
				return God_Seo_Growth_Search::inspect_urls( 15 );
			case 'gsc_clear':
				global $wpdb;
				$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_gsc" ); // phpcs:ignore
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => 'داده سرچ کنسول حذف شد.',
				);
			case 'keyword_brainstorm':
				return God_Seo_Growth_Search::brainstorm( $s( 'seed' ), $s( 'mode', 'local' ) );
			case 'ctr_titles':
				return God_Seo_Growth_Search::rule_ctr_titles( $a );
			case 'ai_ctr_titles':
				return God_Seo_Growth_Search::ai_ctr_titles( $a );

			/* Technical */
			case 'indexnow_risky':
				return $this->indexnow_risky();
			case 'crawl_batch':
				return God_Seo_Growth_Audits::crawl_batch( false );
			case 'crawl_restart':
				return God_Seo_Growth_Audits::crawl_batch( true );
			case 'create_redirect':
				$target = esc_url_raw( $s( 'target' ) );
				if ( ! $target || ! class_exists( 'God_Seo_Redirections' ) ) {
					return array(
						'ok'      => false,
						'message' => 'مقصد پیشنهادی وجود ندارد؛ از بخش تغییر مسیرها دستی بسازید.',
					);
				}
				God_Seo_Redirections::create_redirect( (string) $s( 'source' ), $target, 301 );
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => 'ریدایرکت ۳۰۱ ساخته شد.',
				);
			case 'page_audit':
				return God_Seo_Growth_Page_Audit::run( $s( 'url' ), $s( 'keyword' ) );
			case 'page_audit_ai':
				return God_Seo_Growth_Page_Audit::ai_plan();

			/* Content */
			case 'content_brief':
				return God_Seo_Growth_Content::rule_brief( $a );
			case 'ai_content_brief':
				return God_Seo_Growth_Content::ai_brief( $a );
			case 'ai_strategy':
				return God_Seo_Growth_Content::ai_strategy( $a );
			case 'fill_alt':
				return God_Seo_Growth_Content::fill_alt( 100 );
			case 'ai_alt_batch':
				if ( ! class_exists( 'God_Seo_Pro_Extensions' ) ) {
					return array(
						'ok'      => false,
						'message' => 'ماژول عملیات دسته‌ای در دسترس نیست.',
					);
				}
				$res = God_Seo_Pro_Extensions::bulk_generate_missing_alt( 20 );
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => is_array( $res ) && isset( $res['message'] ) ? $res['message'] : 'تولید Alt هوشمند انجام شد.',
				);
			case 'geo_scan':
				return $this->geo_scan( (string) $s( 'prompt' ) );

			/* Off-page & local */
			case 'backlink_add':
				return God_Seo_Growth_Offpage::add_backlink( $a );
			case 'backlinks_import':
				return God_Seo_Growth_Offpage::import_backlinks( (string) $s( 'csv' ) );
			case 'backlinks_verify':
				return God_Seo_Growth_Offpage::verify_batch();
			case 'backlink_verify_one':
				$st = God_Seo_Growth_Offpage::verify( (int) $s( 'id' ) );
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => 'وضعیت لینک: ' . $st,
				);
			case 'backlink_delete':
				global $wpdb;
				$wpdb->delete( $wpdb->prefix . 'god_seo_backlinks', array( 'id' => (int) $s( 'id' ) ) );
				return array(
					'ok'      => true,
					'message' => 'حذف شد.',
				);
			case 'ai_outreach':
				return God_Seo_Growth_Offpage::ai_outreach( (string) $s( 'topic' ), (string) $s( 'mode', 'rules' ) );
			case 'local_keywords':
				return God_Seo_Growth_Offpage::local_keywords( (string) $s( 'services' ), (string) $s( 'cities' ) );

			/* Speed */
			case 'speed_fix':
				return God_Seo_Growth_Speed_Doctor::apply_fix( sanitize_key( $s( 'fix' ) ) );
			case 'psi_run':
				return God_Seo_Growth_Speed_Doctor::run_psi();
			case 'asset_rule_save':
				return God_Seo_Growth_Assets::save_rule( $a );
			case 'asset_rule_quick':
				return God_Seo_Growth_Assets::save_rule(
					array(
						'handle'   => $s( 'handle' ),
						'kind'     => $s( 'kind' ),
						'scope'    => 'only',
						'contexts' => $this->suggest_contexts( (string) $s( 'handle' ) ),
					)
				);
			case 'asset_rule_delete':
				return God_Seo_Growth_Assets::delete_rule( (string) $s( 'key' ) );

			/* Snippets */
			case 'snippet_save':
				return God_Seo_Growth_Snippets::save( $a );
			case 'snippet_toggle':
				return God_Seo_Growth_Snippets::mutate( 'toggle', sanitize_key( $s( 'id' ) ) );
			case 'snippet_delete':
				return God_Seo_Growth_Snippets::mutate( 'delete', sanitize_key( $s( 'id' ) ) );
			case 'snippet_edit':
				return God_Seo_Growth_Snippets::mutate( 'edit', sanitize_key( $s( 'id' ) ) );
			case 'snippet_library':
				return God_Seo_Growth_Snippets::import_library( sanitize_key( $s( 'key' ) ) );
			case 'snippet_restore_rev':
				return God_Seo_Growth_Coder_Pro::restore_revision( sanitize_key( $s( 'id' ) ), (int) $s( 'rev_index', 0 ) );
			case 'snippet_save_virtual':
				return God_Seo_Growth_Coder_Pro::save_virtual_files( $a );
			case 'snippet_save_pixels':
				return God_Seo_Growth_Coder_Pro::save_pixels( $a );
			case 'snippet_import_third_party':
				return God_Seo_Growth_Coder_Pro::import_third_party_snippets();

			case 'primary_auto':
				return God_Seo_Growth_Taxonomy::auto_primary();

			/* GOD Statistics */
			case 'stats_goal_add':
				return God_Seo_Growth_Statistics::add_goal( $a );
			case 'stats_goal_delete':
				return God_Seo_Growth_Statistics::delete_goal( sanitize_key( $s( 'id' ) ) );
			case 'stats_export':
				$range = (int) $s( 'range', 30 );
				if ( in_array( $range, array( 1, 7, 30, 90 ), true ) ) {
					God_Seo_Growth_Data::$range = $range;
				}
				return God_Seo_Growth_Statistics::export_csv();

			/* System */
			case 'settings_save':
				God_Seo_Growth_Data::save_settings( $a );
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => 'تنظیمات ذخیره شد.',
				);
			case 'aggregate_now':
				$n = God_Seo_Growth_Tracker::aggregate_buffer();
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => $n . ' رویداد تجمیع شد.',
				);
			case 'flush_cache':
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => 'کش گزارش‌ها پاک شد.',
				);
			case 'snapshot':
				God_Seo_Growth_Strategy::take_snapshot();
				God_Seo_Growth_Data::flush_cache();
				return array(
					'ok'      => true,
					'message' => 'اسنپ‌شات سلامت ثبت شد.',
				);
		}
		if ( 0 === strpos( $action, 'sec_' ) && class_exists( 'God_Seo_Security_Reports' ) ) {
			$sec_res = God_Seo_Security_Reports::handle_action( $action, $a );
			if ( is_array( $sec_res ) ) {
				return $sec_res;
			}
		}
		if ( 0 === strpos( $action, 'updater_' ) && class_exists( 'God_Seo_Github_Updater' ) ) {
			$upd_res = God_Seo_Github_Updater::handle_action( $action, $a );
			if ( is_array( $upd_res ) ) {
				return $upd_res;
			}
		}
		return array(
			'ok'      => false,
			'message' => 'عملیات ناشناخته: ' . $action,
		);
	}

	/**
	 * Default "load only on" contexts for a known handle.
	 *
	 * @param string $handle Handle.
	 * @return array
	 */
	private function suggest_contexts( $handle ) {
		if ( 0 === strpos( $handle, 'contact-form-7' ) || 0 === strpos( $handle, 'wpcf7' ) ) {
			return array( 'page' );
		}
		if ( in_array( $handle, array( 'select2', 'selectWoo', 'selectwoo', 'wc-checkout', 'wc-address-i18n', 'wc-country-select' ), true ) ) {
			return array( 'checkout', 'account' );
		}
		if ( 0 === strpos( $handle, 'wc-' ) || 0 === strpos( $handle, 'woocommerce' ) ) {
			return array( 'product', 'shop', 'cart', 'checkout', 'account' );
		}
		if ( 0 === strpos( $handle, 'comment-reply' ) ) {
			return array( 'post' );
		}
		return array( 'front', 'page', 'post', 'product', 'shop' );
	}

	/**
	 * Submit at-risk important URLs to IndexNow.
	 *
	 * @return array
	 */
	private function indexnow_risky() {
		if ( ! class_exists( 'God_Seo_Instant_Indexing' ) ) {
			return array(
				'ok'      => false,
				'message' => 'ماژول نمایه‌سازی فوری فعال نیست.',
			);
		}
		$report = God_Seo_Growth_Data::cached( 'report_index_' . God_Seo_Growth_Data::$range, array( 'God_Seo_Growth_Audits', 'report_index_coverage' ), false, 6 * HOUR_IN_SECONDS );
		$urls   = array();
		foreach ( $report['sections'] as $sec ) {
			if ( 'table' === $sec['type'] ) {
				foreach ( $sec['rows'] as $row ) {
					if ( ! empty( $row['_args']['url'] ) && 'warn' === $row['status']['tone'] ) {
						$urls[] = $row['_args']['url'];
					}
				}
			}
		}
		if ( ! $urls ) {
			return array(
				'ok'      => true,
				'message' => 'URL در خطری برای ارسال وجود ندارد.',
			);
		}
		$batch = array_slice( $urls, 0, 100 );
		$res   = God_Seo_Instant_Indexing::submit_urls( $batch, true );
		$ok    = is_array( $res ) && ! empty( $res['success'] );
		return array(
			'ok'      => $ok,
			'message' => ( $ok ? count( $batch ) . ' URL به IndexNow ارسال شد.' : 'ارسال به IndexNow ناموفق بود.' ) . ( is_array( $res ) && isset( $res['message'] ) ? ' ' . $res['message'] : '' ),
		);
	}

	/**
	 * Run a real AI visibility scan.
	 *
	 * @param string $prompt Prompt.
	 * @return array
	 */
	private function geo_scan( $prompt ) {
		$prompt = trim( sanitize_text_field( (string) $prompt ) );
		if ( '' === $prompt ) {
			return array(
				'ok'      => false,
				'message' => 'لطفاً عبارت یا سوال جستجو را وارد کنید.',
			);
		}
		$ai = god_seo()->ai->get_settings();
		if ( ! God_Seo_Growth_Ai::enabled() ) {
			return array(
				'ok'      => false,
				'message' => 'برای اسکن واقعی کلید AvalAI لازم است (نتایج شبیه‌سازی‌شده در داشبورد GEO شمرده نمی‌شوند).',
			);
		}
		$mod = god_seo()->modules->get_module( 'ai-visibility' );
		if ( ! $mod ) {
			return array(
				'ok'      => false,
				'message' => 'ماژول دیده‌شدن در هوش مصنوعی غیرفعال است.',
			);
		}
		$rec = $mod->run_visibility_scan( $prompt, ! empty( $ai['analysis_model'] ) ? $ai['analysis_model'] : 'gpt-4o-mini', 'IR' );
		God_Seo_Growth_Data::flush_cache();
		$live_ok = ! empty( $rec['live_api'] );
		return array(
			'ok'      => $live_ok,
			'message' => $live_ok
				? ( 'امتیاز دیده‌شدن: ' . $rec['visibility_score'] . ' — ' . ( $rec['mentioned'] ? 'برند منشن شد' : 'برند منشن نشد' ) . ( $rec['competitors_found'] ? ' — رقبا: ' . $rec['competitors_found'] : '' ) )
				: 'ارتباط زنده با سرور هوش مصنوعی برقرار نشد و اسکن در داشبورد ثبت نشد.',
			'output'  => isset( $rec['response_transcript'] ) ? $rec['response_transcript'] : '',
		);
	}
}
