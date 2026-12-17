<?php
/**
 * Server-side fare calculator.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Fare_Calculator {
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
	 * Vehicles.
	 *
	 * @var Vehicle_Product_Fields
	 */
	private Vehicle_Product_Fields $vehicle_fields;

	/**
	 * Constructor.
	 *
	 * @param Settings               $settings Settings.
	 * @param Services               $services Services.
	 * @param Vehicle_Product_Fields $vehicle_fields Vehicle helper.
	 */
	public function __construct( Settings $settings, Services $services, Vehicle_Product_Fields $vehicle_fields ) {
		$this->settings       = $settings;
		$this->services       = $services;
		$this->vehicle_fields = $vehicle_fields;
	}

	/**
	 * Build quote for a service and vehicle set.
	 *
	 * @param int                  $service_id Service ID.
	 * @param array<string, mixed> $route Route data.
	 * @param array<string, mixed> $details Booking details.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function build_quote( int $service_id, array $route, array $details ) {
		$service = $this->services->get_service( $service_id );
		if ( ! $service ) {
			return new \WP_Error( 'wrb_invalid_service', __( 'Selected service is invalid.', 'woo-ride-booking' ) );
		}

		$service_meta = $service['meta'];
		if ( ! in_array( $service_meta['pricing_mode'], array( 'distance', 'flat' ), true ) ) {
			return new \WP_Error( 'wrb_unsupported_pricing_mode', __( 'Only distance-based and flat-rate pricing are supported in this version.', 'woo-ride-booking' ) );
		}

		$vehicles = $this->vehicle_fields->get_eligible_vehicles(
			$service_id,
			(int) $details['passengers'],
			(int) $details['luggage'],
			array(
				'pickup_datetime'       => $details['pickup_datetime'],
				'route_duration_minutes' => $route['duration_minutes'],
				'buffer_minutes'        => (int) $this->settings->get( 'default_buffer_time', 30 ),
			)
		);

		$vehicle_quotes = array();
		foreach ( $vehicles as $vehicle ) {
			$vehicle_quotes[] = $this->calculate_vehicle_fare( $service, $vehicle, $route, $details );
		}

		return array(
			'service'       => $service,
			'route'         => $route,
			'details'       => $details,
			'vehicles'      => $vehicle_quotes,
			'generated_at'  => time(),
			'buffer_minutes' => (int) $this->settings->get( 'default_buffer_time', 30 ),
		);
	}

	/**
	 * Recalculate fare for a specific booking vehicle.
	 *
	 * @param int                  $service_id Service ID.
	 * @param int                  $vehicle_id Vehicle product ID.
	 * @param array<string, mixed> $route Route data.
	 * @param array<string, mixed> $details Booking details.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function calculate_booking_fare( int $service_id, int $vehicle_id, array $route, array $details ) {
		$service = $this->services->get_service( $service_id );
		if ( ! $service ) {
			return new \WP_Error( 'wrb_invalid_service', __( 'Selected service is invalid.', 'woo-ride-booking' ) );
		}

		if ( ! in_array( $service['meta']['pricing_mode'], array( 'distance', 'flat' ), true ) ) {
			return new \WP_Error( 'wrb_unsupported_pricing_mode', __( 'Only distance-based and flat-rate pricing are supported in this version.', 'woo-ride-booking' ) );
		}

		$vehicle = $this->vehicle_fields->get_vehicle_by_id(
			$vehicle_id,
			$service_id,
			(int) $details['passengers'],
			(int) $details['luggage'],
			array(
				'pickup_datetime'        => $details['pickup_datetime'],
				'route_duration_minutes' => $route['duration_minutes'],
				'buffer_minutes'         => (int) $this->settings->get( 'default_buffer_time', 30 ),
				'exclude_booking_id'     => isset( $details['exclude_booking_id'] ) ? (int) $details['exclude_booking_id'] : 0,
			)
		);

		if ( is_wp_error( $vehicle ) ) {
			return $vehicle;
		}

		return $this->calculate_vehicle_fare( $service, $vehicle, $route, $details );
	}

	/**
	 * Calculate fare for a specific vehicle.
	 *
	 * @param array<string, mixed> $service Service.
	 * @param array<string, mixed> $vehicle Vehicle.
	 * @param array<string, mixed> $route Route data.
	 * @param array<string, mixed> $details Details.
	 * @return array<string, mixed>
	 */
	public function calculate_vehicle_fare( array $service, array $vehicle, array $route, array $details ): array {
		$meta            = $service['meta'];
		$pricing_mode    = isset( $meta['pricing_mode'] ) ? (string) $meta['pricing_mode'] : 'distance';
		$included_miles  = 'distance' === $pricing_mode ? (float) $meta['included_miles'] : 0.0;
		$route_miles     = (float) $route['distance_miles'];
		$billable_miles  = 'distance' === $pricing_mode ? max( 0, $route_miles - $included_miles ) : 0.0;
		$per_mile_rate   = 'distance' === $pricing_mode && isset( $vehicle['per_mile_rate'] ) && null !== $vehicle['per_mile_rate'] ? (float) $vehicle['per_mile_rate'] : (float) $meta['per_mile_rate'];
		$distance_charge = 'distance' === $pricing_mode ? $billable_miles * $per_mile_rate : 0.0;
		$base_fare       = isset( $vehicle['base_fare'] ) && null !== $vehicle['base_fare'] ? (float) $vehicle['base_fare'] : (float) $meta['base_fare'];
		$vehicle_adjustment = 0.0;
		$subtotal_before_surcharges = $base_fare + $distance_charge;
		$surcharges                 = $this->calculate_surcharges( $meta, $details, $subtotal_before_surcharges );
		$subtotal                   = $subtotal_before_surcharges + array_sum( wp_list_pluck( $surcharges, 'amount' ) );
		$final_fare                 = max( $subtotal, (float) $meta['minimum_fare'] );

		return array(
			'vehicle'           => $vehicle,
			'pricing'           => array(
				'pricing_mode'      => $pricing_mode,
				'base_fare'         => $this->round_currency( $base_fare ),
				'included_miles'    => $included_miles,
				'route_miles'       => $route_miles,
				'billable_miles'    => round( $billable_miles, 2 ),
				'per_mile_rate'     => $this->round_currency( $per_mile_rate ),
				'distance_charge'   => $this->round_currency( $distance_charge ),
				'subtotal_before_surcharges' => $this->round_currency( $subtotal_before_surcharges ),
				'vehicle_adjustment' => $this->round_currency( $vehicle_adjustment ),
				'minimum_fare'      => $this->round_currency( (float) $meta['minimum_fare'] ),
				'surcharges'        => $surcharges,
				'subtotal'          => $this->round_currency( $subtotal ),
				'final_fare'        => $this->round_currency( $final_fare ),
			),
		);
	}

	/**
	 * Calculate surcharge amounts.
	 *
	 * @param array<string, mixed> $service_meta Service meta.
	 * @param array<string, mixed> $details Booking details.
	 * @param float                $base_amount Base amount.
	 * @return array<string, array<string, mixed>>
	 */
	private function calculate_surcharges( array $service_meta, array $details, float $base_amount ): array {
		$map = array(
			'airport_fee'     => array( 'config' => 'airport_surcharge', 'enabled' => ! empty( $details['airport_related'] ) ),
			'night_fee'       => array( 'config' => 'night_surcharge', 'enabled' => $this->is_night_pickup( (string) $details['pickup_datetime'] ) ),
			'weekend_fee'     => array( 'config' => 'weekend_surcharge', 'enabled' => $this->is_weekend_pickup( (string) $details['pickup_datetime'] ) ),
			'return_trip_fee' => array( 'config' => 'return_trip_surcharge', 'enabled' => ! empty( $details['return_trip'] ) ),
			'extra_stop_fee'  => array( 'config' => 'extra_stop_surcharge', 'enabled' => ! empty( $details['extra_stop'] ) ),
			'toll_fee'        => array( 'config' => 'toll_surcharge', 'enabled' => ! empty( $details['toll_fee'] ) ),
			'fuel_surcharge'  => array( 'config' => 'fuel_surcharge', 'enabled' => true ),
			'administrative_fee' => array( 'config' => 'administrative_surcharge', 'enabled' => true ),
		);

		$surcharges = array();
		foreach ( $map as $label => $rule ) {
			$surcharges[ $label ] = array(
				'type'   => 'fixed',
				'value'  => 0,
				'amount' => 0,
			);

			if ( empty( $rule['enabled'] ) ) {
				continue;
			}

			$parsed = $this->parse_pricing_modifier( (string) $service_meta[ $rule['config'] ] );
			$amount = 'percent' === $parsed['type'] ? ( $base_amount * ( $parsed['value'] / 100 ) ) : $parsed['value'];

			$surcharges[ $label ] = array(
				'type'   => $parsed['type'],
				'value'  => $parsed['value'],
				'amount' => $this->round_currency( $amount ),
			);
		}

		$tax = empty( $service_meta['tax_enabled'] ) ? array( 'type' => 'percent', 'value' => 0, 'amount' => 0 ) : $this->calculate_modifier_amount( (string) $service_meta['tax_rate'], $base_amount );
		$gratuity = ! empty( $service_meta['gratuity_enabled'] )
			? $this->calculate_modifier_amount( (string) $service_meta['gratuity_rate'], $base_amount )
			: array( 'type' => 'percent', 'value' => 0, 'amount' => 0 );
		$tip = $this->should_apply_customer_tip( $details )
			? $this->calculate_tip_amount( $details, $base_amount )
			: array( 'type' => 'percent', 'value' => 0, 'amount' => 0 );

		$surcharges['tax']      = $tax;
		$surcharges['gratuity'] = $gratuity;
		$surcharges['tip']      = $tip;

		return $surcharges;
	}

	/**
	 * Calculate modifier.
	 *
	 * @param string $raw Raw config.
	 * @param float  $base_amount Base amount.
	 * @return array<string, mixed>
	 */
	private function calculate_modifier_amount( string $raw, float $base_amount ): array {
		$parsed = $this->parse_pricing_modifier( $raw );
		$amount = 'percent' === $parsed['type'] ? ( $base_amount * ( $parsed['value'] / 100 ) ) : $parsed['value'];

		return array(
			'type'   => $parsed['type'],
			'value'  => $parsed['value'],
			'amount' => $this->round_currency( $amount ),
		);
	}

	/**
	 * Calculate customer-selected tip.
	 *
	 * @param array<string, mixed> $details Booking details.
	 * @param float                $base_amount Base amount.
	 * @return array<string, mixed>
	 */
	private function calculate_tip_amount( array $details, float $base_amount ): array {
		$tip_option = isset( $details['tip_option'] ) ? (string) $details['tip_option'] : '';
		if ( 'none' === $tip_option ) {
			return array(
				'type'   => 'fixed',
				'value'  => 0,
				'amount' => 0,
			);
		}

		$custom_amount = isset( $details['tip_amount'] ) ? max( 0, (float) $details['tip_amount'] ) : 0;
		if ( $custom_amount > 0 ) {
			return array(
				'type'   => 'fixed',
				'value'  => $custom_amount,
				'amount' => $this->round_currency( $custom_amount ),
			);
		}

		$selected_percentage = isset( $details['tip_percentage'] ) ? max( 0, min( 100, (float) $details['tip_percentage'] ) ) : 0;
		if ( $selected_percentage > 0 ) {
			return array(
				'type'   => 'percent',
				'value'  => $selected_percentage,
				'amount' => $this->round_currency( $base_amount * ( $selected_percentage / 100 ) ),
			);
		}

		return array(
			'type'   => 'fixed',
			'value'  => 0,
			'amount' => 0,
		);
	}

	/**
	 * Determine whether the customer explicitly selected a tip in the booking form.
	 *
	 * @param array<string, mixed> $details Booking details.
	 * @return bool
	 */
	private function should_apply_customer_tip( array $details ): bool {
		$tip_option = isset( $details['tip_option'] ) ? (string) $details['tip_option'] : '';
		$tip_amount = isset( $details['tip_amount'] ) ? max( 0, (float) $details['tip_amount'] ) : 0.0;
		$tip_percentage = isset( $details['tip_percentage'] ) ? max( 0, min( 100, (float) $details['tip_percentage'] ) ) : 0.0;

		if ( 'custom' === $tip_option && $tip_amount > 0 ) {
			return true;
		}

		return 'none' !== $tip_option && $tip_percentage > 0;
	}

	/**
	 * Parse fixed:10 or percent:15 config values.
	 *
	 * @param string $raw Raw modifier.
	 * @return array<string, mixed>
	 */
	private function parse_pricing_modifier( string $raw ): array {
		$parts = array_map( 'trim', explode( ':', $raw ) );
		if ( 2 !== count( $parts ) ) {
			return array( 'type' => 'fixed', 'value' => 0 );
		}

		return array(
			'type'  => 'percent' === $parts[0] ? 'percent' : 'fixed',
			'value' => (float) $parts[1],
		);
	}

	/**
	 * Currency rounding helper.
	 *
	 * @param float $amount Amount.
	 * @return float
	 */
	public function round_currency( float $amount ): float {
		return (float) wc_format_decimal( $amount, wc_get_price_decimals() );
	}

	/**
	 * Night surcharge window.
	 *
	 * @param string $pickup_datetime Pickup datetime.
	 * @return bool
	 */
	private function is_night_pickup( string $pickup_datetime ): bool {
		$datetime = $this->build_site_datetime( $pickup_datetime );
		if ( ! $datetime ) {
			return false;
		}

		$minutes_since_midnight = ( (int) $datetime->format( 'G' ) * 60 ) + (int) $datetime->format( 'i' );
		return $minutes_since_midnight >= 0 && $minutes_since_midnight < 360;
	}

	/**
	 * Weekend pickup.
	 *
	 * @param string $pickup_datetime Pickup datetime.
	 * @return bool
	 */
	private function is_weekend_pickup( string $pickup_datetime ): bool {
		$datetime = $this->build_site_datetime( $pickup_datetime );
		if ( ! $datetime ) {
			return false;
		}

		$day = (int) $datetime->format( 'N' );
		return $day >= 6;
	}

	/**
	 * Build localized site datetime object.
	 *
	 * @param string $pickup_datetime Datetime string.
	 * @return \DateTimeImmutable|null
	 */
	private function build_site_datetime( string $pickup_datetime ): ?\DateTimeImmutable {
		if ( '' === $pickup_datetime ) {
			return null;
		}

		$datetime = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $pickup_datetime, wp_timezone() );
		if ( false === $datetime ) {
			return null;
		}

		return $datetime;
	}
}
