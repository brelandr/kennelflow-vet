import { createRoot } from 'react-dom/client';
import { FacilitySettingsApp } from './FacilitySettingsApp';
import './facility-settings.css';

const el = document.getElementById('kfvet-facility-settings-root');
if (el) {
	createRoot(el).render(<FacilitySettingsApp />);
}
