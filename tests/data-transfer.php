<?php
// Isolated import regression checks; no database or email is used.
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-services.php';
require __DIR__ . '/../includes/class-booking-post-type.php';
require __DIR__ . '/../includes/class-data-transfer.php';
$stored = array();
function home_url() { return 'https://destination.test'; }
function untrailingslashit( $value ) { return rtrim( $value, '/' ); }
function get_post_type( $id ) { global $stored; return $stored[$id]['post_type'] ?? false; }
function get_posts( $args ) {
	global $stored;
	foreach ( $stored as $id => $post ) {
		if ( $post['post_type'] === $args['post_type'] && $post['meta_input']['_wrb_import_identity'] === $args['meta_value'] ) {
			return array( $id );
		}
	}
	return array();
}
function sanitize_textarea_field( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return strip_tags( $value ); }
function sanitize_title( $value ) { return strtolower( $value ); }
function wp_kses_post( $value ) { return $value; }
function wp_slash( $value ) { return $value; }
function wp_insert_post( $post, $error ) { global $stored; $id = count( $stored ) + 100; $stored[$id] = $post; return $id; }
function is_wp_error( $value ) { return false; }
function check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
$tool = new WooRideBooking\Data_Transfer();
$row = array( 'id' => 1, 'type' => 'wrb_service', 'title' => 'Airport', 'slug' => 'airport', 'content' => '', 'excerpt' => '', 'date' => '2026-12-01 12:00:00', 'menu_order' => 0, 'status' => 'publish', 'meta' => array( '_wrb_service_meta' => array( 'per_mile_rate' => 4.2, 'active' => 0 ) ) );
$booking = array_merge( $row, array( 'id' => 2, 'type' => 'ride_booking', 'meta' => array( '_wrb_service_id' => 1, '_wrb_order_id' => 99, '_wrb_vehicle_product_id' => 88, '_wrb_booking_payload' => array( 'service_id' => 1, 'vehicle_product_id' => 88, 'customer_name' => "O'Brien", 'surcharges' => array( 'tip' => array( 'amount' => 4.2 ) ) ) ) ) );
$data = array( 'format' => 'woo-ride-booking', 'schema' => 1, 'source' => 'https://source.test', 'records' => array( $booking, $row ) );
check( $tool->validate( $data ), 'Valid export rejected' );
$bad = $data;
$bad['records'][0]['type'] = 'post';
check( ! $tool->validate( $bad ), 'Unrelated post type accepted' );
$bad = $data;
$bad['records'][0]['meta']['_edit_lock'] = '123';
check( ! $tool->validate( $bad ), 'Unrelated metadata accepted' );
$bad = $data;
$bad['records'][] = $row;
check( ! $tool->validate( $bad ), 'Duplicate source ID accepted' );
$result = $tool->import_records( $data );
check( $result['created'] === 2, 'Import failed' );
check( $stored[100]['meta_input']['_wrb_service_meta']['per_mile_rate'] === 4.2, 'Decimal lost' );
check( $stored[100]['meta_input']['_wrb_service_meta']['active'] === 0, 'Disabled setting lost' );
$meta = $stored[101]['meta_input'];
check( $meta['_wrb_service_id'] === 100, 'Service relationship not mapped' );
check( $meta['_wrb_order_id'] === 0 && $meta['_wrb_vehicle_product_id'] === 0, 'Foreign IDs linked locally' );
check( $meta['_wrb_booking_payload']['customer_name'] === "O'Brien", 'Customer name lost' );
check( $meta['_wrb_booking_payload']['surcharges']['tip']['amount'] === 4.2, 'Nested data lost' );
check( $tool->import_records( $data )['skipped'] === 2 && count( $stored ) === 2, 'Repeated import duplicated records' );
echo "PASS: validation, nested settings, decimal values, service remapping, foreign ID detachment, duplicate prevention\n";
