<?php
/**
 * Frontend <head> SEO Meta, Robots, Canonical & OpenGraph Controller for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once __DIR__ . '/class-seo-ownership.php';
}

class God_Seo_Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
		add_filter( 'wp_title', array( $this, 'filter_document_title' ), 20 );
		add_action( 'wp_head', array( $this, 'output_head_seo_tags' ), 1 );
		add_action( 'wp_head', array( $this, 'maybe_remove_core_tags' ), 0 );
	}

	/**
	 * Remove WordPress core canonical/robots tags, but only for the families GOD SEO
	 * actually prints (otherwise the core/other-plugin tag must stay).
	 */
	public function maybe_remove_core_tags() {
		if ( God_Seo_Ownership::owns( 'canonical' ) ) {
			remove_action( 'wp_head', 'rel_canonical' );
		}
		if ( God_Seo_Ownership::owns( 'robots' ) ) {
			remove_action( 'wp_head', 'wp_robots', 1 );
		}
	}

	/**
	 * Compute and filter the document <title>.
	 *
	 * @param string $title Existing title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		if ( is_admin() || ! God_Seo_Ownership::owns( 'head' ) ) {
			return $title;
		}

		if ( is_front_page() ) {
			$tpl = God_Seo_Helper::get_opt( 'god_seo_titles', 'home_title', '%sitename% %sep% %sitedesc%' );
			return God_Seo_Helper::replace_vars( $tpl );
		}

		if ( is_home() ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page > 0 ) {
				$post = get_post( $posts_page );
				if ( $post instanceof WP_Post ) {
					$custom = get_post_meta( $post->ID, '_god_seo_title', true );
					if ( ! empty( $custom ) ) {
						return God_Seo_Helper::replace_vars( $custom, $post );
					}
					$tpl = God_Seo_Helper::get_opt( 'god_seo_titles', 'page_title', '%title% %sep% %sitename%' );
					return God_Seo_Helper::replace_vars( $tpl, $post );
				}
			}
			$tpl = God_Seo_Helper::get_opt( 'god_seo_titles', 'home_title', '%sitename% %sep% %sitedesc%' );
			return God_Seo_Helper::replace_vars( $tpl );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$custom = get_post_meta( $post->ID, '_god_seo_title', true );
				if ( ! empty( $custom ) ) {
					return God_Seo_Helper::replace_vars( $custom, $post );
				}

				$type_key = $post->post_type . '_title';
				$tpl      = God_Seo_Helper::get_opt( 'god_seo_titles', $type_key, '%title% %sep% %sitename%' );
				return God_Seo_Helper::replace_vars( $tpl, $post );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term && class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
				return God_Seo_Growth_Taxonomy::term_title( $term );
			}
			if ( $term && isset( $term->term_id ) ) {
				$t_title = get_term_meta( $term->term_id, '_god_seo_title', true );
				if ( ! empty( $t_title ) ) {
					return God_Seo_Helper::replace_vars( $t_title );
				}
			}
		} else {
			$shop   = self::shop_page();
			$custom = $shop ? (string) get_post_meta( $shop->ID, '_god_seo_title', true ) : '';
			if ( '' !== $custom ) {
				$paged = max( 1, (int) get_query_var( 'paged' ) );
				return God_Seo_Helper::replace_vars( $custom, $shop ) . ( $paged > 1 ? ' - صفحه ' . number_format_i18n( $paged ) : '' );
			}
		}

		return $title;
	}

	/**
	 * The page chosen as WooCommerce shop when its product archive is shown, else null.
	 * WordPress treats that URL as a post type archive, so the page itself is never queried.
	 *
	 * @return WP_Post|null
	 */
	private static function shop_page() {
		if ( is_search() || ! is_post_type_archive( 'product' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return null;
		}
		$id   = (int) wc_get_page_id( 'shop' );
		$post = $id > 0 ? get_post( $id ) : null;
		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * Robots rules saved on the post itself (not the post type default), or an empty array.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private static function own_robots_rules( $post ) {
		$rules = get_post_meta( $post->ID, '_god_seo_robots_rules', true );
		if ( is_array( $rules ) && $rules ) {
			return $rules;
		}
		$legacy = (string) get_post_meta( $post->ID, '_god_seo_robots', true );
		// Read like God_Seo_Ownership::post_robots_rules(), so head and sitemap agree.
		return array_values( array_filter( array_map( 'trim', explode( ',', $legacy ) ) ) );
	}

	/**
	 * Output SEO description, robots, canonical, OpenGraph, and Twitter/Telegram tags in <head>.
	 */
	public function output_head_seo_tags() {
		if ( is_admin() ) {
			return;
		}

		$o_head      = God_Seo_Ownership::owns( 'head' );
		$o_robots    = God_Seo_Ownership::owns( 'robots' );
		$o_canonical = God_Seo_Ownership::owns( 'canonical' );
		$o_social    = God_Seo_Ownership::owns( 'social' );
		if ( ! ( $o_head || $o_robots || $o_canonical || $o_social ) ) {
			return;
		}

		$title       = wp_get_document_title();
		$description = '';
		$canonical   = '';
		$robots_str  = 'index, follow, max-snippet:-1, max-video-preview:-1, max-image-preview:large';
		$og_type     = 'website';
		$og_title    = $title;
		$og_desc     = '';
		$og_image    = God_Seo_Helper::get_opt( 'god_seo_titles', 'default_og_image', '' );

		if ( is_front_page() || is_home() ) {
			$description = God_Seo_Helper::replace_vars( God_Seo_Helper::get_opt( 'god_seo_titles', 'home_description', get_bloginfo( 'description' ) ) );
			if ( is_home() && ! is_front_page() ) {
				$posts_page_id = (int) get_option( 'page_for_posts' );
				$posts_post    = $posts_page_id ? get_post( $posts_page_id ) : null;
				if ( $posts_post instanceof WP_Post ) {
					$custom_desc = get_post_meta( $posts_post->ID, '_god_seo_description', true );
					if ( ! empty( $custom_desc ) ) {
						$description = God_Seo_Helper::replace_vars( $custom_desc, $posts_post );
					} else {
						$excerpt_desc = God_Seo_Helper::replace_vars( God_Seo_Helper::get_opt( 'god_seo_titles', 'page_description', '%excerpt%' ), $posts_post );
						if ( '' !== trim( $excerpt_desc ) ) {
							$description = $excerpt_desc;
						}
					}
					$state      = God_Seo_Ownership::post_index_state( $posts_post, 1 );
					$robots_str = $this->build_singular_robots_string( $posts_post, $state );
				}
			}
			$og_desc     = $description;
			$paged       = max( 1, (int) get_query_var( 'paged' ) );

			if ( is_singular() ) {
				// Static front page (may itself be multipage). Robots and canonical come
				// from the same shared post policy the sitemap uses (explicit noindex,
				// post-type default, manual canonical); only the homepage title and
				// description templates stay specific to the front page.
				$front = get_queried_object();
				if ( $front instanceof WP_Post ) {
					$state      = God_Seo_Ownership::post_index_state( $front, max( 1, (int) get_query_var( 'page' ) ) );
					$canonical  = $state['canonical'];
					$robots_str = $this->build_singular_robots_string( $front, $state );
				} else {
					$canonical = home_url( '/' );
				}
			} elseif ( is_home() && ! is_front_page() ) {
				// Posts page: canonical is the posts page itself, never "/".
				$posts_page = (int) get_option( 'page_for_posts' );
				$canonical  = $posts_page ? get_permalink( $posts_page ) : home_url( '/' );
			} else {
				$canonical = home_url( '/' );
			}
			if ( $paged > 1 && ! is_singular() ) {
				$canonical = $this->paged_url( $paged );
			}
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$og_type     = ( 'product' === $post->post_type ) ? 'product' : 'article';
				$custom_desc = get_post_meta( $post->ID, '_god_seo_description', true );
				if ( ! empty( $custom_desc ) ) {
					$description = God_Seo_Helper::replace_vars( $custom_desc, $post );
				} else {
					$type_key    = $post->post_type . '_description';
					$tpl         = God_Seo_Helper::get_opt( 'god_seo_titles', $type_key, '%excerpt%' );
					$description = God_Seo_Helper::replace_vars( $tpl, $post );
					if ( ! God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
						// Protected post: no content-derived (excerpt-based) description.
						$description = '';
					}
				}

				// Shared policy (same function the sitemap uses): canonical + indexability.
				$state     = God_Seo_Ownership::post_index_state( $post, max( 1, (int) get_query_var( 'page' ) ) );
				$canonical = $state['canonical'];

				// Build Robots directive from Advanced Tab meta settings.
				$robots_str = $this->build_singular_robots_string( $post, $state );

				// Social overrides.
				$soc_title = get_post_meta( $post->ID, '_god_seo_og_title', true );
				$soc_desc  = get_post_meta( $post->ID, '_god_seo_og_description', true );
				$soc_img   = get_post_meta( $post->ID, '_god_seo_og_image', true );

				$og_title = ! empty( $soc_title ) ? God_Seo_Helper::replace_vars( $soc_title, $post ) : $title;
				$og_desc  = ! empty( $soc_desc ) ? God_Seo_Helper::replace_vars( $soc_desc, $post ) : $description;
				if ( ! empty( $soc_img ) ) {
					$og_image = $soc_img;
				} else {
					$thumb = get_the_post_thumbnail_url( $post, 'full' );
					if ( ! empty( $thumb ) ) {
						$og_image = $thumb;
					}
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_id ) ) {
				$t_desc = get_term_meta( $term->term_id, '_god_seo_description', true );

				$description = ! empty( $t_desc ) ? God_Seo_Helper::replace_vars( $t_desc ) : wp_strip_all_tags( term_description( $term->term_id ) );
				$og_desc     = $description;
				// Shared policy (same function the sitemap uses): robots + canonical.
				$t_state    = God_Seo_Ownership::term_index_state( $term, false );
				$robots_str = $t_state['robots'];
				$canonical  = $t_state['canonical'];
				if ( $term instanceof WP_Term && class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
					// Google-aligned archive rules: self canonical on page N, clean canonical + noindex for facets, thin-archive noindex.
					$description = God_Seo_Growth_Taxonomy::term_description( $term );
					$og_desc     = $description;
					$thumb_id    = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
					if ( $thumb_id && wp_get_attachment_image_url( $thumb_id, 'full' ) ) {
						$og_image = wp_get_attachment_image_url( $thumb_id, 'full' );
					}
				}
			}
		} elseif ( is_search() ) {
			// Internal search results are never indexable.
			$robots_str = 'noindex, follow';
		} elseif ( is_404() ) {
			// 404 error pages must never advertise indexable meta robots.
			$robots_str = 'noindex, follow';
		} else {
			$paged = max( 1, (int) get_query_var( 'paged' ) );
			$base  = '';
			if ( is_post_type_archive() ) {
				$pt_obj = get_queried_object();
				$base   = ( $pt_obj instanceof WP_Post_Type ) ? get_post_type_archive_link( $pt_obj->name ) : '';
				$shop   = self::shop_page();
				if ( $shop ) {
					$description = God_Seo_Helper::replace_vars( (string) get_post_meta( $shop->ID, '_god_seo_description', true ), $shop );
					$og_desc     = $description;
					// Robots and canonical set on the Shop page itself; page N keeps its own canonical.
					$rules = self::own_robots_rules( $shop );
					if ( $rules ) {
						$robots_str = $this->build_singular_robots_string( $shop, array( 'rules' => $rules, 'indexable' => true ) );
					}
					$manual = trim( (string) get_post_meta( $shop->ID, '_god_seo_canonical', true ) );
					if ( '' !== $manual ) {
						$base = $manual;
					}
				}
			} elseif ( is_author() ) {
				$base = get_author_posts_url( (int) get_queried_object_id() );
				if ( God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_author', 0 ) ) {
					$robots_str = 'noindex, follow';
				}
			} elseif ( is_date() ) {
				if ( is_day() ) {
					$base = get_day_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ), (int) get_query_var( 'day' ) );
				} elseif ( is_month() ) {
					$base = get_month_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ) );
				} else {
					$base = get_year_link( (int) get_query_var( 'year' ) );
				}
			}
			if ( $base ) {
				$canonical = $paged > 1 ? $this->paged_url( $paged ) : $base;
			}
		}

		if ( is_paged() && God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_paginated', 0 ) && ! ( is_category() || is_tag() || is_tax() ) ) {
			$robots_str = 'noindex, follow';
		}

		// Site-wide "Discourage search engines" (Settings > Reading) must win; core's wp_robots is removed above.
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$robots_str = 'noindex, nofollow';
		}

		echo "\n<!-- Optimized by GOD SEO v" . esc_html( GOD_SEO_VERSION ) . " by hami (https://hami9.ir) - Persian AI SEO & GEO Suite -->\n";
		if ( $o_head && ! empty( $description ) ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( $o_robots ) {
			echo '<meta name="robots" content="' . esc_attr( $robots_str ) . '" />' . "\n";
		}
		if ( $o_canonical && ! empty( $canonical ) ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
		}

		if ( ! $o_social ) {
			return;
		}

		// OpenGraph & Telegram / Twitter Cards.
		echo '<meta property="og:locale" content="fa_IR" />' . "\n";
		echo '<meta property="og:type" content="' . esc_attr( $og_type ) . '" />' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
		if ( ! empty( $og_desc ) ) {
			echo '<meta property="og:description" content="' . esc_attr( $og_desc ) . '" />' . "\n";
		}
		if ( ! empty( $canonical ) ) {
			echo '<meta property="og:url" content="' . esc_url( $canonical ) . '" />' . "\n";
		}
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
		if ( ! empty( $og_image ) ) {
			echo '<meta property="og:image" content="' . esc_url( $og_image ) . '" />' . "\n";
		}

		$card_type = God_Seo_Helper::get_opt( 'god_seo_titles', 'twitter_card_type', 'summary_large_image' );
		echo '<meta name="twitter:card" content="' . esc_attr( $card_type ) . '" />' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
		if ( ! empty( $og_desc ) ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $og_desc ) . '" />' . "\n";
		}
		if ( ! empty( $og_image ) ) {
			echo '<meta name="twitter:image" content="' . esc_url( $og_image ) . '" />' . "\n";
		}
	}

	/**
	 * Permalink of page N of a multipage (<!--nextpage-->) singular post.
	 *
	 * @param WP_Post $post Post.
	 * @param int     $page Page number (1-based).
	 * @return string
	 */
	private function singular_page_url( $post, $page ) {
		return God_Seo_Ownership::singular_page_url( $post, $page );
	}

	/**
	 * Self URL for page N of the current archive/home, without tracking params.
	 *
	 * @param int $paged Page number.
	 * @return string
	 */
	private function paged_url( $paged ) {
		return $this->strip_tracking_params( God_Seo_Helper::clean_paged_link( $paged ) );
	}

	/**
	 * Remove campaign/click-id query parameters (utm_*, gclid, fbclid, ...) from a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function strip_tracking_params( $url ) {
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) {
			return $url;
		}
		parse_str( $query, $args );
		$fixed  = array( 'gclid', 'fbclid', 'msclkid', 'dclid', 'gbraid', 'wbraid', 'yclid', 'twclid', 'ttclid', 'mc_cid', 'mc_eid', '_ga', '_gl' );
		$remove = array();
		foreach ( array_keys( $args ) as $key ) {
			$key = (string) $key;
			if ( 0 === stripos( $key, 'utm_' ) || in_array( strtolower( $key ), $fixed, true ) ) {
				$remove[] = $key;
			}
		}
		return $remove ? remove_query_arg( $remove, $url ) : $url;
	}

	/**
	 * Build robots meta content string from post meta (matching Screenshot 2 checkboxes & advanced inputs).
	 *
	 * @param WP_Post    $post  Post object.
	 * @param array|null $state God_Seo_Ownership::post_index_state() result.
	 * @return string
	 */
	private function build_singular_robots_string( $post, $state = null ) {
		if ( null === $state ) {
			$state = God_Seo_Ownership::post_index_state( $post );
		}
		$rules = $state['rules'];
		// Not publicly readable (draft preview, password, non-public type): never indexable.
		if ( ! $state['indexable'] && ! in_array( 'noindex', $rules, true ) ) {
			$rules[] = 'noindex';
		}

		$directives = array();
		if ( in_array( 'noindex', $rules, true ) ) {
			$directives[] = 'noindex';
		} else {
			$directives[] = 'index';
		}

		if ( in_array( 'nofollow', $rules, true ) ) {
			$directives[] = 'nofollow';
		} else {
			$directives[] = 'follow';
		}

		foreach ( array( 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) {
			if ( in_array( $flag, $rules, true ) ) {
				$directives[] = $flag;
			}
		}

		// Advanced robots directives (only if nosnippet is not set).
		if ( ! in_array( 'nosnippet', $directives, true ) ) {
			$max_snippet = get_post_meta( $post->ID, '_god_seo_max_snippet', true );
			$max_video   = get_post_meta( $post->ID, '_god_seo_max_video_preview', true );
			$max_image   = get_post_meta( $post->ID, '_god_seo_max_image_preview', true );

			$directives[] = 'max-snippet:' . ( '' !== $max_snippet ? (int) $max_snippet : -1 );
			$directives[] = 'max-video-preview:' . ( '' !== $max_video ? (int) $max_video : -1 );
			$directives[] = 'max-image-preview:' . ( ! empty( $max_image ) ? sanitize_key( $max_image ) : 'large' );
		}

		return implode( ', ', $directives );
	}
}
