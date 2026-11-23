<?php
/**
 * Asset Manager: unload a plugin/theme JS or CSS handle everywhere or load it
 * only on the page types that need it (e.g. Contact Form 7 only on /contact).
 * Runtime cost: one autoloaded option + a handful of conditional tags.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Assets {

	/**
	 * Context labels.
	 *
	 * @return array
	 */
	public static function contexts() {
		return array(
			'front'    => 'صفحه اصلی',
			'post'     => 'نوشته‌ها',
			'page'     => 'برگه‌ها',
			'product'  => 'صفحه محصول',
			'shop'     => 'فروشگاه و دسته محصولات',
			'cart'     => 'سبد خرید',
			'checkout' => 'پرداخت',
			'account'  => 'حساب کاربری',
			'archive'  => 'آرشیو و دسته نوشته‌ها',
			'search'   => 'جستجو',
		);
	}

	/**
	 * Rules.
	 *
	 * @return array
	 */
	public static function rules() {
		$rules = get_option( 'god_seo_asset_rules', array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Boot frontend hooks.
	 */
	public static function boot_runtime() {
		if ( is_admin() || ! self::rules() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'apply' ), 9999 );
		add_action( 'wp_print_styles', array( __CLASS__, 'apply' ), 0 );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'apply' ), 0 );
	}

	/**
	 * Current request contexts.
	 *
	 * @return array
	 */
	public static function current_contexts() {
		$ctx = array();
		if ( is_front_page() ) {
			$ctx[] = 'front';
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			$ctx[] = 'product';
		} elseif ( is_singular( 'post' ) ) {
			$ctx[] = 'post';
		} elseif ( is_page() ) {
			$ctx[] = 'page';
		}
		if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) {
			$ctx[] = 'shop';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			$ctx[] = 'cart';
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$ctx[] = 'checkout';
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			$ctx[] = 'account';
		}
		if ( ( is_archive() || is_home() ) && ! in_array( 'shop', $ctx, true ) ) {
			$ctx[] = 'archive';
		}
		if ( is_search() ) {
			$ctx[] = 'search';
		}
		return $ctx;
	}

	/**
	 * Dequeue according to rules.
	 */
	public static function apply() {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['god_seo_assets_off'] ) && current_user_can( 'manage_options' ) ) {
			return;
		}
		static $ctx = null;
		if ( null === $ctx ) {
			$ctx = self::current_contexts();
		}
		$id = (int) get_queried_object_id();
		foreach ( self::rules() as $rule ) {
			$unload = false;
			if ( 'everywhere' === $rule['scope'] ) {
				$unload = true;
			} elseif ( 'only' === $rule['scope'] ) {
				$allowed = array_intersect( (array) $rule['contexts'], $ctx ) || ( $id && in_array( $id, (array) $rule['ids'], true ) );
				$unload  = ! $allowed;
			}
			if ( ! $unload ) {
				continue;
			}
			if ( 'style' === $rule['kind'] ) {
				wp_dequeue_style( $rule['handle'] );
			} else {
				wp_dequeue_script( $rule['handle'] );
			}
		}
	}

	/**
	 * Add / update a rule.
	 *
	 * @param array $a handle, kind, scope, contexts, ids.
	 * @return array{ok:bool,message:string}
	 */
	public static function save_rule( $a ) {
		$raw_handle = isset( $a['handle'] ) && is_string( $a['handle'] ) ? trim( $a['handle'] ) : '';
		$handle     = (string) preg_replace( '/[^a-zA-Z0-9._-]/', '', $raw_handle );
		if ( '' === $handle ) {
			return array(
				'ok'      => false,
				'message' => 'شناسه (handle) فایل را وارد کنید.',
			);
		}
		$protected = array( 'jquery', 'jquery-core', 'wp-hooks', 'wp-i18n', 'admin-bar', 'god-seo-admin-js' );
		if ( in_array( strtolower( $handle ), $protected, true ) ) {
			return array(
				'ok'      => false,
				'message' => 'این فایل هسته‌ای است و حذف آن سایت را خراب می‌کند.',
			);
		}
		$contexts = array_values( array_intersect( (array) ( isset( $a['contexts'] ) ? $a['contexts'] : array() ), array_keys( self::contexts() ) ) );
		$ids      = array_values( array_filter( array_map( 'intval', preg_split( '/[\s,،]+/', (string) ( isset( $a['ids'] ) ? $a['ids'] : '' ) ) ) ) );
		$scope    = ( isset( $a['scope'] ) && 'only' === $a['scope'] ) ? 'only' : 'everywhere';
		if ( 'only' === $scope && ! $contexts && ! $ids ) {
			return array(
				'ok'      => false,
				'message' => 'برای حالت «فقط در...» حداقل یک نوع صفحه یا شناسه انتخاب کنید.',
			);
		}
		$rules            = self::rules();
		$key              = ( isset( $a['kind'] ) && 'style' === $a['kind'] ? 'style' : 'script' ) . ':' . $handle;
		$rules[ $key ] = array(
			'handle'   => $handle,
			'kind'     => isset( $a['kind'] ) && 'style' === $a['kind'] ? 'style' : 'script',
			'scope'    => $scope,
			'contexts' => $contexts,
			'ids'      => $ids,
		);
		update_option( 'god_seo_asset_rules', $rules, true );
		self::purge();
		return array(
			'ok'      => true,
			'message' => 'قانون ذخیره شد. صفحات را بررسی کنید (برای مشاهده بدون قوانین: ?god_seo_assets_off=1).',
		);
	}

	/**
	 * Delete a rule.
	 *
	 * @param string $key Rule key.
	 * @return array{ok:bool,message:string}
	 */
	public static function delete_rule( $key ) {
		$rules = self::rules();
		unset( $rules[ (string) $key ] );
		update_option( 'god_seo_asset_rules', $rules, true );
		self::purge();
		return array(
			'ok'      => true,
			'message' => 'قانون حذف شد.',
		);
	}

	/**
	 * Purge page cache after rule changes.
	 */
	private static function purge() {
		if ( god_seo()->modules->get_module( 'wp-rocket' ) ) {
			god_seo()->modules->get_module( 'wp-rocket' )->purge_all_cache();
		}
		God_Seo_Growth_Data::flush_cache();
	}

	/**
	 * Asset manager report.
	 *
	 * @return array
	 */
	public static function report() {
		$r     = new God_Seo_Growth_Report( 'مدیریت فایل‌های JS و CSS (Asset Manager)', 'فایل‌های افزونه‌ها و قالب را فقط در صفحاتی بارگذاری کنید که لازم دارند؛ کاهش حجم، درخواست‌ها و بهبود LCP/INP بدون ویرایش کد.' );
		$ctx   = self::contexts();
		$rows  = array();
		foreach ( self::rules() as $key => $rule ) {
			$where  = 'everywhere' === $rule['scope'] ? God_Seo_Growth_Report::badge( 'غیرفعال در همه صفحات', 'bad' ) : 'فقط در: ' . implode( '، ', array_map( function ( $c ) use ( $ctx ) {
				return isset( $ctx[ $c ] ) ? $ctx[ $c ] : $c;
			}, $rule['contexts'] ) ) . ( $rule['ids'] ? ' + شناسه‌های ' . implode( ',', $rule['ids'] ) : '' );
			$rows[] = array(
				'handle' => $rule['handle'],
				'kind'   => 'style' === $rule['kind'] ? 'CSS' : 'JS',
				'where'  => $where,
				'_args'  => array( 'key' => $key ),
			);
		}
		$r->table(
			'قوانین فعال',
			array(
				'handle' => 'شناسه',
				'kind'   => 'نوع',
				'where'  => 'محدوده بارگذاری',
			),
			$rows,
			'هنوز قانونی تعریف نشده. از جدول «فایل‌های JS/CSS» در Speed Doctor یا فرم زیر استفاده کنید.',
			'',
			array(
				array(
					'label'   => 'حذف قانون',
					'action'  => 'asset_rule_delete',
					'confirm' => 'این قانون حذف شود؟',
				),
			)
		);
		$r->form(
			'افزودن قانون',
			'asset_rule_save',
			array(
				array(
					'name'        => 'handle',
					'label'       => 'شناسه فایل (Handle) — مثلاً contact-form-7 یا wc-blocks-style',
					'type'        => 'text',
					'placeholder' => 'contact-form-7',
				),
				array(
					'name'    => 'kind',
					'label'   => 'نوع',
					'type'    => 'select',
					'options' => array(
						'script' => 'JavaScript',
						'style'  => 'CSS',
					),
				),
				array(
					'name'    => 'scope',
					'label'   => 'حالت',
					'type'    => 'select',
					'options' => array(
						'only'       => 'فقط در صفحات انتخاب‌شده بارگذاری شود',
						'everywhere' => 'در همه صفحات غیرفعال شود',
					),
				),
				array(
					'name'    => 'contexts',
					'label'   => 'انواع صفحه مجاز',
					'type'    => 'checkboxes',
					'options' => $ctx,
				),
				array(
					'name'        => 'ids',
					'label'       => 'شناسه برگه‌های خاص (اختیاری، با کاما)',
					'type'        => 'text',
					'placeholder' => '12, 45',
				),
			),
			'ذخیره قانون',
			'نکته ایمنی: پس از هر قانون، صفحات مرتبط (به‌خصوص سبد و پرداخت) را تست کنید. با افزودن ?god_seo_assets_off=1 به آدرس (برای مدیر) قوانین موقتاً غیرفعال می‌شوند.'
		);
		return $r->to_array();
	}
}
