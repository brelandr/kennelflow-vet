import { createRoot } from 'react-dom/client';
import { AdminCalendarApp } from './AdminCalendarApp';
import './admin-calendar.css';

const el = document.getElementById('kfvet-calendar-root');
if (el) {
	createRoot(el).render(<AdminCalendarApp />);
}
