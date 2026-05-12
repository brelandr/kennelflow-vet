import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig(
	{
		plugins: [ react() ],
		define: {
			'process.env.NODE_ENV': JSON.stringify( 'production' ),
		},
		build: {
			outDir: 'assets/dist',
			emptyOutDir: false,
			lib: {
				entry: 'assets/src/booking-wizard.jsx',
				name: 'KennelFlowVetBookingWizard',
				formats: [ 'iife' ],
				fileName: () => 'booking-wizard.js',
			},
			rollupOptions: {
				output: {
					inlineDynamicImports: true,
					assetFileNames: 'booking-wizard.[ext]',
				},
			},
		},
	}
);
