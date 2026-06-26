import { init as csInit, getWebWorkerManager } from '@cornerstonejs/core';
import { internal } from '@cornerstonejs/dicom-image-loader';
import wadouri from '@cornerstonejs/dicom-image-loader/wadouri';
import wadors from '@cornerstonejs/dicom-image-loader/wadors';

let bootstrapPromise = null;

/**
 * Initialize Cornerstone3D and register the DICOM loader with a fixed worker URL.
 *
 * @param {string} workerUrl Absolute URL to kennelflow-vet-decode-worker.js (from PHP).
 * @return {Promise<void>}
 */
export function bootstrapCornerstone3D( workerUrl ) {
	if ( ! workerUrl || 'string' !== typeof workerUrl ) {
		return Promise.reject( new Error( 'DICOM worker URL missing' ) );
	}

	if ( ! bootstrapPromise ) {
		bootstrapPromise = Promise.resolve().then( () => {
			if ( ! csInit() ) {
				throw new Error( 'Cornerstone3D init failed' );
			}

			internal.setOptions( { maxWebWorkers: 1 } );
			wadors.register();
			wadouri.register();

			const workerManager = getWebWorkerManager();
			workerManager.registerWorker(
				'dicomImageLoader',
				() => new Worker( workerUrl, { type: 'module' } ),
				{ maxWorkerInstances: 1 }
			);
		} );
	}

	return bootstrapPromise;
}
