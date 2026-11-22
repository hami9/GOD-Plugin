<?php
/**
 * GOD Security — SEO Security Shield (Anti-Search-Spam, Crawler Protection & Content/Meta Tamper Scanner).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Security_Seo {

	/**
	 * Boot SEO Security hooks.
	 */
	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'enforce_search_spam_shield' ), 2 );
	}

	/**
	 * Inspect search / query request against SEO Spam & Japanese/Pharma hack patterns (pure & testable).
	 *
	 * @param string $search_term Optional search query (`?s=...`).
	 * @param string $user_agent  Optional HTTP User-Agent.
	 * @param string $locale      Site locale (default get_locale()).
	 * @return array{allow:bool,status?:int,reason?:string}
	 */
	public static function evaluate_seo_request( $search_term, $user_agent = '', $locale = '' ) {
		$s = God_Seo_Security_Data::settings();
		if ( empty( $s['seo_block_search_spam'] ) ) {
			return array( 'allow' => true );
		}

		// Preserve verified major search engines & AI GEO crawlers if not injecting exploit strings.
		$term = trim( urldecode( (string) $search_term ) );
		if ( '' === $term ) {
			return array( 'allow' => true );
		}

		// Block overly long spam query payloads (classic search-spam SEO flooding).
		if ( mb_strlen( $term, 'UTF-8' ) > 140 ) {
			return array(
				'allow'  => false,
				'status' => 410,
				'reason' => 'جستجوی غیرمتعارف بسیار طولانی (احتمال هرزنامه Search Spam).',
			);
		}

		// Block embedded URLs, HTML/script tags, or classical casino/pharma spam keywords inside ?s=...
		if ( preg_match( '/(?:https?:\/\/|<\s*[a-z]+|viagra|cialis|levitra|casinos?\b|betting\s+online|porn\b|slots\s+online)/i', $term ) ) {
			return array(
				'allow'  => false,
				'status' => 403,
				'reason' => 'حمله هرزنامه جستجو / SEO Spam (تزریق لینک یا کلمات اسپم در ?s=) مسدود شد.',
			);
		}

		// Japanese keyword hack burst detection on non-Japanese sites (>= 5 Katakana/Hiragana chars in ?s=).
		$site_loc = '' !== $locale ? $locale : ( function_exists( 'get_locale' ) ? get_locale() : 'fa_IR' );
		if ( 0 !== strpos( strtolower( $site_loc ), 'ja' ) ) {
			if ( preg_match( '/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}]{4,}/u', $term ) ) {
				return array(
					'allow'  => false,
					'status' => 410,
					'reason' => 'الگوی حمله هرزنامه سئوی ژاپنی (Japanese Keyword Hack) در جستجو مسدود شد.',
				);
			}
		}

		return array( 'allow' => true );
	}

	/**
	 * Enforce search spam shield + noindex header on live search requests.
	 */
	public static function enforce_search_spam_shield() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		if ( is_search() || isset( $_GET['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! headers_sent() ) {
				header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
			}
			// phpcs:ignore WordPress.Security.NonceVerification
			$term = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : get_search_query( false );
			$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore
			$res  = self::evaluate_seo_request( $term, $ua );
			if ( ! $res['allow'] ) {
				$ip = God_Seo_Security_Loader::client_ip();
				God_Seo_Security_Data::log_event( 'seo_threat', 'high', $res['reason'], array( 'ip' => $ip ) );
				God_Seo_Security_Firewall::record_suspicious_hit( $ip, 2, $res['reason'] );
				God_Seo_Security_Firewall::terminate_blocked_request( isset( $res['status'] ) ? (int) $res['status'] : 403, 'جستجوی نامعتبر — امنیت سئو', $res['reason'] );
			}
		}
	}

	/**
	 * Deep SEO Security & Anti-Tamper Scanner across posts, products, SEO meta, redirects & robots/indexation state.
	 *
	 * @param int $limit Max published items to scan.
	 * @return array Structured findings + summary.
	 */
	public static function scan_seo_integrity( $limit = 150 ) {
		global $wpdb;

		$findings    = array();
		$blog_public = (string) get_option( 'blog_public', '1' );
		if ( '0' === $blog_public ) {
			$findings[] = array(
				'severity' => 'critical',
				'target'   => 'تنظیمات خواندن وردپرس (blog_public)',
				'issue'    => 'گزینه جلوگیری از ایندکس موتورهای جستجو (noindex کل سایت) فعال است!',
				'fix'      => 'از تنظیمات > خواندن تیک «از موتورهای جستجو درخواست کن محتوا را بررسی نکنند» را بردارید.',
			);
		}

		// Check custom_robots_txt for accidental sitewide Disallow: /.
		$custom_robots = (string) God_Seo_Helper::get_opt( 'god_seo_options', 'custom_robots_txt', '' );
		if ( preg_match( '/^disallow:\s*\/\s*$/mi', $custom_robots ) ) {
			$findings[] = array(
				'severity' => 'critical',
				'target'   => 'قوانین robots.txt سفارشی',
				'issue'    => 'دستور Disallow: / در robots.txt پیدا شد که کل سایت را از خزش مسدود می‌کند.',
				'fix'      => 'فوراً ویرایشگر robots.txt را بررسی و قانون Disallow: / را حذف کنید.',
			);
		}

		// Scan recent published posts/pages/products for injected scripts, hidden cloaked links or SEO spam.
		$types     = post_type_exists( 'product' ) ? array( 'post', 'page', 'product' ) : array( 'post', 'page' );
		$posts     = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => max( 10, (int) $limit ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$scanned   = 0;
		$noindex_n = 0;

		foreach ( $posts as $p ) {
			$scanned++;
			$content = (string) $p->post_content;
			$reasons = array();

			// Detect hidden CSS cloaking containers or invisible outbound links inside post content.
			if ( preg_match( '/(?:display\s*:\s*none|visibility\s*:\s*hidden|font-size\s*:\s*0(?:px)?|left\s*:\s*-\d{4,}px)[^>]*>[^<]*<a\b/i', $content ) ) {
				$reasons[] = 'لینک مخفی (Cloaked/Hidden Link)';
			}
			// Detect inline script/eval/base64/obfuscated iframe injection inside post content.
			if ( preg_match( '/<\s*script\b[^>]*>|eval\s*\(\s*atob\s*\(|String\.fromCharCode\s*\(|<\s*iframe\b[^>]*style=["\'][^"\']*(?:display\s*:\s*none|height\s*:\s*0)/i', $content ) ) {
				$reasons[] = 'کد مشکوک <script> یا <iframe> پنهان';
			}
			// Detect pharma/casino SEO injection inside title/meta.
			$seo_title = (string) get_post_meta( $p->ID, '_god_seo_title', true );
			$seo_desc  = (string) get_post_meta( $p->ID, '_god_seo_description', true );
			if ( preg_match( '/\b(viagra|cialis|online\s+casino|slot\s+gacor)\b/i', $p->post_title . ' ' . $seo_title . ' ' . $seo_desc ) ) {
				$reasons[] = 'کلمات هرزنامه سئو (Pharma/Casino Spam)';
			}

			$rules = get_post_meta( $p->ID, '_god_seo_robots_rules', true );
			if ( is_array( $rules ) && in_array( 'noindex', $rules, true ) ) {
				$noindex_n++;
			}

			if ( ! empty( $reasons ) ) {
				$findings[] = array(
					'severity' => 'high',
					'target'   => '#' . $p->ID . ' — ' . $p->post_title,
					'issue'    => implode( ' • ', $reasons ),
					'fix'      => 'محتوای HTML نوشته را در ویرایشگر متن بازبینی و کدهای تزریقی را پاک کنید.',
					'url'      => get_edit_post_link( $p->ID, 'raw' ),
				);
			}
		}

		// Audit suspicious external redirections inside GOD SEO Redirections table.
		$redir_table = $wpdb->prefix . 'god_seo_redirections';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $redir_table ) ) === $redir_table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$redirs   = $wpdb->get_results( "SELECT id, source_url, target_url, header_code FROM {$redir_table} WHERE status = 'active' LIMIT 500", ARRAY_A );
			$own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			foreach ( (array) $redirs as $rd ) {
				$dest = trim( (string) $rd['target_url'] );
				if ( '' === $dest || '/' === $dest[0] ) {
					continue;
				}
				$dest_host = strtolower( (string) wp_parse_url( $dest, PHP_URL_HOST ) );
				if ( '' !== $dest_host && $dest_host !== $own_host && ! God_Seo_Http_Policy::is_own_host( $dest_host ) ) {
					$findings[] = array(
						'severity' => 'medium',
						'target'   => 'ریدایرکت: ' . $rd['source_url'],
						'issue'    => 'تغییر مسیر فعال به دامنه خارجی (' . $dest_host . ') وجود دارد.',
						'fix'      => 'مطمئن شوید این ریدایرکت خارجی توسط شما ایجاد شده و هک ریدایرکت نیست.',
					);
				}
			}
		}

		return array(
			'scanned_posts'   => $scanned,
			'noindex_count'   => $noindex_n,
			'blog_public_ok'  => '1' === $blog_public,
			'findings_count'  => count( $findings ),
			'findings'        => $findings,
		);
	}
}
