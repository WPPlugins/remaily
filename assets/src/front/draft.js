/**
 * The form's draft: what the visitor changes is kept in their browser (localStorage, never sent) and put back on their
 * next visit, until the form is sent or reset. Fields marked data-remaily-no-draft (files, payments, consent, quiz,
 * hidden values) and controls outside a field (captchas, the bots' trap) are left out
 *
 * @return {{ restore: Function, clear: Function, step: Function }} restore() puts the draft back, true if it had
 *   anything; step() the step it was on (a form in steps)
 */
const SKIP = ['file', 'password', 'hidden', 'submit', 'button', 'reset', 'image'];

const storage = {
	read: (key) => {
		try {
			return JSON.parse(window.localStorage.getItem(key) || 'null');
		} catch {
			return null;
		}
	},
	write: (key, value) => {
		try {
			window.localStorage.setItem(key, JSON.stringify(value));
		} catch {}
	},
	remove: (key) => {
		try {
			window.localStorage.removeItem(key);
		} catch {}
	},
};

export const setupDraft = (form, { key, days }, repeaters, stepNow = () => 0) => {
	const note = form.querySelector('[data-remaily-draft]');
	const kept = () => [...form.elements].filter((el) => el.name && !SKIP.includes(el.type) && el.closest('[data-remaily-field]:not([data-remaily-no-draft])'));

	// Each name's value: a list for checkboxes, radios and multiple selects
	const values = () => {
		const all = {};

		kept().forEach((el) => {
			if (el.type === 'checkbox' || el.type === 'radio') {
				all[el.name] = [...(all[el.name] || []), ...(el.checked ? [el.value] : [])];
			} else if (el.multiple) {
				all[el.name] = [...el.selectedOptions].map((option) => option.value);
			} else {
				all[el.name] = el.value;
			}
		});

		return all;
	};

	// The form as the page gave it: only what differs is kept, so the page's own values (from the link…) stay
	const start = values();
	let timer = 0;
	let stepThen = 0;

	const save = () => {
		clearTimeout(timer);
		timer = 0;

		const changed = Object.entries(values()).filter(([name, value]) => JSON.stringify(value) !== JSON.stringify(start[name] ?? (Array.isArray(value) ? [] : '')));

		if (changed.length) {
			storage.write(key, { t: Date.now(), rows: repeaters.keys(), s: stepNow(), v: Object.fromEntries(changed) });
		} else {
			storage.remove(key);
		}
	};

	const clear = () => {
		clearTimeout(timer);
		timer = 0;
		storage.remove(key);

		if (note) {
			note.hidden = true;
		}
	};

	const restore = () => {
		const draft = storage.read(key);

		if (!draft?.v || Date.now() - Number(draft.t || 0) > days * 864e5) {
			storage.remove(key);

			return false;
		}

		repeaters.restore(draft.rows || {});
		stepThen = Number(draft.s) || 0;

		let any = false;

		kept().forEach((el) => {
			if (!Object.prototype.hasOwnProperty.call(draft.v, el.name)) {
				return;
			}

			const value = draft.v[el.name];
			const list = [].concat(value).map(String);

			if (el.type === 'checkbox' || el.type === 'radio') {
				el.checked = list.includes(el.value);
			} else if (el.multiple) {
				[...el.options].forEach((option) => (option.selected = list.includes(option.value)));
			} else {
				el.value = String(value);
			}

			any = true;
		});

		if (any && note) {
			note.hidden = false;
		}

		return any;
	};

	const later = () => {
		clearTimeout(timer);
		timer = setTimeout(save, 400);
	};

	form.addEventListener('input', later);
	form.addEventListener('change', later);
	// The last keys typed, as the tab is closed
	window.addEventListener('pagehide', () => timer && save());

	note?.querySelector('[data-remaily-draft-clear]')?.addEventListener('click', () => {
		form.reset();
		kept()[0]?.focus();
	});

	return { restore, clear, step: () => stepThen };
};
