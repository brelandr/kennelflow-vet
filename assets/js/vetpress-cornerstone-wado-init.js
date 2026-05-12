/**
 * Wires Cornerstone, dicomParser, and WADO image loader (depends on CDN bundles).
 *
 * @package KennelFlow_Vet
 */
( function () {
	'use strict';

	if (
		'undefined' === typeof window.cornerstone
		|| 'undefined' === typeof window.cornerstoneWADOImageLoader
		|| 'undefined' === typeof window.dicomParser
	) {
		return;
	}

	var cornerstone = window.cornerstone;
	var loader      = window.cornerstoneWADOImageLoader;
	var dicomParser = window.dicomParser;

	loader.external.cornerstone = cornerstone;
	loader.external.dicomParser = dicomParser;
	if ( loader.wadouri && typeof loader.wadouri.register === 'function' ) {
		loader.wadouri.register( cornerstone );
	}
}() );
