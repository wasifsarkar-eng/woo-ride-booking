<?php
/**
 * Uninstall handler.
 *
 * @package WooRideBooking
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wrb_settings' );
