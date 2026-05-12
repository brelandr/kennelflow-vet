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
				entry: 'assets/src/dicom-viewer-entry.jsx',
				name: 'KennelFlowVetDicomViewer',
				formats: [ 'iife' ],
				fileName: () => 'dicom-viewer.js',
			},
			rollupOptions: {
				output: {
					inlineDynamicImports: true,
					assetFileNames: 'dicom-viewer.[ext]',
				},
			},
		},
	}
);
