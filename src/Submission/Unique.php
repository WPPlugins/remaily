<?php

namespace VLT\Remaily\Submission;

use VLT\Remaily\Entries\Entries;
use VLT\Remaily\Fields\FieldRegistry;
use VLT\Remaily\Forms\Form;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unique values: a field's "Only once" turned on refuses a value an entry of the form already has, so an email signs
 * up once, a vote counts once. Read from the saved entries, so it needs Save entries; an entry in the trash frees
 * its value.
 *
 * Each entry keeps a key per such value (_remaily_unique_{hash of form, field and value}), so a check is one indexed
 * lookup however many entries there are. A field's older entries get theirs at its first check; an entry saved while
 * the field had it off takes the field out of the form's list (_remaily_unique_indexed), so they're looked at again.
 */
class Unique {
	const KEY = '_remaily_unique_';

	const INDEXED = '_remaily_unique_indexed';

	// Entries keyed at a time, for a field's older ones
	const CHUNK = 500;

	/**
	 * The types that offer it
	 */
	const TYPES = [ 'text', 'email', 'tel', 'url', 'number', 'hidden' ];

	/**
	 * Init
	 */
	public static function init() {
		add_filter( 'remaily_field_defaults', [ __CLASS__, 'defaults' ], 10, 2 );
		add_filter( 'remaily_field_schema', [ __CLASS__, 'schema' ], 10, 2 );
		add_action( 'remaily_entry_saved', [ __CLASS__, 'index_entry' ], 10, 2 );
	}

	/**
	 * The setting, off
	 *
	 * @param array  $defaults Defaults
	 * @param string $type     Type
	 *
	 * @return array
	 */
	public static function defaults( array $defaults, $type ) {
		return in_array( $type, self::TYPES, true ) ? $defaults + [ 'unique' => false ] : $defaults;
	}

	/**
	 * Its toggle in the sidebar, last
	 *
	 * @param array  $schema Controls
	 * @param string $type   Type
	 *
	 * @return array
	 */
	public static function schema( array $schema, $type ) {
		if ( !in_array( $type, self::TYPES, true ) ) {
			return $schema;
		}

		return $schema + [
			'unique' => [
				'type'  => 'toggle',
				'label' => __( 'Only once', 'remaily' ),
				'help'  => 'hidden' === $type
					? __( 'A value an entry of this form already has is refused: with a default of {user_id}, one entry per user. Needs Save entries; an entry in the trash frees it.', 'remaily' )
					: __( 'A value an entry of this form already has is refused, so each email signs up once, say. Needs Save entries; an entry in the trash frees it.', 'remaily' ),
			],
		];
	}

	/**
	 * The message key when the value is taken, '' when it isn't
	 *
	 * @param mixed $value Clean value
	 * @param array $field Field, with 'name'
	 * @param Form  $form  Form
	 *
	 * @return string
	 */
	public static function check( $value, array $field, Form $form ) {
		// A repeated field's rows, and values not kept, are not compared
		if ( empty( $field['unique'] ) || false !== strpos( $field['name'], '[' ) || empty( $form->config()['settings']['store_entries'] ) ) {
			return '';
		}

		$type = FieldRegistry::get( $field['type'] );
		$text = $type ? trim( $type->mail_value( $value, $field ) ) : '';

		return '' !== $text && self::taken( $form->id(), $field['name'], $text ) ? 'not_unique' : '';
	}

	/**
	 * Whether an entry of the form has this value in the field, letter case aside
	 *
	 * @param int    $form_id Form ID
	 * @param string $name    Field name
	 * @param string $text    Value
	 *
	 * @return bool
	 */
	public static function taken( $form_id, $name, $text ) {
		global $wpdb;

		self::index_field( (int) $form_id, (string) $name );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an indexed key lookup WP_Query would wrap in more, fresh each time
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish' AND p.post_parent = %d LIMIT 1", self::key( $form_id, $name, $text ), Entries::POST_TYPE, absint( $form_id ) ) );
	}

	/**
	 * A value's key
	 *
	 * @param int    $form_id Form ID
	 * @param string $name    Field name
	 * @param string $text    Value
	 *
	 * @return string
	 */
	public static function key( $form_id, $name, $text ) {
		return self::KEY . substr( md5( (int) $form_id . '|' . $name . '|' . mb_strtolower( trim( (string) $text ) ) ), 0, 20 );
	}

	/**
	 * A new entry's keys, for the fields that have it on; the others leave the form's list
	 *
	 * @param int        $id         Entry ID
	 * @param Submission $submission Submission
	 */
	public static function index_entry( $id, $submission ) {
		$form    = $submission->form();
		$indexed = self::indexed( $form->id() );
		$left    = $indexed;

		foreach ( $form->fields() as $name => $field ) {
			if ( !in_array( $field['type'], self::TYPES, true ) || false !== strpos( $name, '[' ) ) {
				continue;
			}

			if ( !empty( $field['unique'] ) ) {
				self::add_key( (int) $id, $form->id(), $name, Entries::data( (int) $id )[ $name ]['value'] ?? '' );
			} else {
				$left = array_values( array_diff( $left, [ $name ] ) );
			}
		}

		if ( $left !== $indexed ) {
			update_post_meta( $form->id(), self::INDEXED, $left );
		}
	}

	/**
	 * Key a field's older entries once, trash included (it may come back)
	 *
	 * @param int    $form_id Form ID
	 * @param string $name    Field name
	 */
	private static function index_field( $form_id, $name ) {
		$indexed = self::indexed( $form_id );

		if ( in_array( $name, $indexed, true ) ) {
			return;
		}

		$page = 1;

		do {
			$ids = get_posts( [
				'post_type'        => Entries::POST_TYPE,
				'post_status'      => [ 'publish', 'trash' ],
				'post_parent'      => $form_id,
				'fields'           => 'ids',
				'posts_per_page'   => self::CHUNK,
				'paged'            => $page++,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
			] );

			update_postmeta_cache( $ids );

			foreach ( $ids as $id ) {
				self::add_key( (int) $id, $form_id, $name, Entries::data( (int) $id )[ $name ]['value'] ?? '' );
			}
		} while ( count( $ids ) === self::CHUNK );

		$indexed[] = $name;

		update_post_meta( $form_id, self::INDEXED, $indexed );
	}

	/**
	 * Add a value's key to an entry, once
	 *
	 * @param int    $id      Entry ID
	 * @param int    $form_id Form ID
	 * @param string $name    Field name
	 * @param mixed  $value   Value
	 */
	private static function add_key( $id, $form_id, $name, $value ) {
		$text = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( '' !== $text ) {
			add_post_meta( $id, self::key( $form_id, $name, $text ), 1, true );
		}
	}

	/**
	 * The form's fields whose entries are keyed
	 *
	 * @param int $form_id Form ID
	 *
	 * @return array
	 */
	private static function indexed( $form_id ) {
		$names = get_post_meta( $form_id, self::INDEXED, true );

		return is_array( $names ) ? array_values( array_filter( $names, static fn( $name ) => is_string( $name ) && '' !== $name ) ) : [];
	}
}
