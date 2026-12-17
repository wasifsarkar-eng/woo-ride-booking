<?php
/**
 * WooCommerce vehicle product metadata.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Vehicle_Product_Fields {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_fields' ) );
	}

	/**
	 * Add product data tab.
	 *
	 * @param array<string, mixed> $tabs Tabs.
	 * @return array<string, mixed>
	 */
	public function add_product_data_tab( array $tabs ): array {
		$tabs['wrb_vehicle'] = array(
			'label'    => __( 'Ride Booking Vehicle', 'woo-ride-booking' ),
			'target'   => 'wrb_vehicle_product_data',
			'class'    => array(),
			'priority' => 80,
		);

		return $tabs;
	}

	/**
	 * Render product panel.
	 *
	 * @return void
	 */
	public function render_product_panel(): void {
		global $post;
		$meta = $this->get_vehicle_meta( $post->ID );
		?>
		<div id="wrb_vehicle_product_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'              => '_wrb_enabled',
						'label'           => __( 'Enable as Booking Vehicle', 'woo-ride-booking' ),
						'value'           => (string) $meta['enabled'],
						'cbvalue'         => '1',
						'checked_value'   => '1',
						'unchecked_value' => '0',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'    => '_wrb_vehicle_type',
						'label' => __( 'Vehicle Type', 'woo-ride-booking' ),
						'value' => $meta['vehicle_type'],
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => '_wrb_passenger_capacity',
						'label'             => __( 'Passenger Capacity', 'woo-ride-booking' ),
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '1', 'step' => '1' ),
						'value'             => $meta['passenger_capacity'],
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => '_wrb_luggage_capacity',
						'label'             => __( 'Luggage Capacity', 'woo-ride-booking' ),
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
						'value'             => $meta['luggage_capacity'],
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => '_wrb_display_order',
						'label'             => __( 'Display Order', 'woo-ride-booking' ),
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
						'value'             => $meta['display_order'],
					)
				);
				woocommerce_wp_textarea_input(
					array(
						'id'          => '_wrb_booking_description',
						'label'       => __( 'Vehicle Description for Booking Form', 'woo-ride-booking' ),
						'value'       => $meta['booking_description'],
						'description' => __( 'Displayed in the booking wizard.', 'woo-ride-booking' ),
					)
				);
				woocommerce_wp_checkbox(
					array(
						'id'              => '_wrb_available',
						'label'           => __( 'Available', 'woo-ride-booking' ),
						'value'           => (string) $meta['available'],
						'cbvalue'         => '1',
						'checked_value'   => '1',
						'unchecked_value' => '0',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'          => '_wrb_default_base_fare',
						'label'       => __( 'Vehicle Fare Override', 'woo-ride-booking' ),
						'type'        => 'number',
						'value'       => $meta['default_base_fare'],
						'description' => __( 'Leave empty to inherit the selected service base fare or flat fare.', 'woo-ride-booking' ),
						'desc_tip'    => true,
					)
				);
				woocommerce_wp_checkbox(
					array(
						'id'              => '_wrb_quote_only',
						'label'           => __( 'Requires Custom Quote', 'woo-ride-booking' ),
						'description'     => __( 'When enabled, this vehicle will show a quote request form instead of direct checkout.', 'woo-ride-booking' ),
						'desc_tip'        => true,
						'value'           => (string) $meta['quote_only'],
						'cbvalue'         => '1',
						'checked_value'   => '1',
						'unchecked_value' => '0',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'    => '_wrb_default_adjustment',
						'label' => __( 'Default Vehicle Adjustment', 'woo-ride-booking' ),
						'type'  => 'number',
						'value' => $meta['default_adjustment'],
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'          => '_wrb_default_per_mile_rate',
						'label'       => __( 'Vehicle Per Mile Rate', 'woo-ride-booking' ),
						'type'        => 'number',
						'value'       => $meta['default_per_mile_rate'],
						'custom_attributes' => array( 'min' => '0', 'step' => '0.01' ),
						'description' => __( 'Leave empty to inherit the selected service per-mile rate.', 'woo-ride-booking' ),
						'desc_tip'    => true,
					)
				);
				woocommerce_wp_textarea_input(
					array(
						'id'          => '_wrb_assigned_services',
						'label'       => __( 'Assigned Services', 'woo-ride-booking' ),
						'value'       => implode( ',', $meta['assigned_services'] ),
						'description' => __( 'Comma-separated service IDs.', 'woo-ride-booking' ),
					)
				);
				woocommerce_wp_textarea_input(
					array(
						'id'          => '_wrb_service_adjustments',
						'label'       => __( 'Service-Specific Vehicle Adjustment', 'woo-ride-booking' ),
						'value'       => $meta['service_adjustments_raw'],
						'description' => __( 'One per line: service_id|amount', 'woo-ride-booking' ),
					)
				);
				woocommerce_wp_textarea_input(
					array(
						'id'          => '_wrb_service_per_mile_rates',
						'label'       => __( 'Service-Specific Per Mile Rates', 'woo-ride-booking' ),
						'value'       => $meta['service_per_mile_rates_raw'],
						'description' => __( 'One per line: service_id|rate', 'woo-ride-booking' ),
					)
				);
				woocommerce_wp_textarea_input(
					array(
						'id'          => '_wrb_blocked_schedule',
						'label'       => __( 'Blocked Dates / Times', 'woo-ride-booking' ),
						'value'       => $meta['blocked_schedule_raw'],
						'description' => __( 'One per line: YYYY-MM-DD|HH:MM-HH:MM. Use * for full-day block.', 'woo-ride-booking' ),
					)
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Save fields.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function save_product_fields( int $product_id ): void {
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			return;
		}

		$meta = array(
			'enabled'                 => isset( $_POST['_wrb_enabled'] ) && '1' === (string) wp_unslash( $_POST['_wrb_enabled'] ) ? 1 : 0,
			'vehicle_type'            => isset( $_POST['_wrb_vehicle_type'] ) ? sanitize_text_field( wp_unslash( $_POST['_wrb_vehicle_type'] ) ) : '',
			'passenger_capacity'      => isset( $_POST['_wrb_passenger_capacity'] ) ? absint( wp_unslash( $_POST['_wrb_passenger_capacity'] ) ) : 1,
			'luggage_capacity'        => isset( $_POST['_wrb_luggage_capacity'] ) ? absint( wp_unslash( $_POST['_wrb_luggage_capacity'] ) ) : 0,
			'display_order'           => isset( $_POST['_wrb_display_order'] ) ? absint( wp_unslash( $_POST['_wrb_display_order'] ) ) : 0,
			'booking_description'     => isset( $_POST['_wrb_booking_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['_wrb_booking_description'] ) ) : '',
			'available'               => isset( $_POST['_wrb_available'] ) && '1' === (string) wp_unslash( $_POST['_wrb_available'] ) ? 1 : 0,
			'default_base_fare'       => ( isset( $_POST['_wrb_default_base_fare'] ) && '' !== trim( (string) wp_unslash( $_POST['_wrb_default_base_fare'] ) ) ) ? (float) wp_unslash( $_POST['_wrb_default_base_fare'] ) : '',
			'quote_only'              => isset( $_POST['_wrb_quote_only'] ) && '1' === (string) wp_unslash( $_POST['_wrb_quote_only'] ) ? 1 : 0,
			'default_adjustment'      => isset( $_POST['_wrb_default_adjustment'] ) ? (float) wp_unslash( $_POST['_wrb_default_adjustment'] ) : 0,
			'default_per_mile_rate'   => ( isset( $_POST['_wrb_default_per_mile_rate'] ) && '' !== trim( (string) wp_unslash( $_POST['_wrb_default_per_mile_rate'] ) ) ) ? (float) wp_unslash( $_POST['_wrb_default_per_mile_rate'] ) : '',
			'assigned_services'       => isset( $_POST['_wrb_assigned_services'] ) ? $this->sanitize_service_ids( (string) wp_unslash( $_POST['_wrb_assigned_services'] ) ) : array(),
			'service_adjustments'     => isset( $_POST['_wrb_service_adjustments'] ) ? $this->parse_service_adjustments( (string) wp_unslash( $_POST['_wrb_service_adjustments'] ) ) : array(),
			'service_adjustments_raw' => isset( $_POST['_wrb_service_adjustments'] ) ? sanitize_textarea_field( wp_unslash( $_POST['_wrb_service_adjustments'] ) ) : '',
			'service_per_mile_rates'  => isset( $_POST['_wrb_service_per_mile_rates'] ) ? $this->parse_service_adjustments( (string) wp_unslash( $_POST['_wrb_service_per_mile_rates'] ) ) : array(),
			'service_per_mile_rates_raw' => isset( $_POST['_wrb_service_per_mile_rates'] ) ? sanitize_textarea_field( wp_unslash( $_POST['_wrb_service_per_mile_rates'] ) ) : '',
			'blocked_schedule'        => isset( $_POST['_wrb_blocked_schedule'] ) ? $this->parse_blocked_schedule( (string) wp_unslash( $_POST['_wrb_blocked_schedule'] ) ) : array(),
			'blocked_schedule_raw'    => isset( $_POST['_wrb_blocked_schedule'] ) ? sanitize_textarea_field( wp_unslash( $_POST['_wrb_blocked_schedule'] ) ) : '',
		);

		update_post_meta( $product_id, '_wrb_vehicle_meta', $meta );
	}

	/**
	 * Get vehicle meta.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>
	 */
	public function get_vehicle_meta( int $product_id ): array {
		$meta = get_post_meta( $product_id, '_wrb_vehicle_meta', true );
		return wp_parse_args(
			is_array( $meta ) ? $meta : array(),
			array(
				'enabled'                 => 0,
				'vehicle_type'            => '',
				'passenger_capacity'      => 1,
				'luggage_capacity'        => 0,
				'display_order'           => 0,
				'booking_description'     => '',
				'available'               => 1,
				'default_base_fare'       => '',
				'quote_only'              => 0,
				'default_adjustment'      => 0,
				'default_per_mile_rate'   => '',
				'assigned_services'       => array(),
				'service_adjustments'     => array(),
				'service_adjustments_raw' => '',
				'service_per_mile_rates'  => array(),
				'service_per_mile_rates_raw' => '',
				'blocked_schedule'        => array(),
				'blocked_schedule_raw'    => '',
			)
		);
	}

	/**
	 * Get eligible vehicles.
	 *
	 * @param int   $service_id Service ID.
	 * @param int   $passengers Passenger count.
	 * @param int   $luggage Luggage count.
	 * @param array<string, mixed> $booking_context Booking context.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_eligible_vehicles( int $service_id, int $passengers, int $luggage, array $booking_context = array() ): array {
		$products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => -1,
				'return' => 'ids',
				'type'   => array( 'simple', 'variable', 'variation' ),
			)
		);

		$vehicles = array();
		foreach ( $products as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$vehicle = $this->build_vehicle_entry( $product, $service_id, $passengers, $luggage, $booking_context );
			if ( ! $vehicle ) {
				continue;
			}

			$vehicles[] = $vehicle;
		}

		usort(
			$vehicles,
			static function ( array $a, array $b ): int {
				return $a['display_order'] <=> $b['display_order'];
			}
		);

		return $vehicles;
	}

	/**
	 * Get single vehicle by ID.
	 *
	 * @param int                  $product_id Vehicle product ID.
	 * @param int                  $service_id Service ID.
	 * @param int                  $passengers Passenger count.
	 * @param int                  $luggage Luggage count.
	 * @param array<string, mixed> $booking_context Booking context.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get_vehicle_by_id( int $product_id, int $service_id, int $passengers, int $luggage, array $booking_context = array() ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'wrb_invalid_vehicle', __( 'Selected vehicle is invalid.', 'woo-ride-booking' ) );
		}

		$vehicle = $this->build_vehicle_entry( $product, $service_id, $passengers, $luggage, $booking_context );
		if ( ! $vehicle ) {
			return new \WP_Error( 'wrb_invalid_vehicle', __( 'Selected vehicle is not eligible for this booking.', 'woo-ride-booking' ) );
		}

		return $vehicle;
	}

	/**
	 * Get vehicle adjustment.
	 *
	 * @param int $product_id Product ID.
	 * @param int $service_id Service ID.
	 * @return float
	 */
	public function get_vehicle_adjustment( int $product_id, int $service_id ): float {
		$meta = $this->get_vehicle_meta( $product_id );
		if ( isset( $meta['service_adjustments'][ $service_id ] ) ) {
			return (float) $meta['service_adjustments'][ $service_id ];
		}

		return (float) $meta['default_adjustment'];
	}

	/**
	 * Get vehicle per-mile rate override.
	 *
	 * @param int $product_id Product ID.
	 * @param int $service_id Service ID.
	 * @return float|null
	 */
	public function get_vehicle_per_mile_rate( int $product_id, int $service_id ): ?float {
		$meta = $this->get_vehicle_meta( $product_id );

		if ( array_key_exists( $service_id, $meta['service_per_mile_rates'] ) ) {
			return (float) $meta['service_per_mile_rates'][ $service_id ];
		}

		if ( '' !== $meta['default_per_mile_rate'] && null !== $meta['default_per_mile_rate'] ) {
			return (float) $meta['default_per_mile_rate'];
		}

		return null;
	}

	/**
	 * Get vehicle base fare override.
	 *
	 * @param int $product_id Product ID.
	 * @return float|null
	 */
	public function get_vehicle_base_fare( int $product_id ): ?float {
		$meta = $this->get_vehicle_meta( $product_id );

		if ( '' !== $meta['default_base_fare'] && null !== $meta['default_base_fare'] ) {
			return (float) $meta['default_base_fare'];
		}

		return null;
	}

	/**
	 * Availability check.
	 *
	 * @param int                  $product_id Product ID.
	 * @param array<string, mixed> $booking_context Booking details.
	 * @return bool
	 */
	public function is_vehicle_available( int $product_id, array $booking_context ): bool {
		$meta = $this->get_vehicle_meta( $product_id );
		if ( empty( $booking_context['pickup_datetime'] ) || empty( $booking_context['route_duration_minutes'] ) ) {
			return ! empty( $meta['available'] );
		}

		$buffer_minutes = isset( $booking_context['buffer_minutes'] ) ? (int) $booking_context['buffer_minutes'] : 0;
		$start          = strtotime( (string) $booking_context['pickup_datetime'] );
		$duration       = ((int) $booking_context['route_duration_minutes'] * MINUTE_IN_SECONDS) + ( $buffer_minutes * 2 * MINUTE_IN_SECONDS );
		$end            = $start + max( $duration, HOUR_IN_SECONDS );

		foreach ( (array) $meta['blocked_schedule'] as $blocked ) {
			if ( ! isset( $blocked['date'], $blocked['start'], $blocked['end'] ) ) {
				continue;
			}
			$blocked_start = strtotime( $blocked['date'] . ' ' . $blocked['start'] );
			$blocked_end   = '*' === $blocked['end'] ? strtotime( $blocked['date'] . ' 23:59:59' ) : strtotime( $blocked['date'] . ' ' . $blocked['end'] );
			if ( $start < $blocked_end && $end > $blocked_start ) {
				return false;
			}
		}

		$bookings = get_posts(
			array(
				'post_type'      => Booking_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'meta_query'     => array(
					array(
						'key'   => '_wrb_vehicle_product_id',
						'value' => $product_id,
					),
				),
				'suppress_filters' => false,
			)
		);

		foreach ( $bookings as $booking ) {
			$exclude_booking_id = isset( $booking_context['exclude_booking_id'] ) ? (int) $booking_context['exclude_booking_id'] : 0;
			if ( $exclude_booking_id && $exclude_booking_id === (int) $booking->ID ) {
				continue;
			}

			$status = get_post_meta( $booking->ID, '_wrb_booking_status', true );
			if ( in_array( $status, array( 'cancelled', 'refunded' ), true ) ) {
				continue;
			}

			$existing_start = strtotime( (string) get_post_meta( $booking->ID, '_wrb_pickup_datetime', true ) );
			$existing_end   = strtotime( (string) get_post_meta( $booking->ID, '_wrb_end_datetime', true ) );

			if ( $start < $existing_end && $end > $existing_start ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Build normalized vehicle entry.
	 *
	 * @param \WC_Product          $product Product.
	 * @param int                  $service_id Service ID.
	 * @param int                  $passengers Passenger count.
	 * @param int                  $luggage Luggage count.
	 * @param array<string, mixed> $booking_context Booking context.
	 * @return array<string, mixed>|null
	 */
	private function build_vehicle_entry( \WC_Product $product, int $service_id, int $passengers, int $luggage, array $booking_context ): ?array {
		$meta = $this->get_vehicle_meta( $product->get_id() );
		if ( empty( $meta['enabled'] ) || empty( $meta['available'] ) ) {
			return null;
		}

		if ( ! in_array( $service_id, array_map( 'absint', (array) $meta['assigned_services'] ), true ) ) {
			return null;
		}

		if ( $passengers > (int) $meta['passenger_capacity'] || $luggage > (int) $meta['luggage_capacity'] ) {
			return null;
		}

		if ( ! $this->is_vehicle_available( $product->get_id(), $booking_context ) ) {
			return null;
		}

		$cart_product_id     = $product->get_id();
		$cart_variation_id   = 0;
		$cart_variation_data = array();

		if ( $product->is_type( 'variable' ) ) {
			$variation = $this->resolve_variable_booking_target( $product );
			if ( ! $variation ) {
				return null;
			}

			$cart_variation_id   = $variation->get_id();
			$cart_variation_data = $variation->get_variation_attributes();
		}

		return array(
			'id'                  => $product->get_id(),
			'name'                => $product->get_name(),
			'image'               => wp_get_attachment_image_url( $product->get_image_id(), 'medium' ) ?: wc_placeholder_img_src(),
			'passenger_capacity'  => (int) $meta['passenger_capacity'],
			'luggage_capacity'    => (int) $meta['luggage_capacity'],
			'description'         => $meta['booking_description'] ?: wp_strip_all_tags( (string) $product->get_short_description() ),
			'vehicle_type'        => $meta['vehicle_type'],
			'display_order'       => (int) $meta['display_order'],
			'base_fare'           => $this->get_vehicle_base_fare( $product->get_id() ),
			'quote_only'          => ! empty( $meta['quote_only'] ),
			'adjustment'          => $this->get_vehicle_adjustment( $product->get_id(), $service_id ),
			'per_mile_rate'       => $this->get_vehicle_per_mile_rate( $product->get_id(), $service_id ),
			'cart_product_id'     => $cart_product_id,
			'cart_variation_id'   => $cart_variation_id,
			'cart_variation_data' => $cart_variation_data,
		);
	}

	/**
	 * Resolve purchasable variation for a variable vehicle product.
	 *
	 * @param \WC_Product $product Product.
	 * @return \WC_Product_Variation|null
	 */
	private function resolve_variable_booking_target( \WC_Product $product ): ?\WC_Product_Variation {
		if ( ! $product->is_type( 'variable' ) ) {
			return null;
		}

		$default_attributes = $product->get_default_attributes();
		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation instanceof \WC_Product_Variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
				continue;
			}

			$attributes = $variation->get_attributes();
			if ( ! empty( $default_attributes ) && $default_attributes === $attributes ) {
				return $variation;
			}
		}

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation instanceof \WC_Product_Variation && $variation->is_purchasable() && $variation->is_in_stock() ) {
				return $variation;
			}
		}

		return null;
	}

	/**
	 * Parse service IDs list.
	 *
	 * @param string $raw Raw string.
	 * @return array<int>
	 */
	private function sanitize_service_ids( string $raw ): array {
		$ids = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
		return array_map( 'absint', $ids );
	}

	/**
	 * Parse service adjustments.
	 *
	 * @param string $raw Raw text.
	 * @return array<int, float>
	 */
	private function parse_service_adjustments( string $raw ): array {
		$data = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '|' ) ) {
				continue;
			}
			list( $service_id, $amount ) = array_map( 'trim', explode( '|', $line, 2 ) );
			$data[ absint( $service_id ) ] = (float) $amount;
		}
		return $data;
	}

	/**
	 * Parse blocked schedule.
	 *
	 * @param string $raw Raw text.
	 * @return array<int, array<string, string>>
	 */
	private function parse_blocked_schedule( string $raw ): array {
		$data = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '|' ) ) {
				continue;
			}
			list( $date, $range ) = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '*' === $range ) {
				$data[] = array( 'date' => $date, 'start' => '00:00', 'end' => '*' );
				continue;
			}
			if ( false === strpos( $range, '-' ) ) {
				continue;
			}
			list( $start, $end ) = array_map( 'trim', explode( '-', $range, 2 ) );
			$data[] = array( 'date' => $date, 'start' => $start, 'end' => $end );
		}
		return $data;
	}
}
