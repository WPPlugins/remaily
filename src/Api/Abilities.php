<?php

namespace VLT\Remaily\Api;

use VLT\Remaily\Admin\Admin;
use VLT\Remaily\Core\Config;
use VLT\Remaily\Core\PostType;
use VLT\Remaily\Entries\Entries;
use VLT\Remaily\Entries\Export;
use VLT\Remaily\Entries\Stats;
use VLT\Remaily\Fields\FieldRegistry;
use VLT\Remaily\Forms\Form;
use VLT\Remaily\Forms\Presets;
use VLT\Remaily\Forms\Starter;
use VLT\Remaily\Forms\Template;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abilities for AI assistants (WordPress's Abilities API)
 *
 *     remaily/get-options   field types and their settings, operators, the starter form
 *     remaily/list-forms    forms with their shortcode
 *     remaily/get-form      one form: template and settings
 *     remaily/create-form   a new form, from the starter unless a template is given
 *     remaily/update-form   changes to a form
 *     remaily/list-entries  messages a form received
 *     remaily/get-stats     how often each form was seen, started and sent
 *
 * Settings go through Config::sanitize(); the user's capabilities decide what's allowed.
 */
class Abilities {
	const CATEGORY = 'remaily';

	/**
	 * Init
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', [ __CLASS__, 'category' ] );
		add_action( 'wp_abilities_api_init', [ __CLASS__, 'register' ] );
	}

	/**
	 * The abilities' category
	 */
	public static function category() {
		wp_register_ability_category( self::CATEGORY, [
			'label'       => __( 'Re:Maily', 'remaily' ),
			'description' => __( 'Contact forms made with Re:Maily and the messages they received.', 'remaily' ),
		] );
	}

	/**
	 * Register the abilities
	 */
	public static function register() {
		$can  = static fn() => current_user_can( Admin::CAPABILITY );
		$form = [
			'type'       => 'object',
			'properties' => [
				'id'        => [ 'type' => 'integer' ],
				'title'     => [ 'type' => 'string' ],
				'shortcode' => [ 'type' => 'string' ],
				'edit_url'  => [ 'type' => 'string' ],
				'template'  => [ 'type' => 'string' ],
				'config'    => [ 'type' => 'object' ],
			],
		];
		$template_help = __( 'The form as HTML with a [[name]] token per field and [[group:name]] … [[/group]] around conditional parts. Each token needs a field of that name in config.fields.', 'remaily' );
		$config_help   = __( 'Settings, the shape of remaily/get-form\'s config: fields (by name, each with a type), groups, mail, mail_2, messages, settings. Give only what changes; unknown keys are dropped.', 'remaily' );

		self::add( 'get-options', [
			'label'               => __( 'Get Re:Maily options', 'remaily' ),
			'description'         => __( 'Lists the field types with their settings and defaults, the operators of group conditions, and the starter form, to build valid forms for remaily/create-form.', 'remaily' ),
			'output_schema'       => [ 'type' => 'object' ],
			'execute_callback'    => [ __CLASS__, 'options' ],
			'permission_callback' => $can,
		], true );

		self::add( 'list-forms', [
			'label'               => __( 'List forms', 'remaily' ),
			'description'         => __( 'Lists the contact forms with their shortcode.', 'remaily' ),
			// Optional input: called without any, it lists every form
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [ 'search' => [ 'type' => 'string', 'description' => __( 'Words in the title.', 'remaily' ) ] ],
				'default'    => [],
			],
			'output_schema'       => [ 'type' => 'array', 'items' => $form ],
			'execute_callback'    => [ __CLASS__, 'list_forms' ],
			'permission_callback' => $can,
		], true );

		self::add( 'get-form', [
			'label'               => __( 'Get a form', 'remaily' ),
			'description'         => __( 'Gets one form: its template, fields, mails, messages and settings.', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [ 'id' => [ 'type' => 'integer' ] ],
				'required'   => [ 'id' ],
			],
			'output_schema'       => $form,
			'execute_callback'    => [ __CLASS__, 'get_form' ],
			'permission_callback' => static fn( $input ) => current_user_can( 'edit_post', (int) ( $input['id'] ?? 0 ) ),
		], true );

		self::add( 'create-form', [
			'label'               => __( 'Create a form', 'remaily' ),
			'description'         => __( 'Creates a contact form and returns its shortcode to put on a page. Without a template it starts from the starter form (name, email, subject, message).', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'title'    => [ 'type' => 'string' ],
					'preset'   => [ 'type' => 'string', 'description' => __( 'A ready form to start from: contact, every-field, quote, callback, feedback, or one a theme added. Leave out template and config with it.', 'remaily' ) ],
					'template' => [ 'type' => 'string', 'description' => $template_help ],
					'config'   => [ 'type' => 'object', 'description' => $config_help ],
				],
			],
			'output_schema'       => $form,
			'execute_callback'    => [ __CLASS__, 'create_form' ],
			'permission_callback' => $can,
		] );

		self::add( 'update-form', [
			'label'               => __( 'Update a form', 'remaily' ),
			'description'         => __( 'Changes a form: its title, template, and settings merged into the saved ones (lists are replaced as a whole).', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'id'       => [ 'type' => 'integer' ],
					'title'    => [ 'type' => 'string' ],
					'template' => [ 'type' => 'string', 'description' => $template_help ],
					'config'   => [ 'type' => 'object', 'description' => $config_help ],
				],
				'required'   => [ 'id' ],
			],
			'output_schema'       => $form,
			'execute_callback'    => [ __CLASS__, 'update_form' ],
			'permission_callback' => static fn( $input ) => current_user_can( 'edit_post', (int) ( $input['id'] ?? 0 ) ),
		], false, true );

		self::add( 'list-entries', [
			'label'               => __( 'List entries', 'remaily' ),
			'description'         => __( 'Lists the messages a form received, newest first, with their values.', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'form'   => [ 'type' => 'integer', 'description' => __( 'Form ID; all forms when left out.', 'remaily' ) ],
					'number' => [ 'type' => 'integer', 'default' => 20, 'maximum' => 100 ],
				],
				'default'    => [],
			],
			'output_schema'       => [ 'type' => 'array' ],
			'execute_callback'    => [ __CLASS__, 'list_entries' ],
			'permission_callback' => $can,
		], true );

		self::add( 'get-stats', [
			'label'               => __( 'Get form statistics', 'remaily' ),
			'description'         => __( 'How many times each form was seen, started and sent over the last days, and the share of views that were sent. Visitors who edit forms aren\'t counted.', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'form' => [ 'type' => 'integer', 'description' => __( 'Form ID; all forms when left out.', 'remaily' ) ],
					'days' => [ 'type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => Stats::KEEP ],
				],
				'default'    => [],
			],
			'output_schema'       => [ 'type' => 'array' ],
			'execute_callback'    => [ __CLASS__, 'get_stats' ],
			'permission_callback' => $can,
		], true );

		$entry = [
			'type'       => 'object',
			'properties' => [
				'id'     => [ 'type' => 'integer' ],
				'form'   => [ 'type' => 'integer' ],
				'date'   => [ 'type' => 'string' ],
				'unread' => [ 'type' => 'boolean' ],
				'fields' => [ 'type' => 'object' ],
				'visit'  => [ 'type' => 'object' ],
			],
		];

		self::add( 'get-entry', [
			'label'               => __( 'Get entry', 'remaily' ),
			'description'         => __( 'Gets one message a form received: its values, and the visit it came from (page, date, campaign).', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [ 'id' => [ 'type' => 'integer', 'description' => __( 'Entry ID, as list-entries gives it.', 'remaily' ) ] ],
				'required'   => [ 'id' ],
			],
			'output_schema'       => $entry,
			'execute_callback'    => [ __CLASS__, 'get_entry' ],
			'permission_callback' => $can,
		], true );

		self::add( 'update-entry', [
			'label'               => __( 'Mark entry read or unread', 'remaily' ),
			'description'         => __( 'Marks a message read, or unread again, as in Contact Form → Entries.', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [
					'id'     => [ 'type' => 'integer' ],
					'unread' => [ 'type' => 'boolean', 'description' => __( 'True to mark it unread, false to mark it read.', 'remaily' ) ],
				],
				'required'   => [ 'id', 'unread' ],
			],
			'output_schema'       => $entry,
			'execute_callback'    => [ __CLASS__, 'update_entry' ],
			'permission_callback' => $can,
		], false, true );

		self::add( 'export-entries', [
			'label'               => __( 'Export entries', 'remaily' ),
			'description'         => __( 'The messages of a form, or of every form, as CSV: a column per field, newest first, as the Export button gives them.', 'remaily' ),
			'input_schema'        => [
				'type'       => 'object',
				'properties' => [ 'form' => [ 'type' => 'integer', 'description' => __( 'Form ID; every form when left out.', 'remaily' ) ] ],
				'default'    => [],
			],
			'output_schema'       => [
				'type'       => 'object',
				'properties' => [
					'filename' => [ 'type' => 'string' ],
					'csv'      => [ 'type' => 'string' ],
				],
			],
			'execute_callback'    => [ __CLASS__, 'export_entries' ],
			'permission_callback' => $can,
		], true );
	}

	/**
	 * remaily/get-entry
	 *
	 * @param array $input Input
	 *
	 * @return array|\WP_Error
	 */
	public static function get_entry( $input ) {
		$post = get_post( (int) ( $input['id'] ?? 0 ) );

		if ( !$post || Entries::POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'remaily_no_entry', __( 'There is no such entry.', 'remaily' ), [ 'status' => 404 ] );
		}

		$meta = Entries::meta( $post->ID );

		return [
			'id'     => $post->ID,
			'form'   => (int) $post->post_parent,
			'date'   => get_post_time( 'c', true, $post ),
			'unread' => (bool) get_post_meta( $post->ID, '_remaily_unread', true ),
			'fields' => wp_list_pluck( Entries::data( $post->ID ), 'value' ),
			// What the entry screen shows of the visit, the IP as it was kept (shortened by default)
			'visit'  => array_intersect_key( $meta, array_flip( [ 'url', 'ip', 'user_agent', 'user_id', 'utm' ] ) ),
		];
	}

	/**
	 * remaily/update-entry
	 *
	 * @param array $input Input
	 *
	 * @return array|\WP_Error
	 */
	public static function update_entry( $input ) {
		$found = self::get_entry( $input );

		if ( is_wp_error( $found ) ) {
			return $found;
		}

		empty( $input['unread'] ) ? Entries::mark_read( $found['id'] ) : Entries::mark_unread( $found['id'] );

		return self::get_entry( $input );
	}

	/**
	 * remaily/export-entries
	 *
	 * @param array|null $input Input
	 *
	 * @return array
	 */
	public static function export_entries( $input = null ) {
		$form = (int) ( $input['form'] ?? 0 );

		return [ 'filename' => Export::filename( $form ), 'csv' => Export::csv( $form ) ];
	}

	/**
	 * Register one ability
	 *
	 * @param string $name       Name without the category
	 * @param array  $args       Arguments
	 * @param bool   $readonly   It changes nothing
	 * @param bool   $idempotent Running it again with the same input changes nothing more
	 */
	private static function add( $name, array $args, $readonly = false, $idempotent = false ) {
		// WordPress 7.2 checks it before the permission callback and lists it to clients; 7.1 doesn't know the key
		if ( method_exists( 'WP_Ability', 'get_required_capabilities' ) ) {
			$args['required_capabilities'] = [ Admin::CAPABILITY ];
		}

		wp_register_ability( self::CATEGORY . '/' . $name, $args + [
			'category' => self::CATEGORY,
			'meta'     => [
				'annotations' => [
					'readonly'    => $readonly,
					'destructive' => false,
					'idempotent'  => $readonly || $idempotent,
				],
				'public'      => true,
			],
		] );
	}

	/**
	 * remaily/get-options
	 *
	 * @return array
	 */
	public static function options() {
		$types = [];

		foreach ( FieldRegistry::all() as $id => $type ) {
			$types[ $id ] = [
				'label'    => $type->label(),
				'defaults' => $type->defaults(),
				'settings' => $type->schema(),
			];
		}

		return [
			'field_types' => $types,
			'operators'   => Config::OPERATORS,
			'defaults'    => Config::defaults(),
			'starter'     => Starter::get(),
		];
	}

	/**
	 * remaily/list-forms
	 *
	 * @param array|null $input Input
	 *
	 * @return array
	 */
	public static function list_forms( $input = null ) {
		$posts = get_posts( [
			'post_type'      => PostType::NAME,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			's'              => (string) ( $input['search'] ?? '' ),
		] );

		return array_map( static fn( $post ) => self::form( Form::get( $post->ID ), false ), $posts );
	}

	/**
	 * remaily/get-form
	 *
	 * @param array $input Input
	 *
	 * @return array|\WP_Error
	 */
	public static function get_form( $input ) {
		$form = Form::get( (int) ( $input['id'] ?? 0 ) );

		return $form ? self::form( $form, true ) : self::not_found();
	}

	/**
	 * remaily/create-form
	 *
	 * @param array $input Input
	 *
	 * @return array|\WP_Error
	 */
	public static function create_form( $input ) {
		// A ready form when one is named (Forms\Presets), else the starter
		$id = !empty( $input['preset'] ) ? Presets::create( sanitize_key( (string) $input['preset'] ), sanitize_text_field( (string) ( $input['title'] ?? '' ) ) ) : Starter::create( sanitize_text_field( (string) ( $input['title'] ?? '' ) ) );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return self::update_form( [ 'id' => $id ] + (array) $input );
	}

	/**
	 * remaily/update-form
	 *
	 * @param array $input Input
	 *
	 * @return array|\WP_Error
	 */
	public static function update_form( $input ) {
		$id = (int) ( $input['id'] ?? 0 );

		if ( !Form::get( $id ) ) {
			return self::not_found();
		}

		$post = [ 'ID' => $id ];

		if ( isset( $input['title'] ) ) {
			$post['post_title'] = sanitize_text_field( (string) $input['title'] );
		}

		if ( isset( $input['template'] ) ) {
			$post['post_content'] = Template::lower_names( (string) $input['template'] );
		}

		if ( count( $post ) > 1 ) {
			wp_update_post( wp_slash( $post ) );
		}

		if ( isset( $input['config'] ) && is_array( $input['config'] ) ) {
			Config::save( $id, Config::merge( Config::get( $id ), $input['config'] ) );
		}

		clean_post_cache( $id );
		Form::forget( $id );

		return self::form( Form::get( $id ), true );
	}

	/**
	 * remaily/get-stats
	 *
	 * @param array|null $input Input
	 *
	 * @return array|\WP_Error
	 */
	public static function get_stats( $input = null ) {
		if ( !Stats::on() ) {
			return new \WP_Error( 'remaily_stats_off', __( 'Counting is off in Settings → Entries.', 'remaily' ) );
		}

		$input = (array) $input;
		$days  = min( Stats::KEEP, max( 1, (int) ( $input['days'] ?? 30 ) ) );
		$ids   = !empty( $input['form'] ) ? [ (int) $input['form'] ] : get_posts( [ 'post_type' => PostType::NAME, 'post_status' => 'publish', 'posts_per_page' => 200, 'fields' => 'ids' ] );
		$list  = [];

		foreach ( $ids as $id ) {
			if ( PostType::NAME === get_post_type( $id ) ) {
				$list[] = [ 'form' => (int) $id, 'title' => get_the_title( $id ), 'days' => $days ] + Stats::get( (int) $id, $days );
			}
		}

		return $list;
	}

	/**
	 * remaily/list-entries
	 *
	 * @param array|null $input Input
	 *
	 * @return array
	 */
	public static function list_entries( $input = null ) {
		$posts = get_posts( [
			'post_type'      => Entries::POST_TYPE,
			'post_status'    => 'publish',
			'post_parent'    => (int) ( $input['form'] ?? 0 ) ?: '',
			'posts_per_page' => min( 100, max( 1, (int) ( $input['number'] ?? 20 ) ) ),
		] );

		return array_map( static fn( $post ) => [
			'id'     => $post->ID,
			'form'   => (int) $post->post_parent,
			'date'   => get_post_time( 'c', true, $post ),
			'unread' => (bool) get_post_meta( $post->ID, '_remaily_unread', true ),
			'fields' => wp_list_pluck( Entries::data( $post->ID ), 'value' ),
		], $posts );
	}

	/**
	 * A form as the abilities give it
	 *
	 * @param Form $form        Form
	 * @param bool $with_config With its template and settings
	 *
	 * @return array
	 */
	private static function form( Form $form, $with_config ) {
		$data = [
			'id'        => $form->id(),
			'title'     => $form->title(),
			'shortcode' => $form->shortcode(),
			'edit_url'  => Admin::edit_url( $form->id() ),
		];

		return $with_config ? $data + [ 'template' => $form->template(), 'config' => $form->config() ] : $data;
	}

	/**
	 * No such form
	 *
	 * @return \WP_Error
	 */
	private static function not_found() {
		return new \WP_Error( 'remaily_no_form', __( 'This form doesn\'t exist.', 'remaily' ), [ 'status' => 404 ] );
	}
}
