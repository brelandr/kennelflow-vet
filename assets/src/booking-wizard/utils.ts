export interface BookingWizardPrefill {
	kind: string;
	hubLocationId: number;
	vetLocationId: number;
	petId: number;
	petIds: number[];
	startLocal: string;
	endLocal: string;
	skipToAvailability: boolean;
}

function parsePetIdsParam(params: URLSearchParams): number[] {
	const multi = (params.get('kf_pet_ids') || '').trim();
	if (multi !== '') {
		const ids: number[] = [];
		multi.split(',').forEach((part) => {
			const id = parseInt(part.trim(), 10) || 0;
			if (id > 0 && ids.indexOf(id) === -1) {
				ids.push(id);
			}
		});
		if (ids.length > 0) {
			return ids;
		}
	}
	const single = parseInt(params.get('kf_pet_id') || '0', 10) || 0;
	return single > 0 ? [single] : [];
}

/**
 * Read portal / deep-link query params for boarding prefill (`kf_*` from My Pets waitlist).
 */
export function parseBookingWizardPrefillFromUrl(search?: string): BookingWizardPrefill | null {
	const raw =
		typeof search === 'string'
			? search
			: typeof window !== 'undefined'
				? window.location.search
				: '';
	if (!raw) {
		return null;
	}

	const params = new URLSearchParams(raw.startsWith('?') ? raw.slice(1) : raw);
	const kind = (params.get('kf_kind') || 'boarding').trim().toLowerCase();
	if ('boarding' !== kind) {
		return null;
	}

	const hubLocationId =
		parseInt(params.get('kf_location') || params.get('kf_hub_location') || '0', 10) || 0;
	const vetLocationId = parseInt(params.get('kf_vet_location') || '0', 10) || 0;
	const petIds = parsePetIdsParam(params);
	const petId = petIds.length > 0 ? petIds[0] : 0;
	const startLocal = (params.get('kf_start') || '').trim();
	const endLocal = (params.get('kf_end') || '').trim();
	const skipToAvailability =
		params.get('kf_check_availability') === '1' || (startLocal !== '' && endLocal !== '');

	if (hubLocationId < 1 && vetLocationId < 1 && petIds.length < 1 && !startLocal && !endLocal) {
		return null;
	}

	return {
		kind,
		hubLocationId,
		vetLocationId,
		petId,
		petIds,
		startLocal,
		endLocal,
		skipToAvailability,
	};
}

/** Convert datetime-local input (interpreted as local) to UTC MySQL datetime string. */
export function localDatetimeToMysqlUtc(value: string): string {
	if (!value) return '';
	const d = new Date(value);
	return Number.isNaN(d.getTime()) ? '' : d.toISOString().slice(0, 19).replace('T', ' ');
}

/** Parse a failed REST response into a user-facing message. */
export async function restErrorMessage(res: Response, fallbackPrefix: string): Promise<string> {
	const raw = await res.text();
	if (!raw) {
		return fallbackPrefix + ' (' + res.status + ').';
	}
	try {
		const data = JSON.parse(raw) as { message?: string };
		if (data.message) {
			return data.message;
		}
	} catch {
		/* not JSON */
	}
	return raw.length > 200 ? fallbackPrefix + ' (' + res.status + ').' : raw;
}

export function bioPreview(html: string): { preview: string; truncated: boolean; hasHtml: boolean } {
	const hasHtml = /<[^>]+>/.test(html);
	const text = html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
	const max = 160;
	if (text.length <= max) {
		return { preview: text, truncated: false, hasHtml };
	}
	return { preview: text.slice(0, max) + '…', truncated: true, hasHtml };
}

export const UPLOAD_MAX_BYTES = 5242880;

export interface BoardingQuoteLineItem {
	code?: string;
	label?: string;
	qty?: number;
	unit?: number;
	total?: number;
}

/** Format a numeric amount with ISO currency code (fallback if Intl rejects the code). */
export function formatMoney(amount: number, currency?: string): string {
	const cur = (currency || 'USD').trim().toUpperCase() || 'USD';
	const value = Number.isFinite(amount) ? amount : 0;
	try {
		return new Intl.NumberFormat(undefined, { style: 'currency', currency: cur }).format(value);
	} catch {
		return cur + ' ' + value.toFixed(2);
	}
}
