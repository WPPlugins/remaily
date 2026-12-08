/**
 * Beside the Form tab's CSS or JavaScript: what can go in it (source-editor.js is the editor)
 */
import { __ } from '@wordpress/i18n';
import data from './state.js';

const CLASSES = ['selector', 'selector .remaily__form', 'selector .remaily-field', 'selector .remaily-control', 'selector .remaily-error', 'selector [type="submit"]', 'selector .remaily-alert--success'];

const EVENTS = ['submit', 'sent', 'success', 'failed', 'invalid', 'reset'];

/**
 * Beside the CSS or JavaScript: what to write, a click puts it in
 */
const SourceHelp = ({ lang, onInsert }) =>
	'css' === lang ? (
		<div className="remaily-source-help">
			<h3>{__( 'Classes', 'remaily' )}</h3>
			<ul>
				{CLASSES.map((rule, i) => (
					<li key={rule} style={{ '--depth': i ? 1 : 0 }}>
						<button type="button" onClick={() => onInsert(`${rule} {\n\t\n}`)}>
							{rule}
						</button>
					</li>
				))}
			</ul>
			<p>{__( 'selector stands for this form, so the rules reach no other form. Every rule can start with it.', 'remaily' )}</p>
			<pre>{'selector {\n\t--remaily-accent: #0a7c55;\n}\n\nselector .remaily-field {\n\tborder-radius: 12px;\n}'}</pre>
			<a href={`${data.docsUrl}css-variables/`} target="_blank" rel="noopener noreferrer">
				{__( 'The CSS variables', 'remaily' )}
			</a>
		</div>
	) : (
		<div className="remaily-source-help">
			{!data.canJs && <p className="remaily-source-help__note">{__( 'Only administrators can change the JavaScript, as it runs for every visitor.', 'remaily' )}</p>}
			<h3>{__( 'At hand', 'remaily' )}</h3>
			<ul>
				<li>
					<code>root</code> {__( 'the form\'s wrapper', 'remaily' )}
				</li>
				<li>
					<code>form</code> {__( 'the <form> itself', 'remaily' )}
				</li>
			</ul>
			<h3>{__( 'Events', 'remaily' )}</h3>
			<ul>
				{EVENTS.map((name) => (
					<li key={name}>
						<button type="button" disabled={!data.canJs} onClick={() => onInsert(`form.addEventListener('remaily:${name}', (event) => {\n\t\n});`)}>
							remaily:{name}
						</button>
					</li>
				))}
			</ul>
			<p>{__( 'The code runs once the form is ready, on every page that shows it and in the preview.', 'remaily' )}</p>
			<pre>{"form.addEventListener('remaily:sent', () => {\n\troot.classList.add('is-sent');\n});\n\nform.addEventListener('remaily:invalid', () => {\n\troot.scrollIntoView({ behavior: 'smooth' });\n});"}</pre>
			<a href={`${data.docsUrl}javascript-events/`} target="_blank" rel="noopener noreferrer">
				{__( 'The JavaScript events', 'remaily' )}
			</a>
		</div>
	);

export default SourceHelp;
