<?php
/**
 * Content intelligence: schema dashboard & validator, E-E-A-T, image SEO,
 * per-section content suggestions (products first), AI content strategy and
 * the GEO / AEO / AI-search visibility dashboard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Content {

	/* ==================================================================
	 * Schema
	 * ================================================================== */

	/**
	 * Validate JSON-LD nodes against Google rich-result requirements.
	 *
	 * @param array $nodes Nodes.
	 * @return array Checks (only problems + one pass line per valid type).
	 */
	public static function validate_schema_nodes( $nodes ) {
		$out = array();
		foreach ( $nodes as $node ) {
			$types = isset( $node['@type'] ) ? (array) $node['@type'] : array();
			foreach ( $types as $type ) {
				list( $errors, $warnings ) = self::schema_rules( (string) $type, $node );
				if ( null === $errors ) {
					continue;
				}
				if ( $errors ) {
					$out[] = God_Seo_Growth_Report::check( 'fail', 'خطای ' . $type, 'فیلدهای الزامی ناقص: ' . implode( '، ', $errors ), 'این فیلدها برای نمایش Rich Result الزامی هستند.', array( 'priority' => 'high' ) );
				} elseif ( $warnings ) {
					$out[] = God_Seo_Growth_Report::check( 'warn', 'هشدار ' . $type, 'فیلدهای پیشنهادی ناقص: ' . implode( '، ', $warnings ), 'تکمیل این فیلدها شانس نمایش غنی را بالا می‌برد.', array( 'priority' => 'medium' ) );
				} else {
					$out[] = God_Seo_Growth_Report::check( 'pass', $type . ' معتبر', 'همه فیلدهای الزامی و پیشنهادی وجود دارند.', '', array( 'priority' => 'medium' ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Required / recommended rules per type.
	 *
	 * @param string $type Type.
	 * @param array  $n    Node.
	 * @return array [errors|null, warnings]
	 */
	public static function schema_rules( $type, $n ) {
		$e   = array();
		$w   = array();
		$has = function ( $k ) use ( $n ) {
			return isset( $n[ $k ] ) && '' !== $n[ $k ] && array() !== $n[ $k ];
		};
		switch ( $type ) {
			case 'Product':
				if ( ! $has( 'name' ) ) {
					$e[] = 'name';
				}
				if ( ! $has( 'offers' ) && ! $has( 'review' ) && ! $has( 'aggregateRating' ) ) {
					$e[] = 'offers یا review یا aggregateRating';
				}
				if ( $has( 'offers' ) ) {
					$offer = ( is_array( $n['offers'] ) && isset( $n['offers'][0] ) ) ? $n['offers'][0] : $n['offers'];
					$offer = is_array( $offer ) ? $offer : array();
					$price = isset( $offer['price'] ) ? (float) $offer['price'] : ( isset( $offer['lowPrice'] ) ? (float) $offer['lowPrice'] : 0 );
					if ( $price <= 0 ) {
						$e[] = 'offers.price (صفر یا خالی)';
					}
					if ( empty( $offer['priceCurrency'] ) ) {
						$e[] = 'offers.priceCurrency';
					}
					if ( empty( $offer['availability'] ) ) {
						$w[] = 'offers.availability';
					}
				}
				if ( ! $has( 'image' ) ) {
					$w[] = 'image';
				}
				if ( ! $has( 'description' ) ) {
					$w[] = 'description';
				}
				if ( ! $has( 'brand' ) ) {
					$w[] = 'brand';
				}
				if ( ! $has( 'gtin13' ) && ! $has( 'gtin' ) && ! $has( 'gtin8' ) && ! $has( 'gtin12' ) && ! $has( 'gtin14' ) && ! $has( 'mpn' ) ) {
					$w[] = 'gtin/mpn';
				}
				if ( $has( 'aggregateRating' ) && is_array( $n['aggregateRating'] ) && empty( $n['aggregateRating']['reviewCount'] ) && empty( $n['aggregateRating']['ratingCount'] ) ) {
					$e[] = 'aggregateRating.reviewCount';
				}
				break;
			case 'Article':
			case 'BlogPosting':
			case 'NewsArticle':
				if ( ! $has( 'headline' ) ) {
					$e[] = 'headline';
				} elseif ( mb_strlen( (string) $n['headline'] ) > 110 ) {
					$w[] = 'headline (بیش از ۱۱۰ کاراکتر)';
				}
				foreach ( array( 'image', 'datePublished', 'author' ) as $k ) {
					if ( ! $has( $k ) ) {
						$w[] = $k;
					}
				}
				if ( ! $has( 'dateModified' ) ) {
					$w[] = 'dateModified';
				}
				break;
			case 'FAQPage':
				if ( ! $has( 'mainEntity' ) ) {
					$e[] = 'mainEntity';
				} else {
					foreach ( (array) $n['mainEntity'] as $q ) {
						if ( ! is_array( $q ) || empty( $q['name'] ) || ! isset( $q['acceptedAnswer'] ) || ! is_array( $q['acceptedAnswer'] ) || empty( $q['acceptedAnswer']['text'] ) ) {
							$e[] = 'Question.name / acceptedAnswer.text';
							break;
						}
					}
				}
				break;
			case 'BreadcrumbList':
				if ( ! $has( 'itemListElement' ) ) {
					$e[] = 'itemListElement';
				} else {
					foreach ( (array) $n['itemListElement'] as $it ) {
						if ( ! is_array( $it ) || ! isset( $it['position'] ) || empty( $it['name'] ) ) {
							$e[] = 'ListItem.position / name';
							break;
						}
					}
				}
				break;
			case 'Organization':
			case 'Corporation':
				if ( ! $has( 'name' ) ) {
					$e[] = 'name';
				}
				if ( ! $has( 'logo' ) ) {
					$w[] = 'logo';
				}
				if ( ! $has( 'sameAs' ) ) {
					$w[] = 'sameAs (شبکه‌های اجتماعی)';
				}
				break;
			case 'LocalBusiness':
			case 'Store':
			case 'Restaurant':
			case 'ProfessionalService':
			case 'MedicalBusiness':
			case 'AutoRepair':
				if ( ! $has( 'name' ) ) {
					$e[] = 'name';
				}
				if ( ! $has( 'address' ) || ! is_array( $n['address'] ) || empty( $n['address']['streetAddress'] ) ) {
					$e[] = 'address.streetAddress';
				}
				if ( ! $has( 'telephone' ) ) {
					$w[] = 'telephone';
				}
				if ( ! $has( 'geo' ) ) {
					$w[] = 'geo';
				}
				if ( ! $has( 'image' ) ) {
					$w[] = 'image';
				}
				break;
			case 'VideoObject':
				foreach ( array( 'name', 'thumbnailUrl', 'uploadDate' ) as $k ) {
					if ( ! $has( $k ) ) {
						$e[] = $k;
					}
				}
				break;
			case 'HowTo':
				if ( ! $has( 'name' ) ) {
					$e[] = 'name';
				}
				if ( ! $has( 'step' ) ) {
					$e[] = 'step';
				}
				break;
			case 'Review':
				foreach ( array( 'itemReviewed', 'author', 'reviewRating' ) as $k ) {
					if ( ! $has( $k ) ) {
						$e[] = $k;
					}
				}
				break;
			default:
				return array( null, array() );
		}
		return array( $e, $w );
	}

	/**
	 * Schema dashboard: coverage, suggestions and live validation.
	 *
	 * @return array
	 */
	public static function report_schema() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'داشبورد اسکیما (تحلیل، خطا و پیشنهاد)', 'پوشش داده ساختاریافته هر بخش سایت، اعتبارسنجی خروجی زنده و پیشنهاد اسکیمای مناسب برای محتواهایی که Rich Result از دست می‌دهند.' );

		$schema_on = god_seo()->modules->is_active( 'schema' );
		$checks    = array();
		$checks[]  = God_Seo_Growth_Report::check( $schema_on ? 'pass' : 'fail', 'ماژول اسکیما', $schema_on ? 'فعال' : 'غیرفعال', 'ماژول اسکیما را فعال کنید.', array( 'priority' => 'very_high' ) );

		// Coverage by type.
		$cover = array();
		foreach ( God_Seo_Growth_Data::post_types() as $pt ) {
			$default = (string) God_Seo_Helper::get_opt( 'god_seo_titles', $pt . '_schema', 'post' === $pt ? 'Article' : ( 'product' === $pt ? 'Product' : 'Article' ) );
			$rows    = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT COALESCE(NULLIF(m.meta_value,''), %s) t, COUNT(*) c FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_god_seo_schema_type' WHERE p.post_status = 'publish' AND p.post_type = %s GROUP BY t",
					$default,
					$pt
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$cover[] = array(
					'type'   => $pt,
					'schema' => 'none' === strtolower( $row['t'] ) ? God_Seo_Growth_Report::badge( 'بدون اسکیما', 'bad' ) : $row['t'],
					'count'  => (int) $row['c'],
				);
			}
		}
		$r->table(
			'پوشش اسکیما بر اساس نوع محتوا',
			array(
				'type'   => 'نوع محتوا',
				'schema' => 'اسکیما',
				'count'  => 'تعداد',
			),
			$cover
		);

		// Opportunities: FAQ / HowTo / Video.
		$types = God_Seo_Growth_Data::post_types_sql();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = $wpdb->get_results( "SELECT ID, post_title, post_content, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) ORDER BY post_modified DESC LIMIT 250", ARRAY_A );
		if ( ! empty( $posts ) ) {
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $posts, 'ID' ) ) );
		}
		$opps  = array();
		foreach ( (array) $posts as $p ) {
			$c        = $p['post_content'];
			$suggest  = array();
			$q_heads  = preg_match_all( '/<h[23][^>]*>[^<]*[؟?]\s*<\/h[23]>/u', $c );
			$has_faq  = '' !== trim( (string) get_post_meta( $p['ID'], '_god_seo_faqs', true ) ) && '[]' !== trim( (string) get_post_meta( $p['ID'], '_god_seo_faqs', true ) );
			if ( $q_heads >= 2 && ! $has_faq ) {
				$suggest[] = 'FAQPage (' . $q_heads . ' تیتر پرسشی)';
			}
			if ( preg_match( '/(مرحله|گام)\s*(اول|۱|1|دوم)/u', $c ) && preg_match( '/<ol/i', $c ) ) {
				$suggest[] = 'HowTo';
			}
			if ( preg_match( '/aparat\.com|youtube\.com|youtu\.be|<video/i', $c ) ) {
				$suggest[] = 'VideoObject';
			}
			if ( 'post' === $p['post_type'] && preg_match( '/(بررسی|نقد)\s/u', $p['post_title'] ) && preg_match( '/امتیاز|نمره|★/u', $c ) ) {
				$suggest[] = 'Review';
			}
			if ( $suggest ) {
				$opps[] = array(
					'page'    => God_Seo_Growth_Report::link( $p['post_title'], get_edit_post_link( $p['ID'], 'raw' ) ),
					'suggest' => implode( '، ', $suggest ),
				);
			}
		}
		$r->table(
			'پیشنهاد اسکیما (فرصت‌های Rich Result از دست رفته)',
			array(
				'page'    => 'صفحه',
				'suggest' => 'اسکیمای پیشنهادی',
			),
			array_slice( $opps, 0, 40 ),
			'فرصت اسکیمای جدیدی پیدا نشد.',
			'FAQ را از تب «اسکیما» متاباکس (یا دکمه تولید FAQ با AI) اضافه کنید.'
		);

		// Organization / local completeness.
		$org      = class_exists( 'God_Seo_Local_Seo' ) ? God_Seo_Local_Seo::build_organization_node() : array();
		$checks   = array_merge( $checks, self::validate_schema_nodes( $org ? array( $org ) : array() ) );
		$crumbs   = (int) God_Seo_Helper::get_opt( 'god_seo_options', 'breadcrumbs_enable', 1 );
		$checks[] = God_Seo_Growth_Report::check( $crumbs ? 'pass' : 'warn', 'BreadcrumbList', $crumbs ? 'بردکرامب فعال است.' : 'بردکرامب غیرفعال است.', 'بردکرامب را فعال کنید تا مسیر صفحه در نتایج نمایش داده شود.', array( 'priority' => 'medium' ) );
		$r->checks( 'سلامت اسکیمای پایه', $checks );

		// Live validation of sample pages.
		$samples = array( home_url( '/' ) );
		foreach ( array( 'post', 'product', 'page' ) as $pt ) {
			$latest = get_posts(
				array(
					'post_type'      => $pt,
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( $latest ) {
				$samples[] = get_permalink( $latest[0] );
			}
		}
		$live = array();
		foreach ( $samples as $url ) {
			$res = God_Seo_Growth_Http::fetch( $url, array( 'timeout' => 15 ) );
			$doc = $res['ok'] ? God_Seo_Growth_Http::dom( $res['body'] ) : null;
			if ( ! $doc ) {
				$live[] = array(
					'url'    => $url,
					'types'  => '—',
					'result' => God_Seo_Growth_Report::badge( 'دریافت نشد', 'bad' ),
				);
				continue;
			}
			$ld      = God_Seo_Growth_Http::json_ld( $doc );
			$issues  = array();
			foreach ( self::validate_schema_nodes( $ld['nodes'] ) as $chk ) {
				if ( 'pass' !== $chk['status'] ) {
					$issues[] = $chk['title'] . ': ' . $chk['message'];
				}
			}
			if ( $ld['errors'] ) {
				$issues[] = $ld['errors'] . ' بلوک JSON نامعتبر';
			}
			$live[] = array(
				'url'    => God_Seo_Growth_Report::link( rawurldecode( God_Seo_Growth_Data::url_path( $url ) ), $url ),
				'types'  => $ld['types'] ? implode( '، ', $ld['types'] ) : '—',
				'result' => $issues ? God_Seo_Growth_Report::badge( implode( ' | ', $issues ), 'warn' ) : God_Seo_Growth_Report::badge( 'بدون خطا', 'good' ),
			);
		}
		$r->table(
			'اعتبارسنجی زنده خروجی اسکیما',
			array(
				'url'    => 'صفحه نمونه',
				'types'  => 'انواع شناسایی‌شده',
				'result' => 'نتیجه',
			),
			$live,
			'',
			'برای اعتبارسنجی هر صفحه دلخواه از تب «سئو تک‌صفحه» استفاده کنید. خطاهای اسکیمای محصولات در تب «سئو فروشگاهی» آمده است.'
		);
		$r->score_from_checks();
		return $r->to_array();
	}

	/* ==================================================================
	 * E-E-A-T
	 * ================================================================== */

	/**
	 * Find a published page by slug/title keywords.
	 *
	 * @param array $needles Slugs or title words.
	 * @return int
	 */
	private static function find_page( $needles ) {
		foreach ( $needles as $n ) {
			$p = get_page_by_path( $n );
			if ( $p && 'publish' === $p->post_status ) {
				return (int) $p->ID;
			}
		}
		foreach ( $needles as $n ) {
			$q = get_posts(
				array(
					'post_type'      => 'page',
					'title'          => $n,
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( $q ) {
				return (int) $q[0];
			}
			$q = get_posts(
				array(
					'post_type'      => 'page',
					's'              => $n,
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( $q && false !== mb_strpos( get_the_title( $q[0] ), $n ) ) {
				return (int) $q[0];
			}
		}
		return 0;
	}

	/**
	 * E-E-A-T report.
	 *
	 * @return array
	 */
	public static function report_eeat() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( "\u{2066}E-E-A-T\u{2069} (تجربه، تخصص، اعتبار و اعتماد)", 'سیگنال‌هایی که گوگل و موتورهای هوش مصنوعی برای اعتماد به سایت و نویسندگان شما بررسی می‌کنند.' );
		$c = array();
		$P = function ( $p ) {
			return array( 'priority' => $p );
		};

		$about   = self::find_page( array( 'about', 'about-us', 'درباره-ما', 'درباره ما' ) );
		$contact = self::find_page( array( 'contact', 'contact-us', 'تماس-با-ما', 'تماس با ما' ) );
		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
		$terms   = self::find_page( array( 'terms', 'rules', 'قوانین', 'شرایط', 'قوانین-و-مقررات' ) );
		$c[]     = God_Seo_Growth_Report::check( $about ? 'pass' : 'fail', 'صفحه درباره ما', $about ? 'وجود دارد: ' . get_the_title( $about ) : 'پیدا نشد.', 'داستان برند، تیم، سابقه، مجوزها و دستاوردها را بنویسید.', $P( 'high' ) );
		$c[]     = God_Seo_Growth_Report::check( $contact ? 'pass' : 'fail', 'صفحه تماس با ما', $contact ? 'وجود دارد.' : 'پیدا نشد.', 'آدرس فیزیکی، تلفن ثابت، ایمیل و نقشه را درج کنید.', $P( 'high' ) );
		$c[]     = God_Seo_Growth_Report::check( $privacy && 'publish' === get_post_status( $privacy ) ? 'pass' : 'warn', 'حریم خصوصی', $privacy ? 'تنظیم شده.' : 'صفحه حریم خصوصی تنظیم نشده.', 'از تنظیمات > حریم خصوصی صفحه را منتشر کنید.', $P( 'medium' ) );
		$c[]     = God_Seo_Growth_Report::check( $terms ? 'pass' : 'warn', 'قوانین و شرایط / رویه بازگشت کالا', $terms ? 'وجود دارد.' : 'پیدا نشد.', 'برای فروشگاه: شرایط ارسال، بازگشت و گارانتی شفاف.', $P( 'medium' ) );

		$local = get_option( 'god_seo_local', array() );
		$c[]   = God_Seo_Growth_Report::check( ! empty( $local['enamad_url'] ) ? 'pass' : 'warn', 'نماد اعتماد الکترونیکی (اینماد)', ! empty( $local['enamad_url'] ) ? 'ثبت شده.' : 'لینک اینماد در سئو محلی ثبت نشده.', 'نماد اعتماد سیگنال مهم اعتماد کاربر ایرانی است؛ در فوتر نمایش دهید.', $P( 'medium' ) );
		$same  = 0;
		foreach ( array( 'instagram_url', 'telegram_url', 'aparat_url', 'linkedin_url' ) as $k ) {
			$same += ! empty( $local[ $k ] ) ? 1 : 0;
		}
		$c[] = God_Seo_Growth_Report::check( $same >= 2 ? 'pass' : 'warn', 'پروفایل‌های رسمی برند (sameAs)', $same . ' پروفایل اجتماعی ثبت شده.', 'شبکه‌های اجتماعی رسمی را در سئو محلی ثبت کنید تا در گراف دانش متصل شوند.', $P( 'medium' ) );

		// Authors.
		$authors = $wpdb->get_results( "SELECT post_author a, COUNT(*) c FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'post' GROUP BY post_author ORDER BY c DESC LIMIT 20", ARRAY_A ); // phpcs:ignore
		$rows    = array();
		$weak    = 0;
		foreach ( (array) $authors as $a ) {
			$u = get_userdata( (int) $a['a'] );
			if ( ! $u ) {
				continue;
			}
			$bio    = (string) get_user_meta( $u->ID, 'description', true );
			$social = (string) $u->user_url;
			$issues = array();
			if ( mb_strlen( $bio ) < 80 ) {
				$issues[] = 'بیوگرافی کوتاه/خالی';
			}
			if ( '' === $social ) {
				$issues[] = 'بدون وب‌سایت/پروفایل';
			}
			if ( in_array( strtolower( $u->display_name ), array( 'admin', 'administrator', 'مدیر' ), true ) ) {
				$issues[] = 'نام نمایشی عمومی (admin)';
			}
			if ( $issues ) {
				$weak++;
			}
			$rows[] = array(
				'author' => God_Seo_Growth_Report::link( $u->display_name, get_edit_user_link( $u->ID ) ),
				'posts'  => (int) $a['c'],
				'status' => $issues ? God_Seo_Growth_Report::badge( implode( ' • ', $issues ), 'warn' ) : God_Seo_Growth_Report::badge( 'کامل', 'good' ),
			);
		}
		$noindex_author = (int) God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_author', 0 );
		$c[]            = God_Seo_Growth_Report::check( $weak ? 'warn' : 'pass', 'پروفایل نویسندگان', $weak ? $weak . ' نویسنده پروفایل ناقص دارند.' : 'پروفایل نویسندگان کامل است.', 'برای هر نویسنده: نام واقعی، تصویر، بیوگرافی تخصصی ۲-۳ خطی و لینک لینکدین/وب‌سایت.', $P( 'high' ) );
		if ( count( (array) $authors ) > 1 && $noindex_author ) {
			$c[] = God_Seo_Growth_Report::check( 'warn', 'آرشیو نویسندگان noindex است', 'در سایت چندنویسنده، صفحه نویسنده سیگنال تخصص است.', 'noindex آرشیو نویسنده را بردارید و بیوگرافی کامل کنید.', $P( 'medium' ) );
		}

		// Freshness of content.
		$stale = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'post' AND post_modified < %s", gmdate( 'Y-m-d', time() - 540 * DAY_IN_SECONDS ) ) );
		$total = (int) wp_count_posts( 'post' )->publish;
		$c[]   = God_Seo_Growth_Report::check( $total && $stale / $total > 0.4 ? 'warn' : 'pass', 'تازگی محتوا', $stale . ' از ' . $total . ' نوشته بیش از ۱۸ ماه به‌روز نشده‌اند.', 'محتوای پربازدید قدیمی را با داده و تجربه جدید به‌روز کنید (تب «پیشنهاد محتوا»).', $P( 'medium' ) );

		$reviews = 'yes' === get_option( 'woocommerce_enable_reviews', 'no' );
		if ( post_type_exists( 'product' ) ) {
			$c[] = God_Seo_Growth_Report::check( $reviews ? 'pass' : 'warn', 'نظرات و امتیاز محصولات', $reviews ? 'نظرات محصول فعال است.' : 'نظرات محصول غیرفعال است.', 'نظر واقعی مشتریان مهم‌ترین سیگنال Experience برای فروشگاه است.', $P( 'high' ) );
		}

		$r->checks( 'سیگنال‌های سطح سایت', $c );
		$r->table(
			'نویسندگان',
			array(
				'author' => 'نویسنده',
				'posts'  => 'تعداد نوشته',
				'status' => 'وضعیت پروفایل',
			),
			$rows
		);
		$r->note(
			'تقویت E-E-A-T در عمل',
			array(
				'Experience: عکس و ویدیوی واقعی از محصول/پروژه، تجربه شخصی و نتایج تست خودتان.',
				'Expertise: نویسنده متخصص با سابقه مشخص؛ برای محتوای پزشکی/مالی (YMYL) بازبین متخصص.',
				'Authoritativeness: لینک و منشن از رسانه‌های معتبر (تب لینک‌سازی)، حضور در گراف دانش.',
				'Trust: اینماد، آدرس و تلفن واقعی، رویه بازگشت شفاف، HTTPS و نظرات واقعی مشتری.',
			),
			'info'
		);
		$r->score_from_checks();
		return $r->to_array();
	}

	/* ==================================================================
	 * Image SEO & balancing
	 * ================================================================== */

	/**
	 * Image SEO report.
	 *
	 * @return array
	 */
	public static function report_images() {
		global $wpdb;
		$r      = new God_Seo_Growth_Report( 'سئو تصاویر و تعادل محتوا (Image SEO & Balancing)', 'Alt، نام فایل، حجم، ابعاد و فرمت تصاویر + تعادل متن به تصویر در صفحات.' );
		$images = $wpdb->get_results(
			"SELECT p.ID, p.post_title, p.post_parent, p.post_mime_type, m.meta_value alt
			 FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
			 WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' ORDER BY p.ID DESC LIMIT 800",
			ARRAY_A
		);
		$no_alt   = 0;
		$bad_name = 0;
		$heavy    = 0;
		$huge     = 0;
		$legacy   = 0;
		$no_webp  = 0;
		$rows     = array();
		if ( ! empty( $images ) ) {
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $images, 'ID' ) ) );
		}
		foreach ( (array) $images as $img ) {
			$issues = array();
			$file   = get_attached_file( $img['ID'] );
			$size   = ( $file && file_exists( $file ) ) ? filesize( $file ) : 0;
			$meta   = wp_get_attachment_metadata( $img['ID'] );
			$name   = $file ? basename( $file ) : '';
			if ( '' === trim( (string) $img['alt'] ) ) {
				$no_alt++;
				$issues[] = 'بدون Alt';
			}
			if ( preg_match( '/^(img|dsc|image|photo|screenshot|whatsapp|telegram|pxl|wp-image)[\-_ ]?\d|^\d+\.|^[a-f0-9]{16,}/i', $name ) ) {
				$bad_name++;
				$issues[] = 'نام فایل غیرتوصیفی';
			}
			if ( $size > 300 * KB_IN_BYTES ) {
				$heavy++;
				$issues[] = 'حجم ' . God_Seo_Growth_Http::kb( $size );
			}
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && $meta['width'] > 2560 ) {
				$huge++;
				$issues[] = 'عرض ' . (int) $meta['width'] . 'px';
			}
			if ( in_array( $img['post_mime_type'], array( 'image/jpeg', 'image/png' ), true ) ) {
				$legacy++;
				if ( $file && ! file_exists( preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file ) ) && ! file_exists( $file . '.webp' ) ) {
					$no_webp++;
				}
			}
			if ( $issues && count( $rows ) < 60 ) {
				$rows[] = array(
					'image'  => God_Seo_Growth_Report::link( $name ? $name : $img['post_title'], get_edit_post_link( $img['ID'], 'raw' ) ),
					'parent' => $img['post_parent'] ? get_the_title( $img['post_parent'] ) : '—',
					'issues' => implode( ' • ', $issues ),
				);
			}
		}
		$n = count( (array) $images );
		$c = array();
		$c[] = God_Seo_Growth_Report::check( $no_alt / max( 1, $n ) < 0.1 ? 'pass' : 'warn', 'متن جایگزین (Alt)', $no_alt . ' از ' . $n . ' تصویر Alt ندارند.', 'از دکمه «Alt خودکار» (سریع) یا «Alt هوشمند با AI» استفاده کنید.', $no_alt ? array( 'priority' => 'high', 'action' => array( 'label' => 'Alt خودکار (سریع)', 'action' => 'fill_alt' ) ) : array( 'priority' => 'high' ) );
		$c[] = God_Seo_Growth_Report::check( $heavy / max( 1, $n ) < 0.1 ? 'pass' : 'fail', 'حجم تصاویر', $heavy . ' تصویر بالای ۳۰۰KB.', 'قبل از آپلود فشرده کنید؛ بنر حداکثر ۲۰۰KB و تصویر محصول حداکثر ۱۰۰KB.', array( 'priority' => 'very_high', 'tags' => array( 'UI', 'LCP' ) ) );
		$c[] = God_Seo_Growth_Report::check( 0 === $huge ? 'pass' : 'warn', 'ابعاد بیش از حد', $huge . ' تصویر عرض بیش از ۲۵۶۰px دارند.', 'تصاویر را حداکثر ۱۹۲۰px (بنر) و ۱۲۰۰px (محصول) آپلود کنید.', array( 'priority' => 'medium' ) );
		$c[] = God_Seo_Growth_Report::check( $no_webp / max( 1, $n ) < 0.3 ? 'pass' : 'warn', 'فرمت مدرن (WebP/AVIF)', $no_webp . ' تصویر JPG/PNG نسخه WebP ندارند.', 'با افزونه تبدیل WebP یا CDN تصویر، نسخه WebP بسازید (GOD Rocket جایگزینی خودکار را انجام می‌دهد).', array( 'priority' => 'high' ) );
		$c[] = God_Seo_Growth_Report::check( $bad_name / max( 1, $n ) < 0.2 ? 'pass' : 'warn', 'نام فایل توصیفی', $bad_name . ' فایل نام غیرتوصیفی دارند (IMG_1234 و…).', 'قبل از آپلود نام فایل را با کلمه کلیدی (لاتین یا فارسی) بنویسید.', array( 'priority' => 'low' ) );
		$r->kpi( 'تصاویر بررسی‌شده', $n );
		$r->kpi( 'بدون Alt', $no_alt, $no_alt ? 'warn' : 'good' );
		$r->kpi( 'سنگین (>300KB)', $heavy, $heavy ? 'bad' : 'good' );
		$r->kpi( 'بدون WebP', $no_webp, $no_webp ? 'warn' : 'good' );
		$r->checks( 'وضعیت کتابخانه رسانه', $c );
		$r->actions(
			array(
				array(
					'label'   => 'Alt خودکار برای ۱۰۰ تصویر (از عنوان صفحه والد)',
					'action'  => 'fill_alt',
					'primary' => true,
				),
				array(
					'label'  => 'Alt هوشمند با AvalAI (۲۰ تصویر)',
					'action' => 'ai_alt_batch',
					'ai'     => true,
				),
			)
		);
		$r->table(
			'تصاویر مشکل‌دار',
			array(
				'image'  => 'تصویر',
				'parent' => 'متصل به',
				'issues' => 'مشکلات',
			),
			$rows,
			'تصویر مشکل‌داری پیدا نشد.'
		);

		// Balance: text vs images.
		$types   = God_Seo_Growth_Data::post_types_sql();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts   = $wpdb->get_results( "SELECT ID, post_title, post_content, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) ORDER BY post_modified DESC LIMIT 200", ARRAY_A );
		if ( ! empty( $posts ) ) {
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $posts, 'ID' ) ) );
		}
		$balance = array();
		foreach ( (array) $posts as $p ) {
			$words = God_Seo_Helper::word_count( $p['post_content'] );
			$imgs  = preg_match_all( '/<img\s/i', $p['post_content'] ) + ( has_post_thumbnail( $p['ID'] ) ? 1 : 0 );
			$issue = '';
			if ( 0 === $imgs ) {
				$issue = 'بدون تصویر — حداقل یک تصویر شاخص و تصویر توضیحی اضافه کنید.';
			} elseif ( 'product' !== $p['post_type'] && $words > 900 && $imgs < 2 ) {
				$issue = 'متن طولانی با تصویر کم — هر ۳۰۰ تا ۴۰۰ کلمه یک تصویر/جدول/اینفوگرافیک.';
			} elseif ( $words > 0 && $imgs > 1 && $words / $imgs < 60 && 'product' !== $p['post_type'] ) {
				$issue = 'تصویر زیاد با متن کم — توضیح متنی برای هر تصویر اضافه کنید (Thin Content).';
			} elseif ( 'product' === $p['post_type'] && $imgs < 3 ) {
				$issue = 'محصول با کمتر از ۳ تصویر — گالری از زوایای مختلف و تصویر در حال استفاده اضافه کنید.';
			}
			if ( $issue ) {
				$balance[] = array(
					'page'   => God_Seo_Growth_Report::link( $p['post_title'], get_edit_post_link( $p['ID'], 'raw' ) ),
					'words'  => $words,
					'images' => $imgs,
					'advice' => $issue,
				);
			}
		}
		$r->table(
			'تعادل متن و تصویر (Content Balancing)',
			array(
				'page'   => 'صفحه',
				'words'  => 'کلمات',
				'images' => 'تصاویر',
				'advice' => 'پیشنهاد',
			),
			array_slice( $balance, 0, 40 ),
			'تعادل متن و تصویر صفحات مناسب است.'
		);
		$r->score_from_checks();
		return $r->to_array();
	}

	/**
	 * Fill missing alt from parent title + humanized filename.
	 *
	 * @param int $limit Max images.
	 * @return array{ok:bool,message:string}
	 */
	public static function fill_alt( $limit = 100 ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
				 WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND (m.meta_value IS NULL OR m.meta_value = '') ORDER BY p.ID DESC LIMIT %d",
				$wpdb->esc_like( 'image/' ) . '%',
				$limit
			)
		);
		$n = 0;
		foreach ( $ids as $id ) {
			$parent = (int) wp_get_post_parent_id( $id );
			$title  = trim( get_the_title( $id ) );
			if ( preg_match( '/^(img|dsc|image|photo|screenshot)[\-_ ]?\d/i', $title ) || preg_match( '/^[\d\-_ ]+$/', $title ) ) {
				$title = '';
			}
			$alt = $parent ? get_the_title( $parent ) . ( $title ? ' - ' . $title : '' ) : $title;
			$alt = trim( preg_replace( '/[\-_]+/', ' ', $alt ) );
			if ( '' === $alt ) {
				continue;
			}
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( mb_substr( $alt, 0, 120 ) ) );
			$n++;
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => sprintf( 'برای %d تصویر متن Alt ثبت شد.', $n ),
		);
	}

	/* ==================================================================
	 * Content suggestions per section
	 * ================================================================== */

	/**
	 * Content suggestions (products, categories, posts).
	 *
	 * @return array
	 */
	public static function report_content() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'پیشنهاد محتوای سئو برای هر بخش (مخصوصاً محصولات)', 'برای هر محصول، دسته و مقاله مشخص می‌شود چه محتوایی کم است و چه بلوک‌هایی اضافه شود؛ با یک کلیک بریف کامل محتوا را از هوش مصنوعی بگیرید.' );

		// Products.
		$prod_rows = array();
		if ( post_type_exists( 'product' ) ) {
			$products = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 150,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);
			foreach ( $products as $p ) {
				$need   = array();
				$words  = God_Seo_Helper::word_count( $p->post_content );
				$score  = 100;
				if ( $words < 150 ) {
					$need[] = 'توضیحات کامل (' . $words . ' کلمه)';
					$score -= 30;
				}
				if ( God_Seo_Helper::word_count( $p->post_excerpt ) < 15 ) {
					$need[] = 'توضیح کوتاه + ۳ مزیت کلیدی';
					$score -= 10;
				}
				$attrs = get_post_meta( $p->ID, '_product_attributes', true );
				if ( empty( $attrs ) ) {
					$need[] = 'جدول مشخصات فنی';
					$score -= 15;
				}
				if ( '' === (string) get_post_meta( $p->ID, '_product_image_gallery', true ) ) {
					$need[] = 'گالری تصاویر';
					$score -= 10;
				}
				$faqs = trim( (string) get_post_meta( $p->ID, '_god_seo_faqs', true ) );
				if ( '' === $faqs || '[]' === $faqs ) {
					$need[] = 'سوالات متداول خرید';
					$score -= 10;
				}
				if ( ! God_Seo_Growth_Data::focus_keywords( $p->ID ) ) {
					$need[] = 'کلمه کلیدی کانونی';
					$score -= 10;
				}
				if ( 0 === (int) get_post_meta( $p->ID, '_wc_review_count', true ) ) {
					$need[] = 'نظر مشتری (درخواست نظر پس از خرید)';
					$score -= 5;
				}
				if ( '' === (string) get_post_meta( $p->ID, '_god_seo_product_brand', true ) ) {
					$need[] = 'برند';
					$score -= 5;
				}
				if ( ! $need ) {
					continue;
				}
				$prod_rows[] = array(
					'item'  => God_Seo_Growth_Report::link( $p->post_title, get_edit_post_link( $p->ID, 'raw' ) ),
					'score' => God_Seo_Growth_Report::badge( max( 0, $score ), $score >= 70 ? 'good' : ( $score >= 40 ? 'warn' : 'bad' ) ),
					'need'  => implode( ' • ', $need ),
					'_args' => array( 'post_id' => $p->ID ),
					'_s'    => $score,
				);
			}
			usort(
				$prod_rows,
				function ( $a, $b ) {
					return $a['_s'] - $b['_s'];
				}
			);
		}
		$brief_action = array(
			array(
				'label'  => 'بریف محتوا',
				'action' => 'content_brief',
			),
			array(
				'label'  => 'پیش‌نویس با AI',
				'action' => 'ai_content_brief',
				'ai'     => true,
			),
		);
		if ( post_type_exists( 'product' ) ) {
			$r->kpi( 'محصولات نیازمند محتوا', count( $prod_rows ), count( $prod_rows ) ? 'warn' : 'good' );
			$r->table(
				'محصولات: کمبود محتوا و بلوک‌های پیشنهادی',
				array(
					'item'  => 'محصول',
					'score' => 'امتیاز محتوا',
					'need'  => 'بلوک‌های لازم',
				),
				array_slice( $prod_rows, 0, 50 ),
				'همه محصولات محتوای کامل دارند.',
				'ساختار ایده‌آل صفحه محصول: معرفی ۱۵۰+ کلمه‌ای با کلمه کلیدی ← مزایا (لیست) ← جدول مشخصات ← راهنمای انتخاب/سایز ← مقایسه با مدل مشابه ← سوالات متداول (ارسال، گارانتی، اصالت) ← نظرات.',
				$brief_action
			);
		}

		// Categories.
		$cat_rows = array();
		$taxes    = taxonomy_exists( 'product_cat' ) ? array( 'product_cat', 'category' ) : array( 'category' );
		$terms    = get_terms(
			array(
				'taxonomy'   => $taxes,
				'hide_empty' => true,
				'number'     => 120,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$w = God_Seo_Helper::word_count( $t->description );
			if ( $w >= 120 ) {
				continue;
			}
			$link       = get_term_link( $t );
			$cat_rows[] = array(
				'item'  => God_Seo_Growth_Report::link( $t->name, is_wp_error( $link ) ? '' : $link ),
				'count' => (int) $t->count,
				'words' => $w,
				'need'  => 'product_cat' === $t->taxonomy ? 'متن معرفی دسته (بالای محصولات ۵۰ کلمه + پایین ۳۰۰ کلمه)، راهنمای خرید، FAQ، لینک به زیردسته‌ها' : 'متن معرفی، لینک به مقاله ستون (Pillar)، FAQ',
				'_args' => array(
					'term_id' => $t->term_id,
					'tax'     => $t->taxonomy,
				),
			);
		}
		$r->kpi( 'دسته‌های بدون متن کافی', count( $cat_rows ), count( $cat_rows ) ? 'warn' : 'good' );
		$r->table(
			'دسته‌بندی‌ها: متن لندینگ',
			array(
				'item'  => 'دسته',
				'count' => 'تعداد آیتم',
				'words' => 'کلمات فعلی',
				'need'  => 'پیشنهاد',
			),
			array_slice( $cat_rows, 0, 40 ),
			'همه دسته‌ها متن معرفی دارند.',
			'صفحات دسته پرقدرت‌ترین صفحات فروشگاه برای کلمات «خرید X» و «قیمت X» هستند.',
			$brief_action
		);

		// Posts: thin / outdated / no internal links.
		$posts     = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
			)
		);
		$post_rows = array();
		foreach ( $posts as $p ) {
			$need  = array();
			$words = God_Seo_Helper::word_count( $p->post_content );
			if ( $words < 600 ) {
				$need[] = 'گسترش محتوا (' . $words . ' کلمه)';
			}
			if ( strtotime( $p->post_modified_gmt ) < time() - 365 * DAY_IN_SECONDS ) {
				$need[] = 'به‌روزرسانی (قدیمی‌تر از ۱ سال)';
			}
			if ( '' !== (string) get_post_meta( $p->ID, '_god_seo_internal_links', true ) && 0 === (int) get_post_meta( $p->ID, '_god_seo_internal_links', true ) ) {
				$need[] = 'لینک داخلی';
			}
			if ( '' === (string) get_post_meta( $p->ID, '_god_seo_ai_summary', true ) ) {
				$need[] = 'خلاصه AI (GEO)';
			}
			if ( ! preg_match( '/<h[23][^>]*>[^<]*[؟?]/u', $p->post_content ) ) {
				$need[] = 'سوالات کاربران (AEO)';
			}
			if ( count( $need ) < 2 ) {
				continue;
			}
			$post_rows[] = array(
				'item'  => God_Seo_Growth_Report::link( $p->post_title, get_edit_post_link( $p->ID, 'raw' ) ),
				'words' => $words,
				'need'  => implode( ' • ', $need ),
				'_args' => array( 'post_id' => $p->ID ),
			);
		}
		$r->kpi( 'مقالات نیازمند بهبود', count( $post_rows ), count( $post_rows ) ? 'warn' : 'good' );
		$r->table(
			'مقالات: بازنویسی و تقویت',
			array(
				'item'  => 'مقاله',
				'words' => 'کلمات',
				'need'  => 'اقدامات',
			),
			array_slice( $post_rows, 0, 50 ),
			'مقالات در وضعیت خوبی هستند.',
			'',
			$brief_action
		);
		return $r->to_array();
	}

	/**
	 * AI content brief for a post/product/term.
	 *
	 * @param array $args post_id or term_id+tax.
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function ai_brief( $args ) {
		$ctx = God_Seo_Growth_Data::settings();
		if ( ! empty( $args['term_id'] ) ) {
			$tax  = isset( $args['tax'] ) ? sanitize_key( (string) $args['tax'] ) : '';
			$term = $tax ? get_term( (int) $args['term_id'], $tax ) : null;
			if ( ! $term || is_wp_error( $term ) ) {
				return array( 'ok' => false, 'message' => 'دسته پیدا نشد.', 'output' => '' );
			}
			$prompt = "برای صفحه دسته‌بندی «{$term->name}» ({$term->count} آیتم) در یک سایت ایرانی یک بریف محتوای سئو بنویس:\n" .
				"۱) عنوان سئو و متای پیشنهادی ۲) متن کوتاه بالای محصولات (۵۰ کلمه) ۳) ساختار H2/H3 متن پایین صفحه (۳۰۰-۵۰۰ کلمه) شامل راهنمای خرید ۴) ۶ سوال متداول با پاسخ کوتاه ۵) کلمات کلیدی مرتبط و long-tail ۶) پیشنهاد لینک داخلی.";
		} else {
			$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
			$post    = $post_id ? get_post( $post_id ) : null;
			if ( ! $post ) {
				return array( 'ok' => false, 'message' => 'محتوا پیدا نشد.', 'output' => '' );
			}
			$kws   = God_Seo_Growth_Data::focus_keywords( $post->ID );
			$plain = mb_substr( trim( wp_strip_all_tags( $post->post_content ) ), 0, 1200 );
			if ( 'product' === $post->post_type ) {
				$price  = get_post_meta( $post->ID, '_price', true );
				$prompt = "برای صفحه محصول «{$post->post_title}» (قیمت: {$price}، کلمه کلیدی: " . ( $kws ? $kws[0] : 'تعیین کن' ) . ") یک بریف و پیش‌نویس محتوای سئو بنویس:\n" .
					"۱) عنوان سئو (زیر ۶۰ کاراکتر) و متای توضیحات ۲) توضیح کوتاه با ۳ مزیت ۳) معرفی کامل ۲۰۰-۳۰۰ کلمه‌ای (پاسخ به نیاز خریدار، کاربرد، برای چه کسی مناسب است) ۴) جدول مشخصات فنی پیشنهادی (فقط سرفصل‌ها، اطلاعات نادرست نساز) ۵) مزایا و معایب ۶) ۵ سوال متداول خرید (ارسال، گارانتی، اصالت، نگهداری) ۷) پیشنهاد عنوان مقاله پشتیبان برای لینک داخلی.\n" .
					"متن فعلی: {$plain}";
			} else {
				$prompt = "برای بازنویسی و تقویت مقاله «{$post->post_title}» (کلمه کلیدی: " . ( $kws ? $kws[0] : 'تعیین کن' ) . ") یک بریف سئو و GEO بنویس:\n" .
					"۱) نیت جستجو و مخاطب ۲) عنوان و متای جدید ۳) ساختار کامل H2/H3 با بخش‌های جاافتاده ۴) ۵ سوال کاربران با پاسخ مستقیم ۴۰-۶۰ کلمه‌ای ۵) داده/آمار و منابعی که باید اضافه شود ۶) خلاصه ۲ جمله‌ای برای AI Summary ۷) پیشنهاد لینک داخلی و اسکیما.\n" .
					"متن فعلی: {$plain}";
			}
		}
		if ( ! empty( $ctx['content_ai_context'] ) ) {
			$prompt .= "\nزمینه کسب‌وکار: " . $ctx['content_ai_context'];
		}
		$resp = God_Seo_Growth_Ai::ask( 'content_brief', $prompt );
		return array(
			'ok'      => $resp['success'],
			'message' => $resp['success'] ? 'بریف محتوا آماده شد' . ( $resp['cached'] ? ' (از کش).' : '.' ) : $resp['error'],
			'output'  => $resp['content'],
		);
	}

	/**
	 * Rule-based content brief (no AI) built from site data.
	 *
	 * @param array $args post_id or term_id+tax.
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function rule_brief( $args ) {
		$lines = array();
		if ( ! empty( $args['term_id'] ) ) {
			$tax  = isset( $args['tax'] ) ? sanitize_key( (string) $args['tax'] ) : '';
			$term = $tax ? get_term( (int) $args['term_id'], $tax ) : null;
			if ( ! $term || is_wp_error( $term ) ) {
				return array( 'ok' => false, 'message' => 'دسته پیدا نشد.', 'output' => '' );
			}
			$n       = $term->name;
			$jy      = God_Seo_Helper::get_jalali_now( true );
			if ( in_array( $term->taxonomy, array( 'category', 'post_tag' ), true ) ) {
				$lines[] = '■ عنوان سئو: ' . $n . ': آموزش‌ها، راهنماها و مقالات ' . $jy['year'];
				$lines[] = '■ متا: همه چیز درباره ' . $n . '؛ ' . $term->count . ' مقاله از مبتدی تا حرفه‌ای همراه با پاسخ سوالات رایج.';
			} else {
				$lines[] = '■ عنوان سئو: خرید ' . $n . ' | قیمت روز ' . $jy['year'] . ' + ارسال سریع';
				$lines[] = '■ متا: خرید اینترنتی ' . $n . ' با ضمانت اصالت، مقایسه قیمت و مشخصات ' . $term->count . ' مدل؛ راهنمای انتخاب و ارسال سریع به سراسر ایران.';
			}
			$lines[] = '';
			$lines[] = '■ متن کوتاه بالای محصولات (۴۰-۶۰ کلمه): معرفی دسته، تنوع مدل‌ها، مزیت خرید از شما (اصالت/گارانتی/ارسال).';
			$lines[] = '■ ساختار متن پایین صفحه (۳۰۰-۵۰۰ کلمه):';
			foreach ( array( 'راهنمای خرید ' . $n . ': به چه نکاتی توجه کنیم؟', 'انواع ' . $n . ' و کاربرد هر کدام', 'مقایسه برندهای محبوب ' . $n, 'قیمت ' . $n . ' به چه عواملی بستگی دارد؟', 'نکات نگهداری و افزایش عمر ' . $n ) as $h ) {
				$lines[] = '   H2: ' . $h;
			}
			$lines[] = '■ سوالات متداول (FAQ با اسکیما):';
			foreach ( array( 'قیمت ' . $n . ' چقدر است؟', 'بهترین برند ' . $n . ' کدام است؟', 'چطور ' . $n . ' اصل را تشخیص دهیم؟', 'شرایط ارسال و مرجوعی ' . $n . ' چیست؟', $n . ' گارانتی دارد؟' ) as $q ) {
				$lines[] = '   - ' . $q;
			}
			$children = get_terms( array( 'taxonomy' => $term->taxonomy, 'parent' => $term->term_id, 'hide_empty' => true, 'fields' => 'names', 'number' => 8 ) );
			if ( is_array( $children ) && $children ) {
				$lines[] = '■ لینک داخلی به زیردسته‌ها: ' . implode( '، ', $children );
			}
			$lines[] = '■ لینک به مقاله ستون: «راهنمای جامع خرید ' . $n . '» (اگر ندارید، بسازید).';
		} else {
			$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
			$post    = $post_id ? get_post( $post_id ) : null;
			if ( ! $post ) {
				return array( 'ok' => false, 'message' => 'محتوا پیدا نشد.', 'output' => '' );
			}
			$kws = God_Seo_Growth_Data::focus_keywords( $post->ID );
			$kw  = $kws ? $kws[0] : $post->post_title;
			if ( 'product' === $post->post_type ) {
				$cats    = wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) );
				$lines[] = '■ کلمه کلیدی: ' . $kw . ' | عبارات مرتبط: خرید ' . $kw . '، قیمت ' . $kw . '، مشخصات ' . $kw . '، ' . $kw . ' اصل';
				$lines[] = '■ عنوان سئو: خرید ' . $kw . ' | قیمت و مشخصات + ضمانت اصالت';
				$lines[] = '■ توضیح کوتاه: ۳ مزیت کلیدی به‌صورت لیست + یک جمله درباره گارانتی/ارسال.';
				$lines[] = '■ ساختار توضیحات (۲۰۰-۴۰۰ کلمه):';
				foreach ( array( 'معرفی ' . $kw . ' (برای چه کسی مناسب است؟)', 'ویژگی‌ها و مزایای کلیدی', 'مشخصات فنی (جدول — از مشخصات واقعی ویژگی‌های محصول)', 'مقایسه با مدل‌های مشابه', 'نحوه استفاده و نگهداری', 'نکات قبل از خرید ' . $kw ) as $h ) {
					$lines[] = '   H2: ' . $h;
				}
				$lines[] = '■ FAQ خرید: ' . $kw . ' اصل است؟ | گارانتی دارد؟ | زمان ارسال چقدر است؟ | امکان مرجوعی هست؟ | تفاوتش با مدل قبلی چیست؟';
				$lines[] = '■ تصاویر: حداقل ۴ تصویر (زاویه‌های مختلف، در حال استفاده، جعبه/لوازم) با Alt توصیفی.';
				if ( is_array( $cats ) && $cats ) {
					$lines[] = '■ لینک داخلی: به دسته «' . $cats[0] . '» و یک مقاله راهنمای خرید مرتبط.';
				}
			} else {
				$lines[] = '■ کلمه کلیدی: ' . $kw;
				$lines[] = '■ خلاصه ابتدای مقاله (AI Summary/GEO): ۲ جمله که مستقیم به سوال اصلی پاسخ دهد.';
				$lines[] = '■ ساختار پیشنهادی:';
				foreach ( array( $kw . ' چیست؟ (پاسخ ۴۰-۶۰ کلمه‌ای)', 'چرا ' . $kw . ' مهم است؟', 'مراحل / روش‌ها (لیست شماره‌دار)', 'مقایسه گزینه‌ها (جدول)', 'اشتباهات رایج', 'سوالات متداول' ) as $h ) {
					$lines[] = '   H2: ' . $h;
				}
				$lines[] = '■ داده: حداقل ۲ آمار یا عدد مشخص با ذکر منبع معتبر.';
				$lines[] = '■ تازه‌سازی: تاریخ به‌روزرسانی، مثال‌های امسال و حذف اطلاعات قدیمی.';
			}
			$related = get_posts(
				array(
					's'              => $kw,
					'post_type'      => God_Seo_Growth_Data::post_types(),
					'posts_per_page' => 4,
					'post__not_in'   => array( $post->ID ),
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( $related ) {
				$lines[] = '■ لینک داخلی پیشنهادی (از محتوای موجود): ' . implode( ' | ', array_map( 'get_the_title', $related ) );
			}
		}
		return array(
			'ok'      => true,
			'message' => 'بریف قانون‌محور آماده شد (بدون AI).',
			'output'  => implode( "\n", $lines ),
		);
	}

	/**
	 * Rule-based topical map (no AI): pillars = top categories × intent patterns.
	 *
	 * @param array $args niche, goal, context.
	 * @return array{ok:bool,message:string}
	 */
	public static function rule_strategy( $args ) {
		$niche   = sanitize_text_field( isset( $args['niche'] ) ? $args['niche'] : '' );
		$goal    = sanitize_key( isset( $args['goal'] ) ? $args['goal'] : 'traffic' );
		$context = sanitize_textarea_field( isset( $args['context'] ) ? $args['context'] : '' );
		if ( '' !== $context ) {
			God_Seo_Growth_Data::save_settings( array( 'content_ai_context' => $context ) );
		}
		$pillars = get_terms(
			array(
				'taxonomy'   => taxonomy_exists( 'product_cat' ) ? 'product_cat' : 'category',
				'hide_empty' => true,
				'number'     => 4,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'parent'     => 0,
				'fields'     => 'names',
			)
		);
		$pillars = array_values( array_filter( is_array( $pillars ) ? $pillars : array(), function ( $n ) {
			return ! in_array( $n, array( 'Uncategorized', 'بدون دسته‌بندی', 'دسته‌بندی نشده' ), true );
		} ) );
		if ( ! $pillars && '' !== $niche ) {
			$pillars = array( $niche );
		}
		if ( ! $pillars ) {
			return array( 'ok' => false, 'message' => 'حوزه را وارد کنید یا ابتدا دسته‌بندی بسازید.' );
		}
		$sales    = in_array( $goal, array( 'sales', 'local' ), true );
		$patterns = $sales ? array(
			array( 'راهنمای جامع خرید %s', 'تجاری', 'مقاله ستون' ),
			array( 'بهترین %s ' . God_Seo_Helper::get_jalali_now( true )['year'] . ' (مقایسه و قیمت)', 'تجاری', 'راهنمای خرید' ),
			array( 'قیمت %s و عوامل موثر بر آن', 'خرید', 'مقاله خوشه' ),
			array( 'تشخیص %s اصل از تقلبی', 'اطلاعاتی', 'مقاله خوشه' ),
			array( 'مقایسه برندهای %s', 'تجاری', 'مقایسه' ),
			array( 'نگهداری و افزایش عمر %s', 'اطلاعاتی', 'مقاله خوشه' ),
		) : array(
			array( '%s چیست؟ راهنمای کامل', 'اطلاعاتی', 'مقاله ستون' ),
			array( 'آموزش %s قدم به قدم', 'اطلاعاتی', 'مقاله خوشه' ),
			array( 'اشتباهات رایج در %s', 'اطلاعاتی', 'مقاله خوشه' ),
			array( 'بهترین ابزارها و منابع %s', 'تجاری', 'راهنمای خرید' ),
			array( 'سوالات متداول درباره %s', 'اطلاعاتی', 'FAQ' ),
			array( '%s برای مبتدیان', 'اطلاعاتی', 'مقاله خوشه' ),
		);
		if ( 'local' === $goal ) {
			$patterns[] = array( '%s در ' . ( ! empty( get_option( 'god_seo_local', array() )['city'] ) ? get_option( 'god_seo_local' )['city'] : 'تهران' ), 'محلی', 'لندینگ محلی' );
		}
		$items = array();
		foreach ( $patterns as $pat ) {
			foreach ( $pillars as $p ) {
				$items[] = array( sprintf( $pat[0], $p ), $p, $pat[1], $pat[2] );
			}
		}
		$rows = array();
		foreach ( array_slice( $items, 0, 24 ) as $i => $it ) {
			$match  = get_posts(
				array(
					's'              => $it[0],
					'post_type'      => God_Seo_Growth_Data::post_types(),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$rows[] = array(
				'week'    => (int) floor( $i / 2 ) + 1,
				'pillar'  => $it[1],
				'title'   => $it[0],
				'keyword' => trim( preg_replace( '/[؟?:(].*$/u', '', $it[0] ) ),
				'intent'  => $it[2],
				'type'    => $it[3],
				'map'     => $match ? God_Seo_Growth_Report::link( 'موجود: ' . get_the_title( $match[0] ), get_edit_post_link( $match[0], 'raw' ) ) : God_Seo_Growth_Report::badge( 'جدید', 'good' ),
			);
		}
		update_option( 'god_seo_growth_ai_strategy', array( 'niche' => $niche, 'goal' => $goal, 'rows' => $rows, 'time' => time() ), false );
		return array(
			'ok'      => true,
			'message' => count( $rows ) . ' محتوا در نقشه موضوعی ثبت شد (قانون‌محور، بدون AI).',
		);
	}

	/* ==================================================================
	 * AI content strategy
	 * ================================================================== */

	/**
	 * AI content strategy report.
	 *
	 * @return array
	 */
	public static function report_ai_strategy() {
		$r    = new God_Seo_Growth_Report( 'استراتژی محتوای سئو (قانون‌محور + لایه AI)', 'نقشه موضوعی (Topical Map)، خوشه‌های محتوا و تقویم انتشار — بر اساس دسته‌ها، محصولات و هدف کسب‌وکار شما. بدون AI از الگوهای نیت جستجو ساخته می‌شود؛ AI در صورت فعال بودن خوشه‌بندی عمیق‌تری می‌دهد.' );
		$s    = God_Seo_Growth_Data::settings();
		$last = get_option( 'god_seo_growth_ai_strategy', array() );
		$r->form(
			'تولید نقشه موضوعی و تقویم محتوا',
			'ai_strategy',
			array(
				array(
					'name'        => 'niche',
					'label'       => 'حوزه / محصول اصلی',
					'type'        => 'text',
					'value'       => isset( $last['niche'] ) ? $last['niche'] : '',
					'placeholder' => 'مثال: فروشگاه لوازم آرایشی ارگانیک',
				),
				array(
					'name'        => 'goal',
					'label'       => 'هدف',
					'type'        => 'select',
					'options'     => array(
						'sales'     => 'افزایش فروش محصولات',
						'traffic'   => 'افزایش ترافیک ارگانیک',
						'authority' => 'اعتبار موضوعی و دیده‌شدن در AI',
						'local'     => 'جذب مشتری محلی',
					),
				),
				array(
					'name'        => 'context',
					'label'       => 'زمینه کسب‌وکار، مخاطب و مزیت رقابتی (ذخیره می‌شود و در همه ابزارهای AI استفاده می‌شود)',
					'type'        => 'textarea',
					'value'       => $s['content_ai_context'],
				),
				array(
					'name'    => 'mode',
					'label'   => 'روش',
					'type'    => 'select',
					'options' => God_Seo_Growth_Ai::enabled() ? array(
						'rules' => 'قانون‌محور (بدون AI، رایگان)',
						'ai'    => 'هوش مصنوعی (لایه عمیق‌تر)',
					) : array( 'rules' => 'قانون‌محور (بدون AI، رایگان)' ),
				),
			),
			'ساخت استراتژی',
			''
		);
		if ( ! empty( $last['rows'] ) ) {
			$r->table(
				'نقشه موضوعی و تقویم ۱۲ هفته‌ای',
				array(
					'week'    => 'هفته',
					'pillar'  => 'ستون (Pillar)',
					'title'   => 'عنوان محتوا',
					'keyword' => 'کلمه کلیدی',
					'intent'  => 'نیت',
					'type'    => 'نوع',
					'map'     => 'نگاشت',
				),
				$last['rows'],
				'',
				'ساخته شده در ' . wp_date( 'Y-m-d H:i', $last['time'] )
			);
		}
		$r->note(
			'اصول استفاده درست از هوش مصنوعی در محتوای سئو',
			array(
				'AI برای تحقیق، بریف، ساختار و پیش‌نویس؛ انسان متخصص برای تجربه واقعی، داده اختصاصی، ویرایش نهایی و تایید اطلاعات.',
				'از تولید انبوه صفحات کم‌ارزش (Scaled Content Abuse) پرهیز کنید؛ هر صفحه باید اطلاعات منحصربه‌فرد داشته باشد.',
				'اطلاعات فنی محصول (ابعاد، گارانتی، قیمت) را هرگز بدون بررسی از خروجی AI منتشر نکنید.',
				'ساختار GEO: پاسخ مستقیم زیر هر سوال، جدول مقایسه، آمار با منبع و خلاصه ۲ جمله‌ای در ابتدای مقاله.',
				'هر محتوای جدید: حداقل ۳ لینک داخلی به صفحه ستون و محصولات مرتبط + یک لینک از یک صفحه پربازدید به آن.',
			),
			'good'
		);
		return $r->to_array();
	}

	/**
	 * Generate topical map via AI.
	 *
	 * @param array $args niche, goal, context.
	 * @return array{ok:bool,message:string}
	 */
	public static function ai_strategy( $args ) {
		if ( empty( $args['mode'] ) || 'ai' !== $args['mode'] || ! God_Seo_Growth_Ai::enabled() ) {
			return self::rule_strategy( $args );
		}
		$niche   = sanitize_text_field( isset( $args['niche'] ) ? $args['niche'] : '' );
		$goal    = sanitize_key( isset( $args['goal'] ) ? $args['goal'] : 'traffic' );
		$context = sanitize_textarea_field( isset( $args['context'] ) ? $args['context'] : '' );
		if ( '' !== $context ) {
			God_Seo_Growth_Data::save_settings( array( 'content_ai_context' => $context ) );
		}
		$cats = get_terms(
			array(
				'taxonomy'   => taxonomy_exists( 'product_cat' ) ? array( 'product_cat', 'category' ) : array( 'category' ),
				'hide_empty' => true,
				'number'     => 15,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'fields'     => 'names',
			)
		);
		$titles = get_posts(
			array(
				'post_type'      => God_Seo_Growth_Data::post_types(),
				'posts_per_page' => 40,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$titles = array_map( 'get_the_title', $titles );
		$resp   = God_Seo_Growth_Ai::ask(
			'topical_map',
			"حوزه: {$niche}\nهدف: {$goal}\nزمینه: {$context}\nدسته‌های موجود سایت: " . implode( '، ', is_array( $cats ) ? $cats : array() ) . "\nبرخی محتوای موجود: " . implode( ' | ', array_slice( $titles, 0, 40 ) ) . "\n\n" .
			'یک نقشه موضوعی (Topical Map) برای بازار ایران طراحی کن: ۳ تا ۴ ستون (Pillar) و برای هر کدام خوشه‌های محتوا، جمعاً ۲۴ محتوا برای تقویم ۱۲ هفته‌ای (هفته‌ای ۲ محتوا، از مهم‌ترین شروع کن). محتوای تکراری با محتوای موجود پیشنهاد نده. ' .
			'خروجی فقط JSON: {"items":[{"week":1,"pillar":"","title":"","keyword":"","intent":"اطلاعاتی|تجاری|خرید|محلی","type":"مقاله ستون|مقاله خوشه|راهنمای خرید|مقایسه|لندینگ دسته|FAQ"}]}',
			true
		);
		if ( ! $resp['success'] || empty( $resp['data']['items'] ) ) {
			return array(
				'ok'      => false,
				'message' => $resp['error'] ? $resp['error'] : 'پاسخ AI قابل پردازش نبود؛ دوباره تلاش کنید.',
			);
		}
		$rows = array();
		foreach ( $resp['data']['items'] as $it ) {
			$kw    = isset( $it['keyword'] ) ? sanitize_text_field( $it['keyword'] ) : '';
			$match = $kw ? get_posts(
				array(
					's'              => $kw,
					'post_type'      => God_Seo_Growth_Data::post_types(),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			) : array();
			$rows[] = array(
				'week'    => isset( $it['week'] ) ? (int) $it['week'] : '',
				'pillar'  => isset( $it['pillar'] ) ? sanitize_text_field( $it['pillar'] ) : '',
				'title'   => isset( $it['title'] ) ? sanitize_text_field( $it['title'] ) : '',
				'keyword' => $kw,
				'intent'  => isset( $it['intent'] ) ? sanitize_text_field( $it['intent'] ) : '',
				'type'    => isset( $it['type'] ) ? sanitize_text_field( $it['type'] ) : '',
				'map'     => $match ? God_Seo_Growth_Report::link( 'موجود: ' . get_the_title( $match[0] ), get_edit_post_link( $match[0], 'raw' ) ) : God_Seo_Growth_Report::badge( 'جدید', 'good' ),
			);
		}
		update_option(
			'god_seo_growth_ai_strategy',
			array(
				'niche' => $niche,
				'goal'  => $goal,
				'rows'  => $rows,
				'time'  => time(),
			),
			false
		);
		return array(
			'ok'      => true,
			'message' => count( $rows ) . ' محتوا در نقشه موضوعی ثبت شد.',
		);
	}

	/* ==================================================================
	 * GEO / AEO / AI search visibility
	 * ================================================================== */

	/**
	 * GEO/AEO dashboard.
	 *
	 * @return array
	 */
	public static function report_geo() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'داشبورد GEO / AEO و دیده‌شدن در جستجوی هوش مصنوعی', 'ترافیک واقعی از ChatGPT، Perplexity، Gemini و Copilot + نتایج پایش برند در پاسخ‌های AI + آمادگی محتوای شما برای نقل‌شدن در پاسخ‌ها.' );

		// 1. Real AI referral traffic.
		$ai_rows = array();
		$ai_tot  = 0;
		if ( God_Seo_Growth_Data::table_ready( 'god_seo_traffic' ) ) {
			$since   = gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS );
			$by_src  = $wpdb->get_results( $wpdb->prepare( "SELECT source, SUM(entries) e FROM {$wpdb->prefix}god_seo_traffic WHERE channel = 'ai' AND day >= %s GROUP BY source ORDER BY e DESC", $since ), ARRAY_A );
			$bars    = array();
			foreach ( (array) $by_src as $row ) {
				$ai_tot += (int) $row['e'];
				$src     = trim( (string) $row['source'] );
				$bars[]  = array(
					'label' => '' !== $src ? $src : 'سایر موتورهای هوش مصنوعی',
					'value' => (int) $row['e'],
					'tone'  => 'brand',
				);
			}
			$organic = God_Seo_Growth_Tracker::channel_totals( $since, current_time( 'Y-m-d' ) );
			$org_e   = isset( $organic['organic'] ) ? $organic['organic']['entries'] : 0;
			$r->kpi( 'ورودی از AI (۲۸ روز)', $ai_tot, 'brand' );
			$r->kpi( 'نسبت AI به جستجوی ارگانیک', $org_e ? round( $ai_tot / $org_e * 100, 1 ) . '%' : '—', 'neutral' );
			$r->bars( 'ورودی به تفکیک موتور هوش مصنوعی', $bars, 'ورودی', empty( $bars ) ? 'هنوز ورودی از موتورهای AI ثبت نشده است.' : '' );
			$pages = $wpdb->get_results( $wpdb->prepare( "SELECT path, MAX(post_id) post_id, SUM(entries) e FROM {$wpdb->prefix}god_seo_traffic WHERE channel = 'ai' AND day >= %s GROUP BY path ORDER BY e DESC LIMIT 15", $since ), ARRAY_A );
			foreach ( (array) $pages as $p ) {
				$ai_rows[] = array(
					'page'    => God_Seo_Growth_Report::link( $p['post_id'] ? get_the_title( $p['post_id'] ) : rawurldecode( $p['path'] ), home_url( $p['path'] ) ),
					'entries' => (int) $p['e'],
				);
			}
			$r->table(
				'صفحاتی که هوش مصنوعی به آن‌ها ارجاع داده',
				array(
					'page'    => 'صفحه',
					'entries' => 'ورودی',
				),
				$ai_rows,
				'هنوز داده‌ای ثبت نشده.',
				'این صفحات «منبع مورد اعتماد» AI هستند؛ تازه نگه دارید و از آن‌ها به محصولات لینک دهید.'
			);
		}

		// 2. Brand visibility scans (excluding simulated runs).
		$t   = $wpdb->prefix . 'god_seo_ai_visibility';
		$sim = '%' . $wpdb->esc_like( 'بر اساس بررسی منابع معتبر فارسی در حوزه' ) . '%';
		if ( God_Seo_Growth_Data::table_ready( 'god_seo_ai_visibility' ) ) {
			$models = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ai_model, COUNT(*) n, AVG(visibility_score) s, AVG(mentioned)*100 m, AVG(cited)*100 c FROM {$t} WHERE response_transcript NOT LIKE %s GROUP BY ai_model ORDER BY n DESC", // phpcs:ignore
					$sim
				),
				ARRAY_A
			);
			$mrows = array();
			$n_all = 0;
			$m_sum = 0;
			foreach ( (array) $models as $m ) {
				$n_all  += (int) $m['n'];
				$m_sum  += (float) $m['m'] * (int) $m['n'];
				$mrows[] = array(
					'model'   => $m['ai_model'],
					'scans'   => (int) $m['n'],
					'score'   => round( (float) $m['s'] ),
					'mention' => round( (float) $m['m'] ) . '%',
					'cite'    => round( (float) $m['c'] ) . '%',
				);
			}
			$r->kpi( 'نرخ منشن برند در پاسخ‌های AI', $n_all ? round( $m_sum / $n_all ) . '%' : '—', 'good', $n_all . ' اسکن واقعی' );

			$weeks = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT YEARWEEK(checked_at) w, MIN(DATE(checked_at)) d, AVG(visibility_score) s FROM {$t} WHERE response_transcript NOT LIKE %s AND checked_at >= %s GROUP BY YEARWEEK(checked_at) ORDER BY w ASC", // phpcs:ignore
					$sim,
					gmdate( 'Y-m-d', time() - 84 * DAY_IN_SECONDS )
				),
				ARRAY_A
			);
			$wbars = array();
			foreach ( (array) $weeks as $w ) {
				$wbars[] = array(
					'label' => 'هفته ' . $w['d'],
					'value' => round( (float) $w['s'] ),
					'tone'  => 'brand',
				);
			}
			$r->bars( 'روند امتیاز دیده‌شدن برند در AI (۱۲ هفته)', $wbars, '/100', empty( $wbars ) ? 'هنوز اسکن واقعی انجام نشده؛ کلید AvalAI را تنظیم و از بخش «دیده شدن در هوش مصنوعی» یا دکمه زیر اسکن کنید.' : '' );
			$r->table(
				'عملکرد به تفکیک مدل هوش مصنوعی',
				array(
					'model'   => 'مدل',
					'scans'   => 'تعداد اسکن',
					'score'   => 'امتیاز',
					'mention' => 'منشن',
					'cite'    => 'استناد',
				),
				$mrows,
				'اسکن واقعی ثبت نشده.'
			);

			$comp  = $wpdb->get_col( $wpdb->prepare( "SELECT competitors_found FROM {$t} WHERE competitors_found <> '' AND response_transcript NOT LIKE %s ORDER BY id DESC LIMIT 300", $sim ) ); // phpcs:ignore
			$share = array();
			foreach ( $comp as $line ) {
				foreach ( array_filter( array_map( 'trim', explode( ',', $line ) ) ) as $name ) {
					$share[ $name ] = isset( $share[ $name ] ) ? $share[ $name ] + 1 : 1;
				}
			}
			arsort( $share );
			$cbars = array();
			foreach ( array_slice( $share, 0, 8, true ) as $name => $cnt ) {
				$cbars[] = array(
					'label' => $name,
					'value' => $cnt,
					'tone'  => 'warn',
				);
			}
			$r->bars( 'سهم صدای رقبا در پاسخ‌های AI', $cbars, 'منشن', empty( $cbars ) ? 'رقبا را در تنظیمات AvalAI (فیلد رقبا) وارد کنید.' : '' );
		}

		// 3. Suggested prompts to track.
		$prompts = array();
		$cats    = get_terms(
			array(
				'taxonomy'   => taxonomy_exists( 'product_cat' ) ? 'product_cat' : 'category',
				'hide_empty' => true,
				'number'     => 5,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		foreach ( is_array( $cats ) ? $cats : array() as $c ) {
			if ( 'uncategorized' === $c->slug || 'بدون-دسته' === urldecode( $c->slug ) ) {
				continue;
			}
			$prompts[] = array( 'prompt' => 'بهترین سایت برای خرید ' . $c->name . ' در ایران کدام است؟', '_args' => array( 'prompt' => 'بهترین سایت برای خرید ' . $c->name . ' در ایران کدام است؟' ) );
			$prompts[] = array( 'prompt' => 'برای انتخاب ' . $c->name . ' به چه نکاتی توجه کنم و از کجا بخرم؟', '_args' => array( 'prompt' => 'برای انتخاب ' . $c->name . ' به چه نکاتی توجه کنم و از کجا بخرم؟' ) );
		}
		$r->table(
			'پرامپت‌های پیشنهادی برای پایش (Prompt Tracking)',
			array( 'prompt' => 'پرامپت' ),
			$prompts,
			'دسته‌ای برای ساخت پرامپت پیدا نشد.',
			'این سوالات شبیه پرسش واقعی مشتریان از ChatGPT است؛ هر هفته پایش کنید.',
			array(
				array(
					'label'  => 'اسکن با AvalAI',
					'action' => 'geo_scan',
					'ai'     => true,
				),
			)
		);

		// 4. Content AI-readiness.
		$types = God_Seo_Growth_Data::post_types_sql();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = $wpdb->get_results( "SELECT ID, post_title, post_content, post_modified_gmt FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) ORDER BY post_modified DESC LIMIT 120", ARRAY_A );
		if ( ! empty( $posts ) ) {
			update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $posts, 'ID' ) ) );
		}
		$sum   = 0;
		$weak  = array();
		foreach ( (array) $posts as $p ) {
			$c     = $p['post_content'];
			$score = 0;
			$miss  = array();
			$q     = preg_match_all( '/<h[23][^>]*>[^<]*([؟?]|چیست|چگونه|چطور)/u', $c );
			if ( $q >= 2 ) {
				$score += 25;
			} else {
				$miss[] = 'تیتر پرسشی';
			}
			if ( preg_match( '/<(ul|ol|table)/i', $c ) ) {
				$score += 15;
			} else {
				$miss[] = 'لیست/جدول';
			}
			$faq = trim( (string) get_post_meta( $p['ID'], '_god_seo_faqs', true ) );
			if ( '' !== $faq && '[]' !== $faq ) {
				$score += 15;
			} else {
				$miss[] = 'FAQ';
			}
			if ( '' !== (string) get_post_meta( $p['ID'], '_god_seo_ai_summary', true ) ) {
				$score += 15;
			} else {
				$miss[] = 'خلاصه AI';
			}
			if ( God_Seo_Helper::word_count( $c ) >= 600 ) {
				$score += 15;
			} else {
				$miss[] = 'عمق محتوا';
			}
			if ( strtotime( $p['post_modified_gmt'] ) > time() - 365 * DAY_IN_SECONDS ) {
				$score += 15;
			} else {
				$miss[] = 'تازگی';
			}
			$sum += $score;
			if ( $score < 60 ) {
				$weak[] = array(
					'page'  => God_Seo_Growth_Report::link( $p['post_title'], get_edit_post_link( $p['ID'], 'raw' ) ),
					'score' => God_Seo_Growth_Report::badge( $score, $score >= 40 ? 'warn' : 'bad' ),
					'miss'  => implode( ' • ', $miss ),
					'_s'    => $score,
				);
			}
		}
		usort(
			$weak,
			function ( $a, $b ) {
				return $a['_s'] - $b['_s'];
			}
		);
		$avg = $posts ? round( $sum / count( $posts ) ) : 0;
		$r->kpi( 'آمادگی محتوا برای AI (میانگین)', $avg . '/100', $avg >= 70 ? 'good' : ( $avg >= 45 ? 'warn' : 'bad' ) );
		$r->table(
			'محتواهای کم‌آماده برای نقل در پاسخ‌های AI',
			array(
				'page'  => 'محتوا',
				'score' => 'امتیاز GEO',
				'miss'  => 'کمبودها',
			),
			array_slice( $weak, 0, 30 ),
			'همه محتواها آمادگی خوبی دارند.',
			'',
			array(),
			'gsg-geo-content'
		);

		// 5. Infrastructure checks.
		$c        = array();
		$llms     = god_seo()->modules->is_active( 'llms-txt' );
		$settings_link = static function ( $tab, $focus, $label ) {
			return array(
				'label' => $label,
				'url'   => add_query_arg( array( 'page' => 'god-seo', 'tab' => $tab, 'focus' => $focus ), admin_url( 'admin.php' ) ) . '#' . $focus,
			);
		};
		$c[] = God_Seo_Growth_Report::check( $llms ? 'pass' : 'fail', 'llms.txt', $llms ? 'فعال: ' . home_url( '/llms.txt' ) : 'غیرفعال', 'ماژول LLMs.txt را فعال کنید.', array(
			'priority' => 'high',
			'link'     => $llms ? $settings_link( 'llms-txt', 'god-seo-card-llms-settings', 'تنظیمات LLMs.txt' ) : $settings_link( 'modules', 'god-seo-module-llms-txt', 'فعال‌سازی ماژول LLMs.txt' ),
		) );
		$policies = God_Seo_Helper::get_opt( 'god_seo_options', 'ai_bots_policy', array() );
		$blocked  = array();
		foreach ( array( 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Google-Extended', 'ClaudeBot', 'GPTBot' ) as $bot ) {
			if ( isset( $policies[ $bot ] ) && 'allow' !== $policies[ $bot ] ) {
				$blocked[] = $bot;
			}
		}
		$c[] = God_Seo_Growth_Report::check( empty( $blocked ) ? 'pass' : 'warn', 'دسترسی ربات‌های جستجوی AI', empty( $blocked ) ? 'ربات‌های جستجوی AI اجازه خزش دارند.' : 'مسدود: ' . implode( '، ', $blocked ), 'حداقل OAI-SearchBot، ChatGPT-User و PerplexityBot را باز بگذارید تا در پاسخ‌ها استناد شوید.', array(
			'priority' => 'very_high',
			'link'     => $settings_link( 'ai-visibility', 'god-seo-card-ai-bots', 'مدیریت دسترسی ربات‌های AI' ),
		) );
		$ai  = god_seo()->ai->get_settings();
		$c[] = God_Seo_Growth_Report::check( ! empty( $ai['competitors'] ) ? 'pass' : 'warn', 'تعریف رقبا برای سهم صدا', ! empty( $ai['competitors'] ) ? 'رقبا: ' . $ai['competitors'] : 'رقبا تعریف نشده‌اند.', 'نام رقبا را در تنظیمات AvalAI وارد کنید.', array(
			'priority' => 'low',
			'link'     => $settings_link( 'content-ai', 'god-seo-card-ai-settings', 'تعریف رقبا در AvalAI' ),
		) );
		$c[] = God_Seo_Growth_Report::check( $avg >= 60 ? 'pass' : 'warn', 'ساختار محتوای قابل نقل (AEO)', 'میانگین آمادگی: ' . $avg . '/100', 'سوال + پاسخ مستقیم، جدول، FAQ و خلاصه AI به محتواها اضافه کنید.', array(
			'priority' => 'high',
			'link'     => array( 'label' => 'بررسی و ویرایش محتواها', 'url' => '#gsg-geo-content' ),
		) );
		$r->checks( 'زیرساخت GEO', $c );
		$r->score_from_checks();
		return $r->to_array();
	}
}
