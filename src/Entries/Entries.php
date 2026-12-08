<?php

namespace VLT\Remaily\Entries;

use VLT\Remaily\Admin\Settings;
use VLT\Remaily\Fields\FieldRegistry;
use VLT\Remaily\Forms\Repeater;
use VLT\Remaily\Submission\Conditions;
use VLT\Remaily\Submission\Submission;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entries: a copy of each message, kept in the admin
 *
 * A remaily_entry post per message: post_parent the form, post_content its values as text (searchable),
 * _remaily_data the values by field, _remaily_meta the visit (ip, user agent, page, user), _remaily_unread until
 * opened. Saved even when the mail fails, so no message is lost.
 */
class Entries {
	// A form's entries out of the trash, kept on the form
	const COUNT = '_remaily_entry_count';

	const POST_TYPE = 'remaily_entry';

	const CRON = 'remaily_entries_cleanup';

	/**
	 * The entry saved on this request, for the webhooks
	 *
	 * @var int
	 */
	private static $last = 0;

	/**
	 * Init
	 */
	public static function init() {
		register_post_type( self::POST_TYPE, [
			'labels'          => [
				'name'               => __( 'Entries', 'remaily' ),
				'singular_name'      => __( 'Entry', 'remaily' ),
				'search_items'       => __( 'Search Entries', 'remaily' ),
				'not_found'          => __( 'No entries yet. Messages sent with your forms show up here.', 'remaily' ),
				'not_found_in_trash' => __( 'No entries in the trash.', 'remaily' ),
			],
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => false,
			'show_in_rest'    => false,
			'rewrite'         => false,
			'query_var'       => false,
			// Visitors' messages stay out of Tools → Export, and so out of demo content
			'can_export'      => false,
			'capability_type' => 'page',
			'capabilities'    => [ 'create_posts' => 'do_not_allow' ],
			'map_meta_cap'    => true,
			'supports'        => [ 'title' ],
		] );

		add_action( 'remaily_submitted', [ __CLASS__, 'save' ] );
		add_action( 'transition_post_status', [ __CLASS__, 'recount' ], 10, 3 );
		add_action( 'deleted_post', [ __CLASS__, 'recount_deleted' ], 10, 2 );
		add_action( self::CRON, [ __CLASS__, 'cleanup' ] );
		add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ __CLASS__, 'eraser' ] );
		add_action( 'admin_init', [ __CLASS__, 'privacy_policy' ] );

		if ( !wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * The visitor's IP as Settings → Entries says to keep it: whole, shortened or not at all
	 *
	 * @param string $ip IP address
	 *
	 * @return string
	 */
	public static function stored_ip( $ip ) {
		$keep = Settings::get( 'entries' )['visitor_ip'] ?? 'short';

		if ( '' === $ip || 'none' === $keep ) {
			return '';
		}

		return 'full' === $keep ? $ip : wp_privacy_anonymize_ip( $ip );
	}

	/**
	 * The visitor's browser, unless Settings → Entries says not to keep it
	 *
	 * @param string $agent User agent
	 *
	 * @return string
	 */
	public static function stored_agent( $agent ) {
		return 'none' === ( Settings::get( 'entries' )['visitor_ip'] ?? 'short' ) ? '' : $agent;
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy → Policy Guide)
	 */
	public static function privacy_policy() {
		if ( !function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$paragraphs = [
			__( 'When you send a message with a contact form on this site, we receive what you enter in it, such as your name, email address and message, and any file you attach.', 'remaily' ),
			__( 'The message is emailed to us and may be saved on this site so we can answer it. With it we may keep the page you sent it from, the campaign that brought you to the site (UTM tags), your browser and your IP address, which is usually shortened. Saved messages are deleted after a set time or when you ask us to.', 'remaily' ),
			__( 'To stop spam, the form may check your message with a service such as Akismet, or show a check from Cloudflare Turnstile, hCaptcha or Google reCAPTCHA, which then receive data about your visit under their own privacy policies.', 'remaily' ),
			__( 'The text of your message may also be read by an AI service connected to this site, to check it for spam, sum it up or help us draft our answer. Files, payments and data about your visit are not sent to it.', 'remaily' ),
			__( 'You can ask for a copy of the messages you sent us, or for them to be deleted.', 'remaily' ),
		];

		wp_add_privacy_policy_content( 'Re:Maily', '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Change it to match how your forms are set up: what they ask, where mails go, how long entries are kept and which spam services you use.', 'remaily' ) . '</p><p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>' );
	}

	/**
	 * Save a submission that went through (sent, or its mail failed)
	 *
	 * @param Submission $submission Submission
	 */
	public static function save( Submission $submission ) {
		$form = $submission->form();

		if ( !in_array( $submission->status(), [ 'success', 'failed' ], true ) || $submission->is_demo() || empty( $form->config()['settings']['store_entries'] ) ) {
			return;
		}

		$data = self::collect( $submission );
		$text = implode( "\n", array_map( static fn( $name, $item ) => $name . ': ' . $item['value'], array_keys( $data ), $data ) );

		$id = wp_insert_post( wp_slash( [
			'post_type'    => self::POST_TYPE,
			'post_status'  => 'publish',
			'post_parent'  => $form->id(),
			'post_title'   => self::title( $data ) ?: $form->title(),
			'post_content' => $text,
		] ) );

		if ( !$id || is_wp_error( $id ) ) {
			return;
		}

		update_post_meta( $id, '_remaily_data', wp_slash( wp_json_encode( $data ) ) );
		update_post_meta( $id, '_remaily_meta', wp_slash( wp_json_encode( [
			'ip'         => self::stored_ip( (string) $submission->meta( 'ip' ) ),
			'user_agent' => self::stored_agent( (string) $submission->meta( 'user_agent' ) ),
			'url'        => $submission->meta( 'url' ),
			'post_id'    => $submission->meta( 'post_id' ),
			'user_id'    => $submission->meta( 'user_id' ),
			'utm'        => $submission->meta( 'utm' ),
		] ) ) );
		update_post_meta( $id, '_remaily_unread', 1 );

		self::$last = (int) $id;

		if ( 'failed' === $submission->status() ) {
			update_post_meta( $id, '_remaily_mail_failed', 1 );
		}

		wp_cache_delete( 'unread', 'remaily' );

		do_action( 'remaily_entry_saved', $id, $submission );
	}

	/**
	 * A submission's values as an entry keeps them, by field (the PDF of a mail reads them too)
	 *
	 * @param Submission $submission Submission
	 *
	 * @return array [ name => [ 'type', 'value', 'rows'?, 'image'? ] ]
	 */
	public static function collect( Submission $submission ) {
		static $done = [];

		// Worked out once a submission: its mail's PDF and its entry read the same
		$key = spl_object_id( $submission );

		if ( isset( $done[ $key ] ) ) {
			return $done[ $key ];
		}

		$form   = $submission->form();
		$hidden = Conditions::hidden_fields( $form, $submission->hidden_groups() );
		$data   = [];

		foreach ( $form->fields() as $name => $field ) {
			$type  = FieldRegistry::get( $field['type'] );
			$group = Repeater::of( $form, $name );

			if ( !$type || !$type->submits() || in_array( $name, $hidden, true ) ) {
				continue;
			}

			// A repeated group's fields are kept together as its rows, where its first field was
			if ( $group ) {
				if ( !isset( $data[ $group ] ) ) {
					$rows           = $submission->rows( $group );
					$data[ $group ] = [
						'type'  => 'repeater',
						'value' => Repeater::table( $rows, false ),
						'rows'  => $rows,
					];
				}

				continue;
			}

			$data[ $name ] = [
				'type'  => $field['type'],
				'value' => $submission->text( $name ),
			];

			// A signature drawn: its image, shown on the entry
			if ( 'signature' === $field['type'] && \VLT\Remaily\Fields\Signature::png( $submission->posted( $name ) ) ) {
				$data[ $name ]['image'] = (string) $submission->posted( $name );
			}
		}

		$done[ $key ] = (array) apply_filters( 'remaily_entry_data', $data, $submission );

		return $done[ $key ];
	}

	/**
	 * The entry saved on this request (0 = none)
	 *
	 * @return int
	 */
	public static function last() {
		return self::$last;
	}

	/**
	 * A form's saved entries, oldest first, for an add-on that sends them on (remaily_get_entries())
	 *
	 * @param int $form_id Form ID
	 * @param int $limit   How many at most (0: all)
	 *
	 * @return array [ [ 'id', 'date' (site time, Y-m-d H:i:s), 'url', 'values' => [ name => text ] ] ]
	 */
	public static function of_form( $form_id, $limit = 0 ) {
		$ids = get_posts( [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'post_parent'    => absint( $form_id ),
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'posts_per_page' => $limit ? absint( $limit ) : -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );

		return array_map( static fn( $id ) => [
			'id'     => (int) $id,
			'date'   => (string) get_post_field( 'post_date', $id ),
			'url'    => (string) ( self::meta( $id )['url'] ?? '' ),
			'values' => array_map( static fn( $item ) => (string) ( $item['value'] ?? '' ), self::data( $id ) ),
		], $ids );
	}

	/**
	 * How many entries a form has, out of the trash: kept on the form (its meta is read with it), counted again only
	 * after an entry comes or goes
	 *
	 * @param int $form_id Form ID
	 *
	 * @return int
	 */
	public static function count( $form_id ) {
		$kept = get_post_meta( absint( $form_id ), self::COUNT, true );

		if ( '' !== $kept ) {
			return (int) $kept;
		}

		$query = new \WP_Query( [
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'post_parent'            => absint( $form_id ),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		] );

		update_post_meta( absint( $form_id ), self::COUNT, (int) $query->found_posts );

		return (int) $query->found_posts;
	}

	/**
	 * An entry saved, trashed or back from the trash: its form counts again
	 *
	 * @param string   $new  New status
	 * @param string   $old  Old status
	 * @param \WP_Post $post Post
	 */
	public static function recount( $new, $old, $post ) {
		if ( self::POST_TYPE === $post->post_type && $new !== $old && in_array( 'publish', [ $new, $old ], true ) ) {
			delete_post_meta( (int) $post->post_parent, self::COUNT );
		}
	}

	/**
	 * An entry deleted for good
	 *
	 * @param int      $id   Post ID
	 * @param \WP_Post $post Post
	 */
	public static function recount_deleted( $id, $post ) {
		if ( $post instanceof \WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ) {
			delete_post_meta( (int) $post->post_parent, self::COUNT );
		}
	}

	/**
	 * An entry's values by field
	 *
	 * @param int $id Entry ID
	 *
	 * @return array [ name => [ 'type', 'value' ] ]
	 */
	public static function data( $id ) {
		$data = json_decode( (string) get_post_meta( $id, '_remaily_data', true ), true );

		return is_array( $data ) ? $data : [];
	}

	/**
	 * An entry's visit: ip, user_agent, url, post_id, user_id
	 *
	 * @param int $id Entry ID
	 *
	 * @return array
	 */
	public static function meta( $id ) {
		$meta = json_decode( (string) get_post_meta( $id, '_remaily_meta', true ), true );

		return ( is_array( $meta ) ? $meta : [] ) + [ 'ip' => '', 'user_agent' => '', 'url' => '', 'post_id' => 0, 'user_id' => 0, 'utm' => [] ];
	}

	/**
	 * The first email address among the values
	 *
	 * @param array $data Values
	 *
	 * @return string
	 */
	public static function email( array $data ) {
		foreach ( $data as $item ) {
			if ( 'email' === $item['type'] && is_email( $item['value'] ) ) {
				return $item['value'];
			}
		}

		return '';
	}

	/**
	 * How many entries are unread
	 *
	 * @return int
	 */
	public static function unread() {
		$count = wp_cache_get( 'unread', 'remaily' );

		if ( false === $count ) {
			$query = new \WP_Query( [
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_remaily_unread', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a flag on few posts
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			] );
			$count = (int) $query->found_posts;

			wp_cache_set( 'unread', $count, 'remaily' );
		}

		return (int) $count;
	}

	/**
	 * Mark an entry read
	 *
	 * @param int $id Entry ID
	 */
	public static function mark_read( $id ) {
		if ( delete_post_meta( $id, '_remaily_unread' ) ) {
			wp_cache_delete( 'unread', 'remaily' );
		}
	}

	/**
	 * Mark an entry unread again
	 *
	 * @param int $id Entry ID
	 */
	public static function mark_unread( $id ) {
		update_post_meta( $id, '_remaily_unread', 1 );
		wp_cache_delete( 'unread', 'remaily' );
	}

	/**
	 * Delete entries older than Settings → Entries → Keep entries
	 */
	public static function cleanup() {
		$days = (int) ( Settings::get( 'entries' )['retention'] ?? 0 );

		if ( $days < 1 ) {
			return;
		}

		$old = get_posts( [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'date_query'     => [ [ 'before' => $days . ' days ago' ] ],
		] );

		foreach ( $old as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * Tools → Export Personal Data
	 *
	 * @param array $exporters Exporters
	 *
	 * @return array
	 */
	public static function exporter( array $exporters ) {
		$exporters['remaily'] = [
			'exporter_friendly_name' => __( 'Re:Maily entries', 'remaily' ),
			'callback'               => static function ( $email, $page = 1 ) {
				$items = [];

				foreach ( self::by_email( $email, $page ) as $post ) {
					$values = [];

					foreach ( self::data( $post->ID ) as $name => $item ) {
						$values[] = [ 'name' => $name, 'value' => $item['value'] ];
					}

					$items[] = [
						'group_id'    => 'remaily-entries',
						'group_label' => __( 'Contact form entries', 'remaily' ),
						'item_id'     => 'remaily-entry-' . $post->ID,
						'data'        => $values,
					];
				}

				return [ 'data' => $items, 'done' => count( $items ) < 50 ];
			},
		];

		return $exporters;
	}

	/**
	 * Tools → Erase Personal Data
	 *
	 * @param array $erasers Erasers
	 *
	 * @return array
	 */
	public static function eraser( array $erasers ) {
		$erasers['remaily'] = [
			'eraser_friendly_name' => __( 'Re:Maily entries', 'remaily' ),
			'callback'             => static function ( $email, $page = 1 ) {
				$posts = self::by_email( $email, 1 );

				foreach ( $posts as $post ) {
					wp_delete_post( $post->ID, true );
				}

				return [ 'items_removed' => count( $posts ) > 0, 'items_retained' => false, 'messages' => [], 'done' => count( $posts ) < 50 ];
			},
		];

		return $erasers;
	}

	/**
	 * Entries that hold an email address
	 *
	 * @param string $email Address
	 * @param int    $page  Page of 50
	 *
	 * @return \WP_Post[]
	 */
	private static function by_email( $email, $page ) {
		if ( !is_email( $email ) ) {
			return [];
		}

		return get_posts( [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 50,
			'paged'          => max( 1, (int) $page ),
			's'              => $email,
		] );
	}

	/**
	 * A title from the values: the first line of text that isn't an address
	 *
	 * @param array $data Values
	 *
	 * @return string
	 */
	private static function title( array $data ) {
		foreach ( $data as $item ) {
			if ( in_array( $item['type'], [ 'text', 'textarea' ], true ) && '' !== trim( $item['value'] ) ) {
				return wp_trim_words( $item['value'], 12, '…' );
			}
		}

		return '';
	}
}
