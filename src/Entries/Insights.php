<?php

namespace VLT\Remaily\Entries;

use VLT\Remaily\Admin\Icons;
use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Api\Rest;
use VLT\Remaily\Core\Ai;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the site's AI (Settings → Connectors) makes of an entry: a one-line summary and a topic
 * (Settings → Entries, made in the background once the entry is saved), and a reply's draft (a button on the entry).
 *
 *     POST remaily/v1/entries/{id}/summary  →  { summary, topic }
 *     POST remaily/v1/entries/{id}/reply    →  { text }
 */
class Insights {
	const HOOK = 'remaily_entry_insight';

	const SUMMARY = '_remaily_summary';

	const TOPIC = '_remaily_topic';

	/**
	 * Init
	 */
	public static function init() {
		add_action( 'remaily_entry_saved', [ __CLASS__, 'schedule' ] );
		add_action( self::HOOK, [ __CLASS__, 'make' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'remaily_entry_view', [ __CLASS__, 'view' ], 5, 1 );
	}

	/**
	 * Whether new entries get a summary
	 *
	 * @return bool
	 */
	public static function on() {
		return !empty( Settings::value( 'entries.ai_summary', false ) ) && Ai::available();
	}

	/**
	 * A new entry: its summary made in the background, so the form isn't kept waiting
	 *
	 * @param int $id Entry ID
	 */
	public static function schedule( $id ) {
		if ( self::on() ) {
			wp_schedule_single_event( time(), self::HOOK, [ (int) $id ] );
		}
	}

	/**
	 * An entry's summary and topic
	 *
	 * @param int $id Entry ID
	 *
	 * @return array [ 'summary', 'topic' ]
	 */
	public static function get( $id ) {
		return [ 'summary' => (string) get_post_meta( $id, self::SUMMARY, true ), 'topic' => (string) get_post_meta( $id, self::TOPIC, true ) ];
	}

	/**
	 * Make an entry's summary and topic
	 *
	 * @param int $id Entry ID
	 *
	 * @return array|\WP_Error [ 'summary', 'topic' ]
	 */
	public static function make( $id ) {
		$text = Ai::entry_text( Entries::data( (int) $id ) );

		if ( '' === $text ) {
			return new \WP_Error( 'remaily_entry_empty', __( 'This entry has no text to summarise.', 'remaily' ), [ 'status' => 400 ] );
		}

		$instruction = 'You read messages sent through the contact form of the website ' . Ai::site() . '. '
			. 'Summarise the message for the team that answers it, in the language of the message. '
			. 'Answer only with JSON: {"summary": "one sentence of at most 25 words", "topic": "two to four words naming what it is about"}.';

		$answer = Ai::ask( $instruction, $text, true );
		$data   = is_wp_error( $answer ) ? null : Ai::json( $answer );

		if ( !$data || empty( $data['summary'] ) ) {
			return new \WP_Error( 'remaily_ai_answer', __( 'The AI didn\'t answer. Try again in a minute.', 'remaily' ), [ 'status' => 502 ] );
		}

		update_post_meta( (int) $id, self::SUMMARY, sanitize_text_field( mb_substr( (string) $data['summary'], 0, 300 ) ) );
		update_post_meta( (int) $id, self::TOPIC, sanitize_text_field( mb_substr( (string) ( $data['topic'] ?? '' ), 0, 60 ) ) );

		return self::get( (int) $id );
	}

	/**
	 * A reply's draft to an entry, in the message's language
	 *
	 * @param int $id Entry ID
	 *
	 * @return string|\WP_Error
	 */
	public static function reply( $id ) {
		$text = Ai::entry_text( Entries::data( (int) $id ) );

		if ( '' === $text ) {
			return new \WP_Error( 'remaily_entry_empty', __( 'This entry has no text to answer.', 'remaily' ), [ 'status' => 400 ] );
		}

		$instruction = 'You help the team of the website ' . Ai::site() . ' answer messages sent through its contact form. '
			. 'Write a reply to the message, in the language of the message: friendly, clear and short, at most 120 words, plain text, no subject line. '
			. 'Greet the sender by name if the message gives one. Never invent prices, dates, policies or facts you were not given: where they are needed, ask one short question or say the team will follow up. '
			. 'Sign it as the team of ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '.';

		/**
		 * What the AI is told when it drafts a reply
		 *
		 * @param string $instruction Instruction
		 * @param int    $id          Entry ID
		 */
		$instruction = (string) apply_filters( 'remaily_ai_reply_instruction', $instruction, (int) $id );
		$answer      = Ai::ask( $instruction, $text, false, 0.5 );

		return is_wp_error( $answer ) ? $answer : sanitize_textarea_field( trim( $answer ) );
	}

	/**
	 * The routes: an entry's summary now, a reply's draft
	 */
	public static function routes() {
		$args = [
			'permission_callback' => static fn( \WP_REST_Request $request ) => Entries::POST_TYPE === get_post_type( (int) $request['id'] ) && current_user_can( 'edit_post', (int) $request['id'] ),
			'args'                => [ 'id' => [ 'type' => 'integer', 'required' => true ] ],
			'methods'             => 'POST',
		];

		register_rest_route( Rest::NS, '/entries/(?P<id>\d+)/summary', [
			'callback' => static function ( \WP_REST_Request $request ) {
				$made = self::make( (int) $request['id'] );

				return is_wp_error( $made ) ? $made : rest_ensure_response( $made );
			},
		] + $args );

		register_rest_route( Rest::NS, '/entries/(?P<id>\d+)/reply', [
			'callback' => static function ( \WP_REST_Request $request ) {
				$text = self::reply( (int) $request['id'] );

				return is_wp_error( $text ) ? $text : rest_ensure_response( [ 'text' => $text ] );
			},
		] + $args );
	}

	/**
	 * On the entry: its summary and topic, and the reply's draft
	 *
	 * @param int $id Entry ID
	 */
	public static function view( $id ) {
		if ( !Ai::available() ) {
			return;
		}

		$insight = self::get( (int) $id );
		$email   = Entries::email( Entries::data( (int) $id ) );
		$config  = [
			'summary' => esc_url_raw( rest_url( Rest::NS . '/entries/' . (int) $id . '/summary' ) ),
			'reply'   => esc_url_raw( rest_url( Rest::NS . '/entries/' . (int) $id . '/reply' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'email'   => $email,
			'subject' => sprintf( 'Re: %s', get_the_title( (int) $id ) ),
			'working' => __( 'The AI is writing…', 'remaily' ),
			'copied'  => __( 'Copied', 'remaily' ),
		];
		?>
		<h3 class="remaily-entry__subtitle"><?php esc_html_e( 'With the site\'s AI', 'remaily' ); ?></h3>
		<div class="remaily-entry__ai" data-remaily-ai="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<p class="remaily-entry__summary" data-remaily-ai-summary<?php echo '' === $insight['summary'] ? ' hidden' : ''; ?>>
				<span class="remaily-entry-flag is-topic" data-remaily-ai-topic<?php echo '' === $insight['topic'] ? ' hidden' : ''; ?>><?php echo esc_html( $insight['topic'] ); ?></span>
				<span data-remaily-ai-text><?php echo esc_html( $insight['summary'] ); ?></span>
			</p>
			<p class="remaily-entry__ai-buttons">
				<button type="button" class="vlt-settings-page__button" data-remaily-ai-do="summary"><?php Icons::the_glyph( 'sparkles' ); ?><?php echo '' === $insight['summary'] ? esc_html__( 'Summarise', 'remaily' ) : esc_html__( 'Summarise again', 'remaily' ); ?></button>
				<button type="button" class="vlt-settings-page__button is-primary" data-remaily-ai-do="reply"><?php Icons::the_glyph( 'reply' ); ?><?php esc_html_e( 'Draft a reply', 'remaily' ); ?></button>
				<span class="remaily-entry__ai-status" data-remaily-ai-status role="status"></span>
			</p>
			<div class="remaily-entry__reply" data-remaily-ai-reply hidden>
				<label class="screen-reader-text" for="remaily-ai-reply-<?php echo (int) $id; ?>"><?php esc_html_e( 'Reply\'s draft', 'remaily' ); ?></label>
				<textarea id="remaily-ai-reply-<?php echo (int) $id; ?>" class="vlt-settings-page__input" rows="8"></textarea>
				<p>
					<button type="button" class="vlt-settings-page__button" data-remaily-ai-copy><?php Icons::the_glyph( 'copy' ); ?><span><?php esc_html_e( 'Copy', 'remaily' ); ?></span></button>
					<?php if ( $email ) : ?>
						<a class="vlt-settings-page__button is-primary" href="#" data-remaily-ai-mail><?php Icons::the_glyph( 'mail' ); ?><?php esc_html_e( 'Reply by email', 'remaily' ); ?></a>
					<?php endif; ?>
				</p>
				<p class="description"><?php esc_html_e( 'A draft: read it, and change what it gets wrong, before you send it.', 'remaily' ); ?></p>
			</div>
		</div>
		<?php
		wp_print_inline_script_tag( self::script() );
	}

	/**
	 * The buttons' script
	 *
	 * @return string
	 */
	private static function script() {
		return <<<'JS'
(() => {
	const box = document.querySelector('[data-remaily-ai]');
	if (!box) return;
	const config = JSON.parse(box.dataset.remailyAi);
	const status = box.querySelector('[data-remaily-ai-status]');
	const draft = box.querySelector('[data-remaily-ai-reply]');
	const area = draft.querySelector('textarea');
	const ask = async (url) => {
		const response = await fetch(url, { method: 'POST', headers: { 'X-WP-Nonce': config.nonce } });
		const reply = await response.json();
		if (!response.ok) throw new Error(reply?.message || response.statusText);
		return reply;
	};
	box.querySelectorAll('[data-remaily-ai-do]').forEach((button) => button.addEventListener('click', async () => {
		button.disabled = true;
		status.textContent = config.working;
		try {
			if ('summary' === button.dataset.remailyAiDo) {
				const made = await ask(config.summary);
				const line = box.querySelector('[data-remaily-ai-summary]');
				const topic = box.querySelector('[data-remaily-ai-topic]');
				box.querySelector('[data-remaily-ai-text]').textContent = made.summary;
				topic.textContent = made.topic;
				topic.hidden = !made.topic;
				line.hidden = false;
			} else {
				area.value = (await ask(config.reply)).text;
				draft.hidden = false;
				area.focus();
			}
			status.textContent = '';
		} catch (error) {
			status.textContent = error.message;
		}
		button.disabled = false;
	}));
	const copy = draft.querySelector('[data-remaily-ai-copy]');
	copy.addEventListener('click', async () => {
		await navigator.clipboard.writeText(area.value);
		copy.querySelector('span').textContent = config.copied;
	});
	draft.querySelector('[data-remaily-ai-mail]')?.addEventListener('click', (event) => {
		event.preventDefault();
		location.href = 'mailto:' + config.email + '?subject=' + encodeURIComponent(config.subject) + '&body=' + encodeURIComponent(area.value);
	});
})();
JS;
	}
}
