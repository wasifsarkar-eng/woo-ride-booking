<?php
// Isolated service persistence checks; no database is used.
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-services.php';
$saved = array();
function sanitize_text_field( $value ) { return strip_tags( $value ); }
function wp_unslash( $value ) { return $value; }
function wp_verify_nonce( $value, $action ) { return 'valid' === $value; }
function current_user_can( $capability, $id ) { return true; }
function update_post_meta( $id, $key, $value ) { global $saved; $saved = $value; }
function get_post_meta( $id, $key, $single ) { global $saved; return $saved; }
function wp_parse_args( $value, $defaults ) { return array_merge( $defaults, $value ); }
function check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
$services = new WooRideBooking\Services();
check( 1 === $services->get_service_meta( 1 )['enquiry_show_pricing'], 'Existing enquiries must show pricing by default' );
check( 0 === $services->get_service_meta( 1 )['urgent_show_pricing'], 'Existing services must hide urgent pricing by default' );
$_POST = array( 'wrb_service_nonce' => 'valid', 'wrb_service' => array( 'urgent_booking_service' => '1', 'urgent_show_pricing' => '1' ) );
$services->save_service_meta( 1 );
check( 1 === $services->get_service_meta( 1 )['urgent_show_pricing'], 'Checked pricing was not saved' );
unset( $_POST['wrb_service']['urgent_show_pricing'] );
$services->save_service_meta( 1 );
check( 0 === $services->get_service_meta( 1 )['urgent_show_pricing'], 'Unchecked pricing was not saved' );
check( 1 === $saved['urgent_booking_service'], 'Pricing changed urgent status' );
$_POST['wrb_service_nonce'] = 'invalid';
$_POST['wrb_service']['urgent_show_pricing'] = '1';
$services->save_service_meta( 1 );
check( 0 === $saved['urgent_show_pricing'], 'Invalid nonce accepted' );
echo "PASS: urgent pricing defaults, save, uncheck and nonce protection\n";
$_POST = array( 'wrb_service_nonce' => 'valid', 'wrb_service' => array( 'custom_enquiry_only' => '1' ) );
$services->save_service_meta( 1 );
check( 1 === $saved['custom_enquiry_only'] && 0 === $saved['urgent_booking_service'], 'Enquiry option depends on urgent booking' );
unset( $_POST['wrb_service']['custom_enquiry_only'] );
$services->save_service_meta( 1 );
check( 0 === $saved['custom_enquiry_only'], 'Enquiry option did not uncheck' );
echo "PASS: independent enquiry setting and uncheck persistence\n";
$_POST = array( 'wrb_service_nonce' => 'valid', 'wrb_service' => array( 'custom_enquiry_only' => '1', 'enquiry_show_pricing' => '1' ) );
$services->save_service_meta( 1 );
check( 1 === $saved['enquiry_show_pricing'] && 0 === $saved['urgent_booking_service'], 'Enquiry pricing requires urgent booking' );
unset( $_POST['wrb_service']['enquiry_show_pricing'] );
$services->save_service_meta( 1 );
check( 0 === $saved['enquiry_show_pricing'], 'Unchecked enquiry pricing was not saved' );
echo "PASS: enquiry pricing default, save and uncheck persistence\n";
