/**
 * Messages tab: what visitors read, for the fields this form uses, in groups (every form, then each field type)
 */
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Text } from '../controls.js';
import data, { placed, typeOf } from '../state.js';

const MessagesTab = ({ config, template, update }) => {
	const messages = config.messages || {};
	const used = [...new Set(placed(template).fields.map((n) => config.fields[n]?.type).filter(Boolean))];
	const shown = new Set();
	const groups = [{ title: __( 'Every form', 'remaily' ), keys: data.general || [] }];

	(data.general || []).forEach((key) => shown.add(key));

	used.forEach((type) => {
		const keys = (typeOf(type)?.messages || []).filter((key) => !shown.has(key));

		keys.forEach((key) => shown.add(key));

		if (keys.length) {
			groups.push({ title: typeOf(type).label, keys });
		}
	});

	// A form in steps: Next, Back and "Step 2 of 3"
	if (placed(template).groups.some((g) => config.groups?.[g]?.step) && (data.stepMessages || []).length) {
		groups.push({ title: __( 'Steps', 'remaily' ), keys: data.stepMessages });
	}

	// A field taken only once: "Already sent"
	if (placed(template).fields.some((n) => config.fields[n]?.unique) && (data.uniqueMessages || []).length) {
		groups.push({ title: __( 'Only once', 'remaily' ), keys: data.uniqueMessages });
	}

	// Messages of the settings that are on (Logged-in users only…); settings of one title share a group
	Object.entries(data.settingMessages || {}).forEach(([setting, keys]) => {
		if (config.settings[setting] && keys.length) {
			const title = data.settingTitles?.[setting] || setting;
			const same = groups.find((group) => group.title === title);

			if (same) {
				same.keys = [...same.keys, ...keys];
			} else {
				groups.push({ title, keys });
			}
		}
	});

	return (
		<>
			{groups.map((group, i) => (
				<section className="remaily-panel" key={group.title}>
					<h2 className="remaily-panel__title">{group.title}</h2>
					{i === 0 && (
						<p className="remaily-panel__intro">
							{createInterpolateElement(__( 'What visitors see after sending, or when a field needs fixing, for the fields in this form. Leave one empty to use the text of <a>Settings → Messages</a>, shown in grey.', 'remaily' ), {
								a: <a href={data.settingsUrl} target="_blank" rel="noopener noreferrer" />,
							})}
						</p>
					)}
					{group.keys.map((key) => (
						<Text key={key} label={data.messages[key]?.label || key} placeholder={data.messages[key]?.default} value={messages[key] ?? ''} onChange={(v) => update('messages', { ...messages, [key]: v })} />
					))}
				</section>
			))}
		</>
	);
};

export default MessagesTab;
