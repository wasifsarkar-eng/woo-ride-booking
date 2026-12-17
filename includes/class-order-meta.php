<?php
/**
 * Persist booking data on orders and booking records.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Order_Meta {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'create_booking_posts_from_order' ), 20, 3 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'sync_payment_status_to_booking' ), 10, 4 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render_admin_booking_summary' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'render_order_item_booking_meta' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_raw_booking_item_meta' ) );
	}

	/**
	 * Create booking post for each booking line item.
	 *
	 * @param int        $order_id Order ID.
	 * @param array      $posted_data Posted data.
	 * @param \WC_Order  $order Order object.
	 * @return void
	 */
	public function create_booking_posts_from_order( int $order_id, array $posted_data, $order ): void {
		foreach ( $order->get_items() as $item_id => $item ) {
			$service_name = (string) $item->get_meta( 'service_name', true );
			$vehicle_name = (string) $item->get_meta( 'vehicle_name', true );
			if ( '' === $service_name || '' === $vehicle_name ) {
				continue;
			}

			$existing = wc_get_order_item_meta( $item_id, '_wrb_booking_post_id', true );
			if ( $existing ) {
				continue;
			}

			$reference = 'RIDE-' . wp_date( 'Ymd' ) . '-' . $order_id;
			$booking_id = wp_insert_post(
				array(
					'post_type'   => Booking_Post_Type::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $reference,
				)
			);

			if ( is_wp_error( $booking_id ) || ! $booking_id ) {
				continue;
			}

			$pickup_datetime = (string) $item->get_meta( 'pickup_datetime', true );
			$route_minutes   = (int) $item->get_meta( 'route_duration_minutes', true );
			$settings        = get_option( Settings::OPTION_KEY, array() );
			$buffer_minutes  = isset( $settings['default_buffer_time'] ) ? (int) $settings['default_buffer_time'] : 30;
			$end_datetime    = $this->calculate_end_datetime( $pickup_datetime, $route_minutes, $buffer_minutes );

			update_post_meta( $booking_id, '_wrb_booking_reference', $reference );
			update_post_meta( $booking_id, '_wrb_order_id', $order_id );
			update_post_meta( $booking_id, '_wrb_order_item_id', $item_id );
			update_post_meta( $booking_id, '_wrb_service_name', $service_name );
			update_post_meta( $booking_id, '_wrb_service_id', (int) $item->get_meta( 'service_id', true ) );
			update_post_meta( $booking_id, '_wrb_vehicle_name', $vehicle_name );
			update_post_meta( $booking_id, '_wrb_vehicle_product_id', (int) $item->get_meta( 'vehicle_product_id', true ) );
			update_post_meta( $booking_id, '_wrb_pickup_location', (string) $item->get_meta( 'pickup_address', true ) );
			update_post_meta( $booking_id, '_wrb_dropoff_location', (string) $item->get_meta( 'dropoff_address', true ) );
			update_post_meta( $booking_id, '_wrb_pickup_datetime', $pickup_datetime );
			update_post_meta( $booking_id, '_wrb_end_datetime', $end_datetime );
			update_post_meta( $booking_id, '_wrb_route_distance', (float) $item->get_meta( 'route_distance_miles', true ) );
			update_post_meta( $booking_id, '_wrb_route_duration', (int) $item->get_meta( 'route_duration_minutes', true ) );
			update_post_meta( $booking_id, '_wrb_final_fare', (float) $item->get_meta( 'final_ride_fare', true ) );
			update_post_meta( $booking_id, '_wrb_payment_status', $order->get_status() );
			update_post_meta( $booking_id, '_wrb_booking_status', get_option( Settings::OPTION_KEY, array() )['default_booking_status'] ?? 'pending-payment' );
			update_post_meta( $booking_id, '_wrb_booking_payload', $this->extract_item_booking_payload( $item ) );

			wc_update_order_item_meta( $item_id, '_wrb_booking_post_id', $booking_id );
			wc_update_order_item_meta( $item_id, 'booking_reference_number', $reference );
		}
	}

	/**
	 * Sync order payment status to booking.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from Old status.
	 * @param string    $to New status.
	 * @param \WC_Order $order Order object.
	 * @return void
	 */
	public function sync_payment_status_to_booking( int $order_id, string $from, string $to, $order ): void {
		$bookings = get_posts(
			array(
				'post_type'      => Booking_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'meta_query'     => array(
					array(
						'key'   => '_wrb_order_id',
						'value' => $order_id,
					),
				),
			)
		);

		foreach ( $bookings as $booking ) {
			update_post_meta( $booking->ID, '_wrb_payment_status', $to );
		}
	}

	/**
	 * Render simple booking summary on order page.
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function render_admin_booking_summary( $order ): void {
		foreach ( $order->get_items() as $item ) {
			$service = $item->get_meta( 'service_name', true );
			if ( ! $service ) {
				continue;
			}

			echo '<div class="order_data_column wrb-order-booking-summary">';
			echo '<h4>' . esc_html__( 'Ride Booking', 'woo-ride-booking' ) . '</h4>';
			echo '<p><strong>' . esc_html__( 'Service:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $service ) . '</p>';
			echo '<p><strong>' . esc_html__( 'Vehicle:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'vehicle_name', true ) ) . '</p>';
			echo '<p><strong>' . esc_html__( 'Pickup:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'pickup_address', true ) ) . '</p>';
			echo '<p><strong>' . esc_html__( 'Drop-off:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'dropoff_address', true ) ) . '</p>';
			echo '</div>';
		}
	}

	/**
	 * Render formatted booking details below the order item meta.
	 *
	 * @param int                    $item_id Item ID.
	 * @param \WC_Order_Item         $item Order item.
	 * @param \WC_Product|\false     $product Product.
	 * @return void
	 */
	public function render_order_item_booking_meta( int $item_id, $item, $product ): void {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}

		$service_name = (string) $item->get_meta( 'service_name', true );
		if ( '' === $service_name ) {
			return;
		}

		$booking_post_id = (int) $item->get_meta( '_wrb_booking_post_id', true );
		$route_distance  = (string) $item->get_meta( 'route_distance_miles', true );
		$route_duration  = (string) $item->get_meta( 'route_duration_text', true );
		$tax             = (float) $item->get_meta( 'tax', true );
		$gratuity        = (float) $item->get_meta( 'gratuity', true );
		$tip_total       = (float) $item->get_meta( 'tip', true );
		$final_fare      = (float) $item->get_meta( 'final_ride_fare', true );
		$pickup_datetime = (string) $item->get_meta( 'pickup_datetime', true );
		$return_datetime = (string) $item->get_meta( 'return_datetime', true );
		$flight_number   = (string) $item->get_meta( 'flight_number', true );
		$airline         = (string) $item->get_meta( 'airline', true );
		$child_seat      = (bool) $item->get_meta( 'child_seat', true );
		$child_seat_count = (int) $item->get_meta( 'child_seat_count', true );
		$tip_option      = (string) $item->get_meta( 'tip_option', true );
		$tip_percentage  = (float) $item->get_meta( 'tip_percentage', true );
		$tip_amount      = (float) $item->get_meta( 'tip_amount', true );
		$pickup_notes    = (string) $item->get_meta( 'pickup_notes', true );
		$instructions    = (string) $item->get_meta( 'special_instructions', true );
		$tip_display     = 'custom' === $tip_option && $tip_amount > 0 ? wp_strip_all_tags( wc_price( $tip_amount ) ) : ( 'none' === $tip_option ? __( 'None', 'woo-ride-booking' ) : ( $tip_percentage > 0 ? (string) $tip_percentage . '%' : '' ) );

		echo '<div class="wrb-order-item-card">';
		echo '<div class="wrb-order-item-card__header">';
		echo '<strong>' . esc_html__( 'Ride Booking Details', 'woo-ride-booking' ) . '</strong>';
		if ( $booking_post_id ) {
			$link = get_edit_post_link( $booking_post_id );
			if ( $link ) {
				echo ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Open booking', 'woo-ride-booking' ) . '</a>';
			}
		}
		echo '</div>';

		echo '<div class="wrb-order-item-grid">';
		$this->render_booking_meta_row( __( 'Reference', 'woo-ride-booking' ), (string) $item->get_meta( 'booking_reference_number', true ) );
		$this->render_booking_meta_row( __( 'Service', 'woo-ride-booking' ), $service_name );
		$this->render_booking_meta_row( __( 'Vehicle', 'woo-ride-booking' ), (string) $item->get_meta( 'vehicle_name', true ) );
		$this->render_booking_meta_row( __( 'Pickup', 'woo-ride-booking' ), (string) $item->get_meta( 'pickup_address', true ) );
		$this->render_booking_meta_row( __( 'Drop-off', 'woo-ride-booking' ), (string) $item->get_meta( 'dropoff_address', true ) );
		$this->render_booking_meta_row( __( 'Pickup Date/Time', 'woo-ride-booking' ), $pickup_datetime );
		$this->render_booking_meta_row( __( 'Return Date/Time', 'woo-ride-booking' ), $return_datetime );
		$this->render_booking_meta_row( __( 'Passengers', 'woo-ride-booking' ), (string) $item->get_meta( 'passengers', true ) );
		$this->render_booking_meta_row( __( 'Luggage', 'woo-ride-booking' ), (string) $item->get_meta( 'luggage', true ) );
		$this->render_booking_meta_row( __( 'Child Seats', 'woo-ride-booking' ), $child_seat ? (string) max( 1, $child_seat_count ) : '' );
		$this->render_booking_meta_row( __( 'Distance', 'woo-ride-booking' ), '' !== $route_distance ? $route_distance . ' miles' : '' );
		$this->render_booking_meta_row( __( 'Duration', 'woo-ride-booking' ), $route_duration );
		$this->render_booking_meta_row( __( 'Flight Number', 'woo-ride-booking' ), $flight_number );
		$this->render_booking_meta_row( __( 'Airline', 'woo-ride-booking' ), $airline );
		$this->render_booking_meta_row( __( 'Tip Selection', 'woo-ride-booking' ), $tip_display );
		$this->render_booking_meta_row( __( 'Tip', 'woo-ride-booking' ), $tip_total > 0 ? wp_strip_all_tags( wc_price( $tip_total ) ) : '' );
		$this->render_booking_meta_row( __( 'Tax', 'woo-ride-booking' ), $tax > 0 ? wp_strip_all_tags( wc_price( $tax ) ) : '' );
		$this->render_booking_meta_row( __( 'Gratuity', 'woo-ride-booking' ), $gratuity > 0 ? wp_strip_all_tags( wc_price( $gratuity ) ) : '' );
		$this->render_booking_meta_row( __( 'Final Fare', 'woo-ride-booking' ), wp_strip_all_tags( wc_price( $final_fare ) ) );
		$this->render_booking_meta_row( __( 'Pickup Notes', 'woo-ride-booking' ), $pickup_notes );
		$this->render_booking_meta_row( __( 'Special Instructions', 'woo-ride-booking' ), $instructions );
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Hide verbose raw booking meta keys from WooCommerce admin item meta output.
	 *
	 * @param array<int, string> $hidden Hidden keys.
	 * @return array<int, string>
	 */
	public function hide_raw_booking_item_meta( array $hidden ): array {
		return array_merge(
			$hidden,
			array(
				'service_name',
				'service_id',
				'vehicle_name',
				'vehicle_product_id',
				'cart_product_id',
				'cart_variation_id',
				'cart_variation_data',
				'pickup_address',
				'pickup_place_id',
				'pickup_latitude',
				'pickup_longitude',
				'dropoff_address',
				'dropoff_place_id',
				'dropoff_latitude',
				'dropoff_longitude',
				'pickup_datetime',
				'return_datetime',
				'passengers',
				'luggage',
				'tip_percentage',
				'flight_number',
				'airline',
				'pickup_notes',
				'special_instructions',
				'route_distance_miles',
				'route_distance_meters',
				'route_duration_minutes',
				'route_duration_text',
				'base_fare',
				'included_miles',
				'per_mile_rate',
				'vehicle_adjustment',
				'surcharges',
				'tax',
				'gratuity',
				'tip',
				'final_ride_fare',
				'booking_reference_number',
				'_wrb_booking_post_id',
			)
		);
	}

	/**
	 * Render one admin booking field row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return void
	 */
	private function render_booking_meta_row( string $label, string $value ): void {
		if ( '' === trim( $value ) ) {
			return;
		}

		echo '<div class="wrb-order-item-grid__row">';
		echo '<span class="wrb-order-item-grid__label">' . esc_html( $label ) . '</span>';
		echo '<span class="wrb-order-item-grid__value">' . esc_html( $value ) . '</span>';
		echo '</div>';
	}

	/**
	 * Extract persistent booking payload from line item.
	 *
	 * @param \WC_Order_Item_Product $item Item.
	 * @return array<string, mixed>
	 */
	private function extract_item_booking_payload( $item ): array {
		$data = array();
		foreach ( $item->get_meta_data() as $meta ) {
			$data[ $meta->key ] = $meta->value;
		}
		return $data;
	}

	/**
	 * Calculate localized booking end datetime.
	 *
	 * @param string $pickup_datetime Pickup datetime.
	 * @param int    $route_minutes Route duration.
	 * @param int    $buffer_minutes Buffer duration.
	 * @return string
	 */
	private function calculate_end_datetime( string $pickup_datetime, int $route_minutes, int $buffer_minutes ): string {
		$datetime = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $pickup_datetime, wp_timezone() );
		if ( false === $datetime ) {
			return $pickup_datetime;
		}

		$total_seconds = max( ( $route_minutes * MINUTE_IN_SECONDS ) + ( $buffer_minutes * 2 * MINUTE_IN_SECONDS ), HOUR_IN_SECONDS );
		return $datetime->modify( '+' . $total_seconds . ' seconds' )->format( 'Y-m-d H:i:s' );
	}
}
