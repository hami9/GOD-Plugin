<?php
/**
 * Module: 3rd-Party Integrations (WP Rocket, ACF, Elementor, AMP, bbPress, BuddyPress, Web Stories, Podcast, Importer).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once dirname( __DIR__ ) . '/class-seo-ownership.php';
}

class God_Seo_Integrations {

	/**
	 * Constructor.
	 */
	public function __construct() {
		// 1. WP Rocket native hooks.
		if ( god_seo()->modules->is_active( 'wp-rocket' ) ) {
			add_filter( 'rocket_cache_reject_uri', array( $this, 'exclude_seo_uris_from_wp_rocket' ) );
			add_action( 'save_post', array( $this, 'on_post_save_purge_rocket' ), 40 );
		}

		// 2. AMP integration.
		if ( god_seo()->modules->is_active( 'amp' ) ) {
			add_action( 'amp_post_template_head', array( $this, 'output_amp_seo_meta' ) );
		}

		// 3. bbPress Q&A Schema integration.
		if ( god_seo()->modules->is_active( 'bbpress' ) ) {
			add_action( 'wp_head', array( $this, 'maybe_output_bbpress_qa_schema' ), 18 );
		}

		// 4. Podcast RSS Feed enhancement.
		if ( god_seo()->modules->is_active( 'podcast' ) ) {
			add_action( 'rss2_ns', array( $this, 'add_podcast_itunes_namespace' ) );
		}
	}

	/**
	 * Exclude XML Sitemaps, llms.txt, llms-full.txt, and Torob JSON feed from WP Rocket page cache.
	 *
	 * @param array $uris Existing rejected URIs.
	 * @return array
	 */
	public function exclude_seo_uris_from_wp_rocket( $uris ) {
		if ( ! is_array( $uris ) ) {
			$uris = array();
		}

		$uris[] = '/sitemap(.*)\.xml';
		$uris[] = '/god-seo-sitemap\.xsl';
		$uris[] = '/llms\.txt';
		$uris[] = '/llms-full\.txt';
		$uris[] = '/torob-products\.json';

		return array_unique( $uris );
	}

	/**
	 * Purge WP Rocket post cache when a post/product and its SEO meta are updated.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_post_save_purge_rocket( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! God_Seo_Helper::get_opt( 'god_seo_options', 'wp_rocket_auto_purge', 1 ) ) {
			return;
		}
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		}
	}

	/**
	 * Purge entire WP Rocket domain cache and trigger sitemap preload.
	 *
	 * @return array Status report.
	 */
	public static function purge_wp_rocket_cache() {
		$cleaned   = false;
		$preloaded = false;

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$cleaned = true;
		}
		if ( function_exists( 'run_rocket_sitemap_preload' ) ) {
			run_rocket_sitemap_preload();
			$preloaded = true;
		}

		// Also clear WordPress object cache.
		wp_cache_flush();

		return array(
			'rocket_detected' => $cleaned,
			'preloaded'       => $preloaded,
			'message'         => $cleaned
				? 'کش WP Rocket و کش نقشه سایت با موفقیت پاکسازی و پیش‌بارگذاری (Preload) شد.'
				: 'کش داخلی وردپرس پاکسازی شد (در صورت فعال بودن WP Rocket، کش دامنه نیز به صورت خودکار پاکسازی می‌شود).',
		);
	}

	/**
	 * Extract readable text from ACF custom fields and Elementor data for SEO analysis & Link Counter.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_extra_post_content( $post_id ) {
		$extra = array();

		// ACF fields if active.
		if ( god_seo()->modules->is_active( 'acf' ) && function_exists( 'get_fields' ) ) {
			$fields = get_fields( $post_id );
			if ( is_array( $fields ) ) {
				array_walk_recursive(
					$fields,
					function( $val ) use ( &$extra ) {
						if ( is_string( $val ) && strlen( $val ) > 3 ) {
							$extra[] = $val;
						}
					}
				);
			}
		}

		// Elementor data if present.
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! empty( $elementor_data ) && is_string( $elementor_data ) ) {
			$decoded = json_decode( $elementor_data, true );
			if ( is_array( $decoded ) ) {
				array_walk_recursive(
					$decoded,
					function( $val, $key ) use ( &$extra ) {
						if ( in_array( $key, array( 'editor', 'title', 'text', 'description' ), true ) && is_string( $val ) ) {
							$extra[] = $val;
						}
					}
				);
			}
		}

		return implode( ' ', $extra );
	}

	/**
	 * Output SEO Meta & Schema in Classic AMP templates.
	 */
	public function output_amp_seo_meta() {
		if ( ! is_singular() || ! God_Seo_Ownership::owns( 'head' ) ) {
			return;
		}
		$post = get_queried_object();
		if ( $post instanceof WP_Post && God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
			$desc = get_post_meta( $post->ID, '_god_seo_description', true );
			$desc = ! empty( $desc ) ? God_Seo_Helper::replace_vars( $desc, $post ) : God_Seo_Helper::replace_vars( '%excerpt%', $post );
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
	}

	/**
	 * Output QAPage Schema for bbPress topics.
	 */
	public function maybe_output_bbpress_qa_schema() {
		if ( ! God_Seo_Ownership::owns( 'schema' ) ) {
			return;
		}
		if ( function_exists( 'bbp_is_single_topic' ) && bbp_is_single_topic() ) {
			$topic_id = get_the_ID();
			if ( ! God_Seo_Helper::is_post_publicly_readable( $topic_id ) ) {
				return;
			}
			$schema   = array(
				'@context'   => 'https://schema.org',
				'@type'      => 'QAPage',
				'mainEntity' => array(
					'@type'       => 'Question',
					'name'        => God_Seo_Helper::decode_entities( get_the_title( $topic_id ) ),
					'text'        => God_Seo_Helper::decode_entities( wp_strip_all_tags( get_post_field( 'post_content', $topic_id ) ) ),
					'answerCount' => function_exists( 'bbp_get_topic_reply_count' ) ? (int) bbp_get_topic_reply_count( $topic_id ) : 0,
				),
			);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- script-safe JSON, see json_for_script().
			echo God_Seo_Helper::json_script_tag( $schema );
		}
	}

	/**
	 * Add Apple/Google Podcast namespace to RSS2 feed.
	 */
	public function add_podcast_itunes_namespace() {
		echo ' xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" ';
	}

	/**
	 * 1-Click Import SEO Metadata, Redirections & 404 Logs from Rank Math or Yoast SEO.
	 *
	 * @param string $source 'rankmath' | 'yoast'.
	 * @return array Summary of imported items.
	 */
	public static function import_from_plugin( $source = 'rankmath' ) {
		global $wpdb;
		$imported_meta      = 0;
		$imported_redirects = 0;

		if ( 'rankmath' === $source ) {
			$map = array(
				'rank_math_title'              => '_god_seo_title',
				'rank_math_description'        => '_god_seo_description',
				'rank_math_focus_keyword'      => '_god_seo_keywords',
				'rank_math_canonical_url'      => '_god_seo_canonical',
				'rank_math_pillar_content'     => '_god_seo_pillar_content',
				'rank_math_breadcrumb_title'   => '_god_seo_breadcrumb_title',
				'rank_math_facebook_title'     => '_god_seo_og_title',
				'rank_math_facebook_description' => '_god_seo_og_description',
				'rank_math_facebook_image'     => '_god_seo_og_image',
				'rank_math_seo_score'          => '_god_seo_score',
			);

			foreach ( $map as $old_key => $new_key ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", $old_key ),
					ARRAY_A
				);
				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						if ( '' !== $row['meta_value'] ) {
							update_post_meta( (int) $row['post_id'], $new_key, $row['meta_value'] );
							$imported_meta++;
						}
					}
				}
			}

			// Import Rank Math redirections table if it exists.
			$rm_redir_table = $wpdb->prefix . 'rank_math_redirections';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rm_redir_table ) ) === $rm_redir_table ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rm_rows = $wpdb->get_results( "SELECT * FROM {$rm_redir_table} WHERE status = 'active' LIMIT 500", ARRAY_A );
				if ( is_array( $rm_rows ) ) {
					$cmp_map = array(
						'exact'      => 'exact',
						'contains'   => 'contains',
						'start'      => 'starts_with',
						'end'        => 'ends_with',
						'regex'      => 'regex',
						'starts_with'=> 'starts_with',
						'ends_with'  => 'ends_with',
					);
					foreach ( $rm_rows as $r ) {
						$raw_s   = isset( $r['sources'] ) ? (string) $r['sources'] : '';
						$sources = is_serialized( $raw_s ) ? @unserialize( trim( $raw_s ), array( 'allowed_classes' => false ) ) : json_decode( $raw_s, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
						if ( is_array( $sources ) ) {
							foreach ( $sources as $src_item ) {
								if ( ! is_array( $src_item ) || empty( $src_item['pattern'] ) ) {
									continue;
								}
								$cmp = ! empty( $src_item['comparison'] ) ? strtolower( (string) $src_item['comparison'] ) : 'exact';
								God_Seo_Redirections::create_redirect(
									$src_item['pattern'],
									$r['url_to'],
									(int) $r['header_code'],
									isset( $cmp_map[ $cmp ] ) ? $cmp_map[ $cmp ] : 'exact'
								);
								$imported_redirects++;
							}
						}
					}
					if ( $imported_redirects > 0 && method_exists( 'God_Seo_Redirections', 'invalidate_cache' ) ) {
						God_Seo_Redirections::invalidate_cache();
					}
				}
			}
		} elseif ( 'yoast' === $source ) {
			$map = array(
				'_yoast_wpseo_title'              => '_god_seo_title',
				'_yoast_wpseo_metadesc'           => '_god_seo_description',
				'_yoast_wpseo_focuskw'            => '_god_seo_keywords',
				'_yoast_wpseo_canonical'          => '_god_seo_canonical',
				'_yoast_wpseo_is_cornerstone'     => '_god_seo_pillar_content',
				'_yoast_wpseo_bctitle'            => '_god_seo_breadcrumb_title',
				'_yoast_wpseo_opengraph-title'    => '_god_seo_og_title',
				'_yoast_wpseo_opengraph-description' => '_god_seo_og_description',
				'_yoast_wpseo_opengraph-image'    => '_god_seo_og_image',
			);

			foreach ( $map as $old_key => $new_key ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", $old_key ),
					ARRAY_A
				);
				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						if ( '' !== $row['meta_value'] ) {
							update_post_meta( (int) $row['post_id'], $new_key, $row['meta_value'] );
							$imported_meta++;
						}
					}
				}
			}
		}

		return array(
			'success'            => true,
			'imported_meta'      => $imported_meta,
			'imported_redirects' => $imported_redirects,
			'message'            => sprintf(
				'درون‌ریزی با موفقیت انجام شد: %d فیلد متای سئو و %d ریدایرکت از %s منتقل گردید.',
				$imported_meta,
				$imported_redirects,
				'rankmath' === $source ? 'Rank Math SEO' : 'Yoast SEO'
			),
		);
	}
}
