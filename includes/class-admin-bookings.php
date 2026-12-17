<?php
/**
 * Booking admin list and export helpers.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Admin_Bookings {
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
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Services $services Services.
	 */
	public function __construct( Settings $settings, Services $services ) {
		$this->settings = $settings;
		$this->services = $services;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'manage_' . Booking_Post_Type::POST_TYPE . '_posts_columns', array( $this, 'set_columns' ) );
		add_action( 'manage_' . Booking_Post_Type::POST_TYPE . '_posts_custom_column', array( $this, 'render_columns' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_filters' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_filters' ) );
		add_action( 'admin_init', array( $this, 'maybe_export_csv' ) );
	}

	/**
	 * List columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function set_columns( array $columns ): array {
		return array(
			'cb'           => $columns['cb'],
			'title'        => __( 'Booking Reference', 'woo-ride-booking' ),
			'customer'     => __( 'Customer', 'woo-ride-booking' ),
			'service'      => __( 'Service', 'woo-ride-booking' ),
			'vehicle'      => __( 'Vehicle', 'woo-ride-booking' ),
			'pickup'       => __( 'Pickup Date/Time', 'woo-ride-booking' ),
			'route'        => __( 'Route', 'woo-ride-booking' ),
			'distance'     => __( 'Distance', 'woo-ride-booking' ),
			'fare'         => __( 'Fare', 'woo-ride-booking' ),
			'payment'      => __( 'Payment Status', 'woo-ride-booking' ),
			'booking'      => __( 'Booking Status', 'woo-ride-booking' ),
			'order_link'   => __( 'WooCommerce Order', 'woo-ride-booking' ),
			'date'         => __( 'Created', 'woo-ride-booking' ),
		);
	}

	/**
	 * Render columns.
	 *
	 * @param string $column Column.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_columns( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'customer':
				$order = wc_get_order( (int) get_post_meta( $post_id, '_wrb_order_id', true ) );
				if ( $order ) {
					echo esc_html( $order->get_formatted_billing_full_name() );
					break;
				}

				$payload        = get_post_meta( $post_id, '_wrb_booking_payload', true );
				$customer_name  = is_array( $payload ) ? (string) ( $payload['customer_name'] ?? '' ) : '';
				$customer_email = is_array( $payload ) ? (string) ( $payload['customer_email'] ?? '' ) : '';
				echo esc_html( trim( $customer_name . ( $customer_email ? ' (' . $customer_email . ')' : '' ) ) );
				break;
			case 'service':
				echo esc_html( (string) get_post_meta( $post_id, '_wrb_service_name', true ) );
				break;
			case 'vehicle':
				echo esc_html( (string) get_post_meta( $post_id, '_wrb_vehicle_name', true ) );
				break;
			case 'pickup':
				echo esc_html( (string) get_post_meta( $post_id, '_wrb_pickup_datetime', true ) );
				break;
			case 'route':
				echo esc_html( (string) get_post_meta( $post_id, '_wrb_pickup_location', true ) . ' → ' . (string) get_post_meta( $post_id, '_wrb_dropoff_location', true ) );
				break;
			case 'distance':
				echo esc_html( (string) get_post_meta( $post_id, '_wrb_route_distance', true ) . ' mi' );
				break;
			case 'fare':
				echo wp_kses_post( wc_price( (float) get_post_meta( $post_id, '_wrb_final_fare', true ) ) );
				break;
			case 'payment':
				$payment_status = (string) get_post_meta( $post_id, '_wrb_payment_status', true );
				echo esc_html( '' !== $payment_status ? $payment_status : __( 'N/A', 'woo-ride-booking' ) );
				break;
			case 'booking':
				echo esc_html( (string) get_post_meta( $post_id, '_wrb_booking_status', true ) );
				break;
			case 'order_link':
				$order_id = (int) get_post_meta( $post_id, '_wrb_order_id', true );
				if ( $order_id ) {
					printf( '<a href="%1$s">#%2$d</a>', esc_url( admin_url( 'post.php?post=' . $order_id . '&action=edit' ) ), $order_id );
				}
				break;
		}
	}

	/**
	 * Render filter controls.
	 *
	 * @return void
	 */
	public function render_filters(): void {
		global $typenow;
		if ( Booking_Post_Type::POST_TYPE !== $typenow ) {
			return;
		}

		$selected_service = absint( $_GET['wrb_service'] ?? 0 );
		$selected_vehicle = absint( $_GET['wrb_vehicle'] ?? 0 );
		$selected_status  = sanitize_text_field( (string) ( $_GET['wrb_booking_status'] ?? '' ) );
		$selected_payment = sanitize_text_field( (string) ( $_GET['wrb_payment_status'] ?? '' ) );
		$date_from        = sanitize_text_field( (string) ( $_GET['wrb_date_from'] ?? '' ) );
		$date_to          = sanitize_text_field( (string) ( $_GET['wrb_date_to'] ?? '' ) );

		echo '<select name="wrb_service"><option value="0">' . esc_html__( 'All Services', 'woo-ride-booking' ) . '</option>';
		foreach ( $this->services->get_active_services() as $service ) {
			printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $service['id'], selected( $selected_service, (int) $service['id'], false ), esc_html( $service['title'] ) );
		}
		echo '</select>';

		echo '<select name="wrb_booking_status"><option value="">' . esc_html__( 'All Booking Statuses', 'woo-ride-booking' ) . '</option>';
		foreach ( Booking_Post_Type::get_booking_status_options() as $key => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $selected_status, $key, false ), esc_html( $label ) );
		}
		echo '</select>';

		echo '<select name="wrb_vehicle"><option value="0">' . esc_html__( 'All Vehicles', 'woo-ride-booking' ) . '</option>';
		foreach ( $this->get_vehicle_options() as $vehicle_id => $vehicle_name ) {
			printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $vehicle_id, selected( $selected_vehicle, (int) $vehicle_id, false ), esc_html( $vehicle_name ) );
		}
		echo '</select>';

		echo '<select name="wrb_payment_status"><option value="">' . esc_html__( 'All Payment Statuses', 'woo-ride-booking' ) . '</option>';
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$key = str_replace( 'wc-', '', $key );
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $selected_payment, $key, false ), esc_html( $label ) );
		}
		echo '</select>';

		printf(
			'<input type="date" name="wrb_date_from" value="%1$s" placeholder="%2$s" />',
			esc_attr( $date_from ),
			esc_attr__( 'From date', 'woo-ride-booking' )
		);
		printf(
			'<input type="date" name="wrb_date_to" value="%1$s" placeholder="%2$s" />',
			esc_attr( $date_to ),
			esc_attr__( 'To date', 'woo-ride-booking' )
		);

		printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( $this->get_export_url() ), esc_html__( 'Export CSV', 'woo-ride-booking' ) );
	}

	/**
	 * Apply list filters.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function apply_filters( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Booking_Post_Type::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$meta_query = $this->build_meta_query_from_request();

		if ( ! empty( $meta_query ) ) {
			$query->set( 'meta_query', $meta_query );
		}
	}

	/**
	 * Export bookings as CSV.
	 *
	 * @return void
	 */
	public function maybe_export_csv(): void {
		if ( empty( $_GET['wrb_export'] ) || empty( $_GET['post_type'] ) || Booking_Post_Type::POST_TYPE !== $_GET['post_type'] ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		check_admin_referer( 'wrb_export_csv' );

		$posts = get_posts(
			array(
				'post_type'   => Booking_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'meta_query'  => $this->build_meta_query_from_request(),
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ride-bookings.csv' );

		$output = fopen( 'php://output', 'w' );
		fputcsv( $output, array( 'Reference', 'Customer', 'Service', 'Vehicle', 'Pickup', 'Drop-off', 'Distance', 'Fare', 'Payment Status', 'Booking Status', 'Order ID' ) );

		foreach ( $posts as $post ) {
			$order = wc_get_order( (int) get_post_meta( $post->ID, '_wrb_order_id', true ) );
			fputcsv(
				$output,
				array(
					get_post_meta( $post->ID, '_wrb_booking_reference', true ),
					$order ? $order->get_formatted_billing_full_name() : '',
					get_post_meta( $post->ID, '_wrb_service_name', true ),
					get_post_meta( $post->ID, '_wrb_vehicle_name', true ),
					get_post_meta( $post->ID, '_wrb_pickup_datetime', true ),
					get_post_meta( $post->ID, '_wrb_dropoff_location', true ),
					get_post_meta( $post->ID, '_wrb_route_distance', true ),
					get_post_meta( $post->ID, '_wrb_final_fare', true ),
					get_post_meta( $post->ID, '_wrb_payment_status', true ),
					get_post_meta( $post->ID, '_wrb_booking_status', true ),
					get_post_meta( $post->ID, '_wrb_order_id', true ),
				)
			);
		}

		fclose( $output );
		exit;
	}

	/**
	 * Build booking list meta query from request filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function build_meta_query_from_request(): array {
		$meta_query = array();

		if ( ! empty( $_GET['wrb_service'] ) ) {
			$meta_query[] = array(
				'key'   => '_wrb_service_id',
				'value' => absint( $_GET['wrb_service'] ),
			);
		}

		if ( ! empty( $_GET['wrb_vehicle'] ) ) {
			$meta_query[] = array(
				'key'   => '_wrb_vehicle_product_id',
				'value' => absint( $_GET['wrb_vehicle'] ),
			);
		}

		if ( ! empty( $_GET['wrb_booking_status'] ) ) {
			$meta_query[] = array(
				'key'   => '_wrb_booking_status',
				'value' => sanitize_text_field( (string) wp_unslash( $_GET['wrb_booking_status'] ) ),
			);
		}

		if ( ! empty( $_GET['wrb_payment_status'] ) ) {
			$meta_query[] = array(
				'key'   => '_wrb_payment_status',
				'value' => sanitize_text_field( (string) wp_unslash( $_GET['wrb_payment_status'] ) ),
			);
		}

		$date_from = sanitize_text_field( (string) ( $_GET['wrb_date_from'] ?? '' ) );
		$date_to   = sanitize_text_field( (string) ( $_GET['wrb_date_to'] ?? '' ) );

		if ( '' !== $date_from || '' !== $date_to ) {
			$meta_query[] = array(
				'key'     => '_wrb_pickup_datetime',
				'value'   => array(
					( '' !== $date_from ? $date_from : '0000-00-00' ) . ' 00:00:00',
					( '' !== $date_to ? $date_to : '9999-12-31' ) . ' 23:59:59',
				),
				'compare' => 'BETWEEN',
				'type'    => 'DATETIME',
			);
		}

		return $meta_query;
	}

	/**
	 * Vehicle options for admin filters.
	 *
	 * @return array<int, string>
	 */
	private function get_vehicle_options(): array {
		$options = array();
		$products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => -1,
				'return' => 'ids',
				'type'   => array( 'simple', 'variable', 'variation' ),
			)
		);

		foreach ( $products as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$options[ $product_id ] = $product->get_name();
		}

		asort( $options );
		return $options;
	}

	/**
	 * Build CSV export URL while preserving active filters.
	 *
	 * @return string
	 */
	private function get_export_url(): string {
		$args = array(
			'post_type'          => Booking_Post_Type::POST_TYPE,
			'wrb_export'         => 1,
			'wrb_service'        => absint( $_GET['wrb_service'] ?? 0 ),
			'wrb_vehicle'        => absint( $_GET['wrb_vehicle'] ?? 0 ),
			'wrb_booking_status' => sanitize_text_field( (string) ( $_GET['wrb_booking_status'] ?? '' ) ),
			'wrb_payment_status' => sanitize_text_field( (string) ( $_GET['wrb_payment_status'] ?? '' ) ),
			'wrb_date_from'      => sanitize_text_field( (string) ( $_GET['wrb_date_from'] ?? '' ) ),
			'wrb_date_to'        => sanitize_text_field( (string) ( $_GET['wrb_date_to'] ?? '' ) ),
		);

		return wp_nonce_url( add_query_arg( $args, admin_url( 'edit.php' ) ), 'wrb_export_csv' );
	}
}
