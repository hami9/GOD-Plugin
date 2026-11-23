<?php
/**
 * Technical SEO audits: index coverage, crawl errors, site architecture,
 * technical health and JavaScript SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Audits {

	/* ==================================================================
	 * Index coverage
	 * ================================================================== */

	/**
	 * Parse Disallow rules of the "*" group from the live robots.txt.
	 *
	 * @return array
	 */
	public static function robots_disallows() {
		$res = God_Seo_Growth_Http::fetch( home_url( '/robots.txt' ), array( 'mobile' => false, 'timeout' => 10 ) );
		if ( ! $res['ok'] || 200 !== $res['status'] ) {
			return array();
		}
		$rules  = array();
		$active = false;
		foreach ( preg_split( '/\r?\n/', $res['body'] ) as $line ) {
			$line = trim( preg_replace( '/#.*/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^user-agent:\s*(.+)$/i', $line, $m ) ) {
				$active = ( '*' === trim( $m[1] ) || false !== stripos( $m[1], 'googlebot' ) );
				continue;
			}
			if ( $active && preg_match( '/^disallow:\s*(\S+)/i', $line, $m ) ) {
				$rules[] = $m[1];
			}
		}
		return array_unique( $rules );
	}

	/**
	 * Does a path match a robots.txt rule (supports * and $)?
	 *
	 * @param string $path  Path.
	 * @param array  $rules Disallow rules.
	 * @return string Matching rule or ''.
	 */
	public static function robots_blocked( $path, $rules ) {
		foreach ( $rules as $rule ) {
			$regex = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $rule, '#' ) ) . '#';
			if ( preg_match( $regex, $path ) ) {
				return $rule;
			}
		}
		return '';
	}

	/**
	 * Index coverage: important URLs that are (likely) not indexed.
	 *
	 * @return array
	 */
	public static function report_index_coverage() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'پوشش ایندکس (Index Coverage)', 'تشخیص URLهای مهم (محصولات، صفحات ستون، صفحات منو و پربازدید) که ایندکس نشده‌اند یا در خطر ایندکس‌نشدن هستند — با دلیل و راه‌حل.' );

		$ids      = God_Seo_Growth_Data::important_post_ids( 150 );
		$incoming = God_Seo_Growth_Data::incoming_link_counts();
		$robots   = self::robots_disallows();
		$sitemap  = get_option( 'god_seo_sitemap', array() );
		$sm_on    = god_seo()->modules->is_active( 'sitemap' );
		$has_gsc  = God_Seo_Growth_Search::has_data();
		$gsc_ids  = array();
		if ( $has_gsc ) {
			$gsc_ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT post_id FROM {$wpdb->prefix}god_seo_gsc WHERE post_id > 0 AND impressions > 0" ) ); // phpcs:ignore
			$gsc_ids = array_flip( $gsc_ids );
		}
		$links_ready = God_Seo_Growth_Data::table_ready( 'god_seo_links' ) && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_links" ) > 0; // phpcs:ignore

		// Post types included in the (paginated) XML sitemap.
		$in_sitemap = array();
		foreach ( array( 'post', 'page', 'product' ) as $pt ) {
			$key               = 'product' === $pt ? 'include_products' : ( 'page' === $pt ? 'include_pages' : 'include_posts' );
			$in_sitemap[ $pt ] = $sm_on && ! empty( $sitemap[ $key ] );
		}

		$rows    = array();
		$blocked = 0;
		$risk    = 0;
		$ok      = 0;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}
			$url      = get_permalink( $post );
			$path     = God_Seo_Growth_Data::url_path( $url );
			$hard     = array();
			$soft     = array();
			$fixes    = array();

			if ( God_Seo_Growth_Data::is_noindex( $post ) ) {
				$hard[]  = 'noindex';
				$fixes[] = 'تیک noindex را در تب «پیشرفته» متاباکس بردارید (اگر صفحه باید ایندکس شود).';
			}
			$canonical = (string) get_post_meta( $id, '_god_seo_canonical', true );
			if ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url ) ) {
				$hard[]  = 'کنونیکال به آدرس دیگر';
				$fixes[] = 'Canonical را خالی بگذارید یا به خود صفحه اشاره دهید.';
			}
			$rule = self::robots_blocked( $path, $robots );
			if ( $rule ) {
				$hard[]  = 'مسدود در robots.txt (' . $rule . ')';
				$fixes[] = 'قانون Disallow را در ویرایشگر robots.txt اصلاح کنید.';
			}
			if ( get_post_meta( $id, '_god_seo_redirect_enable', true ) ) {
				$hard[] = 'ریدایرکت فعال';
			}
			if ( post_password_required( $post ) ) {
				$hard[] = 'رمزدار';
			}
			if ( 'product' === $post->post_type ) {
				$vis = wp_get_post_terms( $id, 'product_visibility', array( 'fields' => 'names' ) );
				if ( is_array( $vis ) && in_array( 'exclude-from-catalog', $vis, true ) && in_array( 'exclude-from-search', $vis, true ) ) {
					$hard[] = 'محصول مخفی';
				}
			}

			if ( isset( $in_sitemap[ $post->post_type ] ) && ! $in_sitemap[ $post->post_type ] ) {
				$soft[]  = 'نوع محتوا در نقشه سایت نیست';
				$fixes[] = 'در تنظیمات نقشه سایت این نوع محتوا را فعال کنید.';
			}
			if ( $links_ready && empty( $incoming[ $id ] ) && (int) get_option( 'page_on_front' ) !== $id ) {
				$soft[]  = 'یتیم (بدون لینک داخلی ورودی)';
				$fixes[] = 'از ۲ تا ۳ صفحه مرتبط پربازدید به این صفحه لینک دهید.';
			}
			$words = God_Seo_Helper::word_count( $post->post_content );
			$min   = 'product' === $post->post_type ? 120 : 300;
			if ( $words < $min ) {
				$soft[]  = 'محتوای کم (' . $words . ' کلمه)';
				$fixes[] = 'محتوای منحصربه‌فرد و مفید اضافه کنید (Thin Content ریسک «Crawled – not indexed» دارد).';
			}
			if ( $has_gsc && ! isset( $gsc_ids[ $id ] ) && strtotime( $post->post_date_gmt ) < time() - 14 * DAY_IN_SECONDS ) {
				$soft[] = 'بدون نمایش در سرچ کنسول';
			}
			$inspect = get_post_meta( $id, '_god_seo_gsc_inspect', true );
			if ( is_array( $inspect ) && ! empty( $inspect['verdict'] ) && 'PASS' !== $inspect['verdict'] ) {
				$hard[] = 'گوگل: ' . $inspect['coverage'];
			}

			if ( $hard ) {
				$blocked++;
				$status = God_Seo_Growth_Report::badge( 'ایندکس نمی‌شود', 'bad' );
			} elseif ( $soft ) {
				$risk++;
				$status = God_Seo_Growth_Report::badge( 'در خطر', 'warn' );
			} else {
				$ok++;
				continue;
			}
			$rows[] = array(
				'page'    => God_Seo_Growth_Report::link( get_the_title( $post ), $url ),
				'type'    => $post->post_type,
				'status'  => $status,
				'reasons' => implode( ' • ', array_merge( $hard, $soft ) ),
				'fix'     => implode( ' ', array_unique( $fixes ) ),
				'_args'   => array( 'url' => $url ),
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return strcmp( $a['status']['tone'], $b['status']['tone'] );
			}
		);

		$total = $blocked + $risk + $ok;
		$r->set_score( $total ? ( $ok + $risk * 0.5 ) / $total * 100 : 100 );
		$r->kpi( 'URL مهم بررسی‌شده', $total );
		$r->kpi( 'ایندکس نمی‌شوند', $blocked, $blocked ? 'bad' : 'good' );
		$r->kpi( 'در خطر عدم ایندکس', $risk, $risk ? 'warn' : 'good' );
		$r->kpi( 'سالم', $ok, 'good' );

		$buttons = array(
			array(
				'label'   => 'ارسال URLهای در خطر به IndexNow',
				'action'  => 'indexnow_risky',
				'primary' => true,
			),
		);
		$s = God_Seo_Growth_Data::settings();
		if ( ! empty( $s['gsc_service_json'] ) ) {
			$buttons[] = array(
				'label'  => 'بررسی وضعیت واقعی در گوگل (URL Inspection API)',
				'action' => 'gsc_inspect',
			);
		}
		$r->actions( $buttons );
		$r->table(
			'URLهای مهم ایندکس‌نشده / در خطر',
			array(
				'page'    => 'صفحه',
				'type'    => 'نوع',
				'status'  => 'وضعیت',
				'reasons' => 'دلایل',
				'fix'     => 'راه‌حل',
			),
			$rows,
			'همه URLهای مهم قابل ایندکس هستند.',
			$links_ready ? '' : 'برای تشخیص صفحات یتیم، ابتدا در «AI Link Genius» اسکن لینک‌ها را اجرا کنید.'
		);
		if ( ! $has_gsc ) {
			$r->note( 'دقت بیشتر با سرچ کنسول', 'با ورود داده سرچ کنسول یا اتصال API، صفحاتی که هیچ نمایشی در گوگل ندارند و وضعیت واقعی ایندکس (URL Inspection) هم بررسی می‌شود.', 'info' );
		}
		return $r->to_array();
	}

	/* ==================================================================
	 * Crawl errors
	 * ================================================================== */

	/**
	 * Crawl the next batch of site URLs (status, redirect chain, TTFB).
	 *
	 * @param bool $restart Start over.
	 * @return array{ok:bool,message:string}
	 */
	public static function crawl_batch( $restart = false ) {
		$state = get_option( 'god_seo_growth_crawl', array() );
		if ( $restart || empty( $state['queue'] ) ) {
			$urls = array( home_url( '/' ) );
			foreach ( God_Seo_Growth_Data::important_post_ids( 120 ) as $id ) {
				$urls[] = get_permalink( $id );
			}
			$terms = get_terms(
				array(
					'taxonomy'   => post_type_exists( 'product' ) ? array( 'category', 'product_cat' ) : array( 'category' ),
					'hide_empty' => true,
					'number'     => 30,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $t ) {
					$link = get_term_link( $t );
					if ( ! is_wp_error( $link ) ) {
						$urls[] = $link;
					}
				}
			}
			$state = array(
				'queue'   => array_values( array_unique( array_filter( $urls ) ) ),
				'results' => array(),
				'started' => time(),
			);
		}
		$batch = array_splice( $state['queue'], 0, 12 );
		foreach ( $batch as $url ) {
			$trace = God_Seo_Growth_Http::trace_redirects( $url );
			$state['results'][ $url ] = array(
				'status' => $trace['final_status'],
				'hops'   => max( 0, count( $trace['chain'] ) - 1 ),
				'loop'   => $trace['loop'],
				'final'  => end( $trace['chain'] )['url'],
				'time'   => time(),
			);
		}
		$state['finished'] = empty( $state['queue'] ) ? time() : 0;
		update_option( 'god_seo_growth_crawl', $state, false );
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => true,
			'message' => empty( $state['queue'] ) ? 'خزش کامل شد (' . count( $state['results'] ) . ' URL).' : sprintf( '%d URL بررسی شد؛ %d URL در صف است — دوباره «ادامه خزش» را بزنید.', count( $state['results'] ), count( $state['queue'] ) ),
		);
	}

	/**
	 * Suggest a redirect target for a 404 path.
	 *
	 * @param string $uri Path.
	 * @return array|null [title,url]
	 */
	private static function suggest_target( $uri ) {
		$slug  = rawurldecode( basename( untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) ) ) );
		$words = trim( preg_replace( '/[-_]+/', ' ', preg_replace( '/\.(html?|php)$/', '', $slug ) ) );
		if ( mb_strlen( $words ) < 3 ) {
			return null;
		}
		$found = get_posts(
			array(
				's'              => $words,
				'post_type'      => God_Seo_Growth_Data::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $found ? array( get_the_title( $found[0] ), get_permalink( $found[0] ) ) : null;
	}

	/**
	 * Crawl errors dashboard (404, 5xx, redirect chains, broken links).
	 *
	 * @return array
	 */
	public static function report_crawl_errors() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'خطاهای خزش (Crawl Errors)', 'تشخیص خطاهای 404، 5xx، زنجیره و حلقه ریدایرکت و لینک‌های شکسته — با پیشنهاد مقصد ریدایرکت.' );

		// 404s.
		$rows_404 = array();
		$n404     = 0;
		if ( God_Seo_Growth_Data::table_ready( 'god_seo_404_logs' ) ) {
			$n404 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_404_logs WHERE accessed_at >= %s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
			$logs = $wpdb->get_results( "SELECT uri, hits, referer, accessed_at FROM {$wpdb->prefix}god_seo_404_logs ORDER BY hits DESC, accessed_at DESC LIMIT 30", ARRAY_A ); // phpcs:ignore
			foreach ( (array) $logs as $l ) {
				$sug        = self::suggest_target( $l['uri'] );
				$rows_404[] = array(
					'uri'     => rawurldecode( $l['uri'] ),
					'hits'    => (int) $l['hits'],
					'referer' => $l['referer'] ? $l['referer'] : '—',
					'last'    => $l['accessed_at'],
					'suggest' => $sug ? God_Seo_Growth_Report::link( $sug[0], $sug[1] ) : '—',
					'_args'   => array(
						'source' => $l['uri'],
						'target' => $sug ? $sug[1] : '',
					),
				);
			}
		}

		// Broken links from Link Genius.
		$broken = array();
		$nbroken = 0;
		if ( God_Seo_Growth_Data::table_ready( 'god_seo_links' ) ) {
			$nbroken = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}god_seo_links WHERE status_code >= 400" ); // phpcs:ignore
			$b       = $wpdb->get_results( "SELECT l.url, l.status_code, l.link_type, p.ID, p.post_title FROM {$wpdb->prefix}god_seo_links l LEFT JOIN {$wpdb->posts} p ON p.ID = l.post_id WHERE l.status_code >= 400 ORDER BY l.link_type ASC, l.id DESC LIMIT 25", ARRAY_A ); // phpcs:ignore
			foreach ( (array) $b as $x ) {
				$broken[] = array(
					'url'    => rawurldecode( $x['url'] ),
					'code'   => God_Seo_Growth_Report::badge( $x['status_code'], 'bad' ),
					'type'   => 'internal' === $x['link_type'] ? 'داخلی' : 'خارجی',
					'source' => $x['ID'] ? God_Seo_Growth_Report::link( $x['post_title'], get_edit_post_link( $x['ID'], 'raw' ) ) : '—',
				);
			}
		}

		// Redirect chains / loops in the redirection table.
		$chains = array();
		if ( God_Seo_Growth_Data::table_ready( 'god_seo_redirections' ) ) {
			$redirs = $wpdb->get_results( "SELECT source_url, target_url FROM {$wpdb->prefix}god_seo_redirections WHERE status = 'active' AND match_type = 'exact' LIMIT 2000", ARRAY_A ); // phpcs:ignore
			$map    = array();
			foreach ( (array) $redirs as $rd ) {
				$map[ untrailingslashit( God_Seo_Growth_Data::url_path( $rd['source_url'] ) ) ] = $rd['target_url'];
			}
			foreach ( $map as $src => $target ) {
				if ( '' !== (string) $target && ! God_Seo_Growth_Http::is_internal( $target ) ) {
					continue;
				}
				$hops = array( $src );
				$cur  = untrailingslashit( God_Seo_Growth_Data::url_path( $target ) );
				$loop = false;
				while ( isset( $map[ $cur ] ) && count( $hops ) < 8 ) {
					if ( in_array( $cur, $hops, true ) ) {
						$loop = true;
						break;
					}
					$hops[] = $cur;
					$next_t = $map[ $cur ];
					if ( '' !== (string) $next_t && ! God_Seo_Growth_Http::is_internal( $next_t ) ) {
						$cur = $next_t;
						break;
					}
					$cur = untrailingslashit( God_Seo_Growth_Data::url_path( $next_t ) );
				}
				if ( count( $hops ) > 1 ) {
					$chains[] = array(
						'source' => rawurldecode( $src ),
						'chain'  => rawurldecode( implode( ' → ', $hops ) . ' → ' . $cur ),
						'type'   => God_Seo_Growth_Report::badge( $loop ? 'حلقه (Loop)' : 'زنجیره ' . count( $hops ) . ' مرحله‌ای', $loop ? 'bad' : 'warn' ),
						'fix'    => $loop ? 'یکی از ریدایرکت‌ها را حذف کنید.' : 'مقصد ریدایرکت اول را مستقیماً به آدرس نهایی تغییر دهید.',
					);
				}
			}
		}

		// Live crawl.
		$crawl = get_option( 'god_seo_growth_crawl', array() );
		$live  = array();
		$n5xx  = 0;
		if ( ! empty( $crawl['results'] ) ) {
			foreach ( $crawl['results'] as $url => $res ) {
				$code = (int) $res['status'];
				if ( $code >= 500 || 0 === $code ) {
					$n5xx++;
				}
				if ( 200 === $code && 0 === (int) $res['hops'] ) {
					continue;
				}
				$tone   = $code >= 500 || 0 === $code ? 'bad' : ( $code >= 400 ? 'bad' : 'warn' );
				$live[] = array(
					'url'    => God_Seo_Growth_Report::link( rawurldecode( God_Seo_Growth_Data::url_path( $url ) ), $url ),
					'status' => God_Seo_Growth_Report::badge( $code ? $code : 'Timeout', $tone ),
					'hops'   => (int) $res['hops'],
					'final'  => rawurldecode( God_Seo_Growth_Data::url_path( $res['final'] ) ),
					'fix'    => $code >= 500 ? 'خطای سرور: لاگ PHP و افزونه‌ها را بررسی کنید.' : ( $res['loop'] ? 'حلقه ریدایرکت!' : ( $res['hops'] > 1 ? 'زنجیره ریدایرکت را کوتاه کنید.' : ( $res['hops'] ? 'لینک‌های داخلی را به آدرس نهایی تغییر دهید.' : 'صفحه را بررسی کنید.' ) ) ),
				);
			}
		}

		$r->kpi( 'خطای ۴۰۴ (۳۰ روز)', $n404, $n404 ? 'warn' : 'good' );
		$r->kpi( 'خطای 5xx / Timeout', $n5xx, $n5xx ? 'bad' : 'good' );
		$r->kpi( 'زنجیره/حلقه ریدایرکت', count( $chains ), count( $chains ) ? 'warn' : 'good' );
		$r->kpi( 'لینک شکسته', $nbroken, $nbroken ? 'bad' : 'good' );

		$queue = ! empty( $crawl['queue'] ) ? count( $crawl['queue'] ) : 0;
		$r->actions(
			array(
				array(
					'label'   => $queue ? 'ادامه خزش (' . $queue . ' URL در صف)' : 'خزش زنده URLهای مهم',
					'action'  => 'crawl_batch',
					'primary' => true,
				),
				array(
					'label'  => 'شروع مجدد خزش',
					'action' => 'crawl_restart',
				),
			)
		);
		$r->table(
			'نتایج خزش زنده (فقط موارد مشکل‌دار)',
			array(
				'url'    => 'آدرس',
				'status' => 'کد پاسخ',
				'hops'   => 'تعداد ریدایرکت',
				'final'  => 'آدرس نهایی',
				'fix'    => 'راهکار',
			),
			$live,
			empty( $crawl['results'] ) ? 'هنوز خزشی انجام نشده است.' : 'همه URLهای خزش‌شده سالم (200 بدون ریدایرکت) هستند.',
			! empty( $crawl['started'] ) ? 'آخرین خزش: ' . wp_date( 'Y-m-d H:i', $crawl['started'] ) : ''
		);
		$r->table(
			'پرتکرارترین خطاهای ۴۰۴',
			array(
				'uri'     => 'آدرس',
				'hits'    => 'تعداد',
				'referer' => 'ارجاع‌دهنده',
				'last'    => 'آخرین بار',
				'suggest' => 'مقصد پیشنهادی',
			),
			$rows_404,
			'خطای ۴۰۴ ثبت نشده است (ماژول مانیتور ۴۰۴ باید فعال باشد).',
			'',
			array(
				array(
					'label'   => 'ریدایرکت ۳۰۱ به مقصد پیشنهادی',
					'action'  => 'create_redirect',
					'confirm' => 'ریدایرکت ۳۰۱ ساخته شود؟',
				),
			)
		);
		$r->table(
			'زنجیره و حلقه ریدایرکت',
			array(
				'source' => 'مبدا',
				'chain'  => 'مسیر',
				'type'   => 'نوع',
				'fix'    => 'راهکار',
			),
			$chains,
			'زنجیره یا حلقه‌ای در ریدایرکت‌ها نیست.'
		);
		$r->table(
			'لینک‌های شکسته (از اسکن Link Genius)',
			array(
				'url'    => 'لینک',
				'code'   => 'کد',
				'type'   => 'نوع',
				'source' => 'در صفحه',
			),
			$broken,
			'لینک شکسته‌ای ثبت نشده است.'
		);
		return $r->to_array();
	}

	/* ==================================================================
	 * Site architecture & technical SEO
	 * ================================================================== */

	/**
	 * Approximate click depth from the homepage.
	 *
	 * @return array post_id => depth
	 */
	public static function click_depths() {
		global $wpdb;
		$depth = array();
		$queue = array();
		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			$depth[ $front ] = 0;
			$queue[]         = $front;
		}

		// Depth 1: menu items; terms in menus push their latest posts to depth 2.
		$menu_items = $wpdb->get_results(
			"SELECT pm1.meta_value AS obj, pm2.meta_value AS type, pm3.meta_value AS object
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm1 ON pm1.post_id = p.ID AND pm1.meta_key = '_menu_item_object_id'
			 INNER JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = p.ID AND pm2.meta_key = '_menu_item_type'
			 INNER JOIN {$wpdb->postmeta} pm3 ON pm3.post_id = p.ID AND pm3.meta_key = '_menu_item_object'
			 WHERE p.post_type = 'nav_menu_item' AND p.post_status = 'publish'
			 LIMIT 300",
			ARRAY_A
		);
		$level2       = array();
		$tax_term_ids = array();
		foreach ( (array) $menu_items as $mi ) {
			if ( 'post_type' === $mi['type'] ) {
				$id = (int) $mi['obj'];
				if ( ! isset( $depth[ $id ] ) ) {
					$depth[ $id ] = 1;
					$queue[]      = $id;
				}
			} elseif ( 'taxonomy' === $mi['type'] && taxonomy_exists( $mi['object'] ) ) {
				$tax_term_ids[ $mi['object'] ][] = (int) $mi['obj'];
			}
		}
		foreach ( $tax_term_ids as $tax_name => $tids ) {
			$tids = array_values( array_unique( array_filter( $tids ) ) );
			if ( empty( $tids ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'      => 'any',
					'posts_per_page' => min( 60, count( $tids ) * 12 ),
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array(
							'taxonomy' => $tax_name,
							'terms'    => $tids,
						),
					),
				)
			);
			$level2 = array_merge( $level2, $posts );
		}
		if ( 'posts' === get_option( 'show_on_front' ) ) {
			foreach ( get_posts( array( 'posts_per_page' => (int) get_option( 'posts_per_page', 10 ), 'fields' => 'ids', 'no_found_rows' => true ) ) as $id ) {
				if ( ! isset( $depth[ $id ] ) ) {
					$depth[ $id ] = 1;
					$queue[]      = $id;
				}
			}
		}
		foreach ( $level2 as $id ) {
			if ( ! isset( $depth[ $id ] ) ) {
				$depth[ $id ] = 2;
				$queue[]      = $id;
			}
		}

		// BFS over internal link graph.
		$edges = array();
		if ( God_Seo_Growth_Data::table_ready( 'god_seo_links' ) ) {
			$rows = $wpdb->get_results( "SELECT post_id, target_post_id FROM {$wpdb->prefix}god_seo_links WHERE link_type = 'internal' AND target_post_id > 0 LIMIT 200000", ARRAY_N ); // phpcs:ignore
			foreach ( (array) $rows as $e ) {
				$edges[ (int) $e[0] ][] = (int) $e[1];
			}
		}
		usort(
			$queue,
			function ( $a, $b ) use ( $depth ) {
				return $depth[ $a ] - $depth[ $b ];
			}
		);
		$head = 0;
		while ( $head < count( $queue ) ) {
			$cur = $queue[ $head++ ];
			if ( empty( $edges[ $cur ] ) ) {
				continue;
			}
			foreach ( $edges[ $cur ] as $next ) {
				if ( ! isset( $depth[ $next ] ) ) {
					$depth[ $next ] = $depth[ $cur ] + 1;
					$queue[]        = $next;
				}
			}
		}
		return $depth;
	}

	/**
	 * Site architecture + technical SEO report.
	 *
	 * @return array
	 */
	public static function report_architecture() {
		global $wpdb;
		$r     = new God_Seo_Growth_Report( 'معماری سایت و سئو تکنیکال (Site Architecture)', 'عمق کلیک، ساختار URL، سلامت دسته‌بندی‌ها، صفحات ستون (Pillar) و بررسی‌های فنی پایه.' );
		$types = God_Seo_Growth_Data::post_types_sql();

		// Click depth.
		$depths = self::click_depths();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$all = $wpdb->get_results( "SELECT ID, post_title, post_type, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) ORDER BY post_date DESC LIMIT 3000", ARRAY_A );
		if ( ! empty( $all ) ) {
			_prime_post_caches( array_map( 'intval', wp_list_pluck( $all, 'ID' ) ), true, false );
		}
		$dist   = array(
			'1'  => 0,
			'2'  => 0,
			'3'  => 0,
			'4+' => 0,
			'∞'  => 0,
		);
		$deep    = array();
		$pillars = array_flip( array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_god_seo_pillar_content' AND meta_value = '1'" ) ) );
		$long    = array();
		foreach ( (array) $all as $p ) {
			$d = isset( $depths[ $p['ID'] ] ) ? $depths[ $p['ID'] ] : null;
			if ( null === $d ) {
				$dist['∞']++;
			} elseif ( $d <= 1 ) {
				$dist['1']++;
			} elseif ( $d <= 3 ) {
				$dist[ (string) $d ]++;
			} else {
				$dist['4+']++;
			}
			$important = isset( $pillars[ $p['ID'] ] ) || 'product' === $p['post_type'] || 'page' === $p['post_type'];
			if ( $important && ( null === $d || $d >= 4 ) && count( $deep ) < 40 ) {
				$deep[] = array(
					'page'  => God_Seo_Growth_Report::link( $p['post_title'], get_permalink( $p['ID'] ) ),
					'type'  => $p['post_type'] . ( isset( $pillars[ $p['ID'] ] ) ? ' (ستون)' : '' ),
					'depth' => null === $d ? God_Seo_Growth_Report::badge( 'غیرقابل‌دسترس', 'bad' ) : God_Seo_Growth_Report::badge( $d, 'warn' ),
					'fix'   => 'از منو، صفحه دسته یا یک صفحه ستون با عمق ۱-۲ به این صفحه لینک دهید.',
				);
			}
			$url = get_permalink( $p['ID'] );
			if ( strlen( $url ) > 115 && count( $long ) < 25 ) {
				$long[] = array(
					'page'   => God_Seo_Growth_Report::link( $p['post_title'], $url ),
					'length' => strlen( $url ),
					'fix'    => 'نامک (Slug) را کوتاه‌تر و کلیدی کنید (با ریدایرکت خودکار ۳۰۱).',
				);
			}
		}
		$bars = array();
		foreach ( $dist as $label => $count ) {
			$bars[] = array(
				'label' => '∞' === $label ? 'غیرقابل‌دسترس با لینک' : 'عمق ' . $label,
				'value' => $count,
				'tone'  => in_array( $label, array( '1', '2', '3' ), true ) ? 'good' : ( '4+' === $label ? 'warn' : 'bad' ),
			);
		}
		$r->bars( 'توزیع عمق کلیک از صفحه اصلی', $bars, 'صفحه', 'تقریب بر اساس منوها، صفحه اصلی و گراف لینک داخلی (Link Genius). صفحات مهم باید حداکثر ۳ کلیک تا صفحه اصلی فاصله داشته باشند.' );
		$r->table(
			'صفحات مهم عمیق یا بدون مسیر لینک',
			array(
				'page'  => 'صفحه',
				'type'  => 'نوع',
				'depth' => 'عمق',
				'fix'   => 'راهکار',
			),
			$deep,
			'همه صفحات مهم در عمق مناسب هستند.'
		);

		// Taxonomy health.
		$taxes = array( 'category' );
		if ( taxonomy_exists( 'product_cat' ) ) {
			$taxes[] = 'product_cat';
		}
		$tax_rows = array();
		$terms    = get_terms(
			array(
				'taxonomy'   => $taxes,
				'hide_empty' => false,
				'number'     => 300,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$issues = array();
			if ( $t->count < 2 ) {
				$issues[] = 'فقط ' . (int) $t->count . ' آیتم (Thin)';
			}
			if ( God_Seo_Helper::word_count( $t->description ) < 40 ) {
				$issues[] = 'بدون توضیح/متن معرفی';
			}
			if ( $issues ) {
				$link       = get_term_link( $t );
				$tax_rows[] = array(
					'term'   => God_Seo_Growth_Report::link( $t->name, is_wp_error( $link ) ? '' : $link ),
					'tax'    => 'product_cat' === $t->taxonomy ? 'دسته محصول' : 'دسته نوشته',
					'count'  => (int) $t->count,
					'issues' => implode( ' • ', $issues ),
				);
			}
		}
		$r->table(
			'دسته‌بندی‌های ضعیف (Thin / بدون متن)',
			array(
				'term'   => 'دسته',
				'tax'    => 'نوع',
				'count'  => 'تعداد آیتم',
				'issues' => 'مشکل',
			),
			array_slice( $tax_rows, 0, 40 ),
			'همه دسته‌ها محتوای کافی دارند.',
			'دسته‌های کم‌محتوا را ادغام یا noindex کنید؛ برای دسته‌های مهم ۱۵۰+ کلمه متن معرفی + FAQ بنویسید.'
		);
		$r->table(
			'URLهای طولانی',
			array(
				'page'   => 'صفحه',
				'length' => 'طول (کاراکتر کدشده)',
				'fix'    => 'راهکار',
			),
			$long,
			'URL طولانی وجود ندارد.',
			'نامک‌های فارسی پس از Encode حدوداً ۶ برابر طولانی می‌شوند؛ نامک کوتاه و کلیدی انتخاب کنید.'
		);

		$r->checks( 'سئو تکنیکال پایه', self::technical_checks() );
		$r->score_from_checks();
		return $r->to_array();
	}

	/**
	 * Core technical checks.
	 *
	 * @return array
	 */
	public static function technical_checks() {
		global $wpdb;
		$c     = array();
		$types = God_Seo_Growth_Data::post_types_sql();

		$c[] = God_Seo_Growth_Report::check(
			'1' === (string) get_option( 'blog_public' ) ? 'pass' : 'fail',
			'قابلیت ایندکس کل سایت',
			'1' === (string) get_option( 'blog_public' ) ? 'سایت برای موتورهای جستجو باز است.' : 'گزینه «درخواست از موتورهای جستجو برای ایندکس نکردن» فعال است!',
			'تنظیمات > خواندن > تیک را بردارید.',
			array( 'priority' => 'very_high' )
		);
		$https = 0 === strpos( home_url(), 'https://' );
		$c[]   = God_Seo_Growth_Report::check( $https ? 'pass' : 'fail', 'HTTPS', $https ? 'آدرس سایت روی HTTPS است.' : 'آدرس سایت HTTP است.', 'SSL را فعال و آدرس وردپرس را به https تغییر دهید.', array( 'priority' => 'very_high' ) );

		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$site_host = wp_parse_url( site_url(), PHP_URL_HOST );
		$c[]       = God_Seo_Growth_Report::check( $home_host === $site_host ? 'pass' : 'warn', 'یکسانی دامنه (www / بدون www)', $home_host === $site_host ? 'آدرس سایت و وردپرس یکسان است.' : 'آدرس سایت و وردپرس دامنه متفاوت دارند.', 'هر دو آدرس را یکسان کنید و نسخه دیگر را ۳۰۱ کنید.', array( 'priority' => 'high' ) );

		$perma = (string) get_option( 'permalink_structure' );
		$c[]   = God_Seo_Growth_Report::check( '' !== $perma ? ( false === strpos( $perma, '%year%' ) ? 'pass' : 'warn' ) : 'fail', 'ساختار پیوند یکتا', '' !== $perma ? 'ساختار: ' . $perma : 'پیوند ساده (?p=) فعال است.', 'از ساختار /%postname%/ استفاده کنید.', array( 'priority' => 'high' ) );

		$sm = god_seo()->modules->is_active( 'sitemap' );
		$c[] = God_Seo_Growth_Report::check( $sm ? 'pass' : 'fail', 'نقشه سایت XML', $sm ? 'نقشه سایت فعال است: /sitemap_index.xml' : 'ماژول نقشه سایت غیرفعال است.', 'ماژول نقشه سایت را فعال و در سرچ کنسول ثبت کنید.', array( 'priority' => 'high' ) );

		$attach = (int) get_option( 'wp_attachment_pages_enabled', 0 );
		$c[]    = God_Seo_Growth_Report::check( $attach ? 'warn' : 'pass', 'صفحات پیوست (Attachment Pages)', $attach ? 'صفحات پیوست فعال‌اند و صفحات کم‌ارزش زیادی تولید می‌کنند.' : 'صفحات پیوست غیرفعال است.', 'گزینه wp_attachment_pages_enabled را صفر کنید یا اسنیپت «ریدایرکت پیوست به والد» را فعال کنید.', array( 'priority' => 'medium' ) );

		$noindex_search = (int) God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_search', 1 );
		$c[]            = God_Seo_Growth_Report::check( $noindex_search ? 'pass' : 'warn', 'noindex صفحات جستجوی داخلی', $noindex_search ? 'نتایج جستجوی داخلی noindex هستند.' : 'صفحات جستجو قابل ایندکس‌اند (ریسک اسپم و هدررفت بودجه خزش).', 'در «عنوان‌ها و متا» گزینه noindex جستجو را فعال کنید.', array( 'priority' => 'medium' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dup_titles = (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) GROUP BY post_title, post_type HAVING COUNT(*) > 1) t" );
		$no_desc    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_god_seo_description' WHERE p.post_status = 'publish' AND p.post_type IN ($types) AND (m.meta_value IS NULL OR m.meta_value = '')" );
		$total      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types)" );
		// phpcs:enable
		$c[] = God_Seo_Growth_Report::check( 0 === $dup_titles ? 'pass' : 'warn', 'عناوین تکراری', 0 === $dup_titles ? 'عنوان تکراری وجود ندارد.' : $dup_titles . ' عنوان تکراری پیدا شد.', 'برای هر صفحه عنوان یکتا بنویسید (تب کنیبالیزیشن را ببینید).', array( 'priority' => 'high' ) );
		$pct = $total ? round( $no_desc / $total * 100 ) : 0;
		$c[] = God_Seo_Growth_Report::check( $pct < 10 ? 'pass' : ( $pct < 50 ? 'warn' : 'fail' ), 'متای توضیحات اختصاصی', $no_desc . ' از ' . $total . ' صفحه (' . $pct . '%) متای اختصاصی ندارند و از قالب پیش‌فرض استفاده می‌کنند.', 'از «عملیات دسته‌ای AvalAI» برای تولید متای اختصاصی استفاده کنید.', array( 'priority' => 'medium' ) );

		$robots = God_Seo_Growth_Http::fetch( home_url( '/robots.txt' ), array( 'mobile' => false, 'timeout' => 10 ) );
		$has_sm = $robots['ok'] && false !== stripos( $robots['body'], 'sitemap:' );
		$c[]    = God_Seo_Growth_Report::check( $robots['ok'] && 200 === $robots['status'] ? ( $has_sm ? 'pass' : 'warn' ) : 'fail', 'robots.txt', $robots['ok'] && 200 === $robots['status'] ? ( $has_sm ? 'robots.txt در دسترس است و آدرس نقشه سایت را دارد.' : 'robots.txt در دسترس است اما خط Sitemap ندارد.' ) : 'robots.txt در دسترس نیست (کد ' . $robots['status'] . ').', 'خط Sitemap: ' . home_url( '/sitemap_index.xml' ) . ' را اضافه کنید.', array( 'priority' => 'high' ) );
		if ( $robots['ok'] && preg_match( '/^disallow:\s*\/\s*$/mi', $robots['body'] ) ) {
			$c[] = God_Seo_Growth_Report::check( 'fail', 'Disallow: / در robots.txt', 'کل سایت برای حداقل یک ربات مسدود است.', 'این خط را فقط برای ربات‌های ناخواسته نگه دارید.', array( 'priority' => 'very_high' ) );
		}
		if ( $robots['ok'] && preg_match( '/disallow:\s*\/wp-content\/(themes|plugins)/i', $robots['body'] ) ) {
			$c[] = God_Seo_Growth_Report::check( 'fail', 'مسدود بودن CSS/JS برای گوگل', 'مسیر themes یا plugins در robots.txt مسدود است؛ گوگل نمی‌تواند صفحه را رندر کند (JavaScript SEO).', 'Disallow مسیرهای /wp-content/themes و /wp-content/plugins را حذف کنید.', array( 'priority' => 'very_high' ) );
		}
		return $c;
	}
}
