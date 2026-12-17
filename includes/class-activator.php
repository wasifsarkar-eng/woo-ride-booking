<?php
/**
 * Activation logic.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Activator {
	/**
	 * Activate plugin.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Booking_Post_Type::register();
		Services::register_service_post_type();

		if ( ! get_option( Settings::OPTION_KEY ) ) {
			add_option( Settings::OPTION_KEY, Settings::get_default_settings() );
		}

		self::create_log_directory();
		flush_rewrite_rules();
	}

	/**
	 * Ensure log directory exists.
	 *
	 * @return void
	 */
	private static function create_log_directory(): void {
		$upload_dir = wp_upload_dir();
		$log_dir    = trailingslashit( $upload_dir['basedir'] ) . 'woo-ride-booking-logs/';

		if ( ! file_exists( $log_dir ) ) {
			wp_mkdir_p( $log_dir );
		}

		$index_file = $log_dir . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}

		$htaccess = $log_dir . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Deny from all\n" );
		}
	}
}
