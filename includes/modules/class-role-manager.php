<?php
/**
 * Module: Role Manager (مدیریت دسترسی نقش‌های کاربری وردپرس).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Role_Manager {

	/**
	 * Return all GOD SEO capabilities with Persian labels.
	 *
	 * @return array
	 */
	public static function get_capabilities() {
		return array(
			'god_seo_manage_general'      => 'مدیریت تنظیمات عمومی و ماژول‌ها',
			'god_seo_manage_titles'       => 'مدیریت عناوین، متاها و اسکیماهای پیش‌فرض',
			'god_seo_manage_sitemap'      => 'مدیریت نقشه سایت XML، خبری و ویدیویی',
			'god_seo_manage_redirections' => 'مدیریت تغییر مسیرها (Redirections)',
			'god_seo_manage_404'          => 'مشاهده و مدیریت مانیتور خطاهای ۴۰۴',
			'god_seo_use_content_ai'      => 'استفاده از هوش مصنوعی محتوا (AvalAI) و GOD Bot',
			'god_seo_view_ai_visibility'  => 'مشاهده و اجرای اسکن دیده شدن در هوش مصنوعی',
			'god_seo_view_analytics'      => 'مشاهده آنالیتیکس و ردیاب کلمات کلیدی',
			'god_seo_edit_onpage'         => 'ویرایش متاباکس سئو، پیشرفته و اسکیما در نوشته‌ها و محصولات',
			'god_seo_manage_roles'        => 'مدیریت دسترسی نقش‌های کاربری',
		);
	}

	/**
	 * Save role capabilities matrix.
	 *
	 * @param array $matrix Role => array of enabled capability keys.
	 */
	public static function update_role_capabilities( $matrix ) {
		$wp_roles = wp_roles();
		if ( ! $wp_roles ) {
			return;
		}

		$all_caps = array_keys( self::get_capabilities() );

		foreach ( $wp_roles->role_objects as $role_slug => $role_obj ) {
			if ( 'administrator' === $role_slug ) {
				// Always keep administrator with full capabilities.
				foreach ( $all_caps as $cap ) {
					$role_obj->add_cap( $cap );
				}
				continue;
			}

			$enabled_for_role = isset( $matrix[ $role_slug ] ) && is_array( $matrix[ $role_slug ] ) ? $matrix[ $role_slug ] : array();
			foreach ( $all_caps as $cap ) {
				if ( in_array( $cap, $enabled_for_role, true ) ) {
					$role_obj->add_cap( $cap );
				} else {
					$role_obj->remove_cap( $cap );
				}
			}
		}
	}
}
