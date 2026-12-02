import React from 'react';

type RecordLinkPair = {
	view?: string;
	edit?: string;
};

export type CalendarRecordLinks = {
	booking?: RecordLinkPair;
	pet?: RecordLinkPair;
	owner?: RecordLinkPair;
	patient_history?: string;
};

export type BookingPopoverRow = {
	id: number;
	title?: string;
	pet_id?: number;
	pet_title?: string;
	owner_name?: string;
	start_gmt?: string;
	end_gmt?: string;
	status?: string;
	booking_kind?: string;
	room_title?: string;
	record_links?: CalendarRecordLinks;
};

function collectButtons(links: CalendarRecordLinks | undefined) {
	if (!links) {
		return [] as Array<{ url: string; label: string; primary?: boolean }>;
	}
	const buttons: Array<{ url: string; label: string; primary?: boolean }> = [];
	const booking = links.booking ?? {};
	const pet = links.pet ?? {};
	const owner = links.owner ?? {};

	if (booking.edit) {
		buttons.push({ url: booking.edit, label: 'Edit appointment', primary: true });
	} else if (booking.view) {
		buttons.push({ url: booking.view, label: 'View appointment', primary: true });
	}
	if (pet.edit) {
		buttons.push({ url: pet.edit, label: 'Edit pet' });
	} else if (pet.view) {
		buttons.push({ url: pet.view, label: 'View pet' });
	}
	if (links.patient_history) {
		buttons.push({ url: links.patient_history, label: 'Patient history' });
	}
	if (owner.edit) {
		buttons.push({ url: owner.edit, label: 'Edit owner' });
	} else if (owner.view) {
		buttons.push({ url: owner.view, label: 'View owner' });
	}
	return buttons;
}

function getSiteTimezone(): string {
	const settings =
		typeof window !== 'undefined' &&
		(window as Window & { kennelflowVetCalendar?: { siteTimezone?: string } }).kennelflowVetCalendar
			? (window as Window & { kennelflowVetCalendar?: { siteTimezone?: string } }).kennelflowVetCalendar
			: undefined;
	const tz = settings?.siteTimezone && typeof settings.siteTimezone === 'string' ? settings.siteTimezone.trim() : '';
	return tz || 'UTC';
}

function formatWhen(gmt: string | undefined): string {
	if (!gmt) {
		return '—';
	}
	const normalized = gmt.includes('T') ? gmt : gmt.replace(' ', 'T');
	const d = new Date(normalized.endsWith('Z') ? normalized : `${normalized}Z`);
	if (Number.isNaN(d.getTime())) {
		return gmt;
	}
	const timeZone = getSiteTimezone();
	try {
		return d.toLocaleString(undefined, { timeZone });
	} catch {
		return d.toLocaleString();
	}
}

type Props = {
	booking: BookingPopoverRow | null;
	onClose: () => void;
};

export function BookingEventPopover({ booking, onClose }: Props): React.ReactElement | null {
	if (!booking) {
		return null;
	}

	const buttons = collectButtons(booking.record_links);
	const title =
		booking.pet_title && booking.pet_title.trim() !== ''
			? booking.pet_title
			: booking.title && booking.title.trim() !== ''
				? booking.title
				: `Booking #${booking.id}`;

	return (
		<div className="kfvet-cal-popover-backdrop" role="presentation" onClick={onClose}>
			<div
				className="kfvet-cal-popover"
				role="dialog"
				aria-modal="true"
				aria-label="Booking details"
				onClick={(e) => e.stopPropagation()}
			>
				<div className="kfvet-cal-popover__header">
					<h2 className="kfvet-cal-popover__title">{title}</h2>
					<button type="button" className="kfvet-cal-popover__close" onClick={onClose} aria-label="Close">
						×
					</button>
				</div>
				<div className="kfvet-cal-popover__body">
					<p className="kfvet-cal-popover__line">
						<strong>Owner</strong> {booking.owner_name && booking.owner_name.trim() !== '' ? booking.owner_name : '—'}
					</p>
					{booking.room_title ? (
						<p className="kfvet-cal-popover__line">
							<strong>Room</strong> {booking.room_title}
						</p>
					) : null}
					<p className="kfvet-cal-popover__line">
						<strong>Status</strong> {booking.status && booking.status.trim() !== '' ? booking.status : '—'}
					</p>
					<p className="kfvet-cal-popover__line">
						<strong>When</strong>
						<br />
						{formatWhen(booking.start_gmt)} → {formatWhen(booking.end_gmt)}
					</p>
					{buttons.length > 0 ? (
						<div className="kfvet-cal-popover__actions">
							{buttons.map((btn) => (
								<a
									key={`${btn.label}:${btn.url}`}
									href={btn.url}
									className={btn.primary ? 'button button-primary' : 'button button-secondary'}
									target="_blank"
									rel="noopener noreferrer"
								>
									{btn.label}
								</a>
							))}
						</div>
					) : null}
				</div>
			</div>
		</div>
	);
}
