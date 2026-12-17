<?php
/**
 * Assets loader.
 *
 * @package WooRideBooking
 */

namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Assets {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_frontend(): void {
		if ( ! is_singular() && ! is_cart() && ! is_checkout() ) {
			global $post;
			if ( ! $post || ! has_shortcode( (string) $post->post_content, 'woo_ride_booking' ) ) {
				return;
			}
		}

		wp_enqueue_style( 'wrb-frontend', WRB_URL . 'assets/css/frontend.css', array(), WRB_VERSION );
		wp_enqueue_script( 'wrb-frontend', WRB_URL . 'assets/js/frontend.js', array(), WRB_VERSION, true );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current page hook.
	 * @return void
	 */
	public function enqueue_admin( string $hook ): void {
		if ( false === strpos( $hook, 'wrb' ) && 'product' !== get_post_type() && 'ride_booking' !== get_post_type() && 'wrb_service' !== get_post_type() ) {
			return;
		}

		wp_enqueue_style( 'wrb-admin', WRB_URL . 'assets/css/admin.css', array(), WRB_VERSION );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wrb-admin', WRB_URL . 'assets/js/admin.js', array( 'wp-color-picker' ), WRB_VERSION, true );
	}
}
