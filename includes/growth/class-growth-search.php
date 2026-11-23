<?php
/**
 * Search performance intelligence: Search Console data (CSV import or API),
 * organic clicks, CTR opportunities, query-to-page mapping, cannibalization,
 * striking-distance keywords and keyword brainstorming.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Search {

	/**
	 * Expected CTR by position (blended industry curve, desktop+mobile).
	 *
	 * @var array
	 */
	private static $ctr_curve = array(
		1  => 0.28,
		2  => 0.155,
		3  => 0.11,
		4  => 0.08,
		5  => 0.065,
		6  => 0.05,
		7  => 0.04,
		8  => 0.033,
		9  => 0.028,
		10 => 0.025,
	);

	/* ==================================================================
	 * Data import
	 * ================================================================== */

	/**
	 * Import Search Console CSV/TSV text.
	 *
	 * @param string $text CSV text.
	 * @param bool   $replace Replace existing CSV rows.
	 * @return array{ok:bool,message:string,rows:int}
	 */
	public static function import_csv( $text, $replace = true ) {
		global $wpdb;
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$lines = array_values( array_filter( explode( "\n", $text ), 'strlen' ) );
		if ( count( $lines ) < 2 ) {
			return array(
				'ok'      => false,
				'message' => 'فایل خالی است یا سطر داده ندارد.',
				'rows'    => 0,
			);
		}
		$delim  = ( substr_count( $lines[0], "\t" ) > substr_count( $lines[0], ',' ) ) ? "\t" : ',';
		$header = array_map( array( __CLASS__, 'header_key' ), str_getcsv( $lines[0], $delim ) );
		if ( ! in_array( 'query', $header, true ) && ! in_array( 'page', $header, true ) ) {
			return array(
				'ok'      => false,
				'message' => 'ستون Query یا Page پیدا نشد. فایل خروجی «Performance» سرچ کنسول را بارگذاری کنید.',
				'rows'    => 0,
			);
		}

		if ( $replace ) {
			$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_gsc" ); // phpcs:ignore
		}

		$batch = array();
		$count = 0;
		$max   = min( count( $lines ), 25001 );
		for ( $i = 1; $i < $max; $i++ ) {
			$cells = str_getcsv( $lines[ $i ], $delim );
			$row   = array();
			foreach ( $header as $idx => $key ) {
				if ( $key && isset( $cells[ $idx ] ) ) {
					$row[ $key ] = trim( $cells[ $idx ] );
				}
			}
			if ( empty( $row['query'] ) && empty( $row['page'] ) ) {
				continue;
			}
			$batch[] = self::normalize_row( $row, 'csv' );
			$count++;
			if ( count( $batch ) >= 500 ) {
				self::flush_rows( $batch );
				$batch = array();
			}
		}
		if ( ! empty( $batch ) ) {
			self::flush_rows( $batch );
		}

		God_Seo_Growth_Data::flush_cache();
		update_option( 'god_seo_growth_gsc_meta', array( 'imported' => time(), 'rows' => $count, 'source' => 'csv' ), false );
		return array(
			'ok'      => true,
			'message' => sprintf( '%s ردیف داده سرچ کنسول وارد شد.', number_format( $count ) ),
			'rows'    => $count,
		);
	}

	/**
	 * Map a header label (English/Persian) to an internal key.
	 *
	 * @param string $label Header.
	 * @return string
	 */
	public static function header_key( $label ) {
		$l = God_Seo_Growth_Data::norm( $label );
		$map = array(
			'query'       => array( 'query', 'top queries', 'queries', 'keyword', 'keys', 'پرسمان', 'پرسمان های برتر', 'پرس و جو', 'پرسوجو', 'کوئری', 'عبارت', 'کلمه کلیدی' ),
			'page'        => array( 'page', 'top pages', 'pages', 'landing page', 'url', 'address', 'صفحه', 'صفحه های برتر', 'صفحات برتر', 'نشانی', 'آدرس' ),
			'clicks'      => array( 'clicks', 'click', 'کلیک', 'کلیک ها' ),
			'impressions' => array( 'impressions', 'impression', 'نمایش', 'نمایش ها', 'برداشت ها', 'ایمپرشن' ),
			'ctr'         => array( 'ctr', 'نرخ کلیک', 'نرخ کلیک ctr' ),
			'position'    => array( 'position', 'average position', 'avg position', 'موقعیت', 'جایگاه', 'میانگین موقعیت', 'رتبه' ),
		);
		foreach ( $map as $key => $aliases ) {
			foreach ( $aliases as $a ) {
				if ( $l === $a ) {
					return $key;
				}
			}
		}
		return '';
	}

	/**
	 * Parse localized numbers ("1,234", "3.5%", Persian digits).
	 *
	 * @param string $v Value.
	 * @return float
	 */
	private static function num( $v ) {
		$v = God_Seo_Helper::normalize_persian( (string) $v );
		$v = str_replace( array( ',', '٬', ' ', '%', '٪' ), '', $v );
		$v = str_replace( '٫', '.', $v );
		return is_numeric( $v ) ? (float) $v : 0.0;
	}

	/**
	 * Normalize a row ready for batched insert.
	 *
	 * @param array  $row    Row with query/page/clicks/impressions/ctr/position.
	 * @param string $source csv|api.
	 * @return array
	 */
	private static function normalize_row( $row, $source ) {
		$clicks = (int) self::num( isset( $row['clicks'] ) ? $row['clicks'] : 0 );
		$impr   = (int) self::num( isset( $row['impressions'] ) ? $row['impressions'] : 0 );
		$ctr    = isset( $row['ctr'] ) ? self::num( $row['ctr'] ) : 0;
		if ( isset( $row['ctr'] ) && ( false !== strpos( (string) $row['ctr'], '%' ) || $ctr > 1 ) ) {
			$ctr = $ctr / 100;
		}
		if ( ! $ctr && $impr ) {
			$ctr = $clicks / $impr;
		}
		$page = isset( $row['page'] ) ? esc_url_raw( $row['page'] ) : '';
		return array(
			'query'       => isset( $row['query'] ) ? mb_substr( sanitize_text_field( $row['query'] ), 0, 250 ) : '',
			'page'        => mb_substr( $page, 0, 500 ),
			'post_id'     => $page ? God_Seo_Growth_Data::path_to_post_id( $page ) : 0,
			'clicks'      => $clicks,
			'impressions' => $impr,
			'ctr'         => round( $ctr, 4 ),
			'position'    => round( self::num( isset( $row['position'] ) ? $row['position'] : 0 ), 2 ),
			'source'      => $source,
		);
	}

	/**
	 * Bulk-insert normalized GSC rows using multi-row SQL statements.
	 *
	 * @param array $rows Normalized row arrays.
	 */
	private static function flush_rows( $rows ) {
		global $wpdb;
		if ( empty( $rows ) ) {
			return;
		}
		$table        = $wpdb->prefix . 'god_seo_gsc';
		$placeholders = array();
		$values       = array();
		foreach ( $rows as $r ) {
			$placeholders[] = '(%s, %s, %d, %d, %d, %f, %f, %s)';
			$values[]       = $r['query'];
			$values[]       = $r['page'];
			$values[]       = (int) $r['post_id'];
			$values[]       = (int) $r['clicks'];
			$values[]       = (int) $r['impressions'];
			$values[]       = (float) $r['ctr'];
			$values[]       = (float) $r['position'];
			$values[]       = $r['source'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (query, page, post_id, clicks, impressions, ctr, position, source) VALUES " . implode( ', ', $placeholders ), $values ) );
	}

	/**
	 * Is a Search Console data set available?
	 *
	 * @return bool
	 */
	public static function has_data() {
		global $wpdb;
		if ( ! God_Seo_Growth_Data::table_ready( 'god_seo_gsc' ) ) {
			return false;
		}
		return (bool) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}god_seo_gsc LIMIT 1" ); // phpcs:ignore
	}

	/* ==================================================================
	 * Search Console API (service account, optional)
	 * ================================================================== */

	/**
	 * Is the service-account token_uri one of Google's two known token endpoints?
	 *
	 * @param string $uri token_uri from the service JSON.
	 * @return bool
	 */
	public static function valid_token_uri( $uri ) {
		return in_array( $uri, array( 'https://oauth2.googleapis.com/token', 'https://accounts.google.com/o/oauth2/token' ), true );
	}

	/**
	 * Get an OAuth token for the configured service account.
	 *
	 * @return string|WP_Error
	 */
	private static function api_token() {
		$cached = get_transient( 'god_seo_gsc_token' );
		if ( $cached ) {
			return $cached;
		}
		$s   = God_Seo_Growth_Data::settings();
		$key = json_decode( (string) $s['gsc_service_json'], true );
		if ( empty( $key['client_email'] ) || empty( $key['private_key'] ) ) {
			return new WP_Error( 'no_key', 'کلید سرویس اکانت گوگل تنظیم نشده است.' );
		}
		if ( empty( $key['token_uri'] ) ) {
			$key['token_uri'] = 'https://oauth2.googleapis.com/token';
		}
		if ( ! self::valid_token_uri( $key['token_uri'] ) ) {
			return new WP_Error( 'bad_token_uri', 'آدرس token_uri در کلید سرویس معتبر نیست؛ فقط نقطه‌های توکن گوگل مجاز است.' );
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'no_openssl', 'افزونه OpenSSL روی سرور فعال نیست.' );
		}
		$now    = time();
		$b64    = function ( $data ) {
			return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
		};
		$header = $b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = $b64(
			wp_json_encode(
				array(
					'iss'   => $key['client_email'],
					'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
					'aud'   => $key['token_uri'],
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$sig = '';
		if ( ! openssl_sign( $header . '.' . $claims, $sig, $key['private_key'], 'sha256WithRSAEncryption' ) ) {
			return new WP_Error( 'sign', 'امضای JWT ناموفق بود؛ کلید خصوصی معتبر نیست.' );
		}
		$resp = wp_remote_post(
			$key['token_uri'],
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $header . '.' . $claims . '.' . $b64( $sig ),
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $body['access_token'] ) ) {
			return new WP_Error( 'token', 'دریافت توکن گوگل ناموفق بود: ' . ( isset( $body['error_description'] ) ? $body['error_description'] : wp_remote_retrieve_response_code( $resp ) ) );
		}
		set_transient( 'god_seo_gsc_token', $body['access_token'], 3000 );
		return $body['access_token'];
	}

	/**
	 * Property URL (configured or home URL).
	 *
	 * @return string
	 */
	private static function property() {
		$s = God_Seo_Growth_Data::settings();
		return ! empty( $s['gsc_property'] ) ? $s['gsc_property'] : trailingslashit( home_url() );
	}

	/**
	 * Pull the last 28 days (query × page) from the API.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function sync_api() {
		global $wpdb;
		$token = self::api_token();
		if ( is_wp_error( $token ) ) {
			return array(
				'ok'      => false,
				'message' => $token->get_error_message(),
			);
		}
		$end   = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
		$start = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$resp  = wp_remote_post(
			'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( self::property() ) . '/searchAnalytics/query',
			array(
				'timeout' => 40,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'startDate'  => $start,
						'endDate'    => $end,
						'dimensions' => array( 'query', 'page' ),
						'rowLimit'   => 10000,
					)
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array(
				'ok'      => false,
				'message' => $resp->get_error_message(),
			);
		}
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return array(
				'ok'      => false,
				'message' => 'خطای Search Console API: ' . ( isset( $body['error']['message'] ) ? $body['error']['message'] : wp_remote_retrieve_response_code( $resp ) ),
			);
		}
		$wpdb->query( "DELETE FROM {$wpdb->prefix}god_seo_gsc" ); // phpcs:ignore
		$n     = 0;
		$batch = array();
		foreach ( isset( $body['rows'] ) ? $body['rows'] : array() as $r ) {
			$batch[] = self::normalize_row(
				array(
					'query'       => $r['keys'][0],
					'page'        => $r['keys'][1],
					'clicks'      => $r['clicks'],
					'impressions' => $r['impressions'],
					'ctr'         => $r['ctr'],
					'position'    => $r['position'],
				),
				'api'
			);
			$n++;
			if ( count( $batch ) >= 500 ) {
				self::flush_rows( $batch );
				$batch = array();
			}
		}
		if ( ! empty( $batch ) ) {
			self::flush_rows( $batch );
		}
		God_Seo_Growth_Data::flush_cache();
		update_option( 'god_seo_growth_gsc_meta', array( 'imported' => time(), 'rows' => $n, 'source' => 'api', 'range' => $start . ' → ' . $end ), false );
		return array(
			'ok'      => true,
			'message' => sprintf( '%s ردیف از Search Console API همگام شد (%s تا %s).', number_format( $n ), $start, $end ),
		);
	}

	/**
	 * Daily cron hook.
	 */
	public static function maybe_sync_api() {
		$s = God_Seo_Growth_Data::settings();
		if ( ! empty( $s['gsc_service_json'] ) ) {
			self::sync_api();
		}
	}

	/**
	 * URL Inspection API for a batch of important URLs.
	 *
	 * @param int $limit URLs per run.
	 * @return array{ok:bool,message:string}
	 */
	public static function inspect_urls( $limit = 15 ) {
		$token = self::api_token();
		if ( is_wp_error( $token ) ) {
			return array(
				'ok'      => false,
				'message' => $token->get_error_message(),
			);
		}
		$ids  = God_Seo_Growth_Data::important_post_ids( 200 );
		$done = 0;
		$fail = '';
		foreach ( $ids as $id ) {
			$prev = get_post_meta( $id, '_god_seo_gsc_inspect', true );
			if ( is_array( $prev ) && ! empty( $prev['time'] ) && $prev['time'] > time() - 7 * DAY_IN_SECONDS ) {
				continue;
			}
			$resp = wp_remote_post(
				'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',
				array(
					'timeout' => 20,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'inspectionUrl' => get_permalink( $id ),
							'siteUrl'       => self::property(),
						)
					),
				)
			);
			if ( is_wp_error( $resp ) ) {
				$fail = $resp->get_error_message();
				break;
			}
			$body = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( empty( $body['inspectionResult']['indexStatusResult'] ) ) {
				$fail = isset( $body['error']['message'] ) ? $body['error']['message'] : 'پاسخ نامعتبر';
				break;
			}
			$r = $body['inspectionResult']['indexStatusResult'];
			update_post_meta(
				$id,
				'_god_seo_gsc_inspect',
				array(
					'verdict'   => isset( $r['verdict'] ) ? $r['verdict'] : '',
					'coverage'  => isset( $r['coverageState'] ) ? $r['coverageState'] : '',
					'robots'    => isset( $r['robotsTxtState'] ) ? $r['robotsTxtState'] : '',
					'crawled'   => isset( $r['lastCrawlTime'] ) ? $r['lastCrawlTime'] : '',
					'canonical' => isset( $r['googleCanonical'] ) ? $r['googleCanonical'] : '',
					'time'      => time(),
				)
			);
			$done++;
			if ( $done >= $limit ) {
				break;
			}
		}
		God_Seo_Growth_Data::flush_cache();
		return array(
			'ok'      => '' === $fail,
			'message' => sprintf( '%d آدرس با URL Inspection API بررسی شد.', $done ) . ( $fail ? ' خطا: ' . $fail : '' ),
		);
	}

	/* ==================================================================
	 * Analysis helpers
	 * ================================================================== */

	/**
	 * Expected CTR for a position.
	 *
	 * @param float $pos Position.
	 * @return float
	 */
	public static function expected_ctr( $pos ) {
		$p = max( 1, (int) round( $pos ) );
		return isset( self::$ctr_curve[ $p ] ) ? self::$ctr_curve[ $p ] : ( $p <= 20 ? 0.01 : 0.004 );
	}

	/**
	 * Aggregated page rows.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function pages( $limit = 500 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT page, MAX(post_id) AS post_id, SUM(clicks) AS clicks, SUM(impressions) AS impressions,
					SUM(position * impressions) / NULLIF(SUM(impressions),0) AS position, COUNT(DISTINCT query) AS queries
				 FROM {$wpdb->prefix}god_seo_gsc WHERE page <> '' GROUP BY page ORDER BY clicks DESC, impressions DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Aggregated query rows.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function queries( $limit = 2000 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT query, SUM(clicks) AS clicks, SUM(impressions) AS impressions,
					SUM(position * impressions) / NULLIF(SUM(impressions),0) AS position, COUNT(DISTINCT page) AS pages
				 FROM {$wpdb->prefix}god_seo_gsc WHERE query <> '' GROUP BY query ORDER BY impressions DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Display label for a page URL.
	 *
	 * @param string $url URL.
	 * @param int    $post_id Post ID.
	 * @return array link cell
	 */
	private static function page_cell( $url, $post_id = 0 ) {
		$label = $post_id ? get_the_title( $post_id ) : rawurldecode( God_Seo_Growth_Data::url_path( $url ) );
		return God_Seo_Growth_Report::link( mb_substr( $label ? $label : $url, 0, 70 ), $url );
	}

	/**
	 * Common "no data" form block for search reports.
	 *
	 * @param God_Seo_Growth_Report $r Report.
	 */
	public static function add_import_forms( $r ) {
		$meta = get_option( 'god_seo_growth_gsc_meta', array() );
		$s    = God_Seo_Growth_Data::settings();
		$r->form(
			'ورود داده سرچ کنسول (CSV)',
			'gsc_import',
			array(
				array(
					'name'   => 'csv',
					'label'  => 'فایل CSV خروجی Performance (Query/Page/Clicks/Impressions/CTR/Position)',
					'type'   => 'file',
					'accept' => '.csv,.tsv,.txt',
				),
				array(
					'name'    => 'replace',
					'label'   => 'جایگزینی داده قبلی',
					'type'    => 'checkbox',
					'value'   => 1,
				),
			),
			'بارگذاری و تحلیل',
			'بهترین حالت: خروجی ترکیبی Query + Page (از Looker Studio، Search Analytics for Sheets یا API). خروجی Queries.csv یا Pages.csv خود سرچ کنسول هم پذیرفته می‌شود.' . ( ! empty( $meta['imported'] ) ? ' آخرین ورود: ' . wp_date( 'Y-m-d H:i', $meta['imported'] ) . ' — ' . number_format( (int) $meta['rows'] ) . ' ردیف (' . $meta['source'] . ')' : '' )
		);
		$r->form(
			'اتصال خودکار Search Console API (اختیاری)',
			'gsc_api_save',
			array(
				array(
					'name'        => 'gsc_property',
					'label'       => 'آدرس پراپرتی (مثل https://example.com/ یا sc-domain:example.com)',
					'type'        => 'text',
					'value'       => $s['gsc_property'],
					'placeholder' => trailingslashit( home_url() ),
				),
				array(
					'name'        => 'gsc_service_json',
					'label'       => 'JSON کلید Service Account (ایمیل سرویس اکانت را در سرچ کنسول به‌عنوان کاربر اضافه کنید)',
					'type'        => 'textarea',
					'placeholder' => ! empty( $s['gsc_service_json'] ) ? '✓ کلید ذخیره شده است — برای تغییر، JSON جدید را وارد کنید.' : '{ "type": "service_account", ... }',
				),
			),
			'ذخیره و همگام‌سازی',
			'همگام‌سازی روزانه خودکار انجام می‌شود و URL Inspection API هم برای تشخیص URLهای ایندکس‌نشده فعال می‌شود. توجه: اگر سرور در ایران است، ممکن است دسترسی به APIهای گوگل محدود باشد؛ در این صورت از ورود CSV استفاده کنید.'
		);
	}

	/* ==================================================================
	 * Reports
	 * ================================================================== */

	/**
	 * Organic clicks & page monitoring dashboard.
	 *
	 * @return array
	 */
	public static function report_performance() {
		$r = new God_Seo_Growth_Report( 'ترافیک ارگانیک و مانیتورینگ صفحات', 'کلیک‌های جستجو (Search Console) + بازدید واقعی ثبت‌شده توسط GOD Statistics؛ صفحات رو به رشد و در حال افت را زودتر از رقبا ببینید.' );

		// First-party tracker numbers.
		$today = current_time( 'Y-m-d' );
		$cur   = God_Seo_Growth_Tracker::channel_totals( gmdate( 'Y-m-d', strtotime( $today ) - 6 * DAY_IN_SECONDS ), $today );
		$prev  = God_Seo_Growth_Tracker::channel_totals( gmdate( 'Y-m-d', strtotime( $today ) - 13 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', strtotime( $today ) - 7 * DAY_IN_SECONDS ) );
		$o_cur = isset( $cur['organic'] ) ? $cur['organic']['entries'] : 0;
		$o_prv = isset( $prev['organic'] ) ? $prev['organic']['entries'] : 0;
		$a_cur = isset( $cur['ai'] ) ? $cur['ai']['entries'] : 0;
		$delta = $o_prv > 0 ? round( ( $o_cur - $o_prv ) / $o_prv * 100 ) : null;

		$r->kpi( 'ورودی ارگانیک ۷ روز اخیر', $o_cur, 'brand', null === $delta ? 'داده هفته قبل موجود نیست' : ( $delta >= 0 ? '+' : '' ) . $delta . '% نسبت به هفته قبل' );
		$r->kpi( 'ورودی از جستجوی هوش مصنوعی (۷ روز)', $a_cur, 'brand', 'ChatGPT، Perplexity، Gemini، Copilot...' );

		$has = self::has_data();
		if ( $has ) {
			global $wpdb;
			$tot = $wpdb->get_row( "SELECT SUM(clicks) c, SUM(impressions) i, SUM(position*impressions)/NULLIF(SUM(impressions),0) p FROM {$wpdb->prefix}god_seo_gsc WHERE query <> '' OR page <> ''", ARRAY_A ); // phpcs:ignore
			$ctr = $tot['i'] > 0 ? $tot['c'] / $tot['i'] * 100 : 0;
			$r->kpi( 'کلیک‌های جستجو (Search Console)', (int) $tot['c'], 'good' );
			$r->kpi( 'نمایش (Impressions)', (int) $tot['i'], 'neutral' );
			$r->kpi( 'CTR میانگین', round( $ctr, 2 ) . '%', $ctr >= 3 ? 'good' : 'warn' );
			$r->kpi( 'میانگین جایگاه', round( (float) $tot['p'], 1 ), (float) $tot['p'] <= 10 ? 'good' : 'warn' );
		}

		// Daily organic trend.
		$daily = God_Seo_Growth_Tracker::daily_channels( 14 );
		$bars  = array();
		foreach ( $daily as $day => $chs ) {
			$bars[] = array(
				'label' => $day,
				'value' => isset( $chs['organic'] ) ? $chs['organic']['entries'] : 0,
				'tone'  => 'brand',
			);
		}
		$r->bars( 'روند روزانه ورودی ارگانیک (۱۴ روز)', $bars, 'ورودی', empty( $bars ) ? 'هنوز داده‌ای ثبت نشده؛ ماژول «GOD Statistics» را فعال نگه دارید (داده هر ۵ دقیقه تجمیع می‌شود).' : '' );

		// Channel split.
		$labels = array(
			'organic'  => 'جستجوی ارگانیک',
			'ai'       => 'جستجوی هوش مصنوعی',
			'social'   => 'شبکه‌های اجتماعی',
			'referral' => 'ارجاعی (بک‌لینک)',
			'paid'     => 'تبلیغات',
			'email'    => 'ایمیل',
			'direct'   => 'مستقیم',
		);
		$split = array();
		foreach ( $labels as $k => $label ) {
			if ( ! empty( $cur[ $k ]['entries'] ) ) {
				$split[] = array(
					'label' => $label,
					'value' => $cur[ $k ]['entries'],
					'tone'  => 'organic' === $k || 'ai' === $k ? 'good' : 'neutral',
				);
			}
		}
		$r->bars( 'سهم کانال‌های ورودی (۷ روز)', $split, 'ورودی' );

		// Page monitoring: gainers & decliners.
		$trends    = God_Seo_Growth_Tracker::page_trends( 'organic', 300 );
		$decliners = array();
		$gainers   = array();
		foreach ( $trends as $t ) {
			$c = (int) $t['cur'];
			$p = (int) $t['prev'];
			$label = $t['post_id'] ? get_the_title( $t['post_id'] ) : rawurldecode( $t['path'] );
			$row   = array(
				'page'   => God_Seo_Growth_Report::link( mb_substr( $label, 0, 70 ), home_url( $t['path'] ) ),
				'cur'    => $c,
				'prev'   => $p,
				'change' => $p > 0 ? God_Seo_Growth_Report::badge( ( $c >= $p ? '+' : '' ) . round( ( $c - $p ) / $p * 100 ) . '%', $c >= $p ? 'good' : 'bad' ) : God_Seo_Growth_Report::badge( 'جدید', 'good' ),
			);
			if ( $p >= 5 && $c < $p * 0.7 ) {
				$row['advice']  = 'بررسی کنید: افت رتبه؟ کنیبالیزیشن؟ تغییر عنوان یا محتوای رقیب؟ صفحه را به‌روزرسانی و لینک داخلی تقویت کنید.';
				$decliners[]    = $row;
			} elseif ( $c >= 3 && $c > $p * 1.3 ) {
				$row['advice'] = 'روند مثبت؛ با لینک داخلی از صفحات پربازدید و افزودن FAQ رشد را تثبیت کنید.';
				$gainers[]     = $row;
			}
		}
		$cols = array(
			'page'   => 'صفحه',
			'cur'    => '۷ روز اخیر',
			'prev'   => '۷ روز قبل',
			'change' => 'تغییر',
			'advice' => 'اقدام پیشنهادی',
		);
		$r->table( 'هشدار افت ترافیک صفحات (Decliners)', $cols, array_slice( $decliners, 0, 30 ), 'صفحه‌ای با افت معنادار پیدا نشد.' );
		$r->table( 'صفحات رو به رشد (Gainers)', $cols, array_slice( $gainers, 0, 30 ), 'هنوز صفحه رو به رشدی ثبت نشده است.' );

		if ( $has ) {
			$rows = array();
			foreach ( self::pages( 25 ) as $p ) {
				$rows[] = array(
					'page'        => self::page_cell( $p['page'], (int) $p['post_id'] ),
					'clicks'      => (int) $p['clicks'],
					'impressions' => (int) $p['impressions'],
					'ctr'         => $p['impressions'] > 0 ? round( $p['clicks'] / $p['impressions'] * 100, 2 ) . '%' : '0%',
					'position'    => round( (float) $p['position'], 1 ),
					'queries'     => (int) $p['queries'],
				);
			}
			$r->table(
				'صفحات برتر بر اساس کلیک ارگانیک',
				array(
					'page'        => 'صفحه',
					'clicks'      => 'کلیک',
					'impressions' => 'نمایش',
					'ctr'         => 'CTR',
					'position'    => 'جایگاه',
					'queries'     => 'تعداد کوئری',
				),
				$rows
			);
		}
		self::add_import_forms( $r );
		return $r->to_array();
	}

	/**
	 * CTR opportunities: pages/queries under the expected CTR for their position.
	 *
	 * @return array
	 */
	public static function report_ctr() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'فرصت‌های بهبود CTR (عنوان و نمایش در نتایج)', 'کوئری‌هایی که جایگاه خوبی دارند اما کمتر از حد انتظار کلیک می‌گیرند. با بازنویسی عنوان، متا و افزودن اسکیما (ستاره، FAQ، قیمت) کلیک بیشتری بگیرید.' );
		if ( ! self::has_data() ) {
			$r->note( 'داده سرچ کنسول لازم است', 'برای این تحلیل، خروجی Performance سرچ کنسول را وارد کنید یا API را متصل کنید.', 'warn' );
			self::add_import_forms( $r );
			return $r->to_array();
		}
		$s    = God_Seo_Growth_Data::settings();
		$min  = (int) $s['ctr_min_impr'];
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT query, page, MAX(post_id) post_id, SUM(clicks) clicks, SUM(impressions) impressions, SUM(position*impressions)/NULLIF(SUM(impressions),0) position
				 FROM {$wpdb->prefix}god_seo_gsc WHERE impressions >= %d GROUP BY query, page HAVING position <= 15 ORDER BY impressions DESC LIMIT 1500",
				$min
			),
			ARRAY_A
		);
		$opps     = array();
		$lost_sum = 0;
		foreach ( (array) $rows as $row ) {
			$impr = (int) $row['impressions'];
			$ctr  = $impr ? $row['clicks'] / $impr : 0;
			$exp  = self::expected_ctr( (float) $row['position'] );
			if ( $ctr >= $exp * 0.75 ) {
				continue;
			}
			$gain      = (int) round( $impr * ( $exp - $ctr ) );
			$lost_sum += $gain;
			$opps[]    = array(
				'query'    => '' !== $row['query'] ? $row['query'] : '—',
				'page'     => '' !== $row['page'] ? self::page_cell( $row['page'], (int) $row['post_id'] ) : '—',
				'position' => round( (float) $row['position'], 1 ),
				'impr'     => $impr,
				'ctr'      => round( $ctr * 100, 2 ) . '%',
				'expected' => round( $exp * 100, 1 ) . '%',
				'gain'     => God_Seo_Growth_Report::badge( '+' . number_format( $gain ), 'good' ),
				'_gain'    => $gain,
				'_args'    => array(
					'post_id' => (int) $row['post_id'],
					'query'   => $row['query'],
					'page'    => $row['page'],
				),
			);
		}
		usort(
			$opps,
			function ( $a, $b ) {
				return $b['_gain'] - $a['_gain'];
			}
		);
		$r->kpi( 'تعداد فرصت CTR', count( $opps ), count( $opps ) ? 'warn' : 'good' );
		$r->kpi( 'کلیک بالقوه از دست رفته', $lost_sum, 'bad', 'در بازه داده واردشده' );
		$r->table(
			'فرصت‌ها (مرتب‌شده بر اساس کلیک قابل‌کسب)',
			array(
				'query'    => 'کوئری',
				'page'     => 'صفحه',
				'position' => 'جایگاه',
				'impr'     => 'نمایش',
				'ctr'      => 'CTR فعلی',
				'expected' => 'CTR مورد انتظار',
				'gain'     => 'کلیک قابل‌کسب',
			),
			array_slice( $opps, 0, 60 ),
			'فرصت CTR معناداری پیدا نشد؛ عالی است!',
			'',
			array(
				array(
					'label'  => 'پیشنهاد عنوان',
					'action' => 'ctr_titles',
				),
				array(
					'label'  => 'عنوان با AI',
					'action' => 'ai_ctr_titles',
					'ai'     => true,
				),
			)
		);
		$r->note(
			'چک‌لیست افزایش CTR',
			array(
				'کلمه کلیدی کوئری را در ابتدای عنوان بیاورید و عنوان را زیر ۶۰ کاراکتر نگه دارید.',
				'از اعداد، سال شمسی (%jyear%)، قیمت، «ارسال رایگان» یا «ضمانت اصالت» در عنوان محصولات استفاده کنید.',
				'متای توضیحات را با یک مزیت رقابتی + فراخوان به اقدام (CTA) بنویسید.',
				'اسکیمای Product (قیمت/موجودی/امتیاز) و FAQ را برای نمایش Rich Result فعال کنید.',
				'اگر Google عنوان شما را بازنویسی می‌کند، H1 و عنوان را هم‌راستا کنید.',
			),
			'info'
		);
		return $r->to_array();
	}

	/**
	 * Query-to-page mapping (and focus keyword alignment).
	 *
	 * @return array
	 */
	public static function report_mapping() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'نگاشت کوئری به صفحه (Query-to-Page Mapping)', 'کشف اینکه گوگل هر صفحه را برای چه عباراتی نشان می‌دهد، هم‌راستایی با کلمه کلیدی کانونی و رقابت/هم‌پوشانی صفحات روی یک کوئری.' );
		if ( ! self::has_data() ) {
			$r->note( 'داده سرچ کنسول لازم است', 'برای نگاشت دقیق، خروجی ترکیبی Query + Page را وارد کنید.', 'warn' );
			self::add_import_forms( $r );
			return $r->to_array();
		}
		$pages = self::pages( 150 );
		$rows  = array();
		$miss  = 0;
		foreach ( $pages as $p ) {
			$top = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT query FROM {$wpdb->prefix}god_seo_gsc WHERE page = %s AND query <> '' ORDER BY clicks DESC, impressions DESC LIMIT 4",
					$p['page']
				)
			);
			$pid   = (int) $p['post_id'];
			$focus = $pid ? God_Seo_Growth_Data::focus_keywords( $pid ) : array();
			$align = God_Seo_Growth_Report::badge( 'نامشخص', 'neutral' );
			if ( $pid && empty( $focus ) ) {
				$align = God_Seo_Growth_Report::badge( 'بدون کلمه کانونی', 'warn' );
				$miss++;
			} elseif ( $focus ) {
				$hit = false;
				foreach ( $top as $q ) {
					if ( false !== mb_strpos( God_Seo_Growth_Data::norm( $q ), God_Seo_Growth_Data::norm( $focus[0] ) ) || false !== mb_strpos( God_Seo_Growth_Data::norm( $focus[0] ), God_Seo_Growth_Data::norm( $q ) ) ) {
						$hit = true;
						break;
					}
				}
				$align = $hit ? God_Seo_Growth_Report::badge( 'هم‌راستا', 'good' ) : God_Seo_Growth_Report::badge( 'ناهم‌راستا', 'bad' );
				if ( ! $hit ) {
					$miss++;
				}
			}
			$rows[] = array(
				'page'    => self::page_cell( $p['page'], $pid ),
				'focus'   => $focus ? $focus[0] : '—',
				'queries' => implode( ' • ', $top ),
				'clicks'  => (int) $p['clicks'],
				'align'   => $align,
			);
		}
		$r->kpi( 'صفحات دارای داده', count( $pages ) );
		$r->kpi( 'ناهم‌راستا / بدون کلمه کانونی', $miss, $miss ? 'warn' : 'good' );
		$r->table(
			'صفحه ← کوئری‌های برتر',
			array(
				'page'    => 'صفحه',
				'focus'   => 'کلمه کلیدی کانونی',
				'queries' => 'کوئری‌های برتر در گوگل',
				'clicks'  => 'کلیک',
				'align'   => 'وضعیت',
			),
			$rows,
			'',
			'«ناهم‌راستا» یعنی گوگل صفحه را برای عبارات دیگری رتبه می‌دهد؛ یا کلمه کانونی را به عبارت پرکلیک تغییر دهید یا محتوا را حول کلمه هدف تقویت کنید.'
		);

		// Query → multiple pages (overlap).
		$multi = $wpdb->get_results(
			"SELECT query, COUNT(DISTINCT page) pages, SUM(impressions) impressions, SUM(clicks) clicks FROM {$wpdb->prefix}god_seo_gsc WHERE query <> '' AND page <> '' GROUP BY query HAVING pages > 1 ORDER BY impressions DESC LIMIT 40", // phpcs:ignore
			ARRAY_A
		);
		$r->table(
			'کوئری ← چند صفحه (هم‌پوشانی)',
			array(
				'query'       => 'کوئری',
				'pages'       => 'تعداد صفحات رقیب',
				'impressions' => 'نمایش',
				'clicks'      => 'کلیک',
			),
			(array) $multi,
			'هیچ کوئری با چند صفحه رقیب پیدا نشد.',
			'تحلیل کامل و راهکار در تب «کنیبالیزیشن» آمده است.'
		);
		return $r->to_array();
	}

	/**
	 * Keyword cannibalization (Search Console + internal focus keyword/title overlaps).
	 *
	 * @return array
	 */
	public static function report_cannibalization() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'تحلیل و استفاده از کنیبالیزیشن کلمات کلیدی', 'وقتی چند صفحه روی یک عبارت رقابت می‌کنند، اعتبار تقسیم می‌شود. این ابزار صفحه اصلی را تشخیص می‌دهد و برای بقیه راهکار (ادغام، ریدایرکت، کنونیکال، تمایز نیت یا لینک داخلی) پیشنهاد می‌کند.' );

		$cases = array();
		if ( self::has_data() ) {
			$queries = $wpdb->get_col( "SELECT query FROM {$wpdb->prefix}god_seo_gsc WHERE query <> '' AND page <> '' GROUP BY query HAVING COUNT(DISTINCT page) > 1 ORDER BY SUM(impressions) DESC LIMIT 80" ); // phpcs:ignore
			$grouped = array();
			if ( ! empty( $queries ) ) {
				$q_ph     = implode( ',', array_fill( 0, count( $queries ), '%s' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$all_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT query, page, MAX(post_id) post_id, SUM(clicks) clicks, SUM(impressions) impressions, SUM(position*impressions)/NULLIF(SUM(impressions),0) position
						 FROM {$wpdb->prefix}god_seo_gsc WHERE query IN ({$q_ph}) AND page <> '' GROUP BY query, page ORDER BY clicks DESC, impressions DESC",
						$queries
					),
					ARRAY_A
				);
				foreach ( (array) $all_rows as $ar ) {
					$grouped[ $ar['query'] ][] = $ar;
				}
			}
			foreach ( $queries as $q ) {
				$pages = isset( $grouped[ $q ] ) ? $grouped[ $q ] : array();
				if ( count( $pages ) < 2 ) {
					continue;
				}
				$total = array_sum( wp_list_pluck( $pages, 'impressions' ) );
				// Only real competition: at least two pages with ≥10% of impressions and within top 30.
				$serious = array_filter(
					$pages,
					function ( $p ) use ( $total ) {
						return $total > 0 && $p['impressions'] / $total >= 0.1 && (float) $p['position'] <= 30;
					}
				);
				if ( count( $serious ) < 2 ) {
					continue;
				}
				$primary = reset( $pages );
				$others  = array_slice( $pages, 1 );
				$labels  = array();
				foreach ( $others as $o ) {
					$labels[] = ( $o['post_id'] ? get_the_title( $o['post_id'] ) : rawurldecode( God_Seo_Growth_Data::url_path( $o['page'] ) ) ) . ' (#' . round( (float) $o['position'], 1 ) . ')';
				}
				$pos_gap = abs( (float) $primary['position'] - (float) $others[0]['position'] );
				if ( $pos_gap < 3 ) {
					$advice = 'دو صفحه هم‌وزن هستند: محتوای ضعیف‌تر را در صفحه اصلی ادغام و ۳۰۱ کنید، یا نیت جستجو را کاملاً متمایز کنید.';
				} elseif ( (int) $others[0]['clicks'] > 0 ) {
					$advice = 'صفحه دوم هم کلیک می‌گیرد: نیت را متمایز کنید (اطلاعاتی در برابر خرید) و از صفحه دوم با انکر دقیق به صفحه اصلی لینک دهید.';
				} else {
					$advice = 'صفحه دوم فقط نمایش می‌گیرد: کلمه کانونی آن را تغییر دهید یا با کنونیکال/لینک داخلی سیگنال را به صفحه اصلی بدهید.';
				}
				$cases[] = array(
					'query'   => $q,
					'primary' => self::page_cell( $primary['page'], (int) $primary['post_id'] ),
					'others'  => implode( ' • ', $labels ),
					'impr'    => (int) $total,
					'severity' => God_Seo_Growth_Report::badge( $pos_gap < 3 ? 'بالا' : 'متوسط', $pos_gap < 3 ? 'bad' : 'warn' ),
					'advice'  => $advice,
				);
			}
		}

		// Internal: duplicate primary focus keywords.
		$types = God_Seo_Growth_Data::post_types_sql();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$kw_rows = $wpdb->get_results( "SELECT p.ID, p.post_title, pm.meta_value kw FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_god_seo_keywords' WHERE p.post_status = 'publish' AND p.post_type IN ($types) AND pm.meta_value <> '' LIMIT 3000", ARRAY_A );
		$groups  = array();
		foreach ( (array) $kw_rows as $row ) {
			$kws = preg_split( '/[,،\n]+/u', $row['kw'] );
			$key = God_Seo_Growth_Data::norm( trim( $kws[0] ) );
			if ( '' !== $key ) {
				$groups[ $key ][] = $row;
			}
		}
		$internal = array();
		foreach ( $groups as $kw => $posts ) {
			if ( count( $posts ) < 2 ) {
				continue;
			}
			$links = array();
			foreach ( $posts as $p ) {
				$links[] = $p['post_title'];
			}
			$internal[] = array(
				'keyword' => $kw,
				'count'   => count( $posts ),
				'posts'   => implode( ' • ', array_slice( $links, 0, 6 ) ),
				'advice'  => 'یک صفحه را «صفحه اصلی» این کلمه کنید؛ برای بقیه کلمه کانونی متفاوت (long-tail) تعیین و به صفحه اصلی لینک دهید.',
			);
		}

		// Internal: near-duplicate titles (token Jaccard ≥ 0.8).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$titles = $wpdb->get_results( "SELECT ID, post_title, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) ORDER BY post_date DESC LIMIT 400", ARRAY_A );
		$tokens = array();
		foreach ( (array) $titles as $t ) {
			$words = array_filter( explode( ' ', God_Seo_Growth_Data::norm( $t['post_title'] ) ), function ( $w ) {
				return mb_strlen( $w ) > 1;
			} );
			$tokens[ $t['ID'] ] = array_unique( $words );
		}
		$similar = array();
		$n       = count( $titles );
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				if ( $titles[ $i ]['post_type'] !== $titles[ $j ]['post_type'] ) {
					continue;
				}
				$a = $tokens[ $titles[ $i ]['ID'] ];
				$b = $tokens[ $titles[ $j ]['ID'] ];
				if ( count( $a ) < 2 || count( $b ) < 2 ) {
					continue;
				}
				$inter = count( array_intersect( $a, $b ) );
				$union = count( array_unique( array_merge( $a, $b ) ) );
				if ( $union && $inter / $union >= 0.8 ) {
					$similar[] = array(
						'a'     => God_Seo_Growth_Report::link( $titles[ $i ]['post_title'], get_permalink( $titles[ $i ]['ID'] ) ),
						'b'     => God_Seo_Growth_Report::link( $titles[ $j ]['post_title'], get_permalink( $titles[ $j ]['ID'] ) ),
						'score' => round( $inter / $union * 100 ) . '%',
					);
					if ( count( $similar ) >= 40 ) {
						break 2;
					}
				}
			}
		}

		$r->kpi( 'کنیبالیزیشن در گوگل', count( $cases ), count( $cases ) ? 'bad' : 'good' );
		$r->kpi( 'کلمه کانونی تکراری', count( $internal ), count( $internal ) ? 'warn' : 'good' );
		$r->kpi( 'عناوین بسیار مشابه', count( $similar ), count( $similar ) ? 'warn' : 'good' );

		$r->table(
			'کنیبالیزیشن واقعی در نتایج گوگل',
			array(
				'query'    => 'کوئری',
				'primary'  => 'صفحه اصلی (بیشترین کلیک)',
				'others'   => 'صفحات رقیب (جایگاه)',
				'impr'     => 'نمایش',
				'severity' => 'شدت',
				'advice'   => 'راهکار',
			),
			$cases,
			self::has_data() ? 'کنیبالیزیشن جدی پیدا نشد.' : 'برای این بخش داده سرچ کنسول را وارد کنید.'
		);
		$r->table(
			'کلمه کلیدی کانونی مشترک بین چند صفحه',
			array(
				'keyword' => 'کلمه کلیدی',
				'count'   => 'تعداد',
				'posts'   => 'صفحات',
				'advice'  => 'راهکار',
			),
			$internal,
			'هیچ کلمه کانونی تکراری وجود ندارد.'
		);
		$r->table(
			'عناوین تقریباً یکسان (ریسک رقابت داخلی)',
			array(
				'a'     => 'صفحه الف',
				'b'     => 'صفحه ب',
				'score' => 'شباهت',
			),
			$similar,
			'عنوان تکراری پیدا نشد.'
		);
		$r->note(
			'استفاده هوشمند از کنیبالیزیشن',
			array(
				'کنیبالیزیشن همیشه بد نیست: اگر دو صفحه با نیت متفاوت (مقاله راهنما + صفحه محصول) هر دو در صفحه اول باشند، SERP بیشتری اشغال کرده‌اید.',
				'صفحه‌ای که تبدیل (خرید) بیشتری دارد را صفحه اصلی قرار دهید، نه لزوماً صفحه پرکلیک‌تر.',
				'بعد از ادغام، ریدایرکت ۳۰۱ بسازید و لینک‌های داخلی را با ابزار Link Genius به آدرس جدید تغییر دهید.',
			),
			'good'
		);
		return $r->to_array();
	}

	/**
	 * Keyword research: striking distance + brainstorm.
	 *
	 * @return array
	 */
	public static function report_keywords() {
		global $wpdb;
		$r = new God_Seo_Growth_Report( 'تحقیق کلمات کلیدی و بارش فکری (Keyword Research)', 'کلمات «در آستانه صفحه اول» برای رشد سریع + تولید ایده کلمه کلیدی فارسی بر اساس نیت جستجو و قیف فروش، و نگاشت خودکار به صفحات موجود.' );

		$r->form(
			'بارش فکری کلمات کلیدی',
			'keyword_brainstorm',
			array(
				array(
					'name'        => 'seed',
					'label'       => 'کلمه بذر (Seed)',
					'type'        => 'text',
					'placeholder' => 'مثال: گوشی سامسونگ',
				),
				array(
					'name'    => 'mode',
					'label'   => 'روش',
					'type'    => 'select',
					'options' => God_Seo_Growth_Ai::enabled() ? array(
						'local' => 'الگوهای فارسی (رایگان و آفلاین)',
						'ai'    => 'هوش مصنوعی AvalAI (عمیق‌تر + خوشه‌بندی)',
					) : array( 'local' => 'الگوهای فارسی (رایگان و آفلاین)' ),
				),
			),
			'تولید ایده‌ها',
			'',
			array( 'ai' => true )
		);

		$last = get_option( 'god_seo_growth_kw_last', array() );
		if ( ! empty( $last['rows'] ) ) {
			$r->table(
				'آخرین ایده‌ها برای «' . $last['seed'] . '»',
				array(
					'keyword' => 'کلمه کلیدی',
					'intent'  => 'نیت جستجو',
					'funnel'  => 'مرحله قیف',
					'type'    => 'نوع محتوا',
					'map'     => 'نگاشت',
				),
				$last['rows']
			);
		}

		if ( self::has_data() ) {
			$rows = $wpdb->get_results(
				"SELECT query, MAX(post_id) post_id, MAX(page) page, SUM(clicks) clicks, SUM(impressions) impressions, SUM(position*impressions)/NULLIF(SUM(impressions),0) position
				 FROM {$wpdb->prefix}god_seo_gsc WHERE query <> '' GROUP BY query HAVING position BETWEEN 4 AND 20 ORDER BY impressions DESC LIMIT 60", // phpcs:ignore
				ARRAY_A
			);
			$out = array();
			foreach ( (array) $rows as $row ) {
				$pos   = (float) $row['position'];
				$out[] = array(
					'query'    => $row['query'],
					'page'     => $row['page'] ? self::page_cell( $row['page'], (int) $row['post_id'] ) : '—',
					'position' => round( $pos, 1 ),
					'impr'     => (int) $row['impressions'],
					'clicks'   => (int) $row['clicks'],
					'tip'      => $pos <= 10 ? 'به Top 3 برسانید: CTR + بخش FAQ + لینک داخلی' : 'به صفحه اول بیاورید: بخش اختصاصی H2 برای این عبارت + ۳ لینک داخلی',
				);
			}
			$r->table(
				'کلمات در آستانه صفحه اول (Striking Distance: جایگاه ۴ تا ۲۰)',
				array(
					'query'    => 'کوئری',
					'page'     => 'صفحه رتبه‌گرفته',
					'position' => 'جایگاه',
					'impr'     => 'نمایش',
					'clicks'   => 'کلیک',
					'tip'      => 'اقدام سریع',
				),
				$out,
				'کلمه‌ای در این بازه نیست.',
				'سریع‌ترین رشد ترافیک از همین کلمات می‌آید؛ تلاش کمتر، نتیجه سریع‌تر.'
			);
		} else {
			$r->note( 'Striking Distance', 'برای نمایش کلمات در آستانه صفحه اول، داده سرچ کنسول را از تب «ترافیک ارگانیک» وارد کنید.', 'info' );
		}
		return $r->to_array();
	}

	/**
	 * Generate keyword ideas.
	 *
	 * @param string $seed Seed keyword.
	 * @param string $mode local|ai.
	 * @return array{ok:bool,message:string}
	 */
	public static function brainstorm( $seed, $mode = 'local' ) {
		$seed = trim( God_Seo_Helper::normalize_persian( sanitize_text_field( $seed ) ) );
		if ( '' === $seed ) {
			return array(
				'ok'      => false,
				'message' => 'کلمه بذر را وارد کنید.',
			);
		}
		$ideas = array();
		if ( 'ai' === $mode ) {
			$ctx  = God_Seo_Growth_Data::settings();
			$resp = God_Seo_Growth_Ai::ask(
				'keywords',
				'برای کلمه بذر «' . $seed . '» در بازار ایران ۳۰ کلمه کلیدی فارسی واقعی (طوری که کاربران ایرانی در گوگل تایپ می‌کنند) پیشنهاد بده. زمینه کسب‌وکار: ' . ( $ctx['content_ai_context'] ? $ctx['content_ai_context'] : get_bloginfo( 'description' ) ) . "\n" .
				'خروجی فقط JSON: {"keywords":[{"keyword":"","intent":"informational|commercial|transactional|navigational|local","funnel":"TOFU|MOFU|BOFU","type":"مقاله|راهنمای خرید|صفحه محصول|صفحه دسته|مقایسه|FAQ|لندینگ محلی"}]}',
				true
			);
			if ( ! $resp['success'] || empty( $resp['data']['keywords'] ) ) {
				return array(
					'ok'      => false,
					'message' => $resp['error'] ? $resp['error'] : 'پاسخ هوش مصنوعی قابل پردازش نبود. حالت «الگوهای فارسی» را امتحان کنید.',
				);
			}
			foreach ( $resp['data']['keywords'] as $k ) {
				if ( ! empty( $k['keyword'] ) ) {
					$ideas[] = array(
						sanitize_text_field( $k['keyword'] ),
						isset( $k['intent'] ) ? sanitize_text_field( $k['intent'] ) : '',
						isset( $k['funnel'] ) ? sanitize_text_field( $k['funnel'] ) : '',
						isset( $k['type'] ) ? sanitize_text_field( $k['type'] ) : '',
					);
				}
			}
		} else {
			$year     = God_Seo_Helper::get_jalali_now( false );
			$year     = is_array( $year ) && isset( $year['year'] ) ? $year['year'] : '';
			$patterns = array(
				array( '%s چیست', 'informational', 'TOFU', 'مقاله' ),
				array( 'آموزش %s', 'informational', 'TOFU', 'مقاله' ),
				array( 'راهنمای خرید %s', 'commercial', 'MOFU', 'راهنمای خرید' ),
				array( 'بهترین %s', 'commercial', 'MOFU', 'راهنمای خرید' ),
				array( 'بهترین %s ' . $year, 'commercial', 'MOFU', 'راهنمای خرید' ),
				array( 'مقایسه %s', 'commercial', 'MOFU', 'مقایسه' ),
				array( 'مزایا و معایب %s', 'commercial', 'MOFU', 'مقاله' ),
				array( 'کدام %s بهتر است', 'commercial', 'MOFU', 'FAQ' ),
				array( 'قیمت %s', 'transactional', 'BOFU', 'صفحه دسته' ),
				array( 'خرید %s', 'transactional', 'BOFU', 'صفحه دسته' ),
				array( 'خرید اینترنتی %s', 'transactional', 'BOFU', 'صفحه دسته' ),
				array( 'خرید %s اصل', 'transactional', 'BOFU', 'صفحه محصول' ),
				array( '%s ارزان', 'transactional', 'BOFU', 'صفحه دسته' ),
				array( 'خرید قسطی %s', 'transactional', 'BOFU', 'لندینگ' ),
				array( '%s با گارانتی', 'transactional', 'BOFU', 'صفحه محصول' ),
				array( 'نحوه استفاده از %s', 'informational', 'TOFU', 'مقاله' ),
				array( 'مشخصات %s', 'informational', 'MOFU', 'صفحه محصول' ),
				array( '%s در تهران', 'local', 'BOFU', 'لندینگ محلی' ),
				array( '%s نزدیک من', 'local', 'BOFU', 'لندینگ محلی' ),
				array( 'تشخیص %s اصل از تقلبی', 'informational', 'MOFU', 'مقاله' ),
			);
			foreach ( $patterns as $p ) {
				$ideas[] = array( trim( sprintf( $p[0], $seed ) ), $p[1], $p[2], $p[3] );
			}
		}

		$intent_fa = array(
			'informational' => 'اطلاعاتی',
			'commercial'    => 'تجاری/بررسی',
			'transactional' => 'خرید',
			'navigational'  => 'ناوبری',
			'local'         => 'محلی',
		);
		$rows = array();
		foreach ( array_slice( $ideas, 0, 40 ) as $idea ) {
			$match  = get_posts(
				array(
					's'              => $idea[0],
					'post_type'      => God_Seo_Growth_Data::post_types(),
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$rows[] = array(
				'keyword' => $idea[0],
				'intent'  => isset( $intent_fa[ $idea[1] ] ) ? $intent_fa[ $idea[1] ] : $idea[1],
				'funnel'  => $idea[2],
				'type'    => $idea[3],
				'map'     => $match ? God_Seo_Growth_Report::link( 'بهینه‌سازی: ' . get_the_title( $match[0] ), get_edit_post_link( $match[0], 'raw' ) ) : God_Seo_Growth_Report::badge( 'محتوای جدید بسازید', 'warn' ),
			);
		}
		update_option(
			'god_seo_growth_kw_last',
			array(
				'seed' => $seed,
				'rows' => $rows,
			),
			false
		);
		return array(
			'ok'      => true,
			'message' => sprintf( '%d ایده کلمه کلیدی تولید شد.', count( $rows ) ),
		);
	}

	/**
	 * AI CTR title suggestions for a row.
	 *
	 * @param array $args post_id, query, page.
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function ai_ctr_titles( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		$query   = isset( $args['query'] ) ? sanitize_text_field( $args['query'] ) : '';
		$title   = $post_id ? get_the_title( $post_id ) : '';
		$meta    = $post_id ? (string) get_post_meta( $post_id, '_god_seo_description', true ) : '';
		$type    = $post_id ? get_post_type( $post_id ) : '';
		$resp    = God_Seo_Growth_Ai::ask(
			'ctr_titles',
			"کوئری: {$query}\nعنوان فعلی: {$title}\nمتای فعلی: " . mb_substr( $meta, 0, 160 ) . "\nنوع: {$type}\n" .
			'CTR پایین است. فقط ۳ عنوان (≤۶۰ کاراکتر، کوئری در ابتدا) و ۲ متا (۱۲۰-۱۵۵ کاراکتر با CTA)، هر کدام در یک خط با برچسب «عنوان ۱:»/«متا ۱:».'
		);
		if ( ! $resp['success'] ) {
			return array(
				'ok'      => false,
				'message' => $resp['error'],
				'output'  => '',
			);
		}
		return array(
			'ok'      => true,
			'message' => 'پیشنهادها آماده شد' . ( ! empty( $resp['cached'] ) ? ' (از کش، بدون هزینه).' : '.' ),
			'output'  => $resp['content'],
		);
	}

	/**
	 * Rule-based CTR title & meta suggestions (no AI).
	 *
	 * @param array $args post_id, query.
	 * @return array{ok:bool,message:string,output:string}
	 */
	public static function rule_ctr_titles( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		$query   = trim( isset( $args['query'] ) ? sanitize_text_field( $args['query'] ) : '' );
		$title   = $post_id ? get_the_title( $post_id ) : $query;
		$type    = $post_id ? get_post_type( $post_id ) : 'post';
		$site    = get_bloginfo( 'name' );
		$jy      = God_Seo_Helper::get_jalali_now( true );
		$year    = $jy['year'];
		$q       = '' !== $query ? $query : $title;
		$fit     = function ( $t ) {
			$t = trim( preg_replace( '/\s+/u', ' ', $t ) );
			return mb_strlen( $t ) > 60 ? rtrim( mb_substr( $t, 0, 58 ), ' |،-' ) . '…' : $t;
		};
		if ( 'product' === $type ) {
			$titles = array(
				"خرید {$q} | قیمت روز {$year} + ضمانت اصالت",
				"{$q} اصل با ارسال سریع | {$site}",
				"قیمت و مشخصات {$q} | خرید با گارانتی",
			);
			$metas  = array(
				"خرید {$q} با ضمانت اصالت و بهترین قیمت {$year} از {$site}. مشخصات کامل، نظرات خریداران و ارسال سریع؛ همین حالا سفارش دهید.",
				"{$q} را با گارانتی معتبر و امکان مرجوعی بخرید. مقایسه قیمت، مشخصات فنی و راهنمای انتخاب در {$site}.",
			);
		} elseif ( 'page' === $type ) {
			$titles = array(
				"{$q} | {$site}",
				"{$q}: خدمات، قیمت و مشاوره رایگان",
				"{$q} در {$site} — راهنمای کامل {$year}",
			);
			$metas  = array(
				"{$q} در {$site}: معرفی کامل خدمات، تعرفه‌ها و نمونه‌کارها. برای مشاوره رایگان همین حالا تماس بگیرید.",
				"همه چیز درباره {$q}؛ پاسخ سوالات رایج، مزایا و نحوه شروع. همین حالا ادامه دهید.",
			);
		} else {
			$titles = array(
				"{$q}: راهنمای کامل {$year} (به زبان ساده)",
				"{$q} چیست؟ ۷ نکته که باید بدانید",
				"{$q} | آموزش قدم‌به‌قدم + نکات کاربردی",
			);
			$metas  = array(
				"راهنمای کامل {$q} در {$year}: تعریف ساده، مراحل انجام، اشتباهات رایج و نکات حرفه‌ای. همین حالا بخوانید.",
				"به سوالات مهم درباره {$q} پاسخ داده‌ایم؛ از مبتدی تا حرفه‌ای با مثال و چک‌لیست.",
			);
		}
		$out = array();
		foreach ( $titles as $i => $t ) {
			$out[] = 'عنوان ' . ( $i + 1 ) . ': ' . $fit( $t );
		}
		foreach ( $metas as $i => $m ) {
			$out[] = 'متا ' . ( $i + 1 ) . ': ' . ( mb_strlen( $m ) > 158 ? mb_substr( $m, 0, 155 ) . '…' : $m );
		}
		$out[] = '';
		$out[] = 'قواعد استفاده‌شده: کوئری در ابتدای عنوان، سال شمسی، محرک کلیک (ضمانت/ارسال/عدد/راهنما)، طول ≤۶۰ کاراکتر، متا با دعوت به اقدام.';
		return array(
			'ok'      => true,
			'message' => 'پیشنهادهای قانون‌محور آماده شد (بدون AI).',
			'output'  => implode( "\n", $out ),
		);
	}
}
