<?php

namespace VLT\Remaily\Mail;

use VLT\Remaily\Admin\EntriesList;
use VLT\Remaily\Admin\Icons;
use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Api\Rest;
use VLT\Remaily\Core\Config;
use VLT\Remaily\Core\Health;
use VLT\Remaily\Entries\Entries;
use VLT\Remaily\Forms\Form;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When mail doesn't go: Settings → Mail (how it's doing, and a test mail), and a message's mail sent again
 *
 *     POST remaily/v1/mail/test             { to }  →  { message }
 *     POST remaily/v1/entries/{id}/resend           →  { message }
 *
 * A message whose mail failed keeps its values (RESEND) until its mail goes, so the same mail can be sent again.
 * Its files aren't kept: they're deleted once the form is sent.
 */
class Delivery {
	const FAILED = '_remaily_mail_failed';

	const RESEND = '_remaily_resend';

	// The list's view of messages not sent, and its bulk action
	const VIEW = 'remaily_failed';

	const BULK = 'remaily_resend';

	// Messages one bulk action sends at most: each is a mail of its own
	const MAX = 50;

	/**
	 * Init
	 */
	public static function init() {
		add_action( 'remaily_entry_saved', [ __CLASS__, 'keep' ], 10, 2 );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_filter( 'remaily_settings_tabs', [ __CLASS__, 'tab' ] );
		add_action( 'remaily_entry_actions', [ __CLASS__, 'button' ], 5 );
		add_filter( 'views_edit-' . Entries::POST_TYPE, [ __CLASS__, 'view' ], 20 );
		add_action( 'pre_get_posts', [ __CLASS__, 'query' ] );
		add_filter( 'bulk_actions-edit-' . Entries::POST_TYPE, [ __CLASS__, 'bulk_action' ], 20 );
		add_filter( 'handle_bulk_actions-edit-' . Entries::POST_TYPE, [ __CLASS__, 'bulk' ], 10, 3 );
		add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
	}

	/**
	 * A message whose mail failed keeps what its mail needs
	 *
	 * @param int        $id         Entry ID
	 * @param Submission $submission Submission
	 */
	public static function keep( $id, $submission ) {
		if ( !$submission instanceof Submission || 'failed' !== $submission->status() ) {
			return;
		}

		$posted = $submission->posted();

		// The files are gone once the form is sent
		foreach ( $submission->form()->fields() as $name => $field ) {
			if ( 'file' === $field['type'] && isset( $posted[ $name ] ) ) {
				$posted[ $name ] = [];
			}
		}

		update_post_meta( $id, self::RESEND, wp_slash( wp_json_encode( [ 'v' => $posted, 'hidden' => $submission->hidden_groups() ] ) ) );
	}

	/**
	 * Send a message's mail again
	 *
	 * @param int $id Entry ID
	 *
	 * @return true|\WP_Error
	 */
	public static function resend( $id ) {
		$id   = (int) $id;
		$form = Form::get( (int) wp_get_post_parent_id( $id ) );
		$kept = json_decode( (string) get_post_meta( $id, self::RESEND, true ), true );

		if ( !get_post_meta( $id, self::FAILED, true ) ) {
			return new \WP_Error( 'remaily_resend_sent', __( 'This message\'s mail has already gone.', 'remaily' ), [ 'status' => 400 ] );
		}

		if ( !$form ) {
			return new \WP_Error( 'remaily_resend_form', __( 'The form of this message was deleted, so its mail can\'t be made again.', 'remaily' ), [ 'status' => 400 ] );
		}

		if ( !is_array( $kept ) ) {
			return new \WP_Error( 'remaily_resend_old', __( 'This message came before Re:Maily kept what it needs to send its mail again.', 'remaily' ), [ 'status' => 400 ] );
		}

		$submission = Submission::restore( $form, (array) ( $kept['v'] ?? [] ), (array) ( $kept['hidden'] ?? [] ), [ 'time' => (int) get_post_timestamp( $id ) ] + Entries::meta( $id ) );
		[ $sent, $error ] = self::sending( static fn() => Mailer::send_all( $submission ) );

		Health::log( $sent );

		/**
		 * A message's mail was sent again (from its entry or the Entries list)
		 *
		 * @param int        $id         Entry ID
		 * @param bool       $sent       Whether it went
		 * @param Submission $submission The message, as it was sent
		 */
		do_action( 'remaily_mail_resent', $id, $sent, $submission );

		if ( !$sent ) {
			return new \WP_Error( 'remaily_resend_failed', self::failure( $error ), [ 'status' => 500 ] );
		}

		delete_post_meta( $id, self::FAILED );
		delete_post_meta( $id, self::RESEND );

		return true;
	}

	/**
	 * Send a test mail
	 *
	 * @param string $to Address
	 *
	 * @return true|\WP_Error
	 */
	public static function test( $to ) {
		$to = sanitize_email( (string) $to );

		if ( !is_email( $to ) ) {
			return new \WP_Error( 'remaily_test_to', __( 'Type the address to send the test mail to.', 'remaily' ), [ 'status' => 400 ] );
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = implode( "\n\n", [
			/* translators: %s: site title */
			sprintf( __( 'This is a test mail from Re:Maily on %s.', 'remaily' ), $site ),
			__( 'It came through: your forms\' mail can reach this address. If it landed in spam, an SMTP plugin with your mail service usually fixes that.', 'remaily' ),
			home_url( '/' ),
		] );

		[ $sent, $error ] = self::sending( static fn() => wp_mail( $to, sprintf( '[%s] %s', $site, __( 'Re:Maily test mail', 'remaily' ) ), $body, [ 'From: ' . $site . ' <' . Config::from_address() . '>' ] ) );

		Health::log( $sent );

		return $sent ? true : new \WP_Error( 'remaily_test_failed', self::failure( $error ), [ 'status' => 500 ] );
	}

	/**
	 * Run a send and catch the mail server's error
	 *
	 * @param callable $send Returns whether it went
	 *
	 * @return array [ sent, error ]
	 */
	private static function sending( callable $send ) {
		$error = '';
		$catch = static function ( $failure ) use ( &$error ) {
			$error = is_wp_error( $failure ) ? $failure->get_error_message() : '';
		};

		add_action( 'wp_mail_failed', $catch );
		$sent = (bool) $send();
		remove_action( 'wp_mail_failed', $catch );

		return [ $sent, sanitize_text_field( $error ) ];
	}

	/**
	 * What to say when mail still doesn't go
	 *
	 * @param string $error The mail server's error
	 *
	 * @return string
	 */
	private static function failure( $error ) {
		if ( '' !== $error ) {
			/* translators: %s: the mail server's error */
			return sprintf( __( 'The mail couldn\'t be sent. The mail server said: %s', 'remaily' ), $error );
		}

		$smtp = Smtp::plugin();

		return $smtp && $smtp['ready']
			/* translators: %s: SMTP plugin's name */
			? sprintf( __( 'The mail couldn\'t be sent, and %s gave no reason. Its email log or settings should say why.', 'remaily' ), $smtp['name'] )
			: __( 'The mail couldn\'t be sent. WordPress gave no reason: the server\'s PHP mail may be off. An SMTP plugin with your mail service fixes that.', 'remaily' );
	}

	/**
	 * Routes
	 */
	public static function routes() {
		register_rest_route( Rest::NS, '/mail/test', [
			'methods'             => 'POST',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$done = self::test( (string) $request['to'] );

				/* translators: %s: email address */
				return is_wp_error( $done ) ? $done : rest_ensure_response( [ 'message' => sprintf( __( 'Sent to %s. It should arrive in a minute or two; look in spam too.', 'remaily' ), sanitize_email( (string) $request['to'] ) ) ] );
			},
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			'args'                => [ 'to' => [ 'type' => 'string', 'required' => true ] ],
		] );

		register_rest_route( Rest::NS, '/entries/(?P<id>\d+)/resend', [
			'methods'             => 'POST',
			'callback'            => static function ( \WP_REST_Request $request ) {
				$done = self::resend( (int) $request['id'] );

				if ( is_wp_error( $done ) ) {
					return $done;
				}

				return rest_ensure_response( [ 'message' => self::files( (int) $request['id'] ) ? __( 'Sent, without the attached files: they aren\'t kept after the first try.', 'remaily' ) : __( 'Sent.', 'remaily' ) ] );
			},
			'permission_callback' => static fn( \WP_REST_Request $request ) => Entries::POST_TYPE === get_post_type( (int) $request['id'] ) && current_user_can( 'edit_post', (int) $request['id'] ),
			'args'                => [ 'id' => [ 'type' => 'integer', 'required' => true ] ],
		] );
	}

	/**
	 * How many messages wait for their mail
	 *
	 * @return int
	 */
	public static function waiting() {
		$query = new \WP_Query( [
			'post_type'      => Entries::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => self::FAILED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a flag on few posts
		] );

		return (int) $query->found_posts;
	}

	/**
	 * The Entries list of messages not sent
	 *
	 * @return string
	 */
	public static function list_url() {
		return add_query_arg( self::VIEW, 1, admin_url( EntriesList::LIST_PAGE ) );
	}

	/**
	 * Settings → Mail
	 *
	 * @param array $tabs Tabs
	 *
	 * @return array
	 */
	public static function tab( array $tabs ) {
		return $tabs + [
			'mail' => [
				'label'  => __( 'Mail', 'remaily' ),
				'icon'   => 'mail',
				'render' => [ __CLASS__, 'render' ],
			],
		];
	}

	/**
	 * The tab: how mail is doing, where it goes through, a test mail
	 */
	public static function render() {
		$log     = Health::read();
		$waiting = self::waiting();
		$smtp = Smtp::plugin();
		$set  = $smtp && $smtp['ready'];
		$user = wp_get_current_user();
		$from = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' <' . Config::from_address() . '>';
		?>
		<div class="vlt-settings-page__head">
			<h2><?php esc_html_e( 'Mail', 'remaily' ); ?></h2>
			<a class="vlt-settings-page__docs" href="<?php echo esc_url( trailingslashit( Settings::docs_url() ) . 'troubleshooting/' ); ?>" target="_blank" rel="noopener"><?php Icons::the_glyph( 'info' ); ?><?php esc_html_e( 'Documentation', 'remaily' ); ?></a>
			<p><?php esc_html_e( 'Forms hand their mail to WordPress, which sends it. See that it reaches you, and send again what didn\'t go: every message is in Entries either way.', 'remaily' ); ?></p>
		</div>

		<div class="vlt-settings-page__block remaily-mail">
			<ul class="vlt-settings-page__stats">
				<li class="<?php echo esc_attr( $log['failures'] > 0 ? 'is-bad' : ( $log['sent'] ? 'is-good' : 'is-empty' ) ); ?>">
					<?php /* translators: %s: time since, such as "2 hours" */ ?>
					<strong><?php echo esc_html( $log['sent'] ? sprintf( __( '%s ago', 'remaily' ), human_time_diff( $log['sent'] ) ) : '—' ); ?></strong>
					<span><?php esc_html_e( 'Last mail sent', 'remaily' ); ?></span>
				</li>
				<li class="<?php echo esc_attr( $waiting ? 'is-bad' : 'is-good' ); ?>">
					<strong><?php echo esc_html( number_format_i18n( $waiting ) ); ?></strong>
					<span>
						<?php if ( $waiting ) : ?>
							<a href="<?php echo esc_url( self::list_url() ); ?>"><?php esc_html_e( 'Messages not sent', 'remaily' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Messages not sent', 'remaily' ); ?>
						<?php endif; ?>
					</span>
				</li>
				<li class="<?php echo esc_attr( $set ? 'is-good' : 'is-warn' ); ?>">
					<strong><?php echo esc_html( $smtp ? $smtp['name'] : __( 'PHP mail', 'remaily' ) ); ?></strong>
					<span>
						<?php if ( $smtp && $smtp['url'] && current_user_can( 'manage_options' ) ) : ?>
							<a href="<?php echo esc_url( $smtp['url'] ); ?>"><?php esc_html_e( 'Sent through', 'remaily' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Sent through', 'remaily' ); ?>
						<?php endif; ?>
					</span>
				</li>
			</ul>

			<?php if ( $log['failures'] > 0 && '' !== $log['error'] ) : ?>
				<?php /* translators: %s: the mail server's error */ ?>
				<p class="vlt-settings-page__note is-error is-outside"><?php echo esc_html( sprintf( __( 'The last mail didn\'t go. The mail server said: %s', 'remaily' ), $log['error'] ) ); ?></p>
			<?php endif; ?>

			<?php if ( $waiting ) : ?>
				<p class="vlt-settings-page__note is-warning is-outside">
					<?php esc_html_e( 'Once mail works, open the messages not sent, select them and pick Send mail again.', 'remaily' ); ?>
					<a href="<?php echo esc_url( self::list_url() ); ?>"><?php esc_html_e( 'Show them', 'remaily' ); ?></a>
				</p>
			<?php endif; ?>

			<?php if ( $smtp && !$smtp['ready'] ) : ?>
				<p class="vlt-settings-page__note is-warning is-outside">
					<?php /* translators: %s: SMTP plugin's name */ ?>
					<?php echo esc_html( sprintf( __( '%s is on but not set up yet, so mail still goes through the server\'s PHP mail. Connect your mail service in its settings.', 'remaily' ), $smtp['name'] ) ); ?>
					<?php if ( $smtp['url'] ) : ?>
						<a href="<?php echo esc_url( $smtp['url'] ); ?>"><?php esc_html_e( 'Open its settings', 'remaily' ); ?></a>
					<?php endif; ?>
				</p>
			<?php elseif ( !$smtp ) : ?>
				<p class="vlt-settings-page__note is-outside">
					<?php esc_html_e( 'WordPress sends mail with the server\'s PHP mail, which many hosts block or send to spam. An SMTP plugin with your mail service (Gmail, Outlook, Brevo, Mailgun…) makes it arrive.', 'remaily' ); ?>
					<?php if ( current_user_can( 'install_plugins' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'plugin-install.php?s=smtp&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'Find an SMTP plugin', 'remaily' ); ?></a>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</div>

		<div class="vlt-settings-page__block remaily-mail remaily-mail-test" data-remaily-mail-test="<?php echo esc_attr( (string) wp_json_encode( [ 'url' => esc_url_raw( rest_url( Rest::NS . '/mail/test' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'sending' => __( 'Sending…', 'remaily' ) ] ) ); ?>">
			<div class="vlt-settings-page__block-head">
				<h3><?php esc_html_e( 'Send a test mail', 'remaily' ); ?></h3>
				<?php /* translators: %s: sender, such as "My site <wordpress@example.com>" */ ?>
				<p><?php echo esc_html( sprintf( __( 'From %s, the sender your forms use unless their Mail tab says otherwise.', 'remaily' ), $from ) ); ?></p>
			</div>
			<div class="vlt-settings-page__field">
				<label class="vlt-settings-page__label" for="remaily-mail-test-to"><?php esc_html_e( 'Send it to', 'remaily' ); ?></label>
				<div class="remaily-mail-test__row">
					<input type="email" class="vlt-settings-page__input" id="remaily-mail-test-to" value="<?php echo esc_attr( $user->user_email ); ?>" autocomplete="email">
					<button type="button" class="vlt-settings-page__button is-primary" data-remaily-mail-test-send><?php Icons::the_glyph( 'send' ); ?><?php esc_html_e( 'Send test mail', 'remaily' ); ?></button>
				</div>
			</div>
			<p class="vlt-settings-page__note is-outside" data-remaily-mail-test-result role="status" hidden></p>
		</div>
		<?php
		wp_print_inline_script_tag( self::test_script() );
	}

	/**
	 * The test mail's script
	 *
	 * @return string
	 */
	private static function test_script() {
		return <<<'JS'
(() => {
	const box = document.querySelector('[data-remaily-mail-test]');
	if (!box) return;
	const config = JSON.parse(box.dataset.remailyMailTest);
	const button = box.querySelector('[data-remaily-mail-test-send]');
	const input = box.querySelector('input');
	const result = box.querySelector('[data-remaily-mail-test-result]');
	const show = (text, tone) => {
		result.textContent = text;
		result.className = 'vlt-settings-page__note is-outside' + (tone ? ' is-' + tone : '');
		result.hidden = false;
	};
	const send = async () => {
		button.disabled = true;
		show(config.sending, '');
		try {
			const response = await fetch(config.url, { method: 'POST', headers: { 'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify({ to: input.value }) });
			const reply = await response.json();
			show(reply.message || response.statusText, response.ok ? 'success' : 'error');
		} catch (error) {
			show(error.message, 'error');
		}
		button.disabled = false;
	};
	button.addEventListener('click', send);
	input.addEventListener('keydown', (event) => event.key === 'Enter' && (event.preventDefault(), send()));
})();
JS;
	}

	/**
	 * The names of the files a message came with: they're gone, so its mail goes again without them
	 *
	 * @param int $id Entry ID
	 *
	 * @return string[]
	 */
	public static function files( $id ) {
		$data  = json_decode( (string) get_post_meta( (int) $id, '_remaily_data', true ), true );
		$names = [];

		foreach ( is_array( $data ) ? $data : [] as $item ) {
			if ( 'file' === ( $item['type'] ?? '' ) && '' !== trim( (string) ( $item['value'] ?? '' ) ) ) {
				$names[] = trim( (string) $item['value'] );
			}
		}

		return $names;
	}

	/**
	 * On an entry whose mail failed: Send mail again
	 *
	 * @param int $id Entry ID
	 */
	public static function button( $id ) {
		if ( !get_post_meta( $id, self::FAILED, true ) || !get_post_meta( $id, self::RESEND, true ) || !current_user_can( 'edit_post', $id ) ) {
			return;
		}

		$config = [
			'url'     => esc_url_raw( rest_url( Rest::NS . '/entries/' . (int) $id . '/resend' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'sending' => __( 'Sending…', 'remaily' ),
		];
		?>
		<button type="button" class="vlt-settings-page__button is-primary" data-remaily-resend="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>"><?php Icons::the_glyph( 'mail-forward' ); ?><span><?php esc_html_e( 'Send mail again', 'remaily' ); ?></span></button>
		<?php $files = self::files( $id ); ?>
		<?php if ( $files ) : ?>
			<?php /* translators: %s: file names */ ?>
			<p class="vlt-settings-page__note is-warning is-outside" data-remaily-resend-files><?php echo esc_html( sprintf( __( 'The mail goes again without its files (%s): files are deleted once the form is sent, so they can\'t be attached again.', 'remaily' ), implode( ', ', $files ) ) ); ?></p>
		<?php endif; ?>
		<p class="vlt-settings-page__note is-outside" data-remaily-resend-status role="status" hidden></p>
		<?php
		wp_print_inline_script_tag( <<<'JS'
(() => {
	const button = document.querySelector('[data-remaily-resend]');
	if (!button) return;
	const config = JSON.parse(button.dataset.remailyResend);
	const status = document.querySelector('[data-remaily-resend-status]');
	// Under the head, not in the row of buttons
	const files = document.querySelector('[data-remaily-resend-files]');
	document.querySelector('.remaily-entry__head')?.after(...[files, status].filter(Boolean));
	button.addEventListener('click', async () => {
		button.disabled = true;
		status.className = 'vlt-settings-page__note is-outside';
		status.hidden = false;
		status.textContent = config.sending;
		try {
			const response = await fetch(config.url, { method: 'POST', headers: { 'X-WP-Nonce': config.nonce } });
			const reply = await response.json();
			status.textContent = reply.message || response.statusText;
			status.classList.add(response.ok ? 'is-success' : 'is-error');
			if (response.ok) {
				button.remove();
				files?.remove();
				document.querySelector('.remaily-entry__head .remaily-entry-flag')?.remove();
				return;
			}
		} catch (error) {
			status.textContent = error.message;
			status.classList.add('is-error');
		}
		button.disabled = false;
	});
})();
JS
		);
	}

	/**
	 * Entries: a view of the messages not sent, while there are any
	 *
	 * @param array $views Views
	 *
	 * @return array
	 */
	public static function view( $views ) {
		$waiting = self::waiting();

		if ( $waiting ) {
			$views[ self::VIEW ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( self::list_url() ),
				self::viewing() ? ' class="current" aria-current="page"' : '',
				esc_html__( 'Mail not sent', 'remaily' ),
				esc_html( number_format_i18n( $waiting ) )
			);
		}

		return $views;
	}

	/**
	 * Whether the list shows the messages not sent
	 *
	 * @return bool
	 */
	private static function viewing() {
		return !empty( $_GET[ self::VIEW ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter
	}

	/**
	 * The list of messages not sent
	 *
	 * @param \WP_Query $query Query
	 */
	public static function query( $query ) {
		if ( is_admin() && $query->is_main_query() && Entries::POST_TYPE === $query->get( 'post_type' ) && self::viewing() ) {
			$query->set( 'meta_key', self::FAILED ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a flag on few posts
		}
	}

	/**
	 * Bulk action: Send mail again
	 *
	 * @param array $actions Actions
	 *
	 * @return array
	 */
	public static function bulk_action( $actions ) {
		return $actions + [ self::BULK => __( 'Send mail again', 'remaily' ) ];
	}

	/**
	 * Send the selected messages' mail again (those that failed), then say how it went
	 *
	 * @param string $redirect Where to go back
	 * @param string $action   Action
	 * @param int[]  $ids      Entry IDs
	 *
	 * @return string
	 */
	public static function bulk( $redirect, $action, $ids ) {
		if ( self::BULK !== $action ) {
			return $redirect;
		}

		$sent   = 0;
		$failed = 0;
		$error  = '';

		foreach ( array_slice( array_map( 'intval', (array) $ids ), 0, self::MAX ) as $id ) {
			if ( !get_post_meta( $id, self::FAILED, true ) || !current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$done = self::resend( $id );

			if ( true === $done ) {
				$sent++;
			} else {
				$failed++;
				$error = $done->get_error_message();

				// The mail server is down: the others would fail the same way
				if ( 'remaily_resend_failed' === $done->get_error_code() ) {
					break;
				}
			}
		}

		set_transient( self::BULK . '_' . get_current_user_id(), [ $sent, $failed, $error ], MINUTE_IN_SECONDS );

		return remove_query_arg( self::VIEW, $redirect );
	}

	/**
	 * The bulk action's outcome, once, on the Entries list
	 */
	public static function notice() {
		$key  = self::BULK . '_' . get_current_user_id();
		$done = get_transient( $key );

		if ( !is_array( $done ) ) {
			return;
		}

		delete_transient( $key );

		[ $sent, $failed, $error ] = $done + [ 0, 0, '' ];
		?>
		<?php if ( $sent ) : ?>
			<?php /* translators: %d: number of messages */ ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( _n( 'The mail of %d message was sent.', 'The mail of %d messages was sent.', $sent, 'remaily' ), $sent ) ); ?></p></div>
		<?php endif; ?>
		<?php if ( $failed ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
		<?php elseif ( !$sent ) : ?>
			<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'None of these messages waits for its mail.', 'remaily' ); ?></p></div>
		<?php endif; ?>
		<?php
	}
}
