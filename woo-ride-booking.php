<?php
/**
 * Plugin Name: Woo Ride Booking & Fare Calculator
 * Plugin URI: https://example.com/
 * Description: Multi-step WooCommerce ride booking flow with Google route quotes, vehicle selection, booking records, and fare validation.
 * Version: 3.1.17
 * Author: Muhammad Wasif
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Text Domain: woo-ride-booking
 * Domain Path: /languages
 * WC requires at least: 8.0
 * WC tested up to: 10.0
 */

defined( 'ABSPATH' ) || exit;

define( 'WRB_VERSION', '3.1.17' );
define( 'WRB_FILE', __FILE__ );
define( 'WRB_PATH', plugin_dir_path( __FILE__ ) );
define( 'WRB_URL', plugin_dir_url( __FILE__ ) );

require_once WRB_PATH . 'includes/class-activator.php';
require_once WRB_PATH . 'includes/class-deactivator.php';
require_once WRB_PATH . 'includes/class-plugin.php';
require_once WRB_PATH . 'includes/class-assets.php';
require_once WRB_PATH . 'includes/class-settings.php';
require_once WRB_PATH . 'includes/class-appearance.php';
require_once WRB_PATH . 'includes/class-service-areas.php';
require_once WRB_PATH . 'includes/class-services.php';
require_once WRB_PATH . 'includes/class-vehicle-product-fields.php';
require_once WRB_PATH . 'includes/class-google-routes.php';
require_once WRB_PATH . 'includes/class-fare-calculator.php';
require_once WRB_PATH . 'includes/class-booking-form.php';
require_once WRB_PATH . 'includes/class-cart-checkout.php';
require_once WRB_PATH . 'includes/class-order-meta.php';
require_once WRB_PATH . 'includes/class-booking-post-type.php';
require_once WRB_PATH . 'includes/class-admin-bookings.php';
require_once WRB_PATH . 'includes/class-data-transfer.php';
require_once WRB_PATH . 'includes/class-emails.php';
require_once WRB_PATH . 'includes/class-rest-api.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'orders_cache', __FILE__, true );
	}
);

register_activation_hook( __FILE__, array( '\WooRideBooking\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\WooRideBooking\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\WooRideBooking\Plugin::get_instance()->init();
	}
);
