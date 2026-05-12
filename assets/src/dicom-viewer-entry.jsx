import { createRoot } from 'react-dom/client';
import { DICOMViewerApp } from './DICOMViewer.jsx';
import './dicom-viewer.css';

const el = document.getElementById( 'vetpress-dicom-root' );
if ( el ) {
	const cfg = typeof window !== 'undefined' && window.vetpressDicom ? window.vetpressDicom : {};
	createRoot( el ).render( <DICOMViewerApp config={ cfg } /> );
}
