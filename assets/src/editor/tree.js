/**
 * A tab drawn from a Controls tree (Addons::form_tabs(), remaily_form_tabs): the same trees as Settings, in the
 * editor's own controls. Conditions come in their long form (paths from the top, Controls::export()); options are
 * [ { value, label } ], and source adds the form's fields of some types or the items of an add-on's REST route.
 */
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ColorInput, Field, FieldExtra, ImageInput, NumberInput, Radios, Suggest, Text, Textarea, Toggle, asRadios } from './controls.js';
import { ChooseInput, DeviceSwitch, DimensionsInput, SliderInput, UnitSelect, splitLength, useDevice } from './style-controls.js';
import { Icon } from './icons.js';
import { matches, pick, put } from './conditions.js';
import Action from './parts/action.js';
import Message from './parts/message.js';

let uid = 0;

// A style's tab (its controls have selectors): each section a panel, as on Advanced
const hasSelectors = (fields) => Object.values(fields || {}).some((node) => node.selectors || node.selector || hasSelectors(node.fields));

const GROUPS = ['typography', 'border', 'box-shadow', 'background'];

/**
 * A tree as a form of a style has it (Controls::for_style()): nodes of other styles left out, emptied containers too
 */
export const forStyle = (fields, style) =>
	Object.fromEntries(
		Object.entries(fields || {})
			.filter(([, node]) => !node.styles || node.styles.map(String).includes(String(style)))
			.map(([key, node]) => [key, node.fields ? { ...node, fields: forStyle(node.fields, style) } : node])
			.filter(([, node]) => !node.fields || Object.keys(node.fields).length)
	);

/**
 * Whether a tab of a tree has anything for a form of this style
 */
export const tabShows = (tab, style) => (!tab.styles || tab.styles.map(String).includes(String(style))) && Object.keys(forStyle(tab.fields, style)).length > 0;

// A control on a tablet or phone: no default of its own, the wider screen's value as its hint
const onDevice = (node, suffix, wider) =>
	suffix ? { ...node, default: undefined, placeholder: wider && 'object' !== typeof wider ? String(wider) : node.placeholder, inherit: wider } : node;

// A responsive control has the devices after its label; others none (not those of the control around them)
const Responsive = ({ node, children }) => <FieldExtra.Provider value={node.responsive ? <DeviceSwitch /> : null}>{children}</FieldExtra.Provider>;

// A CSS length: the number with its ruler, the unit at the end of the box (as in Forma); a value it can't split
// (auto, calc()) stays as text
const UnitInput = ({ node, value, onChange }) => {
	const units = node.units?.length ? node.units : ['px'];
	const parts = splitLength(value);
	const [unit, setUnit] = useState(parts && units.includes(parts.unit) ? parts.unit : units[0]);
	const reset = undefined === node.default || String(value ?? '') === String(node.default) ? undefined : () => onChange(node.default);

	if (!parts) {
		return <Text label={node.label} help={node.help} initial={node.default ?? ''} value={value} onChange={onChange} />;
	}

	return (
		<NumberInput
			label={node.label}
			help={node.help}
			min={node.min ?? -Infinity}
			max={node.max}
			step={node.step ?? 1}
			placeholder={splitLength(node.default || node.placeholder)?.number ?? ''}
			value={parts.number}
			onChange={(next) => onChange('' === next ? '' : next + unit)}
			onReset={reset}
			suffix={
				<UnitSelect
					units={units}
					unit={unit}
					onChange={(next) => {
						setUnit(next);
						'' !== parts.number && onChange(parts.number + next);
					}}
				/>
			}
		/>
	);
};

// A short line of what a group holds: its first few values set
const summary = (parts, value) =>
	Object.entries(parts)
		.map(([key, part]) => {
			const one = value[key];

			if ('choose' === part.type || 'select' === part.type) {
				// The empty option (Default, Outside) says nothing set
				return '' === String(one ?? '') ? '' : (part.options || []).find((option) => option.value === String(one))?.label;
			}

			return 'string' === typeof one || 'number' === typeof one ? String(one) : '';
		})
		.filter(Boolean)
		.slice(0, 3)
		.join(' · ');

/**
 * A group (typography, border, box-shadow, background): a line with what it holds, its controls below on Edit
 */
const GroupControl = ({ node, value, onChange }) => {
	const [open, setOpen] = useState(false);
	const [device] = useDevice();
	const saved = value && 'object' === typeof value && !Array.isArray(value) ? value : {};
	const parts = node.parts || {};
	const set = (key, next) => {
		const all = { ...saved, [key]: next };

		if ('' === next || null === next || (Array.isArray(next) && !next.length)) {
			delete all[key];
		}

		onChange(Object.keys(all).length ? all : []);
	};

	return (
		<div className={`remaily-group-control${open ? ' is-open' : ''}`}>
			<Field label={node.label} help={node.help} onReset={Object.keys(saved).length ? () => onChange([]) : undefined}>
				<button type="button" className="remaily-group-control__toggle" aria-expanded={open} onClick={() => setOpen(!open)}>
					<span className={`remaily-group-control__summary${Object.keys(saved).length ? '' : ' is-empty'}`}>{summary(parts, saved) || __( 'Default', 'remaily' )}</span>
					<Icon name={open ? 'close' : 'pencil'} />
				</button>
			</Field>
			{open && (
				<div className="remaily-group-control__body">
					{Object.entries(parts).map(([key, part]) => {
						if (part.when && !part.when.includes(String(saved.kind ?? ''))) {
							return null;
						}

						const suffix = part.responsive && device ? `_${device}` : '';

						return (
							<Responsive key={key + suffix} node={part}>
								<Control node={onDevice(part, suffix, saved[key])} value={saved[key + suffix]} onChange={(next) => set(key + suffix, next)} />
							</Responsive>
						);
					})}
				</div>
			)}
		</div>
	);
};

// One request per route for the whole editor
const routes = {};
const fetchRoute = (route) => (routes[route] = routes[route] || apiFetch({ path: `/${route.replace(/^\/+/, '')}` }));

/**
 * The options of a select or checkboxes: its own, then those of its source
 */
const useOptions = (node, fields, source = node.source, own = node.options) => {
	const route = source?.route;
	const [found, setFound] = useState({ items: route ? null : [], error: '' });

	useEffect(() => {
		if (route) {
			fetchRoute(route)
				.then((answer) => setFound({ items: (source.key ? answer?.[source.key] : answer) || [], error: '' }))
				.catch((err) => setFound({ items: [], error: err.message || __( 'The options couldn\'t be loaded.', 'remaily' ) }));
		}
	}, [route]);

	// '*': every field but the submit button
	const types = source?.fields || [];
	const named = Object.entries(fields || {})
		.filter(([, field]) => (types.includes('*') ? 'submit' !== field.type : types.includes(field.type)))
		.map(([name]) => ({ value: name, label: name }));
	const items = (found.items || []).map((item) => ({ value: String(item.value ?? item.id), label: String(item.label ?? item.name ?? item.value) }));

	return { options: [...(own || []), ...named, ...items], loading: null === found.items, error: found.error };
};

const Select = ({ node, value, onChange, fields }) => {
	const [id] = useState(() => `remaily-tree-${++uid}`);
	// A failed route shows its error once, under the checkboxes that use it; a select keeps its own options
	const { options } = useOptions(node, fields);
	// A saved value the list doesn't have yet (still loading, or gone) stays shown
	const list = '' !== String(value ?? '') && !options.some((o) => o.value === String(value)) ? [...options, { value: String(value), label: String(value) }] : options;

	if (!node.source && asRadios(list, node.as)) {
		return <Radios label={node.label} help={node.help} inline={node.inline} value={value} options={list} onChange={onChange} />;
	}

	return (
		<Field label={node.label} help={node.help} id={id}>
			<select id={id} className="remaily-input remaily-select" value={String(value ?? '')} onChange={(e) => onChange(e.target.value)}>
				{list.map((option) => (
					<option key={option.value} value={option.value}>
						{option.label}
					</option>
				))}
			</select>
		</Field>
	);
};

const Checkboxes = ({ node, value, onChange, fields }) => {
	const { options, loading, error } = useOptions(node, fields);
	const picked = (Array.isArray(value) ? value : []).map(String);

	return (
		<Field label={node.label} help={node.help}>
			{error && <p className="remaily-side__error">{error}</p>}
			{!error && loading && <p className="remaily-panel__intro">{__( 'Loading…', 'remaily' )}</p>}
			{!error && !loading && !options.length && node.empty && <p className="remaily-panel__intro">{node.empty}</p>}
			{options.map((option) => (
				<Toggle
					key={option.value}
					label={option.label}
					checked={picked.includes(option.value)}
					onChange={(on) => onChange(on ? [...picked, option.value] : picked.filter((item) => item !== option.value))}
				/>
			))}
		</Field>
	);
};

/**
 * Pairs: a name typed or picked from key_source (suggested in a list), and one of the options (the form's fields, say)
 */
const MapControl = ({ node, value, onChange, fields }) => {
	const keys = useOptions(node, fields, node.key_source, node.key_options);
	const { options } = useOptions(node, fields);
	// Lines of "name = [field]" saved before become pairs
	const rows = Array.isArray(value)
		? value
		: String(value || '')
				.split('\n')
				.filter((line) => line.includes('='))
				.map((line) => {
					const [key, ...rest] = line.split('=');
					const tag = rest.join('=').trim();

					return { key: key.trim(), value: tag.replace(/^\[([a-z][a-z0-9_-]*)\]$/, '$1') };
				});
	const change = (i, part) => onChange(rows.map((row, n) => (n === i ? { ...row, ...part } : row)));

	return (
		<Field label={node.label} help={node.help}>
			<div className="remaily-map">
				{rows.map((row, i) => (
					<div key={i} className="remaily-map__row">
						<Suggest options={keys.options} placeholder={node.key_placeholder || ''} value={row.key} label={node.key_label || __( 'Name', 'remaily' )} onChange={(key) => change(i, { key })} />
						<span className="remaily-map__arrow" aria-hidden="true">←</span>
						<select className="remaily-input remaily-select" value={row.value || ''} aria-label={node.value_label || __( 'Value', 'remaily' )} onChange={(e) => change(i, { value: e.target.value })}>
							{[{ value: '', label: node.value_placeholder || __( 'Choose…', 'remaily' ) }, ...options].map((option) => (
								<option key={option.value} value={option.value}>
									{option.label}
								</option>
							))}
						</select>
						<button type="button" className="remaily-map__remove" aria-label={__( 'Remove', 'remaily' )} onClick={() => onChange(rows.filter((_, n) => n !== i))}>
							×
						</button>
					</div>
				))}
				<button type="button" className="remaily-button is-secondary remaily-map__add" onClick={() => onChange([...rows, { key: '', value: '' }])}>
					{node.add_label || __( 'Add', 'remaily' )}
				</button>
			</div>
		</Field>
	);
};

const Suggested = ({ node, value, onChange }) => {
	const [id] = useState(() => `remaily-tree-${++uid}`);

	return (
		<>
			<Text label={node.label} help={node.help} placeholder={node.placeholder} list={id} value={value} onChange={onChange} />
			<datalist id={id}>
				{node.suggest.map((item) => (
					<option key={item.value} value={item.value}>
						{item.label}
					</option>
				))}
			</datalist>
		</>
	);
};

const Control = ({ node, value, onChange, fields }) => {
	switch (node.type) {
		case 'toggle':
			return <Toggle label={node.label} help={node.help} checked={value} onChange={onChange} />;

		case 'select':
			return <Select node={node} value={value} onChange={onChange} fields={fields} />;

		case 'checkboxes':
			return <Checkboxes node={node} value={value} onChange={onChange} fields={fields} />;

		case 'map':
			return <MapControl node={node} value={value} onChange={onChange} fields={fields} />;

		case 'textarea':
			// 'tags' => true: the form's fields and everyday tags to click in
			if (node.tags) {
				return <Message label={node.label} help={node.help} rows={node.rows || 5} placeholder={node.placeholder} value={value} onChange={onChange} fields={fields} />;
			}

			return <Textarea label={node.label} help={node.help} rows={node.rows || 4} mono={!node.paragraphs} placeholder={node.placeholder} value={value} onChange={onChange} />;

		case 'number':
			return <NumberInput label={node.label} help={node.help} min={node.min} step={node.step} value={value} onChange={onChange} />;

		// A style's controls go back to their default (empty: the theme's) with Reset
		case 'color':
			return <ColorInput label={node.label} help={node.help} placeholder={node.placeholder ?? node.default} initial={node.default ?? ''} value={value} onChange={onChange} />;

		case 'image':
			return <ImageInput label={node.label} help={node.help} value={value} onChange={onChange} />;

		case 'unit':
			return <UnitInput node={node} value={value} onChange={onChange} />;

		case 'slider':
			return (
				<SliderInput
					node={node}
					value={value}
					onChange={onChange}
					onReset={'' === String(value ?? '') || String(value) === String(node.default ?? '') ? undefined : () => onChange(node.default ?? '')}
				/>
			);

		case 'dimensions':
			return <DimensionsInput node={node} value={value} onChange={onChange} />;

		case 'choose':
			return <ChooseInput node={node} value={value} onChange={onChange} />;

		case 'typography':
		case 'border':
		case 'box-shadow':
		case 'background':
			return <GroupControl node={node} value={value} onChange={onChange} />;

		default:
			// text, slug, secret; suggest: values offered as it's typed (the theme's fonts)
			if (node.suggest?.length) {
				return <Suggested node={node} value={value} onChange={onChange} />;
			}

			return <Text label={node.label} help={node.help} placeholder={node.placeholder} type={node.input || 'text'} value={value} onChange={onChange} />;
	}
};

// Tabs: one tab's controls at a time (Normal, Hover); a tab has no level of its own
const Tabs = ({ node, level, top, onChange, form }) => {
	const tabs = Object.entries(node.fields || {}).filter(([, tab]) => 'tab' === tab.type && !(tab.condition && !matches(tab.condition, top)));
	const [active, setActive] = useState(tabs[0]?.[0]);
	const [key, tab] = tabs.find(([k]) => k === active) || tabs[0] || [];

	if (!tab) {
		return null;
	}

	return (
		<div className="remaily-tree__tabs">
			<div className="remaily-tree__tablist" role="tablist">
				{tabs.map(([k, t]) => (
					<button key={k} type="button" role="tab" aria-selected={k === key} className={k === key ? 'is-active' : ''} onClick={() => setActive(k)}>
						{t.title || k}
					</button>
				))}
			</div>
			<div className="remaily-tree__tabpanel" role="tabpanel">
				<Nodes fields={tab.fields} level={level} top={top} onChange={onChange} form={form} />
			</div>
		</div>
	);
};

const Nodes = ({ fields, level, top, onChange, form }) => {
	const [device] = useDevice();

	return Object.entries(fields || {}).map(([key, node]) => {
		if (node.condition && !matches(node.condition, top)) {
			return null;
		}

		switch (node.type) {
			case 'section':
				return (
					<section key={key} className="remaily-tree__section">
						{node.title && <h3 className="remaily-tree__title">{node.title}</h3>}
						{node.description && <p className="remaily-panel__intro" dangerouslySetInnerHTML={{ __html: node.description }} />}
						<Nodes fields={node.fields} level={false !== node.nested ? [...level, key] : level} top={top} onChange={onChange} form={form} />
					</section>
				);

			case 'row':
				return (
					<div key={key} className="remaily-tree__row" style={{ '--remaily-columns': node.columns || Object.keys(node.fields || {}).length }}>
						<Nodes fields={node.fields} level={level} top={top} onChange={onChange} form={form} />
					</div>
				);

			case 'tabs':
				return <Tabs key={key} node={node} level={level} top={top} onChange={onChange} form={form} />;

			case 'divider':
				return <hr key={key} className="remaily-tree__divider" />;

			case 'notice':
				return <p key={key} className={`remaily-tree__notice is-${node.tone || 'info'}`} dangerouslySetInnerHTML={{ __html: node.text || '' }} />;

			// A button that does something now, through the add-on's REST route (parts/action.js)
			case 'action':
				return <Action key={key} node={node} />;

			default: {
				// A responsive control shows the device's value: key, key_tablet, key_mobile
				const suffix = node.responsive && device ? `_${device}` : '';
				const path = [...level, key + suffix];

				return (
					<Responsive key={key + suffix} node={node}>
						<Control node={onDevice(node, suffix, pick(top, [...level, key].join('.')))} value={pick(top, path.join('.'))} onChange={(value) => onChange(put(top, path, value))} fields={form} />
					</Responsive>
				);
			}
		}
	});
};

/**
 * The tab: its title with the add-on's icon, then the tree (AddonTab gives values and setAll)
 */
const TreeTab = ({ tab: all, config, values, setAll }) => {
	const top = values || {};
	// What the form's style has (Advanced → Form style)
	const tab = { ...all, fields: forStyle(all.fields, config.settings?.style || 'default') };
	const props = { top, onChange: setAll, form: config.fields };

	if (!hasSelectors(tab.fields)) {
		return (
			<section className="remaily-panel remaily-tree">
				<h2 className="remaily-panel__title has-logo">
					{tab.icon && <span className="remaily-panel__logo" aria-hidden="true" dangerouslySetInnerHTML={{ __html: tab.icon }} />}
					{tab.label}
				</h2>
				<Nodes fields={tab.fields} level={[]} {...props} />
			</section>
		);
	}

	// A style's tab: each titled section of the top its own panel, what sits between them in one
	const panels = [];

	Object.entries(tab.fields || {}).forEach(([key, node]) => {
		const last = panels[panels.length - 1];

		if ('section' === node.type && node.title) {
			panels.push({ key, node });
		} else if (last && !last.node) {
			last.fields[key] = node;
		} else {
			panels.push({ key, fields: { [key]: node } });
		}
	});

	return (
		<>
			{panels.map(({ key, node, fields }) =>
				node ? (
					!(node.condition && !matches(node.condition, top)) && (
						<section key={key} className="remaily-panel remaily-tree">
							<h2 className="remaily-panel__title">{node.title}</h2>
							{node.description && <p className="remaily-panel__intro" dangerouslySetInnerHTML={{ __html: node.description }} />}
							<Nodes fields={node.fields} level={false !== node.nested ? [key] : []} {...props} />
						</section>
					)
				) : (
					<section key={key} className="remaily-panel remaily-tree">
						<Nodes fields={fields} level={[]} {...props} />
					</section>
				)
			)}
		</>
	);
};

export default TreeTab;
