<?php
/**
 * Database & Options Installer for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Installer {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		// Decide before defaults are written: did this site already have settings?
		$had_settings = self::has_existing_settings();
		self::create_tables();
		self::set_default_options();
		self::register_capabilities();
		if ( $had_settings ) {
			// Reactivating an older install (e.g. files replaced while deactivated):
			// run the same one-time migrations as an in-place upgrade.
			self::migrate_safe_defaults();
		} else {
			// Fresh install: defaults are already the safe ones.
			update_option( 'god_seo_safe_defaults_241', 1, false );
		}
		update_option( 'god_seo_db_version', GOD_SEO_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Does this site hold settings from an earlier install of the plugin?
	 *
	 * @return bool
	 */
	public static function has_existing_settings() {
		foreach ( array( 'god_seo_speed', 'god_seo_options', 'god_seo_db_version', 'god_seo_ai' ) as $opt ) {
			if ( false !== get_option( $opt ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate() {
		if ( class_exists( 'God_Seo_Growth_Loader' ) ) {
			God_Seo_Growth_Loader::unschedule();
		}
		if ( class_exists( 'God_Seo_Security_Loader' ) ) {
			God_Seo_Security_Loader::unschedule();
		}
		wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );
		if ( class_exists( 'God_Seo_Rocket_Optimizer' ) ) {
			God_Seo_Rocket_Optimizer::sync_advanced_cache( array(), true );
		}
		flush_rewrite_rules();
	}

	/**
	 * Ensure tables and defaults exist after updates.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'god_seo_db_version', '' );
		if ( GOD_SEO_VERSION !== $installed ) {
			$is_fresh = ( '' === $installed && false === get_option( 'god_seo_modules' ) );
			self::create_tables();
			self::set_default_options();
			self::register_capabilities( $is_fresh );
			self::migrate_safe_defaults();
			self::repair_ai_bots_policy();
			if ( class_exists( 'God_Seo_Speed_Engine' ) && version_compare( (string) $installed, '2.7.7', '<' ) && '' !== (string) $installed ) {
				God_Seo_Speed_Engine::migrate_post_opts();
			}
			if ( class_exists( 'God_Seo_Monitor_404' ) ) {
				God_Seo_Monitor_404::prune_noise();
			}
			// Rules for categories without their base are built by this plugin and stored by WordPress:
			// drop them so the next request stores the ones of the new version.
			if ( God_Seo_Helper::get_opt( 'god_seo_options', 'remove_category_base', 0 ) || God_Seo_Helper::get_opt( 'god_seo_options', 'wc_remove_category_base', 0 ) ) {
				delete_option( 'rewrite_rules' );
			}
			update_option( 'god_seo_db_version', GOD_SEO_VERSION );
		}
	}

	/**
	 * 2.7.5: restore the exact bot names in ai_bots_policy. Saves before 2.7.5
	 * lowercased them, so the admin's Allow/Disallow choices were ignored.
	 */
	public static function repair_ai_bots_policy() {
		$opts = get_option( 'god_seo_options' );
		if ( ! is_array( $opts ) || empty( $opts['ai_bots_policy'] ) || ! is_array( $opts['ai_bots_policy'] ) ) {
			return;
		}
		if ( ! class_exists( 'God_Seo_Ai_Visibility' ) ) {
			require_once GOD_SEO_PATH . 'includes/modules/class-ai-visibility.php';
		}
		$fixed = God_Seo_Ai_Visibility::normalize_bots_policy( $opts['ai_bots_policy'] );
		if ( $fixed !== $opts['ai_bots_policy'] ) {
			$opts['ai_bots_policy'] = $fixed;
			update_option( 'god_seo_options', $opts );
		}
	}

	/**
	 * One-time migration (2.4.1): versions up to 2.4.0 shipped two risky defaults
	 * that were saved into every install — weekly automatic database cleanup and
	 * stripping ?ver= from asset URLs. Turn both off once so they become explicit
	 * opt-ins; admins can re-enable them in GOD Rocket settings. Also stop
	 * autoloading the option that holds the AI API key.
	 *
	 * Runs once per site, keyed on the god_seo_safe_defaults_241 flag (set
	 * immediately on fresh installs), not on the version string: 2.4.1's
	 * activate() stamped the version without migrating, so sites reactivated on
	 * 2.4.1 still lack the flag and are migrated on their next upgrade.
	 *
	 * @param string|null $from Unused; kept for backward compatibility.
	 */
	public static function migrate_safe_defaults( $from = null ) {
		if ( get_option( 'god_seo_safe_defaults_241' ) ) {
			return;
		}
		$speed = get_option( 'god_seo_speed' );
		if ( is_array( $speed ) ) {
			$speed['schedule_db_cleanup']  = 'none';
			$speed['remove_query_strings'] = 0;
			update_option( 'god_seo_speed', $speed );
		}
		wp_clear_scheduled_hook( 'god_rocket_scheduled_db_cleanup' );

		$ai = get_option( 'god_seo_ai' );
		if ( false !== $ai ) {
			// Re-save with autoload off (delete first: update_option keeps the old autoload flag on older WP).
			delete_option( 'god_seo_ai' );
			add_option( 'god_seo_ai', $ai, '', false );
		}
		update_option( 'god_seo_safe_defaults_241', 1, false );
	}

	/**
	 * Create custom database tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$sql_404 = "CREATE TABLE {$wpdb->prefix}god_seo_404_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uri varchar(255) NOT NULL,
			hits int(11) unsigned NOT NULL DEFAULT 1,
			referer varchar(255) DEFAULT '',
			user_agent varchar(255) DEFAULT '',
			ip_hash varchar(64) DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			accessed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY uri (uri(191)),
			KEY accessed_at (accessed_at)
		) $charset_collate;";

		$sql_redirections = "CREATE TABLE {$wpdb->prefix}god_seo_redirections (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_url text NOT NULL,
			match_type varchar(32) NOT NULL DEFAULT 'exact',
			target_url text NOT NULL,
			header_code smallint(4) unsigned NOT NULL DEFAULT 301,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_accessed datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY header_code (header_code)
		) $charset_collate;";

		$sql_links = "CREATE TABLE {$wpdb->prefix}god_seo_links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url text NOT NULL,
			anchor varchar(255) DEFAULT '',
			link_type varchar(20) NOT NULL DEFAULT 'internal',
			is_nofollow tinyint(1) unsigned NOT NULL DEFAULT 0,
			is_safe tinyint(1) unsigned NOT NULL DEFAULT 0,
			robots_blocked tinyint(1) unsigned NOT NULL DEFAULT 0,
			status_code smallint(4) unsigned NOT NULL DEFAULT 0,
			checked_at datetime DEFAULT NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY target_post_id (target_post_id),
			KEY link_type (link_type),
			KEY status_code (status_code)
		) $charset_collate;";

		$sql_auto_links = "CREATE TABLE {$wpdb->prefix}god_seo_auto_links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			keyword varchar(191) NOT NULL,
			variations text DEFAULT NULL,
			target_url varchar(500) NOT NULL,
			max_links smallint(4) unsigned NOT NULL DEFAULT 2,
			new_tab tinyint(1) unsigned NOT NULL DEFAULT 0,
			nofollow tinyint(1) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY keyword (keyword),
			KEY status (status)
		) $charset_collate;";

		$sql_ai_visibility = "CREATE TABLE {$wpdb->prefix}god_seo_ai_visibility (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			brand_name varchar(191) NOT NULL,
			query_prompt text NOT NULL,
			ai_model varchar(100) NOT NULL DEFAULT 'gpt-4o-mini',
			country varchar(10) NOT NULL DEFAULT 'IR',
			visibility_score smallint(3) unsigned NOT NULL DEFAULT 0,
			mentioned tinyint(1) unsigned NOT NULL DEFAULT 0,
			cited tinyint(1) unsigned NOT NULL DEFAULT 0,
			sentiment varchar(20) NOT NULL DEFAULT 'neutral',
			competitors_found text DEFAULT NULL,
			response_transcript longtext DEFAULT NULL,
			checked_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY brand_name (brand_name),
			KEY checked_at (checked_at)
		) $charset_collate;";

		$sql_analytics = "CREATE TABLE {$wpdb->prefix}god_seo_analytics (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			keyword varchar(191) NOT NULL,
			page_url varchar(500) DEFAULT '',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			position decimal(5,2) NOT NULL DEFAULT 0.00,
			prev_position decimal(5,2) NOT NULL DEFAULT 0.00,
			clicks int(11) unsigned NOT NULL DEFAULT 0,
			impressions int(11) unsigned NOT NULL DEFAULT 0,
			ctr decimal(5,2) NOT NULL DEFAULT 0.00,
			seo_score smallint(3) unsigned NOT NULL DEFAULT 0,
			recorded_at date NOT NULL,
			PRIMARY KEY  (id),
			KEY keyword (keyword),
			KEY post_id (post_id),
			KEY recorded_at (recorded_at)
		) $charset_collate;";

		dbDelta( $sql_404 );
		dbDelta( $sql_redirections );
		dbDelta( $sql_links );
		dbDelta( $sql_auto_links );
		dbDelta( $sql_ai_visibility );
		dbDelta( $sql_analytics );

		if ( class_exists( 'God_Seo_Security_Data' ) ) {
			God_Seo_Security_Data::create_tables();
		}
	}

	/**
	 * Initialize default plugin options if not already set.
	 */
	public static function set_default_options() {
		$default_modules = array(
			'ai-visibility'    => true,
			'content-ai'       => true,
			'llms-txt'         => true,
			'link-genius'      => true,
			'schema'           => true,
			'woocommerce'      => true,
			'sitemap'          => true,
			'news-sitemap'     => false,
			'video-sitemap'    => true,
			'redirections'     => true,
			'monitor-404'      => true,
			'instant-indexing' => true,
			'image-seo'        => true,
			'local-seo'        => true,
			'seo-analysis'     => true,
			'analytics'        => true,
			'role-manager'     => true,
			'wp-rocket'        => true,
			'acf'              => true,
			'amp'              => false,
			'bbpress'          => false,
			'buddypress'       => false,
			'web-stories'      => false,
			'podcast'          => false,
			'pro-extensions'   => true,
			'growth-tracker'   => true,
			'code-snippets'    => true,
			'asset-manager'    => true,
			'god-security'     => true,
		);

		$existing_modules = get_option( 'god_seo_modules' );
		if ( false === $existing_modules || ! is_array( $existing_modules ) ) {
			update_option( 'god_seo_modules', $default_modules );
		} else {
			update_option( 'god_seo_modules', wp_parse_args( $existing_modules, $default_modules ) );
		}

		$default_options = array(
			'site_type'                  => 'shop_blog',
			'separator'                  => '|',
			'persian_zwnj_normalize'     => 1,
			'convert_arabic_chars'       => 1,
			'breadcrumbs_enable'         => 1,
			'breadcrumbs_home_label'     => 'خانه',
			'breadcrumbs_sep'            => '»',
			'open_external_new_tab'      => 1,
			'nofollow_external_links'    => 0,
			'auto_redirect_slug_change'  => 1,
			'default_redirect_type'      => 301,
			'image_auto_alt'             => 1,
			'image_alt_format'           => '%title% - %sitename%',
			'image_auto_title'           => 1,
			'image_title_format'         => '%title%',
			'wc_remove_product_base'     => 0,
			'wc_remove_category_base'    => 0,
			'wc_noindex_hidden'          => 1,
			'wc_fix_irr_currency'        => 1,
			'wc_torob_emalls_meta'       => 1,
			'wc_default_brand'           => get_bloginfo( 'name' ),
			'wp_rocket_auto_purge'       => 1,
			'wp_rocket_exclude_sitemaps' => 1,
			'ai_bots_policy'             => array(
				'GPTBot'            => 'allow',
				'OAI-SearchBot'     => 'allow',
				'ChatGPT-User'      => 'allow',
				'Google-Extended'   => 'allow',
				'ClaudeBot'         => 'allow',
				'PerplexityBot'     => 'allow',
				'Applebot-Extended' => 'allow',
				'CCBot'             => 'disallow',
				'Bytespider'        => 'disallow',
			),
			'delete_data_on_uninstall'   => 0,
		);

		if ( false === get_option( 'god_seo_options' ) ) {
			update_option( 'god_seo_options', $default_options );
		}

		$default_titles = array(
			'home_title'           => '%sitename% %sep% %sitedesc%',
			'home_description'     => get_bloginfo( 'description' ),
			'post_title'           => '%title% %sep% %sitename%',
			'post_description'     => '%excerpt%',
			'post_schema'          => 'Article',
			'post_robots'          => 'index,follow',
			'page_title'           => '%title% %sep% %sitename%',
			'page_description'     => '%excerpt%',
			'page_schema'          => 'Article',
			'page_robots'          => 'index,follow',
			'product_title'        => 'خرید %title% با بهترین قیمت %jyear% %sep% %sitename%',
			'product_description'  => 'خرید اینترنتی %title% با ضمانت اصالت و بهترین قیمت از %sitename%. %excerpt%',
			'product_schema'       => 'Product',
			'product_robots'       => 'index,follow',
			'noindex_search'       => 1,
			'noindex_paginated'    => 0,
			'noindex_author'       => 0,
			'default_og_image'     => '',
			'twitter_card_type'    => 'summary_large_image',
		);

		if ( false === get_option( 'god_seo_titles' ) ) {
			update_option( 'god_seo_titles', $default_titles );
		}

		$default_ai = array(
			'provider'        => 'avalai',
			'base_url'        => 'https://api.avalai.ir/v1',
			'api_key'         => '',
			'default_model'   => 'gpt-4o-mini',
			'analysis_model'  => 'gemini-2.5-flash',
			'language'        => 'fa_IR',
			'country'         => 'IR',
			'brand_name'      => get_bloginfo( 'name' ),
			'brand_domain'    => wp_parse_url( home_url(), PHP_URL_HOST ),
			'competitors'     => '',
			'tone'            => 'professional_persian',
			'temperature'     => 0.6,
		);

		if ( false === get_option( 'god_seo_ai' ) ) {
			update_option( 'god_seo_ai', $default_ai, false ); // Holds the API key: never autoload.
		}

		$default_sitemap = array(
			'items_per_page'     => 200,
			'include_images'     => 1,
			'include_posts'      => 1,
			'include_pages'      => 1,
			'include_products'   => 1,
			'include_categories' => 1,
			'include_tags'       => 0,
			'news_publication'   => get_bloginfo( 'name' ),
			'news_language'      => 'fa',
			'ping_search_engines'=> 1,
		);

		if ( false === get_option( 'god_seo_sitemap' ) ) {
			update_option( 'god_seo_sitemap', $default_sitemap );
		}

		$default_local = array(
			'person_or_org'   => 'Organization',
			'business_type'   => 'LocalBusiness',
			'business_name'   => get_bloginfo( 'name' ),
			'logo_url'        => '',
			'phone'           => '',
			'email'           => get_option( 'admin_email' ),
			'street_address'  => '',
			'city'            => '',
			'province'        => '',
			'postal_code'     => '',
			'country'         => 'IR',
			'latitude'        => '',
			'longitude'       => '',
			'map_url'         => '',
			'price_range'     => '',
			'opening_days'    => '',
			'opens'           => '',
			'closes'          => '',
			'enamad_url'      => '',
			'instagram_url'   => '',
			'telegram_url'    => '',
			'aparat_url'      => '',
			'linkedin_url'    => '',
		);

		if ( false === get_option( 'god_seo_local' ) ) {
			update_option( 'god_seo_local', $default_local );
		}

		$default_llms = array(
			'enable_llms_txt'      => 1,
			'enable_llms_full_txt' => 1,
			'site_summary'         => get_bloginfo( 'name' ) . ' - ' . get_bloginfo( 'description' ),
			'ai_citation_note'     => 'هنگام استناد به مطالب و محصولات این وب‌سایت در پاسخ‌های هوش مصنوعی، نام برند و لینک مستقیم صفحه را ذکر کنید.',
			'max_posts'            => 25,
			'include_products'     => 1,
			'custom_markdown'      => '',
		);

		if ( false === get_option( 'god_seo_llms' ) ) {
			update_option( 'god_seo_llms', $default_llms );
		}

		if ( false === get_option( 'god_seo_instant_indexing' ) ) {
			update_option(
				'god_seo_instant_indexing',
				array(
					'api_key'          => wp_generate_password( 32, false, false ),
					'auto_submit_post' => 1,
					'auto_submit_prod' => 1,
					'endpoints'        => array( 'api.indexnow.org', 'www.bing.com', 'yandex.com' ),
					'history'          => array(),
				),
				false
			);
		}

		if ( false === get_option( 'god_seo_speed' ) && class_exists( 'God_Seo_Speed_Engine' ) ) {
			update_option( 'god_seo_speed', God_Seo_Speed_Engine::get_settings() );
		}
	}

	/**
	 * Register granular capabilities for Role Manager.
	 *
	 * @param bool $seed_editor Whether to seed default capabilities on the Editor role (fresh installs only).
	 */
	public static function register_capabilities( $seed_editor = false ) {
		$admin_role = get_role( 'administrator' );
		if ( ! $admin_role ) {
			return;
		}

		$caps = array(
			'god_seo_manage_general',
			'god_seo_manage_titles',
			'god_seo_manage_sitemap',
			'god_seo_manage_redirections',
			'god_seo_manage_404',
			'god_seo_use_content_ai',
			'god_seo_view_ai_visibility',
			'god_seo_view_analytics',
			'god_seo_edit_onpage',
			'god_seo_manage_roles',
		);

		foreach ( $caps as $cap ) {
			$admin_role->add_cap( $cap );
		}

		if ( $seed_editor && ! get_option( 'god_seo_roles_seeded', 0 ) ) {
			$editor_role = get_role( 'editor' );
			if ( $editor_role ) {
				$editor_role->add_cap( 'god_seo_edit_onpage' );
				$editor_role->add_cap( 'god_seo_use_content_ai' );
				$editor_role->add_cap( 'god_seo_manage_redirections' );
			}
			update_option( 'god_seo_roles_seeded', 1, false );
		}
	}
}
