<?php

namespace VLT\Remaily\Forms;

use VLT\Remaily\Api\Rest;
use VLT\Remaily\Core\Config;
use VLT\Remaily\Core\PostType;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A form's saves, kept as WordPress revisions (markup in the post, settings in its meta: PostType), for the editor's
 * History: each save with when, who and what changed, and Restore
 *
 *     GET  remaily/v1/forms/{id}/revisions               →  { revisions: [ { id, when, author, changes, current } ] }
 *     POST remaily/v1/forms/{id}/revisions/{revision}    →  { restored: true }
 */
class Revisions {
	// On the save a Restore made: when the save put back was made (a timestamp)
	const RESTORED = '_remaily_restored';
	/**
	 * Init
	 */
	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	/**
	 * Routes
	 */
	public static function routes() {
		register_rest_route( Rest::NS, '/forms/(?P<id>\d+)/revisions', [
			'methods'             => 'GET',
			'callback'            => static fn( \WP_REST_Request $request ) => rest_ensure_response( [ 'revisions' => self::all( (int) $request['id'] ) ] ),
			'permission_callback' => [ Rest::class, 'can_edit' ],
		] );

		register_rest_route( Rest::NS, '/forms/(?P<id>\d+)/revisions/(?P<revision>\d+)', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'restore' ],
			'permission_callback' => [ Rest::class, 'can_edit' ],
		] );
	}

	/**
	 * How many saves the editor's History has (it shows once there are two)
	 *
	 * @param int $id Form ID
	 *
	 * @return int
	 */
	public static function count( $id ) {
		return wp_revisions_enabled( get_post( $id ) ) ? count( wp_get_post_revisions( $id, [ 'fields' => 'ids' ] ) ) : 0;
	}

	/**
	 * A form's saves, the latest first
	 *
	 * @param int $id Form ID
	 *
	 * @return array
	 */
	public static function all( $id ) {
		$revisions = array_values( wp_get_post_revisions( $id ) );
		$list      = [];

		foreach ( $revisions as $i => $revision ) {
			$time   = strtotime( $revision->post_modified_gmt . ' UTC' );
			$author = get_userdata( (int) $revision->post_author );

			$list[] = [
				'id'      => $revision->ID,
				/* translators: %s: time since, such as 5 mins */
				'when'    => time() - $time < DAY_IN_SECONDS ? sprintf( __( '%s ago', 'remaily' ), human_time_diff( $time ) ) : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ),
				'date'    => wp_date( 'c', $time ),
				'author'  => $author ? $author->display_name : '',
				'changes' => self::restored( $revision ) ?: self::changes( self::state( $revision ), isset( $revisions[ $i + 1 ] ) ? self::state( $revisions[ $i + 1 ] ) : null ),
				// The latest is the form as it is now
				'current' => 0 === $i,
			];
		}

		return $list;
	}

	/**
	 * Put a save back: the form's markup, title and settings as they were then
	 *
	 * @param \WP_REST_Request $request Request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function restore( \WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		// Taken by reference: a variable, not an expression
		$revision = (int) $request['revision'];
		$revision = wp_get_post_revision( $revision );

		if ( !$revision || (int) $revision->post_parent !== $id ) {
			return new \WP_Error( 'remaily_no_revision', __( 'That save is gone.', 'remaily' ), [ 'status' => 404 ] );
		}

		if ( !wp_restore_post_revision( $revision ) ) {
			return new \WP_Error( 'remaily_restore_failed', __( 'The form couldn\'t go back to that save. Please try again.', 'remaily' ), [ 'status' => 500 ] );
		}

		// Restoring is a save of its own (WordPress keeps it, so the restore can be undone too): it says which it put back
		$latest = wp_get_post_revisions( $id, [ 'numberposts' => 1 ] );

		if ( $latest ) {
			update_metadata( 'post', reset( $latest )->ID, self::RESTORED, strtotime( $revision->post_modified_gmt . ' UTC' ) );
		}

		do_action( 'remaily_saved_form', $id );

		return rest_ensure_response( [ 'restored' => true ] );
	}

	/**
	 * A save a Restore made, in words: "Restored: Nov 19, 12:08"
	 *
	 * @param \WP_Post $revision Revision
	 *
	 * @return string[] Empty for any other save
	 */
	private static function restored( $revision ) {
		$time = (int) get_metadata( 'post', $revision->ID, self::RESTORED, true );

		/* translators: %s: when the save put back was made */
		return $time ? [ sprintf( __( 'Restored: %s', 'remaily' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) ] : [];
	}

	/**
	 * What a save holds
	 *
	 * @param \WP_Post $revision Revision
	 *
	 * @return array
	 */
	private static function state( $revision ) {
		$config = json_decode( (string) get_metadata( 'post', $revision->ID, Config::META, true ), true );

		return [
			'title'    => (string) $revision->post_title,
			'template' => (string) $revision->post_content,
			'config'   => is_array( $config ) ? Config::upgrade( $config ) : null,
		];
	}

	/**
	 * What changed from one save to the next, in a few words: Markup, Added phone, your_name: placeholder, Mail…
	 *
	 * @param array      $now    This save
	 * @param array|null $before The one before (null: the first)
	 *
	 * @return string[]
	 */
	private static function changes( array $now, $before ) {
		if ( null === $before ) {
			return [ __( 'First save', 'remaily' ) ];
		}

		$changes = [];

		if ( $now['title'] !== $before['title'] ) {
			$changes[] = __( 'Title', 'remaily' );
		}

		if ( trim( $now['template'] ) !== trim( $before['template'] ) ) {
			$changes[] = __( 'Markup', 'remaily' );
		}

		// A save from before settings were kept in revisions: its markup and title only
		if ( null !== $now['config'] && null !== $before['config'] ) {
			$fields = (array) ( $now['config']['fields'] ?? [] );
			$old    = (array) ( $before['config']['fields'] ?? [] );

			foreach ( array_diff_key( $fields, $old ) as $name => $field ) {
				/* translators: %s: field name */
				$changes[] = sprintf( __( 'Added %s', 'remaily' ), $name );
			}

			foreach ( array_diff_key( $old, $fields ) as $name => $field ) {
				/* translators: %s: field name */
				$changes[] = sprintf( __( 'Removed %s', 'remaily' ), $name );
			}

			foreach ( array_intersect_key( $fields, $old ) as $name => $field ) {
				$keys = [];

				foreach ( (array) $field + (array) $old[ $name ] as $key => $value ) {
					if ( wp_json_encode( $field[ $key ] ?? null ) !== wp_json_encode( $old[ $name ][ $key ] ?? null ) ) {
						$keys[] = $key;
					}
				}

				if ( $keys ) {
					$changes[] = $name . ': ' . implode( ', ', array_slice( $keys, 0, 2 ) ) . ( count( $keys ) > 2 ? '…' : '' );
				}
			}

			foreach ( [ 'groups' => __( 'Groups', 'remaily' ), 'mail' => __( 'Mail', 'remaily' ), 'mail_2' => __( 'Mail', 'remaily' ), 'messages' => __( 'Messages', 'remaily' ), 'settings' => __( 'Settings', 'remaily' ), 'addons' => __( 'Add-ons', 'remaily' ), 'style' => __( 'Style', 'remaily' ) ] as $key => $label ) {
				if ( wp_json_encode( $now['config'][ $key ] ?? null ) !== wp_json_encode( $before['config'][ $key ] ?? null ) && !in_array( $label, $changes, true ) ) {
					$changes[] = $label;
				}
			}
		}

		return $changes ?: [ __( 'No changes', 'remaily' ) ];
	}
}
