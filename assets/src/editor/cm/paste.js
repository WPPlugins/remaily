/**
 * Pasting code with chips: a field or group the form already has comes in as a copy, a new name with the same
 * settings (email → email_2), as Duplicate does. One cut and pasted again keeps its name: it's a move.
 * Copied chips take their settings along (MIME), so a form copied on one site and pasted on another keeps its fields
 */
import { EditorView } from '@codemirror/view';
import { RESERVED, TOKEN } from '../state.js';
import { handlers, infoFacet } from './chips.js';

// Settings of the copied fields and groups, next to the text
const MIME = 'application/x-remaily+json';

/**
 * Names of the fields and groups in a piece of code, settings as text ([[email:size]]) included
 *
 * @param {string} text Code
 * @return {Set} Names
 */
const namesIn = (text) =>
	new Set(
		[...text.matchAll(TOKEN)]
			.map((m) => m[1])
			.filter((inner) => '/group' !== inner)
			.map((inner) => (inner.startsWith('group:') ? inner.slice(6) : inner.split(':')[0]))
			.filter((name) => !RESERVED.includes(name))
	);

/**
 * The next free name, as Duplicate makes it: email → email_2, email_2 → email_3
 *
 * @param {string} name  Name
 * @param {Set}    taken Names in use
 * @return {string} Name
 */
const copyName = (name, taken) => {
	const base = name.replace(/_\d+$/, '');
	let n = 2;

	while (taken.has(`${base}_${n}`)) {
		n++;
	}

	return `${base}_${n}`;
};

/**
 * Pasted text with the fields and groups the form already has renamed, or null when nothing needs it
 *
 * @param {string}   text  Pasted text
 * @param {string}   doc   The form's code now
 * @param {string[]} saved Names with settings, placed or not (they stay taken)
 * @return {{ text: string, names: Object }|null} The text, and [ old name => new name ]
 */
export const pastedCopies = (text, doc, saved = []) => {
	const nameOf = (inner) => (inner.startsWith('group:') ? inner.slice(6) : inner.split(':')[0]);
	const placed = new Set([...doc.matchAll(TOKEN)].map((m) => m[1]).filter((inner) => '/group' !== inner).map(nameOf));
	const taken = new Set([...placed, ...saved]);
	const names = {};

	for (const [, inner] of text.matchAll(TOKEN)) {
		const name = nameOf(inner);

		// A setting as text ([[email:size]]) follows its field; places ([[captcha]]) are one per form anyway
		if ('/group' === inner || (inner.includes(':') && !inner.startsWith('group:')) || RESERVED.includes(name) || names[name] || !placed.has(name)) {
			continue;
		}

		names[name] = copyName(name, taken);
		taken.add(names[name]);
	}

	if (!Object.keys(names).length) {
		return null;
	}

	return {
		names,
		text: text.replace(TOKEN, (whole, inner) => {
			const name = nameOf(inner);

			if (!names[name] || '/group' === inner) {
				return whole;
			}

			return inner.startsWith('group:') ? `[[group:${names[name]}]]` : `[[${inner.replace(name, names[name])}]]`;
		}),
	};
};

// Copy and cut put the settings of the chips selected in the clipboard; plain text goes as CodeMirror puts it
const put = (event, view, cut) => {
	const ranges = view.state.selection.ranges.filter((range) => !range.empty);
	const { fields = {}, groups = {} } = view.state.facet(infoFacet);

	if (!ranges.length || !event.clipboardData) {
		return false;
	}

	const text = ranges.map((range) => view.state.sliceDoc(range.from, range.to)).join(view.state.lineBreak);
	const picked = { fields: {}, groups: {} };

	namesIn(text).forEach((name) => {
		if (fields[name]) {
			picked.fields[name] = fields[name];
		}

		if (groups[name]) {
			picked.groups[name] = groups[name];
		}
	});

	if (!Object.keys(picked.fields).length && !Object.keys(picked.groups).length) {
		return false;
	}

	event.preventDefault();
	event.clipboardData.setData('text/plain', text);
	event.clipboardData.setData(MIME, JSON.stringify(picked));

	if (cut && !view.state.readOnly) {
		view.dispatch({ changes: ranges, userEvent: 'delete.cut', scrollIntoView: true });
	}

	return true;
};

/**
 * Settings the clipboard brought for the pasted chips, under the names they get here, or null
 *
 * @param {DataTransfer} data  Clipboard
 * @param {string}       text  Pasted text
 * @param {Object}       names [ old name => new name ] of the copies
 * @return {{ fields: Object, groups: Object }|null} Settings
 */
const carried = (data, text, names) => {
	let sent;

	try {
		sent = JSON.parse(data.getData(MIME) || 'null');
	} catch (e) {
		return null;
	}

	if (!sent || 'object' !== typeof sent) {
		return null;
	}

	const out = { fields: {}, groups: {} };

	namesIn(text).forEach((name) => {
		const to = names[name] || name;

		if (sent.fields?.[name] && 'object' === typeof sent.fields[name]) {
			out.fields[to] = sent.fields[name];
		}

		if (sent.groups?.[name] && 'object' === typeof sent.groups[name]) {
			out.groups[to] = sent.groups[name];
		}
	});

	return Object.keys(out.fields).length || Object.keys(out.groups).length ? out : null;
};

export const pasteCopies = EditorView.domEventHandlers({
	copy: (event, view) => put(event, view, false),
	cut: (event, view) => put(event, view, true),
	paste(event, view) {
		const text = event.clipboardData?.getData('text/plain');
		const copy = text ? pastedCopies(text, view.state.doc.toString(), Object.keys(view.state.facet(infoFacet).fields || {})) : null;
		const settings = text ? carried(event.clipboardData, text, copy?.names || {}) : null;

		if (!copy && !settings) {
			return false;
		}

		event.preventDefault();

		// Their settings first, then the chips that show them; what the clipboard brought wins over this form's own
		if (copy) {
			handlers(view).copyNames?.(copy.names);
		}

		if (settings) {
			handlers(view).pasteSettings?.(settings);
		}

		view.dispatch({ ...view.state.replaceSelection(copy ? copy.text : text), userEvent: 'input.paste', scrollIntoView: true });

		return true;
	},
});
