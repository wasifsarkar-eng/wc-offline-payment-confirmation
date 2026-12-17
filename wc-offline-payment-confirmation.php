<?php
/**
 * Plugin Name: WC Offline Payment Confirmation
 * Description: Lets store admins confirm orders paid by Bank Transfer, Cheque, Cash on Delivery, or any other offline payment method with one click, and move them out of "On hold".
 * Version: 1.0.0
 * Author: Your Store
 * Text Domain: wc-offline-payment-confirmation
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 9.0
 */

defined( 'ABSPATH' ) || exit;

define( 'WCOPC_VERSION', '1.0.0' );
define( 'WCOPC_PLUGIN_FILE', __FILE__ );
define( 'WCOPC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCOPC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WCOPC_PLUGIN_FILE, true );
		}
	}
);

/**
 * Bootstrap once WooCommerce is confirmed active.
 */
add_action( 'plugins_loaded', 'wcopc_init', 20 );

function wcopc_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' .
					esc_html__( 'WC Offline Payment Confirmation requires WooCommerce to be installed and active.', 'wc-offline-payment-confirmation' ) .
					'</p></div>';
			}
		);
		return;
	}

	require_once WCOPC_PLUGIN_DIR . 'includes/class-wc-opc-core.php';
	require_once WCOPC_PLUGIN_DIR . 'includes/class-wc-opc-settings.php';
	require_once WCOPC_PLUGIN_DIR . 'includes/class-wc-opc-admin.php';

	WC_OPC_Settings::init();
	WC_OPC_Admin::init();
}
