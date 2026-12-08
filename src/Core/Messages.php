<?php

namespace VLT\Remaily\Core;

use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Fields\FieldRegistry;
use VLT\Remaily\Forms\Form;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The messages a form shows: the general ones and those of its field types
 *
 * A message is the form's own (its Messages tab), else the site's (Settings → Messages), else the built-in text.
 */
class Messages {
	/**
	 * The messages every form has
	 *
	 * @return array [ key => [ 'label' => string, 'default' => string ] ]
	 */
	public static function general() {
		return [
			'success'   => [ 'label' => __( 'Message sent', 'remaily' ), 'default' => __( 'Thanks, your message has been sent.', 'remaily' ) ],
			'failed'    => [ 'label' => __( 'Message not sent', 'remaily' ), 'default' => __( 'Your message couldn\'t be sent. Please try again later.', 'remaily' ) ],
			'invalid'   => [ 'label' => __( 'Fields need fixing', 'remaily' ), 'default' => __( 'Some fields need a second look. Please check them and try again.', 'remaily' ) ],
			'spam'      => [ 'label' => __( 'Looks like spam', 'remaily' ), 'default' => __( 'Your message couldn\'t be sent. Please try again later.', 'remaily' ) ],
			'required'  => [ 'label' => __( 'Required field left empty', 'remaily' ), 'default' => __( 'Please fill in this field.', 'remaily' ) ],
			'too_long'  => [ 'label' => __( 'Too long', 'remaily' ), 'default' => __( 'This is longer than allowed.', 'remaily' ) ],
			'too_short' => [ 'label' => __( 'Too short', 'remaily' ), 'default' => __( 'This is shorter than needed.', 'remaily' ) ],
		];
	}

	/**
	 * Messages of the form's settings, listed while that setting is on
	 *
	 * @return array [ setting => [ key => [ 'label', 'default' ] ] ]
	 */
	public static function of_settings() {
		return [
			'subscribers_only' => [
				'login_required' => [ 'label' => __( 'Visitor not logged in', 'remaily' ), 'default' => __( 'Please log in to use this form.', 'remaily' ) ],
			],
			'open_from'        => [
				/* translators: keep {date}: when the form opens */
				'form_not_open' => [ 'label' => __( 'Form not open yet', 'remaily' ), 'default' => __( 'This form opens on {date}.', 'remaily' ) ],
			],
			'close_at'         => [
				'form_closed' => [ 'label' => __( 'Form closed', 'remaily' ), 'default' => __( 'This form is closed.', 'remaily' ) ],
			],
			'max_entries'      => [
				'form_full' => [ 'label' => __( 'No places left', 'remaily' ), 'default' => __( 'Sorry, there are no places left.', 'remaily' ) ],
			],
			'keep_draft'       => [
				'draft_restored' => [ 'label' => __( 'What the visitor typed is back', 'remaily' ), 'default' => __( 'We kept what you typed last time.', 'remaily' ) ],
				'draft_clear'    => [ 'label' => __( 'Button to clear it', 'remaily' ), 'default' => __( 'Start over', 'remaily' ) ],
			],
		];
	}

	/**
	 * The title of each setting's messages
	 *
	 * @return array [ setting => title ]
	 */
	public static function setting_titles() {
		return [
			'subscribers_only' => __( 'Logged-in users only', 'remaily' ),
			'open_from'        => __( 'Open and close', 'remaily' ),
			'close_at'         => __( 'Open and close', 'remaily' ),
			'max_entries'      => __( 'Open and close', 'remaily' ),
			'keep_draft'       => __( 'Draft of the form', 'remaily' ),
		];
	}

	/**
	 * Messages of a form with an "Only once" field (Submission\Unique), listed while it has one
	 *
	 * @return array [ key => [ 'label', 'default' ] ]
	 */
	public static function of_unique() {
		return [
			'not_unique' => [ 'label' => __( 'Already sent', 'remaily' ), 'default' => __( 'This has already been sent. Each one is taken once.', 'remaily' ) ],
		];
	}

	/**
	 * Messages of a form in steps, listed while it has one
	 *
	 * @return array [ key => [ 'label', 'default' ] ]
	 */
	public static function of_steps() {
		return [
			'step_next'     => [ 'label' => __( 'Next button', 'remaily' ), 'default' => __( 'Next', 'remaily' ) ],
			'step_back'     => [ 'label' => __( 'Back button', 'remaily' ), 'default' => __( 'Back', 'remaily' ) ],
			/* translators: keep {current} and {total}: the step shown and how many there are */
			'step_progress' => [ 'label' => __( 'Step of steps', 'remaily' ), 'default' => __( 'Step {current} of {total}', 'remaily' ) ],
		];
	}

	/**
	 * Every message: the general ones, then each field type's
	 *
	 * @param string[]|null $types Only these field types (null: all)
	 *
	 * @return array [ key => [ 'label' => string, 'default' => string ] ]
	 */
	public static function all( $types = null ) {
		static $cache = [];

		$key = null === $types ? '*' : implode( ',', $types );

		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$messages = self::general();

		// The settings' and steps' messages are listed for a form only while it uses them (for_form())
		if ( null === $types ) {
			foreach ( self::of_settings() as $setting_messages ) {
				$messages += $setting_messages;
			}

			$messages += self::of_steps() + self::of_unique();
		}

		foreach ( FieldRegistry::all() as $id => $type ) {
			if ( null === $types || in_array( $id, $types, true ) ) {
				$messages += $type->messages();
			}
		}

		$cache[ $key ] = (array) apply_filters( 'remaily_messages', $messages, $types );

		return $cache[ $key ];
	}

	/**
	 * The messages of a form: the general ones and those of the field types it uses
	 *
	 * @param Form $form Form
	 *
	 * @return array [ key => text ]
	 */
	public static function for_form( Form $form ) {
		$types = array_values( array_unique( wp_list_pluck( $form->fields(), 'type' ) ) );
		$saved = (array) $form->config()['messages'];
		$texts = [];

		$keys = array_keys( self::all( $types ) );

		foreach ( self::of_settings() as $setting => $setting_messages ) {
			if ( !empty( $form->config()['settings'][ $setting ] ) ) {
				$keys = array_merge( $keys, array_keys( $setting_messages ) );
			}
		}

		if ( array_filter( array_column( $form->fields(), 'unique' ) ) ) {
			$keys = array_merge( $keys, array_keys( self::of_unique() ) );
		}

		if ( \VLT\Remaily\Front\Steps::of( $form ) ) {
			$keys = array_merge( $keys, array_keys( self::of_steps() ) );
		}

		foreach ( $keys as $key ) {
			$texts[ $key ] = isset( $saved[ $key ] ) && '' !== $saved[ $key ] ? $saved[ $key ] : self::default( $key );
		}

		return $texts;
	}

	/**
	 * One message of a form
	 *
	 * @param Form   $form Form
	 * @param string $key  Key
	 *
	 * @return string
	 */
	public static function get( Form $form, $key ) {
		$saved = (array) $form->config()['messages'];

		return (string) apply_filters( 'remaily_message', $saved[ $key ] ?? self::default( $key ), $key, $form );
	}

	/**
	 * Default text of a message
	 *
	 * @param string $key Key
	 *
	 * @return string
	 */
	public static function default( $key ) {
		$site = self::site();

		return isset( $site[ $key ] ) && '' !== $site[ $key ] ? (string) $site[ $key ] : self::built_in( $key );
	}

	/**
	 * The text a message ships with
	 *
	 * @param string $key Key
	 *
	 * @return string
	 */
	public static function built_in( $key ) {
		return (string) ( self::all()[ $key ]['default'] ?? '' );
	}

	/**
	 * The site's own texts (Settings → Messages), read once
	 *
	 * @return array [ key => text ]
	 */
	private static function site() {
		static $site = null;

		if ( null === $site ) {
			$saved = get_option( Settings::OPTION, [] );
			$site  = is_array( $saved['messages'] ?? null ) ? array_map( 'strval', $saved['messages'] ) : [];
		}

		return $site;
	}

	/**
	 * The fields of Settings → Messages: every message, in groups (general, then each field type's)
	 *
	 * @return array [ 'groups' => [ id => [ 'title' ] ], 'fields' => [ key => field ] ]
	 */
	public static function settings_fields() {
		$groups = [ 'general' => [ 'title' => __( 'Every form', 'remaily' ) ] ];
		$fields = [];
		$seen   = [];
		$add    = static function ( $group, array $messages ) use ( &$fields, &$seen ) {
			foreach ( $messages as $key => $message ) {
				if ( !isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$fields[ $group ][ $key ] = [
						'type'        => 'text',
						'label'       => $message['label'],
						'default'     => $message['default'],
						// Saved empty while it's the built-in text: shown as the text to edit
						'fill'        => true,
					];
				}
			}
		};

		$add( 'general', self::general() );

		foreach ( FieldRegistry::all() as $id => $type ) {
			$own = array_diff_key( $type->messages(), $seen );

			if ( $own ) {
				$groups[ $id ] = [ 'title' => $type->label() ];
				$add( $id, $own );
			}
		}

		$titles = self::setting_titles();

		$groups['steps'] = [ 'title' => __( 'Forms in steps', 'remaily' ) ];
		$add( 'steps', self::of_steps() );

		$groups['unique'] = [ 'title' => __( 'Fields taken only once', 'remaily' ) ];
		$add( 'unique', self::of_unique() );

		// Settings of one title (Open and close) share a section
		$by_title = [];

		foreach ( self::of_settings() as $setting => $messages ) {
			$title = $titles[ $setting ] ?? $setting;
			$group = $by_title[ $title ] ?? ( $by_title[ $title ] = $setting );

			$groups[ $group ] = [ 'title' => $title ];
			$add( $group, $messages );
		}

		// A section of each, the messages' values one level (messages.success)
		$tree = [];

		foreach ( $groups as $group => $head ) {
			// Two to a row: a row keeps no values of its own, its key only lays it out
			$rows = [];

			foreach ( array_chunk( $fields[ $group ] ?? [], 2, true ) as $i => $pair ) {
				$rows[ $group . '_row_' . $i ] = [ 'type' => 'row', 'columns' => 2, 'fields' => $pair ];
			}

			$tree[ $group ] = [ 'type' => 'section', 'nested' => false, 'title' => $head['title'], 'fields' => $rows ];
		}

		return $tree;
	}
}
