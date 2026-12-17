<?php
/**
 * Quote summary panel.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrb-summary-card" data-summary-card hidden>
	<h3><?php esc_html_e( 'Booking Summary', 'woo-ride-booking' ); ?></h3>
	<button type="button" class="wrb-summary-toggle" data-summary-toggle hidden>
		<?php esc_html_e( 'Show Price Breakdown', 'woo-ride-booking' ); ?>
	</button>
	<div data-summary-content hidden>
		<p><?php esc_html_e( 'Select a service and calculate the route to see your live fare.', 'woo-ride-booking' ); ?></p>
	</div>
</div>
