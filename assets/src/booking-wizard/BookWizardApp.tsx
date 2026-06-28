import React, { FormEvent, useCallback, useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { RegisterPanel, VetBookingWizardCfg } from './RegisterPanel';
import { bioPreview, localDatetimeToMysqlUtc, UPLOAD_MAX_BYTES } from './utils';

interface LocationRow {
	id: number;
	name?: string;
	clinic_name?: string;
	campus_name?: string;
	hub_location_id?: number;
}

interface PetRow {
	id: number;
	title?: string;
}

interface ClinicianRow {
	id: number;
	name?: string;
	kf_specialties?: string;
	kf_public_bio?: string;
	avatar_url?: string;
}

interface RoomRow {
	id: number;
	title?: string;
}

interface VaccineRow {
	label?: string;
	norm?: string;
	status?: string;
}

export function BookWizardApp(): React.ReactElement {
	const cfg: VetBookingWizardCfg = {
		restUrl: '',
		...(typeof window !== 'undefined' ? window.kfvetBookingWizard : undefined),
	};
	const i18n = cfg.i18n ?? {};
	const kfRest = typeof cfg.kennelflowRestUrl === 'string' ? cfg.kennelflowRestUrl : '';
	const pickProvider = !!cfg.allowOwnerClinicianSelection;

	const [locations, setLocations] = useState<LocationRow[]>([]);
	const [locationsReady, setLocationsReady] = useState(false);
	const [locId, setLocId] = useState('');
	const [pets, setPets] = useState<PetRow[]>([]);
	const [petId, setPetId] = useState(0);
	const [newPetTitle, setNewPetTitle] = useState('');
	const [addingPet, setAddingPet] = useState(false);

	const [clinicians, setClinicians] = useState<ClinicianRow[]>([]);
	const [cliniciansBusy, setCliniciansBusy] = useState(false);
	const [cliniciansErr, setCliniciansErr] = useState('');
	const [clinicianPick, setClinicianPick] = useState(0);

	const [startLocal, setStartLocal] = useState('');
	const [endLocal, setEndLocal] = useState('');
	const [rooms, setRooms] = useState<RoomRow[]>([]);
	const [roomId, setRoomId] = useState(0);

	const [boardingCfg, setBoardingCfg] = useState<Record<string, unknown> | null>(null);
	const [boardingCfgErr, setBoardingCfgErr] = useState('');

	const [quote, setQuote] = useState<Record<string, unknown> | null>(null);
	const [quoteBusy, setQuoteBusy] = useState(false);
	const [quoteErr, setQuoteErr] = useState('');

	const [petSize, setPetSize] = useState('medium');
	const [petCount, setPetCount] = useState(1);
	const [emergencyDrop, setEmergencyDrop] = useState(false);
	const [extendedPickup, setExtendedPickup] = useState(false);
	const [kennelFood, setKennelFood] = useState(false);
	const [extraDayAfterExtended, setExtraDayAfterExtended] = useState(false);

	const [intakeName, setIntakeName] = useState('');
	const [intakePhone, setIntakePhone] = useState('');
	const [intakeNotes, setIntakeNotes] = useState('');
	const [interviewRequested, setInterviewRequested] = useState(false);
	const [notes, setNotes] = useState('');

	const [vaccines, setVaccines] = useState<VaccineRow[]>([]);
	const [vaccinesBusy, setVaccinesBusy] = useState(false);
	const [vaccinesErr, setVaccinesErr] = useState('');
	const [uploadingKey, setUploadingKey] = useState('');

	const [bioModal, setBioModal] = useState<{ name: string; html: string } | null>(null);

	const [err, setErr] = useState('');
	const [okMsg, setOkMsg] = useState('');
	const [checkoutUrl, setCheckoutUrl] = useState('');

	const [stepIndex, setStepIndex] = useState(0);

	const allSteps = useMemo(() => {
		return pickProvider
			? (['location', 'pet', 'provider', 'dates', 'room', 'addons', 'done'] as const)
			: (['location', 'pet', 'dates', 'room', 'addons', 'done'] as const);
	}, [pickProvider]);

	const steps = useMemo(() => {
		if (locationsReady && locations.length === 1) {
			return allSteps.filter((s) => s !== 'location');
		}
		return [...allSteps];
	}, [allSteps, locations.length, locationsReady]);

	const stepLabels: Record<(typeof allSteps)[number], string> = {
		location: 'Location',
		pet: 'Pet',
		provider: 'Provider',
		dates: 'Dates',
		room: 'Room',
		addons: 'Add-ons',
		done: 'Done',
	};

	const stepKey = steps[stepIndex] ?? 'done';

	useEffect(() => {
		setStepIndex(0);
	}, [locId]);

	useEffect(() => {
		let cancelled = false;
		(async () => {
			try {
				const res = await fetch(cfg.restUrl + 'locations', {
					credentials: 'same-origin',
					headers: { Accept: 'application/json' },
				});
				if (!res.ok) throw new Error('locations ' + res.status);
				const data = await res.json();
				const list = Array.isArray(data) ? data : [];
				if (cancelled) return;
				setLocations(list);
				if (list.length === 1 && list[0].id != null && String(list[0].id) !== '') {
					setLocId(String(list[0].id));
				}
			} catch (e) {
				if (!cancelled) setErr(e instanceof Error ? e.message : String(e));
			} finally {
				if (!cancelled) setLocationsReady(true);
			}
		})();
		return () => {
			cancelled = true;
		};
	}, [cfg.restUrl]);

	const loadPets = useCallback(async () => {
		if (!cfg.isLoggedIn) return [];
		const res = await fetch(cfg.restUrl + 'me/pets', {
			credentials: 'same-origin',
			headers: { Accept: 'application/json', 'X-WP-Nonce': cfg.nonce ?? '' },
		});
		if (!res.ok) throw new Error('pets ' + res.status);
		const data = await res.json();
		const list = Array.isArray(data.pets) ? data.pets : [];
		setPets(list);
		return list as PetRow[];
	}, [cfg.isLoggedIn, cfg.nonce, cfg.restUrl]);

	useEffect(() => {
		if (!cfg.isLoggedIn) return;
		let cancelled = false;
		(async () => {
			try {
				await loadPets();
			} catch (e) {
				if (!cancelled) setErr(e instanceof Error ? e.message : String(e));
			}
		})();
		return () => {
			cancelled = true;
		};
	}, [cfg.isLoggedIn, loadPets]);

	useEffect(() => {
		if (!pickProvider || !kfRest || !locId) {
			setClinicians([]);
			setCliniciansBusy(false);
			setCliniciansErr('');
			return;
		}
		const selected = locations.find((l) => String(l.id) === String(locId));
		const cliniciansLocationId =
			selected && selected.hub_location_id && selected.hub_location_id > 0
				? selected.hub_location_id
				: parseInt(locId, 10) || 0;
		if (cliniciansLocationId < 1) {
			setClinicians([]);
			return;
		}
		let cancelled = false;
		(async () => {
			setCliniciansBusy(true);
			setCliniciansErr('');
			try {
				const url =
					kfRest +
					'public-clinicians?location_id=' +
					encodeURIComponent(String(cliniciansLocationId));
				const res = await fetch(url, {
					credentials: 'same-origin',
					headers: { Accept: 'application/json' },
				});
				if (!res.ok) throw new Error(await res.text());
				const data = await res.json();
				if (cancelled) return;
				setClinicians(Array.isArray(data) ? data : []);
			} catch (e) {
				if (!cancelled) setCliniciansErr(e instanceof Error ? e.message : String(e));
			} finally {
				if (!cancelled) setCliniciansBusy(false);
			}
		})();
		return () => {
			cancelled = true;
		};
	}, [kfRest, locId, locations, pickProvider]);

	useEffect(() => {
		if (!cfg.isLoggedIn || !locId) {
			setBoardingCfg(null);
			setBoardingCfgErr('');
			return;
		}
		let cancelled = false;
		(async () => {
			setBoardingCfgErr('');
			try {
				const res = await fetch(
					cfg.restUrl + 'boarding/config?location_id=' + encodeURIComponent(locId),
					{
						credentials: 'same-origin',
						headers: {
							Accept: 'application/json',
							'X-WP-Nonce': cfg.nonce ?? '',
						},
					}
				);
				if (!res.ok) throw new Error('boarding config ' + res.status);
				const data = await res.json();
				if (!cancelled) setBoardingCfg(data);
			} catch (e) {
				if (!cancelled) {
					setBoardingCfgErr(e instanceof Error ? e.message : String(e));
					setBoardingCfg(null);
				}
			}
		})();
		return () => {
			cancelled = true;
		};
	}, [cfg.isLoggedIn, cfg.nonce, cfg.restUrl, locId]);

	const startMysql = localDatetimeToMysqlUtc(startLocal);
	const endMysql = localDatetimeToMysqlUtc(endLocal);

	useEffect(() => {
		if (!boardingCfg || !startMysql || !endMysql || !cfg.isLoggedIn) {
			setQuote(null);
			return;
		}
		let cancelled = false;
		const t = window.setTimeout(async () => {
			setQuoteBusy(true);
			setQuoteErr('');
			try {
				const body = {
					location_id: parseInt(locId, 10),
					start: startMysql,
					end: endMysql,
					pet_size: petSize,
					pet_count: petCount,
					emergency_drop: emergencyDrop,
					extended_pickup: extendedPickup,
					kennel_food: kennelFood,
					extra_day_after_extended: extraDayAfterExtended,
				};
				const res = await fetch(cfg.restUrl + 'boarding/quote', {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						Accept: 'application/json',
						'X-WP-Nonce': cfg.nonce ?? '',
					},
					body: JSON.stringify(body),
				});
				const raw = await res.text();
				let data: Record<string, unknown> | null = null;
				try {
					data = raw ? JSON.parse(raw) : null;
				} catch {
					data = null;
				}
				if (!res.ok) throw new Error((data && String(data.message)) || raw || 'quote ' + res.status);
				if (!cancelled) setQuote(data);
			} catch (e) {
				if (!cancelled) {
					setQuoteErr(e instanceof Error ? e.message : String(e));
					setQuote(null);
				}
			} finally {
				if (!cancelled) setQuoteBusy(false);
			}
		}, 450);
		return () => {
			cancelled = true;
			window.clearTimeout(t);
		};
	}, [
		boardingCfg,
		cfg.isLoggedIn,
		cfg.nonce,
		cfg.restUrl,
		emergencyDrop,
		endMysql,
		extendedPickup,
		extraDayAfterExtended,
		kennelFood,
		locId,
		petCount,
		petSize,
		startMysql,
	]);

	useEffect(() => {
		if (!petId || !kfRest) {
			setVaccines([]);
			setVaccinesErr('');
			return;
		}
		let cancelled = false;
		(async () => {
			setVaccinesBusy(true);
			setVaccinesErr('');
			try {
				const res = await fetch(
					kfRest + 'me/pets/' + encodeURIComponent(String(petId)) + '/compliance-vaccines',
					{
						credentials: 'same-origin',
						headers: { Accept: 'application/json', 'X-WP-Nonce': cfg.nonce ?? '' },
					}
				);
				if (!res.ok) throw new Error(await res.text());
				const data = await res.json();
				if (cancelled) return;
				setVaccines(Array.isArray(data.vaccines) ? data.vaccines : []);
			} catch (e) {
				if (!cancelled) {
					setVaccinesErr(e instanceof Error ? e.message : String(e));
					setVaccines([]);
				}
			} finally {
				if (!cancelled) setVaccinesBusy(false);
			}
		})();
		return () => {
			cancelled = true;
		};
	}, [cfg.nonce, kfRest, petId]);

	useEffect(() => {
		const onKey = (ev: KeyboardEvent) => {
			if (ev.key === 'Escape') setBioModal(null);
		};
		if (bioModal) document.addEventListener('keydown', onKey);
		return () => document.removeEventListener('keydown', onKey);
	}, [bioModal]);

	if (!cfg.isLoggedIn) {
		return (
			<RegisterPanel cfg={cfg} i18n={i18n} kfRest={kfRest} />
		);
	}

	const onAddPet = async (ev: FormEvent) => {
		ev.preventDefault();
		setErr('');
		if (!kfRest || !newPetTitle.trim()) return;
		setAddingPet(true);
		try {
			const res = await fetch(kfRest + 'me/pets', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce ?? '',
				},
				body: JSON.stringify({ title: newPetTitle.trim() }),
			});
			const raw = await res.text();
			let data: { id?: number; message?: string } | null = null;
			try {
				data = raw ? JSON.parse(raw) : null;
			} catch {
				data = null;
			}
			if (!res.ok) {
				setErr((data && data.message) || raw || 'Could not add pet (' + res.status + ').');
				return;
			}
			setNewPetTitle('');
			const list = await loadPets();
			if (data && data.id) setPetId(data.id);
			else if (list.length) setPetId(list[list.length - 1].id);
		} catch (e) {
			setErr(e instanceof Error ? e.message : String(e));
		} finally {
			setAddingPet(false);
		}
	};

	const checkAvailability = async () => {
		setErr('');
		if (!locId || !startMysql || !endMysql) {
			setErr('Choose location and valid date/time.');
			return;
		}
		try {
			let url =
				cfg.restUrl +
				'availability?location=' +
				encodeURIComponent(locId) +
				'&start=' +
				encodeURIComponent(startMysql) +
				'&end=' +
				encodeURIComponent(endMysql);
			if (clinicianPick > 0) {
				url += '&clinician_id=' + encodeURIComponent(String(clinicianPick));
			}
			const res = await fetch(url, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
			});
			if (!res.ok) throw new Error('availability ' + res.status);
			const data = await res.json();
			setRooms(Array.isArray(data.rooms) ? data.rooms : []);
			setRoomId(0);
			setStepIndex(steps.indexOf('room'));
		} catch (e) {
			setErr(e instanceof Error ? e.message : String(e));
		}
	};

	const submitBooking = async () => {
		setErr('');
		if (!petId || !roomId) {
			setErr('Select a pet and a room.');
			return;
		}
		const body: Record<string, unknown> = {
			pet_id: petId,
			room_id: roomId,
			start: startMysql,
			end: endMysql,
			notes: notes.trim(),
		};
		if (clinicianPick > 0) body._kf_clinician_id = clinicianPick;
		if (boardingCfg) {
			body.boarding_pet_size = petSize;
			body.boarding_pet_count = petCount;
			body.boarding_emergency_drop = emergencyDrop;
			body.boarding_extended_pickup = extendedPickup;
			body.boarding_kennel_food = kennelFood;
			body.boarding_extra_day_after_extended = extraDayAfterExtended;
		}
		if (boardingCfg?.boarding_intake_form_enabled) {
			body.boarding_intake = {
				emergency_contact_name: intakeName.trim(),
				emergency_contact_phone: intakePhone.trim(),
				special_instructions: intakeNotes.trim(),
			};
		}
		if (boardingCfg?.boarding_interview_enabled) {
			body.boarding_interview_requested = interviewRequested;
		}
		try {
			const res = await fetch(cfg.restUrl + 'bookings', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce ?? '',
				},
				body: JSON.stringify(body),
			});
			const raw = await res.text();
			let data: Record<string, unknown> | null = null;
			try {
				data = raw ? JSON.parse(raw) : null;
			} catch {
				data = null;
			}
			if (!res.ok) {
				setErr((data && String(data.message)) || raw || 'Could not create booking (' + res.status + ').');
				return;
			}
			const checkout = data && typeof data.boarding_checkout_url === 'string' ? data.boarding_checkout_url : '';
			setCheckoutUrl(checkout);
			const cartErr = data && typeof data.boarding_cart_error === 'string' ? data.boarding_cart_error : '';
			const bid = data && typeof data.id === 'number' ? data.id : '?';
			if (cartErr) {
				setOkMsg(
					'Booking request submitted (#' +
						String(bid) +
						'). Checkout could not be started: ' +
						cartErr
				);
			} else {
				setOkMsg(
					'Booking request submitted (#' +
						String(bid) +
						'). We will confirm shortly.'
				);
			}
			setStepIndex(steps.indexOf('done'));
		} catch (e) {
			setErr(e instanceof Error ? e.message : String(e));
		}
	};

	const onUploadVaccine = async (row: VaccineRow, input: HTMLInputElement) => {
		const uploadUrl = cfg.complianceUploadUrl;
		if (!uploadUrl || !petId || !input.files?.length) return;
		const file = input.files[0];
		if (!['application/pdf', 'image/png', 'image/jpeg'].includes(file.type)) {
			setErr('Please choose a PDF, PNG, or JPEG file.');
			input.value = '';
			return;
		}
		if (file.size < 1 || file.size > UPLOAD_MAX_BYTES) {
			setErr('File must be 5 MB or smaller.');
			input.value = '';
			return;
		}
		const label = typeof row.label === 'string' ? row.label : '';
		const norm = typeof row.norm === 'string' && row.norm ? row.norm : label;
		if (!label) return;
		setErr('');
		setUploadingKey(norm);
		try {
			const fd = new FormData();
			fd.append('pet_id', String(petId));
			fd.append('vaccine_name', label);
			fd.append('file', file);
			const res = await fetch(uploadUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce ?? '' },
				body: fd,
			});
			const respJson = await res.json().catch(() => ({}));
			if (!res.ok) {
				setErr((respJson && String(respJson.message)) || 'Upload failed (' + res.status + ').');
				return;
			}
			input.value = '';
			const vr = await fetch(
				kfRest + 'me/pets/' + encodeURIComponent(String(petId)) + '/compliance-vaccines',
				{
					credentials: 'same-origin',
					headers: { Accept: 'application/json', 'X-WP-Nonce': cfg.nonce ?? '' },
				}
			);
			if (vr.ok) {
				const vd = await vr.json();
				setVaccines(Array.isArray(vd.vaccines) ? vd.vaccines : []);
			}
		} catch (e) {
			setErr(e instanceof Error ? e.message : String(e));
		} finally {
			setUploadingKey('');
		}
	};

	const badgeClass = (status: string): string => {
		const s = (status || '').toLowerCase().replace(/\s+/g, '-');
		if (s === 'valid') return 'kfvet-bw-compliance-badge kfvet-bw-compliance-badge--valid';
		if (s === 'expired') return 'kfvet-bw-compliance-badge kfvet-bw-compliance-badge--expired';
		if (s === 'pending-review' || s === 'pending_review')
			return 'kfvet-bw-compliance-badge kfvet-bw-compliance-badge--pending-review';
		return 'kfvet-bw-compliance-badge kfvet-bw-compliance-badge--missing';
	};

	return (
		<div className="kfvet-bw">
			<div className="kfvet-bw-steps" aria-hidden="true">
				{steps.map((s, i) => (
					<span key={s} className={i === stepIndex ? 'is-active' : ''}>
						{stepLabels[s] || s}
					</span>
				))}
			</div>
			{err ? <p className="kfvet-bw-msg-error">{err}</p> : null}
			{okMsg && stepKey !== 'done' ? <p className="kfvet-bw-msg-ok">{okMsg}</p> : null}

			{stepKey === 'location' ? (
				<div className="kfvet-bw-step">
					<h3>Location</h3>
					<div className="kfvet-bw-field">
						<label htmlFor="kfvet-bw-loc">Facility</label>
						<select
							id="kfvet-bw-loc"
							value={locId}
							onChange={(e) => setLocId(e.target.value)}
						>
							<option value="">— Select —</option>
							{locations.map((l) => (
								<option key={l.id} value={String(l.id)}>
									{l.clinic_name || l.name || 'Location #' + l.id}
									{l.campus_name &&
									(l.clinic_name || l.name) &&
									l.campus_name !== (l.clinic_name || l.name)
										? ' — ' + l.campus_name
										: ''}
								</option>
							))}
						</select>
					</div>
					<div className="kfvet-bw-actions">
						<button
							type="button"
							className="button button-primary"
							disabled={!locId}
							onClick={() => setStepIndex(steps.indexOf('pet'))}
						>
							Next
						</button>
					</div>
				</div>
			) : null}

			{stepKey === 'pet' ? (
				<div className="kfvet-bw-step">
					<h3>Pet</h3>
					<div className="kfvet-bw-field">
						<label htmlFor="kfvet-bw-pet">Your pets</label>
						<select
							id="kfvet-bw-pet"
							value={petId ? String(petId) : ''}
							onChange={(e) => setPetId(parseInt(e.target.value, 10) || 0)}
						>
							<option value="">— Select —</option>
							{pets.map((p) => (
								<option key={p.id} value={String(p.id)}>
									{p.title || 'Pet #' + p.id}
								</option>
							))}
						</select>
					</div>
					{kfRest ? (
						<form className="kfvet-bw-add-pet" onSubmit={onAddPet}>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-new-pet">Add pet name</label>
								<input
									id="kfvet-bw-new-pet"
									type="text"
									value={newPetTitle}
									onChange={(e) => setNewPetTitle(e.target.value)}
								/>
							</div>
							<button type="submit" className="button" disabled={addingPet}>
								{addingPet ? 'Adding…' : 'Add pet'}
							</button>
						</form>
					) : null}
					{petId && kfRest ? (
						<div className="kfvet-bw-compliance">
							<h4 className="kfvet-bw-compliance-heading">Required vaccination records</h4>
							{vaccinesBusy ? <p className="kfvet-bw-muted">Loading compliance…</p> : null}
							{vaccinesErr ? <p className="kfvet-bw-msg-error">{vaccinesErr}</p> : null}
							{!vaccinesBusy && !vaccinesErr && vaccines.length < 1 ? (
								<div className="kfvet-bw-compliance-empty">
									<p className="kfvet-bw-muted">
										Your facility has not set which vaccination records are required yet, or the list is empty.
									</p>
								</div>
							) : null}
							<ul className="kfvet-bw-compliance-list">
								{vaccines.map((v, idx) => (
									<li key={idx} className="kfvet-bw-compliance-row">
										<div className="kfvet-bw-compliance-row-head">
											<span className="kfvet-bw-compliance-label">{v.label || 'Vaccine'}</span>
											<span className={badgeClass(v.status || '')}>{v.status || 'missing'}</span>
										</div>
										<div className="kfvet-bw-compliance-upload">
											<input
												className="kfvet-bw-compliance-file"
												type="file"
												accept="application/pdf,image/png,image/jpeg"
												disabled={uploadingKey === (v.norm || v.label)}
												onChange={(e) => {
													const inp = e.target;
													void onUploadVaccine(v, inp);
												}}
											/>
										</div>
									</li>
								))}
							</ul>
						</div>
					) : null}
					<div className="kfvet-bw-actions">
						<button
							type="button"
							className="button"
							disabled={stepIndex <= 0}
							onClick={() => stepIndex > 0 && setStepIndex(stepIndex - 1)}
						>
							Back
						</button>
						<button
							type="button"
							className="button button-primary"
							disabled={!petId}
							onClick={() =>
								setStepIndex(
									steps.indexOf(pickProvider ? 'provider' : 'dates')
								)
							}
						>
							Next
						</button>
					</div>
				</div>
			) : null}

			{stepKey === 'provider' ? (
				<div className="kfvet-bw-step">
					<h3>Provider</h3>
					{cliniciansBusy ? <p className="kfvet-bw-muted">Loading clinicians…</p> : null}
					{cliniciansErr ? <p className="kfvet-bw-msg-error">{cliniciansErr}</p> : null}
					<div className="kfvet-bw-provider-grid" role="radiogroup" aria-label="Provider">
						<button
							type="button"
							className={
								'kfvet-bw-provider-card kfvet-bw-provider-card--any' +
								(clinicianPick === 0 ? ' is-selected' : '')
							}
							onClick={() => setClinicianPick(0)}
						>
							<span className="kfvet-bw-provider-card-title">No Preference / Any Available</span>
							<span className="kfvet-bw-provider-card-sub">
								We will assign an available clinician.
							</span>
						</button>
						{clinicians.map((m) => {
							const specs = typeof m.kf_specialties === 'string' ? m.kf_specialties.trim() : '';
							const bioHtml = typeof m.kf_public_bio === 'string' ? m.kf_public_bio : '';
							const preview = bioPreview(bioHtml);
							const showReadMore = bioHtml.trim().length > 0 && (preview.truncated || preview.hasHtml);
							return (
								<div
									key={m.id}
									role="button"
									tabIndex={0}
									className={
										'kfvet-bw-provider-card kfvet-bw-provider-card--clinician' +
										(clinicianPick === m.id ? ' is-selected' : '')
									}
									onClick={() => setClinicianPick(m.id)}
									onKeyDown={(ev) => {
										if (ev.key === 'Enter' || ev.key === ' ') {
											ev.preventDefault();
											setClinicianPick(m.id);
										}
									}}
								>
									{m.avatar_url ? (
										<img
											className="kfvet-bw-provider-avatar"
											src={m.avatar_url}
											alt=""
											width={48}
											height={48}
											loading="lazy"
										/>
									) : (
										<span
											className="kfvet-bw-provider-avatar kfvet-bw-provider-avatar-placeholder"
											aria-hidden
										/>
									)}
									<span className="kfvet-bw-provider-card-title">
										{m.name || 'Provider #' + m.id}
									</span>
									{specs ? (
										<span className="kfvet-bw-provider-specialties">{specs}</span>
									) : null}
									{preview.preview ? (
										<p className="kfvet-bw-provider-bio-preview">{preview.preview}</p>
									) : null}
									{showReadMore ? (
										<button
											type="button"
											className="kfvet-bw-provider-read-bio"
											onClick={(ev) => {
												ev.stopPropagation();
												setBioModal({ name: m.name || 'Provider #' + m.id, html: bioHtml });
											}}
										>
											Read full bio
										</button>
									) : null}
								</div>
							);
						})}
					</div>
					<div className="kfvet-bw-actions">
						<button
							type="button"
							className="button"
							onClick={() => setStepIndex(steps.indexOf('pet'))}
						>
							Back
						</button>
						<button
							type="button"
							className="button button-primary"
							onClick={() => setStepIndex(steps.indexOf('dates'))}
						>
							Next
						</button>
					</div>
				</div>
			) : null}

			{stepKey === 'dates' ? (
				<div className="kfvet-bw-step">
					<h3>Dates (your local time)</h3>
					<div className="kfvet-bw-field">
						<label htmlFor="kfvet-bw-start">Check-in</label>
						<input
							id="kfvet-bw-start"
							type="datetime-local"
							value={startLocal}
							onChange={(e) => setStartLocal(e.target.value)}
						/>
					</div>
					<div className="kfvet-bw-field">
						<label htmlFor="kfvet-bw-end">Check-out</label>
						<input
							id="kfvet-bw-end"
							type="datetime-local"
							value={endLocal}
							onChange={(e) => setEndLocal(e.target.value)}
						/>
					</div>
					<div className="kfvet-bw-actions">
						<button
							type="button"
							className="button"
							onClick={() =>
								setStepIndex(steps.indexOf(pickProvider ? 'provider' : 'pet'))
							}
						>
							Back
						</button>
						<button type="button" className="button button-primary" onClick={() => void checkAvailability()}>
							Check availability
						</button>
					</div>
				</div>
			) : null}

			{stepKey === 'room' ? (
				<div className="kfvet-bw-step">
					<h3>Choose a room</h3>
					<div className="kfvet-bw-room-list">
						{rooms.map((m) => (
							<label key={m.id}>
								<input
									type="radio"
									name="kfvet-bw-room"
									checked={roomId === m.id}
									onChange={() => setRoomId(m.id)}
								/>{' '}
								{m.title || 'Room #' + m.id}
							</label>
						))}
					</div>
					<div className="kfvet-bw-actions">
						<button
							type="button"
							className="button"
							onClick={() => setStepIndex(steps.indexOf('dates'))}
						>
							Back
						</button>
						<button
							type="button"
							className="button button-primary"
							disabled={!roomId}
							onClick={() => setStepIndex(steps.indexOf('addons'))}
						>
							Next
						</button>
					</div>
				</div>
			) : null}

			{stepKey === 'addons' ? (
				<div className="kfvet-bw-step">
					<h3>Add-ons, Boarding & notes</h3>
					{boardingCfgErr ? <p className="kfvet-bw-msg-error">{boardingCfgErr}</p> : null}
					{boardingCfg ? (
						<div className="kfvet-bw-boarding">
							<h4>Boarding options</h4>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-pet-size">Pet size (for rate)</label>
								<select
									id="kfvet-bw-pet-size"
									value={petSize}
									onChange={(e) => setPetSize(e.target.value)}
								>
									<option value="small">Small</option>
									<option value="medium">Medium</option>
									<option value="large">Large</option>
								</select>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-pet-count">Number of pets</label>
								<input
									id="kfvet-bw-pet-count"
									type="number"
									min={1}
									max={20}
									value={petCount}
									onChange={(e) =>
										setPetCount(Math.max(1, parseInt(e.target.value, 10) || 1))
									}
								/>
							</div>
							{boardingCfg.boarding_emergency_drop_enabled ? (
								<p>
									<label>
										<input
											type="checkbox"
											checked={emergencyDrop}
											onChange={(e) => setEmergencyDrop(e.target.checked)}
										/>{' '}
										Emergency drop-off (fee may apply)
									</label>
								</p>
							) : null}
							{boardingCfg.boarding_extended_hours_enabled ? (
								<p>
									<label>
										<input
											type="checkbox"
											checked={extendedPickup}
											onChange={(e) => setExtendedPickup(e.target.checked)}
										/>{' '}
										Extended pick-up window (fee may apply)
									</label>
								</p>
							) : null}
							{boardingCfg.boarding_charge_extra_day_after_extended ? (
								<p>
									<label>
										<input
											type="checkbox"
											checked={extraDayAfterExtended}
											onChange={(e) => setExtraDayAfterExtended(e.target.checked)}
										/>{' '}
										Pick-up after extended hours — charge extra day
									</label>
								</p>
							) : null}
							{boardingCfg.boarding_food_enabled ? (
								<p>
									<label>
										<input
											type="checkbox"
											checked={kennelFood}
											onChange={(e) => setKennelFood(e.target.checked)}
										/>{' '}
										Kennel-provided food
									</label>
								</p>
							) : null}
							{quoteBusy ? <p className="kfvet-bw-muted">Updating estimate…</p> : null}
							{quoteErr ? <p className="kfvet-bw-msg-error">{quoteErr}</p> : null}
							{quote ? (
								<div>
									<h4>Estimate</h4>
									<pre className="kfvet-bw-muted" style={{ whiteSpace: 'pre-wrap', fontSize: 12 }}>
										{JSON.stringify(quote, null, 2)}
									</pre>
								</div>
							) : null}
						</div>
					) : null}
					{boardingCfg?.boarding_intake_form_enabled ? (
						<div className="kfvet-bw-intake">
							<h4>Intake</h4>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-em-name">Emergency contact name</label>
								<input
									id="kfvet-bw-em-name"
									type="text"
									value={intakeName}
									onChange={(e) => setIntakeName(e.target.value)}
									autoComplete="name"
								/>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-em-phone">Emergency contact phone</label>
								<input
									id="kfvet-bw-em-phone"
									type="tel"
									value={intakePhone}
									onChange={(e) => setIntakePhone(e.target.value)}
									autoComplete="tel"
								/>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-intake-notes">Special instructions</label>
								<textarea
									id="kfvet-bw-intake-notes"
									rows={3}
									value={intakeNotes}
									onChange={(e) => setIntakeNotes(e.target.value)}
								/>
							</div>
						</div>
					) : null}
					{boardingCfg?.boarding_interview_enabled ? (
						<div className="kfvet-bw-interview">
							<p>
								<label>
									<input
										type="checkbox"
										checked={interviewRequested}
										onChange={(e) => setInterviewRequested(e.target.checked)}
									/>{' '}
									Request a pre-boarding interview
								</label>
							</p>
							{boardingCfg.boarding_interview_instructions ? (
								<p className="kfvet-bw-muted">
									{String(boardingCfg.boarding_interview_instructions)}
								</p>
							) : null}
						</div>
					) : null}
					<p className="description">
						Optional grooming or special requests (included in the booking title).
					</p>
					<div className="kfvet-bw-field">
						<label htmlFor="kfvet-bw-notes">Notes</label>
						<textarea
							id="kfvet-bw-notes"
							rows={4}
							value={notes}
							onChange={(e) => setNotes(e.target.value)}
						/>
					</div>
					<div className="kfvet-bw-actions">
						<button
							type="button"
							className="button"
							onClick={() => setStepIndex(steps.indexOf('room'))}
						>
							Back
						</button>
						<button type="button" className="button button-primary" onClick={() => void submitBooking()}>
							Submit request
						</button>
					</div>
				</div>
			) : null}

			{stepKey === 'done' ? (
				<div className="kfvet-bw-step">
					<h3>Thank you</h3>
					<p className="kfvet-bw-msg-ok">{okMsg}</p>
					{checkoutUrl ? (
						<p>
							<a className="button button-primary" href={checkoutUrl}>
								Continue to checkout
							</a>
						</p>
					) : null}
				</div>
			) : null}

			{bioModal && typeof document !== 'undefined'
				? createPortal(
						<div className="kfvet-bw-provider-bio-modal" role="dialog" aria-modal="true">
							<button
								type="button"
								className="kfvet-bw-provider-bio-modal-backdrop"
								aria-label="Close"
								onClick={() => setBioModal(null)}
							/>
							<div className="kfvet-bw-provider-bio-modal-panel">
								<h4 className="kfvet-bw-provider-bio-modal-title">{bioModal.name}</h4>
								<div
									className="kfvet-bw-provider-bio-modal-body"
									dangerouslySetInnerHTML={{ __html: bioModal.html }}
								/>
								<div className="kfvet-bw-provider-bio-modal-actions">
									<button type="button" className="button button-primary" onClick={() => setBioModal(null)}>
										Close
									</button>
								</div>
							</div>
						</div>,
						document.body
				  )
				: null}
		</div>
	);
}
