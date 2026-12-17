<?php
/**
 * Review and add-to-cart step.
 */

defined( 'ABSPATH' ) || exit;

$current_url = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );
?>
<h2 data-review-title><?php esc_html_e( 'Review and Continue to Checkout', 'woo-ride-booking' ); ?></h2>
<div class="wrb-review" data-review-panel></div>
<div class="wrb-quote-request" data-quote-request-panel hidden>
	<div class="wrb-quote-request__intro">
		<h3><?php esc_html_e( 'Request a Custom Quote', 'woo-ride-booking' ); ?></h3>
		<p data-quote-request-copy><?php esc_html_e( 'This vehicle requires a manual quote. Complete the form below and we will get back to you.', 'woo-ride-booking' ); ?></p>
	</div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wrb-form-grid" data-quote-request-form>
		<input type="hidden" name="action" value="wrb_submit_quote_request" />
		<input type="hidden" name="service_id" value="" data-quote-service-id />
		<input type="hidden" name="vehicle_id" value="" data-quote-vehicle-id />
		<input type="hidden" name="pickup_address" value="" data-quote-pickup-address />
		<input type="hidden" name="dropoff_address" value="" data-quote-dropoff-address />
		<input type="hidden" name="pickup_place_id" value="" data-quote-pickup-place-id />
		<input type="hidden" name="dropoff_place_id" value="" data-quote-dropoff-place-id />
		<input type="hidden" name="pickup_country" value="" data-quote-pickup-country />
		<input type="hidden" name="dropoff_country" value="" data-quote-dropoff-country />
		<input type="hidden" name="pickup_date" value="" data-quote-pickup-date />
		<input type="hidden" name="pickup_time" value="" data-quote-pickup-time />
		<input type="hidden" name="route_distance" value="" data-quote-route-distance />
		<input type="hidden" name="child_seat" value="0" data-quote-child-seat />
		<input type="hidden" name="child_seat_count" value="0" data-quote-child-seat-count />
		<input type="hidden" name="tip_option" value="none" data-quote-tip-option />
		<input type="hidden" name="tip_percentage" value="0" data-quote-tip-percentage />
		<input type="hidden" name="tip_amount" value="0" data-quote-tip-amount />
		<input type="hidden" name="redirect_to" value="<?php echo esc_url( $current_url ); ?>" />
		<div class="wrb-field">
			<span><?php esc_html_e( 'Name', 'woo-ride-booking' ); ?></span>
			<input type="text" name="customer_name" required />
		</div>
		<div class="wrb-field">
			<span><?php esc_html_e( 'Email', 'woo-ride-booking' ); ?></span>
			<input type="email" name="customer_email" required />
		</div>
		<div class="wrb-field">
			<span><?php esc_html_e( 'Phone', 'woo-ride-booking' ); ?></span>
			<input type="text" name="customer_phone" />
		</div>
		<div class="wrb-field">
			<span><?php esc_html_e( 'Passengers', 'woo-ride-booking' ); ?></span>
			<input type="number" min="1" step="1" name="passengers" value="1" data-quote-passengers />
		</div>
		<div class="wrb-field">
			<span><?php esc_html_e( 'Luggage', 'woo-ride-booking' ); ?></span>
			<input type="number" min="0" step="1" name="luggage" value="0" data-quote-luggage />
		</div>
		<div class="wrb-field wrb-full">
			<span><?php esc_html_e( 'Special Services', 'woo-ride-booking' ); ?></span>
			<textarea name="special_services" rows="3" placeholder="<?php esc_attr_e( 'Child seats, accessibility needs, extra stops, meet-and-greet, or other special requests.', 'woo-ride-booking' ); ?>"></textarea>
		</div>
		<div class="wrb-field wrb-full">
			<span><?php esc_html_e( 'Additional Notes', 'woo-ride-booking' ); ?></span>
			<textarea name="notes" rows="4" placeholder="<?php esc_attr_e( 'Share anything else we should know about this trip.', 'woo-ride-booking' ); ?>"></textarea>
		</div>
		<div class="wrb-step__actions wrb-full">
			<button type="submit" class="button button-primary" data-quote-submit><?php esc_html_e( 'Send Quote Request', 'woo-ride-booking' ); ?></button>
		</div>
		<?php wp_nonce_field( 'wrb_submit_quote_request', 'wrb_quote_request_nonce' ); ?>
	</form>
</div>
<div class="wrb-step__actions">
	<button type="button" class="button" data-prev-step><?php esc_html_e( 'Previous', 'woo-ride-booking' ); ?></button>
	<button type="button" class="button button-primary" data-add-booking><?php esc_html_e( 'Continue to Checkout', 'woo-ride-booking' ); ?></button>
</div>
