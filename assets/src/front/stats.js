/**
 * Views and starts of the page's forms (Entries\Stats): a form is seen once it shows on screen, started at its first
 * input, each once per page. They wait here and go in one request for all the forms as the page is hidden or left.
 * A busy form counts one visitor in its rate (the server's), and nothing is sent for the others
 */
const data = window.remailyData || {};
const SEEN = 1;
const STARTED = 2;
const counted = new Map();
const queue = new Map();
// Form ID => the rate its page was served with
const rates = new Map();
let listening = false;

const flush = () => {
	if (!queue.size || !navigator.sendBeacon) {
		return;
	}

	const body = new URLSearchParams();

	queue.forEach((flags, id) => {
		body.append(`f[${id}]`, String(flags));
		body.append(`r[${id}]`, String(rates.get(id) || 1));
	});
	queue.clear();
	navigator.sendBeacon(`${data.restUrl}stats`, body);
};

const mark = (id, flag) => {
	const flags = counted.get(id) || 0;

	if (flags & flag) {
		return;
	}

	counted.set(id, flags | flag);
	queue.set(id, (queue.get(id) || 0) | flag);

	if (!listening) {
		listening = true;
		document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && flush());
		window.addEventListener('pagehide', flush);
	}
};

export const track = (form, rate = 1) => {
	const id = Number(form.dataset.remaily);

	// Not this visitor, this time
	if (rate > 1 && Math.random() >= 1 / rate) {
		return;
	}

	rates.set(id, rate);
	const seen = () => mark(id, SEEN);

	if ('IntersectionObserver' in window) {
		const observer = new IntersectionObserver((entries) => {
			if (entries.some((entry) => entry.isIntersecting)) {
				seen();
				observer.disconnect();
			}
		});

		observer.observe(form);
	} else {
		seen();
	}

	form.addEventListener(
		'input',
		() => {
			seen();
			mark(id, STARTED);
		},
		{ once: true }
	);
};
