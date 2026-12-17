<?php
/**
 * Booking post type.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Booking_Post_Type {
	public const POST_TYPE = 'ride_booking';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_booking_meta' ) );
	}

	/**
	 * Register post type.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Ride Bookings', 'woo-ride-booking' ),
					'singular_name' => __( 'Ride Booking', 'woo-ride-booking' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => true,
				'menu_icon'    => 'dashicons-car',
				'supports'     => array( 'title' ),
			)
		);
	}

	/**
	 * Register details box.
	 *
	 * @return void
	 */
	public function register_meta_boxes(): void {
		add_meta_box(
			'wrb_booking_details',
			__( 'Booking Details', 'woo-ride-booking' ),
			array( $this, 'render_details_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render meta box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_details_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'wrb_save_booking', 'wrb_booking_nonce' );
		$payload = get_post_meta( $post->ID, '_wrb_booking_payload', true );
		$status  = get_post_meta( $post->ID, '_wrb_booking_status', true );
		$private = get_post_meta( $post->ID, '_wrb_private_notes', true );
		$public  = get_post_meta( $post->ID, '_wrb_customer_notes', true );
		?>
		<p>
			<label for="wrb_booking_status"><strong><?php esc_html_e( 'Booking Status', 'woo-ride-booking' ); ?></strong></label><br />
			<select name="wrb_booking_status" id="wrb_booking_status">
				<?php foreach ( self::get_booking_status_options() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="wrb_private_notes"><strong><?php esc_html_e( 'Private Admin Notes', 'woo-ride-booking' ); ?></strong></label><br />
			<textarea class="widefat" rows="4" id="wrb_private_notes" name="wrb_private_notes"><?php echo esc_textarea( (string) $private ); ?></textarea>
		</p>
		<p>
			<label for="wrb_customer_notes"><strong><?php esc_html_e( 'Customer-Visible Notes', 'woo-ride-booking' ); ?></strong></label><br />
			<textarea class="widefat" rows="4" id="wrb_customer_notes" name="wrb_customer_notes"><?php echo esc_textarea( (string) $public ); ?></textarea>
		</p>
		<?php if ( is_array( $payload ) ) : ?>
			<table class="widefat striped">
				<tbody>
				<?php foreach ( $payload as $key => $value ) : ?>
					<tr>
						<th><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $key ) ) ); ?></th>
						<td><?php echo esc_html( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save booking fields.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function save_booking_meta( int $post_id ): void {
		if ( ! isset( $_POST['wrb_booking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wrb_booking_nonce'] ) ), 'wrb_save_booking' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_wrb_booking_status', sanitize_text_field( (string) wp_unslash( $_POST['wrb_booking_status'] ?? '' ) ) );
		update_post_meta( $post_id, '_wrb_private_notes', sanitize_textarea_field( (string) wp_unslash( $_POST['wrb_private_notes'] ?? '' ) ) );
		update_post_meta( $post_id, '_wrb_customer_notes', sanitize_textarea_field( (string) wp_unslash( $_POST['wrb_customer_notes'] ?? '' ) ) );
	}

	/**
	 * Status options.
	 *
	 * @return array<string, string>
	 */
	public static function get_booking_status_options(): array {
		return array(
			'quote-request'        => __( 'Quote Request', 'woo-ride-booking' ),
			'pending-payment'     => __( 'Pending Payment', 'woo-ride-booking' ),
			'paid'                => __( 'Paid', 'woo-ride-booking' ),
			'confirmed'           => __( 'Confirmed', 'woo-ride-booking' ),
			'pending-confirmation' => __( 'Confirmed Pending Review (Legacy)', 'woo-ride-booking' ),
			'assigned'            => __( 'Assigned', 'woo-ride-booking' ),
			'completed'           => __( 'Completed', 'woo-ride-booking' ),
			'cancelled'           => __( 'Cancelled', 'woo-ride-booking' ),
			'refunded'            => __( 'Refunded', 'woo-ride-booking' ),
		);
	}
}
