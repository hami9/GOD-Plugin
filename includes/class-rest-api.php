<?php
/**
 * WP REST API Controller (/wp-json/god-seo/v1/*) for GOD SEO Dashboard, AvalAI & Editor Actions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Rest_Api {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST endpoints.
	 */
	public function register_routes() {
		$ns = 'god-seo/v1';

		register_rest_route(
			$ns,
			'/toggle-module',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_toggle_module' ),
				'permission_callback' => array( $this, 'can_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/save-settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_save_settings' ),
				'permission_callback' => array( $this, 'can_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/avalai-check',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_avalai_check' ),
				'permission_callback' => array( $this, 'can_use_ai' ),
			)
		);

		register_rest_route(
			$ns,
			'/ai-visibility-scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_ai_visibility_scan' ),
				'permission_callback' => array( $this, 'can_view_ai_visibility' ),
			)
		);

		register_rest_route(
			$ns,
			'/content-ai',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_content_ai' ),
				'permission_callback' => array( $this, 'can_use_ai' ),
			)
		);

		register_rest_route(
			$ns,
			'/god-bot',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_god_bot' ),
				'permission_callback' => array( $this, 'can_use_ai' ),
			)
		);

		register_rest_route(
			$ns,
			'/redirections',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_redirections' ),
				'permission_callback' => array( $this, 'can_manage_redirections' ),
			)
		);

		register_rest_route(
			$ns,
			'/auto-links',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_auto_links' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			$ns,
			'/indexnow-submit',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_indexnow_submit' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			$ns,
			'/run-audit',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_run_audit' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			$ns,
			'/tools-action',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_tools_action' ),
				'permission_callback' => array( $this, 'can_admin' ),
			)
		);

		register_rest_route(
			$ns,
			'/rocket-cpcss',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_rocket_cpcss' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
			)
		);

		register_rest_route(
			$ns,
			'/headless',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_headless_get' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Public Headless CMS SEO head payload endpoint (`GET /god-seo/v1/headless?url=...&id=...`).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_headless_get( $request ) {
		$url = (string) $request->get_param( 'url' );
		$id  = (int) $request->get_param( 'id' );
		return rest_ensure_response( God_Seo_Parity_Pro::build_headless_payload( $url, $id ) );
	}

	/**
	 * Permission check for post-level editors (metabox CPCSS extractor).
	 *
	 * @return bool
	 */
	public function can_edit_posts() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Extract real Critical Path CSS for a post/product from the editor metabox.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_rocket_cpcss( $request ) {
		$pid = (int) $request->get_param( 'post_id' );
		if ( ! $pid || ! current_user_can( 'edit_post', $pid ) ) {
			return new WP_Error( 'god_seo_forbidden', 'دسترسی کافی برای ویرایش این نوشته ندارید.', array( 'status' => 403 ) );
		}
		$res = God_Seo_Rocket_Optimizer::extract_critical_css_for_post( $pid );
		return rest_ensure_response(
			array(
				'success' => ! empty( $res['ok'] ),
				'css'     => isset( $res['css'] ) ? $res['css'] : '',
				'message' => isset( $res['message'] ) ? $res['message'] : '',
			)
		);
	}

	/**
	 * Permission check for settings, secrets, modules, roles and import/export.
	 * Delegated plugin capabilities never reach these.
	 *
	 * @return bool
	 */
	public function can_admin() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission check for admin management endpoints.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' ) || current_user_can( 'god_seo_manage_general' );
	}

	/**
	 * Permission check for AI and editor endpoints (respects Role Manager capabilities).
	 *
	 * @return bool
	 */
	public function can_use_ai() {
		return current_user_can( 'manage_options' ) || current_user_can( 'god_seo_use_content_ai' );
	}

	/**
	 * Permission check for AI Visibility scanning endpoint.
	 *
	 * @return bool
	 */
	public function can_view_ai_visibility() {
		return current_user_can( 'manage_options' ) || current_user_can( 'god_seo_view_ai_visibility' );
	}

	/**
	 * Permission check for redirection and 404 routes.
	 *
	 * @return bool
	 */
	public function can_manage_redirections() {
		return current_user_can( 'manage_options' ) || current_user_can( 'god_seo_manage_redirections' ) || current_user_can( 'god_seo_manage_404' );
	}

	/**
	 * Toggle a module on or off.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_toggle_module( $request ) {
		$module_id = sanitize_key( (string) $request->get_param( 'module_id' ) );
		$enabled   = (bool) $request->get_param( 'enabled' );
		$states    = god_seo()->modules->set_module_state( $module_id, $enabled );

		return rest_ensure_response(
			array(
				'success' => true,
				'states'  => $states,
				'message' => $enabled ? 'ماژول با موفقیت فعال شد.' : 'ماژول غیرفعال شد.',
			)
		);
	}

	/**
	 * Save any option group from the Settings or Setup Wizard UI.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_save_settings( $request ) {
		$group  = sanitize_key( (string) $request->get_param( 'group' ) );
		$values = $request->get_param( 'values' );

		$allowed_groups = array(
			'god_seo_options',
			'god_seo_titles',
			'god_seo_sitemap',
			'god_seo_ai',
			'god_seo_local',
			'god_seo_llms',
			'god_seo_instant_indexing',
			'god_seo_speed',
			'god_seo_schema_templates',
		);

		if ( ! in_array( $group, $allowed_groups, true ) || ! is_array( $values ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'گروه تنظیمات نامعتبر است.' ) );
		}

		$current = get_option( $group, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}

		foreach ( $values as $k => $v ) {
			$clean_k = sanitize_key( $k );

			if ( ( 'god_seo_ai' === $group && 'api_key' === $clean_k ) || ( 'god_seo_speed' === $group && 'cloudflare_api_token' === $clean_k ) ) {
				// Empty submitted secret = keep the existing one (never echoed back in full).
				$v = trim( sanitize_text_field( is_array( $v ) ? '' : (string) $v ) );
				if ( '' !== $v ) {
					$current[ $clean_k ] = $v;
				}
				continue;
			}

			if ( 'god_seo_ai' === $group && 'base_url' === $clean_k ) {
				$raw_url = is_array( $v ) ? '' : trim( (string) $v );
				if ( '' === $raw_url ) {
					$current['base_url'] = '';
					continue;
				}
				$url = esc_url_raw( $raw_url );
				if ( '' === $url ) {
					continue;
				}
				$ok = God_Seo_Http_Policy::validate_ai_endpoint( $url );
				if ( is_wp_error( $ok ) ) {
					return rest_ensure_response(
						array(
							'success' => false,
							'message' => 'آدرس سرور API پذیرفته نشد: ' . $ok->get_error_message(),
						)
					);
				}
				$current['base_url'] = $url;
				continue;
			}

			if ( 'god_seo_options' === $group && 'ai_bots_policy' === $clean_k && class_exists( 'God_Seo_Ai_Visibility' ) ) {
				// Bot names are case-sensitive (GPTBot); sanitize_key() below would lowercase them.
				$current[ $clean_k ] = God_Seo_Ai_Visibility::normalize_bots_policy( $v );
				continue;
			}

			if ( is_array( $v ) ) {
				$clean_arr = array();
				foreach ( $v as $sub_k => $sub_v ) {
					$sk = is_int( $sub_k ) ? $sub_k : sanitize_key( (string) $sub_k );
					if ( is_array( $sub_v ) ) {
						$clean_arr[ $sk ] = array_map( 'sanitize_text_field', array_map( 'strval', $sub_v ) );
					} else {
						$clean_arr[ $sk ] = sanitize_text_field( (string) $sub_v );
					}
				}
				$current[ $clean_k ] = $clean_arr;
			} else {
				$current[ $clean_k ] = sanitize_textarea_field( (string) $v );
			}
		}

		// AI options hold a secret: never autoload them.
		if ( 'god_seo_ai' === $group ) {
			update_option( $group, $current, false );
		} else {
			update_option( $group, $current );
		}
		if ( in_array( $group, array( 'god_seo_options', 'god_seo_sitemap', 'god_seo_llms' ), true ) ) {
			flush_rewrite_rules();
		}

		if ( class_exists( 'God_Seo_Integrations' ) && God_Seo_Helper::get_opt( 'god_seo_options', 'wp_rocket_auto_purge', 1 ) ) {
			God_Seo_Integrations::purge_wp_rocket_cache();
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => 'تنظیمات با موفقیت ذخیره و همگام‌سازی شد.',
			)
		);
	}

	/**
	 * Test AI provider connection. Never persists anything: administrators may test
	 * submitted (unsaved) credentials, everyone else only the stored configuration.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_avalai_check( $request ) {
		$api_key  = '';
		$base_url = '';

		if ( current_user_can( 'manage_options' ) ) {
			$api_key = trim( sanitize_text_field( (string) $request->get_param( 'api_key' ) ) );
			// A submitted base URL only applies together with a submitted key, so the
			// stored key is never sent to a different destination.
			if ( '' !== $api_key ) {
				$base_url = esc_url_raw( trim( (string) $request->get_param( 'base_url' ) ) );
				if ( '' !== $base_url ) {
					$ok = God_Seo_Http_Policy::validate_ai_endpoint( $base_url );
					if ( is_wp_error( $ok ) ) {
						return rest_ensure_response(
							array(
								'connected' => false,
								'message'   => 'آدرس سرور API پذیرفته نشد: ' . $ok->get_error_message(),
								'credit'    => null,
							)
						);
					}
				}
			}
		}

		$res = god_seo()->ai->check_credit( $api_key, $base_url );
		if ( ! current_user_can( 'manage_options' ) && is_array( $res ) ) {
			$res['credit'] = null;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * Run AI Visibility brand mention & citation scan.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_ai_visibility_scan( $request ) {
		$query   = sanitize_text_field( (string) $request->get_param( 'query_prompt' ) );
		$model   = sanitize_text_field( (string) $request->get_param( 'ai_model' ) );
		$country = sanitize_text_field( (string) $request->get_param( 'country' ) );

		if ( empty( $query ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'لطفاً عبارت یا سوال مورد نظر برای تست دیده شدن برند در هوش مصنوعی را وارد کنید.' ) );
		}

		$vis    = new God_Seo_Ai_Visibility();
		$record = $vis->run_visibility_scan( $query, $model ? $model : 'gpt-4o-mini', $country ? $country : 'IR' );

		return rest_ensure_response(
			array(
				'success'   => true,
				'record'    => $record,
				'dashboard' => God_Seo_Ai_Visibility::get_dashboard_data(),
			)
		);
	}

	/**
	 * Handle Content AI actions (keyword research, meta generation, FAQ generation, 1-click SEO fix).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_content_ai( $request ) {
		$action  = sanitize_key( (string) $request->get_param( 'task' ) );
		$keyword = sanitize_text_field( (string) $request->get_param( 'keyword' ) );
		$title   = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$content = wp_kses_post( (string) $request->get_param( 'content' ) );
		$country = sanitize_text_field( (string) $request->get_param( 'country' ) );

		$cai = new God_Seo_Content_Ai();

		if ( 'research' === $action ) {
			return rest_ensure_response( $cai->research_keyword( $keyword ? $keyword : $title, $country ? $country : 'IR' ) );
		}

		return rest_ensure_response( $cai->generate_seo_content( $title, $content, $keyword, $action ? $action : 'meta' ) );
	}

	/**
	 * Handle GOD Bot (RankBot equivalent) interactive SEO & GEO assistant chat.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_god_bot( $request ) {
		$message = sanitize_textarea_field( (string) $request->get_param( 'message' ) );
		$model   = sanitize_text_field( (string) $request->get_param( 'model' ) );

		if ( empty( $message ) ) {
			return rest_ensure_response( array( 'success' => false, 'reply' => 'لطفاً سوال سئو یا درخواست تولید محتوای خود را بنویسید.' ) );
		}

		$res = god_seo()->ai->chat( $message, '', $model );
		if ( $res['success'] ) {
			return rest_ensure_response(
				array(
					'success'  => true,
					'live_api' => true,
					'reply'    => $res['content'],
					'model'    => $res['model'],
				)
			);
		}

		// Local expert fallback reply if API key is not entered yet.
		$fallback_reply = sprintf(
			"پاسخ مشاور هوشمند GOD Bot درباره «%s»:\n\n" .
			"۱. **بهینه‌سازی عنوان و متا**: کلمه کلیدی اصلی را در ابتدای عنوان سئو و در ۱۰۰ کلمه اول متن با رعایت نیم‌فاصله قرار دهید.\n" .
			"۲. **بهینه‌سازی GEO (دیده شدن در هوش مصنوعی)**: یک خلاصه ۲ جمله‌ای دقیق در بخش AI Summary متاباکس وارد کنید و اسکیمای FAQPage را برای صفحه فعال نمایید.\n" .
			"۳. **لینک‌سازی داخلی**: حداقل ۲ لینک داخلی از صفحات مرتبط به این صفحه بدهید.\n\n" .
			"*(نکته: برای دریافت پاسخ‌های زنده از مدل‌های GPT-4o، Gemini 2.5 و Claude 3.5، کلید API اول هوش مصنوعی (AvalAI) خود را در تب تنظیمات AvalAI وارد نمایید.)*",
			$message
		);

		return rest_ensure_response(
			array(
				'success'  => true,
				'live_api' => false,
				'reply'    => $fallback_reply,
				'model'    => 'local-advisor',
			)
		);
	}

	/**
	 * Create or delete Redirection rules or convert 404 log to 301 redirect.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_redirections( $request ) {
		global $wpdb;
		$sub_action = sanitize_key( (string) $request->get_param( 'sub_action' ) );
		$table      = $wpdb->prefix . 'god_seo_redirections';

		if ( 'clear_404' === $sub_action ) {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'god_seo_manage_404' ) ) {
				return new WP_Error( 'god_seo_forbidden', 'دسترسی کافی برای پاکسازی لاگ ۴۰۴ ندارید.', array( 'status' => 403 ) );
			}
			$t404 = $wpdb->prefix . 'god_seo_404_logs';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "TRUNCATE TABLE {$t404}" );
			return rest_ensure_response( array( 'success' => true, 'message' => 'تمام لاگ‌های خطای ۴۰۴ پاکسازی شد.' ) );
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'god_seo_manage_redirections' ) ) {
			return new WP_Error( 'god_seo_forbidden', 'دسترسی کافی برای مدیریت تغییر مسیرها ندارید.', array( 'status' => 403 ) );
		}

		if ( 'delete' === $sub_action ) {
			$id = (int) $request->get_param( 'id' );
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
			$schedules = get_option( 'god_seo_redirect_schedules', array() );
			if ( is_array( $schedules ) && isset( $schedules[ $id ] ) ) {
				unset( $schedules[ $id ] );
				update_option( 'god_seo_redirect_schedules', $schedules );
			}
			if ( method_exists( 'God_Seo_Redirections', 'flush_rules_cache' ) ) {
				God_Seo_Redirections::flush_rules_cache();
			} elseif ( method_exists( 'God_Seo_Redirections', 'invalidate_cache' ) ) {
				God_Seo_Redirections::invalidate_cache();
			}
			return rest_ensure_response( array( 'success' => true, 'message' => 'ریدایرکت حذف شد.' ) );
		}

		if ( 'import_csv' === $sub_action ) {
			$res = God_Seo_Redirections::import_csv( (string) $request->get_param( 'csv_text' ) );
			return rest_ensure_response(
				array(
					'success'  => ! empty( $res['ok'] ),
					'imported' => isset( $res['imported'] ) ? (int) $res['imported'] : 0,
					'message'  => isset( $res['message'] ) ? $res['message'] : '',
				)
			);
		}

		$raw_src = (string) $request->get_param( 'source_url' );
		$source  = trim( wp_strip_all_tags( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $raw_src ) ) );
		$target  = esc_url_raw( (string) $request->get_param( 'target_url' ), array( 'http', 'https' ) );
		$code   = (int) $request->get_param( 'header_code' );
		$match  = sanitize_key( (string) $request->get_param( 'match_type' ) );
		if ( ! in_array( $code, array( 301, 302, 307, 308, 410, 451 ), true ) ) {
			$code = 301;
		}
		if ( ! in_array( $match, array( 'exact', 'contains', 'starts_with', 'ends_with', 'regex' ), true ) ) {
			$match = 'exact';
		}

		if ( empty( $source ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'آدرس مبدا الزامی است.' ) );
		}

		$id         = God_Seo_Redirections::create_redirect( $source, $target, $code, $match );
		$from_date  = sanitize_text_field( (string) $request->get_param( 'active_from' ) );
		$until_date = sanitize_text_field( (string) $request->get_param( 'active_until' ) );
		if ( $id > 0 && ( '' !== $from_date || '' !== $until_date ) ) {
			$schedules = get_option( 'god_seo_redirect_schedules', array() );
			if ( ! is_array( $schedules ) ) {
				$schedules = array();
			}
			$schedules[ $id ] = array(
				'from'  => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from_date ) ? $from_date : '',
				'until' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until_date ) ? $until_date : '',
			);
			update_option( 'god_seo_redirect_schedules', $schedules );
		}
		return rest_ensure_response(
			array(
				'success' => true,
				'id'      => $id,
				'message' => 'تغییر مسیر با موفقیت ثبت و فعال شد.',
			)
		);
	}

	/**
	 * Manage Auto-Link Keyword rules & Bulk Link replacement in AI Link Genius.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_auto_links( $request ) {
		global $wpdb;
		$sub_action = sanitize_key( (string) $request->get_param( 'sub_action' ) );
		$table      = $wpdb->prefix . 'god_seo_auto_links';

		if ( 'delete' === $sub_action ) {
			$id = (int) $request->get_param( 'id' );
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
			return rest_ensure_response( array( 'success' => true, 'message' => 'قانون لینک‌سازی خودکار حذف شد.' ) );
		}

		if ( 'crawl_and_audit' === $sub_action ) {
			$res = God_Seo_Link_Genius::crawl_and_audit_all( 40, (bool) $request->get_param( 'continue' ) );
			return rest_ensure_response(
				array(
					'success'   => true,
					'data'      => $res,
					'message'   => $res['done']
						? sprintf( 'بررسی لینک‌ها کامل شد: %1$d شکسته، %2$d بدون پاسخ.', $res['dashboard']['broken'], $res['dashboard']['no_answer'] )
						: sprintf( 'بررسی ادامه دارد: %d آدرس باقی مانده است.', $res['remaining'] ),
				)
			);
		}

		// Actions that rewrite post content across the site also need permission to
		// edit other users' posts (delegated god_seo_manage_general alone is not enough).
		if ( in_array( $sub_action, array( 'delete_link', 'edit_link', 'bulk_replace' ), true ) && ! current_user_can( 'edit_others_posts' ) ) {
			return new WP_Error( 'god_seo_forbidden', 'برای ویرایش لینک‌ها در محتوای دیگران دسترسی کافی ندارید.', array( 'status' => 403 ) );
		}

		if ( in_array( $sub_action, array( 'mark_safe', 'delete_link', 'edit_link' ), true ) ) {
			$link_id = (int) $request->get_param( 'link_id' );
			$new_url = (string) $request->get_param( 'new_url' );
			return rest_ensure_response( God_Seo_Link_Genius::mutate_single_link( $sub_action, $link_id, $new_url ) );
		}

		if ( 'bulk_replace' === $sub_action ) {
			$old_url = esc_url_raw( (string) $request->get_param( 'old_url' ) );
			$new_url = esc_url_raw( (string) $request->get_param( 'new_url' ) );
			$count   = God_Seo_Link_Genius::bulk_replace_links( $old_url, $new_url );
			return rest_ensure_response(
				array(
					'success' => true,
					'count'   => $count,
					'message' => sprintf( 'آدرس لینک در %d نوشته/محصول با موفقیت جایگزین شد.', $count ),
				)
			);
		}

		$keyword    = sanitize_text_field( (string) $request->get_param( 'keyword' ) );
		$variations = sanitize_text_field( (string) $request->get_param( 'variations' ) );
		$target_url = esc_url_raw( (string) $request->get_param( 'target_url' ) );
		$max_links  = max( 1, (int) $request->get_param( 'max_links' ) );
		$new_tab    = ! empty( $request->get_param( 'new_tab' ) ) ? 1 : 0;
		$nofollow   = ! empty( $request->get_param( 'nofollow' ) ) ? 1 : 0;

		if ( empty( $keyword ) || empty( $target_url ) ) {
			return rest_ensure_response( array( 'success' => false, 'message' => 'کلمه کلیدی و آدرس مقصد الزامی هستند.' ) );
		}

		$wpdb->insert(
			$table,
			array(
				'keyword'    => $keyword,
				'variations' => $variations,
				'target_url' => $target_url,
				'max_links'  => $max_links,
				'new_tab'    => $new_tab,
				'nofollow'   => $nofollow,
				'status'     => 'active',
				'created_at' => current_time( 'mysql' ),
			)
		);

		return rest_ensure_response(
			array(
				'success' => true,
				'id'      => $wpdb->insert_id,
				'message' => 'کلمه کلیدی لینک‌سازی خودکار با موفقیت اضافه شد.',
			)
		);
	}

	/**
	 * Submit manual batch URLs to IndexNow API.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_indexnow_submit( $request ) {
		$raw_urls = (string) $request->get_param( 'urls' );
		$lines    = array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw_urls ) ) );
		return rest_ensure_response( God_Seo_Instant_Indexing::submit_urls( $lines ) );
	}

	/**
	 * Run full site SEO & GEO audit.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_run_audit() {
		return rest_ensure_response(
			array(
				'success' => true,
				'report'  => God_Seo_Analysis::run_site_audit(),
			)
		);
	}

	/**
	 * Handle WP Rocket cache purge, Rank Math / Yoast Importer, Role Manager save, and Keyword Tracker add.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle_tools_action( $request ) {
		$tool = sanitize_key( (string) $request->get_param( 'tool' ) );

		if ( 'purge_rocket' === $tool ) {
			if ( class_exists( 'God_Seo_Speed_Engine' ) ) {
				$speed = new God_Seo_Speed_Engine();
				return rest_ensure_response( $speed->purge_all_cache() );
			}
			return rest_ensure_response( God_Seo_Integrations::purge_wp_rocket_cache() );
		}

		if ( 'preload_cache' === $tool ) {
			$speed = new God_Seo_Speed_Engine();
			return rest_ensure_response( $speed->preload_sitemap_cache() );
		}

		if ( 'optimize_db' === $tool ) {
			return rest_ensure_response( God_Seo_Speed_Engine::optimize_database() );
		}

		if ( 'extract_cpcss' === $tool ) {
			$pid = (int) $request->get_param( 'post_id' );
			if ( ! current_user_can( 'edit_post', $pid ) && ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'god_seo_forbidden', 'دسترسی کافی نیست.', array( 'status' => 403 ) );
			}
			$res = God_Seo_Rocket_Optimizer::extract_critical_css_for_post( $pid );
			return rest_ensure_response(
				array(
					'success' => ! empty( $res['ok'] ),
					'css'     => isset( $res['css'] ) ? $res['css'] : '',
					'message' => isset( $res['message'] ) ? $res['message'] : '',
				)
			);
		}

		if ( 'sync_advanced_cache' === $tool ) {
			return rest_ensure_response( God_Seo_Rocket_Optimizer::sync_advanced_cache( God_Seo_Speed_Engine::get_settings() ) );
		}

		if ( 'bulk_ai_meta' === $tool ) {
			return rest_ensure_response( God_Seo_Pro_Extensions::bulk_generate_missing_meta( 10 ) );
		}

		if ( 'bulk_ai_alt' === $tool ) {
			return rest_ensure_response( God_Seo_Pro_Extensions::bulk_generate_missing_alt( 25 ) );
		}

		if ( 'export_redirections_csv' === $tool ) {
			return rest_ensure_response(
				array(
					'success' => true,
					'csv'     => God_Seo_Pro_Extensions::export_redirections_csv(),
					'message' => 'فایل CSV تغییر مسیرها آماده دانلود شد.',
				)
			);
		}

		if ( 'import_rankmath' === $tool ) {
			return rest_ensure_response( God_Seo_Integrations::import_from_plugin( 'rankmath' ) );
		}

		if ( 'import_yoast' === $tool ) {
			return rest_ensure_response( God_Seo_Integrations::import_from_plugin( 'yoast' ) );
		}

		if ( 'save_roles' === $tool ) {
			$matrix = $request->get_param( 'matrix' );
			if ( is_array( $matrix ) ) {
				God_Seo_Role_Manager::update_role_capabilities( $matrix );
			}
			return rest_ensure_response( array( 'success' => true, 'message' => 'دسترسی نقش‌های کاربری وردپرس بروزرسانی شد.' ) );
		}

		if ( 'add_keyword_track' === $tool ) {
			$kw  = sanitize_text_field( (string) $request->get_param( 'keyword' ) );
			$url = esc_url_raw( (string) $request->get_param( 'page_url' ) );
			$pos = (float) $request->get_param( 'position' );
			God_Seo_Analytics::add_tracked_keyword( $kw, $url, $pos ? $pos : 4.0 );
			return rest_ensure_response( array( 'success' => true, 'message' => 'کلمه کلیدی به جدول ردیاب رتبه اضافه شد.' ) );
		}

		if ( 'add_schema_template' === $tool ) {
			$tpl_name = sanitize_text_field( (string) $request->get_param( 'name' ) );
			$tpl_type = sanitize_text_field( (string) $request->get_param( 'schema_type' ) );
			$tpl_cond = sanitize_text_field( (string) $request->get_param( 'condition' ) );
			$inc_raw  = $request->get_param( 'include_rules' );
			$exc_raw  = $request->get_param( 'exclude_rules' );
			if ( empty( $tpl_name ) ) {
				return rest_ensure_response( array( 'success' => false, 'message' => 'نام الگوی اسکیما الزامی است.' ) );
			}
			$templates = get_option( 'god_seo_schema_templates', array() );
			if ( ! is_array( $templates ) ) {
				$templates = array();
			}
			$templates[] = array(
				'id'            => uniqid( 'schema_' ),
				'name'          => $tpl_name,
				'schema_type'   => $tpl_type ? $tpl_type : 'Product',
				'condition'     => $tpl_cond ? $tpl_cond : 'all_products',
				'include_rules' => is_array( $inc_raw ) ? $inc_raw : array(),
				'exclude_rules' => is_array( $exc_raw ) ? $exc_raw : array(),
				'created_at'    => current_time( 'Y-m-d' ),
			);
			update_option( 'god_seo_schema_templates', $templates );
			return rest_ensure_response( array( 'success' => true, 'message' => 'الگوی اسکیما با موفقیت ذخیره و فعال شد.' ) );
		}

		if ( 'import_schema_source' === $tool ) {
			$src = (string) $request->get_param( 'source' );
			$res = God_Seo_Parity_Pro::import_schema_from_source( $src );
			return rest_ensure_response(
				array(
					'success' => ! empty( $res['ok'] ),
					'json'    => isset( $res['json'] ) ? $res['json'] : '',
					'nodes'   => isset( $res['nodes'] ) ? $res['nodes'] : array(),
					'message' => isset( $res['message'] ) ? $res['message'] : '',
				)
			);
		}

		if ( 'import_redirections_csv' === $tool ) {
			$res = God_Seo_Redirections::import_csv( (string) $request->get_param( 'csv_text' ) );
			return rest_ensure_response(
				array(
					'success'  => ! empty( $res['ok'] ),
					'imported' => isset( $res['imported'] ) ? (int) $res['imported'] : 0,
					'message'  => isset( $res['message'] ) ? $res['message'] : '',
				)
			);
		}

		if ( 'save_google_oauth' === $tool ) {
			$cfg = God_Seo_Parity_Pro::save_google_oauth_config(
				array(
					'client_id'       => $request->get_param( 'client_id' ),
					'client_secret'   => $request->get_param( 'client_secret' ),
					'gsc_site_url'    => $request->get_param( 'gsc_site_url' ),
					'ga4_property_id' => $request->get_param( 'ga4_property_id' ),
				)
			);
			return rest_ensure_response(
				array(
					'success'       => true,
					'authorize_url' => God_Seo_Parity_Pro::build_google_authorize_url(),
					'connected'     => ! empty( $cfg['refresh_token'] ) || ! empty( $cfg['access_token'] ),
					'message'       => 'اطلاعات اتصال Google API ذخیره شد.',
				)
			);
		}

		if ( 'sync_google_data' === $tool ) {
			$res = God_Seo_Parity_Pro::sync_google_search_console_and_ga4( 28 );
			return rest_ensure_response(
				array(
					'success'         => ! empty( $res['ok'] ),
					'synced_keywords' => isset( $res['synced_keywords'] ) ? (int) $res['synced_keywords'] : 0,
					'ga4'             => isset( $res['ga4'] ) ? $res['ga4'] : array(),
					'message'         => isset( $res['message'] ) ? $res['message'] : '',
				)
			);
		}

		if ( 'delete_schema_template' === $tool ) {
			$tpl_id    = sanitize_text_field( (string) $request->get_param( 'id' ) );
			$templates = get_option( 'god_seo_schema_templates', array() );
			if ( is_array( $templates ) ) {
				$templates = array_values(
					array_filter(
						$templates,
						function( $item ) use ( $tpl_id ) {
							return isset( $item['id'] ) && $item['id'] !== $tpl_id;
						}
					)
				);
				update_option( 'god_seo_schema_templates', $templates );
			}
			return rest_ensure_response( array( 'success' => true, 'message' => 'الگوی اسکیما حذف شد.' ) );
		}

		if ( 'export_settings_json' === $tool ) {
			$export_data = array(
				'plugin'                   => 'GOD SEO & GOD Rocket PRO',
				'version'                  => GOD_SEO_VERSION,
				'exported_at'              => current_time( 'mysql' ),
				'god_seo_modules'          => get_option( 'god_seo_modules', array() ),
				'god_seo_options'          => get_option( 'god_seo_options', array() ),
				'god_seo_titles'           => get_option( 'god_seo_titles', array() ),
				'god_seo_sitemap'          => get_option( 'god_seo_sitemap', array() ),
				'god_seo_local'            => get_option( 'god_seo_local', array() ),
				'god_seo_llms'             => get_option( 'god_seo_llms', array() ),
				'god_seo_speed'            => get_option( 'god_seo_speed', array() ),
				'god_seo_schema_templates' => get_option( 'god_seo_schema_templates', array() ),
			);
			return rest_ensure_response(
				array(
					'success' => true,
					'json'    => wp_json_encode( $export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ),
					'message' => 'فایل پشتیبان تنظیمات JSON آماده دانلود شد.',
				)
			);
		}

		if ( 'import_settings_json' === $tool ) {
			$raw_json = (string) $request->get_param( 'json_data' );
			$decoded  = json_decode( $raw_json, true );
			if ( ! is_array( $decoded ) ) {
				return rest_ensure_response( array( 'success' => false, 'message' => 'فایل JSON معتبر نیست.' ) );
			}
			$keys = array(
				'god_seo_modules',
				'god_seo_options',
				'god_seo_titles',
				'god_seo_sitemap',
				'god_seo_local',
				'god_seo_llms',
				'god_seo_speed',
				'god_seo_schema_templates',
			);
			$imported = 0;
			$sanitize_val = null;
			$sanitize_val = function( $val ) use ( &$sanitize_val ) {
				if ( is_array( $val ) ) {
					$out = array();
					foreach ( $val as $sk => $sv ) {
						$clean_key         = is_int( $sk ) ? $sk : preg_replace( '/[\x00-\x1F\x7F<>]/', '', (string) $sk );
						$out[ $clean_key ] = $sanitize_val( $sv );
					}
					return $out;
				}
				if ( is_bool( $val ) || is_int( $val ) || is_float( $val ) ) {
					return $val;
				}
				return sanitize_textarea_field( (string) $val );
			};
			foreach ( $keys as $k ) {
				if ( isset( $decoded[ $k ] ) && is_array( $decoded[ $k ] ) ) {
					update_option( $k, $sanitize_val( $decoded[ $k ] ) );
					$imported++;
				}
			}
			return rest_ensure_response(
				array(
					'success' => true,
					'message' => sprintf( 'تنظیمات سفارشی (%d بخش) با موفقیت از فایل JSON درون‌ریزی و اعمال شد.', $imported ),
				)
			);
		}

		return rest_ensure_response( array( 'success' => false, 'message' => 'عملیات نامعتبر است.' ) );
	}
}
