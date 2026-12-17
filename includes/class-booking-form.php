<?php
/**
 * Frontend shortcode renderer.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Booking_Form {
	/**
	 * Services.
	 *
	 * @var Services
	 */
	private Services $services;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 * @param Settings $settings Settings.
	 */
	public function __construct( Services $services, Settings $settings ) {
		$this->services = $services;
		$this->settings = $settings;
	}

	/**
	 * Register shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'woo_ride_booking', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Render shortcode.
	 *
	 * @return string
	 */
	public function render_shortcode(): string {
		$preselected_service_id = $this->resolve_preselected_service_id();
		$frontend_notice        = $this->resolve_frontend_notice();

		wp_enqueue_style( 'wrb-frontend' );
		wp_enqueue_script( 'wrb-frontend' );

		wp_localize_script(
			'wrb-frontend',
			'wrbBooking',
			array(
				'restUrl'       => esc_url_raw( rest_url( 'woo-ride-booking/v1' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'browserApiKey' => (string) $this->settings->get( 'browser_api_key', '' ),
				'currency'      => get_woocommerce_currency_symbol(),
				'preselectedServiceId' => $preselected_service_id,
				'i18n'          => array(
					'calculating' => __( 'Calculating route and fare...', 'woo-ride-booking' ),
					'selectVehicle' => __( 'Select a vehicle to continue.', 'woo-ride-booking' ),
					'genericError' => __( 'Something went wrong. Please try again.', 'woo-ride-booking' ),
				),
			)
		);

		$services = $this->services->get_active_services();

		ob_start();
		include WRB_PATH . 'templates/booking-form.php';
		return (string) ob_get_clean();
	}

	/**
	 * Resolve frontend redirect notice.
	 *
	 * @return array<string, string>
	 */
	private function resolve_frontend_notice(): array {
		$notice_code = isset( $_GET['wrb_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['wrb_notice'] ) ) : '';
		$notice_type = isset( $_GET['wrb_notice_type'] ) ? sanitize_text_field( wp_unslash( $_GET['wrb_notice_type'] ) ) : 'success';

		$messages = array(
			'security_error'        => __( 'Security check failed.', 'woo-ride-booking' ),
			'invalid_quote_vehicle' => __( 'Unable to submit quote request. Please select the vehicle again.', 'woo-ride-booking' ),
			'quote_missing_contact' => __( 'Name and email are required for quote requests.', 'woo-ride-booking' ),
			'non_us_location'       => __( 'Only United States pickup and drop-off addresses are allowed.', 'woo-ride-booking' ),
			'wrb_outside_service_area' => __( 'Pickup or drop-off is outside our service area. Please select addresses within the areas listed on the booking form.', 'woo-ride-booking' ),
			'wrb_service_area_unavailable' => __( 'Unable to verify service coverage. Please select addresses from the suggestions and try again, or contact us.', 'woo-ride-booking' ),
			'wrb_rate_limited' => __( 'Too many requests. Please wait a few minutes and try again.', 'woo-ride-booking' ),
			'quote_requested'       => __( 'Your quote request has been sent. We will contact you shortly.', 'woo-ride-booking' ),
		);

		return array(
			'type'    => 'error' === $notice_type ? 'error' : 'success',
			'message' => $messages[ $notice_code ] ?? '',
		);
	}

	/**
	 * Resolve service preselection from query string.
	 *
	 * Supports:
	 * - ?service=123
	 * - ?service=airport-transfers
	 *
	 * @return int
	 */
	private function resolve_preselected_service_id(): int {
		$raw_service = isset( $_GET['service'] ) ? sanitize_text_field( wp_unslash( $_GET['service'] ) ) : '';
		if ( '' === $raw_service ) {
			return 0;
		}

		if ( is_numeric( $raw_service ) ) {
			$service = $this->services->get_service( absint( $raw_service ) );
			return $service ? (int) $service['id'] : 0;
		}

		$service = $this->services->get_service_by_slug( $raw_service );
		return $service ? (int) $service['id'] : 0;
	}
}
