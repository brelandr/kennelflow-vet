import { createRoot } from 'react-dom/client';
import { AIDictation } from './AIDictation.jsx';
import './ai-dictation.css';

const el = document.getElementById( 'kennelflow-vet-ai-dictation-root' );
if ( el ) {
	const cfg = typeof window !== 'undefined' && window.kennelflowVetAiDictation ? window.kennelflowVetAiDictation : {};
	const i18n = cfg && typeof cfg.i18n === 'object' ? cfg.i18n : {};
	createRoot( el ).render( <AIDictation i18n={ i18n } /> );
}
