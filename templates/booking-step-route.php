<?php
/**
 * Route step.
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Route and Schedule', 'woo-ride-booking' ); ?></h2>
<?php $coverage = new \WooRideBooking\Service_Areas( $this->settings ); ?>
<?php if ( $coverage->enabled() ) : ?>
	<p class="wrb-step__intro"><?php echo esc_html( sprintf( __( 'Pickup and drop-off must both be within our service areas: %s.', 'woo-ride-booking' ), $coverage->description() ) ); ?></p>
<?php endif; ?>
<div class="wrb-form-grid">
	<label class="wrb-field">
		<span><?php esc_html_e( 'Pickup Location', 'woo-ride-booking' ); ?></span>
		<input type="text" data-field="pickup_address" autocomplete="off" />
	</label>
	<label class="wrb-field">
		<span><?php esc_html_e( 'Drop-off Location', 'woo-ride-booking' ); ?></span>
		<input type="text" data-field="dropoff_address" autocomplete="off" />
	</label>
	<input type="hidden" data-field="pickup_place_id" />
	<input type="hidden" data-field="dropoff_place_id" />
	<input type="hidden" data-field="pickup_country" />
	<input type="hidden" data-field="dropoff_country" />
	<input type="hidden" data-field="pickup_lat" />
	<input type="hidden" data-field="pickup_lng" />
	<input type="hidden" data-field="dropoff_lat" />
	<input type="hidden" data-field="dropoff_lng" />
	<label class="wrb-field wrb-picker-field" data-picker-field>
		<span><?php esc_html_e( 'Pickup Date', 'woo-ride-booking' ); ?></span>
		<span class="wrb-picker-shell">
			<input type="date" data-field="pickup_date" />
			<span class="wrb-picker-meta">
				<span class="wrb-picker-badge"><?php esc_html_e( 'Date', 'woo-ride-booking' ); ?></span>
				<span class="wrb-picker-icon" aria-hidden="true">DT</span>
			</span>
		</span>
	</label>
	<label class="wrb-field wrb-picker-field" data-picker-field>
		<span><?php esc_html_e( 'Pickup Time', 'woo-ride-booking' ); ?></span>
		<span class="wrb-picker-shell">
			<input type="time" data-field="pickup_time" />
			<span class="wrb-picker-meta">
				<span class="wrb-picker-badge"><?php esc_html_e( 'Time', 'woo-ride-booking' ); ?></span>
				<span class="wrb-picker-icon" aria-hidden="true">TM</span>
			</span>
		</span>
	</label>
	<label class="wrb-field wrb-toggle wrb-full" data-return-trip-toggle hidden>
		<input type="checkbox" data-field="return_trip" />
		<span><?php esc_html_e( 'Return Trip', 'woo-ride-booking' ); ?></span>
	</label>
	<label class="wrb-field wrb-picker-field" data-return-trip-field data-picker-field hidden>
		<span><?php esc_html_e( 'Return Pickup Date', 'woo-ride-booking' ); ?></span>
		<span class="wrb-picker-shell">
			<input type="date" data-field="return_date" disabled />
			<span class="wrb-picker-meta">
				<span class="wrb-picker-badge"><?php esc_html_e( 'Date', 'woo-ride-booking' ); ?></span>
				<span class="wrb-picker-icon" aria-hidden="true">DT</span>
			</span>
		</span>
	</label>
	<label class="wrb-field wrb-picker-field" data-return-trip-field data-picker-field hidden>
		<span><?php esc_html_e( 'Return Pickup Time', 'woo-ride-booking' ); ?></span>
		<span class="wrb-picker-shell">
			<input type="time" data-field="return_time" disabled />
			<span class="wrb-picker-meta">
				<span class="wrb-picker-badge"><?php esc_html_e( 'Time', 'woo-ride-booking' ); ?></span>
				<span class="wrb-picker-icon" aria-hidden="true">TM</span>
			</span>
		</span>
	</label>
	<label class="wrb-field">
		<span><?php esc_html_e( 'Passenger Count', 'woo-ride-booking' ); ?></span>
		<input type="number" data-field="passengers" min="1" value="1" />
	</label>
	<label class="wrb-field">
		<span><?php esc_html_e( 'Luggage Count', 'woo-ride-booking' ); ?></span>
		<input type="number" data-field="luggage" min="0" value="0" />
	</label>
	<label class="wrb-field wrb-toggle">
		<input type="checkbox" data-field="child_seat" />
		<span><?php esc_html_e( 'Add Child Seat', 'woo-ride-booking' ); ?></span>
	</label>
	<label class="wrb-field" data-child-seat-count hidden>
		<span><?php esc_html_e( 'How Many Child Seats?', 'woo-ride-booking' ); ?></span>
		<input type="number" data-field="child_seat_count" min="1" value="1" disabled />
	</label>
	<label class="wrb-field">
		<span><?php esc_html_e( 'Tip Option', 'woo-ride-booking' ); ?></span>
		<select data-field="tip_option">
			<option value="none"><?php esc_html_e( 'None', 'woo-ride-booking' ); ?></option>
			<option value="15">15%</option>
			<option value="18">18%</option>
			<option value="20">20%</option>
			<option value="custom"><?php esc_html_e( 'Custom amount', 'woo-ride-booking' ); ?></option>
		</select>
	</label>
	<label class="wrb-field" data-tip-custom hidden>
		<span><?php esc_html_e( 'Custom Tip Amount', 'woo-ride-booking' ); ?></span>
		<input type="number" data-field="tip_amount" min="0" step="0.01" value="0" disabled />
	</label>
	<input type="hidden" data-field="tip_percentage" value="0" />
	<label class="wrb-field" data-airport-field hidden>
		<span><?php esc_html_e( 'Flight Number', 'woo-ride-booking' ); ?></span>
		<input type="text" data-field="flight_number" disabled />
	</label>
	<label class="wrb-field" data-airport-field hidden>
		<span><?php esc_html_e( 'Airline', 'woo-ride-booking' ); ?></span>
		<input type="text" data-field="airline" disabled />
	</label>
	<label class="wrb-field wrb-toggle" data-airport-field hidden>
		<input type="checkbox" data-field="airport_related" disabled />
		<span><?php esc_html_e( 'Airport Pickup or Drop-off', 'woo-ride-booking' ); ?></span>
	</label>
	<label class="wrb-field wrb-full">
		<span><?php esc_html_e( 'Pickup Notes', 'woo-ride-booking' ); ?></span>
		<textarea data-field="pickup_notes" rows="3"></textarea>
	</label>
	<label class="wrb-field wrb-full">
		<span><?php esc_html_e( 'Special Instructions', 'woo-ride-booking' ); ?></span>
		<textarea data-field="special_instructions" rows="3"></textarea>
	</label>
</div>
<div class="wrb-route-summary" data-route-summary></div>
<p class="wrb-feedback" data-feedback></p>
<div class="wrb-step__actions">
	<button type="button" class="button" data-prev-step><?php esc_html_e( 'Previous', 'woo-ride-booking' ); ?></button>
	<button type="button" class="button button-primary" data-calculate-quote><?php esc_html_e( 'Calculate Quote', 'woo-ride-booking' ); ?></button>
</div>
