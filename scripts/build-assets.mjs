#!/usr/bin/env node
/**
 * Bundles KennelFlow Vet React apps into assets/dist (single file per entry, no runtime chunks).
 * React / ReactDOM / jsx-runtime are WordPress script externals (not inlined).
 */
import * as esbuild from 'esbuild';
import { dirname, resolve } from 'path';
import { fileURLToPath } from 'url';
import { kennelflowVetWpReactExternalsPlugin } from './wp-react-externals-esbuild.mjs';

const __dirname = dirname( fileURLToPath( import.meta.url ) );
const root = resolve( __dirname, '..' );

const watch = process.argv.includes( '--watch' );

async function run() {
	const ctx = await esbuild.context( {
		entryPoints: {
			'booking-wizard': resolve( root, 'assets/src/booking-wizard/main.tsx' ),
			'facility-settings': resolve( root, 'assets/src/facility-settings/main.tsx' ),
			'admin-calendar': resolve( root, 'assets/src/admin-calendar/main.tsx' ),
		},
		outdir: resolve( root, 'assets/dist' ),
		entryNames: '[name]',
		assetNames: '[name]',
		bundle: true,
		minify: true,
		sourcemap: false,
		format: 'iife',
		platform: 'browser',
		target: [ 'es2019' ],
		logLevel: 'info',
		jsx: 'automatic',
		loader: { '.tsx': 'tsx', '.ts': 'ts', '.css': 'css' },
		plugins: [ kennelflowVetWpReactExternalsPlugin() ],
		define: {
			'process.env.NODE_ENV': '"production"',
		},
	} );

	if ( watch ) {
		await ctx.watch();
		console.log( 'Watching assets/src for changes…' );
		return;
	}

	await ctx.rebuild();
	await ctx.dispose();
}

run().catch( ( err ) => {
	console.error( err );
	process.exit( 1 );
} );
