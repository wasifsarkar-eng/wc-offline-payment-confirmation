<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shared logic for deciding which orders need confirmation and confirming them.
 * Used by the row action, bulk action, meta box AJAX handler and order actions dropdown alike,
 * so all four entry points behave identically.
 */
class WC_OPC_Core {

	const META_CONFIRMED      = '_wcopc_payment_confirmed';
	const META_CONFIRMED_DATE = '_wcopc_payment_confirmed_date';
	const META_CONFIRMED_BY   = '_wcopc_payment_confirmed_by';

	/**
	 * @return array{gateways: string[], status: string}
	 */
	public static function get_settings() {
		$gateways = get_option( 'wcopc_gateways', false );
		if ( false === $gateways ) {
			$gateways = array( 'bacs', 'cheque', 'cod' );
		}

		$status = get_option( 'wcopc_status', 'processing' );

		return array(
			'gateways' => (array) $gateways,
			'status'   => $status ? $status : 'processing',
		);
	}

	public static function gateway_needs_confirmation( $payment_method ) {
		$settings = self::get_settings();
		return in_array( $payment_method, $settings['gateways'], true );
	}

	public static function is_confirmed( WC_Order $order ) {
		return 'yes' === $order->get_meta( self::META_CONFIRMED );
	}

	/**
	 * Whether this order is currently sitting in the "needs a human to confirm payment" state.
	 */
	public static function order_needs_confirmation( WC_Order $order ) {
		if ( self::is_confirmed( $order ) ) {
			return false;
		}
		if ( ! $order->has_status( 'on-hold' ) ) {
			return false;
		}
		return self::gateway_needs_confirmation( $order->get_payment_method() );
	}

	/**
	 * Confirm payment on an order: stamp who/when, add a note, and move it to the configured status.
	 *
	 * @return bool True if the order was confirmed by this call.
	 */
	public static function confirm_payment( WC_Order $order ) {
		if ( self::is_confirmed( $order ) ) {
			return false;
		}

		$user      = wp_get_current_user();
		$user_name = ( $user && $user->exists() ) ? $user->display_name : __( 'System', 'wc-offline-payment-confirmation' );

		$order->update_meta_data( self::META_CONFIRMED, 'yes' );
		$order->update_meta_data( self::META_CONFIRMED_DATE, current_time( 'mysql' ) );
		$order->update_meta_data( self::META_CONFIRMED_BY, get_current_user_id() );
		$order->save();

		$order->add_order_note(
			sprintf(
				/* translators: 1: order total, 2: payment method title, 3: user display name */
				__( 'Offline payment of %1$s via %2$s confirmed by %3$s.', 'wc-offline-payment-confirmation' ),
				wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ),
				$order->get_payment_method_title(),
				$user_name
			)
		);

		if ( $order->has_status( 'on-hold' ) ) {
			$settings = self::get_settings();
			$order->update_status(
				$settings['status'],
				__( 'Order status updated automatically after payment confirmation.', 'wc-offline-payment-confirmation' )
			);
		}

		/**
		 * Fires after an offline payment has been confirmed and the order status updated.
		 * Note: WooCommerce's own status-change customer emails (e.g. "Processing order")
		 * already fire from update_status() above if enabled under WooCommerce > Settings > Emails.
		 */
		do_action( 'wcopc_payment_confirmed', $order->get_id(), $order );

		return true;
	}
}
