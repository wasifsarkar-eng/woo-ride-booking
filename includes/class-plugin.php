<?php
/**
 * Main plugin bootstrap.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Assets.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Service manager.
	 *
	 * @var Services
	 */
	private Services $services;

	/**
	 * Vehicle product fields.
	 *
	 * @var Vehicle_Product_Fields
	 */
	private Vehicle_Product_Fields $vehicle_fields;

	/**
	 * Google routes client.
	 *
	 * @var Google_Routes
	 */
	private Google_Routes $google_routes;

	/**
	 * Fare calculator.
	 *
	 * @var Fare_Calculator
	 */
	private Fare_Calculator $fare_calculator;

	/**
	 * Booking form.
	 *
	 * @var Booking_Form
	 */
	private Booking_Form $booking_form;

	/**
	 * Cart checkout.
	 *
	 * @var Cart_Checkout
	 */
	private Cart_Checkout $cart_checkout;

	/**
	 * Order meta.
	 *
	 * @var Order_Meta
	 */
	private Order_Meta $order_meta;

	/**
	 * Booking CPT.
	 *
	 * @var Booking_Post_Type
	 */
	private Booking_Post_Type $booking_post_type;

	/**
	 * Admin bookings.
	 *
	 * @var Admin_Bookings
	 */
	private Admin_Bookings $admin_bookings;

	/**
	 * Emails.
	 *
	 * @var Emails
	 */
	private Emails $emails;

	/**
	 * Rest API.
	 *
	 * @var Rest_Api
	 */
	private Rest_Api $rest_api;

	/**
	 * Get instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Init plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		$this->assets            = new Assets();
		$this->settings          = new Settings();
		$this->services          = new Services();
		$this->vehicle_fields    = new Vehicle_Product_Fields();
		$this->google_routes     = new Google_Routes( $this->settings );
		$this->fare_calculator   = new Fare_Calculator( $this->settings, $this->services, $this->vehicle_fields );
		$this->booking_form      = new Booking_Form( $this->services, $this->settings );
		$this->cart_checkout     = new Cart_Checkout( $this->fare_calculator, $this->vehicle_fields, $this->settings );
		$this->order_meta        = new Order_Meta();
		$this->booking_post_type = new Booking_Post_Type();
		$this->admin_bookings    = new Admin_Bookings( $this->settings, $this->services );
		$this->emails            = new Emails( $this->settings );
		$this->rest_api          = new Rest_Api(
			$this->settings,
			$this->services,
			$this->vehicle_fields,
			$this->google_routes,
			$this->fare_calculator,
			$this->cart_checkout,
			$this->emails
		);

		$this->settings->register();
		$this->assets->register();
		$this->services->register();
		$this->vehicle_fields->register();
		$this->booking_form->register();
		$this->cart_checkout->register();
		$this->order_meta->register();
		$this->booking_post_type->register_hooks();
		$this->admin_bookings->register();
		( new Data_Transfer() )->register();
		$this->emails->register();
		$this->rest_api->register();

		add_action( 'admin_notices', array( $this, 'maybe_render_dependency_notice' ) );
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'woo-ride-booking', false, dirname( plugin_basename( WRB_FILE ) ) . '/languages' );
	}

	/**
	 * Show WooCommerce dependency notice.
	 *
	 * @return void
	 */
	public function maybe_render_dependency_notice(): void {
		if ( class_exists( 'WooCommerce' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Woo Ride Booking & Fare Calculator requires WooCommerce to be installed and active.', 'woo-ride-booking' )
		);
	}
}
