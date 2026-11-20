/**
 * A form in steps (Front\Steps): one [data-remaily-step] shown at a time. Next checks the step's fields first, Back
 * doesn't; a step its conditions hide is skipped and not counted. Back, Next and the progress work in a step, or
 * once outside the steps for all of them; submit buttons outside the steps wait for the last one. The numbers
 * ([data-remaily-step-number]: current, total) follow: in a step its own number, outside the steps the one shown.
 * Without this script every step shows and the form is sent as one.
 *
 * A theme's own way of moving, all optional:
 * - Events on the <form>, detail { id, form, from, to, fromStep, toStep, direction } (indexes among the steps shown,
 *   direction forward or back): remaily:beforestep (cancelable: preventDefault() keeps the step), remaily:step (moved).
 * - CSS: while moving, the step left has .is-leaving, then the next one .is-entering, and the form's wrapper
 *   data-remaily-direction; the script waits for the animations they start (keyframes: a step comes from display:none).
 * - window.remaily.stepTransitions: async ( { phase: 'leave'|'enter', step, ...detail } ) => {} steps awaited the same
 *   way, for an animation library.
 * - form.remailySteps: next(), back(), go( index ), index(), count(), to drive it from a script.
 *
 * @return {{ next: Function, last: Function, reveal: Function, update: Function, first: Function, index: Function, go: Function }|null}
 */
export const setupSteps = (form, { check, messages, transitions = [] }) => {
	const all = [...form.querySelectorAll('[data-remaily-step]')];

	if (!all.length) {
		return null;
	}

	const root = form.closest('.remaily') || form;
	const submits = [...form.querySelectorAll('[data-remaily-type="submit"], [data-remaily-submit]')].filter((el) => !el.closest('[data-remaily-step]'));
	// Shown: not hidden by its conditions
	const shown = () => all.filter((step) => !step.hidden);
	let current = all[0];
	let moving = false;

	root.classList.add('has-steps');
	all.forEach((step) => (step.tabIndex = -1));

	// Read out as a step shows ("Step 2 of 3: Your details"), for screen readers; not seen
	const live = document.createElement('div');

	live.className = 'remaily-sr';
	live.setAttribute('aria-live', 'polite');
	live.setAttribute('aria-atomic', 'true');
	form.append(live);

	// Words with the steps' values ({current}, {prev_title}…), for the step at an index among those shown
	const fill = (format, list, at) => {
		const title = (i) => list[i]?.dataset.remailyStepTitle || '';
		const values = {
			current: at + 1,
			total: list.length,
			prev: at > 0 ? at : '',
			next: at < list.length - 1 ? at + 2 : '',
			title: title(at),
			prev_title: title(at - 1),
			next_title: title(at + 1),
		};

		return String(format).replace(/\{(current|total|prev|next|title|prev_title|next_title)\}/g, (match, key) => String(values[key]));
	};

	// The step shown's buttons and progress: its own, and those outside the steps, which serve every step
	const controls = (selector) => [...current.querySelectorAll(selector), ...[...form.querySelectorAll(selector)].filter((el) => !el.closest('[data-remaily-step]'))];

	// Each step's buttons and progress, and what the step shown leaves out
	const draw = () => {
		const list = shown();
		const at = Math.max(0, list.indexOf(current));
		const last = at === list.length - 1;

		all.forEach((step) => step.toggleAttribute('data-remaily-step-off', step !== current));
		submits.forEach((el) => el.toggleAttribute('data-remaily-step-off', !last));

		form.querySelectorAll('[data-remaily-step-number]').forEach((number) => {
			const holder = number.closest('[data-remaily-step]');
			const index = holder ? list.indexOf(holder) : at;

			number.textContent = number.dataset.remailyStepNumber === 'total' ? String(list.length) : index < 0 ? '' : String(index + 1);
		});

		controls('[data-remaily-step-back]').forEach((button) => (button.hidden = at === 0));
		controls('[data-remaily-step-next]').forEach((button) => (button.hidden = last));
		controls('[data-remaily-step-label]').forEach((label) => label.dataset.format?.includes('{') && (label.textContent = fill(label.dataset.format, list, at)));
		controls('[data-remaily-progress]').forEach((bar) => {
			const text = bar.querySelector('[data-remaily-progress-text]');

			bar.hidden = false;
			bar.style.setProperty('--remaily-progress', `${Math.round((100 * (at + 1)) / list.length)}%`);

			if (text) {
				text.textContent = fill(bar.dataset.remailyProgressFormat || messages.step_progress || '{current} / {total}', list, at);
			}
		});
	};

	// What a step runs as it moves: keyframes anywhere in it, a transition of its own (not its parts', such as the
	// progress bar growing), and the theme's own steps. An endless animation isn't waited for
	const settle = (el, phase, detail) =>
		Promise.all([
			...(el.getAnimations?.({ subtree: true }) || [])
				.filter((animation) => (window.CSSAnimation && animation instanceof window.CSSAnimation) || animation.effect?.target === el)
				.filter((animation) => Number.isFinite(animation.effect?.getComputedTiming?.().endTime))
				.map((animation) => animation.finished.catch(() => {})),
			...transitions.map((fn) => Promise.resolve(fn({ phase, step: el, ...detail })).catch(() => {})),
		]);

	// A visitor's move: asked first, animated, then the form's top in view and the step focused
	const move = async (to) => {
		const list = shown();
		const from = current;

		if (moving || !to || to === from) {
			return;
		}

		const detail = { id: Number(form.dataset.remaily), form, from: list.indexOf(from), to: list.indexOf(to), fromStep: from, toStep: to, direction: list.indexOf(to) > list.indexOf(from) ? 'forward' : 'back' };

		if (!form.dispatchEvent(new CustomEvent('remaily:beforestep', { bubbles: true, cancelable: true, detail }))) {
			return;
		}

		moving = true;
		root.dataset.remailyDirection = detail.direction;

		from.classList.add('is-leaving');
		await settle(from, 'leave', detail);
		from.classList.remove('is-leaving');

		current = to;
		to.classList.add('is-entering');
		draw();

		if (root.getBoundingClientRect().top < 0) {
			root.scrollIntoView({ block: 'start', behavior: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
		}

		to.focus({ preventScroll: true });

		const now = shown();
		const title = to.dataset.remailyStepTitle;

		live.textContent = fill(messages.step_progress || '{current} / {total}', now, now.indexOf(to)) + (title ? `: ${title}` : '');
		await settle(to, 'enter', detail);
		to.classList.remove('is-entering');
		delete root.dataset.remailyDirection;
		moving = false;

		form.dispatchEvent(new CustomEvent('remaily:step', { bubbles: true, detail }));
	};

	// Straight to a step, no event or animation: an error's step, a reset, a draft put back
	const show = (step) => {
		current = shown().includes(step) ? step : shown()[0] || all[0];
		draw();
	};

	const by = (offset) => {
		const list = shown();

		return move(list[list.indexOf(current) + offset]);
	};

	const next = () => (check(current) ? by(1) : Promise.resolve());

	form.addEventListener('click', (event) => {
		if (event.target.closest('[data-remaily-step-next]')) {
			next();
		} else if (event.target.closest('[data-remaily-step-back]')) {
			by(-1);
		}
	});

	draw();

	form.remailySteps = {
		next,
		back: () => by(-1),
		go: (at) => move(shown()[Number(at) || 0]),
		index: () => Math.max(0, shown().indexOf(current)),
		count: () => shown().length,
	};

	return {
		next,
		// Whether the last step shows: only then is the form sent
		last: () => {
			const list = shown();

			return list.indexOf(current) === list.length - 1;
		},
		// The step of an element (a field with an error)
		reveal: (el) => {
			const holder = el?.closest('[data-remaily-step]');

			if (holder && holder !== current) {
				show(holder);
			}
		},
		// After the conditions change: a step hidden now gives way to the next one shown
		update: () => {
			if (current.hidden) {
				current = all.slice(all.indexOf(current) + 1).find((step) => !step.hidden) || shown().pop() || all[0];
			}

			draw();
		},
		first: () => show(shown()[0]),
		index: form.remailySteps.index,
		go: (at) => show(shown()[Number(at) || 0]),
	};
};
