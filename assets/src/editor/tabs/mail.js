/**
 * Mail tab: Mail and the second mail (mail_2), and the tags they can use
 */
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, ChipsControl, Textarea, Text, Toggle } from '../controls.js';
import data, { mailProblems, placed, typeOf } from '../state.js';

// The fields with a reset to their default
const RESETS = ['to', 'from', 'subject', 'headers', 'body'];

const MailPanel = ({ title, intro, mail, defaults, onChange, focus, files }) => {
	const set = (key, value) => onChange({ ...mail, [key]: value });
	const bind = (key) => ({ value: mail[key], initial: RESETS.includes(key) ? defaults[key] : undefined, onChange: (v) => set(key, v), onFocus: (e) => (focus.current = { el: e.target, key, set }) });

	return (
		<section className="remaily-panel">
			<h2 className="remaily-panel__title">{title}</h2>
			{intro && <p className="remaily-panel__intro">{intro}</p>}
			<div className="remaily-panel__grid">
				<Text label={__( 'To', 'remaily' )} help={__( 'Who gets this mail. Several addresses: separate them with commas. Tags work, such as [your_email]. A select, radio or checkbox tag gives its options\' values here, so "sales@example.com : Sales" sends to sales@example.com.', 'remaily' )} {...bind('to')} />
				<Text label={__( 'From', 'remaily' )} help={__( 'An address, or a name and an address: Name <hello@example.com>. Tags work in the name, such as [_site_title] or [your_name]. Use an address on your own domain, or mail servers may treat the mail as spam; for the visitor\'s address, add Reply-To: [your_email] to Additional headers.', 'remaily' )} {...bind('from')} />
			</div>
			<Text label={__( 'Subject', 'remaily' )} help={__( 'The subject line. Tags work here too.', 'remaily' )} {...bind('subject')} />
			<Textarea label={__( 'Additional headers', 'remaily' )} help={__( 'One per line, such as Reply-To: [your_email] or Cc: someone@example.com.', 'remaily' )} rows={2} mono {...bind('headers')} />
			<Textarea label={__( 'Message', 'remaily' )} help={__( 'The text of the mail. Tags in square brackets are replaced with what visitors sent; click one on the right to add it.', 'remaily' )} rows={10} mono {...bind('body')} />
			{/* The form's File fields as chips; text that isn't only their tags stays in a box as it was written */}
			{files.length > 0 && (!String(mail.attachments || '').trim() || String(mail.attachments).split(/[\s,;]+/).filter(Boolean).every((tag) => files.includes(tag.replace(/^\[|\]$/g, '')))) ? (
				<ChipsControl
					label={__( 'Attach the files sent with', 'remaily' )}
					help={__( 'The files visitors upload, and signatures as images, go with this mail.', 'remaily' )}
					value={mail.attachments}
					options={Object.fromEntries(files.map((name) => [`[${name}]`, data.attachTags?.[name] || name]))}
					placeholder={__( 'Pick a file field', 'remaily' )}
					onChange={(v) => set('attachments', v)}
				/>
			) : (
				String(mail.attachments || '').trim() && <Textarea label={__( 'Attachments', 'remaily' )} help={__( 'The tags of file fields whose files go with the mail, such as [your_file].', 'remaily' )} rows={2} mono {...bind('attachments')} />
			)}
			<Toggle label={__( 'Send as HTML', 'remaily' )} help={__( 'Line breaks become paragraphs and the mail gets a simple layout. Off: plain text.', 'remaily' )} checked={mail.html} onChange={(v) => set('html', v)} />
		</section>
	);
};

const MailTab = ({ config, template, update, onAddEmail }) => {
	const focus = useRef(null);
	const fields = placed(template).fields.filter((n) => typeOf(config.fields[n]?.type)?.submits);
	// What a mail can attach: file and signature fields, and an add-on's own files (the entry as a PDF)
	const files = [...fields.filter((n) => ['file', 'signature'].includes(config.fields[n]?.type)), ...Object.keys(data.attachTags || {})];
	const insert = (tag) => {
		const target = focus.current;

		if (!target?.el?.isConnected) {
			navigator.clipboard?.writeText(tag);

			return;
		}

		const { el, set } = target;
		const start = el.selectionStart ?? el.value.length;
		const value = el.value.slice(0, start) + tag + el.value.slice(el.selectionEnd ?? start);

		set(target.key, value);
		requestAnimationFrame(() => {
			el.focus();
			el.setSelectionRange(start + tag.length, start + tag.length);
		});
	};

	// What the fields reset to: the plugin's, with replies to the visitor's email when the form asks for one (as a new form)
	const email = fields.find((n) => config.fields[n]?.type === 'email');
	const defaults = {
		...data.mailDefaults,
		headers: email ? `Reply-To: [${email}]` : '',
		body: `[_all_fields]\n\n-- \n${__( 'This mail was sent from a contact form on [_site_title] ([_site_url]).', 'remaily' )}`,
	};
	const defaults2 = {
		...data.mailDefaults,
		...(email && { to: `[${email}]` }),
		headers: 'Reply-To: [_site_admin_email]',
		body: `[_all_fields]\n\n-- \n${__( 'This mail is a copy of the message you sent on [_site_title] ([_site_url]).', 'remaily' )}`,
	};

	const problems = mailProblems(config, template);

	return (
		<div className="remaily-mail">
			<div className="remaily-mail__main">
				{problems.length > 0 && (
					<section className="remaily-panel remaily-problems" role="alert">
						<h2 className="remaily-panel__title">{__( 'Check these before saving', 'remaily' )}</h2>
						<ul>
							{problems.map((problem, i) => (
								<li key={i}>
									<strong>{problem.mail}:</strong> {problem.text}
								</li>
							))}
						</ul>
					</section>
				)}
				{!email && !/^\s*reply-to\s*:/im.test(config.mail?.headers || '') && (
					<section className="remaily-panel remaily-mail__tip">
						<p>{__( "This form doesn't ask for an email address, so Reply in your mail app won't answer the visitor.", 'remaily' )}</p>
						<Button icon="email" onClick={onAddEmail}>
							{__( 'Add an Email field', 'remaily' )}
						</Button>
					</section>
				)}
				<MailPanel title={__( 'Mail', 'remaily' )} mail={config.mail} defaults={defaults} focus={focus} files={files} onChange={(v) => update('mail', v)} />
				<section className="remaily-panel">
					<Toggle
						label={__( 'Send a second mail', 'remaily' )}
						help={__( 'Sent after the first one, often a thank-you or a copy for the person who filled in the form.', 'remaily' )}
						checked={config.mail_2.active}
						onChange={(v) => update('mail_2', { ...config.mail_2, active: v })}
					/>
				</section>
				{config.mail_2.active && <MailPanel title={__( 'Second mail', 'remaily' )} intro={__( 'To send it to the visitor, put their email tag in To, such as [your_email].', 'remaily' )} mail={config.mail_2} defaults={defaults2} focus={focus} files={files} onChange={(v) => update('mail_2', v)} />}
			</div>
			<aside className="remaily-mail__tags">
				<h3>{__( 'Tags', 'remaily' )}</h3>
				<p>{__( 'Click a tag to put it where your cursor is.', 'remaily' )}</p>
				<div className="remaily-tags">
					{fields.map((name) => (
						<button type="button" key={name} className="remaily-tag is-field" onMouseDown={(e) => e.preventDefault()} onClick={() => insert(`[${name}]`)}>
							[{name}]
						</button>
					))}
				</div>
				<h4>{__( 'Site and visitor', 'remaily' )}</h4>
				<div className="remaily-tags">
					{(data.specialTags || []).map((tag) => (
						<button type="button" key={tag} className="remaily-tag" onMouseDown={(e) => e.preventDefault()} onClick={() => insert(`[${tag}]`)}>
							[{tag}]
						</button>
					))}
				</div>
				<p className="remaily-mail__hint">{__( '[_raw_name] prints the values of options instead of their labels. [group:name] … [/group:name] prints its text only when the group was shown.', 'remaily' )}</p>
			</aside>
		</div>
	);
};

export default MailTab;
