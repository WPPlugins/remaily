/**
 * Signature fields (fields/signature/): drawn on a canvas with a mouse, a pen or a finger, or the name typed and drawn in
 * a handwriting font. The PNG goes into the field's input (data-remaily-signature-value), which the browser checks as
 * any required field and the form sends; Clear and a reset of the form empty it.
 */

// Lines kept as points, so a resize draws them again at the new size
const smooth = (ctx, points) => {
	if (points.length < 2) {
		ctx.beginPath();
		ctx.arc(points[0][0], points[0][1], ctx.lineWidth / 2, 0, Math.PI * 2);
		ctx.fill();

		return;
	}

	ctx.beginPath();
	ctx.moveTo(points[0][0], points[0][1]);

	for (let i = 1; i < points.length - 1; i++) {
		ctx.quadraticCurveTo(points[i][0], points[i][1], (points[i][0] + points[i + 1][0]) / 2, (points[i][1] + points[i + 1][1]) / 2);
	}

	ctx.lineTo(points[points.length - 1][0], points[points.length - 1][1]);
	ctx.stroke();
};

const setupPad = (root) => {
	const input = root.querySelector('[data-remaily-signature-value]');
	const canvas = root.querySelector('[data-remaily-signature-canvas]');
	const typed = root.querySelector('[data-remaily-signature-typed]');
	const pad = canvas?.parentElement;

	if (!input || !canvas || root.remailySignature) {
		return;
	}

	const ctx = canvas.getContext('2d');
	let strokes = [];
	let current = null;

	const mode = () => root.dataset.mode || 'draw';
	const pen = () => getComputedStyle(root).getPropertyValue('--remaily-signature-pen').trim() || getComputedStyle(root).color;

	// The size in CSS pixels, and the canvas at the screen's density
	const box = () => pad.getBoundingClientRect();

	const draw = () => {
		const { width, height } = box();

		ctx.clearRect(0, 0, width, height);
		ctx.strokeStyle = ctx.fillStyle = pen();
		ctx.lineWidth = 2.2;
		ctx.lineCap = ctx.lineJoin = 'round';

		if (mode() === 'type' && typed) {
			const text = typed.value.trim();
			const style = getComputedStyle(typed);
			const rect = typed.getBoundingClientRect();

			if (text) {
				ctx.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
				ctx.textBaseline = 'alphabetic';
				ctx.fillText(text, rect.left - box().left, rect.bottom - box().top - parseFloat(style.fontSize) * 0.25, width - (rect.left - box().left) * 2);
			}

			return;
		}

		strokes.forEach((points) => smooth(ctx, points));
	};

	const size = () => {
		const { width, height } = box();
		const ratio = window.devicePixelRatio || 1;

		canvas.width = Math.round(width * ratio);
		canvas.height = Math.round(height * ratio);
		ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
		draw();
	};

	const signed = () => (mode() === 'type' ? Boolean(typed?.value.trim()) : strokes.length > 0);

	// The PNG into the input, '' when nothing is signed; input and change, so the form checks it again as visitors sign
	const save = () => {
		const value = signed() ? canvas.toDataURL('image/png') : '';

		root.classList.toggle('is-signed', Boolean(value));

		if (input.value !== value) {
			input.value = value;
			input.dispatchEvent(new Event('input', { bubbles: true }));
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}
	};

	const clear = () => {
		strokes = [];

		if (typed) {
			typed.value = '';
		}

		draw();
		save();
	};

	const point = (event) => {
		const rect = canvas.getBoundingClientRect();

		return [event.clientX - rect.left, event.clientY - rect.top];
	};

	pad.addEventListener('pointerdown', (event) => {
		if (mode() !== 'draw' || event.button > 0) {
			return;
		}

		event.preventDefault();
		pad.setPointerCapture?.(event.pointerId);
		current = [point(event)];
		strokes.push(current);
		draw();
	});

	pad.addEventListener('pointermove', (event) => {
		if (!current) {
			return;
		}

		// Every point the device gave since the last event, for a smooth line on a fast stroke
		(event.getCoalescedEvents?.() || [event]).forEach((e) => current.push(point(e)));
		draw();
	});

	const end = () => {
		if (current) {
			current = null;
			save();
		}
	};

	['pointerup', 'pointercancel', 'lostpointercapture'].forEach((type) => pad.addEventListener(type, end));

	typed?.addEventListener('input', () => {
		draw();
		save();
	});

	// Draw or type: each starts empty
	root.querySelectorAll('[data-remaily-signature-mode]').forEach((button) => {
		button.addEventListener('click', () => {
			root.dataset.mode = button.dataset.remailySignatureMode;
			root.querySelectorAll('[data-remaily-signature-mode]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
			clear();

			if (mode() === 'type') {
				typed?.focus();
			}
		});
	});

	root.querySelector('[data-remaily-signature-clear]')?.addEventListener('click', clear);

	// An error focuses the input out of sight: the pad (or the name box) takes it instead
	input.addEventListener('focus', () => (mode() === 'type' ? typed : null)?.focus());

	new ResizeObserver(size).observe(pad);
	root.form?.addEventListener('reset', () => setTimeout(clear));
	root.remailySignature = { clear };
	root.classList.add('is-ready');
	size();
};

export const setupSignatures = (form) => {
	form.querySelectorAll('[data-remaily-signature]').forEach((root) => {
		root.form = form;
		setupPad(root);
	});

	// A repeated group's new row brings its own pad
	new MutationObserver(() => form.querySelectorAll('[data-remaily-signature]:not(.is-ready)').forEach((root) => {
		root.form = form;
		setupPad(root);
	})).observe(form, { childList: true, subtree: true });
};
