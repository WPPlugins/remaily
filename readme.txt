=== Re:Maily – Contact Form Builder with Conditional Fields & Entries ===
Contributors: vlthemes
Tags: contact form, form builder, conditional fields, stripe, paypal
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast contact forms in plain HTML: loaded only where a form is, conditions, every message kept, payments. All free.

== Description ==

**Re:Maily** is a contact form plugin where a form is plain HTML. Drag fields in, set each one up in a sidebar, and see the form in your own theme before you save. Every message is mailed to you and kept in Entries, so nothing is lost when mail fails.

**Why it's a game changer:** most free form plugins lose a message when mail fails, hide conditions and payments behind a Pro plan, and lock your form inside their own builder. Re:Maily does the opposite. Every message is saved, and you can send its mail again once mail works. It finds your SMTP plugin (WP Mail SMTP, FluentSMTP, Post SMTP and others) and sends from its address, so mail reaches the inbox. Conditions, steps, repeats, file uploads and Stripe or PayPal payments come free. The form stays HTML that you and your theme can edit. And it's fast: nothing loads on pages without a form, and a page with one gets a single small script.

Everything is free. There is no Pro version, and nothing is locked.

[Live demo](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2Fvlthemes%2Fremaily-playground%2Fmain%2Fblueprint.json) | [Documentation](https://vlthemes.me/docs/remaily/) | [Support](https://wordpress.org/support/plugin/remaily/)

= ⚡ Fast, and Only Where It's Needed =

Re:Maily loads nothing on pages without a form: no script, no styles, no extra database query.

* **One small script** — about 8 KB gzipped, no jQuery, deferred so it never holds the page back.
* **Styles inline** — the base styles go into the page itself, so there's no file to wait for; the form's look is one small file of 4 KB gzipped.
* **The rest only when a form uses it** — steps, drafts and the signature pad are files of their own, fetched only by forms that have them; captcha and payment scripts load only for forms that ask for them.
* **Add-ons, not bloat** — PDF, messengers, mailing lists and more payment providers live in add-ons, so the core stays small.
* **Works without JavaScript** — the form still sends.

= 🆚 Coming From Contact Form 7? =

Your forms move over in one click, and the old shortcodes keep working. Here's what you get on top:

* **Messages saved** — built in, with status, notes and export. In Contact Form 7 this takes another plugin.
* **When mail fails** — the message is saved and sent again in one click. In Contact Form 7 it is lost.
* **Conditions, steps and repeats** — built in. In Contact Form 7 each takes another plugin.
* **Signature, rating and country fields** — built in. In Contact Form 7 they take other plugins.
* **PayPal** — next to Stripe, which Contact Form 7 has too.
* **A visual editor with preview** — over the same plain HTML.
* **Scripts only where a form is** — Contact Form 7 loads its own on every page.

= ✍️ An editor that stays out of the way =

Your markup, with a blue chip for each field. Drag fields in, click one to set it up, double-click to remove it.

* **Preview** — the unsaved form with your theme's styles. Click a field there to edit it.
* **Ready forms** — start from contact, a quote in steps, a callback, feedback, an event sign-up, a job application or an order.
* **History** — every save is kept, with what changed and one click to restore.
* **CSS and JavaScript tabs** — styles and code for one form only.
* **Describe your form** — say what you need and the site's AI writes it.

= 🧩 23 Field Types =

* **Text, Email, URL, Textarea** — with min and max length, placeholders and browser autofill.
* **Phone** — formats itself as visitors type, for one country or a list they pick from.
* **Number, Range** — a number, or a slider with its value beside it ("25 km").
* **Date, Time** — pickers with the earliest and latest you allow.
* **Select, Checkboxes, Radio** — options with labels for visitors and values for you.
* **Country** — a list of countries with flags, all or only the ones you choose.
* **File** — images, audio, video, PDF or text, checked and kept safe until mailed.
* **Rating** — stars, hearts or thumbs up.
* **Signature** — signed with a mouse or a finger, or the name typed; mailed as an image and kept in Entries.
* **Confirm** — "type your email again", checked against the first.
* **Acceptance, Quiz** — a consent box, and a question bots can't answer.
* **Output, Count** — repeat what someone types ("Thanks, Olga!"), or count the characters left.
* **Hidden** — values sent with the message, such as where the visitor came from.
* **Payment** — Stripe or PayPal, paid inside the form before the message goes.

Any text can show values from the visit, such as "About {page_title}" or {get:product}.

= 🔀 Conditions, Steps and Repeats =

Select some code, right-click and make it a group.

* **Conditions** — show or hide a group by what visitors pick or type.
* **Steps** — one group at a time, with Back, Next and "Step 2 of 3".
* **Repeats** — visitors add rows for several guests or products.
* **Open and close** — a form taken from a date, until a date, or until it has so many entries: places at an event, say.
* **Only once** — an email or a phone number already sent is refused, so each person signs up or votes once.

= ✉️ Mail =

* **Two mails per form** — one to you, an optional copy to the sender.
* **Mail tags** — every field, the page, the visitor and the campaign.
* **Pick who gets it** — a select sends each message to the right address, kept out of the page.
* **When mail fails** — a test mail, the server's error, and Send again.
* **Works with your SMTP plugin** — WP Mail SMTP, FluentSMTP, Post SMTP, Easy WP SMTP, YaySMTP, GoSMTP and SMTP Mailer. Re:Maily sees which one sends your mail, sends from its address and tells you when it isn't set up.

= 🗄️ Entries =

Every message is kept, even when the mail fails.

* **Status, star and notes** — work through messages with your team.
* **Filter, print, export** — by form or status, to CSV.
* **Statistics** — how many saw each form, started it and sent it.

= 🛡️ Spam Protection =

A hidden trap, a time check and a limit per visitor run on every form, without bothering anyone. Add more when you need it:

* Cloudflare Turnstile
* hCaptcha
* Google reCAPTCHA v3
* Yandex SmartCaptcha
* Akismet

= 🤖 With Your Site's AI =

Connect an AI service in Settings → Connectors and turn on what you want: forms written from a sentence, a second look at spam, a summary of each message and a draft reply.

= 🎨 Made for Themes =

* **Templates** — every part of a form can be overridden by your theme.
* **CSS variables** — colors, spacing and corners without touching templates.
* **Popular themes** — Astra, Kadence, GeneratePress, Blocksy, Neve, Hello Elementor, Twenty Twenty-Five and Ipsum out of the box.
* **Hooks** — for every step, and ready forms your theme can ship.

= 🔒 Private =

* **Privacy** — shortened IPs, WordPress's export and erase tools, entries deleted on a schedule.
* **Ready for encrypted keys** — once your WordPress has its Secrets API, payment and captcha keys move there on their own.

= 🚚 Move In and Out =

* **From Contact Form 7** — forms, mails and messages, and the old shortcodes keep working.
* **Between sites** — every form in one file, or one form's code.

= 🧰 Add-ons =

For jobs only some sites have. PDF, Telegram, Slack, Discord and Analytics are free: pay what you want for them, or nothing.

* **Bookings** — free time slots into Google Calendar.
* **Calculator and Coupons** — totals, prices and promo codes.
* **Post Submissions** — each message becomes a post.
* **PDF** — each entry as a PDF, to download or attach to the mail, signature included.
* **Telegram, WhatsApp, Slack, Discord, Google Sheets, Analytics** — messages where you work.
* **Mailchimp, MailerLite, Kit, Brevo** — the people who write to you join your list.
* **More payments** — Square, Authorize.Net, Mercado Pago, YooKassa, Robokassa, Razorpay.
* **Purchase codes** — ThemeForest, Gumroad, Lemon Squeezy, EDD, Paddle and Freemius buyers only.

== Installation ==

1. Install and activate the plugin.
2. Go to Contact Form → Add New and pick a form to start from.
3. Copy its shortcode, or add the Re:Maily Contact Form block, Elementor widget or WPBakery element to a page.

The [documentation](https://vlthemes.me/docs/remaily/) starts with [your first form](https://vlthemes.me/docs/remaily/your-first-form/).

== Frequently Asked Questions ==

= Can I try it first? =

Yes. [Open the demo in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2Fvlthemes%2Fremaily-playground%2Fmain%2Fblueprint.json). It runs in your browser and installs nothing.

= Can I move my Contact Form 7 forms? =

Yes. Settings → Migrate from CF7 brings each form over with its fields, mails, messages and additional settings. Field names stay the same, so mail tags keep working, and your CF7 forms aren't touched. See [From Contact Form 7](https://vlthemes.me/docs/remaily/from-contact-form-7/).

= Can I move my forms to another site? =

Yes. Settings → Export & import downloads every form in one file. For a single form, copy its code from its Advanced tab.

= Is it ready for the GDPR? =

It gives you what a form plugin should: export and erase through WordPress's privacy tools, entries deleted after a set time or not saved at all, shortened IPs, a consent box and a suggested privacy policy text. Your own policy is still up to you.

= Why don't my mails arrive? =

Re:Maily hands mail to WordPress, and many hosts block or bin it. Send a test mail from Settings → Mail to see what the mail server says, and use an SMTP plugin if mail goes missing. WP Mail SMTP, FluentSMTP, Post SMTP and the other SMTP plugins work as they are: forms send through them from the address you set there. The message is in Entries either way, and you can send it again once mail works.

= How do I take payments? =

Paste your Stripe or PayPal keys in Settings → Payments, then add a Payment field from the editor's More menu. Visitors pay inside the form and the message goes once the payment is through. Test keys and PayPal's sandbox work for trying it out. Step by step: [Payment field](https://vlthemes.me/docs/remaily/payment-field/).

= Can visitors choose who gets the mail? =

Yes. Give a Select or Radio field options like "sales@example.com : Sales" and put its tag in the mail's To. Visitors see the names, and the addresses never show in the page.

= How do I style the form? =

Set the --remaily-* CSS variables, override the templates in your-theme/remaily/, or turn the default look off. See [CSS variables](https://vlthemes.me/docs/remaily/css-variables/).

= Where is the source of the editor's script? =

In assets/src/editor, shipped with the plugin and bundled with @wordpress/scripts into assets/build.

== Screenshots ==

1. The form editor: plain HTML with a chip for each field, the field buttons above, ready forms to start from and the form's fields beside it.
2. A form in steps, each step a group, and the More fields: Confirm, Time, Range, Rating, Output, Count and Payment.
3. Preview: the unsaved form in your theme's style, stars and a character count included. Click a field to edit it.
4. The Mail tab: To, From, subject and message, with every tag a click away.
5. The Messages tab: what visitors read after sending or when a field needs fixing.
6. The Advanced tab: the form's look, a page to open after sending, entries, a half-filled form kept, and who may send it.
7. Entries: every message kept, with its status and star, filtered by form, date or status, exported as CSV.
8. Settings → Spam: the hidden checks, your Disallowed Comment Keys and Akismet.
9. Settings → Spam: Cloudflare Turnstile, hCaptcha, Yandex SmartCaptcha and reCAPTCHA v3, on every form or only those that pick them.
10. Settings → Payments: Stripe and PayPal keys.
11. Settings → Export & import: every form in one file, to move to another site.
12. Add-ons: what you can add, such as a calculator, bookings into Google Calendar or Google Sheets.

== Changelog ==

= 1.0.7 =
* New: Themes and plugins can add a Style tab that styles the form: colors, sizes, images, sections and tabs, with selectors as in Elementor.
* New: Style controls for typography, border, box shadow, background, four-side sizes, sliders and icon buttons.
* New: Responsive style values for desktop, tablet and phone, and a device switch in Preview.
* New: Style settings can belong to a form style, and show only when the form uses it.
* Improved: The editor's tabs and Preview stay at the top of the window while you scroll.
* Improved: Style values are saved with the form apart from add-on settings; import keeps the values of tabs a site doesn't have yet, and finds images by file.
* Fix: Keyboard shortcuts work in any keyboard layout and while the focus is in Preview, and the Preview shortcut closes it again.

= 1.0.6 =
* New: Duplicate field button in the field's settings.
* New: A search in the field buttons' More menu.
* New: Delete (⌫ on a Mac) deletes the selected field, with Undo.
* New: The Mail tab offers to add an Email field when the form has none to reply to.
* Tweak: Deleting a field shows Undo, and asks first when the mail, a group's conditions or an Output field use it.
* Tweak: Duplicating a field shows Undo.
* Tweak: Ungrouping shows Undo, which brings the group back with its conditions.
* Tweak: The Contact Form menu shows the count of unread entries, as Comments does, while it is closed.

= 1.0.5 =
* New: To, From, Subject, Additional headers, Message and Form style get a "Reset to default" button when changed.
* New: Accounts add-on on the Add-ons page, free: log in, sign up and lost password forms, and a Password field.
* New: Type { in the form's code to pick a value it can fill in, such as {page_title} or {user_email}.
* Tweak: "Mail 2" is now "Second mail", with a tip on sending it to the visitor.
* Fix: An add-on's window no longer draws a line right under its "Saved." note.

= 1.0.4 =
* New: Open and close in Advanced: a form opens on a date, closes on a date, or closes after so many entries, with a message of its own for each.
* New: "Only once" for Text, Email, Tel, URL, Number and Hidden fields: a value an entry of the form already has is refused.
* New: PDF add-on on the Add-ons page, free: each entry as a PDF to download or attach to the mail.
* New: remaily_mail_attachments and remaily_attachment_tags, for an add-on's own files in a mail's Attachments.
* Fix: Site Health's check of the uploads folder verifies SSL as WordPress does for its own requests.
* Fix: a printed entry shows the entry alone, without other plugins' notices and banners.
* Changed: one database query less on every page of the site, and a smaller default form style.
* Changed: a form's script starts only as the form nears the screen, and is fetched after the page's own images and scripts.
* Changed: statistics of a busy form (over 500 views a day) are sampled, so they take at most about 500 requests a day and stay close to exact.
* Changed: "Only once" checks one index instead of reading every entry, as fast with 100,000 entries as with 10.
* Changed: a form with an entry limit no longer counts its entries on every page view.
* Changed: the form editor loads faster: the CSS and JavaScript tabs' editor comes only when one is opened.
* Changed: with the Ipsum theme, the send button looks like its Button block and fields like its comment and search forms, also in its dark styles.
* New: --remaily-button-font and --remaily-button-border CSS variables.
* New: the forms list shows "Test mode" or "No mail" beside a form that sends nothing or no mail; the editor marks its Advanced tab and its Testing section.
* Changed: the Entries list drops "Published", which every entry is: from the views above the list and from the Date column.
* Fix: no "Keys not encrypted" warning asking to update to WordPress 7.2, which shipped without the Secrets API. Keys still move into it on their own once WordPress has it.

= 1.0.3 =
* New: Signature field, drawn with a mouse or a finger or typed, mailed as signature.png and shown on the entry.
* New: Slack and Discord add-ons on the Add-ons page.
* New: fields copied in the editor take their settings along, so a form pasted on another site keeps its fields.
* Changed: the Telegram, Slack, Discord and Analytics add-ons are free, pay what you want; their cards carry a Free badge, and a Free filter lists them.
* Changed: the Elementor widget is called Contact Form, with the Re:Maily mark in the panel's colors and a Re:Maily badge.
* Changed: Required sits right under Field type in the field's settings.
* Changed: abilities name the capability they need (WordPress 7.2), so AI and MCP clients see what a user may run.
* Changed: a simpler gear in Preview, which keeps its look on themes that style every button.
* Fix: Escape closes the "Describe your form" window when no AI is connected.

= 1.0.2 =
* New: a file field lists the files picked, each with a button to take it out; several files add up as they're picked.
* New: "Drop zone" for file fields, a box visitors drop files on.
* New: "Max files" for file fields that take several.
* New: your own words on a file field's button or drop zone, with {max_size}, {types} and {max_files}.
* New: colored field icons in the editor; the remaily_colored_icons filter brings back the line ones.
* New: an add-on that is installed but not active gets an Activate button on the Add-ons page.
* New: an entry whose mail is sent again says its files can't go with it, as they aren't kept.
* Fix: a browser's autofill no longer gets a message turned down as spam.
* Fix: a slider no longer gets a frame from themes such as Kadence.

= 1.0.1 =
* New: forms in steps, with Back, Next and progress.
* New: Time, Range, Confirm and Rating fields. Star rating is now built in.
* New: ready forms to start from in Add New; themes can add their own.
* New: values from the visit in your text, such as {page_title} or {get:ref}.
* New: entries get a status, a star, notes and Print.
* New: History in the editor, with Restore.
* New: form statistics, a test mail, and sending failed mail again.
* New: works with WP Mail SMTP, FluentSMTP, Post SMTP, Easy WP SMTP, YaySMTP, GoSMTP and SMTP Mailer: Settings → Mail shows the one in use, and forms send from its address.
* New: "Keep what visitors type" for long forms.
* New: the site's AI can check spam, sum up entries and draft replies.
* New: styles for popular themes, and nearly every part of the look as a CSS variable.
* Keys are kept encrypted with WordPress's Secrets API (WordPress 7.2+).
* A lighter front script, and many small fixes in the editor and the form's look.
* Needs WordPress 7.1 or later.

= 1.0.0 =
* First release.
