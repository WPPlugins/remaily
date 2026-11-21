/**
 * File fields: the files picked, listed under the input with a button to take each one out. Several files add up
 * as they're picked, and a drop zone takes files dropped on it. The markup is the field template's
 * (fields/file/default/field.php): a theme that leaves it out keeps the browser's own input.
 */
const key = (file) => `${file.name}|${file.size}|${file.lastModified}`;

const parts = (input) => {
	const wrap = input.closest('[data-remaily-field]');

	return { list: wrap?.querySelector('[data-remaily-files]'), item: wrap?.querySelector('template[data-remaily-file]') };
};

const KINDS = ['image', 'audio', 'video'];

// "1.2 MB", "340 kB": in the page's language
const size = (bytes) => {
	const mb = bytes >= 1e6;

	try {
		return new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'unit', unit: mb ? 'megabyte' : 'kilobyte', maximumFractionDigits: mb ? 1 : 0 }).format(mb ? bytes / 1e6 : Math.max(1, bytes / 1e3));
	} catch {
		return mb ? `${(bytes / 1e6).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1e3))} kB`;
	}
};

// Whether a file fits the field: its size and type, as the check before sending (form.js)
const fits = (input, file) => {
	const max = Number(input.dataset.remailyMaxSize || 0);
	const accept = (input.accept || '').toLowerCase().split(',').filter(Boolean);

	return !(max && file.size > max) && !(accept.length && !accept.some((ext) => file.name.toLowerCase().endsWith(ext)));
};

// The input holds exactly these files
const put = (input, files) => {
	const transfer = new DataTransfer();

	files.forEach((file) => transfer.items.add(file));
	input.files = transfer.files;
};

const render = (input) => {
	const { list, item } = parts(input);
	const files = input.remailyFiles || [];

	list.replaceChildren(
		...files.map((file, index) => {
			const row = item.content.firstElementChild.cloneNode(true);
			const remove = row.querySelector('[data-remaily-file-remove]');

			const kind = KINDS.find((name) => file.type.startsWith(`${name}/`)) || 'file';
			const sizeEl = row.querySelector('[data-remaily-file-size]');

			row.querySelector('[data-remaily-file-name]').textContent = file.name;
			row.querySelectorAll('[data-kind]').forEach((icon) => icon.dataset.kind !== kind && icon.remove());
			row.classList.toggle('is-invalid', !fits(input, file));

			if (sizeEl) {
				sizeEl.textContent = size(file.size);
			}

			if (remove) {
				remove.dataset.index = String(index);
				remove.setAttribute('aria-label', `${remove.getAttribute('aria-label') || ''} ${file.name}`.trim());
			}

			return row;
		}),
	);
	list.hidden = !files.length;
};

export const setupFiles = (form) => {
	if (typeof DataTransfer === 'undefined') {
		return;
	}

	// The button or drop zone stands in for the browser's input, which stays for the keyboard and screen readers
	form.querySelectorAll('[data-remaily-picker]').forEach((picker) => picker.classList.add('is-ready'));

	const zone = (event) => event.target.closest?.('[data-remaily-drop]');

	form.addEventListener('dragover', (event) => {
		if (zone(event) && event.dataTransfer?.types.includes('Files')) {
			event.preventDefault();
			event.dataTransfer.dropEffect = 'copy';
			zone(event).classList.add('is-over');
		}
	});

	form.addEventListener('dragleave', (event) => {
		if (zone(event) && !zone(event).contains(event.relatedTarget)) {
			zone(event).classList.remove('is-over');
		}
	});

	// Dropped files join the ones picked (one file: it takes the place of the last), then the field is checked as after a pick
	form.addEventListener('drop', (event) => {
		const drop = zone(event);
		const input = drop?.closest('[data-remaily-picker]')?.querySelector('input[type="file"]');

		if (!drop) {
			return;
		}

		event.preventDefault();
		drop.classList.remove('is-over');

		const dropped = [...(event.dataTransfer?.files || [])];

		if (!input || input.disabled || !dropped.length) {
			return;
		}

		put(input, input.multiple ? [...(input.remailyFiles || []), ...dropped] : dropped.slice(0, 1));
		input.dispatchEvent(new Event('change', { bubbles: true }));
	});

	// Delegated: a repeated row's file inputs are clones made later
	form.addEventListener(
		'change',
		(event) => {
			const input = event.target;

			if (input.type !== 'file' || !parts(input).item) {
				return;
			}

			const picked = [...input.files];
			let files = picked;

			// Several files: the new ones join the ones kept, and a picker closed without a pick takes none away
			if (input.multiple) {
				const known = new Set((input.remailyFiles || []).map(key));

				files = [...(input.remailyFiles || []), ...picked.filter((file) => !known.has(key(file)))];

				if (files.length !== picked.length) {
					put(input, files);
				}
			}

			input.remailyFiles = files;
			render(input);
		},
		true,
	);

	form.addEventListener('click', (event) => {
		const remove = event.target.closest?.('[data-remaily-file-remove]');
		const input = remove?.closest('[data-remaily-field]')?.querySelector('input[type="file"]');

		if (!input) {
			return;
		}

		event.preventDefault();

		const files = (input.remailyFiles || []).filter((_, index) => index !== Number(remove.dataset.index));

		input.remailyFiles = files;
		put(input, files);
		render(input);
		// The field is checked again and its conditions run, as after a pick
		input.dispatchEvent(new Event('change', { bubbles: true }));

		// Focus stays in the field: the next file's button, or the input once none is left
		(parts(input).list.querySelector(`[data-index="${Math.min(Number(remove.dataset.index), files.length - 1)}"]`) || input).focus();
	});

	// After the controls are reset (the event comes before)
	form.addEventListener('reset', () =>
		setTimeout(() =>
			form.querySelectorAll('input[type="file"]').forEach((input) => {
				if (input.remailyFiles && parts(input).item) {
					input.remailyFiles = [];
					render(input);
				}
			}),
		),
	);
};
