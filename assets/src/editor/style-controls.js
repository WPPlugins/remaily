/**
 * Style controls of a form's tabs (Controls: slider, dimensions, choose), the unit at the end of a box, and the device
 * a responsive control shows (Controls' responsive: key, key_tablet, key_mobile), shared with the Preview's width
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Field } from './controls.js';

let uid = 0;
const useId = () => useState(() => `remaily-style-${++uid}`)[0];

export const DEVICES = [
	{ id: '', icon: 'desktop', label: __( 'Desktop', 'remaily' ) },
	{ id: 'tablet', icon: 'tablet', label: __( 'Tablet', 'remaily' ) },
	{ id: 'mobile', icon: 'smartphone', label: __( 'Mobile', 'remaily' ) },
];

// One device for the whole editor: every responsive control and the Preview follow it
let current = '';
const listeners = new Set();

export const setDevice = (device) => {
	current = device;
	listeners.forEach((listener) => listener(device));
};

export const useDevice = () => {
	const [device, set] = useState(current);

	useEffect(() => {
		listeners.add(set);
		set(current);

		return () => listeners.delete(set);
	}, []);

	return [device, setDevice];
};

// Desktop, tablet, phone: beside a responsive control's label, and in the Preview
export const DeviceSwitch = ({ className = '' }) => {
	const [device] = useDevice();

	return (
		<span className={`remaily-devices ${className}`} role="group" aria-label={__( 'Device', 'remaily' )}>
			{DEVICES.map((one) => (
				<button
					key={one.id}
					type="button"
					className={`remaily-devices__item${device === one.id ? ' is-active' : ''}`}
					aria-pressed={device === one.id}
					title={one.label}
					aria-label={one.label}
					onClick={() => setDevice(one.id)}
				>
					<span className={`dashicons dashicons-${one.icon}`} aria-hidden="true" />
				</button>
			))}
		</span>
	);
};

// The unit at the end of a box: a list when there are several, else the unit as text ('' = none, shown as —)
export const UnitSelect = ({ units, unit, onChange }) =>
	units.length > 1 ? (
		<select className="remaily-number__unit" aria-label={__( 'Unit', 'remaily' )} value={unit} onChange={(e) => onChange(e.target.value)}>
			{units.map((one) => (
				<option key={one} value={one}>
					{one || '—'}
				</option>
			))}
		</select>
	) : (
		<span className="remaily-number__unit is-static">{units[0] || '—'}</span>
	);

// A number and its unit from a CSS length; null when it isn't one
export const splitLength = (value) => {
	const parts = String(value ?? '').trim().match(/^(-?\d*\.?\d+)?([a-z%]*)$/i);

	return parts ? { number: parts[1] ?? '', unit: parts[2] } : null;
};

/**
 * A range with its number and unit beside it; without units the value is the number
 */
export const SliderInput = ({ node, value, onChange, onReset }) => {
	const id = useId();
	const units = node.units?.length ? node.units : [];
	const parts = splitLength(value) || { number: '', unit: '' };
	const [unit, setUnit] = useState(units.includes(parts.unit) ? parts.unit : units[0] ?? '');
	const min = node.min ?? 0;
	const max = node.max ?? 100;
	const step = node.step ?? 1;
	const hint = splitLength(node.placeholder ?? node.default)?.number ?? '';
	const shown = '' !== parts.number ? parts.number : '' !== hint ? hint : min;
	const send = (number) => onChange('' === number ? '' : number + (units.length ? unit : ''));

	return (
		<Field label={node.label} help={node.help} id={id} onReset={onReset}>
			<div className={`remaily-slider${'' === parts.number ? ' is-empty' : ''}`}>
				<input
					type="range"
					className="remaily-slider__range"
					min={min}
					max={max}
					step={step}
					value={shown}
					aria-label={node.label}
					style={{ '--remaily-fill': `${((Math.min(max, Math.max(min, Number(shown))) - min) / (max - min || 1)) * 100}%` }}
					onChange={(e) => send(e.target.value)}
				/>
				<div className="remaily-number__box remaily-slider__box">
					<input id={id} className="remaily-input" type="number" min={min} max={max} step={step} placeholder={hint} value={parts.number} onChange={(e) => send(e.target.value)} />
					{units.length > 0 && (
						<UnitSelect
							units={units}
							unit={unit}
							onChange={(next) => {
								setUnit(next);
								'' !== parts.number && onChange(parts.number + next);
							}}
						/>
					)}
				</div>
			</div>
		</Field>
	);
};

const SIDES = ['top', 'right', 'bottom', 'left'];

/**
 * Four sides (or corners), linked by default, and their unit: { top, right, bottom, left, unit, linked }
 */
export const DimensionsInput = ({ node, value, onChange }) => {
	const id = useId();
	const saved = value && 'object' === typeof value && !Array.isArray(value) ? value : {};
	const units = node.units?.length ? node.units : ['px'];
	const unit = units.includes(saved.unit) ? saved.unit : units[0];
	const linked = false !== saved.linked;
	const inherit = node.inherit && 'object' === typeof node.inherit ? node.inherit : {};
	const labels = node.corners
		? [__( 'Top left', 'remaily' ), __( 'Top right', 'remaily' ), __( 'Bottom right', 'remaily' ), __( 'Bottom left', 'remaily' )]
		: [__( 'Top', 'remaily' ), __( 'Right', 'remaily' ), __( 'Bottom', 'remaily' ), __( 'Left', 'remaily' )];
	const empty = (next) => SIDES.every((side) => '' === String(next[side] ?? ''));

	const set = (changes) => {
		const next = { ...saved, unit, linked, ...changes };

		onChange(empty(next) ? [] : next);
	};

	return (
		<Field label={node.label} help={node.help} id={id} onReset={empty(saved) ? undefined : () => onChange([])}>
			<div className="remaily-dims">
				{SIDES.map((side, i) => (
					<label key={side} className="remaily-dims__side">
						<input
							id={0 === i ? id : undefined}
							className="remaily-input"
							type="number"
							step={node.step ?? 1}
							placeholder={String(inherit[side] ?? '')}
							value={saved[side] ?? ''}
							onChange={(e) => set(linked ? Object.fromEntries(SIDES.map((one) => [one, e.target.value])) : { [side]: e.target.value })}
						/>
						<span>{labels[i]}</span>
					</label>
				))}
				<button
					type="button"
					className={`remaily-dims__link${linked ? ' is-active' : ''}`}
					aria-pressed={linked}
					title={linked ? __( 'Unlink values', 'remaily' ) : __( 'Link values together', 'remaily' )}
					aria-label={__( 'Link values together', 'remaily' )}
					onClick={() => set({ linked: !linked })}
				>
					<span className={`dashicons dashicons-${linked ? 'admin-links' : 'editor-unlink'}`} aria-hidden="true" />
				</button>
				<div className="remaily-number__box remaily-dims__unit">
					<UnitSelect units={units} unit={unit} onChange={(next) => set({ unit: next })} />
				</div>
			</div>
		</Field>
	);
};

/**
 * Buttons of Dashicons (or words), one at a time; a click on the chosen one clears it
 */
export const ChooseInput = ({ node, value, onChange }) => (
	<Field label={node.label} help={node.help}>
		<div className="remaily-choose" role="radiogroup" aria-label={node.label}>
			{(node.options || []).map((option) => (
				<button
					key={option.value}
					type="button"
					role="radio"
					aria-checked={String(value ?? '') === option.value}
					className={`remaily-choose__item${option.icon ? '' : ' has-text'}`}
					title={option.label}
					aria-label={option.label}
					onClick={() => onChange(String(value ?? '') === option.value ? '' : option.value)}
				>
					{option.icon ? <span className={`dashicons dashicons-${option.icon}`} aria-hidden="true" /> : option.label}
				</button>
			))}
		</div>
	</Field>
);
