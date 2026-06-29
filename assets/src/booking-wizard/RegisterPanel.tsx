import React, { FormEvent, useState } from 'react';

declare global {
	interface Window {
		kfvetBookingWizard?: VetBookingWizardCfg;
	}
}

export interface VetBookingWizardCfg {
	restUrl: string;
	kennelflowRestUrl?: string;
	boardingRestUrl?: string;
	nonce?: string;
	isLoggedIn?: boolean;
	loginUrl?: string;
	allowOwnerClinicianSelection?: boolean;
	allowOwnerOnlineBoarding?: boolean;
	complianceUploadUrl?: string;
	complianceUploadAvailable?: boolean;
	i18n?: Record<string, string>;
}

export function RegisterPanel(props: {
	cfg: VetBookingWizardCfg;
	i18n: Record<string, string>;
	kfRest: string;
}): React.ReactElement {
	const { cfg, i18n, kfRest } = props;
	const [first, setFirst] = useState('');
	const [last, setLast] = useState('');
	const [email, setEmail] = useState('');
	const [password, setPassword] = useState('');
	const [trap, setTrap] = useState('');
	const [busy, setBusy] = useState(false);
	const [err, setErr] = useState('');
	const [ok, setOk] = useState('');

	const onSubmit = async (ev: FormEvent) => {
		ev.preventDefault();
		setErr('');
		setOk('');
		if (!kfRest) {
			setErr('Registration is not available on this site.');
			return;
		}
		setBusy(true);
		try {
			const headers: Record<string, string> = {
				'Content-Type': 'application/json',
				Accept: 'application/json',
			};
			if (cfg.nonce) headers['X-WP-Nonce'] = cfg.nonce;
			const res = await fetch(kfRest + 'register', {
				method: 'POST',
				credentials: 'same-origin',
				headers,
				body: JSON.stringify({
					first_name: first.trim(),
					last_name: last.trim(),
					email: email.trim(),
					password,
					kf_trap: trap,
				}),
			});
			const raw = await res.text();
			let data: { success?: boolean; message?: string; code?: string } | null = null;
			try {
				data = raw ? JSON.parse(raw) : null;
			} catch {
				data = null;
			}
			if (!res.ok) {
				setErr((data && (data.message || data.code)) || raw || 'Registration failed (' + res.status + ').');
				return;
			}
			if (data && data.success) {
				setOk(
					i18n.registerSuccess ||
						'Account created. Check your email and click the verification link. Then log in to book.'
				);
			}
		} catch (e) {
			setErr(e instanceof Error ? e.message : String(e));
		} finally {
			setBusy(false);
		}
	};

	return (
		<div className="kfvet-bw">
			<div className="kfvet-bw-step kfvet-bw-logged-out">
				<h3>Book boarding</h3>
				<p>{i18n.needLogin || 'Log in to continue.'}</p>
				<p>
					<a className="button button-primary" href={cfg.loginUrl || '#'}>
						Log in
					</a>
				</p>
			</div>
			{kfRest ? (
				<div className="kfvet-bw-step kfvet-bw-register">
					<h3>{i18n.createAccount || 'Create an account'}</h3>
					<p className="kfvet-bw-muted">
						{i18n.registerIntro ||
							'Create an account to book. We will email you a verification link.'}
					</p>
					{err ? <p className="kfvet-bw-msg-error">{err}</p> : null}
					{ok ? <p className="kfvet-bw-msg-ok">{ok}</p> : null}
					{ok ? null : (
						<form className="kfvet-bw-register-form" onSubmit={onSubmit}>
							<div className="kfvet-bw-field kfvet-bw-honeypot" aria-hidden="true">
								<label htmlFor="kfvet-bw-trap">Leave blank</label>
								<input
									id="kfvet-bw-trap"
									type="text"
									name="kf_trap"
									value={trap}
									onChange={(e) => setTrap(e.target.value)}
									tabIndex={-1}
									autoComplete="off"
								/>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-reg-first">First name</label>
								<input
									id="kfvet-bw-reg-first"
									type="text"
									value={first}
									onChange={(e) => setFirst(e.target.value)}
									required
									autoComplete="given-name"
								/>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-reg-last">Last name</label>
								<input
									id="kfvet-bw-reg-last"
									type="text"
									value={last}
									onChange={(e) => setLast(e.target.value)}
									required
									autoComplete="family-name"
								/>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-reg-email">Email</label>
								<input
									id="kfvet-bw-reg-email"
									type="email"
									value={email}
									onChange={(e) => setEmail(e.target.value)}
									required
									autoComplete="email"
								/>
							</div>
							<div className="kfvet-bw-field">
								<label htmlFor="kfvet-bw-reg-pass">Password</label>
								<input
									id="kfvet-bw-reg-pass"
									type="password"
									value={password}
									onChange={(e) => setPassword(e.target.value)}
									required
									minLength={8}
									autoComplete="new-password"
								/>
							</div>
							<p className="kfvet-bw-actions">
								<button type="submit" className="button button-secondary" disabled={busy}>
									{busy ? 'Creating…' : i18n.createAccount || 'Create an account'}
								</button>
							</p>
						</form>
					)}
				</div>
			) : null}
		</div>
	);
}
