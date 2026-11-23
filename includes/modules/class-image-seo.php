<?php
/**
 * Module: Image SEO (سئو خودکار تصاویر + تولید هوشمند Alt با AvalAI).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Image_Seo {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'the_content', array( $this, 'inject_missing_image_attributes' ), 30 );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'filter_attachment_image_attrs' ), 20, 2 );
	}

	/**
	 * Dynamically add missing alt and title attributes to <img> tags inside post content.
	 *
	 * @param string $content Post HTML content.
	 * @return string
	 */
	public function inject_missing_image_attributes( $content ) {
		if ( is_admin() || empty( $content ) ) {
			return $content;
		}

		$auto_alt   = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_alt', 1 );
		$auto_title = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_title', 1 );

		if ( ! $auto_alt && ! $auto_title ) {
			return $content;
		}

		$alt_tpl   = God_Seo_Helper::get_opt( 'god_seo_options', 'image_alt_format', '%title% - %sitename%' );
		$title_tpl = God_Seo_Helper::get_opt( 'god_seo_options', 'image_title_format', '%title%' );

		$cur_post   = get_post();
		$alt_text   = God_Seo_Helper::replace_vars( $alt_tpl, $cur_post );
		$title_text = God_Seo_Helper::replace_vars( $title_tpl, $cur_post );

		$result = preg_replace_callback(
			'/<img\s([^>]+)>/i',
			function( $matches ) use ( $auto_alt, $auto_title, $alt_text, $title_text ) {
				$attrs = rtrim( trim( $matches[1] ), '/' );

				// Fallback to humanized filename if %title% is empty.
				$fallback = $alt_text;
				if ( empty( $fallback ) && preg_match( '/src=(["\'])(.*?)\1/i', $attrs, $src_m ) ) {
					$url_path = (string) wp_parse_url( $src_m[2], PHP_URL_PATH );
					$filename = '' !== $url_path ? pathinfo( $url_path, PATHINFO_FILENAME ) : '';
					$fallback = str_replace( array( '-', '_' ), ' ', urldecode( (string) $filename ) );
				}

				// Only add alt when the attribute is entirely missing: alt="" is an intentional
				// "decorative image" marker and must be preserved.
				if ( $auto_alt && ! preg_match( '/(?<![\w-])alt\s*=/i', $attrs ) ) {
					$attrs .= ' alt="' . esc_attr( $fallback ) . '"';
				}

				if ( $auto_title && ! preg_match( '/(?<![\w-])title\s*=/i', $attrs ) && ! empty( $title_text ) ) {
					$attrs .= ' title="' . esc_attr( $title_text ) . '"';
				}

				return '<img ' . $attrs . '>';
			},
			$content
		);
		return is_string( $result ) ? $result : $content;
	}

	/**
	 * Filter wp_get_attachment_image_attributes for thumbnails & WooCommerce product galleries.
	 *
	 * @param array   $attr       Attributes array.
	 * @param WP_Post $attachment Attachment post object.
	 * @return array
	 */
	public function filter_attachment_image_attrs( $attr, $attachment ) {
		if ( is_admin() ) {
			return $attr;
		}
		$ctx_post = get_post();

		if ( empty( $attr['alt'] ) && God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_alt', 1 ) ) {
			$tpl         = God_Seo_Helper::get_opt( 'god_seo_options', 'image_alt_format', '%title% - %sitename%' );
			$computed    = God_Seo_Helper::replace_vars( $tpl, $ctx_post );
			$attr['alt'] = ! empty( $computed ) ? $computed : $attachment->post_title;
		}

		if ( empty( $attr['title'] ) && God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_title', 1 ) ) {
			$tpl           = God_Seo_Helper::get_opt( 'god_seo_options', 'image_title_format', '%title%' );
			$computed      = God_Seo_Helper::replace_vars( $tpl, $ctx_post );
			$attr['title'] = ! empty( $computed ) ? $computed : $attachment->post_title;
		}

		return $attr;
	}
}
