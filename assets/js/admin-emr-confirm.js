/**
 * Delegated confirm dialogs for EMR delete buttons (no inline onclick).
 *
 * Strings come from wp_localize_script as window.kennelFlowVetEmrConfirm.
 *
 * @package KennelFlow_Vet
 */
/* global jQuery */
( function ( $ ) {
	'use strict';

	$( document ).on( 'click', '.kfv-admin-emr-confirm', function ( e ) {
		var key = this.getAttribute( 'data-kfv-confirm-key' );
		var cfg = window.kennelFlowVetEmrConfirm || {};
		var msg = key ? cfg[ key ] : '';
		if ( ! msg || 'string' !== typeof msg ) {
			return true;
		}
		if ( ! window.confirm( msg ) ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			return false;
		}
		return true;
	} );
}( jQuery ) );
