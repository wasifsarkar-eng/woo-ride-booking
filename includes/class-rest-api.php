<?php
/**
 * REST endpoints for ride booking flow.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Rest_Api {
	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Services.
	 *
	 * @var Services
	 */
	private Services $services;

	/**
	 * Vehicles.
	 *
	 * @var Vehicle_Product_Fields
	 */
	private Vehicle_Product_Fields $vehicle_fields;

	/**
	 * Routes.
	 *
	 * @var Google_Routes
	 */
	private Google_Routes $google_routes;

	/**
	 * Calculator.
	 *
	 * @var Fare_Calculator
	 */
	private Fare_Calculator $fare_calculator;

	/**
	 * Cart.
	 *
	 * @var Cart_Checkout
	 */
	private Cart_Checkout $cart_checkout;

	/**
	 * Emails.
	 *
	 * @var Emails
	 */
	private Emails $emails;

	/**
	 * Urgent booking threshold in hours.
	 */
	private const URGENT_BOOKING_HOURS = 12;

	/**
	 * Constructor.
	 */
	public function __construct( Settings $settings, Services $services, Vehicle_Product_Fields $vehicle_fields, Google_Routes $google_routes, Fare_Calculator $fare_calculator, Cart_Checkout $cart_checkout, Emails $emails ) {
		$this->settings        = $settings;
		$this->services        = $services;
		$this->vehicle_fields  = $vehicle_fields;
		$this->google_routes   = $google_routes;
		$this->fare_calculator = $fare_calculator;
		$this->cart_checkout   = $cart_checkout;
		$this->emails          = $emails;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_wrb_add_booking_to_cart', array( $this, 'handle_add_to_cart_post' ) );
		add_action( 'admin_post_nopriv_wrb_add_booking_to_cart', array( $this, 'handle_add_to_cart_post' ) );
		add_action( 'admin_post_wrb_submit_quote_request', array( $this, 'handle_quote_request_post' ) );
		add_action( 'admin_post_nopriv_wrb_submit_quote_request', array( $this, 'handle_quote_request_post' ) );

		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					'woo-ride-booking/v1',
					'/quote',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'create_quote' ),
						'permission_callback' => array( $this, 'verify_booking_nonce' ),
					)
				);

				register_rest_route(
					'woo-ride-booking/v1',
					'/add-to-cart',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'add_to_cart' ),
						'permission_callback' => array( $this, 'verify_booking_nonce' ),
					)
				);
			}
		);
	}

	/**
	 * Verify public booking nonce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function verify_booking_nonce( \WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce ) {
			$nonce = (string) $request->get_param( '_wpnonce' );
		}

		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error( 'wrb_invalid_nonce', __( 'Security check failed.', 'woo-ride-booking' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Quote endpoint.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_quote( \WP_REST_Request $request ) {
		$rate_limit = $this->enforce_rate_limit();
		if ( is_wp_error( $rate_limit ) ) {
			$this->settings->log(
				'Quote request rejected by rate limiter.',
				array(
					'ip' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown',
				)
			);
			return $rate_limit;
		}

		$service_id = absint( $request->get_param( 'service_id' ) );
		$service    = $this->services->get_service( $service_id );
		if ( ! $service ) {
			return new \WP_Error( 'wrb_invalid_service', __( 'Selected service is invalid.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$payload    = $this->sanitize_booking_request( $request );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$route = $this->google_routes->calculate_route( $payload['origin'], $payload['destination'] );
		if ( is_wp_error( $route ) ) {
			$this->settings->log(
				'Google route calculation failed.',
				array(
					'service_id' => $service_id,
					'error'      => $route->get_error_message(),
				)
			);
			return $route;
		}

		$quote = $this->fare_calculator->build_quote( $service_id, $route, $payload['details'] );
		if ( is_wp_error( $quote ) ) {
			$this->settings->log(
				'Quote build failed.',
				array(
					'service_id' => $service_id,
					'error'      => $quote->get_error_message(),
				)
			);
			return $quote;
		}

		$quote_id = wp_generate_uuid4();
		set_transient( 'wrb_quote_' . $quote_id, $quote, 30 * MINUTE_IN_SECONDS );

		return rest_ensure_response(
			array(
				'quote_id' => $quote_id,
				'quote'    => $quote,
			)
		);
	}

	/**
	 * Add booking to cart endpoint.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_to_cart( \WP_REST_Request $request ) {
		try {
			$quote_id    = sanitize_text_field( (string) $request->get_param( 'quote_id' ) );
			$vehicle_id  = absint( $request->get_param( 'vehicle_id' ) );
			$added = $this->process_add_to_cart_request( $quote_id, $vehicle_id );
			if ( is_wp_error( $added ) ) {
				return $added;
			}

			return rest_ensure_response(
				array(
					'checkout_url' => wc_get_checkout_url(),
					'cart_url'     => wc_get_cart_url(),
				)
			);
		} catch ( \Throwable $throwable ) {
			$this->settings->log(
				'Unhandled exception during add-to-cart.',
				array(
					'message'    => $throwable->getMessage(),
					'quote_id'   => isset( $quote_id ) ? $quote_id : '',
					'vehicle_id' => isset( $vehicle_id ) ? $vehicle_id : 0,
				)
			);
			error_log( '[Woo Ride Booking] REST add-to-cart exception: ' . $throwable->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'wrb_add_to_cart_exception', $throwable->getMessage() ?: __( 'Unable to add this booking to the cart.', 'woo-ride-booking' ), array( 'status' => 500 ) );
		}
	}

	/**
	 * Traditional add-to-cart handler for redirecting to WooCommerce checkout.
	 *
	 * @return void
	 */
	public function handle_add_to_cart_post(): void {
		$redirect_to = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : home_url( '/' );

		if ( ! isset( $_POST['wrb_add_to_cart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wrb_add_to_cart_nonce'] ) ), 'wrb_add_booking_to_cart' ) ) {
			wc_add_notice( __( 'Security check failed.', 'woo-ride-booking' ), 'error' );
			wp_safe_redirect( $redirect_to );
			exit;
		}

		$quote_id   = isset( $_POST['quote_id'] ) ? sanitize_text_field( wp_unslash( $_POST['quote_id'] ) ) : '';
		$vehicle_id = isset( $_POST['vehicle_id'] ) ? absint( wp_unslash( $_POST['vehicle_id'] ) ) : 0;
		$added      = $this->process_add_to_cart_request( $quote_id, $vehicle_id );

		if ( is_wp_error( $added ) ) {
			wc_add_notice( $added->get_error_message(), 'error' );
			wp_safe_redirect( $redirect_to );
			exit;
		}

		wc_clear_notices();
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Handle custom quote request submission.
	 *
	 * @return void
	 */
	public function handle_quote_request_post(): void {
		$redirect_to = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : home_url( '/' );

		if ( ! isset( $_POST['wrb_quote_request_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wrb_quote_request_nonce'] ) ), 'wrb_submit_quote_request' ) ) {
			$this->redirect_with_notice( $redirect_to, 'security_error' );
			exit;
		}

		$vehicle_id = isset( $_POST['vehicle_id'] ) ? absint( wp_unslash( $_POST['vehicle_id'] ) ) : 0;
		$service_id = isset( $_POST['service_id'] ) ? absint( wp_unslash( $_POST['service_id'] ) ) : 0;
		$vehicle    = $vehicle_id ? wc_get_product( $vehicle_id ) : null;
		$service    = $service_id ? $this->services->get_service( $service_id ) : null;

		if ( ! $vehicle || ! $service ) {
			$this->redirect_with_notice( $redirect_to, 'invalid_quote_vehicle' );
			exit;
		}

		$request = array(
			'customer_name'    => isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '',
			'customer_email'   => isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '',
			'customer_phone'   => isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '',
			'service_title'    => $service['title'],
			'vehicle_name'     => $vehicle->get_name(),
			'pickup_address'   => isset( $_POST['pickup_address'] ) ? sanitize_text_field( wp_unslash( $_POST['pickup_address'] ) ) : '',
			'dropoff_address'  => isset( $_POST['dropoff_address'] ) ? sanitize_text_field( wp_unslash( $_POST['dropoff_address'] ) ) : '',
			'pickup_date'      => isset( $_POST['pickup_date'] ) ? sanitize_text_field( wp_unslash( $_POST['pickup_date'] ) ) : '',
			'pickup_time'      => isset( $_POST['pickup_time'] ) ? sanitize_text_field( wp_unslash( $_POST['pickup_time'] ) ) : '',
			'passengers'       => isset( $_POST['passengers'] ) ? absint( wp_unslash( $_POST['passengers'] ) ) : 1,
			'luggage'          => isset( $_POST['luggage'] ) ? absint( wp_unslash( $_POST['luggage'] ) ) : 0,
			'child_seat'       => isset( $_POST['child_seat'] ) ? sanitize_text_field( wp_unslash( $_POST['child_seat'] ) ) : '0',
			'child_seat_count' => isset( $_POST['child_seat_count'] ) ? absint( wp_unslash( $_POST['child_seat_count'] ) ) : 0,
			'tip_option'       => isset( $_POST['tip_option'] ) ? sanitize_text_field( wp_unslash( $_POST['tip_option'] ) ) : 'none',
			'tip_percentage'   => isset( $_POST['tip_percentage'] ) ? (float) wp_unslash( $_POST['tip_percentage'] ) : 0,
			'tip_amount'       => isset( $_POST['tip_amount'] ) ? (float) wp_unslash( $_POST['tip_amount'] ) : 0,
			'route_distance'   => isset( $_POST['route_distance'] ) ? sanitize_text_field( wp_unslash( $_POST['route_distance'] ) ) : '',
			'special_services' => isset( $_POST['special_services'] ) ? sanitize_textarea_field( wp_unslash( $_POST['special_services'] ) ) : '',
			'notes'            => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		);
		$pickup_country  = isset( $_POST['pickup_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['pickup_country'] ) ) ) : '';
		$dropoff_country = isset( $_POST['dropoff_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['dropoff_country'] ) ) ) : '';

		if ( '' === $request['customer_name'] || '' === $request['customer_email'] ) {
			$this->redirect_with_notice( $redirect_to, 'quote_missing_contact' );
			exit;
		}

		if ( 'US' !== $pickup_country || 'US' !== $dropoff_country ) {
			$this->redirect_with_notice( $redirect_to, 'non_us_location' );
			exit;
		}

		$coverage = new Service_Areas( $this->settings );
		if ( $coverage->enabled() ) {
			if ( is_wp_error( $this->enforce_rate_limit() ) ) {
				$this->redirect_with_notice( $redirect_to, 'wrb_rate_limited' );
				exit;
			}
			$locations = $coverage->validate_locations(
				isset( $_POST['pickup_place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pickup_place_id'] ) ) : '',
				isset( $_POST['dropoff_place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['dropoff_place_id'] ) ) : ''
			);
			if ( is_wp_error( $locations ) ) {
				$this->redirect_with_notice( $redirect_to, $locations->get_error_code() );
				exit;
			}
			$request['pickup_address'] = $locations['pickup']['address'];
			$request['dropoff_address'] = $locations['dropoff']['address'];
		}

		$this->store_quote_request( $request, $service_id, $vehicle_id );
		$this->emails->send_quote_request_email( $request );
		$this->redirect_with_notice( $redirect_to, 'quote_requested', 'success' );
		exit;
	}

	/**
	 * Build and add a booking to WooCommerce cart from a stored quote.
	 *
	 * @param string $quote_id Quote ID.
	 * @param int    $vehicle_id Vehicle ID.
	 * @return int|\WP_Error
	 */
	private function process_add_to_cart_request( string $quote_id, int $vehicle_id ) {
		$quote = get_transient( 'wrb_quote_' . $quote_id );

		if ( ! is_array( $quote ) || empty( $quote['vehicles'] ) ) {
			$this->settings->log( 'Quote expired before add-to-cart.', array( 'quote_id' => $quote_id ) );
			return new \WP_Error( 'wrb_quote_expired', __( 'This quote has expired. Please calculate the route again.', 'woo-ride-booking' ), array( 'status' => 410 ) );
		}

		$selected_vehicle_quote = null;
		foreach ( $quote['vehicles'] as $vehicle_quote ) {
			if ( (int) $vehicle_quote['vehicle']['id'] === $vehicle_id ) {
				$selected_vehicle_quote = $vehicle_quote;
				break;
			}
		}

		if ( ! $selected_vehicle_quote ) {
			return new \WP_Error( 'wrb_invalid_vehicle', __( 'Selected vehicle is not valid for this quote.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$current_service = $this->services->get_service( (int) $quote['service']['id'] );
		if ( ! $current_service ) {
			return new \WP_Error( 'wrb_invalid_service', __( 'Selected service is no longer available.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $current_service['meta']['urgent_booking_service'] ) ) {
			return new \WP_Error( 'wrb_urgent_quote_only', __( 'Urgent booking requests must be submitted for approval and cannot be added to cart.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $current_service['meta']['custom_enquiry_only'] ) ) {
			return new \WP_Error( 'wrb_service_enquiry_only', __( 'This service requires a custom enquiry and cannot be added to cart. Please submit the enquiry form.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$is_available = $this->vehicle_fields->is_vehicle_available(
			$vehicle_id,
			array(
				'pickup_datetime'        => $quote['details']['pickup_datetime'],
				'route_duration_minutes' => $quote['route']['duration_minutes'],
				'buffer_minutes'         => (int) $quote['buffer_minutes'],
			)
		);

		if ( ! $is_available ) {
			return new \WP_Error( 'wrb_vehicle_unavailable', __( 'This vehicle is no longer available for the selected booking time.', 'woo-ride-booking' ), array( 'status' => 409 ) );
		}

		$details = $quote['details'];
		$coverage = new Service_Areas( $this->settings );
		if ( $coverage->enabled() ) {
			$rate_limit = $this->enforce_rate_limit();
			if ( is_wp_error( $rate_limit ) ) {
				return $rate_limit;
			}
			$locations = $coverage->validate_locations( $details['pickup_place_id'] ?? '', $details['dropoff_place_id'] ?? '' );
			if ( is_wp_error( $locations ) ) {
				return $locations;
			}
			// Old quotes may predate coverage enforcement; do not use unverified route coordinates.
			foreach ( array( 'pickup' => 'origin', 'dropoff' => 'destination' ) as $endpoint => $key ) {
				if ( abs( $locations[ $endpoint ]['lat'] - (float) ( $details[ $key ]['lat'] ?? 0 ) ) > 0.0001 || abs( $locations[ $endpoint ]['lng'] - (float) ( $details[ $key ]['lng'] ?? 0 ) ) > 0.0001 ) {
					return new \WP_Error( 'wrb_coverage_recalculate', __( 'Service coverage has changed. Please calculate your route again.', 'woo-ride-booking' ), array( 'status' => 409 ) );
				}
				$details[ $endpoint . '_address' ] = $locations[ $endpoint ]['address'];
			}
		}
		$revalidated_quote = $this->fare_calculator->calculate_booking_fare(
			(int) $quote['service']['id'],
			$vehicle_id,
			$quote['route'],
			$details
		);

		if ( is_wp_error( $revalidated_quote ) ) {
			$this->settings->log(
				'Booking fare revalidation failed before add-to-cart.',
				array(
					'quote_id'    => $quote_id,
					'service_id'  => (int) $quote['service']['id'],
					'vehicle_id'  => $vehicle_id,
					'error'       => $revalidated_quote->get_error_message(),
				)
			);
			return $revalidated_quote;
		}

		$booking = array(
			'service_name'           => $quote['service']['title'],
			'service_id'             => (int) $quote['service']['id'],
			'vehicle_name'           => $revalidated_quote['vehicle']['name'],
			'vehicle_product_id'     => $vehicle_id,
			'cart_product_id'        => (int) $revalidated_quote['vehicle']['cart_product_id'],
			'cart_variation_id'      => (int) $revalidated_quote['vehicle']['cart_variation_id'],
			'cart_variation_data'    => $revalidated_quote['vehicle']['cart_variation_data'],
			'pickup_address'         => $details['pickup_address'],
			'pickup_place_id'        => $details['pickup_place_id'],
			'pickup_latitude'        => $details['origin']['lat'],
			'pickup_longitude'       => $details['origin']['lng'],
			'dropoff_address'        => $details['dropoff_address'],
			'dropoff_place_id'       => $details['dropoff_place_id'],
			'dropoff_latitude'       => $details['destination']['lat'],
			'dropoff_longitude'      => $details['destination']['lng'],
			'pickup_datetime'        => $details['pickup_datetime'],
			'return_datetime'        => $details['return_datetime'],
			'passengers'             => $details['passengers'],
			'luggage'                => $details['luggage'],
			'child_seat'             => $details['child_seat'],
			'child_seat_count'       => $details['child_seat_count'],
			'tip_option'             => $details['tip_option'],
			'tip_percentage'         => $details['tip_percentage'],
			'tip_amount'             => $details['tip_amount'],
			'flight_number'          => $details['flight_number'],
			'airline'                => $details['airline'],
			'pickup_notes'           => $details['pickup_notes'],
			'special_instructions'   => $details['special_instructions'],
			'route_distance_miles'   => $quote['route']['distance_miles'],
			'route_distance_meters'  => $quote['route']['distance_meters'],
			'route_duration_minutes' => $quote['route']['duration_minutes'],
			'route_duration_text'    => $quote['route']['duration_text'],
			'base_fare'              => $revalidated_quote['pricing']['base_fare'],
			'included_miles'         => $revalidated_quote['pricing']['included_miles'],
			'per_mile_rate'          => $revalidated_quote['pricing']['per_mile_rate'],
			'vehicle_adjustment'     => $revalidated_quote['pricing']['vehicle_adjustment'],
			'surcharges'             => $revalidated_quote['pricing']['surcharges'],
			'tax'                    => $revalidated_quote['pricing']['surcharges']['tax']['amount'],
			'gratuity'               => $revalidated_quote['pricing']['surcharges']['gratuity']['amount'],
			'tip'                    => $revalidated_quote['pricing']['surcharges']['tip']['amount'],
			'final_ride_fare'        => $revalidated_quote['pricing']['final_fare'],
			'booking_reference_number' => 'RIDE-' . wp_date( 'Ymd' ) . '-PENDING',
		);

		return $this->cart_checkout->add_booking_to_cart( $booking );
	}

	/**
	 * Sanitize booking request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function sanitize_booking_request( \WP_REST_Request $request ) {
		$service_id = absint( $request->get_param( 'service_id' ) );
		$service    = $this->services->get_service( $service_id );
		if ( ! $service ) {
			return new \WP_Error( 'wrb_invalid_service', __( 'Selected service is invalid.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$pickup_date = sanitize_text_field( (string) $request->get_param( 'pickup_date' ) );
		$pickup_time = sanitize_text_field( (string) $request->get_param( 'pickup_time' ) );
		$pickup_dt   = $this->parse_local_datetime( $pickup_date, $pickup_time );

		if ( ! $pickup_dt ) {
			return new \WP_Error( 'wrb_invalid_pickup_time', __( 'Pickup date and time are required.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$is_urgent_service = ! empty( $service['meta']['urgent_booking_service'] );
		$site_now          = new \DateTimeImmutable( 'now', wp_timezone() );
		$urgent_threshold  = $site_now->modify( '+' . self::URGENT_BOOKING_HOURS . ' hours' );
		if ( $is_urgent_service && $pickup_dt >= $urgent_threshold ) {
			return new \WP_Error( 'wrb_urgent_normal_service', __( 'This urgent booking service is only for pickups within 12 hours.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$required_lead_time = isset( $service['meta']['booking_lead_time'] ) ? (int) $service['meta']['booking_lead_time'] : 0;
		if ( $required_lead_time <= 0 ) {
			$required_lead_time = (int) $this->settings->get( 'default_lead_time', 4 );
		}
		$lead_time_threshold = $site_now->modify( '+' . $required_lead_time . ' hours' );
		if ( ! $is_urgent_service && $pickup_dt < $lead_time_threshold ) {
			return new \WP_Error(
				'wrb_lead_time',
				sprintf(
					/* translators: %d: required booking lead time in hours. */
					__( 'This pickup time is below the required booking lead time. The required booking lead time is at least %d hours.', 'woo-ride-booking' ),
					$required_lead_time
				),
				array( 'status' => 400 )
			);
		}

		if ( $pickup_dt < $site_now ) {
			return new \WP_Error( 'wrb_invalid_pickup_date', __( 'Pickup date cannot be in the past.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$origin = array(
			'lat' => (float) $request->get_param( 'pickup_lat' ),
			'lng' => (float) $request->get_param( 'pickup_lng' ),
		);
		$destination = array(
			'lat' => (float) $request->get_param( 'dropoff_lat' ),
			'lng' => (float) $request->get_param( 'dropoff_lng' ),
		);

		if ( empty( $origin['lat'] ) || empty( $origin['lng'] ) || empty( $destination['lat'] ) || empty( $destination['lng'] ) ) {
			return new \WP_Error( 'wrb_invalid_location', __( 'Pickup and drop-off locations are required.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$pickup_place_id   = sanitize_text_field( (string) $request->get_param( 'pickup_place_id' ) );
		$dropoff_place_id  = sanitize_text_field( (string) $request->get_param( 'dropoff_place_id' ) );
		$pickup_country    = strtoupper( sanitize_text_field( (string) $request->get_param( 'pickup_country' ) ) );
		$dropoff_country   = strtoupper( sanitize_text_field( (string) $request->get_param( 'dropoff_country' ) ) );
		$pickup_address    = sanitize_text_field( (string) $request->get_param( 'pickup_address' ) );
		$dropoff_address   = sanitize_text_field( (string) $request->get_param( 'dropoff_address' ) );

		if ( '' === $pickup_place_id || '' === $dropoff_place_id ) {
			return new \WP_Error( 'wrb_invalid_location_selection', __( 'Please select both pickup and drop-off from the United States address suggestions.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		if ( 'US' !== $pickup_country || 'US' !== $dropoff_country ) {
			return new \WP_Error( 'wrb_non_us_location', __( 'Only United States pickup and drop-off addresses are allowed.', 'woo-ride-booking' ), array( 'status' => 400 ) );
		}

		$coverage = new Service_Areas( $this->settings );
		$locations = $coverage->validate_locations( $pickup_place_id, $dropoff_place_id );
		if ( is_wp_error( $locations ) ) {
			return $locations;
		}
		if ( $locations ) {
			// Use the same verified places for both coverage and route/fare calculation.
			$origin = array( 'lat' => $locations['pickup']['lat'], 'lng' => $locations['pickup']['lng'] );
			$destination = array( 'lat' => $locations['dropoff']['lat'], 'lng' => $locations['dropoff']['lng'] );
			$pickup_address = $locations['pickup']['address'];
			$dropoff_address = $locations['dropoff']['address'];
		}

		$return_trip = rest_sanitize_boolean( $request->get_param( 'return_trip' ) );
		$return_datetime = $this->sanitize_return_datetime(
			sanitize_text_field( (string) $request->get_param( 'return_date' ) ),
			sanitize_text_field( (string) $request->get_param( 'return_time' ) ),
			$return_trip
		);

		if ( $return_trip ) {
			if ( '' === $return_datetime ) {
				return new \WP_Error( 'wrb_invalid_return_time', __( 'Return date and time are required when return trip is enabled.', 'woo-ride-booking' ), array( 'status' => 400 ) );
			}

			$return_dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $return_datetime, wp_timezone() );
			if ( false === $return_dt || $return_dt < $pickup_dt ) {
				return new \WP_Error( 'wrb_invalid_return_date', __( 'Return date must be on or after the pickup date.', 'woo-ride-booking' ), array( 'status' => 400 ) );
			}
		}

		$child_seat       = rest_sanitize_boolean( $request->get_param( 'child_seat' ) );
		$child_seat_count = $child_seat ? max( 1, absint( $request->get_param( 'child_seat_count' ) ) ) : 0;

		$details = array(
			'origin'               => $origin,
			'destination'          => $destination,
			'pickup_address'       => $pickup_address,
			'dropoff_address'      => $dropoff_address,
			'pickup_place_id'      => $pickup_place_id,
			'dropoff_place_id'     => $dropoff_place_id,
			'pickup_country'       => $pickup_country,
			'dropoff_country'      => $dropoff_country,
			'pickup_datetime'      => $pickup_dt->format( 'Y-m-d H:i:s' ),
			'return_trip'          => $return_trip,
			'return_datetime'      => $return_datetime,
			'passengers'           => max( 1, absint( $request->get_param( 'passengers' ) ) ),
			'luggage'              => max( 0, absint( $request->get_param( 'luggage' ) ) ),
			'child_seat'           => $child_seat,
			'child_seat_count'     => $child_seat_count,
			'tip_option'           => sanitize_text_field( (string) $request->get_param( 'tip_option' ) ),
			'tip_percentage'       => max( 0, min( 100, (float) $request->get_param( 'tip_percentage' ) ) ),
			'tip_amount'           => max( 0, (float) $request->get_param( 'tip_amount' ) ),
			'flight_number'        => sanitize_text_field( (string) $request->get_param( 'flight_number' ) ),
			'airline'              => sanitize_text_field( (string) $request->get_param( 'airline' ) ),
			'pickup_notes'         => sanitize_textarea_field( (string) $request->get_param( 'pickup_notes' ) ),
			'special_instructions' => sanitize_textarea_field( (string) $request->get_param( 'special_instructions' ) ),
			'airport_related'      => rest_sanitize_boolean( $request->get_param( 'airport_related' ) ),
			'extra_stop'           => rest_sanitize_boolean( $request->get_param( 'extra_stop' ) ),
			'toll_fee'             => rest_sanitize_boolean( $request->get_param( 'toll_fee' ) ),
		);

		return array(
			'origin'      => $origin,
			'destination' => $destination,
			'details'     => $details,
		);
	}

	/**
	 * Throttle quote requests.
	 *
	 * @return true|\WP_Error
	 */
	private function enforce_rate_limit() {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'wrb_rate_' . md5( $ip );
		$count = (int) get_transient( $key );
		$limit = (int) $this->settings->get( 'quote_rate_limit', 20 );

		if ( $count >= $limit ) {
			return new \WP_Error( 'wrb_rate_limited', __( 'Too many quote requests. Please wait a few minutes and try again.', 'woo-ride-booking' ), array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Parse local site datetime.
	 *
	 * @param string $date Date string.
	 * @param string $time Time string.
	 * @return \DateTimeImmutable|null
	 */
	private function parse_local_datetime( string $date, string $time ): ?\DateTimeImmutable {
		if ( '' === $date || '' === $time ) {
			return null;
		}

		$timezone = wp_timezone();
		$datetime = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time, $timezone );
		$errors   = \DateTimeImmutable::getLastErrors();

		if ( false === $datetime ) {
			return null;
		}

		if ( is_array( $errors ) && ( ! empty( $errors['warning_count'] ) || ! empty( $errors['error_count'] ) ) ) {
			return null;
		}

		return $datetime;
	}

	/**
	 * Sanitize optional return datetime.
	 *
	 * @param string $date Date string.
	 * @param string $time Time string.
	 * @param bool   $enabled Return trip enabled.
	 * @return string
	 */
	private function sanitize_return_datetime( string $date, string $time, bool $enabled ): string {
		if ( ! $enabled ) {
			return '';
		}

		$datetime = $this->parse_local_datetime( $date, $time );
		return $datetime ? $datetime->format( 'Y-m-d H:i:s' ) : '';
	}

	/**
	 * Redirect after assigning a frontend notice.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $notice_code Notice code.
	 * @param string $type Notice type.
	 * @return void
	 */
	private function redirect_with_notice( string $redirect_to, string $notice_code, string $type = 'error' ): void {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $this->get_notice_message( $notice_code ), $type );
			wp_safe_redirect( $redirect_to );
			return;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'wrb_notice'      => $notice_code,
					'wrb_notice_type' => $type,
				),
				$redirect_to
			)
		);
	}

	/**
	 * Human-readable notice messages.
	 *
	 * @param string $notice_code Notice code.
	 * @return string
	 */
	private function get_notice_message( string $notice_code ): string {
		$messages = array(
			'security_error'       => __( 'Security check failed.', 'woo-ride-booking' ),
			'invalid_quote_vehicle' => __( 'Unable to submit quote request. Please select the vehicle again.', 'woo-ride-booking' ),
			'quote_missing_contact' => __( 'Name and email are required for quote requests.', 'woo-ride-booking' ),
			'wrb_outside_service_area' => __( 'Pickup or drop-off is outside our service area. Please select addresses within the areas listed on the booking form.', 'woo-ride-booking' ),
			'wrb_service_area_unavailable' => __( 'Unable to verify service coverage. Please select addresses from the suggestions and try again, or contact us.', 'woo-ride-booking' ),
			'wrb_rate_limited' => __( 'Too many requests. Please wait a few minutes and try again.', 'woo-ride-booking' ),
			'quote_requested'      => __( 'Your quote request has been sent. We will contact you shortly.', 'woo-ride-booking' ),
		);

		return $messages[ $notice_code ] ?? __( 'Something went wrong. Please try again.', 'woo-ride-booking' );
	}

	/**
	 * Persist a custom quote request in Ride Bookings.
	 *
	 * @param array<string, mixed> $request Quote request payload.
	 * @param int                  $service_id Service ID.
	 * @param int                  $vehicle_id Vehicle ID.
	 * @return int
	 */
	private function store_quote_request( array $request, int $service_id, int $vehicle_id ): int {
		$reference = 'QUOTE-' . wp_date( 'Ymd-His' );
		$post_id   = wp_insert_post(
			array(
				'post_type'   => Booking_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $reference,
			)
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			$this->settings->log(
				'Failed to store quote request.',
				array(
					'service_id' => $service_id,
					'vehicle_id' => $vehicle_id,
					'request'    => $request,
				)
			);
			return 0;
		}

		update_post_meta( $post_id, '_wrb_booking_reference', $reference );
		update_post_meta( $post_id, '_wrb_service_name', (string) $request['service_title'] );
		update_post_meta( $post_id, '_wrb_service_id', $service_id );
		update_post_meta( $post_id, '_wrb_vehicle_name', (string) $request['vehicle_name'] );
		update_post_meta( $post_id, '_wrb_vehicle_product_id', $vehicle_id );
		update_post_meta( $post_id, '_wrb_pickup_location', (string) $request['pickup_address'] );
		update_post_meta( $post_id, '_wrb_dropoff_location', (string) $request['dropoff_address'] );
		update_post_meta( $post_id, '_wrb_pickup_datetime', trim( (string) $request['pickup_date'] . ' ' . (string) $request['pickup_time'] ) );
		update_post_meta( $post_id, '_wrb_route_distance', (string) $request['route_distance'] );
		update_post_meta( $post_id, '_wrb_payment_status', 'quote-request' );
		update_post_meta( $post_id, '_wrb_booking_status', 'quote-request' );
		update_post_meta( $post_id, '_wrb_booking_payload', $request );

		return (int) $post_id;
	}
}
