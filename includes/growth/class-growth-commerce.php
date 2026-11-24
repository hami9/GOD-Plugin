<?php
/**
 * E-commerce SEO: catalog audit, product structured-data errors, organic
 * conversion (SEO revenue) and customer analysis. All WooCommerce calls are
 * guarded so the class is safe on non-shop sites.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Commerce {

	/**
	 * Is WooCommerce available?
	 *
	 * @return bool
	 */
	public static function wc() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' );
	}

	/**
	 * Empty-state report for non-shop sites.
	 *
	 * @param string $title Title.
	 * @return array
	 */
	private static function no_wc( $title ) {
		$r = new God_Seo_Growth_Report( $title );
		$r->note( 'ووکامرس فعال نیست', 'این بخش برای فروشگاه‌های ووکامرسی است.', 'info' );
		return $r->to_array();
	}

	/**
	 * Product structured-data issues for one product.
	 *
	 * @param WP_Post $post Product post.
	 * @return array{errors:array,warnings:array}
	 */
	public static function product_schema_issues( $post ) {
		$errors   = array();
		$warnings = array();
		if ( class_exists( 'God_Seo_Woocommerce' ) ) {
			$node = God_Seo_Woocommerce::build_product_schema( $post );
			list( $e, $w ) = God_Seo_Growth_Content::schema_rules( 'Product', $node );
			$errors   = (array) $e;
			$warnings = $w;
			if ( isset( $node['sku'] ) && 0 === strpos( (string) $node['sku'], 'PROD-' ) ) {
				$warnings[] = 'SKU واقعی (شناسه ساختگی PROD- استفاده شده)';
			}
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
		if ( $product && $product->is_type( 'variable' ) && ! $product->get_variation_price( 'min' ) ) {
			$errors[] = 'قیمت متغیرها';
		}
		$brand = (string) get_post_meta( $post->ID, '_god_seo_product_brand', true );
		$btax  = God_Seo_Growth_Taxonomy::brand_taxonomy();
		if ( '' === $brand && $btax && has_term( '', $btax, $post->ID ) ) {
			$brand = 'taxonomy';
		}
		if ( '' === $brand ) {
			$warnings[] = 'برند اختصاصی (نام سایت به‌جای برند)';
		}
		if ( God_Seo_Helper::word_count( $post->post_content . ' ' . $post->post_excerpt ) < 30 ) {
			$warnings[] = 'description کوتاه';
		}
		return array(
			'errors'   => array_values( array_unique( $errors ) ),
			'warnings' => array_values( array_unique( $warnings ) ),
		);
	}

	/**
	 * E-commerce SEO report (catalog audit + structured data errors).
	 *
	 * @return array
	 */
	public static function report_ecommerce() {
		global $wpdb;
		if ( ! post_type_exists( 'product' ) ) {
			return self::no_wc( 'سئو فروشگاهی (E-commerce SEO)' );
		}
		$r = new God_Seo_Growth_Report( 'سئو فروشگاهی (E-commerce SEO)', 'بررسی کاتالوگ محصولات، دسته‌ها، فیلترها، صفحات سبد/پرداخت و خطاهای داده ساختاریافته محصولات (Rich Results گوگل و Merchant Listings).' );

		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$n           = count( $products );
		$sd_rows     = array();
		$err_count   = 0;
		$warn_count  = 0;
		$issue_freq  = array();
		$no_img      = 0;
		$thin        = 0;
		$oos_index   = 0;
		$no_kw       = 0;
		foreach ( $products as $p ) {
			$iss = self::product_schema_issues( $p );
			foreach ( array_merge( $iss['errors'], $iss['warnings'] ) as $label ) {
				$issue_freq[ $label ] = isset( $issue_freq[ $label ] ) ? $issue_freq[ $label ] + 1 : 1;
			}
			if ( $iss['errors'] ) {
				$err_count++;
			} elseif ( $iss['warnings'] ) {
				$warn_count++;
			}
			if ( ( $iss['errors'] || count( $iss['warnings'] ) >= 2 ) && count( $sd_rows ) < 50 ) {
				$sd_rows[] = array(
					'product'  => God_Seo_Growth_Report::link( $p->post_title, get_edit_post_link( $p->ID, 'raw' ) ),
					'errors'   => $iss['errors'] ? God_Seo_Growth_Report::badge( implode( '، ', $iss['errors'] ), 'bad' ) : '—',
					'warnings' => $iss['warnings'] ? implode( '، ', $iss['warnings'] ) : '—',
				);
			}
			if ( ! has_post_thumbnail( $p->ID ) ) {
				$no_img++;
			}
			if ( God_Seo_Helper::word_count( $p->post_content ) < 120 ) {
				$thin++;
			}
			if ( 'outofstock' === get_post_meta( $p->ID, '_stock_status', true ) && ! God_Seo_Growth_Data::is_noindex( $p ) ) {
				$oos_index++;
			}
			if ( ! God_Seo_Growth_Data::focus_keywords( $p->ID ) ) {
				$no_kw++;
			}
		}

		$r->kpi( 'محصولات بررسی‌شده', $n );
		$r->kpi( 'خطای اسکیمای محصول', $err_count, $err_count ? 'bad' : 'good', 'مانع نمایش Rich Result' );
		$r->kpi( 'هشدار اسکیما', $warn_count, $warn_count ? 'warn' : 'good' );
		$r->kpi( 'محصول با توضیحات ضعیف', $thin, $thin ? 'warn' : 'good' );

		$c   = array();
		$P   = function ( $p, $tags = array() ) {
			return array(
				'priority' => $p,
				'tags'     => $tags,
			);
		};
		$c[] = God_Seo_Growth_Report::check( 0 === $no_img ? 'pass' : 'fail', 'تصویر شاخص محصولات', $no_img . ' محصول بدون تصویر.', 'هر محصول تصویر شاخص با کیفیت (حداقل ۸۰۰px، زیر ۱۰۰KB) لازم دارد.', $P( 'very_high', array( 'UI' ) ) );
		$c[] = God_Seo_Growth_Report::check( $thin / max( 1, $n ) < 0.2 ? 'pass' : 'warn', 'توضیحات منحصربه‌فرد', $thin . ' محصول کمتر از ۱۲۰ کلمه توضیح دارند.', 'از کپی توضیحات سایت‌های دیگر/تولیدکننده پرهیز کنید؛ تب «پیشنهاد محتوا» بریف می‌دهد.', $P( 'high' ) );
		$c[] = God_Seo_Growth_Report::check( $no_kw / max( 1, $n ) < 0.2 ? 'pass' : 'warn', 'کلمه کلیدی کانونی محصولات', $no_kw . ' محصول کلمه کلیدی ندارند.', 'برای هر محصول عبارت «خرید + نام مدل» یا نام دقیق مدل را تعیین کنید.', $P( 'medium' ) );
		$c[] = God_Seo_Growth_Report::check( 'info', 'محصولات ناموجود ایندکس‌شده', $oos_index . ' محصول ناموجود قابل ایندکس هستند.', 'ناموجود موقت: ایندکس بماند + نمایش محصولات جایگزین و «خبرم کن». حذف دائم: ریدایرکت ۳۰۱ به دسته یا مدل جدید.', $P( 'medium' ) );

		$c[]   = God_Seo_Growth_Report::check( god_seo()->modules->is_active( 'woocommerce' ) ? 'pass' : 'warn', 'یک منبع اسکیمای محصول', god_seo()->modules->is_active( 'woocommerce' ) ? 'اسکیمای ووکامرس غیرفعال و اسکیمای GOD SEO جایگزین شده (بدون تکرار).' : 'ماژول سئو ووکامرس غیرفعال است؛ اسکیمای پیش‌فرض ووکامرس ناقص است.', 'ماژول «سئو ووکامرس» را فعال کنید.', $P( 'high' ) );

		$fix_irr = (int) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_fix_irr_currency', 1 );
		$cur     = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		if ( in_array( strtoupper( $cur ), array( 'IRT', 'TOMAN', 'IRHT' ), true ) ) {
			$c[] = God_Seo_Growth_Report::check( $fix_irr ? 'pass' : 'fail', 'واحد پول اسکیما (تومان → ریال)', $fix_irr ? 'قیمت در اسکیما به IRR تبدیل می‌شود.' : 'واحد IRT استاندارد ISO نیست و گوگل آن را رد می‌کند.', 'گزینه تبدیل تومان به ریال را فعال کنید.', $P( 'very_high' ) );
		}

		// Faceted navigation / parameters.
		$robots   = God_Seo_Growth_Http::fetch( home_url( '/robots.txt' ), array( 'mobile' => false, 'timeout' => 8 ) );
		$facet_ok = $robots['ok'] && preg_match( '/disallow:\s*\/\*\?\*?(orderby|filter_|min_price|add-to-cart)/i', $robots['body'] );
		$c[]      = God_Seo_Growth_Report::check( $facet_ok ? 'pass' : 'warn', 'کنترل URLهای فیلتر و مرتب‌سازی', $facet_ok ? 'پارامترهای فیلتر در robots.txt کنترل شده‌اند.' : 'URLهای ?orderby=، ?filter_، ?min_price= و ?add-to-cart= کنترل نشده‌اند و بودجه خزش را هدر می‌دهند.', 'اسنیپت «noindex برای URLهای فیلتر ووکامرس» را از کتابخانه کدها فعال کنید و Disallow: /*?*add-to-cart= را به robots.txt اضافه کنید.', $P( 'high' ) );

		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$pid = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( $page ) : 0;
			if ( $pid > 0 && ! God_Seo_Growth_Data::is_noindex( $pid ) ) {
				$c[] = God_Seo_Growth_Report::check( 'warn', 'noindex صفحه ' . get_the_title( $pid ), 'این صفحه قابل ایندکس است اما ارزش جستجو ندارد.', 'در متاباکس پیشرفته noindex کنید.', $P( 'low' ) );
			}
		}

		$shop_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0;
		if ( $shop_id > 0 ) {
			$sd  = (string) get_post_meta( $shop_id, '_god_seo_description', true );
			$c[] = God_Seo_Growth_Report::check( '' !== $sd ? 'pass' : 'warn', 'متای صفحه فروشگاه', '' !== $sd ? 'تنظیم شده.' : 'صفحه فروشگاه متای اختصاصی ندارد.', 'عنوان و متای اختصاصی با کلمه «فروشگاه اینترنتی + حوزه» بنویسید.', $P( 'medium' ) );
		}
		$torob = (int) God_Seo_Helper::get_opt( 'god_seo_options', 'wc_torob_emalls_meta', 1 );
		$c[]   = God_Seo_Growth_Report::check( $torob ? 'pass' : 'warn', 'ترب و ایمالز', $torob ? 'متاتگ و فید ترب/ایمالز فعال است.' : 'غیرفعال', 'ثبت در ترب و ایمالز ترافیک و بک‌لینک محصول می‌آورد.', $P( 'medium' ) );

		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			$c[]  = God_Seo_Growth_Report::check( $hpos ? 'pass' : 'warn', 'HPOS (ذخیره‌سازی سفارش با کارایی بالا)', $hpos ? 'فعال' : 'غیرفعال', 'HPOS سرعت پنل و کوئری سفارش‌ها را بهتر می‌کند (تب سرعت را ببینید).', array( 'priority' => 'medium', 'tags' => array( 'CX' ), 'tab' => 'speed' ) );
		}
		$r->checks( 'سلامت سئو فروشگاه', $c );

		arsort( $issue_freq );
		$bars = array();
		foreach ( array_slice( $issue_freq, 0, 10, true ) as $label => $cnt ) {
			$bars[] = array(
				'label' => $label,
				'value' => $cnt,
				'tone'  => 'warn',
			);
		}
		$r->bars( 'پرتکرارترین مشکلات داده ساختاریافته محصولات', $bars, 'محصول' );
		$r->table(
			'خطاهای Structured Data محصولات',
			array(
				'product'  => 'محصول',
				'errors'   => 'خطا (الزامی)',
				'warnings' => 'هشدار (پیشنهادی)',
			),
			$sd_rows,
			'اسکیمای همه محصولات معتبر است.',
			'برند، GTIN/MPN و SKU را در تب «اسکیما» متاباکس محصول تکمیل کنید.'
		);
		$r->score_from_checks();
		return $r->to_array();
	}

	/**
	 * Orders in a date window (HPOS safe).
	 *
	 * @param int $days Days back.
	 * @param int $limit Max orders.
	 * @return array
	 */
	private static function orders( $days = 90, $limit = 3000 ) {
		return wc_get_orders(
			array(
				'limit'        => $limit,
				'status'       => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
				'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ),
				'type'         => 'shop_order',
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
	}

	/**
	 * Channel of an order (own attribution, then WooCommerce Order Attribution fallback).
	 *
	 * @param WC_Order $order Order.
	 * @return array [channel, source, landing]
	 */
	public static function order_channel( $order ) {
		$ch = (string) $order->get_meta( '_god_seo_channel' );
		if ( '' !== $ch ) {
			return array( $ch, (string) $order->get_meta( '_god_seo_source' ), (string) $order->get_meta( '_god_seo_landing' ) );
		}
		$type = (string) $order->get_meta( '_wc_order_attribution_source_type' );
		$src  = (string) $order->get_meta( '_wc_order_attribution_utm_source' );
		$map  = array(
			'organic'  => 'organic',
			'referral' => 'referral',
			'utm'      => 'paid',
			'typein'   => 'direct',
			'admin'    => 'direct',
		);
		$land = (string) $order->get_meta( '_wc_order_attribution_session_entry' );
		if ( '' !== $type ) {
			$channel = isset( $map[ $type ] ) ? $map[ $type ] : 'referral';
			if ( preg_match( '/chatgpt|perplexity|gemini|copilot|claude/i', $src ) ) {
				$channel = 'ai';
			}
			return array( $channel, $src, $land ? God_Seo_Growth_Data::url_path( $land ) : '' );
		}
		return array( 'unknown', '', '' );
	}

	/**
	 * Organic conversion + customer analysis report.
	 *
	 * @return array
	 */
	public static function report_revenue() {
		if ( ! self::wc() ) {
			return self::no_wc( 'درآمد ارگانیک و تحلیل مشتری' );
		}
		$r      = new God_Seo_Growth_Report( 'درآمد ارگانیک (Organic Conversion) و تحلیل مشتری', 'خرید و درآمد حاصل از سئو، صفحات فرود پول‌ساز، نرخ تبدیل کانال‌ها و رفتار مشتریان (۹۰ روز اخیر).' );
		$orders = self::orders( 90 );

		$labels   = array(
			'organic'  => 'جستجوی ارگانیک',
			'ai'       => 'جستجوی AI',
			'social'   => 'شبکه اجتماعی',
			'referral' => 'ارجاعی',
			'paid'     => 'تبلیغات',
			'email'    => 'ایمیل',
			'direct'   => 'مستقیم',
			'unknown'  => 'نامشخص (قبل از نصب ردیاب)',
		);
		$by_ch    = array();
		$landing  = array();
		$products = array();
		$custs    = array();
		$states   = array();
		$total    = 0.0;
		foreach ( $orders as $o ) {
			if ( ! is_object( $o ) || ! method_exists( $o, 'get_total' ) ) {
				continue;
			}
			list( $ch, $src, $land ) = self::order_channel( $o );
			$amount                  = (float) $o->get_total();
			$total                  += $amount;
			if ( ! isset( $by_ch[ $ch ] ) ) {
				$by_ch[ $ch ] = array(
					'orders'  => 0,
					'revenue' => 0.0,
				);
			}
			$by_ch[ $ch ]['orders']++;
			$by_ch[ $ch ]['revenue'] += $amount;

			if ( in_array( $ch, array( 'organic', 'ai' ), true ) ) {
				$key = $land ? $land : '(نامشخص)';
				if ( ! isset( $landing[ $key ] ) ) {
					$landing[ $key ] = array(
						'orders'  => 0,
						'revenue' => 0.0,
					);
				}
				$landing[ $key ]['orders']++;
				$landing[ $key ]['revenue'] += $amount;
				foreach ( $o->get_items() as $item ) {
					$pid = (int) $item->get_product_id();
					if ( ! isset( $products[ $pid ] ) ) {
						$products[ $pid ] = array(
							'qty'     => 0,
							'revenue' => 0.0,
						);
					}
					$products[ $pid ]['qty']     += (int) $item->get_quantity();
					$products[ $pid ]['revenue'] += (float) $item->get_total();
				}
			}
			$cust_key = $o->get_customer_id() ? 'u' . $o->get_customer_id() : 'e' . md5( strtolower( (string) $o->get_billing_email() ) );
			$custs[ $cust_key ] = isset( $custs[ $cust_key ] ) ? $custs[ $cust_key ] + 1 : 1;
			$state = (string) $o->get_billing_state();
			if ( '' !== $state ) {
				$states[ $state ] = isset( $states[ $state ] ) ? $states[ $state ] + $amount : $amount;
			}
		}

		$org_rev = isset( $by_ch['organic'] ) ? $by_ch['organic']['revenue'] : 0;
		$org_n   = isset( $by_ch['organic'] ) ? $by_ch['organic']['orders'] : 0;
		$ai_rev  = isset( $by_ch['ai'] ) ? $by_ch['ai']['revenue'] : 0;
		$entries = God_Seo_Growth_Tracker::channel_totals( gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS ), current_time( 'Y-m-d' ) );
		$org_e   = isset( $entries['organic'] ) ? $entries['organic']['entries'] : 0;
		$cur     = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '';
		$money   = function ( $v ) use ( $cur ) {
			return number_format( $v ) . ' ' . $cur;
		};

		$r->kpi( 'درآمد ارگانیک (۹۰ روز)', $money( $org_rev ), 'good', $total ? round( $org_rev / $total * 100, 1 ) . '% از کل فروش' : '' );
		$r->kpi( 'سفارش‌های ارگانیک', $org_n, 'good' );
		$r->kpi( 'نرخ تبدیل ارگانیک', $org_e ? round( $org_n / $org_e * 100, 2 ) . '%' : '—', 'neutral', $org_e ? number_format( $org_e ) . ' ورودی ارگانیک' : 'نیاز به داده ردیاب' );
		$r->kpi( 'درآمد از جستجوی AI', $money( $ai_rev ), 'brand' );
		$r->kpi( 'میانگین ارزش سفارش ارگانیک', $org_n ? $money( $org_rev / $org_n ) : '—' );

		$rows = array();
		foreach ( $by_ch as $ch => $v ) {
			$ent    = isset( $entries[ $ch ] ) ? $entries[ $ch ]['entries'] : 0;
			$rows[] = array(
				'channel' => isset( $labels[ $ch ] ) ? $labels[ $ch ] : $ch,
				'orders'  => $v['orders'],
				'revenue' => $money( $v['revenue'] ),
				'aov'     => $money( $v['orders'] ? $v['revenue'] / $v['orders'] : 0 ),
				'cr'      => $ent ? round( $v['orders'] / $ent * 100, 2 ) . '%' : '—',
				'_r'      => $v['revenue'],
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['_r'] <=> $a['_r'];
			}
		);
		$r->table(
			'فروش به تفکیک کانال ورودی',
			array(
				'channel' => 'کانال',
				'orders'  => 'سفارش',
				'revenue' => 'درآمد',
				'aov'     => 'میانگین سفارش',
				'cr'      => 'نرخ تبدیل',
			),
			$rows,
			'سفارشی در ۹۰ روز اخیر ثبت نشده.',
			'انتساب بر اساس «اولین ورود از کانال خارجی» در ۳۰ روز (کوکی ردیاب) یا Order Attribution ووکامرس.'
		);

		uasort(
			$landing,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		$lrows = array();
		foreach ( array_slice( $landing, 0, 20, true ) as $path => $v ) {
			$pid     = '(نامشخص)' === $path ? 0 : God_Seo_Growth_Data::path_to_post_id( $path );
			$lrows[] = array(
				'page'    => '(نامشخص)' === $path ? $path : God_Seo_Growth_Report::link( $pid ? get_the_title( $pid ) : rawurldecode( $path ), home_url( $path ) ),
				'orders'  => $v['orders'],
				'revenue' => $money( $v['revenue'] ),
			);
		}
		$r->table(
			'صفحات فرود پول‌ساز سئو',
			array(
				'page'    => 'صفحه فرود',
				'orders'  => 'سفارش',
				'revenue' => 'درآمد',
			),
			$lrows,
			'هنوز سفارش ارگانیک با صفحه فرود ثبت نشده.',
			'این صفحات بیشترین ارزش سئو را دارند: اولویت اول به‌روزرسانی، لینک داخلی و بهبود سرعت.'
		);

		uasort(
			$products,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		$prows = array();
		foreach ( array_slice( $products, 0, 15, true ) as $pid => $v ) {
			if ( (int) $pid <= 0 ) {
				continue;
			}
			$prows[] = array(
				'product' => God_Seo_Growth_Report::link( get_the_title( $pid ), get_permalink( $pid ) ),
				'qty'     => $v['qty'],
				'revenue' => $money( $v['revenue'] ),
			);
		}
		$r->table(
			'محصولات پرفروش از ترافیک ارگانیک',
			array(
				'product' => 'محصول',
				'qty'     => 'تعداد',
				'revenue' => 'درآمد',
			),
			$prows,
			'داده‌ای موجود نیست.'
		);

		// Customer analysis.
		$n_c     = count( $custs );
		$repeat  = count( array_filter( $custs, function ( $c ) {
			return $c > 1;
		} ) );
		$r->kpi( 'مشتریان یکتا (۹۰ روز)', $n_c );
		$r->kpi( 'نرخ خرید مجدد', $n_c ? round( $repeat / $n_c * 100, 1 ) . '%' : '—', $n_c && $repeat / $n_c >= 0.2 ? 'good' : 'warn' );
		arsort( $states );
		$sbars  = array();
		$wc_st  = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_states( 'IR' ) : array();
		foreach ( array_slice( $states, 0, 10, true ) as $st => $amount ) {
			$sbars[] = array(
				'label' => isset( $wc_st[ $st ] ) ? $wc_st[ $st ] : $st,
				'value' => round( $amount ),
				'tone'  => 'brand',
			);
		}
		$r->bars( 'درآمد به تفکیک استان (هدف‌گذاری سئو محلی)', $sbars, $cur, 'استان‌های پرفروش را در لندینگ‌های محلی، هزینه ارسال و محتوای «خرید X در [شهر]» هدف قرار دهید.' );
		$r->note(
			'بینش‌های اقدام‌پذیر از داده مشتری',
			array(
				'صفحاتی با ورودی ارگانیک بالا ولی فروش صفر: مشکل CX (قیمت، اعتماد، سرعت، موجودی) — تب سرعت و E-E-A-T را بررسی کنید.',
				'نرخ خرید مجدد زیر ۲۰٪: محتوای پس از خرید (آموزش استفاده، نگهداری) و ایمیل/پیامک درخواست نظر بسازید.',
				'کانال AI با میانگین سفارش بالاتر معمولاً مخاطب آگاه‌تری دارد؛ صفحات مقایسه و راهنمای خرید را تقویت کنید.',
			),
			'info'
		);
		return $r->to_array();
	}
}
