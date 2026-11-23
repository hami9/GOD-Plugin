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
		add_action( 'add_attachment', array( $this, 'auto_populate_attachment_meta' ) );
	}

	/**
	 * Apply configured text case normalization (`none`|`title`|`sentence`|`lower`|`upper`).
	 *
	 * @param string $text Input text.
	 * @return string
	 */
	private static function apply_case_transform( $text ) {
		$mode = (string) God_Seo_Helper::get_opt( 'god_seo_options', 'image_case_mode', 'none' );
		$text = trim( (string) $text );
		if ( '' === $text || 'none' === $mode ) {
			return $text;
		}
		if ( 'lower' === $mode ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		}
		if ( 'upper' === $mode ) {
			return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
		}
		if ( 'title' === $mode ) {
			return function_exists( 'mb_convert_case' ) ? mb_convert_case( $text, MB_CASE_TITLE, 'UTF-8' ) : ucwords( strtolower( $text ) );
		}
		if ( 'sentence' === $mode ) {
			$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
			return function_exists( 'mb_strtoupper' ) ? ( mb_strtoupper( mb_substr( $lower, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $lower, 1, null, 'UTF-8' ) ) : ucfirst( $lower );
		}
		return $text;
	}

	/**
	 * Auto-populate Alt, Caption & Description when uploading new images to the Media Library.
	 *
	 * @param int $attachment_id Attachment post ID.
	 */
	public function auto_populate_attachment_meta( $attachment_id ) {
		$att = get_post( $attachment_id );
		if ( ! ( $att instanceof WP_Post ) || 0 !== strpos( (string) $att->post_mime_type, 'image/' ) ) {
			return;
		}
		$parent    = $att->post_parent > 0 ? get_post( $att->post_parent ) : null;
		$clean_fn  = self::apply_case_transform( str_replace( array( '-', '_' ), ' ', (string) $att->post_title ) );
		$auto_alt  = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_alt', 1 );
		$auto_cap  = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_caption', 0 );
		$auto_desc = (bool) God_Seo_Helper::get_opt( 'god_seo_options', 'image_auto_description', 0 );

		if ( $auto_alt && '' === (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) {
			$alt_tpl  = God_Seo_Helper::get_opt( 'god_seo_options', 'image_alt_format', '%title% - %sitename%' );
			$computed = $parent ? God_Seo_Helper::replace_vars( $alt_tpl, $parent ) : $clean_fn;
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( self::apply_case_transform( $computed ?: $clean_fn ) ) );
		}

		$upd = array( 'ID' => $attachment_id );
		if ( $auto_cap && '' === trim( (string) $att->post_excerpt ) ) {
			$cap_tpl              = God_Seo_Helper::get_opt( 'god_seo_options', 'image_caption_format', '%title%' );
			$upd['post_excerpt']  = sanitize_text_field( self::apply_case_transform( $parent ? God_Seo_Helper::replace_vars( $cap_tpl, $parent ) : $clean_fn ) );
		}
		if ( $auto_desc && '' === trim( (string) $att->post_content ) ) {
			$desc_tpl             = God_Seo_Helper::get_opt( 'god_seo_options', 'image_description_format', '%title% - %sitename%' );
			$upd['post_content']  = sanitize_textarea_field( self::apply_case_transform( $parent ? God_Seo_Helper::replace_vars( $desc_tpl, $parent ) : $clean_fn ) );
		}
		if ( count( $upd ) > 1 ) {
			wp_update_post( $upd );
		}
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
