import { useCallback, useEffect, useRef, useState } from 'react';
import { RenderingEngine, Enums } from '@cornerstonejs/core';
import { bootstrapCornerstone3D } from './cornerstone3d-bootstrap.js';

/**
 * @typedef {{ id: number, title: string, url: string }} DicomAttachment
 * @typedef {{ viewXRay?: string, close?: string, zoom?: string, pan?: string, windowLevel?: string, zoomIn?: string, zoomOut?: string, noDicom?: string, viewerTitle?: string, loadError?: string }} DicomI18n
 */

const TOOL_ZOOM = 'zoom';
const TOOL_PAN = 'pan';
const TOOL_WL = 'wl';

const RENDERING_ENGINE_ID = 'kfvet-dicom-rendering-engine';

/**
 * Build a wadouri imageId for a WordPress attachment URL.
 *
 * @param {string} imageUrl Attachment URL.
 * @return {string}
 */
function wadouriImageId( imageUrl ) {
	return 'wadouri:' + imageUrl;
}

/**
 * Full-screen modal with Cornerstone3D stack viewport and radiology tools.
 *
 * @param {{ open: boolean, imageUrl: string | null, title: string, onClose: () => void, i18n: DicomI18n, workerUrl: string }} props
 */
function DICOMViewer( { open, imageUrl, title, onClose, i18n, workerUrl } ) {
	const wrapRef = useRef( null );
	const viewportRef = useRef( null );
	const viewportIdRef = useRef( 'kfvet-dicom-stack-viewport' );
	const renderingEngineRef = useRef( null );
	const stackViewportRef = useRef( null );
	const [ activeTool, setActiveTool ] = useState( TOOL_ZOOM );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );
	const dragRef = useRef( { active: false, lastX: 0, lastY: 0 } );

	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const onKey = ( e ) => {
			if ( 'Escape' === e.key ) {
				onClose();
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ open, onClose ] );

	useEffect( () => {
		if ( ! open || ! imageUrl ) {
			return;
		}

		const element = viewportRef.current;
		if ( ! element ) {
			setError( i18n.loadError || '' );
			return;
		}

		let cancelled = false;
		setLoading( true );
		setError( null );

		const viewportId = viewportIdRef.current;

		bootstrapCornerstone3D( workerUrl )
			.then( () => {
				if ( cancelled ) {
					return;
				}

				let engine = renderingEngineRef.current;
				if ( ! engine || engine.hasBeenDestroyed ) {
					engine = new RenderingEngine( RENDERING_ENGINE_ID );
					renderingEngineRef.current = engine;
				}

				engine.enableElement( {
					viewportId,
					element,
					type: Enums.ViewportType.STACK,
				} );

				const viewport = engine.getStackViewport( viewportId );
				stackViewportRef.current = viewport;

				const imageId = wadouriImageId( imageUrl );
				return viewport.setStack( [ imageId ] ).then( () => {
					if ( cancelled ) {
						return;
					}
					viewport.resetCamera();
					viewport.render();
					setLoading( false );
				} );
			} )
			.catch( () => {
				if ( cancelled ) {
					return;
				}
				setLoading( false );
				setError( i18n.loadError || '' );
			} );

		const onResize = () => {
			if ( cancelled || ! renderingEngineRef.current || renderingEngineRef.current.hasBeenDestroyed ) {
				return;
			}
			renderingEngineRef.current.resize();
		};
		window.addEventListener( 'resize', onResize );

		return () => {
			cancelled = true;
			window.removeEventListener( 'resize', onResize );
			stackViewportRef.current = null;
			const engine = renderingEngineRef.current;
			if ( engine && ! engine.hasBeenDestroyed ) {
				try {
					engine.disableElement( viewportId );
				} catch ( e ) {
					void e;
				}
			}
		};
	}, [ open, imageUrl, workerUrl, i18n.loadError ] );

	const getViewport = useCallback( () => {
		return stackViewportRef.current;
	}, [] );

	const renderViewport = useCallback( () => {
		const viewport = getViewport();
		if ( viewport ) {
			viewport.render();
		}
	}, [ getViewport ] );

	const applyZoom = useCallback(
		( factor ) => {
			const viewport = getViewport();
			if ( ! viewport ) {
				return;
			}
			const camera = viewport.getCamera();
			if ( ! camera.parallelScale ) {
				return;
			}
			camera.parallelScale = Math.min( 10000, Math.max( 0.01, camera.parallelScale / factor ) );
			viewport.setCamera( camera );
			renderViewport();
		},
		[ getViewport, renderViewport ]
	);

	const onWheel = useCallback(
		( e ) => {
			if ( activeTool !== TOOL_ZOOM ) {
				return;
			}
			e.preventDefault();
			const factor = e.deltaY > 0 ? 0.9 : 1.1;
			applyZoom( factor );
		},
		[ activeTool, applyZoom ]
	);

	const zoomBy = useCallback(
		( factor ) => {
			applyZoom( factor );
		},
		[ applyZoom ]
	);

	const onPointerDown = useCallback(
		( e ) => {
			if ( e.button !== 0 ) {
				return;
			}
			if ( activeTool !== TOOL_PAN && activeTool !== TOOL_WL ) {
				return;
			}
			dragRef.current = { active: true, lastX: e.clientX, lastY: e.clientY };
			e.currentTarget.setPointerCapture( e.pointerId );
		},
		[ activeTool ]
	);

	const onPointerMove = useCallback(
		( e ) => {
			if ( ! dragRef.current.active ) {
				return;
			}
			const dx = e.clientX - dragRef.current.lastX;
			const dy = e.clientY - dragRef.current.lastY;
			dragRef.current.lastX = e.clientX;
			dragRef.current.lastY = e.clientY;

			const viewport = getViewport();
			if ( ! viewport ) {
				return;
			}

			if ( activeTool === TOOL_PAN ) {
				const camera = viewport.getCamera();
				if ( camera.position && camera.focalPoint ) {
					camera.position[ 0 ] += dx;
					camera.position[ 1 ] += dy;
					camera.focalPoint[ 0 ] += dx;
					camera.focalPoint[ 1 ] += dy;
					viewport.setCamera( camera );
					renderViewport();
				}
			} else if ( activeTool === TOOL_WL ) {
				const props = viewport.getProperties();
				const voi = props.voiRange || { lower: -160, upper: 240 };
				viewport.setProperties( {
					voiRange: {
						lower: voi.lower + dy * 2,
						upper: Math.max( voi.lower + 1, voi.upper + dx * 2 ),
					},
				} );
				renderViewport();
			}
		},
		[ activeTool, getViewport, renderViewport ]
	);

	const onPointerUp = useCallback( ( e ) => {
		dragRef.current.active = false;
		try {
			e.currentTarget.releasePointerCapture( e.pointerId );
		} catch ( err ) {
			void err;
		}
	}, [] );

	if ( ! open ) {
		return null;
	}

	return (
		<div className="kennelflow-vet-dicom-modal" role="dialog" aria-modal="true" aria-label={ i18n.viewerTitle || 'DICOM' }>
			<div className="kennelflow-vet-dicom-modal-header">
				<h2>{ title || i18n.viewerTitle || 'DICOM' }</h2>
				<div className="kennelflow-vet-dicom-toolbar">
					<button
						type="button"
						className={ activeTool === TOOL_ZOOM ? 'is-active' : '' }
						onClick={ () => setActiveTool( TOOL_ZOOM ) }
					>
						{ i18n.zoom || 'Zoom' }
					</button>
					<button
						type="button"
						className={ activeTool === TOOL_PAN ? 'is-active' : '' }
						onClick={ () => setActiveTool( TOOL_PAN ) }
					>
						{ i18n.pan || 'Pan' }
					</button>
					<button
						type="button"
						className={ activeTool === TOOL_WL ? 'is-active' : '' }
						onClick={ () => setActiveTool( TOOL_WL ) }
					>
						{ i18n.windowLevel || 'Window / Level' }
					</button>
					<span className="kennelflow-vet-dicom-toolbar-spacer" aria-hidden="true" />
					<button type="button" onClick={ () => zoomBy( 1.15 ) } title={ i18n.zoomIn || '' }>
						+
					</button>
					<button type="button" onClick={ () => zoomBy( 1 / 1.15 ) } title={ i18n.zoomOut || '' }>
						−
					</button>
					<button type="button" onClick={ onClose }>
						{ i18n.close || 'Close' }
					</button>
				</div>
			</div>
			<div className="kennelflow-vet-dicom-viewport-wrap" ref={ wrapRef }>
				<div
					ref={ viewportRef }
					className="kennelflow-vet-dicom-viewport"
					onWheel={ onWheel }
					onPointerDown={ onPointerDown }
					onPointerMove={ onPointerMove }
					onPointerUp={ onPointerUp }
					onPointerCancel={ onPointerUp }
				/>
				{ loading && (
					<div className="kennelflow-vet-dicom-loading" aria-busy="true">
						…
					</div>
				) }
				{ error && <div className="kennelflow-vet-dicom-error">{ error }</div> }
			</div>
		</div>
	);
}

/**
 * Pet profile UI: DICOM rows + modal entry.
 *
 * @param {{ config: { attachments?: DicomAttachment[], i18n?: DicomI18n, workerUrl?: string } }} props
 */
export function DICOMViewerApp( { config } ) {
	const attachments = Array.isArray( config.attachments ) ? config.attachments : [];
	const i18n = config.i18n || {};
	const workerUrl = 'string' === typeof config.workerUrl ? config.workerUrl : '';

	const [ modalOpen, setModalOpen ] = useState( false );
	const [ activeUrl, setActiveUrl ] = useState( null );
	const [ activeTitle, setActiveTitle ] = useState( '' );

	const openViewer = useCallback( ( att ) => {
		setActiveUrl( att.url );
		setActiveTitle( att.title );
		setModalOpen( true );
	}, [] );

	const closeViewer = useCallback( () => {
		setModalOpen( false );
		setActiveUrl( null );
		setActiveTitle( '' );
	}, [] );

	if ( attachments.length < 1 ) {
		return <p className="kennelflow-vet-dicom-empty">{ i18n.noDicom || '' }</p>;
	}

	return (
		<>
			<table className="kennelflow-vet-dicom-table">
				<thead>
					<tr>
						<th scope="col">{ i18n.viewerTitle || 'DICOM' }</th>
						<th scope="col" style={ { width: '140px' } } />
					</tr>
				</thead>
				<tbody>
					{ attachments.map( ( a ) => (
						<tr key={ a.id }>
							<td>{ a.title }</td>
							<td>
								<button type="button" className="button button-secondary" onClick={ () => openViewer( a ) }>
									{ i18n.viewXRay || 'View X-Ray' }
								</button>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
			<DICOMViewer
				open={ modalOpen }
				imageUrl={ activeUrl }
				title={ activeTitle }
				onClose={ closeViewer }
				i18n={ i18n }
				workerUrl={ workerUrl }
			/>
		</>
	);
}
