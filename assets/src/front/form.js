/**
 * One form on the page: reads its fields, shows and hides its groups, keeps its outputs and counts up to date,
 * checks it and sends it without a reload
 */
import { resetCaptchas, setupSmartCaptcha } from './captcha.js';
import { setupFiles } from './files.js';
import { load } from './load.js';
import { setupRepeaters } from './repeater.js';
import { track } from './stats.js';
import { matches } from './rules.js';
import { national, setupTel } from './tel.js';
import { utm } from './utm.js';

const data = window.remailyData || {};
// A part only some forms need (steps, draft): its own file, loaded once for every form that asks (parts/)
const part = (name) => (data.parts?.[name] ? load(data.parts[name]).then(() => window.remailyParts?.[name] || Promise.reject(new Error(name))) : Promise.reject(new Error(name)));
const STATUSES = ['sending', 'success', 'invalid', 'failed', 'spam', 'aborted', 'payment'];
const tokens = (el, attr) => (el.getAttribute(attr) || '').split(/\s+/).filter(Boolean);

export function init(root, { beforeSend, checks, derived, stepTransitions }) {
	const form = root.querySelector('form[data-remaily]');

	if (!form || form.remailyReady) {
		return;
	}

	form.remailyReady = true;

	const config = JSON.parse(root.dataset.remailyConfig || '{}');
	const utmInput = form.querySelector('input[name="_remaily_utm"]');

	if (utmInput && Object.keys(utm).length) {
		utmInput.value = JSON.stringify(utm);
	}
	const messages = config.messages || {};
	const groups = config.groups || {};
	const box = form.querySelector('[data-remaily-response]');
	let tried = false;
	let hideTimer = 0;
	// A form in steps (steps.js) and its draft (draft.js), loaded only where a form has them (parts() below)
	let steps = null;
	let draft = null;
	let waiting = null;

	// The success message fades out when the form asks for it (data-remaily-hide: seconds), then the box empties
	const hideLater = () => {
		const seconds = Number(form.dataset.remailyHide);

		if (!seconds) {
			return;
		}

		hideTimer = setTimeout(() => {
			box.classList.add('is-hiding');

			hideTimer = setTimeout(() => {
				box.replaceChildren();
				box.classList.remove('is-hiding');
			}, 200);
		}, seconds * 1000);
	};

	const wrappers = () => [...form.querySelectorAll('[data-remaily-field]')];
	const wrapper = (name) => form.querySelector(`[data-remaily-field="${CSS.escape(name)}"]`);
	// A field's own name: a repeated row's control is named rows[0][phone], its field phone
	const nameOf = (wrap) => wrap.dataset.remailyName || wrap.dataset.remailyField;
	const controls = (wrap) => [...wrap.querySelectorAll('input, select, textarea')].filter((el) => el.name && !el.name.startsWith('_remaily'));
	const groupsOf = (el) => {
		const names = [];

		for (let group = el.parentElement?.closest('[data-remaily-group]'); group; group = group.parentElement?.closest('[data-remaily-group]')) {
			names.push(group.dataset.remailyGroup);
		}

		return names;
	};

	// A field's value: a list for checkboxes and multiple selects; labels instead of values when asked
	const read = (wrap, labels = false) => {
		const els = controls(wrap);
		const picked = [];
		const multiple = wrap.dataset.remailyType === 'checkbox' || els.some((el) => el.multiple && el.tagName === 'SELECT');

		els.forEach((el) => {
			if (el.type === 'checkbox' || el.type === 'radio') {
				if (el.checked) {
					picked.push(labels ? el.closest('.remaily-choice')?.querySelector('.remaily-choice__label')?.textContent ?? el.value : el.value);
				}
			} else if (el.tagName === 'SELECT') {
				[...el.selectedOptions].filter((option) => option.value !== '').forEach((option) => picked.push(labels ? option.textContent : option.value));
			} else if (el.type === 'file') {
				picked.push([...el.files].map((file) => file.name).join(', '));
			} else {
				picked.push(el.value);
			}
		});

		return multiple ? picked : (picked[0] ?? '');
	};

	const conditions = () => {
		const values = {};
		const parents = {};

		// A repeated field's rows count as one list of values, as on the server
		wrappers().forEach((wrap) => {
			const name = nameOf(wrap);

			if (wrap.dataset.remailyName) {
				values[name] = [...(values[name] || []), ...[read(wrap)].flat()];
			} else {
				values[name] = read(wrap);
			}

			parents[name] = groupsOf(wrap);
		});

		let hidden = [];

		// A rule may read a field another group hides: settle in a few passes
		for (let pass = 0; pass < 3; pass++) {
			let visible = { ...values };

			Object.keys(visible).forEach((name) => {
				if (parents[name].some((group) => hidden.includes(group))) {
					visible[name] = Array.isArray(visible[name]) ? [] : '';
				}
			});

			// Values worked out from the others (an add-on's calculations), as remaily_values on the server
			derived.forEach((fn) => (visible = fn(visible, form, hidden) || visible));

			const next = [];

			Object.entries(groups).forEach(([name, group]) => {
				if ((group.parents || []).some((parent) => next.includes(parent))) {
					next.push(name);
				} else if (group.rules?.length && (group.action === 'show') !== matches(group, visible)) {
					next.push(name);
				}
			});

			if (next.join() === hidden.join()) {
				break;
			}

			hidden = next;
		}

		form.querySelectorAll('[data-remaily-group]').forEach((el) => {
			const hide = hidden.includes(el.dataset.remailyGroup);

			if (el.hidden !== hide) {
				el.hidden = hide;
				el.inert = hide;

				if (hide) {
					el.querySelectorAll('[data-remaily-field]').forEach((wrap) => setError(wrap, ''));
				}
			}
		});

		steps?.update();
	};

	const outputs = () => {
		form.querySelectorAll('[data-remaily-output]').forEach((out) => {
			const name = out.dataset.remailyOutput;
			// A repeated field: what each row has, joined
			const wraps = wrappers().filter((wrap) => nameOf(wrap) === name && !wrap.closest('[data-remaily-group][hidden]'));
			const text = wraps
				.map((wrap) => read(wrap, true))
				.map((value) => (Array.isArray(value) ? value.join(', ') : String(value)))
				.filter((value, i, all) => value !== '' || all.length === 1)
				.join(', ');

			out.textContent = text === '' ? out.dataset.empty || '' : (out.dataset.format || '{value}').split('{value}').join(text);
		});

		// Characters as Count::text() counts them (code points, as mb_strlen); remaily:count once the count changes
		form.querySelectorAll('[data-remaily-count]').forEach((out) => {
			const el = wrapper(out.dataset.remailyCount)?.querySelector('input, textarea');
			const count = el ? [...el.value].length : 0;
			const max = Number(out.dataset.max || 0);
			const min = Number(out.dataset.min || 0);
			const over = Boolean(max) && count > max;
			const values = { '{count}': count, '{left}': max ? Math.max(0, max - count) : '', '{max}': max || '', '{over}': max ? Math.max(0, count - max) : '', '{min}': min || '', '{need}': min ? Math.max(0, min - count) : '' };
			const format = (count === 0 && out.dataset.formatEmpty) || (over && out.dataset.formatOver) || out.dataset.format || '{count}';

			out.textContent = format.replace(/\{(count|left|max|over|min|need)\}/g, (token) => values[token]);
			out.style.setProperty('--remaily-count', count);
			out.style.setProperty('--remaily-max', max);
			out.classList.toggle('is-over', over);
			out.classList.toggle('is-under', Boolean(min) && count > 0 && count < min);
			out.classList.toggle('is-empty', count === 0);

			if (out.remailyCount !== undefined && out.remailyCount !== count) {
				out.dispatchEvent(new CustomEvent('remaily:count', { bubbles: true, detail: { id: Number(form.dataset.remaily), form, field: out.dataset.remailyCount, count, max, min, left: max ? max - count : null, over } }));
			}

			out.remailyCount = count;
		});

		// A slider's value beside it ("{value} km"), and how far it is filled for the track (--remaily-range-fill)
		form.querySelectorAll('[data-remaily-range-value]').forEach((out) => {
			const el = out.htmlFor && document.getElementById(out.htmlFor);

			if (!el) {
				return;
			}

			const min = Number(el.min || 0);
			const max = Number(el.max || 100);

			out.textContent = (out.dataset.format || '{value}').split('{value}').join(el.value);
			el.style.setProperty('--remaily-range-fill', `${max > min ? ((Number(el.value) - min) / (max - min)) * 100 : 0}%`);
		});

		// [[name:count]] and [[name:left]] in the text (Text::own_info()), counted the same way
		form.querySelectorAll('[data-remaily-live]').forEach((out) => {
			const [name, key] = out.dataset.remailyLive.split(':');
			const el = wrapper(name)?.querySelector('input, textarea');
			const count = el ? [...el.value].length : 0;
			const max = Number(out.dataset.max || 0);
			const min = Number(out.dataset.min || 0);

			out.textContent = key === 'left' ? (max ? max - count : '') : count;
			out.style.setProperty('--remaily-count', count);
			out.style.setProperty('--remaily-max', max);
			out.classList.toggle('is-over', Boolean(max) && count > max);
			out.classList.toggle('is-under', Boolean(min) && count > 0 && count < min);
		});
	};

	const setError = (wrap, message) => {
		const error = wrap.querySelector('[data-remaily-error]');

		wrap.classList.toggle('is-invalid', Boolean(message));

		if (error) {
			error.textContent = message;
			error.hidden = !message;
		}

		controls(wrap).forEach((el) => {
			if (el.type === 'hidden') {
				return;
			}

			const described = tokens(el, 'aria-describedby').filter((id) => !error || id !== error.id);

			if (message) {
				el.setAttribute('aria-invalid', 'true');

				if (error) {
					described.push(error.id);
				}
			} else {
				el.removeAttribute('aria-invalid');
			}

			if (described.length) {
				el.setAttribute('aria-describedby', described.join(' '));
			} else {
				el.removeAttribute('aria-describedby');
			}
		});
	};

	// The message key of the browser's own checks, named as the server names them
	const problem = (type, el) => {
		const v = el.validity;

		if (v.valueMissing) {
			return type === 'acceptance' ? 'accept_terms' : 'required';
		}

		if (v.typeMismatch || v.patternMismatch || v.badInput || v.stepMismatch) {
			return messages[`invalid_${type}`] ? `invalid_${type}` : 'invalid';
		}

		if (v.tooLong) {
			return 'too_long';
		}

		if (v.tooShort) {
			return 'too_short';
		}

		if (v.rangeUnderflow) {
			return { date: 'date_too_early', time: 'time_too_early' }[type] || 'number_too_small';
		}

		if (v.rangeOverflow) {
			return { date: 'date_too_late', time: 'time_too_late' }[type] || 'number_too_large';
		}

		if (el.type === 'file') {
			const max = Number(el.dataset.remailyMaxSize || 0);

			if (el.dataset.remailyMaxFiles && el.files.length > Number(el.dataset.remailyMaxFiles)) {
				return 'upload_too_many';
			}

			const accept = (el.accept || '').toLowerCase().split(',').filter(Boolean);

			for (const file of el.files) {
				if (max && file.size > max) {
					return 'upload_file_too_large';
				}

				if (accept.length && !accept.some((ext) => file.name.toLowerCase().endsWith(ext))) {
					return 'upload_file_type_invalid';
				}
			}
		}

		return '';
	};

	const check = (wrap) => {
		if (wrap.closest('[data-remaily-group][hidden]')) {
			setError(wrap, '');

			return true;
		}

		const els = controls(wrap);
		let key = wrap.hasAttribute('data-remaily-required') && !els.some((el) => el.checked) ? 'required' : '';

		for (const el of els) {
			key = key || problem(wrap.dataset.remailyType, el);
		}

		// An inverted acceptance: sent only with the box clear
		if (!key && wrap.hasAttribute('data-remaily-invert') && els.some((el) => el.checked)) {
			key = 'accept_terms';
		}

		// Typed again (Confirm): the same as its field, whatever the case
		const again = wrap.querySelector('[data-remaily-match]');

		if (!key && again) {
			const other = wrapper(again.dataset.remailyMatch)?.querySelector('input, textarea');
			const a = again.value.trim().toLowerCase();
			const b = (other?.value || '').trim().toLowerCase();

			key = a !== b && (a || b) ? 'confirm_mismatch' : '';
		}

		let text = key ? messages[key] || messages.invalid || '' : '';

		// An add-on's own check: a message key, or its own text
		for (const fn of key ? [] : checks) {
			key = fn(wrap) || '';
			text = key ? messages[key] || key : '';

			if (key) {
				break;
			}
		}

		setError(wrap, text);

		return !key;
	};

	const setStatus = (status) => {
		root.classList.remove(...STATUSES.map((s) => `is-${s}`));

		if (status) {
			root.classList.add(`is-${status}`);
		}

		form.toggleAttribute('aria-busy', status === 'sending');
	};

	const emit = (name, response = null, cancelable = false) =>
		form.dispatchEvent(new CustomEvent(`remaily:${name}`, { bubbles: true, cancelable, detail: { id: Number(form.dataset.remaily), form, response } }));

	// The first field with an error, on its step
	const focusFirst = (scope = form) => {
		const el = scope.querySelector('[aria-invalid="true"]') || form.querySelector('[aria-invalid="true"]');

		steps?.reveal(el);
		el?.focus();
	};

	// A message of the script's own, in the form's response template (Renderer::alert_templates()), the text escaped
	const alert = (status, message) => {
		const template = form.querySelector(`template[data-remaily-alert="${status}"]`) || form.querySelector('template[data-remaily-alert="failed"]');
		const text = document.createElement('span');

		text.textContent = message;

		if (!template) {
			box.replaceChildren(text);

			return;
		}

		box.innerHTML = template.innerHTML.split('%%remaily-message%%').join(text.innerHTML);
	};

	const post = (withNonce) =>
		fetch(`${data.restUrl}forms/${form.dataset.remaily}/submit`, {
			method: 'POST',
			body: new FormData(form),
			credentials: 'same-origin',
			headers: withNonce && form.dataset.nonce ? { 'X-WP-Nonce': form.dataset.nonce } : {},
		});

	const send = async () => {
		setStatus('sending');
		clearTimeout(hideTimer);
		box.classList.remove('is-hiding');
		box.replaceChildren();

		try {
			for (const fn of beforeSend) {
				await fn(form);
			}

			// A browser's autofill may fill the hidden spam trap too: that's a person, not a bot
			const trap = form.querySelector('.remaily__hp input');

			if (trap?.value && [':autofill', ':-webkit-autofill'].some((selector) => { try { return trap.matches(selector); } catch { return false; } })) {
				trap.value = '';
			}

			let res = await post(true);

			// A cached page's nonce has expired: send as a visitor
			if (res.status === 403 && form.dataset.nonce) {
				res = await post(false);
			}

			const json = await res.json();

			if (!res.ok || !json.status) {
				throw new Error(json.message || res.statusText);
			}

			wrappers().forEach((wrap) => setError(wrap, ''));
			(json.invalid || []).forEach(({ field, message }) => {
				const wrap = wrapper(field);

				if (wrap) {
					setError(wrap, message);
				}
			});

			setStatus(json.status);
			box.innerHTML = json.html || '';

			if (!box.innerHTML) {
				alert(json.status, json.message);
			}

			if (json.status === 'invalid') {
				focusFirst();
			}

			if (json.status === 'success') {
				tried = false;
				form.reset();
				hideLater();
			}


			resetCaptchas(form);

			if (json.data?.script) {
				await load(json.data.script);
			}

			emit('sent', json);
			emit(json.status, json);

			if (json.redirect) {
				window.location.assign(json.redirect);
			}
		} catch (err) {
			setStatus('failed');
			alert('failed', messages.failed || err.message);
			emit('failed');
		}
	};

	form.addEventListener('submit', (event) => {
		event.preventDefault();

		if (root.classList.contains('is-sending')) {
			return;
		}

		// The steps' script still on its way: Enter goes on once it's there, the form isn't sent whole
		if (waiting) {
			waiting.then(() => form.requestSubmit());

			return;
		}

		// Enter before the last step: the next step, not the sending
		if (steps && !steps.last()) {
			steps.next();

			return;
		}

		tried = true;

		// A number with only its code (sent with Enter) is empty
		form.querySelectorAll('[data-remaily-mask]').forEach((el) => !national(el.value, el.dataset.remailyMask, el.dataset.remailyTrunk || '') && (el.value = ''));

		if (wrappers().map(check).includes(false)) {
			setStatus('invalid');
			alert('invalid', messages.invalid || '');
			focusFirst();
			emit('invalid');

			return;
		}

		// The editor's preview checks the fields but sends nothing
		if (form.dataset.remailyPreview) {
			setStatus('success');
			alert('success', form.dataset.remailyPreview);

			return;
		}

		if (emit('submit', null, true)) {
			send();
		}
	});

	// A time where the browser has no time field (the input is plain text): "12 35", "1235", "9" as HH:MM, as Time::parse()
	form.addEventListener('change', (event) => {
		const el = event.target;

		if (el.matches?.('input[data-remaily-time]') && el.type !== 'time') {
			const m = el.value.trim().match(/^(\d{1,2})(?:\s*[\s:.,hH-]\s*(\d{1,2}))?$/) || el.value.trim().match(/^(\d{1,2})(\d{2})$/);

			if (m && Number(m[1]) < 24 && Number(m[2] || 0) < 60) {
				el.value = `${m[1].padStart(2, '0')}:${String(m[2] || 0).padStart(2, '0')}`;
			}
		}
	}, true);

	// A date with no value yet: its "dd.mm.yyyy" looks like a placeholder (style.scss)
	const dates = () => form.querySelectorAll('input[type="date"]').forEach((el) => el.classList.toggle('is-empty', !el.value));

	const changed = (event) => {
		// Exclusive checkboxes: ticking one clears the others
		if (event.type === 'change' && event.target.checked && event.target.closest('[data-remaily-exclusive]')) {
			controls(event.target.closest('[data-remaily-field]')).forEach((el) => el !== event.target && (el.checked = false));
		}

		conditions();
		outputs();

		if (event.target.type === 'date') {
			dates();
		}

		const wrap = event.target.closest?.('[data-remaily-field]');

		if (wrap && (tried || wrap.classList.contains('is-invalid'))) {
			check(wrap);
		}

		// A field typed again checks once more as its field changes
		if (wrap) {
			form.querySelectorAll(`[data-remaily-match="${CSS.escape(nameOf(wrap))}"]`).forEach((again) => {
				const confirm = again.closest('[data-remaily-field]');

				if (confirm.classList.contains('is-invalid') || (tried && again.value)) {
					check(confirm);
				}
			});
		}
	};

	// A rating not required: the one picked, clicked again, is cleared; a <label> around the stars doesn't pick the
	// first one when its own words are clicked
	let rated = null;

	form.addEventListener('pointerdown', (event) => {
		const input = event.target.closest?.('[data-remaily-rating="clear"] .remaily-rating__input');

		rated = input?.checked ? input : null;
	});

	form.addEventListener('click', (event) => {
		const around = event.target.closest?.('label');

		if (around && !event.target.closest('.remaily-rating') && around.querySelector('.remaily-rating')) {
			event.preventDefault();

			return;
		}

		const input = event.target.closest?.('.remaily-rating__input');

		if (input && input === rated) {
			input.checked = false;
			rated = null;
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}
	});

	// A link used as the submit button; a date opens its calendar wherever it's clicked, not only on the icon
	form.addEventListener('click', (event) => {
		if (event.target.closest('[data-remaily-submit]')) {
			event.preventDefault();
			form.requestSubmit();
		}

		if (event.target.matches?.('input[type="date"]:not([readonly], :disabled)')) {
			try {
				event.target.showPicker();
			} catch {}
		}
	});

	form.addEventListener('keydown', (event) => {
		if (event.key === ' ' && event.target.closest('[data-remaily-submit]')) {
			event.preventDefault();
			form.requestSubmit();
		}
	});

	const tel = setupTel(form);
	const repeaters = setupRepeaters(form, {
		prepare: tel.prepare,
		update: () => {
			conditions();
			outputs();
		},
	});

	form.addEventListener('input', changed);
	form.addEventListener('change', changed);

	form.addEventListener('reset', () => {
		// The controls are reset after this event
		draft?.clear();

		setTimeout(() => {
			repeaters.reset();
		wrappers().forEach((wrap) => setError(wrap, ''));
			form.querySelectorAll('.remaily-flagged > select').forEach(tel.flagged);
			conditions();
			outputs();
			dates();
			steps?.first();
			emit('reset');
		});
	});

	// window.remaily.check(): the fields inside an element of this form
	form.remailyCheck = (scope) => {
		const ok = !wrappers()
			.filter((wrap) => scope === form || scope.contains(wrap))
			.map(check)
			.includes(false);

		if (!ok) {
			focusFirst(scope);
		}

		return ok;
	};

	setupSmartCaptcha(form);
	setupFiles(form);

	// Signature pads: their own file, loaded only for a form with one
	if (form.querySelector('[data-remaily-signature]')) {
		part('signature')
			.then(({ setupSignatures }) => setupSignatures(form))
			.catch(() => {});
	}
	dates();

	// What only some forms need, each a file of its own loaded with them: the steps, the draft (the editor's preview
	// keeps none). The first step shows meanwhile, as it will once the steps are set up
	const stepped = [...form.querySelectorAll('[data-remaily-step]')];
	const wants = [
		stepped.length ? part('steps') : null,
		config.draft && !form.dataset.remailyPreview ? part('draft') : null,
	];

	stepped.slice(1).forEach((step) => step.setAttribute('data-remaily-step-off', ''));

	// Views and starts: on for most forms, so in this file rather than a request of its own
	if (config.stats) {
		track(form, Number(config.stats) || 1);
	}

	const start = ([stepsPart, draftPart] = []) => {
		steps = stepsPart ? stepsPart.setupSteps(form, { check: (scope) => form.remailyCheck(scope), messages, transitions: stepTransitions }) : null;
		draft = draftPart ? draftPart.setupDraft(form, config.draft, repeaters, () => steps?.index() || 0) : null;
		waiting = null;

		if (draft?.restore()) {
			form.querySelectorAll('.remaily-flagged > select').forEach(tel.flagged);
			conditions();
			steps?.go(draft.step());
			emit('restore');
		}

		conditions();
		outputs();
		dates();
		emit('ready');
	};

	conditions();
	outputs();

	if (!wants.some(Boolean)) {
		start();

		return;
	}

	waiting = Promise.all(wants).then(start, () => {
		// A part that doesn't load: the form still works, all of it shown and sent as one
		stepped.forEach((step) => step.removeAttribute('data-remaily-step-off'));
		waiting = null;
		emit('ready');
	});
}
