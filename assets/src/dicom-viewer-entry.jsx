import { createRoot } from 'react-dom/client';
import { DICOMViewerApp } from './DICOMViewer.jsx';
import './dicom-viewer.css';

const el = document.getElementById( 'kennelflow-vet-dicom-root' );
if ( el ) {
	const cfg = typeof window !== 'undefined' && window.kennelflowVetDicom ? window.kennelflowVetDicom : {};
	createRoot( el ).render( <DICOMViewerApp config={ cfg } /> );
}
