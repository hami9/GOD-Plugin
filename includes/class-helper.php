<?php
/**
 * Helper & Persian NLP Engine for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Helper {

	/**
	 * Brand asset URL.
	 *
	 * @param string $product plugins|seo|rocket|coder|statistics|security.
	 * @param string $variant logo (white text, dark bg) | logo-light (navy text) | mark | mark-light | icon | icon-32 | icon-64 | icon-128.
	 * @return string
	 */
	public static function brand( $product, $variant = 'icon-64' ) {
		if ( 'plugins' === $product ) {
			return GOD_SEO_URL . 'assets/images/brand/god-plugins-source.png';
		}
		$product = in_array( $product, array( 'seo', 'rocket', 'coder', 'statistics', 'security' ), true ) ? $product : 'seo';
		$ext     = preg_match( '/^icon-\d+$/', $variant ) ? 'png' : 'webp';
		return GOD_SEO_URL . 'assets/images/brand/god-' . $product . '-' . $variant . '.' . $ext;
	}

	/**
	 * Get plugin option value with fallback.
	 *
	 * @param string $group   Option group name (e.g. 'god_seo_options').
	 * @param string $key     Option key (empty to return full group array).
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get_opt( $group, $key = '', $default = null ) {
		$data = get_option( $group, array() );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( '' === $key ) {
			return $data;
		}
		return isset( $data[ $key ] ) ? $data[ $key ] : $default;
	}

	/**
	 * Normalize Persian & Arabic text (unify Yeh/Kaf, strip kashida, convert Eastern digits, normalize ZWNJ/spaces).
	 *
	 * @param string $text           Input text.
	 * @param bool   $collapse_zwnj  Whether to convert ZWNJ (نیم‌فاصله) to space for loose matching.
	 * @return string
	 */
	public static function normalize_persian( $text, $collapse_zwnj = false ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return '';
		}

		$search  = array( 'ي', 'ى', 'ئ', 'ك', 'ة', 'ؤ', 'إ', 'أ', 'ـ', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$replace = array( 'ی', 'ی', 'ی', 'ک', 'ه', 'و', 'ا', 'ا', '',  '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

		$text = str_replace( $search, $replace, $text );

		// Normalize multiple ZWNJs (\xE2\x80\x8C) into one.
		$norm = preg_replace( '/\x{200C}+/u', "\xE2\x80\x8C", $text );
		if ( is_string( $norm ) ) {
			$text = $norm;
		}

		if ( $collapse_zwnj ) {
			$text = str_replace( "\xE2\x80\x8C", ' ', $text );
		}

		// Collapse multiple whitespace characters.
		$collapsed = preg_replace( '/\s+/u', ' ', trim( $text ) );
		if ( is_string( $collapsed ) ) {
			$text = $collapsed;
		}

		return $text;
	}

	/**
	 * Tidy text that visitors and search engines see: Arabic yeh/kaf become Persian and whitespace
	 * is cleaned. Hamza letters (رئیس، مسئول) and digits stay as written; use normalize_persian()
	 * only to compare text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function tidy_persian_output( $text ) {
		$text = str_replace( array( 'ي', 'ك' ), array( 'ی', 'ک' ), (string) $text );
		// A repeated half-space (ZWNJ) becomes one.
		$tidy = preg_replace( array( '/\x{200C}+/u', '/\s+/u' ), array( "\xE2\x80\x8C", ' ' ), trim( $text ) );
		return is_string( $tidy ) ? $tidy : $text;
	}

	/**
	 * Text for JSON-LD: WordPress stores and filters titles as HTML (&#038;, &#8220;, &amp;), but a
	 * JSON string is plain text. Escape the result before printing it as HTML.
	 *
	 * @param string $text Text with HTML entities.
	 * @return string
	 */
	public static function decode_entities( $text ) {
		return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Regular expression for a term path (slug or parent/child) in a rewrite rule. WordPress stores
	 * non-Latin slugs percent-encoded in lowercase, while browsers send uppercase; it also tests every
	 * rule against the decoded request, so the decoded slug matches all spellings.
	 *
	 * @param string $path Slug path.
	 * @return string
	 */
	public static function rewrite_path_regex( $path ) {
		return preg_quote( rawurldecode( trim( (string) $path, '/' ) ), '#' );
	}

	/**
	 * Count ZWNJ-tolerant occurrences of a focus keyword inside Persian/English text.
	 * Matches "می‌شود", "می شود", and "میشود" equivalently!
	 *
	 * @param string $haystack Content to search in.
	 * @param string $keyword  Target focus keyword.
	 * @return int
	 */
	public static function count_keyword_matches( $haystack, $keyword ) {
		$haystack = mb_strtolower( self::normalize_persian( wp_strip_all_tags( (string) $haystack ), true ), 'UTF-8' );
		$keyword  = mb_strtolower( self::normalize_persian( trim( (string) $keyword ), true ), 'UTF-8' );

		if ( '' === $keyword || '' === $haystack ) {
			return 0;
		}

		// Build regex where spaces in keyword match optional space or ZWNJ.
		$parts = preg_split( '/\s+/u', $keyword );
		$escaped_parts = array_map(
			function( $part ) {
				return preg_quote( $part, '/' );
			},
			$parts
		);
		$pattern = '/' . implode( '[\s\x{200C}]*', $escaped_parts ) . '/iu';

		$matches = array();
		$count   = preg_match_all( $pattern, $haystack, $matches );
		return is_int( $count ) ? $count : 0;
	}

	/**
	 * Count words in Persian and English text accurately.
	 *
	 * @param string $text Raw HTML or plain text.
	 * @return int
	 */
	public static function word_count( $text ) {
		$clean = trim( wp_strip_all_tags( (string) $text ) );
		if ( '' === $clean ) {
			return 0;
		}
		$words = preg_split( '/[\s،؛,\.;!\?\-\(\)\[\]«»"\'\r\n\t]+/u', $clean, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $words ) ? count( $words ) : 0;
	}

	/**
	 * Convert Gregorian year/month/day to Jalali (Shamsi) array [year, month, day].
	 *
	 * @param int $gy Gregorian year.
	 * @param int $gm Gregorian month.
	 * @param int $gd Gregorian day.
	 * @return array
	 */
	public static function gregorian_to_jalali( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + (int) ( ( $gy2 + 3 ) / 4 ) - (int) ( ( $gy2 + 99 ) / 100 ) + (int) ( ( $gy2 + 399 ) / 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * (int) ( $days / 12053 ) );
		$days %= 12053;
		$jy   += 4 * (int) ( $days / 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy   += (int) ( ( $days - 1 ) / 365 );
			$days  = ( $days - 1 ) % 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + (int) ( $days / 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + (int) ( ( $days - 186 ) / 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	/**
	 * Get current Jalali year (e.g. ۱۴۰۵) or formatted Jalali date.
	 *
	 * @param bool $persian_digits Convert digits to Persian.
	 * @return array{year:string, date:string}
	 */
	public static function get_jalali_now( $persian_digits = true ) {
		$gy = (int) wp_date( 'Y' );
		$gm = (int) wp_date( 'n' );
		$gd = (int) wp_date( 'j' );
		list( $jy, $jm, $jd ) = self::gregorian_to_jalali( $gy, $gm, $gd );

		$year_str = (string) $jy;
		$date_str = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );

		if ( $persian_digits ) {
			$en       = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
			$fa       = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
			$year_str = str_replace( $en, $fa, $year_str );
			$date_str = str_replace( $en, $fa, $date_str );
		}

		return array(
			'year' => $year_str,
			'date' => $date_str,
		);
	}

	/**
	 * Replace dynamic SEO variables in title and meta description templates.
	 *
	 * @param string       $template Template string containing %title%, %sitename%, %jyear%, etc.
	 * @param WP_Post|null $post     Optional post context.
	 * @return string
	 */
	public static function replace_vars( $template, $post = null ) {
		if ( empty( $template ) ) {
			return '';
		}

		if ( ! $post && is_singular() ) {
			$post = get_queried_object();
		}

		$sep      = self::get_opt( 'god_seo_options', 'separator', '|' );
		$sitename = get_bloginfo( 'name' );
		$sitedesc = get_bloginfo( 'description' );
		$jalali   = self::get_jalali_now( true );

		$title    = '';
		$excerpt  = '';
		$category = '';
		$focuskw  = '';
		$author   = '';
		$date     = '';
		$modified = '';
		$wc_price = '';
		$wc_sku   = '';
		$wc_brand = self::get_opt( 'god_seo_options', 'wc_default_brand', $sitename );

		if ( $post instanceof WP_Post ) {
			$title   = get_the_title( $post );
			$excerpt = self::public_excerpt( $post, 28 );

			$kws     = get_post_meta( $post->ID, '_god_seo_keywords', true );
			if ( ! empty( $kws ) ) {
				$parts   = array_map( 'trim', explode( ',', $kws ) );
				$focuskw = $parts[0];
			}

			$author   = get_the_author_meta( 'display_name', $post->post_author );
			$date     = get_the_date( '', $post );
			$modified = get_the_modified_date( '', $post );

			$cats = get_the_category( $post->ID );
			if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
				$category = $cats[0]->name;
			}

			if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $post->ID );
				if ( $product ) {
					$wc_price = wp_strip_all_tags( wc_price( $product->get_price() ) );
					$wc_sku   = (string) $product->get_sku();
				}
				$custom_brand = get_post_meta( $post->ID, '_god_seo_product_brand', true );
				if ( ! empty( $custom_brand ) ) {
					$wc_brand = $custom_brand;
				}
			}
		}

		$replacements = array(
			'%title%'       => $title,
			'%sitename%'    => $sitename,
			'%sitedesc%'    => $sitedesc,
			'%sep%'         => $sep,
			'%excerpt%'     => $excerpt,
			'%category%'    => $category,
			'%focuskw%'     => $focuskw,
			'%author%'      => $author,
			'%date%'        => $date,
			'%modified%'    => $modified,
			'%currentyear%' => wp_date( 'Y' ),
			'%jyear%'       => $jalali['year'],
			'%jdate%'       => $jalali['date'],
			'%wc_price%'    => $wc_price,
			'%wc_sku%'      => $wc_sku,
			'%wc_brand%'    => $wc_brand,
		);

		$output = str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
		if ( self::get_opt( 'god_seo_options', 'convert_arabic_chars', 1 ) ) {
			$output = self::tidy_persian_output( $output );
		} else {
			$output = preg_replace( '/\s+/u', ' ', trim( $output ) );
		}

		return $output;
	}

	/**
	 * Encode data as JSON that is safe inside an HTML <script> element
	 * (JSON-LD, speculation rules, inline config). "<", ">", "&" and quotes
	 * are hex-escaped so no string value can close the script element.
	 *
	 * @param mixed $data Data.
	 * @return string JSON ("{}" on failure).
	 */
	public static function json_for_script( $data ) {
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $json ) ) {
			return '{}';
		}
		// U+2028/2029 are valid JSON but line terminators for older JS parsers.
		return str_replace( array( "\xe2\x80\xa8", "\xe2\x80\xa9" ), array( '\\u2028', '\\u2029' ), $json );
	}

	/**
	 * Build a complete <script type="..."> element holding script-safe JSON.
	 *
	 * @param mixed  $data Data.
	 * @param string $type Script type attribute.
	 * @return string
	 */
	public static function json_script_tag( $data, $type = 'application/ld+json' ) {
		return '<script type="' . esc_attr( $type ) . '">' . self::json_for_script( $data ) . "</script>\n";
	}

	/**
	 * May this post's text appear in anonymous output (meta descriptions,
	 * JSON-LD, llms.txt, sitemaps)? Published, public post type, no password.
	 *
	 * @param WP_Post|int $post              Post.
	 * @param bool        $require_published Also require publish status (false for editor previews).
	 * @return bool
	 */
	public static function is_post_publicly_readable( $post, $require_published = true ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$ok = ( ! $require_published || 'publish' === $post->post_status ) && '' === (string) $post->post_password;
		if ( $ok ) {
			$pto = get_post_type_object( $post->post_type );
			$ok  = $pto && ! empty( $pto->public );
		}
		/**
		 * Filter whether a post's text may be exposed in public SEO/GEO output.
		 * Membership/paywall plugins can return false for restricted posts.
		 *
		 * @param bool    $ok   Default decision.
		 * @param WP_Post $post Post.
		 */
		return (bool) apply_filters( 'god_seo_post_is_publicly_readable', $ok, $post );
	}

	/**
	 * Excerpt for public output. Returns "" for password-protected or other
	 * non-public posts so protected text never leaks into head/schema/exports.
	 *
	 * @param WP_Post|int $post  Post.
	 * @param int         $words Word limit for content-derived excerpts.
	 * @return string
	 */
	public static function public_excerpt( $post, $words = 28 ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || ! self::is_post_publicly_readable( $post, false ) ) {
			return '';
		}
		$raw = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), (int) $words, '...' );
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $raw ) ) );
	}

	/**
	 * Clean link to page N of the current archive for rel=canonical: with pretty permalinks
	 * every query argument (orderby, filter_*, min_price...) is dropped, so /shop/page/2/?orderby=price
	 * canonicalises to /shop/page/2/. Plain permalinks need the query (?paged=2) and keep it.
	 *
	 * @param int $paged Page number.
	 * @return string
	 */
	public static function clean_paged_link( $paged ) {
		$link = get_pagenum_link( max( 1, (int) $paged ), false );
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			$cut  = strcspn( $link, '?#' );
			$link = substr( $link, 0, $cut );
		}
		return $link;
	}
}
