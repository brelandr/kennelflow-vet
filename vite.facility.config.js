import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig(
	{
		plugins: [ react() ],
		define: {
			// Browser bundles have no `process`; React and deps expect NODE_ENV at build time.
			'process.env.NODE_ENV': JSON.stringify( 'production' ),
		},
		build: {
			outDir: 'assets/dist',
			emptyOutDir: false,
			lib: {
				entry: 'assets/src/facility-settings.jsx',
				name: 'KennelFlowVetFacilitySettings',
				formats: [ 'iife' ],
				fileName: () => 'facility-settings.js',
			},
			rollupOptions: {
				output: {
					inlineDynamicImports: true,
					assetFileNames: 'facility-settings.[ext]',
				},
			},
		},
	}
);
