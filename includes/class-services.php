<?php
/**
 * Service post type and helpers.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Services {
	public const POST_TYPE = 'wrb_service';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( __CLASS__, 'register_service_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_service_meta' ) );
	}

	/**
	 * Register post type.
	 *
	 * @return void
	 */
	public static function register_service_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Ride Services', 'woo-ride-booking' ),
					'singular_name' => __( 'Ride Service', 'woo-ride-booking' ),
					'add_new_item'  => __( 'Add Ride Service', 'woo-ride-booking' ),
					'edit_item'     => __( 'Edit Ride Service', 'woo-ride-booking' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'woocommerce',
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'menu_icon'    => 'dashicons-location-alt',
			)
		);
	}

	/**
	 * Register meta boxes.
	 *
	 * @return void
	 */
	public function register_meta_boxes(): void {
		add_meta_box(
			'wrb_service_details',
			__( 'Service Settings', 'woo-ride-booking' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render service settings meta box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'wrb_save_service', 'wrb_service_nonce' );
		$meta = $this->get_service_meta( $post->ID );
		?>
		<div class="wrb-admin-grid">
			<?php $this->render_input( 'active', __( 'Active', 'woo-ride-booking' ), 'checkbox', $meta['active'] ); ?>
			<?php $this->render_input( 'pricing_mode', __( 'Pricing Mode', 'woo-ride-booking' ), 'select', $meta['pricing_mode'], array( 'distance' => __( 'Distance Based', 'woo-ride-booking' ), 'flat' => __( 'Flat Rate', 'woo-ride-booking' ), 'hourly' => __( 'Hourly Rate', 'woo-ride-booking' ) ) ); ?>
			<?php $this->render_input( 'base_fare', __( 'Base Fare', 'woo-ride-booking' ), 'number', $meta['base_fare'] ); ?>
			<?php $this->render_input( 'included_miles', __( 'Included Miles', 'woo-ride-booking' ), 'number', $meta['included_miles'] ); ?>
			<?php $this->render_input( 'per_mile_rate', __( 'Per Mile Rate', 'woo-ride-booking' ), 'number', $meta['per_mile_rate'] ); ?>
			<?php $this->render_input( 'minimum_fare', __( 'Minimum Fare', 'woo-ride-booking' ), 'number', $meta['minimum_fare'] ); ?>
			<?php $this->render_input( 'booking_lead_time', __( 'Booking Lead Time (hours)', 'woo-ride-booking' ), 'number', $meta['booking_lead_time'] ); ?>
			<div>
				<?php $this->render_input( 'custom_enquiry_only', __( 'Custom Enquiry Only', 'woo-ride-booking' ), 'checkbox', $meta['custom_enquiry_only'] ); ?>
				<p class="description"><?php esc_html_e( 'Open the custom enquiry form instead of checkout for every vehicle in this service. Urgent booking is not required; normal booking lead time applies.', 'woo-ride-booking' ); ?></p>
				<div data-enquiry-pricing-setting <?php echo empty( $meta['custom_enquiry_only'] ) ? 'hidden' : ''; ?>>
					<?php $this->render_input( 'enquiry_show_pricing', __( 'Show Pricing for Custom Enquiries', 'woo-ride-booking' ), 'checkbox', $meta['enquiry_show_pricing'] ); ?>
					<p class="description"><?php esc_html_e( 'Show estimated fares for all vehicles while keeping the enquiry form and checkout disabled. Enabled by default. If Urgent Booking Service is also enabled, its pricing setting takes priority.', 'woo-ride-booking' ); ?></p>
				</div>
			</div>
			<?php $this->render_input( 'urgent_booking_service', __( 'Urgent Booking Service', 'woo-ride-booking' ), 'checkbox', $meta['urgent_booking_service'] ); ?>
			<div data-urgent-pricing-setting <?php echo empty( $meta['urgent_booking_service'] ) ? 'hidden' : ''; ?>>
				<?php $this->render_input( 'urgent_show_pricing', __( 'Show Pricing for Urgent Bookings', 'woo-ride-booking' ), 'checkbox', $meta['urgent_show_pricing'] ); ?>
				<p class="description"><?php esc_html_e( 'Show estimated fares and the price breakdown for urgent bookings, including quote-only vehicles. Approval is still required. Leave unchecked to hide pricing.', 'woo-ride-booking' ); ?></p>
			</div>
			<?php $this->render_input( 'return_trip_enabled', __( 'Allow Return Trip', 'woo-ride-booking' ), 'checkbox', $meta['return_trip_enabled'] ); ?>
			<?php $this->render_input( 'airport_fields_enabled', __( 'Enable Airport/Flight Fields', 'woo-ride-booking' ), 'checkbox', $meta['airport_fields_enabled'] ); ?>
			<?php $this->render_input( 'tax_enabled', __( 'Enable Tax', 'woo-ride-booking' ), 'checkbox', $meta['tax_enabled'] ); ?>
			<?php $this->render_input( 'gratuity_enabled', __( 'Enable Gratuity', 'woo-ride-booking' ), 'checkbox', $meta['gratuity_enabled'] ); ?>
		</div>
		<h3><?php esc_html_e( 'Surcharges', 'woo-ride-booking' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Configure as type:value pairs. Example: fixed:15 or percent:10.', 'woo-ride-booking' ); ?></p>
		<div class="wrb-admin-grid">
			<?php $this->render_input( 'airport_surcharge', __( 'Airport Fee', 'woo-ride-booking' ), 'text', $meta['airport_surcharge'] ); ?>
			<?php $this->render_input( 'night_surcharge', __( 'Night Fee', 'woo-ride-booking' ), 'text', $meta['night_surcharge'] ); ?>
			<?php $this->render_input( 'weekend_surcharge', __( 'Weekend Fee', 'woo-ride-booking' ), 'text', $meta['weekend_surcharge'] ); ?>
			<?php $this->render_input( 'return_trip_surcharge', __( 'Return Trip Fee', 'woo-ride-booking' ), 'text', $meta['return_trip_surcharge'] ); ?>
			<?php $this->render_input( 'extra_stop_surcharge', __( 'Extra Stop Fee', 'woo-ride-booking' ), 'text', $meta['extra_stop_surcharge'] ); ?>
			<?php $this->render_input( 'toll_surcharge', __( 'Toll Fee', 'woo-ride-booking' ), 'text', $meta['toll_surcharge'] ); ?>
			<?php $this->render_input( 'fuel_surcharge', __( 'Fuel Surcharge', 'woo-ride-booking' ), 'text', $meta['fuel_surcharge'] ); ?>
			<?php $this->render_input( 'administrative_surcharge', __( 'Administrative Fee', 'woo-ride-booking' ), 'text', $meta['administrative_surcharge'] ); ?>
			<?php $this->render_input( 'tax_rate', __( 'Tax', 'woo-ride-booking' ), 'text', $meta['tax_rate'] ); ?>
			<?php $this->render_input( 'gratuity_rate', __( 'Gratuity', 'woo-ride-booking' ), 'text', $meta['gratuity_rate'] ); ?>
		</div>
		<?php
	}

	/**
	 * Render field helper.
	 *
	 * @param string               $key Field key.
	 * @param string               $label Label.
	 * @param string               $type Type.
	 * @param mixed                $value Value.
	 * @param array<string,string> $options Options.
	 * @return void
	 */
	private function render_input( string $key, string $label, string $type, $value, array $options = array() ): void {
		echo '<p>';
		echo '<label for="wrb_service_' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><br />';
		switch ( $type ) {
			case 'checkbox':
				printf( '<input type="checkbox" id="wrb_service_%1$s" name="wrb_service[%1$s]" value="1" %2$s />', esc_attr( $key ), checked( ! empty( $value ), true, false ) );
				break;
			case 'number':
				printf( '<input type="number" min="0" step="0.01" class="regular-text" id="wrb_service_%1$s" name="wrb_service[%1$s]" value="%2$s" />', esc_attr( $key ), esc_attr( (string) $value ) );
				break;
			case 'select':
				echo '<select id="wrb_service_' . esc_attr( $key ) . '" name="wrb_service[' . esc_attr( $key ) . ']">';
				foreach ( $options as $option_key => $option_label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $option_key ), selected( $value, $option_key, false ), esc_html( $option_label ) );
				}
				echo '</select>';
				break;
			default:
				printf( '<input type="text" class="regular-text" id="wrb_service_%1$s" name="wrb_service[%1$s]" value="%2$s" />', esc_attr( $key ), esc_attr( (string) $value ) );
		}
		echo '</p>';
	}

	/**
	 * Save service meta.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function save_service_meta( int $post_id ): void {
		if ( ! isset( $_POST['wrb_service_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wrb_service_nonce'] ) ), 'wrb_save_service' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw = isset( $_POST['wrb_service'] ) && is_array( $_POST['wrb_service'] ) ? wp_unslash( $_POST['wrb_service'] ) : array();

		$defaults = self::get_default_service_meta();
		$data     = array();
		$checkbox_fields = array( 'active', 'custom_enquiry_only', 'enquiry_show_pricing', 'urgent_booking_service', 'urgent_show_pricing', 'return_trip_enabled', 'airport_fields_enabled', 'tax_enabled', 'gratuity_enabled' );

		foreach ( $defaults as $key => $default ) {
			if ( in_array( $key, $checkbox_fields, true ) || is_bool( $default ) ) {
				$data[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
			} elseif ( is_numeric( $default ) ) {
				$data[ $key ] = isset( $raw[ $key ] ) ? (float) $raw[ $key ] : $default;
			} else {
				$data[ $key ] = isset( $raw[ $key ] ) ? sanitize_text_field( (string) $raw[ $key ] ) : $default;
			}
		}

		update_post_meta( $post_id, '_wrb_service_meta', $data );
	}

	/**
	 * Default service meta.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_service_meta(): array {
		return array(
			'active'                 => 1,
			'pricing_mode'           => 'distance',
			'base_fare'              => 50,
			'included_miles'         => 5,
			'per_mile_rate'          => 3,
			'minimum_fare'           => 50,
			'booking_lead_time'      => 4,
			'urgent_booking_service' => 0,
			'urgent_show_pricing'    => 0,
			'custom_enquiry_only'    => 0,
			'enquiry_show_pricing'   => 1,
			'return_trip_enabled'    => 1,
			'airport_fields_enabled' => 1,
			'tax_enabled'            => 1,
			'gratuity_enabled'       => 1,
			'airport_surcharge'      => 'fixed:0',
			'night_surcharge'        => 'fixed:0',
			'weekend_surcharge'      => 'fixed:0',
			'return_trip_surcharge'  => 'fixed:0',
			'extra_stop_surcharge'   => 'fixed:0',
			'toll_surcharge'         => 'fixed:0',
			'fuel_surcharge'         => 'percent:10',
			'administrative_surcharge' => 'percent:5',
			'tax_rate'               => 'percent:0',
			'gratuity_rate'          => 'percent:0',
		);
	}

	/**
	 * Get service meta.
	 *
	 * @param int $service_id Service ID.
	 * @return array<string, mixed>
	 */
	public function get_service_meta( int $service_id ): array {
		$meta = get_post_meta( $service_id, '_wrb_service_meta', true );
		return wp_parse_args( is_array( $meta ) ? $meta : array(), self::get_default_service_meta() );
	}

	/**
	 * Get active services.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_active_services(): array {
		$query = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'suppress_filters' => false,
			)
		);

		$services = array();

		foreach ( $query as $post ) {
			$meta = $this->get_service_meta( $post->ID );
			if ( empty( $meta['active'] ) ) {
				continue;
			}

			$services[] = array(
				'id'            => $post->ID,
				'slug'          => $post->post_name,
				'title'         => get_the_title( $post ),
				'description'   => wp_strip_all_tags( (string) $post->post_content ),
				'image'         => get_the_post_thumbnail_url( $post, 'medium' ) ?: '',
				'pricing_mode'  => $meta['pricing_mode'],
				'meta'          => $meta,
			);
		}

		return $services;
	}

	/**
	 * Get service by ID.
	 *
	 * @param int $service_id Service ID.
	 * @return array<string, mixed>|null
	 */
	public function get_service( int $service_id ): ?array {
		$post = get_post( $service_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		$meta = $this->get_service_meta( $service_id );
		if ( empty( $meta['active'] ) ) {
			return null;
		}

		return array(
			'id'          => $service_id,
			'slug'        => $post->post_name,
			'title'       => get_the_title( $post ),
			'description' => wp_strip_all_tags( (string) $post->post_content ),
			'image'       => get_the_post_thumbnail_url( $post, 'medium' ) ?: '',
			'meta'        => $meta,
		);
	}

	/**
	 * Get service by slug.
	 *
	 * @param string $slug Service slug.
	 * @return array<string, mixed>|null
	 */
	public function get_service_by_slug( string $slug ): ?array {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}

		$post = get_page_by_path( $slug, OBJECT, self::POST_TYPE );
		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		return $this->get_service( (int) $post->ID );
	}
}
