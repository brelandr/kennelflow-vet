import React, { useCallback, useEffect, useState } from 'react';

declare global {
	interface Window {
		kennelflowVetFacilitySettings?: {
			restUrl: string;
			nonce: string;
			canEdit: boolean;
			locationsAdminUrl: string;
		};
	}
}

const DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
type DayKey = (typeof DAY_KEYS)[number];

const DAY_LABELS: Record<DayKey, string> = {
	mon: 'Monday',
	tue: 'Tuesday',
	wed: 'Wednesday',
	thu: 'Thursday',
	fri: 'Friday',
	sat: 'Saturday',
	sun: 'Sunday',
};

function localDatetimeInputToMysqlUtc(value: string): string {
	if (!value) return '';
	const d = new Date(value);
	return Number.isNaN(d.getTime()) ? '' : d.toISOString().slice(0, 19).replace('T', ' ');
}

function mysqlUtcToDatetimeLocalValue(gmt: string): string {
	if (!gmt || typeof gmt !== 'string') return '';
	const d = new Date(gmt.replace(' ', 'T') + 'Z');
	return Number.isNaN(d.getTime()) ? '' : d.toISOString().slice(0, 16);
}

function defaultBoardingDay() {
	return {
		closed: false,
		drop_start: '07:00',
		drop_end: '10:00',
		pick_start: '12:00',
		pick_end: '18:00',
		ext_end: '',
	};
}

interface LocRow {
	id: number;
	name: string;
	slug?: string;
	description?: string;
	settings: Record<string, unknown>;
}

export function FacilitySettingsApp(): React.ReactElement {
	const cfg = {
		restUrl: '',
		nonce: '',
		canEdit: false,
		locationsAdminUrl: '',
		...(typeof window !== 'undefined' ? window.kennelflowVetFacilitySettings : undefined),
	};
	const canEdit = !!cfg.canEdit;

	const [loading, setLoading] = useState(true);
	const [saving, setSaving] = useState(false);
	const [error, setError] = useState('');
	const [okMsg, setOkMsg] = useState('');
	const [locations, setLocations] = useState<LocRow[]>([]);
	const [timezoneChoices, setTimezoneChoices] = useState<string[]>([]);

	const reload = useCallback(async () => {
		setError('');
		setLoading(true);
		try {
			const res = await fetch(cfg.restUrl, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-WP-Nonce': cfg.nonce },
			});
			if (!res.ok) throw new Error('HTTP ' + res.status);
			const data = (await res.json()) as { locations?: LocRow[]; timezone_choices?: string[] };
			setLocations(Array.isArray(data.locations) ? data.locations : []);
			setTimezoneChoices(Array.isArray(data.timezone_choices) ? data.timezone_choices : []);
		} catch (e) {
			setError(e instanceof Error ? e.message : String(e));
		} finally {
			setLoading(false);
		}
	}, [cfg.nonce, cfg.restUrl]);

	useEffect(() => {
		void reload();
	}, [reload]);

	const patchLoc = (id: number, patch: Record<string, unknown>) => {
		setLocations((rows) =>
			rows.map((x) => (x.id === id ? { ...x, settings: { ...x.settings, ...patch } } : x))
		);
	};

	const patchWeekly = (id: number, day: DayKey, patch: Record<string, unknown>) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const weekly = { ...(row.settings.weekly as Record<string, Record<string, unknown>>) };
				const cur = { ...(weekly[day] ?? {}) };
				weekly[day] = { ...cur, ...patch };
				return { ...row, settings: { ...row.settings, weekly } };
			})
		);
	};

	const patchBoardingDaily = (id: number, day: DayKey, patch: Record<string, unknown>) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const bd = {
					...(row.settings.boarding_daily as Record<string, Record<string, unknown>>),
				};
				const cur = { ...(bd[day] ?? defaultBoardingDay()) };
				bd[day] = { ...cur, ...patch };
				return { ...row, settings: { ...row.settings, boarding_daily: bd } };
			})
		);
	};

	const addHoliday = (id: number) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const h = [...(Array.isArray(row.settings.holidays) ? row.settings.holidays : [])];
				h.push({ start: '', end: '', label: '' });
				return { ...row, settings: { ...row.settings, holidays: h } };
			})
		);
	};

	const patchHoliday = (id: number, index: number, patch: Record<string, unknown>) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const h = [...(Array.isArray(row.settings.holidays) ? row.settings.holidays : [])];
				h[index] = { ...(h[index] as object), ...patch };
				return { ...row, settings: { ...row.settings, holidays: h } };
			})
		);
	};

	const removeHoliday = (id: number, index: number) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const h = (Array.isArray(row.settings.holidays) ? row.settings.holidays : []).filter(
					(_: unknown, i: number) => i !== index
				);
				return { ...row, settings: { ...row.settings, holidays: h } };
			})
		);
	};

	const addBlackout = (id: number) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const b = [...(Array.isArray(row.settings.blackouts) ? row.settings.blackouts : [])];
				b.push({ start_gmt: '', end_gmt: '', label: '' });
				return { ...row, settings: { ...row.settings, blackouts: b } };
			})
		);
	};

	const patchBlackout = (id: number, index: number, patch: Record<string, unknown>) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const b = [...(Array.isArray(row.settings.blackouts) ? row.settings.blackouts : [])];
				b[index] = { ...(b[index] as object), ...patch };
				return { ...row, settings: { ...row.settings, blackouts: b } };
			})
		);
	};

	const removeBlackout = (id: number, index: number) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const b = (Array.isArray(row.settings.blackouts) ? row.settings.blackouts : []).filter(
					(_: unknown, i: number) => i !== index
				);
				return { ...row, settings: { ...row.settings, blackouts: b } };
			})
		);
	};

	const patchDiscountTier = (id: number, index: number, patch: Record<string, unknown>) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const tiers = [
					...(Array.isArray(row.settings.boarding_discount_tiers)
						? row.settings.boarding_discount_tiers
						: []),
				];
				tiers[index] = { ...(tiers[index] as object), ...patch };
				return { ...row, settings: { ...row.settings, boarding_discount_tiers: tiers } };
			})
		);
	};

	const addDiscountTier = (id: number) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const tiers = [
					...(Array.isArray(row.settings.boarding_discount_tiers)
						? row.settings.boarding_discount_tiers
						: []),
				];
				tiers.push({ min_nights: 7, type: 'percent', value: 10 });
				return { ...row, settings: { ...row.settings, boarding_discount_tiers: tiers } };
			})
		);
	};

	const removeDiscountTier = (id: number, index: number) => {
		setLocations((rows) =>
			rows.map((row) => {
				if (row.id !== id) return row;
				const tiers = (
					Array.isArray(row.settings.boarding_discount_tiers)
						? row.settings.boarding_discount_tiers
						: []
				).filter((_: unknown, i: number) => i !== index);
				return { ...row, settings: { ...row.settings, boarding_discount_tiers: tiers } };
			})
		);
	};

	const saveAll = async () => {
		setError('');
		setOkMsg('');
		setSaving(true);
		const body: { locations: Record<string, Record<string, unknown>> } = { locations: {} };
		locations.forEach((m) => {
			body.locations[String(m.id)] = m.settings;
		});
		try {
			const res = await fetch(cfg.restUrl, {
				method: 'PUT',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce,
				},
				body: JSON.stringify(body),
			});
			const text = await res.text();
			let data: { locations?: LocRow[]; message?: string } | null = null;
			try {
				data = text ? (JSON.parse(text) as { locations?: LocRow[]; message?: string }) : null;
			} catch {
				data = null;
			}
			if (!res.ok) throw new Error((data && data.message) || text || 'HTTP ' + res.status);
			if (data && Array.isArray(data.locations)) setLocations(data.locations);
			setOkMsg('Saved.');
		} catch (e) {
			setError(e instanceof Error ? e.message : String(e));
		} finally {
			setSaving(false);
		}
	};

	if (loading) {
		return <p className="kfvet-fs-muted">Loading…</p>;
	}

	return (
		<div className="kfvet-fs-root">
			{!canEdit ? (
				<div className="notice notice-info inline">
					<p>
						You can view facility rules but not change them. Users with manage bookings, edit EMR,
						or manage options can edit.
					</p>
				</div>
			) : null}
			{error ? (
				<div className="kfvet-fs-msg error" role="alert">
					{error}
				</div>
			) : null}
			{okMsg ? (
				<div className="kfvet-fs-msg ok" role="status">
					{okMsg}
				</div>
			) : null}
			{locations.length === 0 && !error ? (
				<div className="notice notice-warning inline">
					<p>
						<strong>No locations yet.</strong> Rules are saved per location. Add at least one
						location (taxonomy term), then assign kennels to that location when editing rooms.{' '}
						{cfg.locationsAdminUrl ? (
							<a href={cfg.locationsAdminUrl}>Manage locations</a>
						) : null}
					</p>
				</div>
			) : null}
			{locations.map((g) => (
				<details key={g.id} className="kfvet-fs-loc" open>
					<summary>
						{g.name}{' '}
						<span className="kfvet-fs-muted">
							(ID {g.id})
						</span>
					</summary>
					<div className="kfvet-fs-body">
						<p>
							<label>
								<input
									type="checkbox"
									checked={!!g.settings.enabled}
									disabled={!canEdit}
									onChange={(ev) => patchLoc(g.id, { enabled: ev.target.checked })}
								/>{' '}
								Enforce rules for this location
							</label>
						</p>
						<p>
							<label>
								Timezone{' '}
								<select
									value={(g.settings.timezone as string) || 'UTC'}
									disabled={!canEdit}
									onChange={(ev) => patchLoc(g.id, { timezone: ev.target.value })}
								>
									{timezoneChoices.map((tz) => (
										<option key={tz} value={tz}>
											{tz}
										</option>
									))}
								</select>
							</label>
						</p>
						<h4 className="kfvet-fs-row-head">Weekly hours (drop-off / pick-up)</h4>
						<table className="kfvet-fs-table">
							<thead>
								<tr>
									<th>Day</th>
									<th>Closed</th>
									<th>Open</th>
									<th>Close</th>
								</tr>
							</thead>
							<tbody>
								{DAY_KEYS.map((m) => {
									const weekly = g.settings.weekly as Record<string, Record<string, unknown>> | undefined;
									const C = weekly?.[m] ?? { closed: false, open: '09:00', close: '17:00' };
									return (
										<tr key={m}>
											<td>{DAY_LABELS[m]}</td>
											<td>
												<input
													type="checkbox"
													checked={!!C.closed}
													disabled={!canEdit}
													onChange={(ev) => patchWeekly(g.id, m, { closed: ev.target.checked })}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.open as string) || '09:00'}
													onChange={(ev) => patchWeekly(g.id, m, { open: ev.target.value })}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.close as string) || '17:00'}
													onChange={(ev) => patchWeekly(g.id, m, { close: ev.target.value })}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
										</tr>
									);
								})}
							</tbody>
						</table>

						<h4 className="kfvet-fs-row-head">Boarding rules & pricing</h4>
						<p className="kfvet-fs-muted">
							When <strong>boarding windows</strong> are enabled, drop-off and pick-up times use the
							table below instead of the weekly open/close column.
						</p>
						<p>
							<label>
								<input
									type="checkbox"
									checked={!!g.settings.boarding_rules_enabled}
									disabled={!canEdit}
									onChange={(ev) => patchLoc(g.id, { boarding_rules_enabled: ev.target.checked })}
								/>{' '}
								Use boarding drop-off / pick-up windows (above weekly hours)
							</label>
						</p>
						<h5>Boarding windows (local time)</h5>
						<table className="kfvet-fs-table kfvet-fs-table-boarding">
							<thead>
								<tr>
									<th>Day</th>
									<th>Closed</th>
									<th>Drop start</th>
									<th>Drop end</th>
									<th>Pick start</th>
									<th>Pick end</th>
									<th>Ext. end</th>
								</tr>
							</thead>
							<tbody>
								{DAY_KEYS.map((m) => {
									const bd = g.settings.boarding_daily as
										| Record<string, Record<string, unknown>>
										| undefined;
									const C = bd?.[m] ? { ...defaultBoardingDay(), ...bd[m] } : defaultBoardingDay();
									return (
										<tr key={m}>
											<td>{DAY_LABELS[m]}</td>
											<td>
												<input
													type="checkbox"
													checked={!!C.closed}
													disabled={!canEdit}
													onChange={(ev) =>
														patchBoardingDaily(g.id, m, { closed: ev.target.checked })
													}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.drop_start as string) || '07:00'}
													onChange={(ev) =>
														patchBoardingDaily(g.id, m, { drop_start: ev.target.value })
													}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.drop_end as string) || '10:00'}
													onChange={(ev) =>
														patchBoardingDaily(g.id, m, { drop_end: ev.target.value })
													}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.pick_start as string) || '12:00'}
													onChange={(ev) =>
														patchBoardingDaily(g.id, m, { pick_start: ev.target.value })
													}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.pick_end as string) || '18:00'}
													onChange={(ev) =>
														patchBoardingDaily(g.id, m, { pick_end: ev.target.value })
													}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
											<td>
												<input
													type="time"
													value={(C.ext_end as string) || ''}
													onChange={(ev) =>
														patchBoardingDaily(g.id, m, { ext_end: ev.target.value })
													}
													disabled={!canEdit || !!C.closed}
												/>
											</td>
										</tr>
									);
								})}
							</tbody>
						</table>

						<div className="kfvet-fs-boarding-grid">
							<p>
								<label>
									<input
										type="checkbox"
										checked={!!g.settings.boarding_extended_hours_enabled}
										disabled={!canEdit}
										onChange={(ev) =>
											patchLoc(g.id, { boarding_extended_hours_enabled: ev.target.checked })
										}
									/>{' '}
									Extended pick-up (fee)
								</label>
							</p>
							<label>
								Extended fee
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_extended_fee ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_extended_fee: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
							<p>
								<label>
									<input
										type="checkbox"
										checked={!!g.settings.boarding_charge_extra_day_after_extended}
										disabled={!canEdit}
										onChange={(ev) =>
											patchLoc(g.id, {
												boarding_charge_extra_day_after_extended: ev.target.checked,
											})
										}
									/>{' '}
									Charge an extra day after extended pick-up
								</label>
							</p>
							<p>
								<label>
									<input
										type="checkbox"
										checked={!!g.settings.boarding_emergency_drop_enabled}
										disabled={!canEdit}
										onChange={(ev) =>
											patchLoc(g.id, { boarding_emergency_drop_enabled: ev.target.checked })
										}
									/>{' '}
									Allow emergency drop-off (before window opens, fee)
								</label>
							</p>
							<label>
								Emergency drop fee
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_emergency_drop_fee ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_emergency_drop_fee: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
							<p>
								<label>
									<input
										type="checkbox"
										checked={!!g.settings.boarding_food_enabled}
										disabled={!canEdit}
										onChange={(ev) => patchLoc(g.id, { boarding_food_enabled: ev.target.checked })}
									/>{' '}
									Kennel food add-on
								</label>
							</p>
							<label>
								Food fee (per pet / night)
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_food_fee ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_food_fee: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
						</div>

						<h5>Daily rates</h5>
						<div className="kfvet-fs-boarding-grid">
							<label>
								Fallback daily (if size fees empty)
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_daily_fee ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_daily_fee: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
							<label>
								Small
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_fee_small ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_fee_small: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
							<label>
								Medium
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_fee_medium ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_fee_medium: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
							<label>
								Large
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_fee_large ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_fee_large: parseFloat(ev.target.value) || 0 })
									}
								/>
							</label>
							<label>
								Additional pet (per night)
								<input
									type="number"
									min={0}
									step="0.01"
									value={Number(g.settings.boarding_additional_pet_fee ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, {
											boarding_additional_pet_fee: parseFloat(ev.target.value) || 0,
										})
									}
								/>
							</label>
						</div>

						<h5>Stay discounts (tiers)</h5>
						<p className="kfvet-fs-muted">First matching tier (highest min nights) wins.</p>
						{(Array.isArray(g.settings.boarding_discount_tiers)
							? g.settings.boarding_discount_tiers
							: []
						).map(
							(
								tier: { min_nights?: number; type?: string; value?: number },
								C: number
							) => (
								<div key={C} className="kfvet-fs-add-row">
									<label>
										Min nights
										<input
											type="number"
											min={1}
											value={tier.min_nights ?? 1}
											disabled={!canEdit}
											onChange={(ev) =>
												patchDiscountTier(g.id, C, {
													min_nights: parseInt(ev.target.value, 10) || 1,
												})
											}
										/>
									</label>
									<label>
										Type
										<select
											value={tier.type === 'flat' ? 'flat' : 'percent'}
											disabled={!canEdit}
											onChange={(ev) => patchDiscountTier(g.id, C, { type: ev.target.value })}
										>
											<option value="percent">Percent off</option>
											<option value="flat">Flat amount off</option>
										</select>
									</label>
									<label>
										Value
										<input
											type="number"
											min={0}
											step="0.01"
											value={tier.value ?? 0}
											disabled={!canEdit}
											onChange={(ev) =>
												patchDiscountTier(g.id, C, {
													value: parseFloat(ev.target.value) || 0,
												})
											}
										/>
									</label>
									<button
										type="button"
										className="button"
										onClick={() => removeDiscountTier(g.id, C)}
										disabled={!canEdit}
									>
										Remove
									</button>
								</div>
							)
						)}
						<button
							type="button"
							className="button"
							onClick={() => addDiscountTier(g.id)}
							disabled={!canEdit}
						>
							Add tier
						</button>

						<h5>Pricing output & WooCommerce</h5>
						<p>
							<label>
								How prices apply
								<select
									value={(g.settings.boarding_price_application as string) || 'quote_only'}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_price_application: ev.target.value })
									}
								>
									<option value="quote_only">Quote on booking only</option>
									<option value="woocommerce">WooCommerce checkout</option>
									<option value="both">Both (quote + checkout)</option>
								</select>
							</label>
						</p>
						<div className="kfvet-fs-boarding-grid">
							<label>
								WC product ID
								<input
									type="number"
									min={0}
									value={Number(g.settings.boarding_wc_product_id ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_wc_product_id: parseInt(ev.target.value, 10) || 0 })
									}
								/>
							</label>
							<label>
								Variation: small
								<input
									type="number"
									min={0}
									value={Number(g.settings.boarding_wc_variation_small ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, {
											boarding_wc_variation_small: parseInt(ev.target.value, 10) || 0,
										})
									}
								/>
							</label>
							<label>
								Variation: medium
								<input
									type="number"
									min={0}
									value={Number(g.settings.boarding_wc_variation_medium ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, {
											boarding_wc_variation_medium: parseInt(ev.target.value, 10) || 0,
										})
									}
								/>
							</label>
							<label>
								Variation: large
								<input
									type="number"
									min={0}
									value={Number(g.settings.boarding_wc_variation_large ?? 0)}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, {
											boarding_wc_variation_large: parseInt(ev.target.value, 10) || 0,
										})
									}
								/>
							</label>
						</div>

						<h5>Intake & interview</h5>
						<p>
							<label>
								<input
									type="checkbox"
									checked={!!g.settings.boarding_intake_form_enabled}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_intake_form_enabled: ev.target.checked })
									}
								/>{' '}
								Show intake form in booking wizard
							</label>
						</p>
						<p>
							<label>
								<input
									type="checkbox"
									checked={!!g.settings.boarding_interview_enabled}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_interview_enabled: ev.target.checked })
									}
								/>{' '}
								Offer pre-boarding interview request
							</label>
						</p>
						<p>
							<label>
								Interview instructions (shown to owners)
								<textarea
									rows={3}
									className="large-text"
									value={(g.settings.boarding_interview_instructions as string) || ''}
									disabled={!canEdit}
									onChange={(ev) =>
										patchLoc(g.id, { boarding_interview_instructions: ev.target.value })
									}
								/>
							</label>
						</p>

						<h4>Holiday closures (local dates)</h4>
						<p className="kfvet-fs-muted">
							Stays that touch any day in these ranges are blocked.
						</p>
						{(Array.isArray(g.settings.holidays) ? g.settings.holidays : []).map(
							(
								h: { start?: string; end?: string; label?: string },
								idx: number
							) => (
								<div key={idx} className="kfvet-fs-add-row">
									<label>
										Start
										<input
											type="date"
											value={h.start || ''}
											disabled={!canEdit}
											onChange={(ev) => patchHoliday(g.id, idx, { start: ev.target.value })}
										/>
									</label>
									<label>
										End
										<input
											type="date"
											value={h.end || ''}
											disabled={!canEdit}
											onChange={(ev) => patchHoliday(g.id, idx, { end: ev.target.value })}
										/>
									</label>
									<label>
										Label
										<input
											type="text"
											value={h.label || ''}
											disabled={!canEdit}
											onChange={(ev) => patchHoliday(g.id, idx, { label: ev.target.value })}
										/>
									</label>
									<button
										type="button"
										className="button"
										onClick={() => removeHoliday(g.id, idx)}
										disabled={!canEdit}
									>
										Remove
									</button>
								</div>
							)
						)}
						<button
							type="button"
							className="button"
							onClick={() => addHoliday(g.id)}
							disabled={!canEdit}
						>
							Add holiday range
						</button>

						<h4>Blackout windows (UTC)</h4>
						<p className="kfvet-fs-muted">Use your local time; stored as UTC.</p>
						{(Array.isArray(g.settings.blackouts) ? g.settings.blackouts : []).map(
							(
								m: { start_gmt?: string; end_gmt?: string; label?: string },
								idx: number
							) => (
								<div key={idx} className="kfvet-fs-add-row">
									<label>
										Start (local)
										<input
											type="datetime-local"
											value={mysqlUtcToDatetimeLocalValue(m.start_gmt || '')}
											disabled={!canEdit}
											onChange={(ev) =>
												patchBlackout(g.id, idx, {
													start_gmt: localDatetimeInputToMysqlUtc(ev.target.value),
												})
											}
										/>
									</label>
									<label>
										End (local)
										<input
											type="datetime-local"
											value={mysqlUtcToDatetimeLocalValue(m.end_gmt || '')}
											disabled={!canEdit}
											onChange={(ev) =>
												patchBlackout(g.id, idx, {
													end_gmt: localDatetimeInputToMysqlUtc(ev.target.value),
												})
											}
										/>
									</label>
									<label>
										Label
										<input
											type="text"
											value={m.label || ''}
											disabled={!canEdit}
											onChange={(ev) => patchBlackout(g.id, idx, { label: ev.target.value })}
										/>
									</label>
									<button
										type="button"
										className="button"
										onClick={() => removeBlackout(g.id, idx)}
										disabled={!canEdit}
									>
										Remove
									</button>
								</div>
							)
						)}
						<button
							type="button"
							className="button"
							onClick={() => addBlackout(g.id)}
							disabled={!canEdit}
						>
							Add blackout
						</button>
					</div>
				</details>
			))}
			<p className="kfvet-fs-actions">
				<button
					type="button"
					className="button button-primary"
					onClick={() => void saveAll()}
					disabled={!canEdit || saving}
				>
					{saving ? 'Saving…' : 'Save all'}
				</button>
			</p>
		</div>
	);
}
