/**
 * Start from: on a new form, never saved, the ready forms it can start from (Forms\Presets). The first few in a row,
 * the rest in a More menu with a search, under the name of the theme or plugin that added them
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon } from '../icons.js';

// Forms in the row; the rest go in More
const ROW = 5;
// Forms in More before it has a search
const SEARCH = 8;

/**
 * @param {Object}   props
 * @param {Array}    props.presets  [ { name, title, description, group } ]
 * @param {string}   props.current  The one the form shows
 * @param {Function} props.onPick   ( preset )
 */
const StartFrom = ({ presets, current, onPick }) => {
	const [open, setOpen] = useState(false);
	const [query, setQuery] = useState('');
	const search = useRef(null);

	// The one the form shows stays in the row, in place of the row's last
	let row = presets.slice(0, ROW);
	const shown = presets.find((p) => p.name === current);

	if (presets.length > ROW && shown && !row.includes(shown)) {
		row = [...row.slice(0, ROW - 1), shown];
	}

	const rest = presets.filter((p) => !row.includes(p));
	const words = query.trim().toLowerCase();
	const found = words ? rest.filter((p) => `${p.title} ${p.description} ${p.group}`.toLowerCase().includes(words)) : rest;
	// Each theme's or plugin's under its name, Re:Maily's last
	const groups = [...new Set(found.map((p) => p.group))].sort((a, b) => (a === '') - (b === ''));

	useEffect(() => {
		if (!open) {
			setQuery('');

			return;
		}

		search.current?.focus();

		const close = (e) => !e.target.closest('.remaily-start__more') && setOpen(false);

		document.addEventListener('click', close);

		return () => document.removeEventListener('click', close);
	}, [open]);

	const pick = (preset) => {
		setOpen(false);

		if (preset.name !== current) {
			onPick(preset);
		}
	};

	return (
		<div className="remaily-workspace__start" role="group" aria-label={__( 'Start from', 'remaily' )}>
			<span>{__( 'Start from', 'remaily' )}</span>
			{row.map((p) => (
				<button key={p.name} type="button" className={p.name === current ? 'is-active' : ''} aria-pressed={p.name === current} title={p.description} onClick={() => pick(p)}>
					{p.title}
				</button>
			))}
			{rest.length > 0 && (
				<span className={`remaily-start__more${open ? ' is-open' : ''}`} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
					<button type="button" className="is-muted" aria-haspopup="menu" aria-expanded={open} onClick={() => setOpen(!open)}>
						{__( 'More', 'remaily' )}
						<Icon name="chevron" />
					</button>
					{open && (
						<span className="remaily-save__menu remaily-start__menu" role="menu">
							{rest.length > SEARCH && (
								<input ref={search} type="search" className="remaily-start__search" placeholder={__( 'Search forms', 'remaily' )} aria-label={__( 'Search forms', 'remaily' )} value={query} onChange={(e) => setQuery(e.target.value)} />
							)}
							{groups.map((group) => (
								<span key={group} className="remaily-start__group" role="group" aria-label={group || 'Re:Maily'}>
									{(groups.length > 1 || group) && <span className="remaily-start__heading">{group || 'Re:Maily'}</span>}
									{found
										.filter((p) => p.group === group)
										.map((p) => (
											<button key={p.name} type="button" role="menuitem" onClick={() => pick(p)}>
												<span className="remaily-save__text">
													<strong>{p.title}</strong>
													{p.description && <span>{p.description}</span>}
												</span>
											</button>
										))}
								</span>
							))}
							{!found.length && <span className="remaily-start__none">{__( 'No form matches.', 'remaily' )}</span>}
						</span>
					)}
				</span>
			)}
		</div>
	);
};

export default StartFrom;
