/**
 * Intercepts submit buttons carrying data-kfvet-confirm — runs window.confirm(message) without inline JS.
 *
 * Messages are rendered with esc_attr() in PHP; the browser exposes the decoded attribute string to JS.
 */
(function () {
	'use strict';

	document.addEventListener(
		'click',
		function (event) {
			var btn = event.target.closest( 'button[data-kfvet-confirm]' );
			if ( ! btn || ! btn.form || btn.type !== 'submit') {
				return;
			}
			var msg = btn.getAttribute( 'data-kfvet-confirm' );
			if ( ! msg) {
				return;
			}
			if ( ! window.confirm( msg )) {
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		},
		true
	);
})();
