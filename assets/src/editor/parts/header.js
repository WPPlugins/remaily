/**
 * The editor's header: the form's title and note (click to change them), the shortcode with its copy button, Save, the
 * tabs and Preview
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '../controls.js';
import { Icon } from '../icons.js';
import data from '../state.js';

/**
 * @param {Object}   props
 * @param {Object}   props.doc       Title and description
 * @param {Function} props.setDoc    Change the document
 * @param {string}   props.status    publish or draft
 * @param {Array}    props.tabs      [ [ id, label ], … ]
 * @param {string}   props.tab       The open tab
 * @param {Function} props.onTab     Open a tab
 * @param {Object}   props.warn      [ tab id => true, or what to check ] for tabs with something to check
 * @param {Object}   props.changed   [ tab id => true ] for tabs with unsaved changes
 * @param {Function} props.onCopy    Copy the shortcode: a promise
 * @param {Function} props.onPreview Open the Preview
 * @param {Object}   props.children  The Save button
 */
const Header = ({ doc, setDoc, status, tabs, tab, onTab, warn, changed, onCopy, onPreview, children }) => {
	// title or description while it's being typed
	const [editing, setEditing] = useState('');
	// The shortcode just copied: a tick on its button for a moment
	const [copied, setCopied] = useState(false);
	// Sticky: the title part scrolls away, the tabs and Preview stay at the top of the window
	const head = useRef(null);
	const nav = useRef(null);
	const [stuck, setStuck] = useState(false);

	useEffect(() => {
		const root = head.current?.closest('.remaily-editor') || document.documentElement;
		// How far the header goes up before it sticks, and the height of what stays (for the Mail tab's tags)
		const measure = () => {
			// The header's border and the tabs' top line go up with the title part: no grey line under the admin bar
			root.style.setProperty('--remaily-head-offset', `${head.current.clientTop + nav.current.offsetTop + nav.current.clientTop}px`);
			root.style.setProperty('--remaily-head-bar', `${nav.current.offsetHeight - nav.current.clientTop}px`);
		};
		const scroll = () => {
			const top = parseFloat(getComputedStyle(head.current).top) || 0;

			setStuck(head.current.getBoundingClientRect().top <= top + 0.5 && window.scrollY > 0);
		};
		const observer = new ResizeObserver(measure);

		observer.observe(head.current);
		measure();
		scroll();
		window.addEventListener('scroll', scroll, { passive: true });

		return () => {
			observer.disconnect();
			window.removeEventListener('scroll', scroll);
		};
	}, []);
	const copy = () =>
		onCopy().then(() => {
			setCopied(true);
			setTimeout(() => setCopied(false), 1500);
		}, () => {});
	const edit = (key, label, placeholder) => (
		<input
			className={'title' === key ? 'remaily-head__title-input' : 'remaily-head__description'}
			autoFocus
			value={doc[key]}
			placeholder={placeholder}
			aria-label={label}
			onChange={(e) => setDoc((d) => ({ ...d, [key]: e.target.value }))}
			onBlur={() => setEditing('')}
			onKeyDown={(e) => e.key === 'Enter' && setEditing('')}
		/>
	);

	return (
		<header ref={head} className={`remaily-card remaily-head${stuck ? ' is-stuck' : ''}`}>
			<div className="remaily-head__brand">
				<span className="remaily-logo" aria-hidden="true" dangerouslySetInnerHTML={{ __html: data.logo || '' }} />
				<div className="remaily-head__titles">
					{'title' === editing ? (
						edit('title', __( 'Form title', 'remaily' ))
					) : (
						<span className="remaily-head__title-row">
							<button type="button" className="remaily-head__title" onClick={() => setEditing('title')}>
								{doc.title || __( 'Untitled form', 'remaily' )}
								<Icon name="pencil" />
							</button>
							{'draft' === status && <span className="remaily-head__status">{__( 'Draft', 'remaily' )}</span>}
						</span>
					)}
					{'description' === editing ? (
						edit('description', __( 'Description', 'remaily' ), __( 'Add a note about this form', 'remaily' ))
					) : (
						<button type="button" className="remaily-head__note" onClick={() => setEditing('description')}>
							{doc.description || __( 'Add a note about this form', 'remaily' )}
							<Icon name="pencil" />
						</button>
					)}
				</div>
			</div>
			<div className="remaily-head__actions">
				<span className={`remaily-head__code${copied ? ' is-copied' : ''}`}>
					<input readOnly value={`[remaily id="${data.form.hash}"]`} size={`[remaily id="${data.form.hash}"]`.length} aria-label={__( 'Shortcode', 'remaily' )} onFocus={(e) => e.target.select()} />
					<button type="button" onClick={copy} title={__( 'Copy shortcode', 'remaily' )} aria-label={copied ? __( 'Shortcode copied', 'remaily' ) : __( 'Copy shortcode', 'remaily' )}>
						{copied ? (
							<Icon name="check" />
						) : (
							<Icon name="copy" />
						)}
					</button>
				</span>
				{children}
			</div>
			<nav ref={nav} className="remaily-head__tabs" role="tablist">
				{tabs.map(([id, label]) => (
					<button key={id} type="button" role="tab" aria-selected={tab === id} className={`remaily-tab${tab === id ? ' is-active' : ''}`} onClick={() => onTab(id)}>
						{warn[id] && (
							<span className="remaily-tab__problem" title={'string' === typeof warn[id] ? warn[id] : __( 'Something here needs checking', 'remaily' )}>
								<Icon name="warning" />
							</span>
						)}
						{label}
						{changed[id] && <span className="remaily-tab__dot" title={__( 'Unsaved changes', 'remaily' )} />}
					</button>
				))}
				<div className="remaily-head__ai">
					<Button variant="dark" icon="eye" onClick={onPreview}>
						{__( 'Preview', 'remaily' )}
					</Button>
				</div>
			</nav>
		</header>
	);
};

export default Header;
