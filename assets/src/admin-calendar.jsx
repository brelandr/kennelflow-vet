import React from 'react';
import { createRoot } from 'react-dom/client';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import interactionPlugin from '@fullcalendar/interaction';

import './admin-calendar-fc.css';

function mysqlUtcToIso( s ) {
	if ( ! s || typeof s !== 'string' ) {
		return '';
	}
	const t = s.trim();
	return t.includes( 'T' ) ? t : t.replace( ' ', 'T' ) + 'Z';
}

function AdminCalendarApp() {
	const cfg = typeof window !== 'undefined' ? window.kennelflowVetCalendar || {} : {};
	const [ events, setEvents ] = React.useState( [] );
	const [ err, setErr ] = React.useState( null );

	const loadRange = React.useCallback(
		async ( start, end ) => {
			setErr( null );
			const startUtc = new Date( start ).toISOString().slice( 0, 19 ).replace( 'T', ' ' );
			const endUtc = new Date( end ).toISOString().slice( 0, 19 ).replace( 'T', ' ' );
			const url =
				cfg.restUrl +
				'?start=' +
				encodeURIComponent( startUtc ) +
				'&end=' +
				encodeURIComponent( endUtc );
			const r = await fetch( url, {
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': cfg.nonce,
					Accept: 'application/json',
				},
			} );
			if ( ! r.ok ) {
				throw new Error( 'HTTP ' + r.status );
			}
			const data = await r.json();
			const rows = data.bookings || [];
			return rows.map( ( b ) => ( {
				id: String( b.id ),
				title:
					( b.pet_title || '' ) +
					' — ' +
					( b.room_title || '' ) +
					( b.booking_kind && b.booking_kind !== 'boarding'
						? ' (' + b.booking_kind + ')'
						: '' ),
				start: mysqlUtcToIso( b.start_gmt ),
				end: mysqlUtcToIso( b.end_gmt ),
				extendedProps: { status: b.status },
			} ) );
		},
		[ cfg.nonce, cfg.restUrl ]
	);

	return (
		<div className="kennelflow-vet-fc-wrap">
			{ err && (
				<div className="notice notice-error">
					<p>{ err }</p>
				</div>
			) }
			<FullCalendar
				plugins={ [ dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin ] }
				initialView="dayGridMonth"
				headerToolbar={ {
					left: 'prev,next today',
					center: 'title',
					right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek',
				} }
				height="auto"
				events={ events }
				datesSet={ async ( arg ) => {
					try {
						const evs = await loadRange( arg.start, arg.end );
						setEvents( evs );
					} catch ( e ) {
						setErr( e.message || String( e ) );
						setEvents( [] );
					}
				} }
				eventTimeFormat={ { hour: '2-digit', minute: '2-digit', hour12: false } }
				displayEventTime={ true }
			/>
		</div>
	);
}

const rootEl = document.getElementById( 'kennelflow-vet-calendar-root' );
if ( rootEl ) {
	createRoot( rootEl ).render( <AdminCalendarApp /> );
}
