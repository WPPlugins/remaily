<?php

namespace VLT\Remaily\Entries;

use VLT\Remaily\Admin\EntriesList;
use VLT\Remaily\Admin\Icons;
use VLT\Remaily\Api\Rest;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Working through the entries: a status (New, In progress, Closed), a star, notes for the team. In the Entries list (a
 * Status column with the star, a status filter, a Starred view, bulk actions) and on the entry
 *
 *     POST   remaily/v1/entries/{id}/handle        { status?, starred? }  →  { status, starred }
 *     POST   remaily/v1/entries/{id}/notes         { text }               →  { note }
 *     DELETE remaily/v1/entries/{id}/notes/{note}                         →  { deleted: true }
 */
class Workflow {
	const STATUS = '_remaily_status';
	const STAR   = '_remaily_starred';
	const NOTES  = '_remaily_notes';
	// Bulk actions: set_status_{status}
	const BULK = 'remaily_status_';

	/**
	 * Init
	 */
	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_filter( 'manage_' . Entries::POST_TYPE . '_posts_columns', [ __CLASS__, 'column_head' ], 20 );
		add_action( 'manage_' . Entries::POST_TYPE . '_posts_custom_column', [ __CLASS__, 'column' ], 10, 2 );
		add_action( 'restrict_manage_posts', [ __CLASS__, 'filter' ], 20 );
		add_action( 'pre_get_posts', [ __CLASS__, 'query' ] );
		add_filter( 'views_edit-' . Entries::POST_TYPE, [ __CLASS__, 'view' ], 15 );
		add_filter( 'bulk_actions-edit-' . Entries::POST_TYPE, [ __CLASS__, 'bulk_actions' ], 15 );
		add_filter( 'handle_bulk_actions-edit-' . Entries::POST_TYPE, [ __CLASS__, 'bulk' ], 10, 3 );
		add_action( 'admin_footer-edit.php', [ __CLASS__, 'list_script' ] );
	}

	/**
	 * The statuses, in their order: [ key => label ]
	 *
	 * @return array
	 */
	public static function statuses() {
		/**
		 * An entry's statuses: add one (such as "Waiting for the client") or rename them
		 *
		 * @param array $statuses [ key => label ], the first one for new entries
		 */
		$statuses = (array) apply_filters( 'remaily_entry_statuses', [
			'new'      => __( 'New', 'remaily' ),
			'progress' => __( 'In progress', 'remaily' ),
			'closed'   => __( 'Closed', 'remaily' ),
		] );

		return $statuses ?: [ 'new' => __( 'New', 'remaily' ) ];
	}

	/**
	 * An entry's status: the first one until it is set
	 *
	 * @param int $id Entry ID
	 *
	 * @return string
	 */
	public static function status( $id ) {
		$status = (string) get_post_meta( $id, self::STATUS, true );

		return array_key_exists( $status, self::statuses() ) ? $status : (string) array_key_first( self::statuses() );
	}

	/**
	 * Whether an entry has its star
	 *
	 * @param int $id Entry ID
	 *
	 * @return bool
	 */
	public static function starred( $id ) {
		return (bool) get_post_meta( $id, self::STAR, true );
	}

	/**
	 * An entry's notes, the oldest first: [ { id, author, when, text } ]
	 *
	 * @param int $id Entry ID
	 *
	 * @return array
	 */
	public static function notes( $id ) {
		return array_map( [ __CLASS__, 'shown' ], array_values( array_filter( (array) get_post_meta( $id, self::NOTES, true ), 'is_array' ) ) );
	}

	/**
	 * Routes
	 */
	public static function routes() {
		$can = static fn( \WP_REST_Request $request ) => Entries::POST_TYPE === get_post_type( (int) $request['id'] ) && current_user_can( 'edit_post', (int) $request['id'] );

		register_rest_route( Rest::NS, '/entries/(?P<id>\d+)/handle', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'handle' ],
			'permission_callback' => $can,
		] );

		register_rest_route( Rest::NS, '/entries/(?P<id>\d+)/notes', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'add_note' ],
			'permission_callback' => $can,
			'args'                => [ 'text' => [ 'type' => 'string', 'required' => true ] ],
		] );

		register_rest_route( Rest::NS, '/entries/(?P<id>\d+)/notes/(?P<note>[a-z0-9]+)', [
			'methods'             => 'DELETE',
			'callback'            => [ __CLASS__, 'delete_note' ],
			'permission_callback' => $can,
		] );
	}

	/**
	 * Set the status, the star or both
	 *
	 * @param \WP_REST_Request $request Request
	 *
	 * @return \WP_REST_Response
	 */
	public static function handle( \WP_REST_Request $request ) {
		$id = (int) $request['id'];

		if ( null !== $request['status'] && array_key_exists( (string) $request['status'], self::statuses() ) ) {
			self::set_status( $id, (string) $request['status'] );
		}

		if ( null !== $request['starred'] ) {
			if ( rest_sanitize_boolean( $request['starred'] ) ) {
				update_post_meta( $id, self::STAR, 1 );
			} else {
				delete_post_meta( $id, self::STAR );
			}
		}

		return rest_ensure_response( [ 'status' => self::status( $id ), 'starred' => self::starred( $id ) ] );
	}

	/**
	 * Add a note
	 *
	 * @param \WP_REST_Request $request Request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function add_note( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$text = trim( sanitize_textarea_field( (string) $request['text'] ) );

		if ( '' === $text ) {
			return new \WP_Error( 'remaily_note_empty', __( 'Write the note first.', 'remaily' ), [ 'status' => 400 ] );
		}

		$note  = [ 'id' => strtolower( wp_generate_password( 8, false ) ), 'user' => get_current_user_id(), 'time' => time(), 'text' => $text ];
		$notes = array_values( array_filter( (array) get_post_meta( $id, self::NOTES, true ), 'is_array' ) );

		$notes[] = $note;
		update_post_meta( $id, self::NOTES, $notes );

		/**
		 * A note was added to an entry
		 *
		 * @param int   $id   Entry ID
		 * @param array $note { id, user, time, text }
		 */
		do_action( 'remaily_entry_note', $id, $note );

		return rest_ensure_response( [ 'note' => self::shown( $note ) ] );
	}

	/**
	 * Delete a note: its author's, or anyone's for those who may edit others' posts
	 *
	 * @param \WP_REST_Request $request Request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_note( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$notes = array_values( array_filter( (array) get_post_meta( $id, self::NOTES, true ), 'is_array' ) );
		$kept  = array_values( array_filter( $notes, static fn( $note ) => ( $note['id'] ?? '' ) !== (string) $request['note'] || ( (int) ( $note['user'] ?? 0 ) !== get_current_user_id() && !current_user_can( 'edit_others_posts' ) ) ) );

		if ( count( $kept ) === count( $notes ) ) {
			return new \WP_Error( 'remaily_note_gone', __( 'That note is gone, or isn\'t yours to delete.', 'remaily' ), [ 'status' => 404 ] );
		}

		update_post_meta( $id, self::NOTES, $kept );

		return rest_ensure_response( [ 'deleted' => true ] );
	}

	/**
	 * Set a status
	 *
	 * @param int    $id     Entry ID
	 * @param string $status Status
	 */
	public static function set_status( $id, $status ) {
		$before = self::status( $id );

		update_post_meta( $id, self::STATUS, $status );

		if ( $before !== $status ) {
			/**
			 * An entry's status changed
			 *
			 * @param int    $id     Entry ID
			 * @param string $status The new one
			 * @param string $before The one before
			 */
			do_action( 'remaily_entry_status', $id, $status, $before );
		}
	}

	/**
	 * The entry's status and star, on its screen: beside its date
	 *
	 * @param int $id Entry ID
	 */
	public static function controls( $id ) {
		$config = [
			'url'   => esc_url_raw( rest_url( Rest::NS . '/entries/' . (int) $id . '/handle' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		];
		?>
		<span class="remaily-handle" data-remaily-handle="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<button type="button" class="remaily-star<?php echo self::starred( $id ) ? ' is-on' : ''; ?>" aria-pressed="<?php echo self::starred( $id ) ? 'true' : 'false'; ?>" title="<?php esc_attr_e( 'Star', 'remaily' ); ?>" aria-label="<?php esc_attr_e( 'Star', 'remaily' ); ?>" data-remaily-star><?php Icons::the_glyph( 'star' ); ?></button>
			<label class="screen-reader-text" for="remaily-status-<?php echo (int) $id; ?>"><?php esc_html_e( 'Status', 'remaily' ); ?></label>
			<select id="remaily-status-<?php echo (int) $id; ?>" class="remaily-status is-<?php echo esc_attr( self::status( $id ) ); ?>" data-remaily-status>
				<?php foreach ( self::statuses() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( self::status( $id ), $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</span>
		<?php
	}

	/**
	 * The entry's notes, under its details: each with who and when, and a box to add one
	 *
	 * @param int $id Entry ID
	 */
	public static function notes_box( $id ) {
		$config = [
			'url'     => esc_url_raw( rest_url( Rest::NS . '/entries/' . (int) $id . '/notes' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'confirm' => __( 'Delete this note?', 'remaily' ),
			'delete'  => __( 'Delete note', 'remaily' ),
		];
		?>
		<h3 class="remaily-entry__subtitle"><?php esc_html_e( 'Notes', 'remaily' ); ?></h3>
		<div class="remaily-notes" data-remaily-notes="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<ol class="remaily-notes__list" data-remaily-notes-list>
				<?php foreach ( self::notes( $id ) as $note ) : ?>
					<?php self::note( $note ); ?>
				<?php endforeach; ?>
			</ol>
			<template data-remaily-note-template><?php self::note( [ 'id' => '', 'author' => '', 'when' => '', 'text' => '', 'mine' => true ] ); ?></template>
			<form class="remaily-notes__add" data-remaily-notes-form>
				<label class="screen-reader-text" for="remaily-note-<?php echo (int) $id; ?>"><?php esc_html_e( 'A note', 'remaily' ); ?></label>
				<textarea id="remaily-note-<?php echo (int) $id; ?>" class="vlt-settings-page__input" rows="2" placeholder="<?php esc_attr_e( 'A note for your team: called back, sent the price…', 'remaily' ); ?>" required></textarea>
				<button type="submit" class="vlt-settings-page__button"><?php esc_html_e( 'Add note', 'remaily' ); ?></button>
				<span class="remaily-entry__ai-status" role="status" data-remaily-notes-status></span>
			</form>
		</div>
		<?php
	}

	/**
	 * One note's markup
	 *
	 * @param array $note { id, author, when, text, mine }
	 */
	private static function note( array $note ) {
		?>
		<li class="remaily-notes__item" data-remaily-note="<?php echo esc_attr( $note['id'] ); ?>">
			<p class="remaily-notes__meta"><strong data-remaily-note-author><?php echo esc_html( $note['author'] ); ?></strong> <span data-remaily-note-when><?php echo esc_html( $note['when'] ); ?></span></p>
			<p class="remaily-notes__text" data-remaily-note-text><?php echo nl2br( esc_html( $note['text'] ) ); ?></p>
			<?php if ( !empty( $note['mine'] ) ) : ?>
				<button type="button" class="remaily-notes__delete" aria-label="<?php esc_attr_e( 'Delete note', 'remaily' ); ?>" title="<?php esc_attr_e( 'Delete note', 'remaily' ); ?>" data-remaily-note-delete><?php Icons::the_glyph( 'x' ); ?></button>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * A note as the screen shows it
	 *
	 * @param array $note Stored note
	 *
	 * @return array
	 */
	private static function shown( array $note ) {
		$user = get_userdata( (int) ( $note['user'] ?? 0 ) );
		$time = (int) ( $note['time'] ?? 0 );

		return [
			'id'     => (string) ( $note['id'] ?? '' ),
			'author' => $user ? $user->display_name : __( 'Someone', 'remaily' ),
			'when'   => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ),
			'text'   => (string) ( $note['text'] ?? '' ),
			'mine'   => (int) ( $note['user'] ?? 0 ) === get_current_user_id() || current_user_can( 'edit_others_posts' ),
		];
	}

	/**
	 * The script of the entry's status, star and notes
	 *
	 * @return string
	 */
	public static function script() {
		return <<<'JS'
(() => {
	const send = async (url, nonce, method, data) => {
		const response = await fetch(url, { method, headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: data ? JSON.stringify(data) : undefined });
		const reply = await response.json();
		if (!response.ok) throw new Error(reply?.message || response.statusText);
		return reply;
	};
	document.querySelector('[data-remaily-print]')?.addEventListener('click', () => window.print());
	const handle = document.querySelector('[data-remaily-handle]');
	if (handle) {
		const config = JSON.parse(handle.dataset.remailyHandle);
		const star = handle.querySelector('[data-remaily-star]');
		const status = handle.querySelector('[data-remaily-status]');
		star.addEventListener('click', async () => {
			const on = !star.classList.contains('is-on');
			star.classList.toggle('is-on', on);
			star.setAttribute('aria-pressed', on ? 'true' : 'false');
			try { await send(config.url, config.nonce, 'POST', { starred: on }); } catch { star.classList.toggle('is-on', !on); star.setAttribute('aria-pressed', on ? 'false' : 'true'); }
		});
		status.addEventListener('change', async () => {
			status.className = status.className.replace(/\bis-\S+/g, '').trim() + ' is-' + status.value;
			await send(config.url, config.nonce, 'POST', { status: status.value }).catch(() => {});
		});
	}
	const box = document.querySelector('[data-remaily-notes]');
	if (!box) return;
	const config = JSON.parse(box.dataset.remailyNotes);
	const list = box.querySelector('[data-remaily-notes-list]');
	const form = box.querySelector('[data-remaily-notes-form]');
	const area = form.querySelector('textarea');
	const status = form.querySelector('[data-remaily-notes-status]');
	form.addEventListener('submit', async (e) => {
		e.preventDefault();
		const button = form.querySelector('button');
		button.disabled = true;
		status.textContent = '';
		try {
			const { note } = await send(config.url, config.nonce, 'POST', { text: area.value });
			const item = box.querySelector('[data-remaily-note-template]').content.firstElementChild.cloneNode(true);
			item.dataset.remailyNote = note.id;
			item.querySelector('[data-remaily-note-author]').textContent = note.author;
			item.querySelector('[data-remaily-note-when]').textContent = note.when;
			item.querySelector('[data-remaily-note-text]').innerText = note.text;
			list.append(item);
			area.value = '';
		} catch (error) {
			status.textContent = error.message;
		}
		button.disabled = false;
	});
	area.addEventListener('keydown', (e) => (e.metaKey || e.ctrlKey) && e.key === 'Enter' && form.requestSubmit());
	list.addEventListener('click', async (e) => {
		const button = e.target.closest('[data-remaily-note-delete]');
		if (!button || !window.confirm(config.confirm)) return;
		const item = button.closest('[data-remaily-note]');
		try {
			await send(config.url + '/' + item.dataset.remailyNote, config.nonce, 'DELETE');
			item.remove();
		} catch (error) {
			status.textContent = error.message;
		}
	});
})();
JS;
	}

	/**
	 * The Status column, after the entry's title
	 *
	 * @param array $columns Columns
	 *
	 * @return array
	 */
	public static function column_head( $columns ) {
		$at = array_search( 'title', array_keys( $columns ), true );

		return false === $at ? $columns : array_slice( $columns, 0, $at + 1, true ) + [ 'remaily_status' => __( 'Status', 'remaily' ) ] + array_slice( $columns, $at + 1, null, true );
	}

	/**
	 * The Status cell: the star (a toggle) and the status (a select), both changed in place
	 *
	 * @param string $column  Column
	 * @param int    $post_id Entry ID
	 */
	public static function column( $column, $post_id ) {
		if ( 'remaily_status' !== $column ) {
			return;
		}

		$status = self::status( $post_id );

		printf(
			'<button type="button" class="remaily-star%1$s" aria-pressed="%2$s" aria-label="%3$s" title="%3$s" data-remaily-list-star="%4$d">%5$s</button> ',
			self::starred( $post_id ) ? ' is-on' : '',
			self::starred( $post_id ) ? 'true' : 'false',
			esc_attr__( 'Star', 'remaily' ),
			(int) $post_id,
			wp_kses( Icons::glyph( 'star' ), remaily_allowed_html( Icons::glyph( 'star' ) ) )
		);
		?>
		<label class="screen-reader-text" for="remaily-list-status-<?php echo (int) $post_id; ?>"><?php esc_html_e( 'Status', 'remaily' ); ?></label>
		<select id="remaily-list-status-<?php echo (int) $post_id; ?>" class="remaily-status is-<?php echo esc_attr( $status ); ?>" data-remaily-list-status="<?php echo (int) $post_id; ?>">
			<?php foreach ( self::statuses() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * The status filter beside the form's
	 *
	 * @param string $post_type Post type of the list
	 */
	public static function filter( $post_type ) {
		if ( Entries::POST_TYPE !== $post_type ) {
			return;
		}

		$current = sanitize_key( wp_unslash( $_GET['remaily_status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter
		?>
		<label class="screen-reader-text" for="remaily-entries-status"><?php esc_html_e( 'Filter by status', 'remaily' ); ?></label>
		<select name="remaily_status" id="remaily-entries-status">
			<option value=""><?php esc_html_e( 'All statuses', 'remaily' ); ?></option>
			<?php foreach ( self::statuses() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * The list by status, or the starred ones
	 *
	 * @param \WP_Query $query Query
	 */
	public static function query( $query ) {
		if ( !is_admin() || !$query->is_main_query() || Entries::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters
		$status = sanitize_key( wp_unslash( $_GET['remaily_status'] ?? '' ) );
		$meta   = (array) ( $query->get( 'meta_query' ) ?: [] );

		if ( array_key_exists( $status, self::statuses() ) ) {
			// The first status is also every entry without one yet
			$meta[] = array_key_first( self::statuses() ) === $status
				? [ 'relation' => 'OR', [ 'key' => self::STATUS, 'value' => $status ], [ 'key' => self::STATUS, 'compare' => 'NOT EXISTS' ] ]
				: [ 'key' => self::STATUS, 'value' => $status ];
		}

		if ( !empty( $_GET['remaily_starred'] ) ) {
			$meta[] = [ 'key' => self::STAR, 'compare' => 'EXISTS' ];
		}
		// phpcs:enable

		if ( $meta ) {
			$query->set( 'meta_query', $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a filter the user asks for
		}
	}

	/**
	 * Views: Starred, while some are
	 *
	 * @param array $views Views
	 *
	 * @return array
	 */
	public static function view( $views ) {
		$count = count( get_posts( [ 'post_type' => Entries::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => 500, 'fields' => 'ids', 'meta_key' => self::STAR ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a flag on few posts

		if ( !$count ) {
			return $views;
		}

		$current = !empty( $_GET['remaily_starred'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view is open

		$views['remaily_starred'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( add_query_arg( 'remaily_starred', 1, admin_url( EntriesList::LIST_PAGE ) ) ),
			$current ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Starred', 'remaily' ),
			esc_html( number_format_i18n( $count ) )
		);

		return $views;
	}

	/**
	 * Bulk actions: a status for each picked entry
	 *
	 * @param array $actions Actions
	 *
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		foreach ( self::statuses() as $key => $label ) {
			/* translators: %s: a status, such as Closed */
			$actions[ self::BULK . $key ] = sprintf( __( 'Mark as %s', 'remaily' ), $label );
		}

		return $actions;
	}

	/**
	 * Do a status bulk action
	 *
	 * @param string $redirect Where to go after
	 * @param string $action   Action
	 * @param int[]  $ids      Entries
	 *
	 * @return string
	 */
	public static function bulk( $redirect, $action, $ids ) {
		if ( 0 !== strpos( (string) $action, self::BULK ) ) {
			return $redirect;
		}

		$status = substr( (string) $action, strlen( self::BULK ) );

		if ( !array_key_exists( $status, self::statuses() ) ) {
			return $redirect;
		}

		foreach ( (array) $ids as $id ) {
			if ( current_user_can( 'edit_post', (int) $id ) ) {
				self::set_status( (int) $id, $status );
			}
		}

		return $redirect;
	}

	/**
	 * The list's stars and statuses: a click toggles a star, a pick sets a status
	 */
	public static function list_script() {
		if ( 'edit-' . Entries::POST_TYPE !== ( get_current_screen()->id ?? '' ) ) {
			return;
		}

		$config = [
			'url'   => esc_url_raw( rest_url( Rest::NS . '/entries/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		];

		wp_print_inline_script_tag( 'window.remailyStars = ' . wp_json_encode( $config ) . ';' . <<<'JS'
document.addEventListener('click', async (e) => {
	const star = e.target.closest('[data-remaily-list-star]');
	if (!star) return;
	const on = !star.classList.contains('is-on');
	star.classList.toggle('is-on', on);
	star.setAttribute('aria-pressed', on ? 'true' : 'false');
	const response = await fetch(window.remailyStars.url + star.dataset.remailyListStar + '/handle', { method: 'POST', headers: { 'X-WP-Nonce': window.remailyStars.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify({ starred: on }) }).catch(() => null);
	if (!response?.ok) {
		star.classList.toggle('is-on', !on);
		star.setAttribute('aria-pressed', on ? 'false' : 'true');
	}
});
document.addEventListener('change', async (e) => {
	const select = e.target.closest('[data-remaily-list-status]');
	if (!select) return;
	const before = [...select.classList].find((c) => c.startsWith('is-'));
	select.classList.replace(before, 'is-' + select.value);
	const response = await fetch(window.remailyStars.url + select.dataset.remailyListStatus + '/handle', { method: 'POST', headers: { 'X-WP-Nonce': window.remailyStars.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify({ status: select.value }) }).catch(() => null);
	if (!response?.ok) {
		select.classList.replace('is-' + select.value, before);
		select.value = before.slice(3);
	}
});
JS
		);
	}
}
