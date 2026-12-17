<?php
// Isolated coverage/settings/API checks. No database, email or Google requests.
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-settings.php';
require __DIR__ . '/../includes/class-appearance.php';
require __DIR__ . '/../includes/class-service-areas.php';
require __DIR__ . '/../includes/class-services.php';
require __DIR__ . '/../includes/class-booking-post-type.php';
require __DIR__ . '/../includes/class-rest-api.php';
function __( $text, $domain = '' ) { return $text; }
function get_option( $key, $default ) { global $options; return $options; }
function wp_parse_args( $value, $defaults ) { return array_merge( $defaults, $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code( $value ) { return $value['status']; }
function wp_remote_retrieve_body( $value ) { return json_encode( $value['body'] ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function rest_sanitize_boolean( $value ) { return (bool) $value; }
function wp_timezone() { return new DateTimeZone( 'America/New_York' ); }
function get_transient( $key ) { global $quote; return $quote; }
class WP_Error {
	public function __construct( public $code, public $message, public $data = array() ) {}
	public function get_error_code() { return $this->code; }
}
class WP_REST_Request {
	public function __construct( public $params ) {}
	public function get_param( $key ) { return $this->params[$key] ?? null; }
}
class Test_Services extends WooRideBooking\Services {
	public $meta = array( 'booking_lead_time' => 4, 'custom_enquiry_only' => 1 );
	public function get_service( int $id ): ?array { return array( 'id' => $id, 'meta' => $this->meta ); }
}
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
function components( $state, $county = '', $country = 'US' ) {
	return array(
		array( 'types' => array( 'country' ), 'shortText' => $country ),
		array( 'types' => array( 'administrative_area_level_1' ), 'shortText' => $state ),
		array( 'types' => array( 'administrative_area_level_2' ), 'longText' => $county ),
	);
}
$network_calls = 0;
$fixtures = array();
function wp_remote_get( $url, $args ) {
	global $fixtures, $network_calls;
	$network_calls++;
	check( $args['headers']['X-Goog-FieldMask'] === 'addressComponents,location,formattedAddress', 'Unexpected field mask' );
	$id = basename( parse_url( $url, PHP_URL_PATH ) );
	return $fixtures[$id] ?? new WP_Error( 'network_error', 'Offline' );
}
$options = WooRideBooking\Settings::get_default_settings();
$settings = new WooRideBooking\Settings();
$areas = new WooRideBooking\Service_Areas( $settings );
check( count( $areas::states() ) === 51 && count( $areas::counties()['NY'] ) === 62, 'County dataset missing/incomplete' );
check( isset( $areas::options()['NY|Westchester County'], $areas::options()['CA|Los Angeles County'] ), 'County choices missing' );
$rules = $areas->rules();
foreach ( array( 'New York County', 'Kings County', 'Queens County', 'Bronx County', 'Richmond County', 'Westchester County' ) as $county ) {
	check( $areas::matches( components( 'NY', $county ), $rules ), 'Expected NYC/Westchester coverage' );
}
check( ! $areas::matches( components( 'NY', 'Albany County' ), $rules ), 'Entire NY allowed by accident' );
check( ! $areas::matches( components( 'NY', 'Westchester County Extension' ), $rules ), 'Substring county match accepted' );
check( ! $areas::matches( components( 'NJ', '', 'CA' ), $rules ), 'Non-US accepted' );
check( $areas::matches( components( 'NJ' ), $rules ) && $areas::matches( components( 'CT' ), $rules ), 'State coverage requires county' );
check( ! $areas::matches( components( 'NY' ), $rules ), 'Missing county accepted for county-only coverage' );
check( $areas::matches( components( 'NY', 'Albany County' ), array( 'NY' ) ), 'State selection not respected' );
check( array() === $areas->validate_locations( '', '' ) && 0 === $network_calls, 'Disabled coverage called Google' );
$saved = $settings->sanitize_settings( array( 'restrict_service_areas' => 1, 'service_areas' => array( 'NJ', 'NY|Westchester County', 'BAD', 'NJ', array() ) ) );
check( count( $saved['service_areas'] ) === 2, 'Invalid/duplicate selection persisted' );
$saved = $settings->sanitize_settings( array() );
check( 0 === $saved['restrict_service_areas'] && array() === $saved['service_areas'], 'Unchecked selections did not clear' );
$options['restrict_service_areas'] = 1;
$options['server_api_key'] = 'test';
$fixtures['pickup'] = array( 'status' => 200, 'body' => array( 'addressComponents' => components( 'NY', 'Westchester County' ), 'formattedAddress' => 'Verified pickup', 'location' => array( 'latitude' => 41, 'longitude' => -73 ) ) );
$fixtures['dropoff'] = array( 'status' => 200, 'body' => array( 'addressComponents' => components( 'NJ' ), 'formattedAddress' => 'Verified dropoff', 'location' => array( 'latitude' => 40, 'longitude' => -74 ) ) );
$result = $areas->validate_locations( 'pickup', 'dropoff' );
check( $result['pickup']['address'] === 'Verified pickup', 'Canonical address missing' );
check( is_wp_error( $areas->validate_locations( 'missing', 'dropoff' ) ), 'Network error failed open' );
$fixtures['outside'] = array( 'status' => 200, 'body' => array( 'addressComponents' => components( 'PA' ), 'formattedAddress' => 'NY, typed by user', 'location' => array( 'latitude' => 41, 'longitude' => -73 ) ) );
check( 'wrb_outside_service_area' === $areas->validate_locations( 'pickup', 'outside' )->code, 'Outside drop-off accepted' );
check( 'wrb_outside_service_area' === $areas->validate_locations( 'outside', 'pickup' )->code, 'Outside pickup accepted' );
$options['service_areas'] = array();
check( is_wp_error( $areas->validate_locations( 'pickup', 'dropoff' ) ), 'Empty coverage failed open' );
$options['service_areas'] = array( 'nyc', 'NY|Westchester County', 'NJ', 'CT' );

// Exercise actual request sanitization: enquiry-only accepts ordinary future dates,
// coverage replaces posted coordinates/addresses with the verified Google place.
$reflection = new ReflectionClass( WooRideBooking\Rest_Api::class );
$api = $reflection->newInstanceWithoutConstructor();
$services = new Test_Services();
$reflection->getProperty( 'settings' )->setValue( $api, $settings );
$reflection->getProperty( 'services' )->setValue( $api, $services );
$pickup = new DateTimeImmutable( '+2 days', wp_timezone() );
$params = array( 'service_id' => 1, 'pickup_date' => $pickup->format( 'Y-m-d' ), 'pickup_time' => '12:00', 'pickup_place_id' => 'pickup', 'dropoff_place_id' => 'dropoff', 'pickup_country' => 'US', 'dropoff_country' => 'US', 'pickup_lat' => 1, 'pickup_lng' => 1, 'dropoff_lat' => 2, 'dropoff_lng' => 2, 'pickup_address' => 'Spoof', 'dropoff_address' => 'Spoof' );
$method = $reflection->getMethod( 'sanitize_booking_request' );
$result = $method->invoke( $api, new WP_REST_Request( $params ) );
check( ! is_wp_error( $result ) && 41.0 === $result['origin']['lat'] && 'Verified pickup' === $result['details']['pickup_address'], 'Enquiry date or canonical location failed' );
$params['dropoff_place_id'] = 'outside';
check( is_wp_error( $method->invoke( $api, new WP_REST_Request( $params ) ) ), 'REST coverage check bypassed' );
$services->meta['urgent_booking_service'] = 1;
check( 'wrb_urgent_normal_service' === $method->invoke( $api, new WP_REST_Request( $params ) )->code, 'Urgent 12-hour limit changed' );
$services->meta['urgent_booking_service'] = 0;
$quote = array( 'service' => array( 'id' => 1 ), 'vehicles' => array( array( 'vehicle' => array( 'id' => 5 ) ) ) );
check( 'wrb_service_enquiry_only' === $reflection->getMethod( 'process_add_to_cart_request' )->invoke( $api, 'test', 5 )->code, 'Enquiry checkout bypassed' );
echo "PASS: state/county coverage, defaults, settings persistence, network failure, canonical endpoints, enquiry dates and server checkout guard\n";
