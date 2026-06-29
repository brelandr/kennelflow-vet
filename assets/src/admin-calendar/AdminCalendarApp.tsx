import React, { useMemo, useState } from 'react';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import interactionPlugin from '@fullcalendar/interaction';
import type { EventClickArg, EventInput } from '@fullcalendar/core';
import { BookingEventPopover, type BookingPopoverRow } from './BookingEventPopover';

declare global {
	interface Window {
		kennelflowVetCalendar?: {
			restUrl: string;
			nonce: string;
		};
	}
}

interface BookingRow extends BookingPopoverRow {
	title: string;
}

export function AdminCalendarApp(): React.ReactElement {
	const cfg = {
		restUrl: '',
		nonce: '',
		...(typeof window !== 'undefined' ? window.kennelflowVetCalendar : undefined),
	};

	const [selected, setSelected] = useState<BookingPopoverRow | null>(null);

	const eventSource = useMemo(
		() => ({
			events: async (
				info: { startStr: string; endStr: string },
				successCallback: (events: EventInput[]) => void,
				failureCallback: (err: Error) => void
			) => {
				try {
					const startUtc = rangeToUtcMysql(info.startStr);
					const endUtc = rangeToUtcMysql(info.endStr);
					const url =
						cfg.restUrl +
						'?start=' +
						encodeURIComponent(startUtc) +
						'&end=' +
						encodeURIComponent(endUtc);
					const res = await fetch(url, {
						credentials: 'same-origin',
						headers: {
							'X-WP-Nonce': cfg.nonce ?? '',
							Accept: 'application/json',
						},
					});
					if (!res.ok) throw new Error('HTTP ' + res.status);
					const data = (await res.json()) as { bookings?: BookingRow[] };
					const rows = Array.isArray(data.bookings) ? data.bookings : [];
					const events: EventInput[] = rows.map((b) => ({
						id: String(b.id),
						title: b.title || `Booking #${b.id}`,
						start: mysqlUtcToIso(b.start_gmt),
						end: mysqlUtcToIso(b.end_gmt),
						extendedProps: b,
					}));
					successCallback(events);
				} catch (e) {
					failureCallback(e instanceof Error ? e : new Error(String(e)));
				}
			},
		}),
		[cfg.nonce, cfg.restUrl]
	);

	return (
		<div className="kfvet-fc-wrap">
			<FullCalendar
				plugins={[dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin]}
				initialView="dayGridMonth"
				headerToolbar={{
					left: 'prev,next today',
					center: 'title',
					right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek',
				}}
				height="auto"
				nowIndicator
				eventSources={[eventSource]}
				eventClick={(info: EventClickArg) => {
					info.jsEvent.preventDefault();
					const row = info.event.extendedProps as BookingRow;
					const parsedId = parseInt(String(info.event.id), 10);
					setSelected({
						...row,
						id: row.id ?? (Number.isNaN(parsedId) ? 0 : parsedId),
					});
				}}
			/>
			<BookingEventPopover booking={selected} onClose={() => setSelected(null)} />
		</div>
	);
}

function mysqlUtcToIso(gmt: string): string {
	if (!gmt) return '';
	const normalized = gmt.includes('T') ? gmt.replace('T', ' ') : gmt;
	return normalized.replace(' ', 'T') + 'Z';
}

/** Match REST `start` / `end` query params (Y-m-d H:i:s UTC). */
function rangeToUtcMysql(value: string): string {
	return new Date(value).toISOString().slice(0, 19).replace('T', ' ');
}
