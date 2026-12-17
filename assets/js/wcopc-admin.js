( function ( $ ) {
	'use strict';

	$( document ).on( 'click', '.wcopc-confirm-btn', function ( e ) {
		e.preventDefault();

		var $btn      = $( this );
		var $box      = $btn.closest( '.wcopc-meta-box' );
		var $spinner  = $box.find( '.spinner' );
		var $message  = $box.find( '.wcopc-message' );
		var orderId   = $btn.data( 'order-id' );
		var nonce     = $btn.data( 'nonce' );

		if ( $btn.prop( 'disabled' ) ) {
			return;
		}

		$btn.prop( 'disabled', true );
		$spinner.addClass( 'is-active' );
		$message.text( wcopcAdmin.confirmMsg ).removeClass( 'wcopc-message--error wcopc-message--success' );

		$.post( wcopcAdmin.ajaxUrl, {
			action: 'wcopc_confirm_payment_ajax',
			order_id: orderId,
			nonce: nonce
		} ).done( function ( response ) {
			$spinner.removeClass( 'is-active' );

			if ( response && response.success ) {
				$message.text( response.data.message ).addClass( 'wcopc-message--success' );
				setTimeout( function () {
					window.location.reload();
				}, 900 );
			} else {
				var msg = ( response && response.data && response.data.message ) ? response.data.message : wcopcAdmin.errorMsg;
				$message.text( msg ).addClass( 'wcopc-message--error' );
				$btn.prop( 'disabled', false );
			}
		} ).fail( function () {
			$spinner.removeClass( 'is-active' );
			$message.text( wcopcAdmin.errorMsg ).addClass( 'wcopc-message--error' );
			$btn.prop( 'disabled', false );
		} );
	} );
}( jQuery ) );
