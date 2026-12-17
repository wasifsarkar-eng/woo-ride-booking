<?php
/** Booking form palettes, scoped to the shortcode rather than the site theme. */
namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Appearance {
	public static function palette( string $scheme = 'vip_dark' ): array {
		if ( 'light' === $scheme ) {
			return array( 'background' => '#f5f1ea', 'panel' => '#fffdf9', 'card' => '#eee8df', 'text' => '#24201b', 'muted' => '#62594d', 'accent' => '#785821', 'button_text' => '#ffffff', 'border' => '#d0c5b6', 'input' => '#ffffff', 'input_border' => '#8c7b65', 'error' => '#a32622' );
		}
		return array( 'background' => '#100f0e', 'panel' => '#191715', 'card' => '#211e1a', 'text' => '#f7f1e6', 'muted' => '#c8c0b4', 'accent' => '#d6b77e', 'button_text' => '#17120c', 'border' => '#3c342b', 'input' => '#110f0d', 'input_border' => '#8b7255', 'error' => '#ffaaa3' );
	}

	public static function defaults(): array {
		$defaults = array( 'color_scheme' => 'vip_dark' );
		foreach ( self::palette() as $key => $color ) {
			$defaults[ 'color_' . $key ] = $color;
		}
		return $defaults;
	}

	public static function fields(): array {
		$fields = array( 'color_scheme' => array(
			'label' => __( 'Booking Form Color Scheme', 'woo-ride-booking' ), 'section' => 'appearance', 'type' => 'select',
			'options' => array( 'vip_dark' => __( 'VIP Dark / Champagne Gold', 'woo-ride-booking' ), 'light' => __( 'Light / Bronze', 'woo-ride-booking' ), 'custom' => __( 'Custom Colors', 'woo-ride-booking' ) ),
			'description' => __( 'VIP Dark matches the 247 VIP Limo branding. Select Custom Colors to use the color pickers below, then Save Changes. These settings affect only the booking form, not the website or Google map tiles.', 'woo-ride-booking' ),
		) );
		$labels = array( 'background' => __( 'Form Background', 'woo-ride-booking' ), 'panel' => __( 'Panel Background', 'woo-ride-booking' ), 'card' => __( 'Service / Vehicle Cards', 'woo-ride-booking' ), 'text' => __( 'Primary Text', 'woo-ride-booking' ), 'muted' => __( 'Secondary Text', 'woo-ride-booking' ), 'accent' => __( 'Accent / Buttons / Selection', 'woo-ride-booking' ), 'button_text' => __( 'Button Text', 'woo-ride-booking' ), 'border' => __( 'Panel / Card Borders', 'woo-ride-booking' ), 'input' => __( 'Input Background', 'woo-ride-booking' ), 'input_border' => __( 'Input Borders', 'woo-ride-booking' ), 'error' => __( 'Error Text', 'woo-ride-booking' ) );
		foreach ( $labels as $key => $label ) {
			$fields[ 'color_' . $key ] = array( 'label' => $label, 'section' => 'appearance', 'type' => 'color' );
		}
		return $fields;
	}

	public static function colors( Settings $settings ): array {
		$scheme = (string) $settings->get( 'color_scheme', 'vip_dark' );
		$colors = self::palette( $scheme );
		if ( 'custom' === $scheme ) {
			foreach ( $colors as $key => $fallback ) {
				$value = $settings->get( 'color_' . $key, $fallback );
				$colors[ $key ] = is_string( $value ) ? ( sanitize_hex_color( $value ) ?: $fallback ) : $fallback;
			}
		}
		return $colors;
	}

	public static function inline_style( Settings $settings ): string {
		$colors = self::colors( $settings );
		$styles = array();
		foreach ( $colors as $key => $color ) {
			$styles[] = '--wrb-' . str_replace( '_', '-', $key ) . ':' . $color;
		}
		$hex = ltrim( $colors['input'], '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$brightness = ( hexdec( substr( $hex, 0, 2 ) ) * 299 + hexdec( substr( $hex, 2, 2 ) ) * 587 + hexdec( substr( $hex, 4, 2 ) ) * 114 ) / 1000;
		$styles[] = '--wrb-native-scheme:' . ( $brightness < 128 ? 'dark' : 'light' );
		return implode( ';', $styles ) . ';';
	}
}
