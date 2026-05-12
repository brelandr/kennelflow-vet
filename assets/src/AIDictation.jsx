import { useCallback, useEffect, useRef, useState } from 'react';

const SOAP_IDS = {
	subjective: [ 'kennelflow-vet-encounter-new-subjective', 'kennelflow-vet-encounter-edit-subjective' ],
	objective: [ 'kennelflow-vet-encounter-new-objective', 'kennelflow-vet-encounter-edit-objective' ],
	assessment: [ 'kennelflow-vet-encounter-new-assessment', 'kennelflow-vet-encounter-edit-assessment' ],
	plan: [ 'kennelflow-vet-encounter-new-plan', 'kennelflow-vet-encounter-edit-plan' ],
};

function applySoapToForm( data ) {
	if ( ! data || typeof data !== 'object' ) {
		return;
	}
	Object.keys( SOAP_IDS ).forEach( ( key ) => {
		const val = data[ key ] != null ? String( data[ key ] ) : '';
		SOAP_IDS[ key ].forEach( ( id ) => {
			const el = document.getElementById( id );
			if ( el ) {
				el.value = val;
			}
		} );
	} );
}

function pickMimeType() {
	if ( typeof MediaRecorder === 'undefined' || ! MediaRecorder.isTypeSupported ) {
		return '';
	}
	const candidates = [
		'audio/webm;codecs=opus',
		'audio/webm',
		'audio/mp4',
	];
	for ( let i = 0; i < candidates.length; i += 1 ) {
		if ( MediaRecorder.isTypeSupported( candidates[ i ] ) ) {
			return candidates[ i ];
		}
	}
	return '';
}

function extensionForMime( mime ) {
	if ( ! mime ) {
		return 'webm';
	}
	if ( mime.indexOf( 'mp4' ) !== -1 ) {
		return 'm4a';
	}
	return 'webm';
}

/**
 * @param {{ i18n?: Record<string, string> }} props
 */
export function AIDictation( { i18n = {} } ) {
	const t = useCallback(
		( key, fallback ) => {
			if ( i18n && typeof i18n[ key ] === 'string' && i18n[ key ] !== '' ) {
				return i18n[ key ];
			}
			return fallback;
		},
		[ i18n ]
	);

	const [ recording, setRecording ] = useState( false );
	const [ processing, setProcessing ] = useState( false );
	const [ error, setError ] = useState( '' );

	const mediaStreamRef = useRef( null );
	const mediaRecorderRef = useRef( null );
	const chunksRef = useRef( [] );

	useEffect( () => {
		return () => {
			if ( mediaStreamRef.current ) {
				mediaStreamRef.current.getTracks().forEach( ( track ) => track.stop() );
				mediaStreamRef.current = null;
			}
		};
	}, [] );

	const stopTracks = () => {
		if ( mediaStreamRef.current ) {
			mediaStreamRef.current.getTracks().forEach( ( track ) => track.stop() );
			mediaStreamRef.current = null;
		}
	};

	const uploadBlob = async ( blob ) => {
		const cfg = typeof window !== 'undefined' && window.kennelflowVetAiDictation ? window.kennelflowVetAiDictation : {};
		const restUrl = typeof cfg.restUrl === 'string' ? cfg.restUrl : '';
		const nonce = typeof cfg.nonce === 'string' ? cfg.nonce : '';

		if ( ! restUrl ) {
			setError( t( 'apiError', 'Request failed.' ) );
			setProcessing( false );
			return;
		}

		const ext = extensionForMime( blob.type );
		const formData = new FormData();
		formData.append( 'file', blob, `dictation.${ ext }` );

		let res;
		try {
			res = await fetch( restUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': nonce,
				},
				body: formData,
			} );
		} catch ( e ) {
			setError( t( 'apiError', 'AI processing failed.' ) );
			setProcessing( false );
			return;
		}

		let body;
		try {
			body = await res.json();
		} catch ( e2 ) {
			setError( t( 'apiError', 'AI processing failed.' ) );
			setProcessing( false );
			return;
		}

		if ( ! res.ok ) {
			const msg =
				body && typeof body.message === 'string'
					? body.message
					: t( 'apiError', 'AI processing failed.' );
			setError( msg );
			setProcessing( false );
			return;
		}

		applySoapToForm( body );
		setProcessing( false );
	};

	const onStop = () => {
		const rec = mediaRecorderRef.current;
		if ( rec && rec.state !== 'inactive' ) {
			try {
				rec.stop();
			} catch ( e ) {
				setError( t( 'apiError', 'AI processing failed.' ) );
				setRecording( false );
			}
		} else {
			setRecording( false );
		}
	};

	const onDataAvailable = ( ev ) => {
		if ( ev.data && ev.data.size > 0 ) {
			chunksRef.current.push( ev.data );
		}
	};

	const onStopComplete = async () => {
		setRecording( false );
		stopTracks();
		const chunks = chunksRef.current;
		chunksRef.current = [];
		const rec = mediaRecorderRef.current;
		mediaRecorderRef.current = null;
		const mime = rec && rec.mimeType ? rec.mimeType : 'audio/webm';
		const blob = new Blob( chunks, { type: mime } );

		if ( ! blob || blob.size < 1 ) {
			setError( t( 'noAudio', 'No audio was captured.' ) );
			return;
		}

		setProcessing( true );
		setError( '' );
		await uploadBlob( blob );
	};

	const startRecording = async () => {
		setError( '' );

		if ( typeof navigator === 'undefined' || ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia ) {
			setError( t( 'notSupported', 'Recording is not supported in this browser.' ) );
			return;
		}

		if ( typeof MediaRecorder === 'undefined' ) {
			setError( t( 'notSupported', 'Recording is not supported in this browser.' ) );
			return;
		}

		let stream;
		try {
			stream = await navigator.mediaDevices.getUserMedia( { audio: true } );
		} catch ( err ) {
			setError( t( 'micDenied', 'Microphone access was denied.' ) );
			return;
		}

		mediaStreamRef.current = stream;
		chunksRef.current = [];

		const mimeType = pickMimeType();
		let recorder;
		try {
			recorder = mimeType ? new MediaRecorder( stream, { mimeType } ) : new MediaRecorder( stream );
		} catch ( err2 ) {
			stopTracks();
			setError( t( 'notSupported', 'Recording is not supported in this browser.' ) );
			return;
		}

		mediaRecorderRef.current = recorder;
		recorder.ondataavailable = onDataAvailable;
		recorder.onstop = onStopComplete;

		try {
			recorder.start( 100 );
		} catch ( err3 ) {
			stopTracks();
			setError( t( 'notSupported', 'Recording is not supported in this browser.' ) );
			return;
		}

		setRecording( true );
	};

	const stopRecording = () => {
		onStop();
	};

	let statusText = '';
	if ( processing ) {
		statusText = t( 'processing', 'Processing with AI…' );
	}

	return (
		<div className="kennelflow-vet-ai-dictation">
			<button
				type="button"
				className={
					recording
						? 'kennelflow-vet-ai-dictation__btn kennelflow-vet-ai-dictation__btn--recording'
						: 'kennelflow-vet-ai-dictation__btn'
				}
				onClick={ startRecording }
				disabled={ recording || processing }
			>
				{ t( 'startRecording', 'Start recording' ) }
			</button>
			<button
				type="button"
				className="kennelflow-vet-ai-dictation__btn"
				onClick={ stopRecording }
				disabled={ ! recording || processing }
			>
				{ t( 'stopRecording', 'Stop recording' ) }
			</button>
			{ statusText ? <p className="kennelflow-vet-ai-dictation__status">{ statusText }</p> : null }
			{ error ? <p className="kennelflow-vet-ai-dictation__status kennelflow-vet-ai-dictation__error">{ error }</p> : null }
		</div>
	);
}
