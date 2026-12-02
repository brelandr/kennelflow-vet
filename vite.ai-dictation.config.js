import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import {
	kennelflowVetWpReactExternal,
	kennelflowVetWpReactGlobals,
} from './scripts/wp-react-externals-vite.mjs';

const rootDir = path.dirname( fileURLToPath( import.meta.url ) );
const aiEntry = path.resolve( rootDir, 'assets/src/ai-dictation.js' );

export default defineConfig(
	{
		root: rootDir,
		plugins: [ react() ],
		define: {
			'process.env.NODE_ENV': JSON.stringify( 'production' ),
		},
		build: {
			outDir: 'assets/dist',
			emptyOutDir: false,
			lib: {
				entry: aiEntry,
				name: 'KennelFlowVetAIDictation',
				formats: [ 'iife' ],
				fileName: () => 'ai-dictation.js',
			},
			rollupOptions: {
				external: kennelflowVetWpReactExternal,
				output: {
					globals: kennelflowVetWpReactGlobals,
					inlineDynamicImports: true,
					assetFileNames: 'ai-dictation.[ext]',
				},
			},
		},
	}
);
