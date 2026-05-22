/**
 * Portal medications: refill requests via admin-ajax (config from wp_localize_script → kfvetPortalRx).
 */
(function () {
	'use strict';

	document.addEventListener(
		'click',
		function (event) {
			var btn = event.target.closest( '[data-kfvet-refill]' );
			if ( ! btn || btn.disabled ) {
				return;
			}
			var id = btn.getAttribute( 'data-kfvet-refill' );
			if ( ! id ) {
				return;
			}
			var cfg = window.kfvetPortalRx;
			if ( ! cfg || ! cfg.ajaxUrl || ! cfg.action || ! cfg.nonce ) {
				return;
			}

			event.preventDefault();

			var strings = cfg.strings || {};
			var prevLabel = btn.textContent;
			btn.disabled = true;
			if ( strings.requesting ) {
				btn.textContent = strings.requesting;
			}

			var fd = new FormData();
			fd.append( 'action', cfg.action );
			fd.append( 'nonce', cfg.nonce );
			fd.append( 'prescription_id', id );

			fetch( cfg.ajaxUrl, {
				method: 'POST',
				body: fd,
				credentials: 'same-origin',
			} )
				.then( function (res) {
					return res.json();
				} )
				.then( function (data) {
					btn.disabled = false;
					btn.textContent = prevLabel;
					if ( data && data.success ) {
						window.alert(
							( data.data && data.data.message ) ? data.data.message : ( strings.sent || '' )
						);
					} else {
						var errMsg =
							data && data.data && data.data.message
								? data.data.message
								: strings.error || '';
						window.alert( errMsg );
					}
				} )
				.catch( function () {
					btn.disabled = false;
					btn.textContent = prevLabel;
					window.alert( strings.network || strings.error || '' );
				} );
		},
		true
	);
})();
