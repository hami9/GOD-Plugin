<?php
/**
 * Frontend <head> SEO Meta, Robots, Canonical & OpenGraph Controller for GOD SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
		add_filter( 'wp_title', array( $this, 'filter_document_title' ), 20 );
		add_action( 'wp_head', array( $this, 'output_head_seo_tags' ), 1 );

		// Remove default WordPress canonical and robots tags to prevent duplicate tags in <head>.
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_robots', 1 );
	}

	/**
	 * Compute and filter the document <title>.
	 *
	 * @param string $title Existing title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		if ( is_admin() ) {
			return $title;
		}

		if ( is_front_page() || is_home() ) {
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
		}

		return $title;
	}

	/**
	 * Output SEO description, robots, canonical, OpenGraph, and Twitter/Telegram tags in <head>.
	 */
	public function output_head_seo_tags() {
		if ( is_admin() ) {
			return;
		}

		$title       = $this->filter_document_title( wp_get_document_title() );
		$description = '';
		$canonical   = '';
		$robots_str  = 'index, follow, max-snippet:-1, max-video-preview:-1, max-image-preview:large';
		$og_type     = 'website';
		$og_title    = $title;
		$og_desc     = '';
		$og_image    = God_Seo_Helper::get_opt( 'god_seo_titles', 'default_og_image', '' );

		if ( is_front_page() || is_home() ) {
			$description = God_Seo_Helper::replace_vars( God_Seo_Helper::get_opt( 'god_seo_titles', 'home_description', get_bloginfo( 'description' ) ) );
			$canonical   = home_url( '/' );
			$og_desc     = $description;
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
				}

				$custom_canon = get_post_meta( $post->ID, '_god_seo_canonical', true );
				$canonical    = ! empty( $custom_canon ) ? $custom_canon : get_permalink( $post );

				// Build Robots directive from Advanced Tab meta settings.
				$robots_str = $this->build_singular_robots_string( $post );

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
				$t_desc   = get_term_meta( $term->term_id, '_god_seo_description', true );
				$t_robots = get_term_meta( $term->term_id, '_god_seo_robots', true );
				$t_canon  = get_term_meta( $term->term_id, '_god_seo_canonical', true );

				$description = ! empty( $t_desc ) ? God_Seo_Helper::replace_vars( $t_desc ) : wp_strip_all_tags( term_description( $term->term_id ) );
				$og_desc     = $description;
				if ( ! empty( $t_robots ) ) {
					$robots_str = $t_robots;
				}
				$term_link = get_term_link( $term );
				$canonical = ! empty( $t_canon ) ? $t_canon : ( ! is_wp_error( $term_link ) ? $term_link : '' );
				if ( $term instanceof WP_Term && class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
					// Google-aligned archive rules: self canonical on page N, clean canonical + noindex for facets, thin-archive noindex.
					$description = God_Seo_Growth_Taxonomy::term_description( $term );
					$og_desc     = $description;
					$robots_str  = God_Seo_Growth_Taxonomy::term_robots( $term );
					$canonical   = God_Seo_Growth_Taxonomy::term_canonical( $term );
					$thumb_id    = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
					if ( $thumb_id && wp_get_attachment_image_url( $thumb_id, 'full' ) ) {
						$og_image = wp_get_attachment_image_url( $thumb_id, 'full' );
					}
				}
			}
		} elseif ( is_search() && God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_search', 1 ) ) {
			$robots_str = 'noindex, follow';
		} elseif ( is_author() && God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_author', 0 ) ) {
			$robots_str = 'noindex, follow';
		}

		if ( is_paged() && God_Seo_Helper::get_opt( 'god_seo_titles', 'noindex_paginated', 0 ) && ! ( is_category() || is_tag() || is_tax() ) ) {
			$robots_str = 'noindex, follow';
		}

		echo "\n<!-- Optimized by GOD SEO v" . esc_html( GOD_SEO_VERSION ) . " by hami (https://hami9.ir) - Persian AI SEO & GEO Suite -->\n";
		if ( ! empty( $description ) ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		echo '<meta name="robots" content="' . esc_attr( $robots_str ) . '" />' . "\n";
		if ( ! empty( $canonical ) ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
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
	 * Build robots meta content string from post meta (matching Screenshot 2 checkboxes & advanced inputs).
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function build_singular_robots_string( $post ) {
		$rules = get_post_meta( $post->ID, '_god_seo_robots_rules', true );
		if ( ! is_array( $rules ) || empty( $rules ) ) {
			$legacy = get_post_meta( $post->ID, '_god_seo_robots', true );
			$rules  = ! empty( $legacy ) ? array_map( 'trim', explode( ',', $legacy ) ) : array( 'index' );
		}

		// Auto-noindex hidden WooCommerce products if configured.
		if ( 'product' === $post->post_type && God_Seo_Helper::get_opt( 'god_seo_options', 'wc_noindex_hidden', 1 ) ) {
			$terms = wp_get_post_terms( $post->ID, 'product_visibility', array( 'fields' => 'names' ) );
			if ( is_array( $terms ) && in_array( 'exclude-from-catalog', $terms, true ) && in_array( 'exclude-from-search', $terms, true ) ) {
				$rules[] = 'noindex';
			}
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
