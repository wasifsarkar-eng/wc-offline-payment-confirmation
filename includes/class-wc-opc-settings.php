<?php
defined( 'ABSPATH' ) || exit;

/**
 * Adds a lightweight "Offline Payments" tab to WooCommerce > Settings,
 * following the standard WC_Admin_Settings tab hooks pattern.
 */
class WC_OPC_Settings {

	const TAB_ID = 'wcopc';

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_' . self::TAB_ID, array( __CLASS__, 'output' ) );
		add_action( 'woocommerce_update_options_' . self::TAB_ID, array( __CLASS__, 'save' ) );
	}

	public static function add_tab( $tabs ) {
		$tabs[ self::TAB_ID ] = __( 'Offline Payments', 'wc-offline-payment-confirmation' );
		return $tabs;
	}

	public static function get_fields() {
		$gateway_options = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			$gateway_options[ $gateway->id ] = $gateway->get_title();
		}

		return array(
			array(
				'title' => __( 'Offline Payment Confirmation', 'wc-offline-payment-confirmation' ),
				'type'  => 'title',
				'id'    => 'wcopc_settings_title',
				'desc'  => __( 'Choose which payment methods require you to manually confirm that payment was received (e.g. Direct Bank Transfer, Cheque, Cash on Delivery). Orders paid this way stay "On hold" and are flagged as awaiting confirmation until you confirm them from the Orders list or the order screen. To notify customers automatically when you confirm, enable the matching email (e.g. "Processing order") under WooCommerce > Settings > Emails.', 'wc-offline-payment-confirmation' ),
			),
			array(
				'title'    => __( 'Payment methods to confirm', 'wc-offline-payment-confirmation' ),
				'desc'     => __( 'Orders paid with these methods will show as "Awaiting confirmation" until confirmed.', 'wc-offline-payment-confirmation' ),
				'id'       => 'wcopc_gateways',
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'css'      => 'width: 400px;',
				'options'  => $gateway_options,
				'default'  => array( 'bacs', 'cheque', 'cod' ),
				'desc_tip' => true,
			),
			array(
				'title'    => __( 'Status after confirmation', 'wc-offline-payment-confirmation' ),
				'id'       => 'wcopc_status',
				'type'     => 'select',
				'options'  => array(
					'processing' => __( 'Processing', 'wc-offline-payment-confirmation' ),
					'completed'  => __( 'Completed', 'wc-offline-payment-confirmation' ),
				),
				'default'  => 'processing',
				'desc_tip' => __( 'The order status to apply once you confirm payment was received.', 'wc-offline-payment-confirmation' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcopc_settings_end',
			),
		);
	}

	public static function output() {
		woocommerce_admin_fields( self::get_fields() );
	}

	public static function save() {
		woocommerce_update_options( self::get_fields() );
	}
}
