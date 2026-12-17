<?php
/**
 * Booking emails.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Emails {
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
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'send_customer_received_email' ), 30, 3 );
		add_action( 'woocommerce_payment_complete', array( $this, 'send_admin_payment_received_email' ) );
		add_action( 'save_post_' . Booking_Post_Type::POST_TYPE, array( $this, 'send_status_change_emails' ), 20, 3 );
	}

	/**
	 * Send vehicle quote request email.
	 *
	 * @param array<string, mixed> $request Quote request payload.
	 * @return void
	 */
	public function send_quote_request_email( array $request ): void {
		if ( ! $this->settings->get( 'enable_booking_emails', 1 ) ) {
			return;
		}

		$admin_recipient = $this->get_admin_recipient();
		$admin_subject   = sprintf(
			/* translators: 1: service title, 2: vehicle name. */
			__( 'New Quote Request: %1$s | %2$s', 'woo-ride-booking' ),
			(string) ( $request['service_title'] ?? __( 'Ride Service', 'woo-ride-booking' ) ),
			(string) ( $request['vehicle_name'] ?? __( 'Vehicle', 'woo-ride-booking' ) )
		);
		$admin_body      = $this->build_quote_request_email(
			__( 'New Quote Request', 'woo-ride-booking' ),
			__( 'A customer submitted a new quote request. Review the trip details below and follow up promptly.', 'woo-ride-booking' ),
			$request,
			true
		);

		$this->dispatch_email(
			$admin_recipient,
			$admin_subject,
			$admin_body,
			$this->build_reply_to_headers( (string) ( $request['customer_email'] ?? '' ), (string) ( $request['customer_name'] ?? '' ) ),
			array(
				'type'      => 'quote_request_admin',
				'recipient' => $admin_recipient,
				'service'   => (string) ( $request['service_title'] ?? '' ),
				'vehicle'   => (string) ( $request['vehicle_name'] ?? '' ),
			)
		);

		if ( ! empty( $request['customer_email'] ) ) {
			$customer_body = $this->build_quote_request_email(
				__( 'Quote Request Received', 'woo-ride-booking' ),
				__( 'We received your quote request and our team will contact you shortly with pricing and availability.', 'woo-ride-booking' ),
				$request,
				false
			);

			$this->dispatch_email(
				(string) $request['customer_email'],
				__( 'Your Ride Quote Request', 'woo-ride-booking' ),
				$customer_body,
				array(),
				array(
					'type'      => 'quote_request_customer',
					'recipient' => (string) $request['customer_email'],
					'service'   => (string) ( $request['service_title'] ?? '' ),
					'vehicle'   => (string) ( $request['vehicle_name'] ?? '' ),
				)
			);
		}
	}

	/**
	 * Customer booking received.
	 *
	 * @param int       $order_id Order ID.
	 * @param array     $posted_data Data.
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function send_customer_received_email( int $order_id, array $posted_data, $order ): void {
		if ( ! $this->settings->get( 'enable_booking_emails', 1 ) ) {
			return;
		}

		$this->dispatch_email(
			(string) $order->get_billing_email(),
			__( 'Your booking has been received', 'woo-ride-booking' ),
			$this->build_order_email_body( $order, __( 'We received your booking and are reviewing it.', 'woo-ride-booking' ) )
		);

		$this->dispatch_email(
			get_option( 'admin_email' ),
			__( 'New ride booking alert', 'woo-ride-booking' ),
			$this->build_order_email_body( $order, __( 'A new ride booking has been created.', 'woo-ride-booking' ) )
		);
	}

	/**
	 * Admin payment received.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function send_admin_payment_received_email( int $order_id ): void {
		if ( ! $this->settings->get( 'enable_booking_emails', 1 ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$this->dispatch_email(
			get_option( 'admin_email' ),
			__( 'Ride booking payment received', 'woo-ride-booking' ),
			$this->build_order_email_body( $order, __( 'Payment has been received for a ride booking order.', 'woo-ride-booking' ) )
		);
	}

	/**
	 * Send status emails.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post Post.
	 * @param bool     $update Update flag.
	 * @return void
	 */
	public function send_status_change_emails( int $post_id, \WP_Post $post, bool $update ): void {
		if ( ! $update || ! $this->settings->get( 'enable_booking_emails', 1 ) ) {
			return;
		}

		$status = (string) get_post_meta( $post_id, '_wrb_booking_status', true );
		$order  = wc_get_order( (int) get_post_meta( $post_id, '_wrb_order_id', true ) );
		if ( ! $order ) {
			return;
		}

		if ( in_array( $status, array( 'confirmed', 'pending-confirmation' ), true ) ) {
			$this->dispatch_email(
				(string) $order->get_billing_email(),
				__( 'Your booking is confirmed', 'woo-ride-booking' ),
				$this->build_order_email_body( $order, __( 'Your booking has been confirmed by our team.', 'woo-ride-booking' ) )
			);
		}

		if ( 'cancelled' === $status ) {
			$this->dispatch_email(
				(string) $order->get_billing_email(),
				__( 'Your booking has been cancelled', 'woo-ride-booking' ),
				$this->build_order_email_body( $order, __( 'Your booking has been cancelled. Please contact us if you need assistance.', 'woo-ride-booking' ) )
			);
		}
	}

	/**
	 * Build order email body.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $intro Intro line.
	 * @return string
	 */
	private function build_order_email_body( $order, string $intro ): string {
		$body = '<p>' . esc_html( $intro ) . '</p>';
		$body .= '<p><strong>' . esc_html__( 'Order Number:', 'woo-ride-booking' ) . '</strong> #' . esc_html( (string) $order->get_id() ) . '</p>';

		foreach ( $order->get_items() as $item ) {
			$service = (string) $item->get_meta( 'service_name', true );
			if ( '' === $service ) {
				continue;
			}

			$body .= '<hr />';
			$body .= '<p><strong>' . esc_html__( 'Booking Reference:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'booking_reference_number', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Service:', 'woo-ride-booking' ) . '</strong> ' . esc_html( $service ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Vehicle:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'vehicle_name', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Pickup:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'pickup_address', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Drop-off:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'dropoff_address', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Pickup Schedule:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'pickup_datetime', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Passengers:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'passengers', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Flight Number:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'flight_number', true ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Fare:', 'woo-ride-booking' ) . '</strong> ' . wp_kses_post( wc_price( (float) $item->get_meta( 'final_ride_fare', true ) ) ) . '</p>';
			$body .= '<p><strong>' . esc_html__( 'Customer Notes:', 'woo-ride-booking' ) . '</strong> ' . esc_html( (string) $item->get_meta( 'special_instructions', true ) ) . '</p>';
		}

		return $body;
	}

	/**
	 * Build quote request email body.
	 *
	 * @param array<string, mixed> $request Quote request payload.
	 * @return string
	 */
	private function build_quote_request_email( string $title, string $intro, array $request, bool $for_admin ): string {
		$contact_rows = array(
			__( 'Customer', 'woo-ride-booking' ) => (string) ( $request['customer_name'] ?? '' ),
			__( 'Email', 'woo-ride-booking' )    => (string) ( $request['customer_email'] ?? '' ),
			__( 'Phone', 'woo-ride-booking' )    => (string) ( $request['customer_phone'] ?? '' ),
		);
		$trip_rows    = array(
			__( 'Service', 'woo-ride-booking' )     => (string) ( $request['service_title'] ?? '' ),
			__( 'Vehicle', 'woo-ride-booking' )     => (string) ( $request['vehicle_name'] ?? '' ),
			__( 'Pickup', 'woo-ride-booking' )      => (string) ( $request['pickup_address'] ?? '' ),
			__( 'Drop-off', 'woo-ride-booking' )    => (string) ( $request['dropoff_address'] ?? '' ),
			__( 'Pickup Date', 'woo-ride-booking' ) => (string) ( $request['pickup_date'] ?? '' ),
			__( 'Pickup Time', 'woo-ride-booking' ) => (string) ( $request['pickup_time'] ?? '' ),
			__( 'Distance', 'woo-ride-booking' )    => (string) ( $request['route_distance'] ?? '' ),
		);
		$ride_rows    = array(
			__( 'Passengers', 'woo-ride-booking' )  => (string) ( $request['passengers'] ?? '' ),
			__( 'Luggage', 'woo-ride-booking' )     => (string) ( $request['luggage'] ?? '' ),
			__( 'Child Seats', 'woo-ride-booking' ) => ! empty( $request['child_seat'] ) && '0' !== (string) ( $request['child_seat'] ?? '0' ) ? (string) ( $request['child_seat_count'] ?? '1' ) : '',
			__( 'Tip', 'woo-ride-booking' )         => $this->format_tip_option( $request ),
		);
		$notes_rows   = array(
			__( 'Special Services', 'woo-ride-booking' ) => (string) ( $request['special_services'] ?? '' ),
			__( 'Additional Notes', 'woo-ride-booking' ) => (string) ( $request['notes'] ?? '' ),
		);

		$summary_cards = array(
			array(
				'label' => __( 'Service', 'woo-ride-booking' ),
				'value' => (string) ( $request['service_title'] ?? '' ),
			),
			array(
				'label' => __( 'Vehicle', 'woo-ride-booking' ),
				'value' => (string) ( $request['vehicle_name'] ?? '' ),
			),
			array(
				'label' => __( 'Pickup', 'woo-ride-booking' ),
				'value' => trim( (string) ( $request['pickup_date'] ?? '' ) . ' ' . (string) ( $request['pickup_time'] ?? '' ) ),
			),
		);

		$body  = '<p style="margin:0 0 18px;color:#475569;font-size:15px;line-height:1.7;">' . esc_html( $intro ) . '</p>';
		$body .= $this->build_email_summary_cards( $summary_cards );
		$body .= $this->build_email_section( __( 'Trip Details', 'woo-ride-booking' ), $trip_rows );
		$body .= $this->build_email_section( __( 'Ride Preferences', 'woo-ride-booking' ), $ride_rows );
		if ( $for_admin ) {
			$body .= $this->build_email_section( __( 'Customer Contact', 'woo-ride-booking' ), $contact_rows );
		}
		if ( $this->has_non_empty_values( $notes_rows ) ) {
			$body .= $this->build_email_section( __( 'Additional Information', 'woo-ride-booking' ), $notes_rows );
		}

		return $this->wrap_email_template( $title, $body );
	}

	/**
	 * Send HTML email with WooCommerce headers.
	 *
	 * @param string $to Recipient.
	 * @param string $subject Subject.
	 * @param string $body HTML body.
	 * @return void
	 */
	private function dispatch_email( string $to, string $subject, string $body, array $headers = array(), array $context = array() ): void {
		$recipient = sanitize_email( $to );
		if ( '' === $recipient || ! is_email( $recipient ) ) {
			$this->settings->log(
				'Email send skipped because recipient was invalid.',
				array_merge(
					$context,
					array(
						'recipient' => $to,
						'subject'   => $subject,
					)
				)
			);
			return;
		}

		$result = wc_mail( $recipient, $subject, $body, $headers );
		if ( ! $result ) {
			$this->settings->log(
				'Email send failed.',
				array_merge(
					$context,
					array(
						'recipient' => $recipient,
						'subject'   => $subject,
					)
				)
			);
			return;
		}

		$this->settings->log(
			'Email sent successfully.',
			array_merge(
				$context,
				array(
					'recipient' => $recipient,
					'subject'   => $subject,
				)
			)
		);
	}

	/**
	 * Resolve the admin email recipient.
	 *
	 * @return string
	 */
	private function get_admin_recipient(): string {
		$candidates = array(
			(string) get_option( 'admin_email', '' ),
			(string) get_bloginfo( 'admin_email' ),
			(string) get_option( 'woocommerce_email_from_address', '' ),
		);

		foreach ( $candidates as $candidate ) {
			$recipient = sanitize_email( $candidate );
			if ( '' !== $recipient && is_email( $recipient ) ) {
				return $recipient;
			}
		}

		return '';
	}

	/**
	 * Build optional Reply-To headers.
	 *
	 * @param string $email Email address.
	 * @param string $name  Contact name.
	 * @return array<int, string>
	 */
	private function build_reply_to_headers( string $email, string $name ): array {
		$email = sanitize_email( $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return array();
		}

		$display_name = trim( wp_strip_all_tags( $name ) );
		if ( '' === $display_name ) {
			return array( 'Reply-To: ' . $email );
		}

		return array( sprintf( 'Reply-To: %s <%s>', $display_name, $email ) );
	}

	/**
	 * Wrap content in a structured HTML email layout.
	 *
	 * @param string $title Email heading.
	 * @param string $body  Inner HTML body.
	 * @return string
	 */
	private function wrap_email_template( string $title, string $body ): string {
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		return '
		<div style="margin:0;padding:24px 0;background-color:#f8fafc;">
			<div style="max-width:720px;margin:0 auto;padding:0 16px;">
				<div style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);border-radius:18px 18px 0 0;padding:28px 32px;">
					<div style="font-size:12px;letter-spacing:0.14em;text-transform:uppercase;color:#cbd5e1;margin-bottom:10px;">' . esc_html( $site_name ) . '</div>
					<h1 style="margin:0;color:#ffffff;font-size:28px;line-height:1.25;font-weight:700;">' . esc_html( $title ) . '</h1>
				</div>
				<div style="background:#ffffff;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 18px 18px;padding:32px;">
					' . $body . '
				</div>
			</div>
		</div>';
	}

	/**
	 * Render summary cards for top-level trip details.
	 *
	 * @param array<int, array<string, string>> $cards Card definitions.
	 * @return string
	 */
	private function build_email_summary_cards( array $cards ): string {
		$items = '';
		foreach ( $cards as $card ) {
			$value = trim( (string) ( $card['value'] ?? '' ) );
			if ( '' === $value ) {
				continue;
			}

			$items .= '
				<td style="padding:0 12px 12px 0;vertical-align:top;">
					<div style="min-width:150px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;">
						<div style="font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#64748b;margin-bottom:6px;">' . esc_html( (string) ( $card['label'] ?? '' ) ) . '</div>
						<div style="font-size:15px;line-height:1.55;color:#0f172a;font-weight:600;">' . esc_html( $value ) . '</div>
					</div>
				</td>';
		}

		if ( '' === $items ) {
			return '';
		}

		return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:0 0 22px;border-collapse:collapse;"><tr>' . $items . '</tr></table>';
	}

	/**
	 * Render a titled detail section.
	 *
	 * @param string               $title Section title.
	 * @param array<string,string> $rows  Label/value pairs.
	 * @return string
	 */
	private function build_email_section( string $title, array $rows ): string {
		if ( ! $this->has_non_empty_values( $rows ) ) {
			return '';
		}

		$table_rows = '';
		foreach ( $rows as $label => $value ) {
			$normalized_value = trim( wp_strip_all_tags( (string) $value ) );
			if ( '' === $normalized_value ) {
				continue;
			}

			$table_rows .= '
				<tr>
					<td style="width:180px;padding:12px 16px;border-top:1px solid #e2e8f0;font-size:13px;line-height:1.5;color:#64748b;font-weight:600;vertical-align:top;">' . esc_html( $label ) . '</td>
					<td style="padding:12px 16px;border-top:1px solid #e2e8f0;font-size:14px;line-height:1.65;color:#0f172a;vertical-align:top;">' . nl2br( esc_html( $normalized_value ) ) . '</td>
				</tr>';
		}

		return '
			<div style="margin:0 0 22px;">
				<h2 style="margin:0 0 12px;font-size:17px;line-height:1.4;color:#0f172a;font-weight:700;">' . esc_html( $title ) . '</h2>
				<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="width:100%;border:1px solid #e2e8f0;border-radius:12px;border-collapse:separate;border-spacing:0;overflow:hidden;background:#ffffff;">
					<tbody>' . $table_rows . '</tbody>
				</table>
			</div>';
	}

	/**
	 * Format the selected tip for email display.
	 *
	 * @param array<string, mixed> $request Quote request payload.
	 * @return string
	 */
	private function format_tip_option( array $request ): string {
		$tip_option = (string) ( $request['tip_option'] ?? 'none' );
		if ( 'custom' === $tip_option ) {
			$tip_amount = (float) ( $request['tip_amount'] ?? 0 );
			return $tip_amount > 0 ? wp_strip_all_tags( wc_price( $tip_amount ) ) : __( 'Custom', 'woo-ride-booking' );
		}

		if ( 'none' === $tip_option ) {
			return __( 'None', 'woo-ride-booking' );
		}

		$tip_percentage = (float) ( $request['tip_percentage'] ?? 0 );
		return $tip_percentage > 0 ? (string) $tip_percentage . '%' : $tip_option;
	}

	/**
	 * Check whether a row map contains any displayable values.
	 *
	 * @param array<string, string> $rows Label/value pairs.
	 * @return bool
	 */
	private function has_non_empty_values( array $rows ): bool {
		foreach ( $rows as $value ) {
			if ( '' !== trim( wp_strip_all_tags( (string) $value ) ) ) {
				return true;
			}
		}

		return false;
	}
}
