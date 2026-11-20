/**
 * History: the form's saves (Forms\Revisions), the latest first, each with when, who and what changed in a few words,
 * and Restore. Restoring puts that save back and reloads the editor with it
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { Button } from '../controls.js';
import { Icon } from '../icons.js';
import Loader from '../loader.js';

/**
 * @param {Object}   props
 * @param {number}   props.id         Form ID
 * @param {boolean}  props.dirty      Whether there are changes not saved yet
 * @param {Function} props.onRestored Called once a save is back, before the reload
 * @param {Function} props.onClose    Close it
 */
const Revisions = ({ id, dirty, onRestored, onClose }) => {
	const [list, setList] = useState(null);
	const [error, setError] = useState('');
	const [busy, setBusy] = useState(0);

	useEffect(() => {
		apiFetch({ path: `/remaily/v1/forms/${id}/revisions` })
			.then((res) => setList(res.revisions || []))
			.catch((e) => setError(e.message || __( 'Something went wrong. Please try again.', 'remaily' )));
	}, [id]);

	useEffect(() => {
		const key = (e) => e.key === 'Escape' && onClose();

		document.addEventListener('keydown', key);

		return () => document.removeEventListener('keydown', key);
	}, [onClose]);

	const restore = (revision) => {
		// eslint-disable-next-line no-alert
		if (dirty && !window.confirm(__( 'Go back to this save? What you changed since the last save is lost.', 'remaily' ))) {
			return;
		}

		setBusy(revision.id);
		apiFetch({ path: `/remaily/v1/forms/${id}/revisions/${revision.id}`, method: 'POST' })
			.then(() => {
				onRestored();
				window.location.reload();
			})
			.catch((e) => {
				setError(e.message || __( 'Something went wrong. Please try again.', 'remaily' ));
				setBusy(0);
			});
	};

	return (
		<div className="remaily-dialog is-history" role="dialog" aria-modal="true" aria-labelledby="remaily-history-title" onClick={(e) => e.target === e.currentTarget && onClose()}>
			<div className="remaily-dialog__box">
				<div className="remaily-dialog__head">
					<h2 id="remaily-history-title">{__( 'History', 'remaily' )}</h2>
					<button type="button" className="remaily-dialog__close" onClick={onClose} aria-label={__( 'Close', 'remaily' )} autoFocus>
						<Icon name="close" />
					</button>
				</div>
				{error && <p className="remaily-dialog__error">{error}</p>}
				{!list && !error && (
					<div className="remaily-history__loading">
						<Loader />
					</div>
				)}
				{list && (
					<ol className="remaily-history">
						{list.map((revision) => (
							<li key={revision.id} className={revision.current ? 'is-current' : ''}>
								<div className="remaily-history__when">
									<time dateTime={revision.date}>{revision.when}</time>
									{revision.author && <span>{revision.author}</span>}
								</div>
								<ul className="remaily-history__changes">
									{revision.changes.map((change) => (
										<li key={change}>{change}</li>
									))}
								</ul>
								{revision.current ? (
									<span className="remaily-history__now">{__( 'Now', 'remaily' )}</span>
								) : (
									<Button onClick={() => restore(revision)} disabled={!!busy}>
										{busy === revision.id ? __( 'Restoring…', 'remaily' ) : __( 'Restore', 'remaily' )}
									</Button>
								)}
							</li>
						))}
					</ol>
				)}
			</div>
		</div>
	);
};

export default Revisions;
