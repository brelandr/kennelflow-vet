/**
 * Copies Cornerstone / dicom-parser / WADO UMD builds into assets/vendor/cornerstone/ for self-hosted admin loads.
 *
 * @package KennelFlow_Vet
 */
import { copyFileSync, mkdirSync, existsSync } from 'fs';
import { fileURLToPath } from 'url';
import { dirname, join } from 'path';

const __dirname = dirname( fileURLToPath( import.meta.url ) );
const root = join( __dirname, '..' );
const out = join( root, 'assets', 'vendor', 'cornerstone' );

const files = [
	[ 'node_modules/cornerstone-core/dist/cornerstone.min.js', 'cornerstone.min.js' ],
	[ 'node_modules/dicom-parser/dist/dicomParser.min.js', 'dicomParser.min.js' ],
	[
		'node_modules/cornerstone-wado-image-loader/dist/cornerstoneWADOImageLoader.bundle.min.js',
		'cornerstoneWADOImageLoader.bundle.min.js',
	],
];

mkdirSync( out, { recursive: true } );

for ( const [ rel, name ] of files ) {
	const src = join( root, rel );
	const dest = join( out, name );
	if ( ! existsSync( src ) ) {
		console.error( 'Missing:', rel );
		process.exit( 1 );
	}
	copyFileSync( src, dest );
}

console.log( 'OK: assets/vendor/cornerstone/ updated.' );
