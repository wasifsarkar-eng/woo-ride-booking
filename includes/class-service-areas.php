<?php
/**
 * Service coverage checks using server-verified Google Places data.
 *
 * @package WooRideBooking
 */
namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Service_Areas {
	private Settings $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	public static function options(): array {
		$options = array( 'nyc' => __( 'New York City (five boroughs)', 'woo-ride-booking' ) );
		foreach ( self::states() as $code => $name ) {
			$options[ $code ] = $name . ' (' . __( 'entire state', 'woo-ride-booking' ) . ')';
			foreach ( self::counties()[ $code ] ?? array() as $county ) {
				$options[ $code . '|' . $county ] = $county . ', ' . $code;
			}
		}
		return $options;
	}

	public static function states(): array {
		return array( 'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma', 'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming' );
	}

	public static function counties(): array {
		static $counties;
		if ( null === $counties ) {
			$file = dirname( __DIR__ ) . '/data/us-counties-2024.json';
			$counties = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
			$counties = is_array( $counties ) ? $counties : array();
		}
		return $counties;
	}

	public function enabled(): bool {
		return ! empty( $this->settings->get( 'restrict_service_areas', 0 ) );
	}

	public function rules(): array {
		$options = self::options();
		$rules = array();
		foreach ( (array) $this->settings->get( 'service_areas', array() ) as $area ) {
			if ( 'nyc' === $area ) {
				$rules = array_merge( $rules, array( 'NY|New York County', 'NY|Kings County', 'NY|Queens County', 'NY|Bronx County', 'NY|Richmond County' ) );
			} elseif ( isset( $options[ $area ] ) ) {
				$rules[] = $area;
			}
		}
		return array_values( array_unique( $rules ) );
	}

	public function description(): string {
		$labels = array_intersect_key( self::options(), array_flip( (array) $this->settings->get( 'service_areas', array() ) ) );
		return implode( ', ', $labels );
	}

	/** Match exact US state/county components, never substrings in a typed address. */
	public static function matches( array $components, array $rules ): bool {
		$parts = array();
		foreach ( $components as $component ) {
			foreach ( $component['types'] ?? array() as $type ) {
				$parts[ $type ] = $component;
			}
		}
		if ( 'US' !== ( $parts['country']['shortText'] ?? '' ) ) {
			return false;
		}
		$state = strtoupper( $parts['administrative_area_level_1']['shortText'] ?? '' );
		$county = strtolower( trim( $parts['administrative_area_level_2']['longText'] ?? '' ) );
		foreach ( $rules as $rule ) {
			$rule_parts = array_map( 'trim', explode( '|', $rule ) );
			if ( $state !== strtoupper( $rule_parts[0] ) || '' === $state ) {
				continue;
			}
			if ( 1 === count( $rule_parts ) || ( 2 === count( $rule_parts ) && '' !== $county && strtolower( $rule_parts[1] ) === $county ) ) {
				return true;
			}
		}
		return false;
	}

	/** Returns canonical endpoints when enabled, an empty array when disabled, or an error. */
	public function validate_locations( string $pickup_id, string $dropoff_id ) {
		if ( ! $this->enabled() ) {
			return array();
		}
		$rules = $this->rules();
		if ( ! $rules ) {
			return new \WP_Error( 'wrb_service_area_unavailable', __( 'Service coverage is not configured. Please contact us to book.', 'woo-ride-booking' ), array( 'status' => 503 ) );
		}
		$locations = array();
		foreach ( array( 'pickup' => $pickup_id, 'dropoff' => $dropoff_id ) as $endpoint => $place_id ) {
			$place = $this->get_place( $place_id );
			if ( is_wp_error( $place ) ) {
				return $place;
			}
			if ( ! self::matches( $place['addressComponents'], $rules ) ) {
				return new \WP_Error(
					'wrb_outside_service_area',
					sprintf( __( '%1$s is outside our service area. Both pickup and drop-off must be within: %2$s.', 'woo-ride-booking' ), 'pickup' === $endpoint ? __( 'Pickup', 'woo-ride-booking' ) : __( 'Drop-off', 'woo-ride-booking' ), $this->description() ),
					array( 'status' => 400 )
				);
			}
			$locations[ $endpoint ] = array(
				'address' => $place['formattedAddress'],
				'lat' => (float) $place['location']['latitude'],
				'lng' => (float) $place['location']['longitude'],
			);
		}
		return $locations;
	}

	private function get_place( string $place_id ) {
		$error = new \WP_Error( 'wrb_service_area_unavailable', __( 'Unable to verify service coverage. Please select both addresses from the suggestions and try again, or contact us.', 'woo-ride-booking' ), array( 'status' => 503 ) );
		$key = (string) $this->settings->get( 'server_api_key', '' );
		if ( '' === $key || ! preg_match( '/^[A-Za-z0-9_-]{1,255}$/D', $place_id ) ) {
			return $error;
		}
		$response = wp_remote_get( 'https://places.googleapis.com/v1/places/' . rawurlencode( $place_id ) . '?languageCode=en', array(
			'timeout' => 15,
			'headers' => array( 'X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => 'addressComponents,location,formattedAddress' ),
		) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $error;
		}
		$place = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $place['addressComponents'] ) || ! is_array( $place['addressComponents'] ) || empty( $place['formattedAddress'] ) || ! isset( $place['location']['latitude'], $place['location']['longitude'] ) ) {
			return $error;
		}
		return $place;
	}
}
