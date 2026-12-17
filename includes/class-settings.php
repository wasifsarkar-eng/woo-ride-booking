<?php
/**
 * Plugin settings.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Settings {
	public const OPTION_KEY = 'wrb_settings';

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_wrb_test_google_connection', array( $this, 'ajax_test_google_connection' ) );
	}

	/**
	 * Add submenu page.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Ride Booking Settings', 'woo-ride-booking' ),
			__( 'Ride Booking Settings', 'woo-ride-booking' ),
			'manage_woocommerce',
			'wrb-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register settings schema.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'wrb_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_default_settings(),
			)
		);

		$sections = array(
			'general'      => __( 'General', 'woo-ride-booking' ),
			'appearance'   => __( 'Booking Form Appearance', 'woo-ride-booking' ),
			'google_maps'  => __( 'Google Maps', 'woo-ride-booking' ),
			'pricing'      => __( 'Pricing', 'woo-ride-booking' ),
			'booking'      => __( 'Booking Rules', 'woo-ride-booking' ),
			'coverage'     => __( 'Service Areas', 'woo-ride-booking' ),
			'emails'       => __( 'Emails', 'woo-ride-booking' ),
			'availability' => __( 'Availability', 'woo-ride-booking' ),
			'advanced'     => __( 'Advanced', 'woo-ride-booking' ),
		);

		foreach ( $sections as $id => $label ) {
			add_settings_section( 'wrb_' . $id, $label, '__return_false', 'wrb-settings' );
		}

		$fields = $this->get_fields();

		foreach ( $fields as $field_id => $field ) {
			add_settings_field(
				$field_id,
				$field['label'],
				array( $this, 'render_field' ),
				'wrb-settings',
				'wrb_' . $field['section'],
				array(
					'id'    => $field_id,
					'field' => $field,
				)
			);
		}
	}

	/**
	 * Get settings field configuration.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_fields(): array {
		$fields = array(
			'restrict_service_areas' => array( 'label' => __( 'Restrict Pickup and Drop-off Areas', 'woo-ride-booking' ), 'section' => 'coverage', 'type' => 'checkbox', 'description' => __( 'Applies to all services, including urgent and custom quotes. Both endpoints must be covered. Enable Places API (New) for your server API key; verification makes additional Google requests. Disabled by default.', 'woo-ride-booking' ) ),
			'service_areas' => array( 'label' => __( 'Allowed States and Counties', 'woo-ride-booking' ), 'section' => 'coverage', 'type' => 'coverage', 'options' => Service_Areas::options(), 'description' => __( 'Choose a state, then the entire state or an individual county, and click Add Area. Uncheck an area to remove it when saving. New York City includes only its five boroughs. No checked areas blocks bookings when restrictions are enabled. County coverage requires a matching Google county component; missing or different county names are rejected.', 'woo-ride-booking' ) ),
			'browser_api_key'        => array( 'label' => __( 'Google Maps Browser API Key', 'woo-ride-booking' ), 'section' => 'google_maps', 'type' => 'text' ),
			'server_api_key'         => array( 'label' => __( 'Google Maps Server API Key', 'woo-ride-booking' ), 'section' => 'google_maps', 'type' => 'password' ),
			'currency_display'       => array( 'label' => __( 'Currency Display', 'woo-ride-booking' ), 'section' => 'general', 'type' => 'select', 'options' => array( 'symbol' => __( 'Symbol', 'woo-ride-booking' ), 'code' => __( 'Code', 'woo-ride-booking' ) ) ),
			'default_lead_time'      => array( 'label' => __( 'Default Booking Lead Time (hours)', 'woo-ride-booking' ), 'section' => 'booking', 'type' => 'number', 'step' => '1' ),
			'default_buffer_time'    => array( 'label' => __( 'Default Booking Buffer Time (minutes)', 'woo-ride-booking' ), 'section' => 'availability', 'type' => 'number', 'step' => '15' ),
			'enable_return_trips'    => array( 'label' => __( 'Enable Return Trips', 'woo-ride-booking' ), 'section' => 'booking', 'type' => 'checkbox' ),
			'enable_airport_fields'  => array( 'label' => __( 'Enable Airport Fields', 'woo-ride-booking' ), 'section' => 'booking', 'type' => 'checkbox' ),
			'enable_flight_fields'   => array( 'label' => __( 'Enable Flight Fields', 'woo-ride-booking' ), 'section' => 'booking', 'type' => 'checkbox' ),
			'enable_gratuity'        => array( 'label' => __( 'Enable Gratuity', 'woo-ride-booking' ), 'section' => 'pricing', 'type' => 'checkbox' ),
			'enable_taxes'           => array( 'label' => __( 'Enable Taxes', 'woo-ride-booking' ), 'section' => 'pricing', 'type' => 'checkbox' ),
			'enable_booking_emails'  => array( 'label' => __( 'Enable Booking Emails', 'woo-ride-booking' ), 'section' => 'emails', 'type' => 'checkbox' ),
			'booking_confirmation_page' => array( 'label' => __( 'Booking Confirmation Page', 'woo-ride-booking' ), 'section' => 'general', 'type' => 'page' ),
			'default_booking_status' => array( 'label' => __( 'Default Booking Status', 'woo-ride-booking' ), 'section' => 'booking', 'type' => 'select', 'options' => Booking_Post_Type::get_booking_status_options() ),
			'debug_logging'          => array( 'label' => __( 'Debug Logging Toggle', 'woo-ride-booking' ), 'section' => 'advanced', 'type' => 'checkbox' ),
			'quote_rate_limit'       => array( 'label' => __( 'Route Quote Limit per 10 Minutes', 'woo-ride-booking' ), 'section' => 'advanced', 'type' => 'number', 'step' => '1' ),
		);
		return array_merge( $fields, Appearance::fields() );
	}

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return array_merge( array(
			'restrict_service_areas'    => 0,
			'service_areas'             => array( 'nyc', 'NY|Westchester County', 'NJ', 'CT' ),
			'browser_api_key'           => '',
			'server_api_key'            => '',
			'currency_display'          => 'symbol',
			'default_lead_time'         => 4,
			'default_buffer_time'       => 30,
			'enable_return_trips'       => 1,
			'enable_airport_fields'     => 1,
			'enable_flight_fields'      => 1,
			'enable_gratuity'           => 1,
			'enable_taxes'              => 1,
			'enable_booking_emails'     => 1,
			'booking_confirmation_page' => 0,
			'default_booking_status'    => 'pending-payment',
			'debug_logging'             => 0,
			'quote_rate_limit'          => 20,
		), Appearance::defaults() );
	}

	/**
	 * Get setting value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		$settings = wp_parse_args( get_option( self::OPTION_KEY, array() ), self::get_default_settings() );
		return $settings[ $key ] ?? $default;
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $input ): array {
		$fields    = $this->get_fields();
		$sanitized = self::get_default_settings();

		foreach ( $fields as $key => $field ) {
			$value = $input[ $key ] ?? null;

			switch ( $field['type'] ) {
				case 'color':
					$sanitized[ $key ] = is_string( $value ) ? ( sanitize_hex_color( $value ) ?: $sanitized[ $key ] ) : $sanitized[ $key ];
					break;
				case 'coverage':
					$sanitized[ $key ] = array_values( array_intersect( array_keys( $field['options'] ), is_array( $value ) ? array_filter( $value, 'is_string' ) : array() ) );
					break;
				case 'checkbox':
					$sanitized[ $key ] = empty( $value ) ? 0 : 1;
					break;
				case 'number':
					$sanitized[ $key ] = is_numeric( $value ) ? (float) $value : 0;
					break;
				case 'page':
					$sanitized[ $key ] = absint( $value );
					break;
				case 'select':
					$options            = array_keys( $field['options'] );
					$sanitized[ $key ] = in_array( $value, $options, true ) ? $value : $sanitized[ $key ];
					break;
				default:
					$sanitized[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		return $sanitized;
	}

	/**
	 * Render field.
	 *
	 * @param array<string, mixed> $args Args.
	 * @return void
	 */
	public function render_field( array $args ): void {
		$id       = $args['id'];
		$field    = $args['field'];
		$value    = $this->get( $id );
		$name     = self::OPTION_KEY . '[' . $id . ']';
		$step     = $field['step'] ?? '1';

		switch ( $field['type'] ) {
			case 'color':
				$color = is_string( $value ) ? sanitize_hex_color( $value ) : '';
				$color = $color ?: Appearance::defaults()[ $id ];
				printf( '<input type="text" class="wrb-color-picker" name="%1$s" value="%2$s" data-default-color="%3$s" aria-label="%4$s" />', esc_attr( $name ), esc_attr( $color ), esc_attr( Appearance::defaults()[ $id ] ), esc_attr( $field['label'] ) );
				break;
			case 'coverage':
				wp_localize_script( 'wrb-admin', 'wrbCoverage', array( 'counties' => Service_Areas::counties(), 'allState' => __( 'Entire State', 'woo-ride-booking' ) ) );
				echo '<div data-coverage-picker data-field-name="' . esc_attr( $name ) . '[]">';
				echo '<p><label>' . esc_html__( 'State', 'woo-ride-booking' ) . ' <select data-coverage-state>';
				foreach ( Service_Areas::states() as $code => $label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $code ), selected( $code, 'NY', false ), esc_html( $label ) );
				}
				echo '</select></label> <label>' . esc_html__( 'County / Area', 'woo-ride-booking' ) . ' <select data-coverage-county></select></label> ';
				echo '<button type="button" class="button" data-coverage-add>' . esc_html__( 'Add Area', 'woo-ride-booking' ) . '</button> ';
				echo '<button type="button" class="button" data-coverage-nyc>' . esc_html__( 'Add New York City', 'woo-ride-booking' ) . '</button></p>';
				echo '<div data-coverage-selected aria-live="polite">';
				foreach ( (array) $value as $option ) {
					if ( isset( $field['options'][ $option ] ) ) {
						printf( '<p><label><input type="checkbox" name="%1$s[]" value="%2$s" checked /> %3$s</label></p>', esc_attr( $name ), esc_attr( $option ), esc_html( $field['options'][ $option ] ) );
					}
				}
				echo '</div></div>';
				break;
			case 'checkbox':
				printf( '<label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>', esc_attr( $name ), checked( ! empty( $value ), true, false ), esc_html__( 'Enabled', 'woo-ride-booking' ) );
				break;
			case 'number':
				printf( '<input type="number" class="small-text" step="%1$s" min="0" name="%2$s" value="%3$s" />', esc_attr( (string) $step ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			case 'select':
				echo '<select name="' . esc_attr( $name ) . '">';
				foreach ( $field['options'] as $option_value => $label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $option_value ), selected( $value, $option_value, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'page':
				wp_dropdown_pages(
					array(
						'name'             => $name,
						'selected'         => absint( $value ),
						'show_option_none' => __( 'Select a page', 'woo-ride-booking' ),
					)
				);
				break;
			case 'password':
				printf( '<input type="password" class="regular-text" autocomplete="off" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			default:
				printf( '<input type="text" class="regular-text" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( (string) $value ) );
		}
		if ( ! empty( $field['description'] ) ) {
			echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
		}
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<div class="wrap wrb-settings">
			<h1><?php esc_html_e( 'Ride Booking Settings', 'woo-ride-booking' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Google Maps: enable Maps JavaScript API and Places API (New) for the browser key, restricted to your website referrers. Enable Routes API for the server key, restricted to your server IP. Billing must be enabled. The connection test checks Routes API only; test address suggestions on the booking page separately. The route line appears after Calculate Quote.', 'woo-ride-booking' ); ?></p>
			<form action="options.php" method="post">
				<?php settings_fields( 'wrb_settings_group' ); ?>
				<?php do_settings_sections( 'wrb-settings' ); ?>
				<?php submit_button(); ?>
			</form>
			<div class="wrb-settings-tools">
				<button type="button" class="button button-secondary" id="wrb-test-google-connection" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wrb_test_google_connection' ) ); ?>">
					<?php esc_html_e( 'Test Google Maps Connection', 'woo-ride-booking' ); ?>
				</button>
				<p class="description" id="wrb-test-google-connection-result"></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Ajax Google test.
	 *
	 * @return void
	 */
	public function ajax_test_google_connection(): void {
		check_ajax_referer( 'wrb_test_google_connection', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'woo-ride-booking' ) ), 403 );
		}

		$key = (string) $this->get( 'server_api_key', '' );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Server API key is empty.', 'woo-ride-booking' ) ), 400 );
		}

		$response = wp_remote_post(
			'https://routes.googleapis.com/directions/v2:computeRoutes',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'   => 'application/json',
					'X-Goog-Api-Key' => $key,
					'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration',
				),
				'body'    => wp_json_encode(
					array(
						'origin'      => array(
							'location' => array(
								'latLng' => array(
									'latitude'  => 40.7128,
									'longitude' => -74.0060,
								),
							),
						),
						'destination' => array(
							'location' => array(
								'latLng' => array(
									'latitude'  => 40.73061,
									'longitude' => -73.935242,
								),
							),
						),
						'travelMode'  => 'DRIVE',
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 500 );
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			wp_send_json_success( array( 'message' => __( 'Google Routes API connection succeeded.', 'woo-ride-booking' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Google Routes API connection failed. Check API enablement, billing, and key restrictions.', 'woo-ride-booking' ) ), $code );
	}

	/**
	 * Write a debug log entry when logging is enabled.
	 *
	 * @param string               $message Log message.
	 * @param array<string, mixed> $context Extra context.
	 * @return void
	 */
	public function log( string $message, array $context = array() ): void {
		if ( ! $this->get( 'debug_logging', 0 ) ) {
			return;
		}

		$upload_dir = wp_upload_dir();
		$log_dir    = trailingslashit( $upload_dir['basedir'] ) . 'woo-ride-booking-logs/';
		$log_file   = $log_dir . 'debug.log';

		if ( ! file_exists( $log_dir ) ) {
			wp_mkdir_p( $log_dir );
		}

		$entry = array(
			'timestamp' => wp_date( 'c' ),
			'message'   => $message,
			'context'   => $this->sanitize_log_context( $context ),
		);

		file_put_contents( $log_file, wp_json_encode( $entry ) . PHP_EOL, FILE_APPEND | LOCK_EX );
	}

	/**
	 * Remove sensitive values from log context.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>
	 */
	private function sanitize_log_context( array $context ): array {
		$sensitive_keys = array(
			'browser_api_key',
			'server_api_key',
			'X-Goog-Api-Key',
			'key',
			'api_key',
		);

		foreach ( $context as $key => $value ) {
			if ( in_array( (string) $key, $sensitive_keys, true ) ) {
				$context[ $key ] = '[redacted]';
				continue;
			}

			if ( is_array( $value ) ) {
				$context[ $key ] = $this->sanitize_log_context( $value );
			}
		}

		return $context;
	}
}
