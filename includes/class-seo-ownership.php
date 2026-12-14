<?php
/**
 * SEO output ownership + one shared indexability/canonical policy.
 *
 * - owns( $family ): should GOD SEO print this kind of output, or is another SEO
 *   plugin (Yoast, Rank Math, AIOSEO, SEOPress) responsible for it?
 * - post_index_state() / term_index_state(): the single source of truth for
 *   "is this URL indexable and what is its canonical", used by the <head>
 *   output AND the XML sitemaps so they can never disagree.
 *
 * Safe to load early: nothing here touches WordPress at file load.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Ownership {

	/**
	 * Output families.
	 *
	 * head      document title + meta description
	 * robots    robots meta
	 * canonical canonical link
	 * social    Open Graph + Twitter cards
	 * schema    JSON-LD graph, breadcrumbs schema
	 * sitemap   XML sitemaps
	 */
	const FAMILIES = array( 'head', 'robots', 'canonical', 'social', 'schema', 'sitemap' );

	/**
	 * Configured mode: 'auto' (default) | 'full' | 'off'.
	 *
	 * @return string
	 */
	public static function mode() {
		$opts = get_option( 'god_seo_options', array() );
		$mode = ( is_array( $opts ) && isset( $opts['seo_output_mode'] ) ) ? (string) $opts['seo_output_mode'] : 'auto';
		return in_array( $mode, array( 'auto', 'full', 'off' ), true ) ? $mode : 'auto';
	}

	/**
	 * Name of the active third-party SEO plugin, or '' when none is detected.
	 *
	 * @return string
	 */
	public static function detected_plugin() {
		$found = '';
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options', false ) ) {
			$found = 'Yoast SEO';
		} elseif ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath', false ) ) {
			$found = 'Rank Math';
		} elseif ( defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEO_PHP_VERSION_DIR' ) ) {
			$found = 'All in One SEO';
		} elseif ( defined( 'SEOPRESS_VERSION' ) ) {
			$found = 'SEOPress';
		}
		/**
		 * Filter the detected competing SEO plugin name ('' = none).
		 *
		 * @param string $found Plugin name.
		 */
		return (string) apply_filters( 'god_seo_detected_seo_plugin', $found );
	}

	/**
	 * Does GOD SEO own (print) this output family?
	 *
	 * @param string $family One of self::FAMILIES.
	 * @return bool
	 */
	public static function owns( $family ) {
		$mode = self::mode();
		if ( 'full' === $mode ) {
			$owns = true;
		} elseif ( 'off' === $mode ) {
			$owns = false;
		} else {
			$owns = ( '' === self::detected_plugin() );
		}
		/**
		 * Filter whether GOD SEO prints an output family.
		 *
		 * @param bool   $owns   Decision.
		 * @param string $family Family.
		 * @param string $mode   Configured mode.
		 */
		return (bool) apply_filters( 'god_seo_owns_output', $owns, (string) $family, $mode );
	}

	/**
	 * Permalink of page N of a (multipage) singular post.
	 *
	 * @param WP_Post $post Post.
	 * @param int     $page Page number (1-based).
	 * @return string
	 */
	public static function singular_page_url( $post, $page = 1 ) {
		$url = get_permalink( $post );
		if ( $page <= 1 || ! $url ) {
			return (string) $url;
		}
		if ( '' === get_option( 'permalink_structure' ) || in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			return add_query_arg( 'page', $page, $url );
		}
		$parts = wp_parse_url( $url );
		$base  = ( is_array( $parts ) && ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) )
			? $parts['scheme'] . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . $parts['port'] : '' ) . ( isset( $parts['path'] ) ? $parts['path'] : '/' )
			: (string) strtok( $url, '?#' );
		$paged = trailingslashit( $base ) . user_trailingslashit( (string) $page, 'single_paged' );
		if ( is_array( $parts ) && ! empty( $parts['query'] ) ) {
			$paged .= '?' . $parts['query'];
		}
		return $paged;
	}

	/**
	 * Effective robots rules of a post: its own meta, else legacy meta, else the
	 * post-type default from god_seo_titles, plus auto-noindex for hidden products.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function post_robots_rules( $post ) {
		$rules = get_post_meta( $post->ID, '_god_seo_robots_rules', true );
		if ( ! is_array( $rules ) || empty( $rules ) ) {
			$legacy = get_post_meta( $post->ID, '_god_seo_robots', true );
			if ( ! empty( $legacy ) ) {
				$rules = array_map( 'trim', explode( ',', $legacy ) );
			} else {
				$default = trim( strtolower( (string) God_Seo_Helper::get_opt( 'god_seo_titles', $post->post_type . '_robots', '' ) ) );
				$rules   = '' !== $default ? array_map( 'trim', explode( ',', $default ) ) : array( 'index' );
			}
		}

		if ( 'product' === $post->post_type && God_Seo_Helper::get_opt( 'god_seo_options', 'wc_noindex_hidden', 1 ) ) {
			$terms = wp_get_post_terms( $post->ID, 'product_visibility', array( 'fields' => 'names' ) );
			if ( is_array( $terms ) && in_array( 'exclude-from-catalog', $terms, true ) && in_array( 'exclude-from-search', $terms, true ) ) {
				$rules[] = 'noindex';
			}
		}
		return $rules;
	}

	/**
	 * Effective index state of a singular post. Shared by <head> and sitemaps.
	 *
	 * @param int|WP_Post $post Post.
	 * @param int         $page Page N of a multipage post (head only; sitemaps use 1).
	 * @return array { indexable: bool, canonical: string, self_canonical: bool, rules: array }
	 */
	public static function post_index_state( $post, $page = 1 ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post ) {
			return array( 'indexable' => false, 'canonical' => '', 'self_canonical' => false, 'rules' => array() );
		}

		$rules     = self::post_robots_rules( $post );
		$indexable = true;
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$indexable = false;
		} elseif ( ! God_Seo_Helper::is_post_publicly_readable( $post ) ) {
			$indexable = false;
		} elseif ( in_array( 'noindex', $rules, true ) ) {
			$indexable = false;
		} elseif ( self::is_wc_private_page( $post->ID ) ) {
			// Cart / checkout / my-account: core's wp_robots (removed when GOD owns robots) noindexes them.
			$indexable = false;
		}

		$manual    = get_post_meta( $post->ID, '_god_seo_canonical', true );
		$canonical = ! empty( $manual ) ? (string) $manual : self::singular_page_url( $post, max( 1, (int) $page ) );

		return array(
			'indexable'      => $indexable,
			'canonical'      => $canonical,
			'self_canonical' => self::same_url( $canonical, (string) get_permalink( $post ) ),
			'rules'          => $rules,
		);
	}

	/**
	 * Is this the WooCommerce cart, checkout or my-account page?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_wc_private_page( $post_id ) {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = (int) wc_get_page_id( $page );
			if ( $id > 0 && $id === (int) $post_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * May this post be listed in an XML sitemap? (indexable, canonical to itself and not redirected)
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function post_in_sitemap( $post ) {
		$state = self::post_index_state( $post );
		return $state['indexable'] && $state['self_canonical'] && ! self::is_redirected( (string) get_permalink( $post ) );
	}

	/**
	 * Does an active rule of the Redirections module redirect this URL?
	 *
	 * @param string $url URL on this site.
	 * @return bool
	 */
	private static function is_redirected( $url ) {
		return class_exists( 'God_Seo_Redirections' ) && god_seo()->modules->is_active( 'redirections' ) && God_Seo_Redirections::url_is_redirected( $url );
	}

	/**
	 * Effective index state of a term archive.
	 *
	 * @param WP_Term $term           Term.
	 * @param bool    $ignore_request Ignore the current request (faceted/paged) - true for sitemaps.
	 * @return array { indexable: bool, canonical: string, self_canonical: bool, robots: string }
	 */
	public static function term_index_state( $term, $ignore_request = true ) {
		if ( ! ( $term instanceof WP_Term ) ) {
			return array( 'indexable' => false, 'canonical' => '', 'self_canonical' => false, 'robots' => 'noindex, follow' );
		}
		$link = get_term_link( $term );
		$link = is_wp_error( $link ) ? '' : (string) $link;

		if ( class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
			$robots    = (string) God_Seo_Growth_Taxonomy::term_robots( $term, $ignore_request );
			$canonical = (string) God_Seo_Growth_Taxonomy::term_canonical( $term );
		} else {
			$robots    = (string) get_term_meta( $term->term_id, '_god_seo_robots', true );
			$manual    = (string) get_term_meta( $term->term_id, '_god_seo_canonical', true );
			$canonical = '' !== $manual ? $manual : $link;
			if ( '' === $robots ) {
				$robots = 'index, follow, max-snippet:-1, max-video-preview:-1, max-image-preview:large';
			}
		}

		$indexable = ( false === stripos( $robots, 'noindex' ) ) && '0' !== (string) get_option( 'blog_public' );

		return array(
			'indexable'      => $indexable,
			'canonical'      => $canonical,
			'self_canonical' => '' !== $link && self::same_url( $canonical, $link ),
			'robots'         => $robots,
		);
	}

	/**
	 * May this term be listed in an XML sitemap?
	 *
	 * @param WP_Term $term Term.
	 * @return bool
	 */
	public static function term_in_sitemap( $term ) {
		$state = self::term_index_state( $term, true );
		return $state['indexable'] && $state['self_canonical'];
	}

	/**
	 * Compare two URLs ignoring scheme, trailing slash and how non-ASCII characters are
	 * written (raw "م", "%D9%85" and "%d9%85" are the same character).
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	public static function same_url( $a, $b ) {
		$norm = function ( $u ) {
			$u = preg_replace_callback(
				'/%[0-9a-f]{2}|[\x80-\xFF]/i',
				function ( $m ) {
					return strtoupper( 1 === strlen( $m[0] ) ? rawurlencode( $m[0] ) : $m[0] );
				},
				trim( (string) $u )
			);
			return rtrim( preg_replace( '#^https?://#i', '', $u ), '/' );
		};
		return '' !== $norm( $a ) && $norm( $a ) === $norm( $b );
	}
}
