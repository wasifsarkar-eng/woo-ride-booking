<?php
/**
 * Booking form wrapper.
 *
 * @var array<int, array<string, mixed>> $services
 * @var array<string, string>            $frontend_notice
 */

defined( 'ABSPATH' ) || exit;

$current_url = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );
?>
<div class="wrb-booking" data-wrb-booking style="<?php echo esc_attr( \WooRideBooking\Appearance::inline_style( $this->settings ) ); ?>">
	<div class="wrb-booking__main">
		<?php if ( ! empty( $frontend_notice['message'] ) ) : ?>
			<div class="wrb-frontend-notice <?php echo 'error' === $frontend_notice['type'] ? 'is-error' : 'is-success'; ?>">
				<?php echo esc_html( $frontend_notice['message'] ); ?>
			</div>
		<?php endif; ?>
		<div class="wrb-booking__progress" aria-label="<?php esc_attr_e( 'Booking progress', 'woo-ride-booking' ); ?>">
			<span class="is-active">1. <?php esc_html_e( 'Service', 'woo-ride-booking' ); ?></span>
			<span>2. <?php esc_html_e( 'Route', 'woo-ride-booking' ); ?></span>
			<span>3. <?php esc_html_e( 'Vehicle', 'woo-ride-booking' ); ?></span>
			<span>4. <?php esc_html_e( 'Review', 'woo-ride-booking' ); ?></span>
		</div>

		<div class="wrb-booking__steps">
			<section class="wrb-step is-active" data-step="1">
				<?php include WRB_PATH . 'templates/booking-step-service.php'; ?>
			</section>
			<section class="wrb-step" data-step="2">
				<?php include WRB_PATH . 'templates/booking-step-route.php'; ?>
			</section>
			<section class="wrb-step" data-step="3">
				<?php include WRB_PATH . 'templates/booking-step-vehicles.php'; ?>
			</section>
			<section class="wrb-step" data-step="4">
				<?php include WRB_PATH . 'templates/booking-step-details.php'; ?>
			</section>
		</div>
	</div>

	<aside class="wrb-booking__summary" aria-live="polite">
		<div class="wrb-route-sidebar">
			<div class="wrb-map-frame">
				<div class="wrb-map-placeholder" data-map-placeholder>
					<span class="wrb-eyebrow"><?php esc_html_e( 'Your journey', 'woo-ride-booking' ); ?></span>
					<strong><?php esc_html_e( 'Every detail, considered.', 'woo-ride-booking' ); ?></strong>
					<p><?php esc_html_e( 'Select your pickup and destination to preview your route.', 'woo-ride-booking' ); ?></p>
				</div>
				<div class="wrb-route-map" data-route-map aria-label="<?php esc_attr_e( 'Route map', 'woo-ride-booking' ); ?>"></div>
			</div>
			<div class="wrb-route-meta">
				<p><strong><?php esc_html_e( 'From:', 'woo-ride-booking' ); ?></strong> <span data-route-from><?php esc_html_e( 'Select a pickup location', 'woo-ride-booking' ); ?></span></p>
				<p><strong><?php esc_html_e( 'To:', 'woo-ride-booking' ); ?></strong> <span data-route-to><?php esc_html_e( 'Select a drop-off location', 'woo-ride-booking' ); ?></span></p>
				<p><strong><?php esc_html_e( 'Distance:', 'woo-ride-booking' ); ?></strong> <span data-route-distance><?php esc_html_e( 'Waiting for route calculation', 'woo-ride-booking' ); ?></span></p>
				<p><strong><?php esc_html_e( 'Duration:', 'woo-ride-booking' ); ?></strong> <span data-route-duration><?php esc_html_e( 'Waiting for route calculation', 'woo-ride-booking' ); ?></span></p>
			</div>
		</div>
		<?php include WRB_PATH . 'templates/booking-summary.php'; ?>
	</aside>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-add-to-cart-form hidden>
		<input type="hidden" name="action" value="wrb_add_booking_to_cart" />
		<input type="hidden" name="quote_id" value="" data-add-to-cart-quote />
		<input type="hidden" name="vehicle_id" value="" data-add-to-cart-vehicle />
		<input type="hidden" name="redirect_to" value="<?php echo esc_url( $current_url ); ?>" />
		<?php wp_nonce_field( 'wrb_add_booking_to_cart', 'wrb_add_to_cart_nonce' ); ?>
	</form>
</div>
