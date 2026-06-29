const DAY_KEYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'] as const;

type DayKey = (typeof DAY_KEYS)[number];

export interface BoardingHoursValidation {
	ok: boolean;
	message: string;
	field: 'start' | 'end' | '';
}

function dayKeyFromDatetimeLocal(value: string): DayKey | '' {
	if (!value) {
		return '';
	}
	const d = new Date(value);
	if (Number.isNaN(d.getTime())) {
		return '';
	}
	return DAY_KEYS[d.getDay()];
}

function minutesFromDatetimeLocal(value: string): number {
	const d = new Date(value);
	return d.getHours() * 60 + d.getMinutes();
}

function hhmmToMinutes(hhmm: string): number {
	const parts = hhmm.split(':');
	const h = parseInt(parts[0] || '0', 10) || 0;
	const m = parseInt(parts[1] || '0', 10) || 0;
	return Math.max(0, Math.min(24 * 60, h * 60 + m));
}

function asRecord(value: unknown): Record<string, unknown> {
	return value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: {};
}

function dayRow(cfg: Record<string, unknown>, day: DayKey): Record<string, unknown> {
	if (cfg.boarding_rules_enabled && cfg.boarding_daily) {
		const daily = asRecord(cfg.boarding_daily);
		return asRecord(daily[day]);
	}
	const weekly = asRecord(cfg.weekly);
	return asRecord(weekly[day]);
}

/** Human-readable hours hint for the check-in/out fields. */
export function getDropOffHoursHint(cfg: Record<string, unknown>, startLocal: string): string {
	const day = dayKeyFromDatetimeLocal(startLocal);
	if (!day) {
		return '';
	}
	const row = dayRow(cfg, day);
	if (row.closed) {
		return 'Check-in day: facility closed — choose another date.';
	}
	if (cfg.boarding_rules_enabled && cfg.boarding_daily) {
		const ds = String(row.drop_start || '07:00');
		const de = String(row.drop_end || '10:00');
		return 'Allowed check-in window: ' + ds + '–' + de;
	}
	const open = String(row.open || '09:00');
	const close = String(row.close || '17:00');
	return 'Allowed check-in hours: ' + open + '–' + close;
}

export function getPickUpHoursHint(cfg: Record<string, unknown>, endLocal: string): string {
	const day = dayKeyFromDatetimeLocal(endLocal);
	if (!day) {
		return '';
	}
	const row = dayRow(cfg, day);
	if (row.closed) {
		return 'Check-out day: facility closed — choose another date.';
	}
	if (cfg.boarding_rules_enabled && cfg.boarding_daily) {
		const ps = String(row.pick_start || '12:00');
		const pe = String(row.pick_end || '18:00');
		return 'Allowed check-out window: ' + ps + '–' + pe;
	}
	const open = String(row.open || '09:00');
	const close = String(row.close || '17:00');
	return 'Allowed check-out hours: ' + open + '–' + close;
}

/** Client-side preview of facility hours (server validates on submit). */
export function validateBoardingTimesLocally(
	cfg: Record<string, unknown> | null,
	startLocal: string,
	endLocal: string,
	options?: { emergencyDrop?: boolean; extendedPickup?: boolean }
): BoardingHoursValidation {
	if (!cfg || !cfg.enabled) {
		return { ok: true, message: '', field: '' };
	}
	if (!startLocal || !endLocal) {
		return { ok: true, message: '', field: '' };
	}

	const startDay = dayKeyFromDatetimeLocal(startLocal);
	const endDay = dayKeyFromDatetimeLocal(endLocal);
	if (!startDay || !endDay) {
		return { ok: false, message: 'Enter valid check-in and check-out times.', field: '' };
	}

	const startM = minutesFromDatetimeLocal(startLocal);
	const endM = minutesFromDatetimeLocal(endLocal);
	const startRow = dayRow(cfg, startDay);
	const endRow = dayRow(cfg, endDay);
	const emergencyDrop = !!options?.emergencyDrop;
	const extendedPickup = !!options?.extendedPickup;

	if (startRow.closed) {
		return {
			ok: false,
			message: 'The facility is closed on your check-in day.',
			field: 'start',
		};
	}
	if (endRow.closed) {
		return {
			ok: false,
			message: 'The facility is closed on your check-out day.',
			field: 'end',
		};
	}

	if (cfg.boarding_rules_enabled && cfg.boarding_daily) {
		const ds = hhmmToMinutes(String(startRow.drop_start || '07:00'));
		const de = hhmmToMinutes(String(startRow.drop_end || '10:00'));
		if (startM < ds && !emergencyDrop) {
			return {
				ok: false,
				message:
					'Check-in is outside the drop-off window (' +
					String(startRow.drop_start || '07:00') +
					'–' +
					String(startRow.drop_end || '10:00') +
					'). Adjust the time or enable emergency drop-off on the next step if offered.',
				field: 'start',
			};
		}
		if (startM > de) {
			return {
				ok: false,
				message:
					'Check-in is after the drop-off window (' +
					String(startRow.drop_start || '07:00') +
					'–' +
					String(startRow.drop_end || '10:00') +
					').',
				field: 'start',
			};
		}

		const ps = hhmmToMinutes(String(endRow.pick_start || '12:00'));
		const pe = hhmmToMinutes(String(endRow.pick_end || '18:00'));
		if (endM < ps) {
			return {
				ok: false,
				message:
					'Check-out is before the pick-up window (' +
					String(endRow.pick_start || '12:00') +
					'–' +
					String(endRow.pick_end || '18:00') +
					').',
				field: 'end',
			};
		}
		if (endM > pe && !extendedPickup && !cfg.boarding_extended_hours_enabled) {
			return {
				ok: false,
				message:
					'Check-out is outside the pick-up window (' +
					String(endRow.pick_start || '12:00') +
					'–' +
					String(endRow.pick_end || '18:00') +
					').',
				field: 'end',
			};
		}
		if (endM > pe && cfg.boarding_extended_hours_enabled && !extendedPickup) {
			return {
				ok: false,
				message:
					'Check-out is after the pick-up window. Adjust the time or enable extended pick-up on the next step.',
				field: 'end',
			};
		}
	} else {
		const openS = hhmmToMinutes(String(startRow.open || '09:00'));
		const closeS = hhmmToMinutes(String(startRow.close || '17:00'));
		if (startM < openS || startM > closeS) {
			return {
				ok: false,
				message: 'Check-in is outside operating hours for this location.',
				field: 'start',
			};
		}
		const openE = hhmmToMinutes(String(endRow.open || '09:00'));
		const closeE = hhmmToMinutes(String(endRow.close || '17:00'));
		if (endM < openE || endM > closeE) {
			return {
				ok: false,
				message: 'Check-out is outside operating hours for this location.',
				field: 'end',
			};
		}
	}

	return { ok: true, message: '', field: '' };
}
