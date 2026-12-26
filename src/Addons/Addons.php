<?php

namespace VLT\Remaily\Addons;

use VLT\Remaily\Core\Controls;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add-ons: plugins of their own that talk to core through hooks only
 *
 *     add_filter( 'remaily_addons', function ( $addons ) {
 *         $addons['brevo'] = [
 *             'name'     => 'Brevo',
 *             'version'  => '1.0.0',
 *             'premium'  => true,               // a paid add-on: only the word on its card
 *             'docs'     => 'https://…',
 *             'settings' => 'integrations',     // the Settings tab its options are in
 *         ];
 *
 * Its card on the Add-ons page (description, category, tags, icon, color, url) comes from the catalog
 * (AddonsPage::catalog(), remaily_addons_catalog), which shows it before it's installed too. An add-on that isn't
 * in the catalog passes them here: 'description', 'category' (under its name), 'tags', 'icon' (its own logo, never
 * a core icon), 'color' (the logo's background).
 *
 *         return $addons;
 *     } );
 *
 *     // Runs while the add-on is on and ready: the rest goes through core's hooks
 *     add_action( 'remaily_addon_init_brevo', [ Brevo::class, 'init' ] );
 *
 * Its options: a section of a Settings tab through remaily_settings_sections, marked 'addon' => slug (a tab it
 * shares with others, made by whichever comes first), read with the remaily_setting filter. Its tab in the form
 * editor: a Controls tree through remaily_form_tabs, drawn by the editor, its values in config['addons'][id] with
 * the tree's defaults and cleaning:
 *
 *     add_filter( 'remaily_form_tabs', fn( $tabs ) => $tabs + [ 'brevo' => [ 'label' => 'Brevo', 'addon' => 'brevo',
 *         'icon' => '<svg…>', 'fields' => [ … ] ] ] );
 *
 * A control's 'selectors' (as Elementor's) make its value the form's CSS; remaily_style_controls fills a Style tab.
 *
 * (A tab of its own in JavaScript: remaily.tabs with addon: slug.)
 *
 * Core knows nothing of licenses or payments: whatever an add-on needs of its own (a license, an account) it keeps,
 * checks and shows itself, and tells core only what to do with it:
 *
 *     'ready'    => false,             // don't start it yet (on the Add-ons page its window still opens)
 *     'readonly' => 'Why not',         // its options and form tab show this note and can't be changed
 *     'status'   => [ 'Label', 'tone' ], // its state on its card (tones: success, warning, muted, brand)
 *     'panel'    => callable,          // prints its own part at the top of its window, such as its license form
 *
 * Its own forms post to its own handlers and come back with do_action( 'remaily_addon_notice', $slug, $type, $text ).
 *
 * One plugin can add several. Core never needs any of them: an add-on that is gone, off or not ready doesn't start,
 * and its saved values wait for it; read-only ones keep theirs too.
 */
class Addons {
	// The Style tab (remaily_style_controls): its values in a form's config['style'], not with the add-ons'
	const STYLE = 'style';

	// [ slug => [ 'enabled' => bool ] ]
	const OPTION = 'remaily_addons';


	/**
	 * Add-ons
	 *
	 * @var array [ slug => args ]
	 */
	private static $addons = [];

	/**
	 * The form editor's tabs of the add-ons (and of anyone else), built once
	 *
	 * @var array|null [ id => [ label, addon, icon, fields ] ]
	 */
	private static $tabs = null;


	/**
	 * Init: collect the add-ons, start those that run
	 */
	public static function init() {
		foreach ( (array) apply_filters( 'remaily_addons', [] ) as $slug => $args ) {
			$slug = sanitize_key( (string) $slug );

			if ( '' !== $slug && is_array( $args ) ) {
				self::$addons[ $slug ] = self::normalize( $slug, $args );
			}
		}

		foreach ( array_keys( self::$addons ) as $slug ) {
			if ( self::runs( $slug ) ) {
				do_action( "remaily_addon_init_{$slug}" );
			}
		}

		AddonsPage::init();
	}

	/**
	 * An add-on's arguments with their defaults
	 *
	 * @param string $slug Slug
	 * @param array  $args Arguments
	 *
	 * @return array
	 */
	private static function normalize( $slug, array $args ) {
		$args = wp_parse_args( $args, [
			'name'        => $slug,
			'description' => '',
			'version'     => '',
			'premium'     => false,
			'ready'       => true,
			'readonly'    => '',
			'status'      => [],
			'panel'       => null,
			'category'    => '',
			'tags'        => [],
			'icon'        => '',
			// The background of its icon on the Add-ons page, such as #e7f6ef
			'color'       => '',
			'docs'        => '',
			'url'         => '',
			'settings'    => '',
		] );

		$args['premium']  = (bool) $args['premium'];
		$args['ready']    = (bool) $args['ready'];
		$args['readonly'] = (string) $args['readonly'];
		$args['status']   = array_values( (array) $args['status'] );
		$args['panel']    = is_callable( $args['panel'] ) ? $args['panel'] : null;

		return $args;
	}

	/**
	 * Add-ons
	 *
	 * @return array [ slug => args ]
	 */
	public static function all() {
		return self::$addons;
	}

	/**
	 * Whether the add-on is on (an installed one is, until turned off)
	 *
	 * @param string $slug Slug
	 *
	 * @return bool
	 */
	public static function enabled( $slug ) {
		$saved = (array) ( ( (array) get_option( self::OPTION, [] ) )[ $slug ] ?? [] );

		return isset( self::$addons[ $slug ] ) && (bool) ( $saved['enabled'] ?? true );
	}

	/**
	 * Whether the add-on runs: on, and ready by its own word
	 *
	 * @param string $slug Slug
	 *
	 * @return bool
	 */
	public static function runs( $slug ) {
		return self::enabled( $slug ) && self::$addons[ $slug ]['ready'];
	}

	/**
	 * Why its options can't be changed now, by its own word; '' while they can
	 *
	 * @param string $slug Slug
	 *
	 * @return string
	 */
	public static function readonly( $slug ) {
		return (string) ( self::$addons[ $slug ]['readonly'] ?? '' );
	}

	/**
	 * Tabs of the form editor drawn from Controls trees (remaily_form_tabs), of add-ons that run
	 *
	 * @return array [ id => [ 'label', 'addon', 'icon', 'fields' ] ]
	 */
	public static function form_tabs() {
		if ( null === self::$tabs ) {
			self::$tabs = [];

			/**
			 * Controls of the form editor's Style tab, which shows only when there are some. Their values become the
			 * form's CSS through selectors, as Elementor's ({{WRAPPER}} is the form):
			 *
			 *     add_filter( 'remaily_style_controls', fn( $controls ) => $controls + [
			 *         'title_color' => [ 'type' => 'color', 'label' => 'Title color',
			 *             'selectors' => [ '{{WRAPPER}} .vlt-title' => 'color: {{VALUE}};' ] ],
			 *     ] );
			 *
			 * A node with 'styles' => [ 'minimal' ] shows, and prints its CSS, only on forms of that style; a tab of
			 * remaily_form_tabs takes 'styles' too.
			 *
			 * @param array $controls A Controls tree
			 */
			$style = (array) apply_filters( 'remaily_style_controls', [] );

			foreach ( (array) apply_filters( 'remaily_form_tabs', $style ? [ 'style' => [ 'label' => __( 'Style', 'remaily' ), 'fields' => $style ] ] : [] ) as $id => $tab ) {
				$id    = sanitize_key( (string) $id );
				$addon = (string) ( $tab['addon'] ?? '' );

				if ( '' !== $id && !empty( $tab['fields'] ) && ( '' === $addon || self::runs( $addon ) ) ) {
					self::$tabs[ $id ] = [ 'label' => (string) ( $tab['label'] ?? $id ), 'addon' => $addon, 'icon' => (string) ( $tab['icon'] ?? '' ), 'fields' => (array) $tab['fields'] ];

					// Only for forms of these styles (Advanced → Form style)
					if ( isset( $tab['styles'] ) ) {
						self::$tabs[ $id ]['styles'] = array_values( array_map( 'strval', (array) $tab['styles'] ) );
					}
				}
			}
		}

		return self::$tabs;
	}

	/**
	 * Those tabs as a form of a style has them: a tab or node of other styles left out, a tab left empty too
	 *
	 * @param string $style The form's style
	 *
	 * @return array [ id => [ 'label', 'addon', 'icon', 'fields' ] ]
	 */
	public static function form_tabs_for( $style ) {
		$tabs = [];

		foreach ( self::form_tabs() as $id => $tab ) {
			$fields = isset( $tab['styles'] ) && !in_array( (string) $style, $tab['styles'], true ) ? [] : Controls::for_style( $tab['fields'], $style );

			if ( $fields ) {
				$tabs[ $id ] = [ 'fields' => $fields ] + $tab;
			}
		}

		return $tabs;
	}

	/**
	 * Values of those tabs in a new form
	 *
	 * @return array [ id => values ]
	 */
	public static function form_defaults() {
		return array_map( static fn( $tab ) => Controls::defaults( $tab['fields'] ), array_diff_key( self::form_tabs(), [ self::STYLE => true ] ) );
	}

	/**
	 * The images the editor's tabs use, by ID, with their files in uploads: another site finds its copies by them
	 *
	 * @param array $config Settings
	 *
	 * @return array [ id => 2026/12/bg.jpg ]
	 */
	public static function media( array $config ) {
		$media = [];

		foreach ( self::form_tabs() as $id => $tab ) {
			Controls::map_images( $tab['fields'], self::tab_values( $config, $id ), static function ( $image ) use ( &$media ) {
				$file = (string) get_post_meta( $image, '_wp_attached_file', true );

				if ( '' !== $file ) {
					$media[ $image ] = $file;
				}

				return $image;
			} );
		}

		return $media;
	}

	/**
	 * Settings from another site with its images swapped for this site's copies: the same file in uploads, or else one
	 * of the same name (a demo import's media). An image not found is left out, never another one put in its place
	 *
	 * @param array $config Settings
	 * @param array $media  [ id => file ] of the other site (media())
	 *
	 * @return array
	 */
	public static function local_media( array $config, array $media ) {
		if ( !$media ) {
			return $config;
		}

		$find = static function ( $image ) use ( $media ) {
			$file = (string) ( $media[ $image ] ?? '' );

			if ( '' === $file ) {
				return $image;
			}

			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once a form on import
			$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $file ) );

			if ( !$found ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once a form on import
				$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( meta_value = %s OR meta_value LIKE %s ) ORDER BY post_id DESC LIMIT 1", wp_basename( $file ), '%/' . $wpdb->esc_like( wp_basename( $file ) ) ) );
			}

			return $found;
		};

		foreach ( self::form_tabs() as $id => $tab ) {
			$values = Controls::map_images( $tab['fields'], self::tab_values( $config, $id ), $find );

			if ( self::STYLE === $id ) {
				$config['style'] = $values;
			} else {
				$config['addons'][ $id ] = $values;
			}
		}

		return $config;
	}

	/**
	 * Values of the Style tab in a new form
	 *
	 * @return array
	 */
	public static function style_defaults() {
		return isset( self::form_tabs()[ self::STYLE ] ) ? Controls::defaults( self::form_tabs()[ self::STYLE ]['fields'] ) : [];
	}

	/**
	 * A tab's values in a form's settings: the Style tab's in config['style'], an add-on's in config['addons'][id]
	 *
	 * @param array  $config Form settings
	 * @param string $id     Tab
	 *
	 * @return array
	 */
	public static function tab_values( array $config, $id ) {
		// Objects too, as the editor and an export keep them
		$values = self::STYLE === $id ? ( $config['style'] ?? [] ) : ( ( (array) ( $config['addons'] ?? [] ) )[ $id ] ?? [] );

		return json_decode( (string) wp_json_encode( $values ), true ) ?: [];
	}

	/**
	 * Values of those tabs, cleaned by their trees (Config::save() keeps the stored ones of tabs gone or read-only)
	 *
	 * @param array $values [ id => values ]
	 *
	 * @return array
	 */
	public static function form_sanitize( array $values ) {
		$clean = [];

		foreach ( array_diff_key( self::form_tabs(), [ self::STYLE => true ] ) as $id => $tab ) {
			$clean[ $id ] = Controls::sanitize( $tab['fields'], $values[ $id ] ?? [] );
		}

		return $clean;
	}

	/**
	 * Values of the Style tab, cleaned by its tree; [] while there is none (Config::save() keeps the stored ones)
	 *
	 * @param mixed $values Sent values
	 *
	 * @return array
	 */
	public static function style_sanitize( $values ) {
		return isset( self::form_tabs()[ self::STYLE ] ) ? Controls::sanitize( self::form_tabs()[ self::STYLE ]['fields'], json_decode( (string) wp_json_encode( $values ), true ) ?: [] ) : [];
	}

	/**
	 * Those tabs for the editor
	 *
	 * @return array [ { id, label, addon, icon, fields } ]
	 */
	public static function form_tabs_data() {
		$data = [];

		foreach ( self::form_tabs() as $id => $tab ) {
			$data[] = [ 'id' => $id, 'fields' => Controls::export( $tab['fields'] ) ] + $tab;
		}

		return $data;
	}

	/**
	 * Settings sections with each read-only add-on's nodes marked 'readonly' with its note (shown in place of their
	 * controls, saved as they were)
	 *
	 * @param array $fields Tree
	 *
	 * @return array
	 */
	public static function mark_readonly( array $fields ) {
		foreach ( $fields as $key => $node ) {
			if ( !is_array( $node ) ) {
				continue;
			}

			if ( !empty( $node['addon'] ) && '' !== self::readonly( (string) $node['addon'] ) ) {
				$fields[ $key ]['readonly'] = self::readonly( (string) $node['addon'] );
			} elseif ( isset( $node['fields'] ) ) {
				$fields[ $key ]['fields'] = self::mark_readonly( (array) $node['fields'] );
			}
		}

		return $fields;
	}

	/**
	 * Add-ons for the editor: [ slug => [ name, readonly ] ] of those that run, readonly being the note or ''
	 *
	 * @return array
	 */
	public static function editor_data() {
		$data = [];

		foreach ( self::$addons as $slug => $addon ) {
			if ( self::runs( $slug ) ) {
				$data[ $slug ] = [ 'name' => $addon['name'], 'readonly' => self::readonly( $slug ) ];
			}
		}

		return $data;
	}

}
