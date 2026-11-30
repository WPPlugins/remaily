/**
 * The editor's Preview (Admin\Preview): the form works as on the page, without sending. The gear on the field under
 * the pointer opens its settings in the editor; the editor's selection and the field hovered in its sidebar list are outlined
 * here, and the scroll position survives each reload
 */
(() => {
	const key = 'remaily-preview-scroll';

	try {
		window.scrollTo(0, Number(sessionStorage.getItem(key)) || 0);
		window.addEventListener('scroll', () => sessionStorage.setItem(key, String(window.scrollY)), { passive: true });
	} catch {}

	// A field's own box, or the one drawn around it when the theme hides the control (a file drop zone: the input out
	// of sight in a styled <label>)
	const box = (field) => (field.offsetWidth < 24 || field.offsetHeight < 16 ? field.closest('label') || field.parentElement : field);

	// The field under the pointer: inside its box, or inside the label drawn for it
	const fieldAt = (target) => target.closest?.('[data-remaily-field]') || target.closest?.('label')?.querySelector('[data-remaily-field]');

	const mark = (kind, fields) => {
		document.querySelectorAll(`.${kind}`).forEach((el) => el.classList.remove(kind));
		fields.forEach((field) => box(field).classList.add(kind));
	};

	const gear = document.createElement('button');
	let current = null;
	let hide = 0;

	// The field's line is drawn 4px outside it (preview.css): the gear sits on that line, as a tab of it
	const place = (field) => {
		const rect = box(field).getBoundingClientRect();

		gear.style.top = `${rect.top + window.scrollY - 5 - gear.offsetHeight + 1}px`;
		gear.style.left = `${rect.right + window.scrollX + 5 - gear.offsetWidth}px`;
	};

	const show = (field) => {
		clearTimeout(hide);
		current = field;
		mark('is-remaily-hover', [field]);
		gear.hidden = false;
		place(field);
	};

	// Not at once: the pointer on its way to the gear may cross a gap
	const leave = () => {
		clearTimeout(hide);
		hide = setTimeout(() => {
			current = null;
			mark('is-remaily-hover', []);
			gear.hidden = true;
		}, 300);
	};

	gear.type = 'button';
	gear.className = 'remaily-preview-edit';
	gear.hidden = true;
	gear.title = window.remailyPreview?.edit || '';
	gear.setAttribute('aria-label', gear.title);
	gear.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.325 4.317c.426 -1.756 2.924 -1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543 -.94 3.31 .826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756 .426 1.756 2.924 0 3.35a1.724 1.724 0 0 0 -1.066 2.573c.94 1.543 -.826 3.31 -2.37 2.37a1.724 1.724 0 0 0 -2.572 1.065c-.426 1.756 -2.924 1.756 -3.35 0a1.724 1.724 0 0 0 -2.573 -1.066c-1.543 .94 -3.31 -.826 -2.37 -2.37a1.724 1.724 0 0 0 -1.065 -2.572c-1.756 -.426 -1.756 -2.924 0 -3.35a1.724 1.724 0 0 0 1.066 -2.573c-.94 -1.543 .826 -3.31 2.37 -2.37c1 .608 2.296 .07 2.572 -1.065z" /><path d="M9 12a3 3 0 1 0 6 0a3 3 0 0 0 -6 0" /></svg>';
	document.body.append(gear);

	gear.addEventListener('click', () => current && window.parent.postMessage({ remaily: 'select', name: current.dataset.remailyField }, '*'));

	document.addEventListener('mouseover', (event) => {
		// On the gear: its field stays the current one
		if (event.target.closest?.('.remaily-preview-edit')) {
			clearTimeout(hide);

			return;
		}

		const field = fieldAt(event.target);

		field ? show(field) : leave();
	});

	document.documentElement.addEventListener('mouseleave', leave);

	// Links stay on the preview
	document.addEventListener('click', (event) => event.target.closest?.('a[href]') && event.preventDefault(), true);

	window.addEventListener('message', (event) => {
		const kind = { selected: 'is-remaily-selected', hovered: 'is-remaily-hovered' }[event.data?.remaily];

		if (event.source !== window.parent || !kind) {
			return;
		}

		mark(kind, document.querySelectorAll(`[data-remaily-field="${CSS.escape(event.data.name || '')}"]`));
	});
})();
