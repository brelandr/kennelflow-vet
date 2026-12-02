import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import {
	kennelflowVetWpReactExternal,
	kennelflowVetWpReactGlobals,
} from './scripts/wp-react-externals-vite.mjs';

const rootDir = path.dirname( fileURLToPath( import.meta.url ) );
const dicomEntry = path.resolve( rootDir, 'assets/src/dicom-viewer-entry.jsx' );

export default defineConfig(
	{
		root: rootDir,
		plugins: [ react() ],
		define: {
			'process.env.NODE_ENV': JSON.stringify( 'production' ),
		},
		worker: {
			format: 'es',
			rollupOptions: {
				output: {
					entryFileNames: 'kennelflow-vet-decode-worker.js',
					inlineDynamicImports: true,
				},
			},
		},
		optimizeDeps: {
			exclude: [ '@cornerstonejs/core', '@cornerstonejs/dicom-image-loader' ],
		},
		build: {
			outDir: 'assets/dist',
			emptyOutDir: false,
			lib: {
				entry: dicomEntry,
				name: 'KennelFlowVetDicomViewer',
				formats: [ 'iife' ],
				fileName: () => 'dicom-viewer.js',
			},
			rollupOptions: {
				external: kennelflowVetWpReactExternal,
				output: {
					globals: kennelflowVetWpReactGlobals,
					inlineDynamicImports: true,
					assetFileNames: 'dicom-viewer.[ext]',
				},
			},
		},
	}
);
