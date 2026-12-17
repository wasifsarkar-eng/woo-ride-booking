<?php
/**
 * Google Routes API integration.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Google_Routes {
	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Calculate route via Google Routes API.
	 *
	 * @param array<string, mixed> $origin Origin data.
	 * @param array<string, mixed> $destination Destination data.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function calculate_route( array $origin, array $destination ) {
		$api_key = (string) $this->settings->get( 'server_api_key', '' );
		if ( '' === $api_key ) {
			return new \WP_Error( 'wrb_missing_routes_key', __( 'Google Routes API key is not configured.', 'woo-ride-booking' ) );
		}

		$response = wp_remote_post(
			'https://routes.googleapis.com/directions/v2:computeRoutes',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => $api_key,
					'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration,routes.staticDuration,routes.polyline.encodedPolyline',
				),
				'body'    => wp_json_encode(
					array(
						'origin'          => $this->build_location_payload( $origin ),
						'destination'     => $this->build_location_payload( $destination ),
						'travelMode'      => 'DRIVE',
						'routingPreference' => 'TRAFFIC_AWARE',
						'computeAlternativeRoutes' => false,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || empty( $body['routes'][0] ) ) {
			return new \WP_Error( 'wrb_route_failed', __( 'Unable to calculate the route for these locations.', 'woo-ride-booking' ) );
		}

		$route             = $body['routes'][0];
		$distance_meters   = isset( $route['distanceMeters'] ) ? (float) $route['distanceMeters'] : 0;
		$distance_miles    = $distance_meters / 1609.344;
		$duration_seconds  = $this->parse_duration_seconds( $route['duration'] ?? '0s' );
		$static_seconds    = $this->parse_duration_seconds( $route['staticDuration'] ?? '0s' );

		return array(
			'encoded_polyline'        => (string) ( $route['polyline']['encodedPolyline'] ?? '' ),
			'distance_meters'         => $distance_meters,
			'distance_miles'          => round( $distance_miles, 2 ),
			'duration_seconds'        => $duration_seconds,
			'duration_minutes'        => (int) ceil( $duration_seconds / 60 ),
			'duration_text'           => human_time_diff( 0, $duration_seconds ),
			'duration_in_traffic'     => $duration_seconds,
			'duration_in_traffic_text' => human_time_diff( 0, $duration_seconds ),
			'static_duration_seconds' => $static_seconds,
		);
	}

	/**
	 * Build location payload.
	 *
	 * @param array<string, mixed> $location Location.
	 * @return array<string, mixed>
	 */
	private function build_location_payload( array $location ): array {
		return array(
			'location' => array(
				'latLng' => array(
					'latitude'  => (float) $location['lat'],
					'longitude' => (float) $location['lng'],
				),
			),
		);
	}

	/**
	 * Parse duration string.
	 *
	 * @param string $value Duration string.
	 * @return int
	 */
	private function parse_duration_seconds( string $value ): int {
		return (int) round( (float) str_replace( 's', '', $value ) );
	}
}
