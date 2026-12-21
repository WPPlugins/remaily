/**
 * The editor's data helpers: field types, names, renames, what is placed in the template
 */
import { __, sprintf } from '@wordpress/i18n';
import { COLOR } from './icons-color.js';

const data = window.remailyEditor || {};

export const TOKEN = /\[\[(\/group|group:[a-z][a-z0-9_-]*|[a-z][a-z0-9_-]*:[a-z][a-z_]*|[a-z][a-z0-9_-]*)\]\]/g;
// A token's name typed or pasted in any case (Template::lower_names())
export const ANY_CASE = /\[\[(?:group:)?[a-zA-Z][\w-]*(?=(?::[a-z][a-z_]*)?\]\])/g;
// [[name:key]]: a field's setting as text (Field::info()), at home inside a tag's attribute too
export const isInfo = (inner) => !inner.startsWith('group:') && inner.includes(':');
export const NAME = /^[a-z][a-z0-9_-]*$/;
// Places (remaily_places): [[captcha]], [[response]] and the add-ons' tokens with no settings
export const places = data.places || {};
export const RESERVED = ['group', ...Object.keys(places)];

// What a step's chips print ([[step:next]]…, Front\Steps)
export const stepParts = {
	next: __( 'Next button', 'remaily' ),
	back: __( 'Back button', 'remaily' ),
	progress: __( 'Progress', 'remaily' ),
	current: __( 'Current step', 'remaily' ),
	total: __( 'Steps', 'remaily' ),
};

// A type with a colored icon (icons-color.js) shows it by its name, an add-on's own path aside
export const types = (data.types || []).map((type) => (COLOR[type.type] ? { ...type, icon: type.type } : type));
export const typeOf = (type) => types.find((t) => t.type === type);

/**
 * Where the HTML tag around a position ends, or -1 when the position is between tags (a token there would break
 * the tag: <div clas[[name]]s="…">)
 *
 * @param {string} text Template
 * @param {number} pos  Position
 * @return {number} End of the tag, after its >
 */
export const tagEndAt = (text, pos) => {
	const open = text.lastIndexOf('<', pos - 1);

	if (open < 0 || text.lastIndexOf('>', pos - 1) > open || !/[a-zA-Z/]/.test(text[open + 1] || '')) {
		return -1;
	}

	const close = text.indexOf('>', pos);

	return close < 0 ? text.length : close + 1;
};

/**
 * A position out of any tag: the end of the tag it falls in, else itself
 *
 * @param {string} text Template
 * @param {number} pos  Position
 * @return {number} Position
 */
export const outsideTag = (text, pos) => {
	const end = tagEndAt(text, pos);

	return end < 0 ? pos : end;
};

/**
 * Names of the fields and groups whose tokens sit inside an HTML tag
 *
 * @param {string} template Template
 * @return {string[]} Names, as the chips show them
 */
export const misplaced = (template) => [...template.matchAll(TOKEN)].filter((m) => m[1] !== '/group' && !isInfo(m[1]) && tagEndAt(template, m.index) >= 0).map((m) => m[1].replace(/^group:/, __( 'group ', 'remaily' )));

/**
 * Field names and group names in the template, in order
 *
 * @param {string} template Template
 * @return {{fields: string[], groups: string[]}} Names
 */
export const placed = (template) => {
	const fields = [];
	const groups = [];

	for (const [, inner] of template.matchAll(TOKEN)) {
		if (inner.startsWith('group:')) {
			groups.includes(inner.slice(6)) || groups.push(inner.slice(6));
		} else if (inner !== '/group' && !isInfo(inner) && !RESERVED.includes(inner) && !fields.includes(inner)) {
			fields.push(inner);
		}
	}

	return { fields, groups };
};

/**
 * A free name for a new field or group: text_1, text_2…
 *
 * @param {string} base   Start of the name
 * @param {Object} config Settings
 * @param {string} template Template
 * @return {string} Name
 */
export const freeName = (base, config, template) => {
	const taken = new Set([...Object.keys(config.fields || {}), ...Object.keys(config.groups || {}), ...placed(template).fields, ...placed(template).groups]);

	for (let i = 1; ; i++) {
		if (!taken.has(`${base}_${i}`)) {
			return `${base}_${i}`;
		}
	}
};

/**
 * Whether a new name can be used: what's in the template counts, settings of a chip already removed don't
 *
 * @param {string} name     Name
 * @param {Object} config   Settings
 * @param {string} template Template
 * @return {boolean} Usable
 */
export const nameFree = (name, config, template) =>
	NAME.test(name) && !RESERVED.includes(name) && !placed(template).fields.includes(name) && !placed(template).groups.includes(name);

/**
 * A field of another type: what both types share is kept
 *
 * @param {Object} field Field settings
 * @param {string} type  New type
 * @return {Object} Field settings
 */
export const changeType = (field, type) => {
	const defaults = { ...(typeOf(type)?.defaults || {}) };

	Object.keys(defaults).forEach((key) => {
		if (key !== 'type' && key in field) {
			defaults[key] = field[key];
		}
	});

	return { ...defaults, type };
};

/**
 * Where the settings use a field besides the form: the mails, group conditions, Output fields
 *
 * @param {Object} config Settings
 * @param {string} name   Field name
 * @return {string[]} The places, as people read them
 */
export const usedBy = (config, name) => {
	const places = [];
	const tagged = (mail) => ['to', 'from', 'subject', 'headers', 'body', 'attachments'].some((key) => {
		const text = String(mail?.[key] || '');

		return text.includes(`[${name}]`) || text.includes(`[_raw_${name}]`);
	});

	if (tagged(config.mail)) {
		places.push(__( 'Mail', 'remaily' ));
	}

	if (config.mail_2?.active && tagged(config.mail_2)) {
		places.push(__( 'Second mail', 'remaily' ));
	}

	Object.entries(config.groups || {}).forEach(([group, g]) => {
		if ((g.rules || []).some((r) => r.field === name)) {
			/* translators: %s: group name */
			places.push(sprintf( __( 'the conditions of %s', 'remaily' ), group ));
		}
	});

	Object.entries(config.fields || {}).forEach(([field, f]) => {
		if (field !== name && f.source === name) {
			places.push(field);
		}
	});

	return places;
};

/**
 * Replace a name everywhere the settings use it: the fields' key, output sources, group rules, mail tags
 *
 * @param {Object} config Settings
 * @param {string} from   Old name
 * @param {string} to     New name
 * @param {string} kind   field or group
 * @return {Object} Settings
 */
export const rename = (config, from, to, kind) => {
	const next = structuredClone(config);

	// Settings left by a chip removed earlier give way
	delete next[kind === 'field' ? 'fields' : 'groups']?.[to];

	const swap = (obj) => Object.fromEntries(Object.entries(obj || {}).map(([key, value]) => [key === from ? to : key, value]));
	const tags = (text) =>
		kind === 'field'
			? String(text).replaceAll(`[${from}]`, `[${to}]`).replaceAll(`[_raw_${from}]`, `[_raw_${to}]`)
			: String(text).replaceAll(`[group:${from}]`, `[group:${to}]`).replaceAll(`[/group:${from}]`, `[/group:${to}]`);

	if (kind === 'field') {
		next.fields = swap(next.fields);
		Object.values(next.fields).forEach((field) => {
			if (field.source === from) {
				field.source = to;
			}
		});
		Object.values(next.groups || {}).forEach((group) => (group.rules || []).forEach((r) => r.field === from && (r.field = to)));
	} else {
		next.groups = swap(next.groups);
	}

	['mail', 'mail_2'].forEach((mail) => {
		['to', 'from', 'subject', 'headers', 'body', 'attachments'].forEach((key) => {
			if (next[mail]?.[key]) {
				next[mail][key] = tags(next[mail][key]);
			}
		});
	});

	return next;
};

/**
 * The settings of what is placed only, for saving
 *
 * @param {Object} config   Settings
 * @param {string} template Template
 * @return {Object} Settings
 */
export const prune = (config, template) => {
	const { fields, groups } = placed(template);
	const pick = (obj, names) => Object.fromEntries(Object.entries(obj || {}).filter(([key]) => names.includes(key)));

	return { ...config, fields: pick(config.fields, fields), groups: pick(config.groups, groups) };
};

/**
 * What would go wrong in the mails: tags no field or group answers to ([email] when the field is your_email), a
 * mail without a recipient
 *
 * @param {Object} config   Settings
 * @param {string} template Template
 * @return {Array<{mail: string, text: string}>} Problems
 */
/**
 * Test mode or "Don't send mail", in the form or in wp-config.php: what it means, false when neither is on
 *
 * @param {Object} settings The form's settings
 * @return {string|false} The warning
 */
export const modeWarning = (settings = {}) => {
	if (data.testMode || settings.demo) {
		return __( 'Test mode is on: fields are checked, nothing is sent or saved.', 'remaily' );
	}

	return data.mailOff || settings.skip_mail ? __( 'Mail is off: entries are saved, no mail goes out.', 'remaily' ) : false;
};

export const mailProblems = (config, template) => {
	const { fields, groups } = placed(template);
	// A repeated group's name is a tag too: its rows as a table
	const repeated = groups.filter((name) => config.groups?.[name]?.repeat);
	const known = new Set([...fields, ...repeated, ...(data.specialTags || [])]);
	const labels = {
		to: __( 'To', 'remaily' ),
		from: __( 'From', 'remaily' ),
		subject: __( 'Subject', 'remaily' ),
		headers: __( 'Additional headers', 'remaily' ),
		body: __( 'Message', 'remaily' ),
		attachments: __( 'Attachments', 'remaily' ),
	};
	const problems = [];

	['mail', 'mail_2'].forEach((key) => {
		const mail = config[key] || {};

		if (key === 'mail_2' && !mail.active) {
			return;
		}

		const which = key === 'mail' ? __( 'Mail', 'remaily' ) : __( 'Second mail', 'remaily' );

		if (!String(mail.to || '').trim()) {
			problems.push({ mail: which, text: __( 'To is empty, so this mail has nowhere to go.', 'remaily' ) });
		}

		Object.keys(labels).forEach((part) => {
			for (const [, close, group, raw, name] of String(mail[part] || '').matchAll(/\[(\/?)(group:)?(_raw_)?([a-zA-Z_][\w-]*)\]/g)) {
				const tag = `[${close}${group || ''}${raw || ''}${name}]`;

				// An add-on's file (the entry's PDF), for Attachments only
				if (group ? !groups.includes(name) : !known.has(name) && !(part === 'attachments' && data.attachTags?.[name])) {
					problems.push({
						mail: which,
						text: group
							? /* translators: 1: tag, 2: part of the mail */ sprintf( __( '%1$s in %2$s: no group has that name.', 'remaily' ), tag, labels[part] )
							: /* translators: 1: tag such as [email], 2: part of the mail */ sprintf( __( '%1$s in %2$s: no field has that name.', 'remaily' ), tag, labels[part] ),
					});
				}
			}
		});
	});

	return problems;
};

/**
 * Options as "value : Label" lines, and back
 */
export const optionsToText = (options) => (options || []).map((o) => (o.value === o.label ? o.value : `${o.value} : ${o.label}`)).join('\n');
export const textToOptions = (text) =>
	text
		.split('\n')
		.map((line) => line.trim())
		.filter(Boolean)
		.map((line) => {
			const [value, ...rest] = line.split(' : ');
			const label = rest.join(' : ').trim();

			return { value: value.trim(), label: label || value.trim() };
		});

/**
 * Quiz questions as "question | answer" lines, and back
 */
export const pairsToText = (pairs) => (pairs || []).map((p) => `${p.question} | ${p.answer}`).join('\n');
export const textToPairs = (text) =>
	text
		.split('\n')
		.map((line) => line.trim())
		.filter(Boolean)
		.map((line) => {
			const [question, ...rest] = line.split('|');

			return { question: question.trim(), answer: rest.join('|').trim() };
		});

export default data;
