<?php
/**
 * Service selection step.
 *
 * @var array<int, array<string, mixed>> $services
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Choose a Service', 'woo-ride-booking' ); ?></h2>
<p class="wrb-step__intro"><?php esc_html_e( 'Select the ride type that matches this booking.', 'woo-ride-booking' ); ?></p>
<div class="wrb-service-grid" role="list">
	<?php foreach ( $services as $service ) : ?>
		<button type="button" class="wrb-service-card" role="listitem" data-service-card data-service-id="<?php echo esc_attr( (string) $service['id'] ); ?>" data-service-slug="<?php echo esc_attr( (string) $service['slug'] ); ?>" data-service-title="<?php echo esc_attr( $service['title'] ); ?>" data-airport-fields-enabled="<?php echo esc_attr( empty( $service['meta']['airport_fields_enabled'] ) ? '0' : '1' ); ?>" data-return-trip-enabled="<?php echo esc_attr( empty( $service['meta']['return_trip_enabled'] ) ? '0' : '1' ); ?>" data-urgent-booking-service="<?php echo esc_attr( empty( $service['meta']['urgent_booking_service'] ) ? '0' : '1' ); ?>" data-urgent-show-pricing="<?php echo esc_attr( empty( $service['meta']['urgent_show_pricing'] ) ? '0' : '1' ); ?>" data-enquiry-show-pricing="<?php echo esc_attr( empty( $service['meta']['enquiry_show_pricing'] ) ? '0' : '1' ); ?>" data-custom-enquiry-only="<?php echo esc_attr( empty( $service['meta']['custom_enquiry_only'] ) ? '0' : '1' ); ?>">
			<?php if ( ! empty( $service['image'] ) ) : ?>
				<img src="<?php echo esc_url( $service['image'] ); ?>" alt="" />
			<?php endif; ?>
			<strong><?php echo esc_html( $service['title'] ); ?></strong>
			<span><?php echo esc_html( $service['description'] ); ?></span>
		</button>
	<?php endforeach; ?>
</div>
<div class="wrb-step__actions">
</div>
