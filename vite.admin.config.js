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
			// Must stay false: a standalone `vite build --config vite.admin.config.js` must not delete
			// facility-settings.* / booking-wizard.* produced by other configs (same outDir).
			emptyOutDir: false,
			lib: {
				entry: 'assets/src/admin-calendar.jsx',
				name: 'KennelFlowVetAdminCalendar',
				formats: [ 'iife' ],
				fileName: () => 'admin-calendar.js',
			},
			rollupOptions: {
				output: {
					inlineDynamicImports: true,
					assetFileNames: 'admin-calendar.[ext]',
				},
			},
		},
	}
);
