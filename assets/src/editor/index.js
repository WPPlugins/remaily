/**
 * The form editor (Contact Form → Contact Forms → a form)
 */
import { createRoot } from '@wordpress/element';
import App from './app.js';
import * as controls from './controls.js';
import { Icon } from './icons.js';
import Message from './parts/message.js';
import './editor.scss';

// The editor's controls, for the tabs add-ons add (remaily.tabs)
window.remailyEditorUI = { ...controls, Icon, Message };

// Mounted once every script of the page has run, so add-ons' tabs (remaily.tabs) are there
const start = () => {
	const mount = document.getElementById('remaily-editor');

	if (mount) {
		createRoot(mount).render(<App />);
	}
};

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
