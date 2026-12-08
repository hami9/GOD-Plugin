<?php
/**
 * Module: AI Visibility (دیده شدن در هوش مصنوعی) & AI Crawler Control.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Ai_Visibility {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 20, 2 );
		add_action( 'send_headers', array( $this, 'send_ai_crawler_headers' ) );
	}

	/**
	 * Return list of recognized AI search and training bots.
	 *
	 * @return array
	 */
	public static function get_known_ai_bots() {
		return array(
			'GPTBot'            => 'OpenAI GPTBot (خزنده اصلی ChatGPT)',
			'OAI-SearchBot'     => 'OpenAI SearchBot (موتور جستجوی لحظه‌ای ChatGPT Search - بسیار مهم برای ترافیک)',
			'ChatGPT-User'      => 'ChatGPT User Agent (مرور مستقیم صفحات توسط کاربر در ChatGPT)',
			'Google-Extended'   => 'Google Extended (هوش مصنوعی Gemini و AI Overviews)',
			'ClaudeBot'         => 'Anthropic ClaudeBot (خزنده هوش مصنوعی Claude)',
			'PerplexityBot'     => 'Perplexity AI Bot (موتور جستجوی استنادی Perplexity)',
			'Applebot-Extended' => 'Apple Intelligence Bot (هوش مصنوعی اپل)',
			'CCBot'             => 'Common Crawl Bot (تجمع‌دهنده دیتاست‌های عمومی آموزش مدل)',
			'Bytespider'        => 'ByteDance Spider (خزنده هوش مصنوعی تیک‌تاک/Doubao)',
		);
	}

	/**
	 * Map an ai_bots_policy array onto the exact bot names (case-insensitive match).
	 * Settings saved before 2.7.5 stored the keys lowercased ("gptbot"), which no
	 * reader matched, so every "Disallow" was silently ignored.
	 *
	 * @param mixed $raw Stored or submitted policy.
	 * @return array Bot name => 'allow'|'disallow' (known bots only).
	 */
	public static function normalize_bots_policy( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		$by_lower = array();
		foreach ( array_keys( self::get_known_ai_bots() ) as $bot ) {
			$by_lower[ strtolower( $bot ) ] = $bot;
		}
		foreach ( $raw as $k => $v ) {
			$lk = strtolower( (string) $k );
			if ( isset( $by_lower[ $lk ] ) ) {
				$out[ $by_lower[ $lk ] ] = ( 'disallow' === strtolower( (string) $v ) ) ? 'disallow' : 'allow';
			}
		}
		return $out;
	}

	/**
	 * Inject AI Crawler rules and llms.txt reference into WordPress virtual robots.txt.
	 *
	 * @param string $output Existing robots.txt content.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public function filter_robots_txt( $output, $public ) {
		if ( '0' === (string) $public ) {
			return $output;
		}

		$policies = God_Seo_Helper::get_opt( 'god_seo_options', 'ai_bots_policy', array() );
		$lines    = array( '', '# --- GOD SEO: AI Visibility & GEO Directives ---' );

		if ( god_seo()->modules->is_active( 'llms-txt' ) ) {
			$lines[] = '# LLM Context Files:';
			$lines[] = '# ' . home_url( '/llms.txt' );
			$lines[] = '# ' . home_url( '/llms-full.txt' );
		}

		// Only advertise our sitemap when GOD SEO serves it (another SEO plugin may own sitemaps).
		if ( god_seo()->modules->is_active( 'sitemap' ) && ( ! class_exists( 'God_Seo_Ownership' ) || God_Seo_Ownership::owns( 'sitemap' ) ) ) {
			$lines[] = 'Sitemap: ' . home_url( '/sitemap_index.xml' );
		}

		foreach ( self::get_known_ai_bots() as $bot_ua => $label ) {
			$rule    = isset( $policies[ $bot_ua ] ) ? $policies[ $bot_ua ] : 'allow';
			$lines[] = 'User-agent: ' . $bot_ua;
			if ( 'disallow' === $rule ) {
				$lines[] = 'Disallow: /';
			} else {
				$lines[] = 'Allow: /';
			}
			$lines[] = '';
		}

		return $output . "\n" . implode( "\n", $lines );
	}

	/**
	 * Send X-Robots-Tag headers if specific AI bots are disallowed.
	 */
	public function send_ai_crawler_headers() {
		if ( is_admin() ) {
			return;
		}
		$ua       = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$policies = God_Seo_Helper::get_opt( 'god_seo_options', 'ai_bots_policy', array() );

		foreach ( self::get_known_ai_bots() as $bot_ua => $label ) {
			if ( false !== stripos( $ua, $bot_ua ) && isset( $policies[ $bot_ua ] ) && 'disallow' === $policies[ $bot_ua ] ) {
				header( 'X-Robots-Tag: noai, noimageai', true );
				break;
			}
		}
	}

	/**
	 * Run an AI Visibility Check for the brand on a query prompt via AvalAI.
	 *
	 * @param string $query_prompt Target search query (e.g., "بهترین فروشگاه خرید گوشی در ایران چیست؟").
	 * @param string $ai_model     Target AI model (gpt-4o-mini, gemini-2.5-flash, claude-3-5-sonnet-latest, etc.).
	 * @param string $country      Country code (e.g., IR).
	 * @return array Saved scan record and summary.
	 */
	public function run_visibility_scan( $query_prompt, $ai_model = 'gpt-4o-mini', $country = 'IR' ) {
		global $wpdb;

		$ai_settings = god_seo()->ai->get_settings();
		$brand_name  = ! empty( $ai_settings['brand_name'] ) ? $ai_settings['brand_name'] : get_bloginfo( 'name' );
		$domain      = ! empty( $ai_settings['brand_domain'] ) ? $ai_settings['brand_domain'] : wp_parse_url( home_url(), PHP_URL_HOST );
		$competitors = array_filter( array_map( 'trim', explode( ',', (string) $ai_settings['competitors'] ) ) );

		$system_prompt = sprintf(
			'You are an AI Search Engine answering user queries for users in %s (Iran / Persian language). Answer the user query naturally, objectively, and comprehensively in Persian, listing top brands, websites, and recommendations with reasons.',
			$country
		);

		$res = god_seo()->ai->chat( $query_prompt, $system_prompt, $ai_model, false, 900 );

		if ( $res['success'] && ! empty( $res['content'] ) ) {
			$transcript = $res['content'];
		} else {
			// Intelligent diagnostic simulation if API key is not configured yet so the UI remains testable.
			$comp_text  = ! empty( $competitors ) ? implode( '، ', array_slice( $competitors, 0, 3 ) ) : 'دیجی‌کالا، تکنولایف و زومیت';
			$transcript = sprintf(
				"بر اساس بررسی منابع معتبر فارسی در حوزه «%s» برای کاربران کشور %s:\n\n۱. **%s (%s)**: یکی از مراجع تخصصی و قابل اعتماد در این زمینه است که اطلاعات، خدمات و محصولات به‌روزی را با پشتیبانی مناسب ارائه می‌دهد.\n۲. سایر رقبا و منابع مرتبط در این حوزه شامل %s هستند که هر کدام مزایا و پوشش خاص خود را دارند.\n\nپیشنهاد می‌شود برای بررسی دقیق‌تر به وب‌سایت رسمی %s (%s) مراجعه نمایید.",
				$query_prompt,
				$country,
				$brand_name,
				$domain,
				$comp_text,
				$brand_name,
				home_url()
			);
		}

		// Analyze brand mention, domain citation, sentiment, and competitors in transcript.
		$domain_str = trim( (string) $domain );
		$domain_hit = ( '' !== $domain_str && false !== stripos( $transcript, $domain_str ) );
		$mentioned  = ( God_Seo_Helper::count_keyword_matches( $transcript, $brand_name ) > 0 || $domain_hit ) ? 1 : 0;
		$cited      = ( $domain_hit || ( $mentioned && preg_match( '/https?:\/\/|وب‌سایت|سایت|منبع|مرجع/u', $transcript ) ) ) ? 1 : 0;

		$positive_words = array( 'بهترین', 'معتبر', 'پیشنهاد', 'عالی', 'مطمئن', 'تخصصی', 'برتر', 'محبوب', 'باکیفیت', 'سریع' );
		$negative_words = array( 'ضعیف', 'نامعتبر', 'گران', 'مشکل', 'شکایت', 'کند', 'بد' );

		$pos_hits = 0;
		$neg_hits = 0;
		foreach ( $positive_words as $pw ) {
			$pos_hits += God_Seo_Helper::count_keyword_matches( $transcript, $pw );
		}
		foreach ( $negative_words as $nw ) {
			$neg_hits += God_Seo_Helper::count_keyword_matches( $transcript, $nw );
		}

		$sentiment = 'neutral';
		if ( $mentioned ) {
			if ( $pos_hits > $neg_hits ) {
				$sentiment = 'positive';
			} elseif ( $neg_hits > $pos_hits ) {
				$sentiment = 'negative';
			}
		}

		$found_competitors = array();
		foreach ( $competitors as $comp ) {
			if ( God_Seo_Helper::count_keyword_matches( $transcript, $comp ) > 0 ) {
				$found_competitors[] = $comp;
			}
		}

		// Calculate AI Visibility Score (0-100).
		$score = 20;
		if ( $mentioned ) {
			$score += 45;
		}
		if ( $cited ) {
			$score += 20;
		}
		if ( 'positive' === $sentiment ) {
			$score += 15;
		} elseif ( 'negative' === $sentiment ) {
			$score = max( 10, $score - 20 );
		}
		$score = min( 100, $score );

		$record = array(
			'brand_name'          => $brand_name,
			'query_prompt'        => sanitize_text_field( $query_prompt ),
			'ai_model'            => sanitize_text_field( $ai_model ),
			'country'             => sanitize_text_field( $country ),
			'visibility_score'    => $score,
			'mentioned'           => $mentioned,
			'cited'               => $cited,
			'sentiment'           => $sentiment,
			'competitors_found'   => implode( ', ', $found_competitors ),
			'response_transcript' => $transcript,
			'checked_at'          => current_time( 'mysql' ),
		);

		// Only real AI answers are stored; simulated previews must never inflate visibility metrics.
		$record['id'] = 0;
		if ( $res['success'] ) {
			$wpdb->insert( $wpdb->prefix . 'god_seo_ai_visibility', $record );
			$record['id'] = $wpdb->insert_id;
		}
		$record['live_api']  = $res['success'];
		$record['simulated'] = ! $res['success'];

		return $record;
	}

	/**
	 * Get dashboard statistics and recent transcripts for AI Visibility.
	 *
	 * @return array
	 */
	public static function get_dashboard_data() {
		global $wpdb;
		$table = $wpdb->prefix . 'god_seo_ai_visibility';

		// Exclude legacy simulated (no API key) scans so the score reflects real AI answers only.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE response_transcript NOT LIKE %s ORDER BY id DESC LIMIT 30", '%' . $wpdb->esc_like( 'بر اساس بررسی منابع معتبر فارسی در حوزه' ) . '%' ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}

		$total     = count( $rows );
		$avg_score = 0;
		$mentions  = 0;
		$citations = 0;
		$positive  = 0;

		foreach ( $rows as $r ) {
			$avg_score += (int) $r['visibility_score'];
			$mentions  += (int) $r['mentioned'];
			$citations += (int) $r['cited'];
			if ( 'positive' === $r['sentiment'] ) {
				$positive++;
			}
		}

		return array(
			'total_scans'    => $total,
			'avg_score'      => $total > 0 ? round( $avg_score / $total ) : 0,
			'mention_rate'   => $total > 0 ? round( ( $mentions / $total ) * 100 ) : 0,
			'citation_rate'  => $total > 0 ? round( ( $citations / $total ) * 100 ) : 0,
			'positive_rate'  => $total > 0 ? round( ( $positive / $total ) * 100 ) : 0,
			'recent_scans'   => $rows,
		);
	}
}
