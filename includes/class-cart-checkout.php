<?php
/**
 * Cart and checkout integration.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Cart_Checkout {
	/**
	 * Fare calculator.
	 *
	 * @var Fare_Calculator
	 */
	private Fare_Calculator $fare_calculator;

	/**
	 * Vehicles.
	 *
	 * @var Vehicle_Product_Fields
	 */
	private Vehicle_Product_Fields $vehicle_fields;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Fare_Calculator       $fare_calculator Calculator.
	 * @param Vehicle_Product_Fields $vehicle_fields Vehicles.
	 * @param Settings              $settings Settings.
	 */
	public function __construct( Fare_Calculator $fare_calculator, Vehicle_Product_Fields $vehicle_fields, Settings $settings ) {
		$this->fare_calculator = $fare_calculator;
		$this->vehicle_fields  = $vehicle_fields;
		$this->settings        = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_dynamic_prices' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'render_cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_is_purchasable', array( $this, 'allow_booking_vehicle_purchases' ), 10, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'allow_booking_vehicle_variation_purchases' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_is_purchasable', array( $this, 'allow_booking_cart_items_to_remain_purchasable' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'store_line_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_cart_item_needs_shipping', array( $this, 'disable_shipping_for_booking_items' ), 10, 3 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'validate_cart_booking_items' ) );
		add_action( 'woocommerce_payment_complete', array( $this, 'revalidate_on_payment_complete' ) );
	}

	/**
	 * Create cart item from quote payload.
	 *
	 * @param array<string, mixed> $booking Booking.
	 * @return int|\WP_Error
	 */
	public function add_booking_to_cart( array $booking ) {
		$this->ensure_cart_is_ready();

		if ( ! function_exists( 'WC' ) || ! WC() || null === WC()->cart ) {
			$this->settings->log( 'WooCommerce cart was not available after initialization.' );
			return new \WP_Error( 'wrb_cart_unavailable', __( 'WooCommerce cart is not available in this request.', 'woo-ride-booking' ) );
		}

		$product_id   = absint( $booking['cart_product_id'] ?? ( $booking['vehicle_product_id'] ?? 0 ) );
		$variation_id = absint( $booking['cart_variation_id'] ?? 0 );
		$variations   = isset( $booking['cart_variation_data'] ) && is_array( $booking['cart_variation_data'] ) ? $booking['cart_variation_data'] : array();

		if ( ! $product_id || ! wc_get_product( $product_id ) ) {
			return new \WP_Error( 'wrb_invalid_vehicle', __( 'Selected vehicle is invalid.', 'woo-ride-booking' ) );
		}

		$cart_item_data = array(
			'ride_booking' => $booking,
			'unique_key'   => md5( wp_json_encode( $booking ) . microtime( true ) ),
		);

		try {
			$key = WC()->cart->add_to_cart( $product_id, 1, $variation_id, $variations, $cart_item_data );
		} catch ( \Throwable $throwable ) {
			$this->settings->log(
				'WooCommerce add_to_cart threw an exception.',
				array(
					'product_id'   => $product_id,
					'variation_id' => $variation_id,
					'message'      => $throwable->getMessage(),
				)
			);
			error_log( '[Woo Ride Booking] add_to_cart exception: ' . $throwable->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'wrb_cart_add_failed', $throwable->getMessage() ?: __( 'Unable to add this booking to the cart.', 'woo-ride-booking' ) );
		}

		if ( ! $key ) {
			return new \WP_Error( 'wrb_cart_add_failed', __( 'Unable to add this booking to the cart.', 'woo-ride-booking' ) );
		}

		return $product_id;
	}

	/**
	 * Ensure WooCommerce session and cart are available for frontend REST booking requests.
	 *
	 * @return void
	 */
	public function ensure_cart_is_ready(): void {
		if ( ! function_exists( 'WC' ) || ! WC() ) {
			return;
		}

		if ( did_action( 'woocommerce_init' ) && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		if ( null === WC()->session ) {
			WC()->initialize_session();
		}

		if ( null === WC()->customer || null === WC()->cart ) {
			WC()->initialize_cart();
		}

		if ( null === WC()->cart && did_action( 'woocommerce_init' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Apply server-side booking price to cart item.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return void
	 */
	public function apply_dynamic_prices( $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['ride_booking']['final_ride_fare'] ) || empty( $item['data'] ) ) {
				continue;
			}

			$item['data']->set_price( (float) $item['ride_booking']['final_ride_fare'] );
			$item['data']->set_virtual( true );
		}
	}

	/**
	 * Render cart item booking details.
	 *
	 * @param array<int, array<string, string>> $item_data Item data.
	 * @param array<string, mixed>              $cart_item Cart item.
	 * @return array<int, array<string, string>>
	 */
	public function render_cart_item_data( array $item_data, array $cart_item ): array {
		if ( empty( $cart_item['ride_booking'] ) ) {
			return $item_data;
		}

		$booking = $cart_item['ride_booking'];
		$map     = array(
			__( 'Service', 'woo-ride-booking' )      => $booking['service_name'] ?? '',
			__( 'Pickup', 'woo-ride-booking' )       => $booking['pickup_address'] ?? '',
			__( 'Drop-off', 'woo-ride-booking' )     => $booking['dropoff_address'] ?? '',
			__( 'Pickup Date/Time', 'woo-ride-booking' ) => $booking['pickup_datetime'] ?? '',
			__( 'Passengers', 'woo-ride-booking' )   => (string) ( $booking['passengers'] ?? '' ),
			__( 'Luggage', 'woo-ride-booking' )      => (string) ( $booking['luggage'] ?? '' ),
			__( 'Child Seats', 'woo-ride-booking' )  => ! empty( $booking['child_seat'] ) ? (string) ( $booking['child_seat_count'] ?? 1 ) : '',
			__( 'Final Ride Fare', 'woo-ride-booking' ) => wc_price( (float) ( $booking['final_ride_fare'] ?? 0 ) ),
		);

		foreach ( $map as $label => $value ) {
			if ( '' === $value ) {
				continue;
			}

			$item_data[] = array(
				'key'   => $label,
				'value' => wp_kses_post( $value ),
			);
		}

		return $item_data;
	}

	/**
	 * Store order line item meta.
	 *
	 * @param \WC_Order_Item_Product $item Line item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array<string, mixed>   $values Cart values.
	 * @param \WC_Order              $order Order.
	 * @return void
	 */
	public function store_line_item_meta( $item, string $cart_item_key, array $values, $order ): void {
		if ( empty( $values['ride_booking'] ) ) {
			return;
		}

		$booking = $values['ride_booking'];
		foreach ( $booking as $key => $value ) {
			if ( is_array( $value ) ) {
				$item->add_meta_data( $key, wp_json_encode( $value ), true );
			} else {
				$item->add_meta_data( $key, $value, true );
			}
		}
	}

	/**
	 * Skip shipping for booking items.
	 *
	 * @param bool                  $needs_shipping Needs shipping.
	 * @param array<string, mixed>  $cart_item Cart item.
	 * @return bool
	 */
	public function disable_shipping_for_booking_items( bool $needs_shipping, array $cart_item ): bool {
		return empty( $cart_item['ride_booking'] ) ? $needs_shipping : false;
	}

	/**
	 * Allow booking vehicle products to remain purchasable even when catalog price is empty.
	 *
	 * @param bool        $is_purchasable Current purchasable state.
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public function allow_booking_vehicle_purchases( bool $is_purchasable, $product ): bool {
		if ( $is_purchasable || ! $product instanceof \WC_Product ) {
			return $is_purchasable;
		}

		$vehicle_product_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$meta               = $this->vehicle_fields->get_vehicle_meta( $vehicle_product_id );

		return empty( $meta['enabled'] ) ? $is_purchasable : true;
	}

	/**
	 * Allow booking-enabled variations to pass WooCommerce purchasability checks.
	 *
	 * @param bool                  $is_purchasable Current purchasable state.
	 * @param \WC_Product_Variation $variation Variation object.
	 * @return bool
	 */
	public function allow_booking_vehicle_variation_purchases( bool $is_purchasable, $variation ): bool {
		if ( $is_purchasable || ! $variation instanceof \WC_Product_Variation ) {
			return $is_purchasable;
		}

		$meta = $this->vehicle_fields->get_vehicle_meta( $variation->get_parent_id() );
		return empty( $meta['enabled'] ) ? $is_purchasable : true;
	}

	/**
	 * Keep ride booking cart items purchasable when WooCommerce restores the cart from session.
	 *
	 * @param bool        $is_purchasable Current purchasable state.
	 * @param string      $cart_item_key Cart item key.
	 * @param array       $cart_item Cart item values.
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public function allow_booking_cart_items_to_remain_purchasable( bool $is_purchasable, string $cart_item_key, array $cart_item, $product ): bool {
		if ( $is_purchasable || empty( $cart_item['ride_booking'] ) ) {
			return $is_purchasable;
		}

		return true;
	}

	/**
	 * Validate cart items before checkout.
	 *
	 * @return void
	 */
	public function validate_cart_booking_items(): void {
		if ( ! WC()->cart ) {
			return;
		}

		foreach ( WC()->cart->get_cart() as $cart_item_key => $item ) {
			if ( empty( $item['ride_booking'] ) ) {
				continue;
			}

			$booking = $item['ride_booking'];
			$revalidated_booking = $this->revalidate_booking_payload( $booking );
			if ( is_wp_error( $revalidated_booking ) ) {
				$this->settings->log(
					'Cart booking validation failed.',
					array(
						'vehicle_product_id' => (int) ( $booking['vehicle_product_id'] ?? 0 ),
						'service_id'         => (int) ( $booking['service_id'] ?? 0 ),
						'error'              => $revalidated_booking->get_error_message(),
					)
				);
				wc_add_notice( $revalidated_booking->get_error_message(), 'error' );
				continue;
			}

			WC()->cart->cart_contents[ $cart_item_key ]['ride_booking'] = $revalidated_booking;
		}
	}

	/**
	 * Revalidate booking after payment.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function revalidate_on_payment_complete( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		foreach ( $order->get_items() as $item ) {
			$vehicle_id = (int) $item->get_meta( 'vehicle_product_id', true );
			if ( ! $vehicle_id ) {
				continue;
			}

			$booking = $this->extract_booking_from_order_item( $item );
			$booking['exclude_booking_id'] = (int) $item->get_meta( '_wrb_booking_post_id', true );

			$revalidated_booking = $this->revalidate_booking_payload( $booking );
			if ( is_wp_error( $revalidated_booking ) ) {
				$this->settings->log(
					'Post-payment booking validation failed.',
					array(
						'order_id'            => $order_id,
						'vehicle_product_id'  => $vehicle_id,
						'service_id'          => (int) $item->get_meta( 'service_id', true ),
						'error'               => $revalidated_booking->get_error_message(),
					)
				);
				$order->add_order_note(
					sprintf(
						/* translators: %s validation error message. */
						__( 'Ride booking validation issue detected after payment completion: %s', 'woo-ride-booking' ),
						$revalidated_booking->get_error_message()
					)
				);
				continue;
			}

			$new_total = (float) $revalidated_booking['final_ride_fare'];
			$stored_total = (float) $item->get_meta( 'final_ride_fare', true );

			if ( abs( $new_total - $stored_total ) > 0.01 ) {
				$this->settings->log(
					'Post-payment fare mismatch detected.',
					array(
						'order_id'           => $order_id,
						'vehicle_product_id' => $vehicle_id,
						'stored_total'       => $stored_total,
						'current_total'      => $new_total,
					)
				);
				$order->add_order_note( __( 'Ride booking fare no longer matches the current booking rules. Manual review required.', 'woo-ride-booking' ) );
			}
		}
	}

	/**
	 * Revalidate a persisted booking payload against current service and vehicle rules.
	 *
	 * @param array<string, mixed> $booking Booking data.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function revalidate_booking_payload( array $booking ) {
		$route = array(
			'distance_miles'   => (float) ( $booking['route_distance_miles'] ?? 0 ),
			'duration_minutes' => (int) ( $booking['route_duration_minutes'] ?? 0 ),
		);

		$details = array(
			'pickup_datetime'      => (string) ( $booking['pickup_datetime'] ?? '' ),
			'return_datetime'      => (string) ( $booking['return_datetime'] ?? '' ),
			'return_trip'          => ! empty( $booking['return_datetime'] ),
			'passengers'           => max( 1, (int) ( $booking['passengers'] ?? 1 ) ),
			'luggage'              => max( 0, (int) ( $booking['luggage'] ?? 0 ) ),
			'child_seat'           => ! empty( $booking['child_seat'] ),
			'child_seat_count'     => max( 0, (int) ( $booking['child_seat_count'] ?? 0 ) ),
			'tip_option'           => (string) ( $booking['tip_option'] ?? '' ),
			'tip_percentage'       => isset( $booking['tip_percentage'] ) ? max( 0, min( 100, (float) $booking['tip_percentage'] ) ) : 0.0,
			'tip_amount'           => isset( $booking['tip_amount'] ) ? max( 0, (float) $booking['tip_amount'] ) : 0.0,
			'flight_number'        => (string) ( $booking['flight_number'] ?? '' ),
			'airline'              => (string) ( $booking['airline'] ?? '' ),
			'pickup_notes'         => (string) ( $booking['pickup_notes'] ?? '' ),
			'special_instructions' => (string) ( $booking['special_instructions'] ?? '' ),
			'airport_related'      => ! empty( $booking['airport_related'] ) || '' !== (string) ( $booking['flight_number'] ?? '' ) || '' !== (string) ( $booking['airline'] ?? '' ),
			'extra_stop'           => ! empty( $booking['extra_stop'] ),
			'toll_fee'             => ! empty( $booking['toll_fee'] ),
			'exclude_booking_id'   => (int) ( $booking['exclude_booking_id'] ?? 0 ),
		);

		$quote = $this->fare_calculator->calculate_booking_fare(
			(int) ( $booking['service_id'] ?? 0 ),
			(int) ( $booking['vehicle_product_id'] ?? 0 ),
			$route,
			$details
		);

		if ( is_wp_error( $quote ) ) {
			return $quote;
		}

		$booking['vehicle_name']         = $quote['vehicle']['name'];
		$booking['cart_product_id']      = (int) $quote['vehicle']['cart_product_id'];
		$booking['cart_variation_id']    = (int) $quote['vehicle']['cart_variation_id'];
		$booking['cart_variation_data']  = $quote['vehicle']['cart_variation_data'];
		$booking['base_fare']            = $quote['pricing']['base_fare'];
		$booking['included_miles']       = $quote['pricing']['included_miles'];
		$booking['per_mile_rate']        = $quote['pricing']['per_mile_rate'];
		$booking['vehicle_adjustment']   = $quote['pricing']['vehicle_adjustment'];
		$booking['surcharges']           = $quote['pricing']['surcharges'];
		$booking['tax']                  = $quote['pricing']['surcharges']['tax']['amount'];
		$booking['gratuity']             = $quote['pricing']['surcharges']['gratuity']['amount'];
		$booking['tip']                  = $quote['pricing']['surcharges']['tip']['amount'];
		$booking['final_ride_fare']      = $quote['pricing']['final_fare'];

		return $booking;
	}

	/**
	 * Extract booking-like payload from an order item.
	 *
	 * @param \WC_Order_Item_Product $item Order item.
	 * @return array<string, mixed>
	 */
	private function extract_booking_from_order_item( $item ): array {
		$data = array();
		foreach ( $item->get_meta_data() as $meta ) {
			$data[ $meta->key ] = $meta->value;
		}

		return $data;
	}
}
