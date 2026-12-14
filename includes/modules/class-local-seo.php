<?php
/**
 * Module: Local SEO Iran & Knowledge Graph (سئو محلی و گراف دانش ایران).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Local_Seo {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output_geo_location_meta' ), 8 );
		add_shortcode( 'god_seo_contact_info', array( $this, 'render_contact_shortcode' ) );
		add_shortcode( 'god_seo_breadcrumbs', array( $this, 'render_breadcrumbs_shortcode' ) );
	}

	/**
	 * Output Geographic Meta tags (geo.position, ICBM, geo.placename, geo.region) in <head>.
	 */
	public function output_geo_location_meta() {
		$local = get_option( 'god_seo_local', array() );
		if ( ! self::has_real_geo( $local ) ) {
			return;
		}

		$lat    = sanitize_text_field( $local['latitude'] );
		$lng    = sanitize_text_field( $local['longitude'] );
		$city   = ! empty( $local['city'] ) ? sanitize_text_field( $local['city'] ) : '';
		$region = ! empty( $local['country'] ) ? sanitize_text_field( $local['country'] ) : 'IR';

		echo '<meta name="geo.region" content="' . esc_attr( $region ) . '" />' . "\n";
		if ( '' !== $city ) {
			echo '<meta name="geo.placename" content="' . esc_attr( $city ) . '" />' . "\n";
		}
		echo '<meta name="geo.position" content="' . esc_attr( $lat . ';' . $lng ) . '" />' . "\n";
		echo '<meta name="ICBM" content="' . esc_attr( $lat . ', ' . $lng ) . '" />' . "\n";
	}

	/**
	 * Installer placeholder coordinates (Tehran) are not a real business location.
	 *
	 * @param array $local Local SEO settings.
	 * @return bool
	 */
	private static function has_real_geo( $local ) {
		if ( empty( $local['latitude'] ) || empty( $local['longitude'] ) ) {
			return false;
		}
		$is_default = abs( (float) $local['latitude'] - 35.6892 ) < 0.00001 && abs( (float) $local['longitude'] - 51.3890 ) < 0.00001;
		return ! $is_default;
	}

	/**
	 * Build Organization / LocalBusiness Schema node for @graph.
	 *
	 * The full LocalBusiness node (address, hours, geo, price range) is only
	 * emitted once a real street address is saved; installer defaults are never
	 * published as facts. Until then a minimal Organization node is returned so
	 * the publisher reference stays valid.
	 *
	 * @return array
	 */
	public static function build_organization_node() {
		$local = get_option( 'god_seo_local', array() );
		$local = is_array( $local ) ? $local : array();
		$type  = ! empty( $local['business_type'] ) ? $local['business_type'] : 'LocalBusiness';
		$name  = God_Seo_Helper::decode_entities( ! empty( $local['business_name'] ) ? $local['business_name'] : get_bloginfo( 'name' ) );

		$same_as = array();
		foreach ( array( 'instagram_url', 'telegram_url', 'aparat_url', 'linkedin_url', 'enamad_url', 'map_url' ) as $social_key ) {
			if ( ! empty( $local[ $social_key ] ) ) {
				$same_as[] = esc_url_raw( $local[ $social_key ] );
			}
		}

		$has_address = ! empty( $local['street_address'] );
		// The installer seeds the admin e-mail; do not publish it as a business contact.
		$email = ! empty( $local['email'] ) && get_option( 'admin_email' ) !== $local['email'] ? $local['email'] : '';

		$node = array(
			'@type' => $has_address ? $type : 'Organization',
			'@id'   => home_url( '/#organization' ),
			'name'  => $name,
			'url'   => home_url( '/' ),
		);
		if ( ! empty( $local['phone'] ) ) {
			$node['telephone'] = $local['phone'];
		}
		if ( '' !== $email ) {
			$node['email'] = $email;
		}

		if ( $has_address ) {
			$address = array(
				'@type'         => 'PostalAddress',
				'streetAddress' => $local['street_address'],
			);
			foreach ( array(
				'addressLocality' => 'city',
				'addressRegion'   => 'province',
				'postalCode'      => 'postal_code',
				'addressCountry'  => 'country',
			) as $schema_key => $opt_key ) {
				if ( ! empty( $local[ $opt_key ] ) ) {
					$address[ $schema_key ] = $local[ $opt_key ];
				}
			}
			$node['address'] = $address;

			// Price range and hours are omitted while they still equal the installer defaults.
			if ( ! empty( $local['price_range'] ) && '$$' !== $local['price_range'] ) {
				$node['priceRange'] = $local['price_range'];
			}

			$days_raw = ! empty( $local['opening_days'] ) ? (string) $local['opening_days'] : '';
			$opens    = ! empty( $local['opens'] ) ? (string) $local['opens'] : '';
			$closes   = ! empty( $local['closes'] ) ? (string) $local['closes'] : '';
			$is_default_hours = 'Saturday,Sunday,Monday,Tuesday,Wednesday,Thursday' === $days_raw && '09:00' === $opens && '18:00' === $closes;
			if ( '' !== $days_raw && '' !== $opens && '' !== $closes && ! $is_default_hours ) {
				$node['openingHoursSpecification'] = array(
					array(
						'@type'     => 'OpeningHoursSpecification',
						'dayOfWeek' => array_map( 'trim', explode( ',', $days_raw ) ),
						'opens'     => $opens,
						'closes'    => $closes,
					),
				);
			}
		}

		if ( ! empty( $local['logo_url'] ) ) {
			$node['logo']  = $local['logo_url'];
			$node['image'] = $local['logo_url'];
		}

		if ( $has_address && self::has_real_geo( $local ) ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $local['latitude'],
				'longitude' => (float) $local['longitude'],
			);
		}

		if ( ! empty( $same_as ) ) {
			$node['sameAs'] = array_values( $same_as );
		}

		return $node;
	}

	/**
	 * Render [god_seo_contact_info] shortcode for Local SEO pages.
	 *
	 * @return string
	 */
	public function render_contact_shortcode() {
		$local = get_option( 'god_seo_local', array() );
		$local = is_array( $local ) ? $local : array();
		$name  = ! empty( $local['business_name'] ) ? $local['business_name'] : get_bloginfo( 'name' );
		$addr  = implode(
			'، ',
			array_filter(
				array(
					isset( $local['province'] ) ? trim( (string) $local['province'] ) : '',
					isset( $local['city'] ) ? trim( (string) $local['city'] ) : '',
					isset( $local['street_address'] ) ? trim( (string) $local['street_address'] ) : '',
				)
			)
		);

		ob_start();
		?>
		<div class="god-seo-local-card" dir="rtl" style="padding:20px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;line-height:1.8;">
			<h3 style="margin-top:0;"><?php echo esc_html( $name ); ?></h3>
			<?php if ( '' !== $addr ) : ?>
				<div><strong>آدرس:</strong> <?php echo esc_html( $addr ); ?></div>
			<?php endif; ?>
			<?php if ( ! empty( $local['phone'] ) ) : ?>
				<div><strong>تلفن تماس:</strong> <a href="tel:<?php echo esc_attr( $local['phone'] ); ?>"><?php echo esc_html( $local['phone'] ); ?></a></div>
			<?php endif; ?>
			<?php if ( ! empty( $local['opens'] ) && ! empty( $local['closes'] ) ) : ?>
				<div><strong>ساعات کاری:</strong> شنبه تا پنجشنبه از <?php echo esc_html( $local['opens'] ); ?> تا <?php echo esc_html( $local['closes'] ); ?></div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render [god_seo_breadcrumbs] shortcode.
	 *
	 * @return string
	 */
	public function render_breadcrumbs_shortcode() {
		$node = God_Seo_Schema::build_breadcrumb_node();
		if ( empty( $node['itemListElement'] ) ) {
			return '';
		}

		$sep    = God_Seo_Helper::get_opt( 'god_seo_options', 'breadcrumbs_sep', '»' );
		$pieces = array();

		foreach ( $node['itemListElement'] as $idx => $item ) {
			$is_last = ( $idx === count( $node['itemListElement'] ) - 1 );
			if ( $is_last ) {
				$pieces[] = '<span class="god-seo-bc-current" aria-current="page">' . esc_html( $item['name'] ) . '</span>';
			} else {
				$pieces[] = '<a href="' . esc_url( $item['item'] ) . '">' . esc_html( $item['name'] ) . '</a>';
			}
		}

		return '<nav class="god-seo-breadcrumbs" aria-label="Breadcrumb" dir="rtl">' . implode( ' <span class="god-seo-bc-sep">' . esc_html( $sep ) . '</span> ', $pieces ) . '</nav>';
	}
}
