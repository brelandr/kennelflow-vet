/**
 * EMR admin: jQuery UI autocomplete for pet pickers (no 200-pet cap).
 */
( function ( $ ) {
	'use strict';

	function restUrlWithArgs( base, params ) {
		var url = base;
		var q   = [];
		if ( params.search !== undefined && params.search !== null ) {
			q.push( 'search=' + encodeURIComponent( params.search ) );
		}
		if ( params.include ) {
			q.push( 'include=' + encodeURIComponent( params.include ) );
		}
		if ( params.per_page ) {
			q.push( 'per_page=' + encodeURIComponent( String( params.per_page ) ) );
		}
		if ( q.length ) {
			url += ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + q.join( '&' );
		}
		return url;
	}

	function initPicker( $wrap ) {
		var $hidden  = $wrap.find( '.kennelflow-vet-emr-pet-id' );
		var $search  = $wrap.find( '.kennelflow-vet-emr-pet-search' );
		var allowAll = $wrap.data( 'allow-all' ) === 1 || $wrap.data( 'allow-all' ) === '1';
		var required = $wrap.data( 'required' ) === 1 || $wrap.data( 'required' ) === '1';
		var minLen   = 2;
		var perPage  = 30;

		$search.autocomplete(
			{
				minLength: minLen,
				delay: 300,
				source: function ( request, response ) {
					var term       = ( request.term || '' ).trim();
					var includeVal = $hidden.val();
					var include    = '';
					if ( includeVal && parseInt( includeVal, 10 ) > 0 ) {
						include = String( includeVal );
					}
					if ( term.length > 0 && term.length < minLen ) {
						response( [] );
						return;
					}
					var url = restUrlWithArgs(
						kennelflowVetEmrPetSearch.restUrl,
						{
							search: term,
							include: include,
							per_page: perPage
							}
					);
						$.ajax(
							{
								url: url,
								headers: {
									'X-WP-Nonce': kennelflowVetEmrPetSearch.nonce
								}
							}
						)
							.done(
								function ( data ) {
									if ( ! data || ! data.items ) {
											response( [] );
											return;
									}
									response(
										$.map(
											data.items,
											function ( item ) {
												return {
													label: item.title + ' (#' + item.id + ')',
													value: item.title,
													id: item.id
												};
											}
										)
									);
								}
							)
							.fail(
								function () {
									response( [] );
								}
							);
				},
				select: function ( event, ui ) {
					event.preventDefault();
					$hidden.val( String( ui.item.id ) );
					$search.val( ui.item.value );
					return false;
				},
				focus: function () {
					return false;
				}
			}
		);

		$wrap.find( '.kennelflow-vet-emr-pet-clear' ).on(
			'click',
			function ( e ) {
				e.preventDefault();
				$hidden.val( allowAll ? '0' : '' );
				$search.val( '' );
			}
		);

		if ( allowAll ) {
			$search.on(
				'blur',
				function () {
					if ( '' === $.trim( $search.val() ) ) {
						$hidden.val( '0' );
					}
				}
			);
		}

		$wrap.closest( 'form' ).on(
			'submit',
			function ( e ) {
				if ( ! required ) {
					return;
				}
				var v = $hidden.val();
				if ( ! v || '0' === String( v ) ) {
					e.preventDefault();
					if ( window.KFToast ) {
						KFToast.show( kennelflowVetEmrPetSearch.i18n.selectPet, { type: 'warning' } );
					}
				}
			}
		);
	}

	$(
		function () {
			$( '.kennelflow-vet-emr-pet-picker' ).each(
				function () {
					initPicker( $( this ) );
				}
			);
		}
	);
}( jQuery ) );
