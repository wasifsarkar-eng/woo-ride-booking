<?php
// Isolated palette persistence, safety and contrast checks.
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-appearance.php';
require __DIR__ . '/../includes/class-settings.php';
require __DIR__ . '/../includes/class-service-areas.php';
require __DIR__ . '/../includes/class-booking-post-type.php';
function __( $value, $domain = '' ) { return $value; }
function get_option( $key, $fallback ) { global $options; return $options; }
function wp_parse_args( $value, $defaults ) { return array_merge( $defaults, $value ); }
function sanitize_hex_color( $value ) { return preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $value ) ? $value : null; }
function sanitize_text_field( $value ) { return strip_tags( $value ); }
function absint( $value ) { return abs( (int) $value ); }
function check( $value, $message ) { if ( ! $value ) throw new RuntimeException( $message ); }
function luminance( $color ) {
	$rgb = array_map( fn( $hex ) => hexdec( $hex ) / 255, str_split( substr( $color, 1 ), 2 ) );
	$rgb = array_map( fn( $value ) => $value <= .04045 ? $value / 12.92 : pow( ( $value + .055 ) / 1.055, 2.4 ), $rgb );
	return $rgb[0] * .2126 + $rgb[1] * .7152 + $rgb[2] * .0722;
}
function contrast( $a, $b ) { $a = luminance( $a ); $b = luminance( $b ); return ( max( $a, $b ) + .05 ) / ( min( $a, $b ) + .05 ); }
$settings = new WooRideBooking\Settings();
$options = array();
check( str_contains( WooRideBooking\Appearance::inline_style( $settings ), '--wrb-panel:#191715' ), 'Existing installs did not receive the dark default' );
$options = $settings->sanitize_settings( array( 'color_scheme' => 'custom', 'color_accent' => '#123456', 'color_panel' => '#fff', 'color_text' => 'red;position:fixed', 'color_input' => array() ) );
check( $options['color_accent'] === '#123456' && $options['color_panel'] === '#fff', 'Custom color save failed' );
check( $options['color_text'] === '#f7f1e6' && $options['color_input'] === '#110f0d', 'Invalid colors not rejected' );
$style = WooRideBooking\Appearance::inline_style( $settings );
check( str_contains( $style, '--wrb-accent:#123456' ) && ! str_contains( $style, 'fixed' ), 'Custom CSS unsafe or ignored' );
$options['color_accent'] = 'url(https://invalid.test)';
check( ! str_contains( WooRideBooking\Appearance::inline_style( $settings ), 'url(' ), 'Stored values were not revalidated' );
$options['color_scheme'] = 'light';
check( str_contains( WooRideBooking\Appearance::inline_style( $settings ), '--wrb-native-scheme:light' ), 'Native controls did not follow the preset' );
foreach ( array( 'vip_dark', 'light' ) as $scheme ) {
	$p = WooRideBooking\Appearance::palette( $scheme );
	foreach ( array( 'background', 'panel', 'card', 'input' ) as $surface ) {
		foreach ( array( 'text', 'muted' ) as $role ) check( contrast( $p[$role], $p[$surface] ) >= 4.5, "$scheme $role on $surface lacks contrast" );
	}
	check( contrast( $p['button_text'], $p['accent'] ) >= 4.5, 'Button text contrast' );
	check( contrast( $p['input_border'], $p['input'] ) >= 3, 'Input boundary contrast' );
	check( contrast( $p['accent'], $p['panel'] ) >= 4.5, 'Accent text contrast' );
	check( contrast( $p['error'], $p['panel'] ) >= 4.5, 'Error text contrast' );
	echo $scheme . ' button contrast: ' . round( contrast( $p['button_text'], $p['accent'] ), 2 ) . ":1\n";
}
echo "PASS: palette defaults, custom settings, unsafe values, native controls and preset contrast\n";
