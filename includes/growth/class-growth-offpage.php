<?php
/**
 * Off-page & local: backlink tracker with live verification, anchor-text
 * profile, outreach assistant, internal link-building summary and Local SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Offpage {

	/**
	 * Link type labels.
	 *
	 * @return array
	 */
	public static function link_types() {
		return array(
			'reportage' => 'رپورتاژ آگهی',
			'guest'     => 'مقاله مهمان',
			'pr'        => 'روابط عمومی دیجیتال / خبر',
			'directory' => 'دایرکتوری / کسب‌وکار محلی',
			'social'    => 'شبکه اجتماعی / انجمن',
			'partner'   => 'همکار / تامین‌کننده',
			'broken'    => 'لینک‌سازی شکسته',
			'mention'   => 'منشن بدون لینک → لینک',
			'other'     => 'سایر',
		);
	}

	/**
	 * Add a backlink row.
	 *
	 * @param array $a Args.
	 * @return array{ok:bool,message:string}
	 */
	public static function add_backlink( $a ) {
		global $wpdb;
		$src = esc_url_raw( isset( $a['source_url'] ) ? trim( $a['source_url'] ) : '' );
		if ( ! $src || ! wp_http_validate_url( $src ) ) {
			return array(
				'ok'      => false,
				'message' => 'آدرس صفحه منبع معتبر نیست.',
			);
		}
		$types = self::link_types();
		$type  = isset( $a['link_type'] ) && isset( $types[ $a['link_type'] ] ) ? $a['link_type'] : 'other';
		$wpdb->insert(
			$wpdb->prefix . 'god_seo_backlinks',
			array(
				'source_url' => $src,
				'target_url' => esc_url_raw( isset( $a['target_url'] ) ? trim( $a['target_url'] ) : '' ),
				'anchor'     => sanitize_text_field( isset( $a['anchor'] ) ? $a['anchor'] : '' ),
				'link_type'  => $type,
				'authority'  => isset( $a['authority'] ) ? max( 0, min( 100, (int) $a['authority'] ) ) : 0,
				'cost'       => isset( $a['cost'] ) ? max( 0, (int) preg_replace( '/\D/', '', God_Seo_Helper::normalize_persian( (string) $a['cost'] ) ) ) : 0,
				'notes'      => sanitize_text_field( isset( $a['notes'] ) ? $a['notes'] : '' ),
				'status'     => 'pending',
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			self::verify( $id );
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => (bool) $id,
			'message' => $id ? 'بک‌لینک ثبت و بررسی شد.' : 'ثبت ناموفق بود.',
		);
	}

	/**
	 * Import backlinks from CSV text: source,target,anchor,type.
	 *
	 * @param string $text CSV.
	 * @return array{ok:bool,message:string}
	 */
	public static function import_backlinks( $text ) {
		$lines = preg_split( '/\r?\n/', trim( (string) $text ) );
		$types = self::link_types();
		$n     = 0;
		foreach ( array_slice( $lines, 0, 1000 ) as $line ) {
			$cells = str_getcsv( $line );
			if ( empty( $cells[0] ) || ! preg_match( '#^https?://#i', trim( $cells[0] ) ) ) {
				continue;
			}
			global $wpdb;
			$wpdb->insert(
				$wpdb->prefix . 'god_seo_backlinks',
				array(
					'source_url' => esc_url_raw( trim( $cells[0] ) ),
					'target_url' => isset( $cells[1] ) ? esc_url_raw( trim( $cells[1] ) ) : '',
					'anchor'     => isset( $cells[2] ) ? sanitize_text_field( $cells[2] ) : '',
					'link_type'  => isset( $cells[3] ) && isset( $types[ trim( $cells[3] ) ] ) ? trim( $cells[3] ) : 'other',
					'status'     => 'pending',
				)
			);
			$n++;
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => $n . ' بک‌لینک وارد شد؛ برای بررسی زنده «بررسی وضعیت لینک‌ها» را بزنید.',
		);
	}

	/**
	 * Verify a backlink is live (and read its anchor / rel).
	 *
	 * @param int $id Row ID.
	 * @return string New status.
	 */
	public static function verify( $id ) {
		global $wpdb;
		$t   = $wpdb->prefix . 'god_seo_backlinks';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return '';
		}
		$res    = God_Seo_Growth_Http::fetch( $row['source_url'], array( 'mobile' => false, 'timeout' => 15 ) );
		$status = 'lost';
		$anchor = $row['anchor'];
		$rel    = $row['rel'];
		$target = $row['target_url'];
		if ( ! $res['ok'] || $res['status'] >= 400 ) {
			$status = 'source_down';
		} else {
			$doc  = God_Seo_Growth_Http::dom( $res['body'] );
			$own  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			if ( $doc ) {
				$has_own = false;
				foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
					$href = $a->getAttribute( 'href' );
					$host = preg_replace( '/^www\./', '', (string) wp_parse_url( $href, PHP_URL_HOST ) );
					if ( $host && strtolower( $host ) === strtolower( $own ) ) {
						$matches_target = ( '' === (string) $row['target_url'] || untrailingslashit( $href ) === untrailingslashit( (string) $row['target_url'] ) );
						if ( $matches_target || ! $has_own ) {
							$has_own = true;
							$status  = $matches_target ? 'live' : 'lost';
							$anchor  = trim( $a->textContent ) ? mb_substr( trim( preg_replace( '/\s+/u', ' ', $a->textContent ) ), 0, 250 ) : ( $a->getElementsByTagName( 'img' )->length ? '[تصویر]' : '' );
							$r       = strtolower( $a->getAttribute( 'rel' ) );
							$rel     = false !== strpos( $r, 'sponsored' ) ? 'sponsored' : ( false !== strpos( $r, 'ugc' ) ? 'ugc' : ( false !== strpos( $r, 'nofollow' ) ? 'nofollow' : 'follow' ) );
							$target  = $target ? $target : $href;
						}
						if ( $matches_target ) {
							break;
						}
					}
				}
			}
		}
		$wpdb->update(
			$t,
			array(
				'status'     => $status,
				'anchor'     => $anchor,
				'rel'        => $rel,
				'target_url' => $target,
				'checked_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id )
		);
		return $status;
	}

	/**
	 * Verify a batch of backlinks (oldest check first).
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function verify_batch() {
		global $wpdb;
		$ids  = $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}god_seo_backlinks ORDER BY (checked_at IS NULL) DESC, checked_at ASC LIMIT 15" ); // phpcs:ignore
		$lost = 0;
		foreach ( $ids as $id ) {
			if ( 'live' !== self::verify( (int) $id ) ) {
				$lost++;
			}
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => sprintf( '%d لینک بررسی شد؛ %d لینک زنده نیست.', count( $ids ), $lost ),
		);
	}

	/**
	 * Classify an anchor.
	 *
	 * @param string $anchor Anchor.
	 * @param string $target Target URL.
	 * @return string branded|exact|partial|generic|naked|image|other
	 */
	public static function anchor_class( $anchor, $target ) {
		$a = God_Seo_Growth_Data::norm( $anchor );
		if ( '' === $a ) {
			return 'other';
		}
		if ( '[تصویر]' === $anchor ) {
			return 'image';
		}
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( preg_match( '#^(https?://|www\.)#', $a ) || ( '' !== $host && false !== mb_strpos( $a, $host ) ) ) {
			return 'naked';
		}
		$s      = God_Seo_Growth_Data::settings();
		$brands = array_filter( array_map( 'trim', preg_split( '/[,\n،]+/u', $s['brand_terms'] . ',' . get_bloginfo( 'name' ) . ',' . strtok( $host, '.' ) ) ) );
		foreach ( $brands as $b ) {
			if ( '' !== $b && false !== mb_strpos( $a, God_Seo_Growth_Data::norm( $b ) ) ) {
				return 'branded';
			}
		}
		if ( preg_match( '/^(اینجا|کلیک کنید|اینجا کلیک کنید|سایت|وب سایت|منبع|لینک|بیشتر|ادامه|click here|here|website|link|source)$/u', $a ) ) {
			return 'generic';
		}
		$pid = $target ? God_Seo_Growth_Data::path_to_post_id( $target ) : 0;
		foreach ( $pid ? God_Seo_Growth_Data::focus_keywords( $pid ) : array() as $kw ) {
			$k = God_Seo_Growth_Data::norm( $kw );
			if ( $k === $a ) {
				return 'exact';
			}
			$kw_words = explode( ' ', $k );
			$common   = array_intersect( $kw_words, explode( ' ', $a ) );
			if ( count( $common ) >= max( 1, ceil( count( $kw_words ) / 2 ) ) ) {
				return 'partial';
			}
		}
		return 'other';
	}

	/**
	 * Link building & off-page report.
	 *
	 * @return array
	 */
	public static function report_links() {
		global $wpdb;
		$r    = new God_Seo_Growth_Report( 'لینک‌سازی و سئو خارجی (Link Building & Off-Page)', 'ثبت و پایش زنده بک‌لینک‌ها (زنده/حذف‌شده، follow/nofollow)، پروفایل انکرتکست، دامنه‌های ارجاع‌دهنده، هزینه رپورتاژها و دستیار Outreach.' );
		$t    = $wpdb->prefix . 'god_seo_backlinks';
		$rows = God_Seo_Growth_Data::table_ready( 'god_seo_backlinks' ) ? $wpdb->get_results( "SELECT * FROM {$t} ORDER BY id DESC LIMIT 500", ARRAY_A ) : array(); // phpcs:ignore

		$live    = 0;
		$lost    = 0;
		$follow  = 0;
		$cost    = 0;
		$domains = array();
		$anchors = array(
			'branded' => 0,
			'exact'   => 0,
			'partial' => 0,
			'generic' => 0,
			'naked'   => 0,
			'image'   => 0,
			'other'   => 0,
		);
		$table   = array();
		$types   = self::link_types();
		$status_fa = array(
			'live'        => array( 'زنده', 'good' ),
			'lost'        => array( 'حذف شده', 'bad' ),
			'source_down' => array( 'صفحه منبع از دسترس خارج', 'bad' ),
			'pending'     => array( 'در انتظار بررسی', 'neutral' ),
		);
		foreach ( (array) $rows as $b ) {
			$cost += (int) $b['cost'];
			if ( 'live' === $b['status'] ) {
				$live++;
				$domains[ preg_replace( '/^www\./', '', (string) wp_parse_url( $b['source_url'], PHP_URL_HOST ) ) ] = true;
				if ( 'follow' === $b['rel'] ) {
					$follow++;
				}
				$anchors[ self::anchor_class( $b['anchor'], $b['target_url'] ) ]++;
			} elseif ( in_array( $b['status'], array( 'lost', 'source_down' ), true ) ) {
				$lost++;
			}
			$st      = isset( $status_fa[ $b['status'] ] ) ? $status_fa[ $b['status'] ] : array( $b['status'], 'neutral' );
			$table[] = array(
				'source' => God_Seo_Growth_Report::link( preg_replace( '/^www\./', '', (string) wp_parse_url( $b['source_url'], PHP_URL_HOST ) ), $b['source_url'] ),
				'target' => $b['target_url'] ? rawurldecode( God_Seo_Growth_Data::url_path( $b['target_url'] ) ) : '—',
				'anchor' => $b['anchor'] ? $b['anchor'] : '—',
				'rel'    => God_Seo_Growth_Report::badge( $b['rel'], 'follow' === $b['rel'] ? 'good' : 'neutral' ),
				'type'   => isset( $types[ $b['link_type'] ] ) ? $types[ $b['link_type'] ] : $b['link_type'],
				'status' => God_Seo_Growth_Report::badge( $st[0], $st[1] ),
				'checked' => $b['checked_at'] ? $b['checked_at'] : '—',
				'_args'  => array( 'id' => (int) $b['id'] ),
			);
		}
		$r->kpi( 'بک‌لینک ثبت‌شده', count( (array) $rows ) );
		$r->kpi( 'زنده', $live, 'good' );
		$r->kpi( 'حذف‌شده / از دسترس خارج', $lost, $lost ? 'bad' : 'good' );
		$r->kpi( 'دامنه ارجاع‌دهنده', count( $domains ), 'brand' );
		$r->kpi( 'نسبت Follow', $live ? round( $follow / $live * 100 ) . '%' : '—' );
		$r->kpi( 'هزینه لینک‌سازی', number_format( $cost ) . ' تومان' );

		$labels = array(
			'branded' => 'برند',
			'exact'   => 'کلمه کلیدی دقیق',
			'partial' => 'بخشی از کلمه کلیدی',
			'generic' => 'عمومی',
			'naked'   => 'آدرس سایت (URL)',
			'image'   => 'تصویر',
			'other'   => 'سایر',
		);
		$bars = array();
		foreach ( $anchors as $k => $v ) {
			if ( $v ) {
				$bars[] = array(
					'label' => $labels[ $k ],
					'value' => $v,
					'tone'  => 'exact' === $k && $live && $v / $live > 0.2 ? 'bad' : 'brand',
				);
			}
		}
		$r->bars( 'پروفایل انکرتکست', $bars, 'لینک', 'پروفایل طبیعی: برند و URL بیش از ۵۰٪، کلمه کلیدی دقیق زیر ۱۰ تا ۱۵٪. انکر دقیق زیاد ریسک پنالتی Penguin دارد.' );

		$r->actions(
			array(
				array(
					'label'   => 'بررسی وضعیت لینک‌ها (۱۵ مورد)',
					'action'  => 'backlinks_verify',
					'primary' => true,
				),
			)
		);
		$r->table(
			'بک‌لینک‌ها',
			array(
				'source'  => 'سایت منبع',
				'target'  => 'صفحه مقصد',
				'anchor'  => 'انکرتکست',
				'rel'     => 'rel',
				'type'    => 'نوع',
				'status'  => 'وضعیت',
				'checked' => 'آخرین بررسی',
			),
			$table,
			'هنوز بک‌لینکی ثبت نشده؛ از فرم زیر اضافه کنید.',
			'',
			array(
				array(
					'label'  => 'بررسی',
					'action' => 'backlink_verify_one',
				),
				array(
					'label'   => 'حذف',
					'action'  => 'backlink_delete',
					'confirm' => 'این بک‌لینک حذف شود؟',
				),
			)
		);

		$type_opts = self::link_types();
		$r->form(
			'افزودن بک‌لینک',
			'backlink_add',
			array(
				array(
					'name'        => 'source_url',
					'label'       => 'آدرس صفحه منبع (جایی که لینک قرار دارد)',
					'type'        => 'text',
					'placeholder' => 'https://example.ir/article',
				),
				array(
					'name'        => 'target_url',
					'label'       => 'صفحه مقصد در سایت شما (اختیاری)',
					'type'        => 'text',
					'placeholder' => home_url( '/' ),
				),
				array(
					'name'    => 'link_type',
					'label'   => 'نوع لینک',
					'type'    => 'select',
					'options' => $type_opts,
				),
				array(
					'name'  => 'authority',
					'label' => 'اعتبار دامنه (DA/DR تخمینی ۰-۱۰۰)',
					'type'  => 'number',
				),
				array(
					'name'  => 'cost',
					'label' => 'هزینه (تومان)',
					'type'  => 'number',
				),
				array(
					'name'  => 'notes',
					'label' => 'یادداشت',
					'type'  => 'text',
				),
			),
			'ثبت و بررسی زنده'
		);
		$r->form(
			'درون‌ریزی دسته‌ای بک‌لینک (CSV)',
			'backlinks_import',
			array(
				array(
					'name'        => 'csv',
					'label'       => 'هر خط: source_url,target_url,anchor,type',
					'type'        => 'textarea',
					'placeholder' => "https://site.ir/post,https://yoursite.ir/product,خرید محصول,reportage",
				),
			),
			'درون‌ریزی'
		);

		// Internal link building summary.
		$orphans = count( God_Seo_Link_Genius::get_orphan_pages() );
		$c       = array();
		$c[]     = God_Seo_Growth_Report::check( 0 === $orphans ? 'pass' : 'warn', 'صفحات یتیم (لینک‌سازی داخلی)', $orphans . ' صفحه بدون لینک داخلی ورودی (حداکثر ۵۰ مورد نمایش).', 'از نابغه لینک (AI Link Genius) و لینک‌دهی خودکار کلمات کلیدی استفاده کنید.', array( 'priority' => 'high', 'link' => array( 'label' => 'باز کردن AI Link Genius', 'url' => admin_url( 'admin.php?page=god-seo-links' ) ) ) );
		$c[]     = God_Seo_Growth_Report::check( $lost ? 'warn' : 'pass', 'پایش لینک‌های از دست رفته', $lost . ' لینک از دست رفته.', 'با صاحب سایت تماس بگیرید یا هزینه رپورتاژ را پیگیری کنید.', array( 'priority' => 'medium' ) );
		$c[]     = God_Seo_Growth_Report::check( count( $domains ) >= 10 ? 'pass' : 'warn', 'تنوع دامنه‌های ارجاع‌دهنده', count( $domains ) . ' دامنه یکتا.', 'تعداد دامنه‌های یکتا مهم‌تر از تعداد لینک است؛ از سایت‌های مرتبط با حوزه خود لینک بگیرید.', array( 'priority' => 'medium' ) );
		$r->checks( 'وضعیت لینک‌سازی', $c );

		$r->form(
			'دستیار Outreach و ایده لینک‌سازی',
			'ai_outreach',
			array(
				array(
					'name'        => 'topic',
					'label'       => 'صفحه/موضوعی که می‌خواهید برایش لینک بگیرید',
					'type'        => 'text',
					'placeholder' => 'مثال: راهنمای خرید هدفون بی‌سیم',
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
			'تولید استراتژی و قالب پیام',
			''
		);
		$r->note(
			'چک‌لیست سئو خارجی (Off-Page) برای بازار ایران',
			array(
				'رپورتاژ آگهی: فقط از سایت‌های هم‌موضوع با ترافیک واقعی؛ لینک‌ها را rel="sponsored" بخواهید و انکر را متنوع کنید.',
				'ثبت در دایرکتوری‌ها و نقشه‌ها: Google Business Profile، نشان، بلد، ترب، ایمالز و دایرکتوری‌های صنفی.',
				'روابط عمومی دیجیتال: انتشار داده و گزارش اختصاصی (مثلاً «گزارش قیمت X در ۱۴۰۵») که رسانه‌ها به آن لینک دهند.',
				'لینک‌سازی شکسته: لینک‌های شکسته سایت‌های هم‌حوزه را پیدا و محتوای جایگزین پیشنهاد دهید.',
				'منشن بدون لینک: از پایش برند (GEO) سایت‌هایی که نام شما را بدون لینک آورده‌اند پیدا و درخواست لینک کنید.',
				'شبکه‌های اجتماعی (اینستاگرام، تلگرام، آپارات، لینکدین) را در اسکیمای sameAs ثبت کنید تا موجودیت برند تقویت شود.',
			),
			'info'
		);
		return $r->to_array();
	}

	/**
	 * AI outreach plan.
	 *
	 * @param string $topic Topic.
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function ai_outreach( $topic, $mode = 'rules' ) {
		$topic = sanitize_text_field( $topic );
		if ( 'ai' !== $mode || ! God_Seo_Growth_Ai::enabled() ) {
			return self::rule_outreach( $topic );
		}
		$resp  = God_Seo_Growth_Ai::ask(
			'outreach',
			"برای دریافت بک‌لینک به صفحه/موضوع «{$topic}» از سایت " . home_url() . " در بازار ایران:\n" .
			'۱) ۸ نوع سایت هدف برای لینک‌سازی (با مثال نوع سایت، نه نام جعلی) ۲) ۵ ایده محتوای لینک‌خور (Linkable Asset) ۳) یک قالب پیام کوتاه و محترمانه فارسی برای درخواست همکاری/مقاله مهمان ۴) ۳ عنوان پیشنهادی رپورتاژ با انکرتکست‌های متنوع (برند، URL، بخشی از کلمه کلیدی) ۵) نکات ریسک (لینک‌های اسپم و PBN).'
		);
		return array(
			'ok'      => $resp['success'],
			'message' => $resp['success'] ? 'استراتژی آماده شد.' : $resp['error'],
			'output'  => $resp['content'],
		);
	}

	/**
	 * Rule-based outreach plan (no AI).
	 *
	 * @param string $topic Topic.
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function rule_outreach( $topic ) {
		$site  = get_bloginfo( 'name' );
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$topic = '' !== $topic ? $topic : 'محتوای سایت';
		$lines = array(
			'■ سایت‌های هدف:',
			'   - وبلاگ‌ها و مجلات تخصصی هم‌موضوع با «' . $topic . '» (مقاله مهمان / رپورتاژ)',
			'   - سایت‌های خبری حوزه (انتشار داده یا گزارش اختصاصی)',
			'   - دایرکتوری‌های صنفی و نقشه‌ها (گوگل‌مپ، نشان، بلد) و ترب/ایمالز برای محصولات',
			'   - تامین‌کنندگان، برندها و همکاران تجاری (صفحه «نمایندگان/فروشندگان»)',
			'   - انجمن‌ها و شبکه‌های اجتماعی (ویرگول، لینکدین، آپارات) با محتوای مفید',
			'   - صفحاتی که به منبع از دسترس خارج لینک داده‌اند (لینک‌سازی شکسته)',
			'■ محتوای لینک‌خور:',
			'   - گزارش آماری/قیمتی «' . $topic . '» با داده اختصاصی شما',
			'   - راهنمای جامع + اینفوگرافیک قابل استفاده مجدد',
			'   - ابزار ساده (ماشین‌حساب، چک‌لیست قابل دانلود)',
			'■ قالب پیام:',
			'   سلام، وقت بخیر. من از ' . $site . ' (' . $host . ') هستم. مطلب شما درباره «' . $topic . '» را خواندم و برایم مفید بود.',
			'   ما اخیراً یک راهنمای کامل/گزارش تازه درباره همین موضوع منتشر کرده‌ایم که می‌تواند مکمل مطلب شما باشد.',
			'   اگر مناسب دیدید، خوشحال می‌شویم به آن ارجاع دهید یا یک مقاله اختصاصی برای مخاطبان شما بنویسیم. سپاس.',
			'■ ترکیب انکرتکست پیشنهادی رپورتاژها:',
			'   - برند: «' . $site . '» | URL: «' . $host . '» | بخشی از کلمه: «راهنمای ' . $topic . '» (حداکثر ۱۰-۱۵٪ انکر دقیق)',
			'■ ریسک‌ها: از PBN، لینک‌های انبوه سایت‌فوتر، تبادل لینک گسترده و رپورتاژ در سایت‌های بی‌ربط پرهیز کنید؛ لینک پولی را rel="sponsored" بخواهید.',
		);
		return array(
			'ok'      => true,
			'message' => 'برنامه لینک‌سازی آماده شد (بدون AI).',
			'output'  => implode( "\n", $lines ),
		);
	}

	/* ==================================================================
	 * Local SEO
	 * ================================================================== */

	/**
	 * Digits-only phone normalizer.
	 *
	 * @param string $p Phone.
	 * @return string
	 */
	private static function digits( $p ) {
		$d = preg_replace( '/\D/', '', God_Seo_Helper::normalize_persian( (string) $p ) );
		return ltrim( preg_replace( '/^98/', '', $d ), '0' );
	}

	/**
	 * Local SEO report.
	 *
	 * @return array
	 */
	public static function report_local() {
		$r     = new God_Seo_Growth_Report( 'سئو محلی (Local SEO)', 'کامل بودن اطلاعات کسب‌وکار (NAP)، یکسانی در سایت، اسکیمای LocalBusiness، حضور در نقشه‌ها و تولید کلمات کلیدی محلی.' );
		$l     = get_option( 'god_seo_local', array() );
		$c     = array();
		$P     = function ( $p ) {
			return array( 'priority' => $p );
		};
		$on    = god_seo()->modules->is_active( 'local-seo' );
		$c[]   = God_Seo_Growth_Report::check( $on ? 'pass' : 'fail', 'ماژول سئو محلی', $on ? 'فعال' : 'غیرفعال', 'ماژول سئو محلی را فعال کنید.', $P( 'high' ) );
		$need  = array(
			'business_name'  => array( 'نام کسب‌وکار', 'very_high' ),
			'phone'          => array( 'تلفن', 'very_high' ),
			'street_address' => array( 'آدرس دقیق', 'very_high' ),
			'city'           => array( 'شهر', 'high' ),
			'province'       => array( 'استان', 'medium' ),
			'postal_code'    => array( 'کد پستی', 'medium' ),
			'latitude'       => array( 'مختصات جغرافیایی', 'high' ),
			'logo_url'       => array( 'لوگو', 'medium' ),
			'opens'          => array( 'ساعات کاری', 'medium' ),
			'map_url'        => array( 'لینک نقشه (Google Maps / نشان / بلد)', 'high' ),
		);
		$missing = 0;
		foreach ( $need as $key => $info ) {
			$ok = ! empty( $l[ $key ] );
			if ( ! $ok ) {
				$missing++;
			}
			$c[] = God_Seo_Growth_Report::check( $ok ? 'pass' : 'fail', $info[0], $ok ? (string) $l[ $key ] : 'وارد نشده', 'در «عناوین، اسکیما، ووکامرس و سئو محلی» تکمیل کنید.', $P( $info[1] ) );
		}
		$type = ! empty( $l['business_type'] ) ? $l['business_type'] : 'LocalBusiness';
		$c[]  = God_Seo_Growth_Report::check( 'LocalBusiness' !== $type ? 'pass' : 'warn', 'نوع دقیق کسب‌وکار', 'نوع فعلی: ' . $type, 'به‌جای LocalBusiness عمومی، نوع دقیق (Store، Restaurant، MedicalClinic، AutoRepair...) را انتخاب کنید.', $P( 'medium' ) );

		// NAP consistency on the live site.
		$phone = self::digits( isset( $l['phone'] ) ? $l['phone'] : '' );
		if ( strlen( $phone ) >= 7 ) {
			$home     = God_Seo_Growth_Http::fetch( home_url( '/' ), array( 'timeout' => 12 ) );
			$on_home  = $home['ok'] && false !== strpos( self::digits( wp_strip_all_tags( $home['body'] ) ), $phone );
			$c[]      = God_Seo_Growth_Report::check( $on_home ? 'pass' : 'warn', 'یکسانی NAP در سایت', $on_home ? 'شماره تلفن ثبت‌شده در صفحه اصلی (هدر/فوتر) دیده می‌شود.' : 'شماره تلفن ثبت‌شده در صفحه اصلی پیدا نشد.', 'نام، آدرس و تلفن را دقیقاً یکسان در فوتر سایت، صفحه تماس و همه دایرکتوری‌ها درج کنید.', $P( 'high' ) );
		}
		$r->checks( 'اطلاعات کسب‌وکار و NAP', $c );
		$r->note(
			'حضور در نقشه‌ها و دایرکتوری‌ها',
			array(
				'Google Business Profile: دسته اصلی دقیق، عکس واقعی، ساعات کاری، پاسخ به نظرات و پست هفتگی.',
				'نشان و بلد: ثبت و تایید مالکیت؛ بیشترین مسیریابی کاربران ایرانی از این دو اپ است.',
				'نظرات: از مشتریان راضی درخواست نظر در گوگل‌مپ و نشان کنید؛ به همه نظرات پاسخ دهید.',
				'برای هر شهر/منطقه‌ای که خدمات می‌دهید یک صفحه لندینگ منحصربه‌فرد (نه کپی) بسازید.',
				'شورت‌کد [god_seo_contact_info] را در صفحه تماس و فوتر قرار دهید.',
			),
			'info'
		);

		$r->form(
			'تولید کلمات کلیدی محلی',
			'local_keywords',
			array(
				array(
					'name'        => 'services',
					'label'       => 'خدمات/محصولات (با کاما جدا کنید)',
					'type'        => 'text',
					'placeholder' => 'تعمیر موبایل، تعویض باتری',
				),
				array(
					'name'        => 'cities',
					'label'       => 'شهرها/محله‌ها',
					'type'        => 'text',
					'value'       => ! empty( $l['city'] ) ? $l['city'] : '',
					'placeholder' => 'تهران، ونک، کرج',
				),
			),
			'تولید'
		);
		$last = get_option( 'god_seo_growth_local_kw', array() );
		if ( $last ) {
			$r->table(
				'کلمات کلیدی محلی پیشنهادی',
				array(
					'keyword' => 'کلمه کلیدی',
					'page'    => 'نوع صفحه پیشنهادی',
				),
				$last
			);
		}
		$r->score_from_checks();
		$r->kpi( 'فیلد ناقص', $missing, $missing ? 'warn' : 'good' );
		return $r->to_array();
	}

	/**
	 * Generate local keyword combinations.
	 *
	 * @param string $services Services CSV.
	 * @param string $cities   Cities CSV.
	 * @return array{ok:bool,message:string}
	 */
	public static function local_keywords( $services, $cities ) {
		$sv = array_filter( array_map( 'trim', preg_split( '/[,،\n]+/u', sanitize_text_field( $services ) ) ) );
		$ct = array_filter( array_map( 'trim', preg_split( '/[,،\n]+/u', sanitize_text_field( $cities ) ) ) );
		if ( ! $sv || ! $ct ) {
			return array(
				'ok'      => false,
				'message' => 'حداقل یک خدمت و یک شهر وارد کنید.',
			);
		}
		$rows = array();
		foreach ( array_slice( $sv, 0, 8 ) as $s ) {
			$rows[] = array(
				'keyword' => $s . ' نزدیک من',
				'page'    => 'صفحه خدمت + اسکیمای LocalBusiness',
			);
			foreach ( array_slice( $ct, 0, 8 ) as $c ) {
				$rows[] = array(
					'keyword' => $s . ' در ' . $c,
					'page'    => 'لندینگ محلی ' . $c,
				);
				$rows[] = array(
					'keyword' => 'بهترین ' . $s . ' ' . $c,
					'page'    => 'لندینگ محلی + نظرات مشتریان',
				);
				$rows[] = array(
					'keyword' => 'قیمت ' . $s . ' ' . $c,
					'page'    => 'لندینگ محلی + جدول قیمت',
				);
			}
		}
		update_option( 'god_seo_growth_local_kw', array_slice( $rows, 0, 120 ), false );
		return array(
			'ok'      => true,
			'message' => count( $rows ) . ' کلمه کلیدی محلی تولید شد.',
		);
	}
}
