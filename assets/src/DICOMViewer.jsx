import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * @typedef {{ id: number, title: string, url: string }} DicomAttachment
 * @typedef {{ viewXRay?: string, close?: string, zoom?: string, pan?: string, windowLevel?: string, zoomIn?: string, zoomOut?: string, noDicom?: string, viewerTitle?: string, loadError?: string }} DicomI18n
 */

const TOOL_ZOOM = 'zoom';
const TOOL_PAN = 'pan';
const TOOL_WL = 'wl';

/**
 * Full-screen modal with Cornerstone canvas and radiology tools.
 *
 * @param {{ open: boolean, imageUrl: string | null, title: string, onClose: () => void, i18n: DicomI18n }} props
 */
function DICOMViewer( { open, imageUrl, title, onClose, i18n } ) {
	const wrapRef = useRef( null );
	const viewportRef = useRef( null );
	const [ activeTool, setActiveTool ] = useState( TOOL_ZOOM );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );
	const dragRef = useRef( { active: false, lastX: 0, lastY: 0 } );

	const getCornerstone = useCallback( () => {
		return typeof window !== 'undefined' ? window.cornerstone : null;
	}, [] );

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

		const el = viewportRef.current;
		const cs = getCornerstone();
		if ( ! el || ! cs ) {
			setError( i18n.loadError || '' );
			return;
		}

		let cancelled = false;
		setLoading( true );
		setError( null );

		const imageId = 'wadouri:' + encodeURIComponent( imageUrl );

		cs.enable( el );

		cs.loadImage( imageId )
			.then( ( image ) => {
				if ( cancelled ) {
					return;
				}
				cs.displayImage( el, image );
				setLoading( false );
			} )
			.catch( () => {
				if ( cancelled ) {
					return;
				}
				setLoading( false );
				setError( i18n.loadError || '' );
			} );

		const onResize = () => {
			if ( cancelled || ! viewportRef.current ) {
				return;
			}
			cs.resize( viewportRef.current );
		};
		window.addEventListener( 'resize', onResize );

		return () => {
			cancelled = true;
			window.removeEventListener( 'resize', onResize );
			try {
				cs.disable( el );
			} catch ( e ) {
				void e;
			}
		};
	}, [ open, imageUrl, getCornerstone, i18n.loadError ] );

	const applyViewport = useCallback(
		( fn ) => {
			const el = viewportRef.current;
			const cs = getCornerstone();
			if ( ! el || ! cs ) {
				return;
			}
			const viewport = cs.getViewport( el );
			if ( ! viewport ) {
				return;
			}
			fn( viewport );
			cs.setViewport( el, viewport );
		},
		[ getCornerstone ]
	);

	const onWheel = useCallback(
		( e ) => {
			if ( activeTool !== TOOL_ZOOM ) {
				return;
			}
			e.preventDefault();
			const delta = e.deltaY;
			applyViewport( ( v ) => {
				const factor = delta > 0 ? 0.9 : 1.1;
				v.scale = Math.min( 40, Math.max( 0.05, ( v.scale || 1 ) * factor ) );
			} );
		},
		[ activeTool, applyViewport ]
	);

	const zoomBy = useCallback(
		( factor ) => {
			applyViewport( ( v ) => {
				v.scale = Math.min( 40, Math.max( 0.05, ( v.scale || 1 ) * factor ) );
			} );
		},
		[ applyViewport ]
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

			if ( activeTool === TOOL_PAN ) {
				applyViewport( ( v ) => {
					if ( ! v.translation ) {
						v.translation = { x: 0, y: 0 };
					}
					v.translation.x += dx;
					v.translation.y += dy;
				} );
			} else if ( activeTool === TOOL_WL ) {
				applyViewport( ( v ) => {
					if ( ! v.voi ) {
						v.voi = { windowWidth: 400, windowCenter: 40 };
					}
					v.voi.windowWidth = Math.max( 1, v.voi.windowWidth + dx * 2 );
					v.voi.windowCenter += dy * 2;
				} );
			}
		},
		[ activeTool, applyViewport ]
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
 * @param {{ config: { attachments?: DicomAttachment[], i18n?: DicomI18n } }} props
 */
export function DICOMViewerApp( { config } ) {
	const attachments = Array.isArray( config.attachments ) ? config.attachments : [];
	const i18n = config.i18n || {};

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
			/>
		</>
	);
}
