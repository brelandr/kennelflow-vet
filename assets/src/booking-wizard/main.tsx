import { createRoot } from 'react-dom/client';
import { BookWizardApp } from './BookWizardApp';
import './booking-wizard.css';

const el = document.getElementById('kfvet-booking-wizard-root');
if (el) {
	createRoot(el).render(<BookWizardApp />);
}
