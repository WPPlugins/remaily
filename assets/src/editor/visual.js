/**
 * Preview (the header's button): the unsaved form on a front-end page with the theme's styles (Admin\Preview), in a
 * popup, reloaded as it changes. A click on a field there closes it and opens the field's settings. Closed, it stays
 * hidden: opened again it shows the last view at once, and reloads only when the form changed meanwhile.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Icon } from './icons.js';
import Loader from './loader.js';
import { DeviceSwitch, useDevice } from './style-controls.js';
import data, { prune } from './state.js';

// Keys pressed in the frame don't reach the editor: shortcuts and Escape are passed on to it
const forwardKeys = (win) => {
	try {
		win.document.addEventListener('keydown', (e) => {
			if ('Escape' === e.key || e.ctrlKey || e.altKey || e.metaKey) {
				const copy = new KeyboardEvent('keydown', { key: e.key, code: e.code, keyCode: e.keyCode, ctrlKey: e.ctrlKey, altKey: e.altKey, metaKey: e.metaKey, shiftKey: e.shiftKey, bubbles: true, cancelable: true });

				if (!document.dispatchEvent(copy)) {
					e.preventDefault();
				}
			}
		});
	} catch {
		// Another origin: its keys stay there
	}
};

const Visual = ({ doc, selected, onSelect, active = true }) => {
	const frame = useRef(null);
	// The device of the style controls: the frame as wide as a tablet or a phone
	const [device] = useDevice();
	const post = useRef(null);
	// What the frame shows (or is loading): the same form again needs no request
	const shown = useRef('');
	// first: nothing shown yet; true: reloading over the last view; false: shown
	const [loading, setLoading] = useState('first');
	const json = JSON.stringify({ id: data.form.id, title: doc.title, template: doc.template, config: prune(doc.config, doc.template) });

	// Reload a moment after the last change, while it is open and only when the form isn't the one shown
	useEffect(() => {
		if (!active || json === shown.current) {
			return;
		}

		const timer = setTimeout(
			() => {
				shown.current = json;
				setLoading((state) => (state === 'first' ? state : true));
				post.current?.submit();
			},
			shown.current ? 350 : 0
		);

		return () => clearTimeout(timer);
	}, [json, active]);

	useEffect(() => {
		const receive = (event) => {
			if (event.source === frame.current?.contentWindow && event.data?.remaily === 'select') {
				onSelect(event.data.name);
			}
		};

		window.addEventListener('message', receive);

		return () => window.removeEventListener('message', receive);
	}, [onSelect]);

	// The selected field is outlined in the frame, after each load too
	const mark = () => frame.current?.contentWindow?.postMessage({ remaily: 'selected', name: selected?.kind === 'field' ? selected.name : '' }, '*');

	useEffect(mark, [selected]); // eslint-disable-line react-hooks/exhaustive-deps

	return (
		<div className={`remaily-visual${loading ? ' is-loading' : ''}${loading === 'first' ? ' is-first' : ''}${device ? ` is-${device}` : ''}`}>
			<iframe
				ref={frame}
				name="remaily-visual-frame"
				title={__( 'Visual view', 'remaily' )}
				className="remaily-visual__frame"
				onLoad={() => {
					// The empty frame loads once before the form is posted to it
					if (frame.current?.contentWindow?.location.href !== 'about:blank') {
						setLoading(false);
						forwardKeys(frame.current.contentWindow);
					}

					mark();
				}}
			/>
			{loading && (
				<div className="remaily-visual__loading">
					<Loader />
				</div>
			)}
			<form ref={post} method="post" action={data.previewUrl} target="remaily-visual-frame" hidden>
				<input type="hidden" name="_wpnonce" value={data.previewNonce} />
				<input type="hidden" name="data" value={json} />
			</form>
		</div>
	);
};

export default Visual;

export const Preview = ({ open = true, doc, selected, onSelect, onClose }) => {
	const close = useRef(null);

	// Opened again: the focus back on its close button, as on the first time
	useEffect(() => {
		if (open) {
			close.current?.focus();
		}
	}, [open]);

	// Escape closes it, wherever the focus is outside the frame
	useEffect(() => {
		if (!open) {
			return;
		}

		const key = (e) => e.key === 'Escape' && onClose();

		document.addEventListener('keydown', key);

		return () => document.removeEventListener('keydown', key);
	}, [open, onClose]);

	return (
		<div className="remaily-dialog is-preview" role="dialog" aria-modal="true" aria-labelledby="remaily-preview-title" hidden={!open} onClick={(e) => e.target === e.currentTarget && onClose()}>
			<div className="remaily-dialog__box">
				<div className="remaily-dialog__head">
					<h2 id="remaily-preview-title">
						{__( 'Preview', 'remaily' )}
						<span>{__( 'With your theme\'s styles, before saving. Click a field to edit it.', 'remaily' )}</span>
					</h2>
					<DeviceSwitch className="is-preview" />
					<button ref={close} type="button" className="remaily-dialog__close" onClick={onClose} aria-label={__( 'Close', 'remaily' )}>
						<Icon name="close" />
					</button>
				</div>
				<Visual doc={doc} selected={selected} onSelect={onSelect} active={open} />
			</div>
		</div>
	);
};
