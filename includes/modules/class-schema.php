<?php
/**
 * Module: Schema & Structured Data (طرحواره و داده‌های ساختاریافته PRO - کاتالوگ کامل ۲۰+ اسکیما).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'God_Seo_Ownership' ) ) {
	require_once dirname( __DIR__ ) . '/class-seo-ownership.php';
}

class God_Seo_Schema {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output_json_ld_graph' ), 15 );
	}

	/**
	 * Return full Schema Catalog matching the exact 20 cards in the Schema Generator UI.
	 *
	 * @return array
	 */
	public static function get_schema_catalog() {
		return array(
			'WooCommerceProduct' => array(
				'id'    => 'WooCommerceProduct',
				'type'  => 'Product',
				'title' => 'محصول ووکامرس',
				'en'    => 'WooCommerce Product',
				'icon'  => 'dashicons-cart',
				'desc'  => 'خواندن خودکار قیمت، موجودی، امتیازات، برند، GTIN/MPN و گارانتی از محصول ووکامرس.',
			),
			'Product'            => array(
				'id'    => 'Product',
				'type'  => 'Product',
				'title' => 'Product',
				'en'    => 'Product',
				'icon'  => 'dashicons-products',
				'desc'  => 'اسکیمای محصول سفارشی با امکان تعیین دستی قیمت، برند، شناسه کالا و وضعیت موجودی.',
			),
			'Article'            => array(
				'id'    => 'Article',
				'type'  => 'Article',
				'title' => 'Article',
				'en'    => 'Article / BlogPosting / NewsArticle',
				'icon'  => 'dashicons-media-document',
				'desc'  => 'مقاله استاندارد، پست وبلاگ یا مقاله خبری با پشتیبانی از Speakable.',
			),
			'Book'               => array(
				'id'    => 'Book',
				'type'  => 'Book',
				'title' => 'Book',
				'en'    => 'Book',
				'icon'  => 'dashicons-book',
				'desc'  => 'معرفی کتاب، شابک (ISBN)، نویسنده، ناشر و نسخه انتشار.',
			),
			'Course'             => array(
				'id'    => 'Course',
				'type'  => 'Course',
				'title' => 'Course',
				'en'    => 'Course',
				'icon'  => 'dashicons-welcome-learn-more',
				'desc'  => 'دوره آموزشی آنلاین یا حضوری به همراه مدرس و موسسه ارائه‌دهنده.',
			),
			'Dataset'            => array(
				'id'    => 'Dataset',
				'type'  => 'Dataset',
				'title' => 'Dataset',
				'en'    => 'Dataset',
				'icon'  => 'dashicons-database',
				'desc'  => 'مجموعه داده‌های آماری و پژوهشی برای Google Dataset Search و مدل‌های هوش مصنوعی.',
			),
			'Event'              => array(
				'id'    => 'Event',
				'type'  => 'Event',
				'title' => 'Event',
				'en'    => 'Event',
				'icon'  => 'dashicons-calendar-alt',
				'desc'  => 'رویداد، کنفرانس، وبینار یا همایش با تاریخ، مکان و وضعیت بلیت.',
			),
			'FAQ'                => array(
				'id'    => 'FAQ',
				'type'  => 'FAQPage',
				'title' => 'FAQ',
				'en'    => 'FAQPage',
				'icon'  => 'dashicons-editor-ul',
				'desc'  => 'سوالات متداول برای نمایش آکاردئونی در نتایج گوگل و استناد مستقیم در هوش مصنوعی.',
			),
			'FactCheck'          => array(
				'id'    => 'FactCheck',
				'type'  => 'ClaimReview',
				'title' => 'FactCheck',
				'en'    => 'FactCheck (ClaimReview)',
				'icon'  => 'dashicons-yes-alt',
				'desc'  => 'بررسی صحت ادعاها (ClaimReview) برای مقالات راستی‌آزمایی و بررسی تخصصی.',
			),
			'HowTo'              => array(
				'id'    => 'HowTo',
				'type'  => 'HowTo',
				'title' => 'HowTo',
				'en'    => 'HowTo',
				'icon'  => 'dashicons-list-view',
				'desc'  => 'آموزش گام‌به‌گام انجام کار به همراه مراحل، ابزارها و زمان مورد نیاز.',
			),
			'JobPosting'         => array(
				'id'    => 'JobPosting',
				'type'  => 'JobPosting',
				'title' => 'Job Posting',
				'en'    => 'Job Posting',
				'icon'  => 'dashicons-megaphone',
				'desc'  => 'آگهی استخدام به همراه عنوان شغلی، حقوق، نوع همکاری و سازمان استخدام‌کننده.',
			),
			'Movie'              => array(
				'id'    => 'Movie',
				'type'  => 'Movie',
				'title' => 'Movie',
				'en'    => 'Movie',
				'icon'  => 'dashicons-format-video',
				'desc'  => 'معرفی فیلم و سریال به همراه کارگردان، بازیگران و امتیاز.',
			),
			'Music'              => array(
				'id'    => 'Music',
				'type'  => 'MusicAlbum',
				'title' => 'Music',
				'en'    => 'MusicGroup / MusicAlbum',
				'icon'  => 'dashicons-format-audio',
				'desc'  => 'آلبوم موسیقی، قطعه صوتی یا هنرمند موسیقی.',
			),
			'Person'             => array(
				'id'    => 'Person',
				'type'  => 'Person',
				'title' => 'Person',
				'en'    => 'Person',
				'icon'  => 'dashicons-admin-users',
				'desc'  => 'معرفی شخص، متخصص، نویسنده یا مدیر به همراه عنوان شغلی و شبکه‌های اجتماعی.',
			),
			'PodcastEpisode'     => array(
				'id'    => 'PodcastEpisode',
				'type'  => 'PodcastEpisode',
				'title' => 'Podcast Episode',
				'en'    => 'Podcast Episode',
				'icon'  => 'dashicons-microphone',
				'desc'  => 'اپیزود پادکست صوتی به همراه مدت زمان، شماره اپیزود و لینک فایل صوتی.',
			),
			'Recipe'             => array(
				'id'    => 'Recipe',
				'type'  => 'Recipe',
				'title' => 'Recipe',
				'en'    => 'Recipe',
				'icon'  => 'dashicons-carrot',
				'desc'  => 'دستور پخت غذا به همراه مواد اولیه، زمان پخت و کالری.',
			),
			'Restaurant'         => array(
				'id'    => 'Restaurant',
				'type'  => 'Restaurant',
				'title' => 'Restaurant',
				'en'    => 'Restaurant',
				'icon'  => 'dashicons-store',
				'desc'  => 'رستوران یا کافه به همراه نوع غذا، منو، ساعات کاری و محدوده قیمت.',
			),
			'Service'            => array(
				'id'    => 'Service',
				'type'  => 'Service',
				'title' => 'Service',
				'en'    => 'Service',
				'icon'  => 'dashicons-Awards',
				'desc'  => 'معرفی خدمات تخصصی شرکت یا وب‌سایت به همراه منطقه تحت پوشش و تعرفه.',
			),
			'Software'           => array(
				'id'    => 'Software',
				'type'  => 'SoftwareApplication',
				'title' => 'Software',
				'en'    => 'SoftwareApplication',
				'icon'  => 'dashicons-desktop',
				'desc'  => 'نرم‌افزار، اپلیکیشن موبایل یا افزونه به همراه سیستم‌عامل، نسخه و قیمت.',
			),
			'Video'              => array(
				'id'    => 'Video',
				'type'  => 'VideoObject',
				'title' => 'Video',
				'en'    => 'VideoObject',
				'icon'  => 'dashicons-video-alt3',
				'desc'  => 'ویدیو آموزشی یا معرفی محصول (با پشتیبانی از آپارات، یوتیوب و ویدیو مستقیم).',
			),
		);
	}

	/**
	 * Return simple key=>label map for dropdowns.
	 *
	 * @return array
	 */
	public static function get_supported_schema_types() {
		$catalog = self::get_schema_catalog();
		$out     = array();
		foreach ( $catalog as $key => $item ) {
			$out[ $key ] = $item['title'] . ' (' . $item['en'] . ')';
		}
		$out['None'] = 'بدون اسکیما (غیرفعال)';
		return $out;
	}

	/**
	 * Output unified @graph JSON-LD structured data in <head>.
	 */
	public function output_json_ld_graph() {
		// Another SEO plugin owns the JSON-LD graph (incl. breadcrumbs schema).
		if ( ! God_Seo_Ownership::owns( 'schema' ) ) {
			return;
		}

		$graph = array();

		// 1. WebSite Node with SearchAction.
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => home_url( '/#website' ),
			'url'             => home_url( '/' ),
			'name'            => God_Seo_Helper::decode_entities( get_bloginfo( 'name' ) ),
			'description'     => God_Seo_Helper::decode_entities( get_bloginfo( 'description' ) ),
			'inLanguage'      => self::site_language(),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);

		// 2. Organization / LocalBusiness Node.
		if ( god_seo()->modules->is_active( 'local-seo' ) && class_exists( 'God_Seo_Local_Seo' ) ) {
			$org_node = God_Seo_Local_Seo::build_organization_node();
			if ( ! empty( $org_node ) ) {
				$graph[] = $org_node;
			}
		}

		// 3. BreadcrumbList Node.
		$breadcrumb_node = self::build_breadcrumb_node();
		if ( ! empty( $breadcrumb_node ) ) {
			$graph[] = $breadcrumb_node;
		}

		// 4a. Archive nodes: CollectionPage + ItemList, Brand, term FAQ.
		if ( ( is_category() || is_tag() || is_tax() ) && class_exists( 'God_Seo_Growth_Taxonomy' ) ) {
			foreach ( God_Seo_Growth_Taxonomy::schema_nodes() as $tax_node ) {
				$graph[] = $tax_node;
			}
		}

		// 4. Singular Post / Page / Product Nodes.
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$primary = $this->build_singular_node( $post );
				if ( ! empty( $primary ) ) {
					$graph[] = $primary;
				}

				// Additional attached schemas from the Schema Generator modal (_god_seo_extra_schemas).
				$extra_schemas = get_post_meta( $post->ID, '_god_seo_extra_schemas', true );
				if ( is_string( $extra_schemas ) && ! empty( $extra_schemas ) ) {
					$extra_schemas = json_decode( $extra_schemas, true );
				}
				if ( is_array( $extra_schemas ) ) {
					foreach ( $extra_schemas as $extra_item ) {
						$built = $this->build_extra_schema_node( $post, $extra_item );
						if ( ! empty( $built ) ) {
							$graph[] = $built;
						}
					}
				}

				// FAQPage node if FAQs are stored on this post.
				$faqs = get_post_meta( $post->ID, '_god_seo_faqs', true );
				if ( is_string( $faqs ) && ! empty( $faqs ) ) {
					$faqs = json_decode( $faqs, true );
				}
				if ( is_array( $faqs ) && ! empty( $faqs ) && God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
					$faq_entities = array();
					foreach ( $faqs as $f ) {
						if ( is_array( $f ) && ! empty( $f['question'] ) && ! empty( $f['answer'] ) ) {
							$faq_entities[] = array(
								'@type'          => 'Question',
								'name'           => God_Seo_Helper::decode_entities( wp_strip_all_tags( $f['question'] ) ),
								'acceptedAnswer' => array(
									'@type' => 'Answer',
									'text'  => wp_kses_post( $f['answer'] ),
								),
							);
						}
					}
					if ( ! empty( $faq_entities ) ) {
						$graph[] = array(
							'@type'      => 'FAQPage',
							'@id'        => get_permalink( $post ) . '#faq',
							'mainEntity' => $faq_entities,
						);
					}
				}

				// Custom JSON-LD override/addition if defined on post.
				$custom_json = get_post_meta( $post->ID, '_god_seo_custom_schema', true );
				if ( ! empty( $custom_json ) && is_string( $custom_json ) ) {
					$decoded = json_decode( $custom_json, true );
					if ( is_array( $decoded ) && ! empty( $decoded ) ) {
						// A JSON object is one node; a JSON list is several nodes.
						$nodes = array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) ? $decoded : array( $decoded );
						foreach ( $nodes as $custom_node ) {
							if ( is_array( $custom_node ) && ! empty( $custom_node ) ) {
								unset( $custom_node['@context'] );
								$graph[] = $custom_node;
							}
						}
					}
				}

				// Global Schema Templates (الگوهای اسکیما) matching current post type.
				$global_templates = get_option( 'god_seo_schema_templates', array() );
				if ( is_array( $global_templates ) ) {
					foreach ( $global_templates as $gt ) {
						if ( ! is_array( $gt ) ) {
							continue;
						}
						if ( class_exists( 'God_Seo_Parity_Pro' ) ) {
							$match = God_Seo_Parity_Pro::matches_schema_template( $gt, $post );
						} else {
							$cond  = isset( $gt['condition'] ) ? $gt['condition'] : '';
							$match = ( 'entire_site' === $cond )
								|| ( 'all_products' === $cond && 'product' === $post->post_type )
								|| ( 'all_posts' === $cond && 'post' === $post->post_type )
								|| ( 'all_pages' === $cond && 'page' === $post->post_type );
						}
						if ( $match && ! empty( $gt['schema_type'] ) ) {
							$tpl_node = $this->build_extra_schema_node(
								$post,
								array(
									'id'       => $gt['schema_type'],
									'headline' => ! empty( $gt['name'] ) ? $gt['name'] : get_the_title( $post ),
								)
							);
							// Do not duplicate a node the post already emits (same @type and @id).
							if ( ! empty( $tpl_node ) && ! $this->graph_has_node( $graph, $tpl_node ) ) {
								$graph[] = $tpl_node;
							}
						}
					}
				}
			}
		}

		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		echo "\n<!-- GOD SEO Schema & GEO Entity Graph -->\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- script-safe JSON, see json_for_script().
		echo God_Seo_Helper::json_script_tag( $payload );
	}

	/**
	 * Build primary Schema node for a singular WP_Post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array|null
	 */
	public function build_singular_node( $post ) {
		$schema_type = get_post_meta( $post->ID, '_god_seo_schema_type', true );

		if ( empty( $schema_type ) ) {
			if ( 'product' === $post->post_type ) {
				$schema_type = 'WooCommerceProduct';
			} elseif ( 'page' === $post->post_type ) {
				$schema_type = God_Seo_Helper::get_opt( 'god_seo_titles', 'page_schema', 'Article' );
			} else {
				$schema_type = God_Seo_Helper::get_opt( 'god_seo_titles', 'post_schema', 'Article' );
			}
		}

		if ( 'None' === $schema_type ) {
			return null;
		}

		if ( in_array( $schema_type, array( 'Product', 'WooCommerceProduct' ), true ) && class_exists( 'God_Seo_Woocommerce' ) ) {
			return God_Seo_Woocommerce::build_product_schema( $post );
		}

		$catalog     = self::get_schema_catalog();
		$mapped_type = isset( $catalog[ $schema_type ]['type'] ) ? $catalog[ $schema_type ]['type'] : $schema_type;

		$permalink = get_permalink( $post );
		$title     = get_post_meta( $post->ID, '_god_seo_title', true );
		$title     = ! empty( $title ) ? God_Seo_Helper::replace_vars( $title, $post ) : get_the_title( $post );
		$desc      = get_post_meta( $post->ID, '_god_seo_description', true );
		$desc      = ! empty( $desc ) ? God_Seo_Helper::replace_vars( $desc, $post ) : God_Seo_Helper::replace_vars( '%excerpt%', $post );
		if ( ! God_Seo_Helper::is_post_publicly_readable( $post, false ) ) {
			// Protected content: never expose author-typed or derived text beyond the title.
			$desc = '';
		}
		$title     = God_Seo_Helper::decode_entities( $title );
		$desc      = God_Seo_Helper::decode_entities( $desc );
		$thumb_url = get_the_post_thumbnail_url( $post, 'full' );
		$author    = God_Seo_Helper::decode_entities( get_the_author_meta( 'display_name', $post->post_author ) );

		$node = array(
			'@type'            => $mapped_type,
			'@id'              => $permalink . '#primary',
			'headline'         => $title,
			'name'             => $title,
			'description'      => $desc,
			'url'              => $permalink,
			'datePublished'    => get_the_date( 'c', $post ),
			'dateModified'     => get_the_modified_date( 'c', $post ),
			'inLanguage'       => self::site_language(),
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => $permalink,
			),
			'author'           => array(
				'@type' => 'Person',
				'name'  => $author ? $author : God_Seo_Helper::decode_entities( get_bloginfo( 'name' ) ),
			),
			'publisher'        => array(
				'@id' => home_url( '/#organization' ),
			),
			'speakable'        => array(
				'@type'       => 'SpeakableSpecification',
				'cssSelector' => array( 'h1', '.entry-title', '.entry-content p:first-of-type' ),
			),
		);

		if ( '' === $node['description'] ) {
			unset( $node['description'] );
		}

		if ( 'ClaimReview' === $mapped_type ) {
			$claim                 = get_post_meta( $post->ID, '_god_seo_claim_reviewed', true );
			$node['claimReviewed'] = '' !== (string) $claim ? $claim : $title;

			// Only emit a rating the author actually supplied; never invent a verdict.
			$rating = get_post_meta( $post->ID, '_god_seo_claim_rating', true );
			if ( is_numeric( $rating ) ) {
				$best  = get_post_meta( $post->ID, '_god_seo_claim_rating_best', true );
				$label = get_post_meta( $post->ID, '_god_seo_claim_rating_label', true );

				$node['reviewRating'] = array(
					'@type'       => 'Rating',
					'ratingValue' => $rating + 0,
					'bestRating'  => is_numeric( $best ) ? $best + 0 : 5,
					'worstRating' => 1,
				);
				if ( '' !== (string) $label ) {
					$node['reviewRating']['alternateName'] = wp_strip_all_tags( $label );
				}
			}
		}

		if ( ! empty( $thumb_url ) ) {
			$node['image'] = array(
				'@type' => 'ImageObject',
				'url'   => $thumb_url,
			);
		}

		$kws = get_post_meta( $post->ID, '_god_seo_keywords', true );
		if ( ! empty( $kws ) ) {
			$node['keywords'] = $kws;
		}

		return $node;
	}

	/**
	 * Build an extra schema node added via the Schema Generator modal.
	 *
	 * @param WP_Post $post       Post object.
	 * @param array   $extra_item Extra schema configuration.
	 * @return array|null
	 */
	private function build_extra_schema_node( $post, $extra_item ) {
		if ( ! is_array( $extra_item ) || empty( $extra_item['id'] ) ) {
			return null;
		}
		$catalog = self::get_schema_catalog();
		$id      = $extra_item['id'];
		$type    = isset( $catalog[ $id ]['type'] ) ? $catalog[ $id ]['type'] : $id;

		if ( in_array( $id, array( 'Product', 'WooCommerceProduct' ), true ) && class_exists( 'God_Seo_Woocommerce' ) ) {
			return God_Seo_Woocommerce::build_product_schema( $post );
		}

		$title = ! empty( $extra_item['headline'] ) ? God_Seo_Helper::replace_vars( $extra_item['headline'], $post ) : get_the_title( $post );
		$desc  = ! empty( $extra_item['description'] ) ? God_Seo_Helper::replace_vars( $extra_item['description'], $post ) : God_Seo_Helper::replace_vars( '%excerpt%', $post );
		$title = God_Seo_Helper::decode_entities( $title );
		$desc  = God_Seo_Helper::decode_entities( $desc );

		$node = array(
			'@type'       => $type,
			'name'        => $title,
			'headline'    => $title,
			'description' => God_Seo_Helper::is_post_publicly_readable( $post, false ) ? $desc : '',
			'url'         => get_permalink( $post ),
		);
		if ( '' === $node['description'] ) {
			unset( $node['description'] );
		}
		return $node;
	}

	/**
	 * Does the graph already contain a node of the same @type (and @id, when both have one)?
	 *
	 * @param array $graph Graph nodes.
	 * @param array $node  Candidate node.
	 * @return bool
	 */
	private function graph_has_node( $graph, $node ) {
		foreach ( $graph as $existing ) {
			if ( ! is_array( $existing ) || ! isset( $existing['@type'], $node['@type'] ) || $existing['@type'] !== $node['@type'] ) {
				continue;
			}
			if ( ! isset( $existing['@id'], $node['@id'] ) || $existing['@id'] === $node['@id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Site language tag for inLanguage (e.g. fa-IR), falling back to fa-IR.
	 *
	 * @return string
	 */
	private static function site_language() {
		$lang = get_bloginfo( 'language' );
		return $lang ? $lang : 'fa-IR';
	}

	/**
	 * Build BreadcrumbList JSON-LD node (respecting custom _god_seo_breadcrumb_title).
	 *
	 * @return array|null
	 */
	public static function build_breadcrumb_node() {
		if ( is_front_page() ) {
			return null;
		}

		$items   = array();
		$pos     = 1;
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos++,
			'name'     => God_Seo_Helper::get_opt( 'god_seo_options', 'breadcrumbs_home_label', 'خانه' ),
			'item'     => home_url( '/' ),
		);

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$bc_tax  = 'post' === $post->post_type ? 'category' : ( 'product' === $post->post_type ? 'product_cat' : '' );
				$primary = ( $bc_tax && class_exists( 'God_Seo_Growth_Taxonomy' ) ) ? God_Seo_Growth_Taxonomy::primary_term( $post->ID, $bc_tax ) : null;
				if ( $primary ) {
					// Hierarchical trail through the primary category (parent → child).
					foreach ( God_Seo_Growth_Taxonomy::term_path( $primary ) as $crumb ) {
						$c_link = get_term_link( $crumb );
						if ( ! is_wp_error( $c_link ) ) {
							$items[] = array(
								'@type'    => 'ListItem',
								'position' => $pos++,
								'name'     => $crumb->name,
								'item'     => $c_link,
							);
						}
					}
				} elseif ( 'post' === $post->post_type ) {
					$cats = get_the_category( $post->ID );
					if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
						$items[] = array(
							'@type'    => 'ListItem',
							'position' => $pos++,
							'name'     => $cats[0]->name,
							'item'     => get_category_link( $cats[0]->term_id ),
						);
					}
				} elseif ( 'product' === $post->post_type ) {
					$terms = get_the_terms( $post->ID, 'product_cat' );
					if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
						$term   = reset( $terms );
						$t_link = get_term_link( $term );
						if ( ! is_wp_error( $t_link ) ) {
							$items[] = array(
								'@type'    => 'ListItem',
								'position' => $pos++,
								'name'     => $term->name,
								'item'     => $t_link,
							);
						}
					}
				}

				$bc_title = get_post_meta( $post->ID, '_god_seo_breadcrumb_title', true );
				$items[]  = array(
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => ! empty( $bc_title ) ? $bc_title : get_the_title( $post ),
					'item'     => get_permalink( $post ),
				);
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->name ) ) {
				$trail = ( $term instanceof WP_Term && class_exists( 'God_Seo_Growth_Taxonomy' ) ) ? God_Seo_Growth_Taxonomy::term_path( $term ) : array( $term );
				foreach ( $trail as $crumb ) {
					$t_link = get_term_link( $crumb );
					if ( ! is_wp_error( $t_link ) ) {
						$items[] = array(
							'@type'    => 'ListItem',
							'position' => $pos++,
							'name'     => $crumb->name,
							'item'     => $t_link,
						);
					}
				}
			}
		}

		if ( count( $items ) < 2 ) {
			return null;
		}
		foreach ( $items as $i => $item ) {
			$items[ $i ]['name'] = God_Seo_Helper::decode_entities( $item['name'] );
		}

		$bc_url = home_url( '/' );
		if ( is_singular() ) {
			$bc_url = (string) get_permalink();
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$q_link = get_term_link( get_queried_object() );
			if ( ! is_wp_error( $q_link ) ) {
				$bc_url = (string) $q_link;
			}
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $bc_url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}
}
