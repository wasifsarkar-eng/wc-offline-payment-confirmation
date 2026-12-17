<?php
defined( 'ABSPATH' ) || exit;

/**
 * All admin-facing touch points: orders list column, row action, bulk action,
 * order edit screen meta box + AJAX, and the native Order Actions dropdown entry.
 */
class WC_OPC_Admin {

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		// Orders list column (legacy + HPOS).
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_column' ) );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_column_legacy' ), 10, 2 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_column_hpos' ), 10, 2 );

		// Row action button next to the existing order action icons.
		add_filter( 'woocommerce_admin_order_actions', array( __CLASS__, 'add_row_action' ), 10, 2 );
		add_action( 'wp_ajax_wcopc_confirm_payment', array( __CLASS__, 'handle_row_action' ) );

		// Bulk action (legacy + HPOS).
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'add_bulk_action' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'add_bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_action_notice' ) );

		// Order edit screen meta box.
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'wp_ajax_wcopc_confirm_payment_ajax', array( __CLASS__, 'ajax_confirm_payment' ) );

		// Native "Order actions" dropdown entry.
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'add_order_action' ), 10, 2 );
		add_action( 'woocommerce_order_action_wcopc_confirm_payment', array( 'WC_OPC_Core', 'confirm_payment' ) );
	}

	public static function enqueue_assets( $hook ) {
		$order_screens = array( 'edit.php', 'post.php', 'post-new.php', 'woocommerce_page_wc-orders' );
		if ( ! in_array( $hook, $order_screens, true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ( false === strpos( $screen->id, 'shop_order' ) && false === strpos( $screen->id, 'wc-orders' ) ) ) {
			return;
		}

		wp_enqueue_style( 'wcopc-admin', WCOPC_PLUGIN_URL . 'assets/css/wcopc-admin.css', array(), WCOPC_VERSION );
		wp_enqueue_script( 'wcopc-admin', WCOPC_PLUGIN_URL . 'assets/js/wcopc-admin.js', array( 'jquery' ), WCOPC_VERSION, true );
		wp_localize_script(
			'wcopc-admin',
			'wcopcAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'confirmMsg' => __( 'Confirming...', 'wc-offline-payment-confirmation' ),
				'errorMsg'   => __( 'Something went wrong. Please refresh and try again.', 'wc-offline-payment-confirmation' ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Orders list column
	 * ------------------------------------------------------------------- */

	public static function add_column( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $label ) {
			if ( 'wc_actions' === $key ) {
				$new_columns['wcopc_status'] = __( 'Payment', 'wc-offline-payment-confirmation' );
			}
			$new_columns[ $key ] = $label;
		}
		if ( ! isset( $new_columns['wcopc_status'] ) ) {
			$new_columns['wcopc_status'] = __( 'Payment', 'wc-offline-payment-confirmation' );
		}
		return $new_columns;
	}

	public static function render_column_legacy( $column, $post_id ) {
		if ( 'wcopc_status' !== $column ) {
			return;
		}
		$order = wc_get_order( $post_id );
		self::render_column_content( $order );
	}

	public static function render_column_hpos( $column, $order ) {
		if ( 'wcopc_status' !== $column ) {
			return;
		}
		self::render_column_content( $order );
	}

	protected static function render_column_content( $order ) {
		if ( ! $order instanceof WC_Order ) {
			echo '&#8212;';
			return;
		}

		if ( WC_OPC_Core::is_confirmed( $order ) ) {
			echo '<span class="wcopc-badge wcopc-badge--confirmed">' . esc_html__( 'Confirmed', 'wc-offline-payment-confirmation' ) . '</span>';
		} elseif ( WC_OPC_Core::order_needs_confirmation( $order ) ) {
			echo '<span class="wcopc-badge wcopc-badge--pending">' . esc_html__( 'Awaiting confirmation', 'wc-offline-payment-confirmation' ) . '</span>';
		} else {
			echo '&#8212;';
		}
	}

	/* ---------------------------------------------------------------------
	 * Row action (list table quick action)
	 * ------------------------------------------------------------------- */

	public static function add_row_action( $actions, $order ) {
		if ( WC_OPC_Core::order_needs_confirmation( $order ) ) {
			$actions['wcopc_confirm'] = array(
				'url'    => wp_nonce_url(
					add_query_arg(
						array(
							'action'   => 'wcopc_confirm_payment',
							'order_id' => $order->get_id(),
						),
						admin_url( 'admin-ajax.php' )
					),
					'wcopc_confirm_payment'
				),
				'name'   => __( 'Confirm payment', 'wc-offline-payment-confirmation' ),
				'action' => 'wcopc-confirm',
			);
		}
		return $actions;
	}

	public static function handle_row_action() {
		check_admin_referer( 'wcopc_confirm_payment' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wc-offline-payment-confirmation' ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		if ( $order && WC_OPC_Core::order_needs_confirmation( $order ) ) {
			WC_OPC_Core::confirm_payment( $order );
		}

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( 'edit.php?post_type=shop_order' ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Bulk action
	 * ------------------------------------------------------------------- */

	public static function add_bulk_action( $actions ) {
		$actions['wcopc_confirm_payment'] = __( 'Confirm payment', 'wc-offline-payment-confirmation' );
		return $actions;
	}

	public static function handle_bulk_action( $redirect_to, $action, $ids ) {
		if ( 'wcopc_confirm_payment' !== $action ) {
			return $redirect_to;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect_to;
		}

		$confirmed = 0;
		$skipped   = 0;

		foreach ( $ids as $id ) {
			$order = wc_get_order( absint( $id ) );
			if ( $order && WC_OPC_Core::order_needs_confirmation( $order ) ) {
				WC_OPC_Core::confirm_payment( $order );
				++$confirmed;
			} else {
				++$skipped;
			}
		}

		return add_query_arg(
			array(
				'wcopc_confirmed' => $confirmed,
				'wcopc_skipped'   => $skipped,
			),
			$redirect_to
		);
	}

	public static function bulk_action_notice() {
		if ( empty( $_REQUEST['wcopc_confirmed'] ) && empty( $_REQUEST['wcopc_skipped'] ) ) {
			return;
		}

		$confirmed = isset( $_REQUEST['wcopc_confirmed'] ) ? absint( $_REQUEST['wcopc_confirmed'] ) : 0;
		$skipped   = isset( $_REQUEST['wcopc_skipped'] ) ? absint( $_REQUEST['wcopc_skipped'] ) : 0;

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: number confirmed, 2: number skipped */
					_n(
						'%1$d order payment confirmed. %2$d order skipped (not on hold, or not an offline payment method).',
						'%1$d order payments confirmed. %2$d order(s) skipped (not on hold, or not an offline payment method).',
						$confirmed,
						'wc-offline-payment-confirmation'
					),
					$confirmed,
					$skipped
				)
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Order edit screen meta box
	 * ------------------------------------------------------------------- */

	public static function add_meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';

		add_meta_box(
			'wcopc-payment-confirmation',
			__( 'Payment Confirmation', 'wc-offline-payment-confirmation' ),
			array( __CLASS__, 'render_meta_box' ),
			$screen,
			'side',
			'high'
		);
	}

	public static function render_meta_box( $post_or_order ) {
		global $theorder;

		if ( $theorder instanceof WC_Order ) {
			$order = $theorder;
		} else {
			$order_id = is_a( $post_or_order, 'WP_Post' ) ? $post_or_order->ID : $post_or_order;
			$order    = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		echo '<div class="wcopc-meta-box" data-order-id="' . esc_attr( $order->get_id() ) . '">';

		if ( ! WC_OPC_Core::gateway_needs_confirmation( $order->get_payment_method() ) ) {
			echo '<p class="wcopc-status wcopc-status--na">' . esc_html__( 'This payment method does not require manual confirmation.', 'wc-offline-payment-confirmation' ) . '</p>';
			echo '</div>';
			return;
		}

		if ( WC_OPC_Core::is_confirmed( $order ) ) {
			$date    = $order->get_meta( WC_OPC_Core::META_CONFIRMED_DATE );
			$user_id = $order->get_meta( WC_OPC_Core::META_CONFIRMED_BY );
			$user    = $user_id ? get_userdata( $user_id ) : false;

			printf(
				'<p class="wcopc-status wcopc-status--confirmed">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: date, 2: user display name */
						__( 'Payment confirmed on %1$s by %2$s.', 'wc-offline-payment-confirmation' ),
						$date ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date ) ) : '',
						$user ? $user->display_name : __( 'System', 'wc-offline-payment-confirmation' )
					)
				)
			);
		} elseif ( WC_OPC_Core::order_needs_confirmation( $order ) ) {
			printf(
				'<p class="wcopc-status wcopc-status--pending">%s</p>',
				esc_html__( 'Awaiting payment confirmation.', 'wc-offline-payment-confirmation' )
			);
			printf(
				'<p class="wcopc-desc">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: payment method title */
						__( 'This order was placed with %s. Confirm once you have verified the payment was received.', 'wc-offline-payment-confirmation' ),
						$order->get_payment_method_title()
					)
				)
			);
			printf(
				'<button type="button" class="button button-primary wcopc-confirm-btn" data-order-id="%1$d" data-nonce="%2$s">%3$s</button> <span class="spinner"></span>',
				esc_attr( $order->get_id() ),
				esc_attr( wp_create_nonce( 'wcopc_confirm_payment_' . $order->get_id() ) ),
				esc_html__( 'Confirm Payment Received', 'wc-offline-payment-confirmation' )
			);
			echo '<div class="wcopc-message"></div>';
		} else {
			printf(
				'<p class="wcopc-status wcopc-status--na">%s</p>',
				esc_html__( 'Not awaiting confirmation (order is no longer on hold).', 'wc-offline-payment-confirmation' )
			);
		}

		echo '</div>';
	}

	public static function ajax_confirm_payment() {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		if ( ! $order_id || ! check_ajax_referer( 'wcopc_confirm_payment_' . $order_id, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page.', 'wc-offline-payment-confirmation' ) ), 400 );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'wc-offline-payment-confirmation' ) ), 403 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'wc-offline-payment-confirmation' ) ), 404 );
		}

		if ( WC_OPC_Core::is_confirmed( $order ) ) {
			wp_send_json_error( array( 'message' => __( 'This payment was already confirmed.', 'wc-offline-payment-confirmation' ) ), 400 );
		}

		WC_OPC_Core::confirm_payment( $order );

		wp_send_json_success(
			array(
				/* translators: %s: new order status label */
				'message' => sprintf( __( 'Payment confirmed. Order status set to %s.', 'wc-offline-payment-confirmation' ), wc_get_order_status_name( $order->get_status() ) ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Native "Order actions" dropdown entry
	 * ------------------------------------------------------------------- */

	public static function add_order_action( $actions, $order = null ) {
		global $theorder;
		if ( ! $order instanceof WC_Order ) {
			$order = $theorder;
		}

		if ( $order instanceof WC_Order && WC_OPC_Core::order_needs_confirmation( $order ) ) {
			$actions['wcopc_confirm_payment'] = __( 'Confirm offline payment received', 'wc-offline-payment-confirmation' );
		}

		return $actions;
	}
}
