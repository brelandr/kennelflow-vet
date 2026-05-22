/** Convert datetime-local input (interpreted as local) to UTC MySQL datetime string. */
export function localDatetimeToMysqlUtc(value: string): string {
	if (!value) return '';
	const d = new Date(value);
	return Number.isNaN(d.getTime()) ? '' : d.toISOString().slice(0, 19).replace('T', ' ');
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
