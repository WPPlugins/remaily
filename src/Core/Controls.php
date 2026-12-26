<?php

namespace VLT\Remaily\Core;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controls: one way to describe settings, whatever shows them (Settings, a form's tabs, an add-on's panel)
 *
 * A tree of fields by key. Containers lay them out:
 *
 *     'turnstile' => [ 'type' => 'section', 'title' => 'Cloudflare Turnstile', 'description' => '…', 'icon' => '<svg…>',
 *                      'status' => [ 'Connected', 'success' ], 'fields' => [ … ] ],   // values in turnstile.*
 *                      // 'status_callback' => fn() => [ … ]: the status worked out when shown
 *                      // 'addon' => 'brevo': an add-on's; while it's read-only its note shows in place of its fields
 *                      // 'layout' => 'card': a card of its own (a service), side by side with the next ones
 *     'general'   => [ 'type' => 'section', 'nested' => false, 'fields' => [ … ] ],  // values stay one level up
 *     'keys'      => [ 'type' => 'row', 'columns' => 2, 'fields' => [ … ] ],        // side by side (as many columns as fields by default), no level of its own
 *     'states'    => [ 'type' => 'tabs', 'fields' => [                                // tabs, one shown at a time (Normal, Hover)
 *                         'normal' => [ 'type' => 'tab', 'title' => 'Normal', 'fields' => [ … ] ],
 *                         'hover'  => [ 'type' => 'tab', 'title' => 'Hover', 'fields' => [ … ] ] ] ],  // no level of their own
 *     'line'      => [ 'type' => 'divider' ],
 *     'note'      => [ 'type' => 'notice', 'text' => '…', 'tone' => 'info' ],     // info, success, warning, danger
 *     'past'      => [ 'type' => 'action', 'button' => 'Send them now', 'route' => 'my/v1/send' ],  // a form's tab: POST { form }
 *
 * Controls: toggle, select, checkboxes (several of its options), map (pairs: a name typed or picked from
 * 'key_source', and an option of its own options and source: [ [ 'key' => 'FIRSTNAME', 'value' => 'your_name' ] ]), number, unit (a CSS length: 'units' => [ 'px', 'rem' ]),
 * text, textarea (one entry per line; 'paragraphs' => true keeps empty lines, for a text), secret (shown masked, kept
 * while left as is), slug, image (an attachment ID), color. Each takes label, help, placeholder, default, and:
 *
 * - condition: shown, and saved and printed, only while all of them hold:
 *       [ [ 'control' => 'enabled', 'operator' => '==', 'value' => true ] ]
 *   A name alone is a control of the same level, a dotted one (spam.turnstile.use) a path from the top. Operators:
 *   ==, !=, in, not in, empty, not empty, >, <, >=, <=. [ 'enabled' => true ] is short for ==.
 * - sanitize_callback: ( $value, $field ) → the value kept, after the type's own cleaning.
 * - tags (textarea, in a form's tab): the form's fields and everyday tags ([_all_fields], [_form_title]…) to click in.
 * - as (select): 'checkbox' for two options, ticked for 'checked' and the other one when not; 'radio' for a few, one a
 *   line, or side by side with 'inline' => true. In the form editor two or three short options are radios without it.
 *   The values stay the options' keys.
 * - source (select, checkboxes; the form editor): options found there, after the fixed ones:
 *       [ 'fields' => [ 'email' ] ]                              the form's fields of these types, by name ('*': all)
 *       [ 'route' => 'my-addon/v1/lists', 'key' => 'lists' ]     a GET of the add-on's REST route: [ { value, label } ]
 *   Such a value is kept as text (a field name, an ID): its sanitize_callback says more.
 * - output: CSS from the value, [ [ 'selector' => 'h3' ( '' = the scope, '&.x' = the scope with a class ),
 *   'property' => 'color', 'mask' => '$' ] ] (Controls::css()).
 * - selectors: the same as Elementor's, rules with the value in them; {{WRAPPER}} is the scope (a form's wrapper,
 *   or .remaily in Settings), a selector without it goes inside the scope:
 *       'selectors' => [ '{{WRAPPER}} .vlt-title' => 'color: {{VALUE}};', '{{WRAPPER}}:hover' => 'border-color: {{VALUE}};' ]
 *   unit and slider give {{SIZE}} and {{UNIT}} too, dimensions {{TOP}}, {{RIGHT}}, {{BOTTOM}} and {{LEFT}}.
 * - styles (a form's tab, or any node of its tree): only for forms of these styles, [ 'minimal' ]; shown when the
 *   form's style in Advanced is one of them, its CSS printed only then.
 * - responsive (a control with selectors): a value for tablets and phones too, kept as key_tablet and key_mobile and
 *   printed in @media under Controls::breakpoints() (remaily_style_breakpoints).
 *
 * The form editor has style controls too (not on the Settings page):
 *
 *     'size'    => [ 'type' => 'slider', 'units' => [ 'px', 'em' ], 'min' => 0, 'max' => 100 ],      // a range and its box
 *     'padding' => [ 'type' => 'dimensions', 'units' => [ 'px', 'em', '%' ] ],                      // four sides, linked
 *     'align'   => [ 'type' => 'choose', 'options' => [ 'left' => [ 'title' => 'Left', 'icon' => 'editor-alignleft' ] ] ],
 *     'font'    => [ 'type' => 'typography', 'selector' => '{{WRAPPER}} label', 'exclude' => [ 'decoration' ] ],
 *
 * choose: buttons of Dashicons (a click on the chosen one clears it). Groups print their own properties under their
 * one selector: typography (family, size, weight, transform, style, decoration, line height, letter spacing), border
 * (style, width, color; 'radius' => true adds the radius), box-shadow, background (a color, a gradient or an image).
 *
 * The same rules run in the browser (admin-settings.js, the editor's controls).
 */
class Controls {
	const CONTAINERS = [ 'section', 'row', 'tabs', 'tab', 'divider', 'notice', 'action' ];

	// Containers with controls inside
	const GROUPS = [ 'section', 'row', 'tabs', 'tab' ];

	const TYPES = [ 'toggle', 'select', 'checkboxes', 'map', 'number', 'unit', 'text', 'textarea', 'secret', 'slug', 'image', 'color', 'slider', 'dimensions', 'choose', 'typography', 'border', 'box-shadow', 'background' ];

	// Controls that are a set of others (parts()), their value an array of the parts' values
	const COMPOSITES = [ 'typography', 'border', 'box-shadow', 'background' ];

	const SIDES = [ 'top', 'right', 'bottom', 'left' ];

	const OPERATORS = [ '==', '!=', 'in', 'not in', 'empty', 'not empty', '>', '<', '>=', '<=' ];

	const UNITS = [ 'px', '%', 'em', 'rem', 'vw', 'vh' ];

	/**
	 * Values of a tree's controls, as they nest
	 *
	 * @param array $fields Tree
	 *
	 * @return array
	 */
	public static function defaults( array $fields ) {
		$values = [];

		foreach ( $fields as $key => $node ) {
			$type = $node['type'] ?? 'text';

			if ( in_array( $type, self::GROUPS, true ) ) {
				$children = self::defaults( (array) ( $node['fields'] ?? [] ) );
				self::nests( $node ) ? $values[ $key ] = $children : $values += $children;
			} elseif ( self::valued( $type ) ) {
				foreach ( self::devices( $node ) as $suffix ) {
					$values[ $key . $suffix ] = self::clean( self::on_device( $node, $suffix ), null );
				}
			}
		}

		return $values;
	}

	/**
	 * Clean values of a tree
	 *
	 * @param array $fields Tree
	 * @param mixed $raw    Sent values, as they nest
	 * @param array $old    Saved values, for secrets left as their mask
	 *
	 * @return array
	 */
	public static function sanitize( array $fields, $raw, array $old = [] ) {
		$raw   = is_array( $raw ) ? $raw : [];
		$clean = [];

		foreach ( $fields as $key => $node ) {
			$type = $node['type'] ?? 'text';

			if ( in_array( $type, self::GROUPS, true ) && !empty( $node['readonly'] ) ) {
				// Read-only (an add-on said so): what was saved stays
				$nests    = self::nests( $node );
				$children = array_replace( self::defaults( (array) ( $node['fields'] ?? [] ) ), array_intersect_key( $nests ? (array) ( $old[ $key ] ?? [] ) : $old, self::defaults( (array) ( $node['fields'] ?? [] ) ) ) );
				$nests ? $clean[ $key ] = $children : $clean += $children;
				continue;
			}

			if ( in_array( $type, self::GROUPS, true ) ) {
				$nests    = self::nests( $node );
				$children = self::sanitize( (array) ( $node['fields'] ?? [] ), $nests ? ( $raw[ $key ] ?? [] ) : $raw, $nests ? (array) ( $old[ $key ] ?? [] ) : $old );
				$nests ? $clean[ $key ] = $children : $clean += $children;
				continue;
			}

			if ( !self::valued( $type ) ) {
				continue;
			}

			if ( 'secret' === $type ) {
				$saved = (string) ( $old[ $key ] ?? '' );
				$typed = trim( (string) ( $raw[ $key ] ?? '' ) );
				// Its mask sent back: the saved secret stays
				$value = '' !== $saved && self::mask( $saved ) === $typed ? $saved : sanitize_text_field( $typed );
			} else {
				// A responsive control's tablet and phone values clean the same way, empty until set
				foreach ( array_slice( self::devices( $node ), 1 ) as $suffix ) {
					$clean[ $key . $suffix ] = self::clean( self::on_device( $node, $suffix ), $raw[ $key . $suffix ] ?? null );
				}

				$value = self::clean( $node, array_key_exists( $key, $raw ) ? $raw[ $key ] : null );
			}

			$clean[ $key ] = isset( $node['sanitize_callback'] ) && is_callable( $node['sanitize_callback'] ) ? call_user_func( $node['sanitize_callback'], $value, $node ) : $value;
		}

		return $clean;
	}

	/**
	 * A tree for the browser: callbacks left out, conditions in their long form with paths from the top
	 *
	 * @param array  $fields Tree
	 * @param string $level  Path of this level
	 *
	 * @return object
	 */
	public static function export( array $fields, $level = '' ) {
		$tree = [];

		foreach ( $fields as $key => $node ) {
			$node = array_filter( (array) $node, static fn( $value ) => !is_object( $value ) && !( is_array( $value ) && is_callable( $value ) ) );
			unset( $node['sanitize_callback'], $node['status_callback'] );

			if ( isset( $node['condition'] ) ) {
				$node['condition'] = self::conditions( $node['condition'], $level );
			}

			if ( isset( $node['fields'] ) ) {
				$nests          = self::nests( $node );
				$node['fields'] = self::export( (array) $node['fields'], $nests ? ltrim( $level . '.' . $key, '.' ) : $level );
				$node['nested'] = $nests;
			}

			if ( isset( $node['options'] ) ) {
				// Options keep their order in JSON; a choose's come with their icons
				$node['options'] = array_map(
					static fn( $value, $label ) => is_array( $label )
						? [ 'value' => (string) $value, 'label' => (string) ( $label['title'] ?? $value ), 'icon' => sanitize_key( (string) ( $label['icon'] ?? '' ) ) ]
						: [ 'value' => (string) $value, 'label' => (string) $label ],
					array_keys( (array) $node['options'] ),
					(array) $node['options']
				);
			}

			if ( in_array( $node['type'] ?? '', self::COMPOSITES, true ) ) {
				$parts = self::parts( $node );

				// The theme's fonts (theme.json), offered as the family is typed
				if ( isset( $parts['family'] ) ) {
					$parts['family']['suggest'] = self::fonts();
				}

				$node['parts'] = self::export( $parts );
			}

			$tree[ $key ] = $node;
		}

		return (object) $tree;
	}

	/**
	 * A value by its dotted path
	 *
	 * @param array  $values  Values
	 * @param string $path    spam.turnstile.use
	 * @param mixed  $default When there is none
	 *
	 * @return mixed
	 */
	public static function pick( array $values, $path, $default = null ) {
		foreach ( explode( '.', (string) $path ) as $key ) {
			if ( !is_array( $values ) || !array_key_exists( $key, $values ) ) {
				return $default;
			}

			$values = $values[ $key ];
		}

		return $values;
	}

	/**
	 * Conditions in their long form, each control named by its path from the top
	 *
	 * @param mixed  $condition [ [ control, operator, value ] ] or [ control => value ]
	 * @param string $level     Path of the level a name alone belongs to
	 *
	 * @return array [ [ 'control' => path, 'operator' => …, 'value' => … ] ]
	 */
	public static function conditions( $condition, $level = '' ) {
		$clean = [];

		foreach ( (array) $condition as $control => $rule ) {
			$rule = is_array( $rule ) && isset( $rule['control'] ) ? $rule : [ 'control' => $control, 'operator' => '==', 'value' => $rule ];
			$name = (string) $rule['control'];

			if ( !preg_match( '/^[a-z0-9_]+(?:\.[a-z0-9_]+)*$/', $name ) ) {
				continue;
			}

			$clean[] = [
				'control'  => false === strpos( $name, '.' ) && '' !== $level ? $level . '.' . $name : $name,
				'operator' => in_array( $rule['operator'] ?? '==', self::OPERATORS, true ) ? $rule['operator'] ?? '==' : '==',
				'value'    => $rule['value'] ?? null,
			];
		}

		return $clean;
	}

	/**
	 * Whether conditions hold; the same rules as matches() in admin-settings.js
	 *
	 * @param array $conditions conditions()
	 * @param array $values     Values from the top
	 *
	 * @return bool
	 */
	public static function matches( array $conditions, array $values ) {
		foreach ( $conditions as $rule ) {
			if ( !self::holds( self::pick( $values, $rule['control'] ), $rule['operator'], $rule['value'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * CSS of the controls with an output
	 *
	 * @param array  $fields Tree
	 * @param array  $values Values of the tree
	 * @param string $scope  Selector the rules sit under
	 * @param array  $top    Values from the top, for conditions ( = $values )
	 * @param string $level  Path of this level
	 *
	 * @return string
	 */
	public static function css( array $fields, array $values, $scope, $top = null, $level = '' ) {
		$rules = self::rules( $fields, $values, $scope, is_array( $top ) ? $top : $values, $level );
		$css   = $rules[''];

		foreach ( self::breakpoints() as $device => $width ) {
			if ( '' !== ( $rules[ $device ] ?? '' ) ) {
				$css .= '@media (max-width:' . absint( $width ) . 'px){' . $rules[ $device ] . '}';
			}
		}

		return $css;
	}

	/**
	 * Widths a responsive control's tablet and phone values print under
	 *
	 * @return array [ 'tablet' => 1024, 'mobile' => 767 ]
	 */
	public static function breakpoints() {
		/**
		 * Widths of the style controls' tablet and phone values, px
		 *
		 * @param array $breakpoints [ 'tablet' => 1024, 'mobile' => 767 ]
		 */
		$breakpoints = (array) apply_filters( 'remaily_style_breakpoints', [ 'tablet' => 1024, 'mobile' => 767 ] );

		return [ 'tablet' => absint( $breakpoints['tablet'] ?? 1024 ), 'mobile' => absint( $breakpoints['mobile'] ?? 767 ) ];
	}

	/**
	 * The controls of a group (typography, border, box-shadow, background), less those it excludes
	 *
	 * @param array $node Group
	 *
	 * @return array Tree of its parts, each with the CSS property it sets
	 */
	public static function parts( array $node ) {
		$default = [ '' => __( 'Default', 'remaily' ) ];
		$px      = [ 'type' => 'slider', 'units' => [ 'px' ], 'min' => -50, 'max' => 50 ];

		switch ( $node['type'] ?? '' ) {
			case 'typography':
				$parts = [
					'family'         => [ 'type' => 'text', 'label' => __( 'Font family', 'remaily' ), 'placeholder' => __( 'Default', 'remaily' ), 'property' => 'font-family' ],
					'size'           => [ 'type' => 'slider', 'label' => __( 'Size', 'remaily' ), 'units' => [ 'px', 'em', 'rem' ], 'min' => 0, 'max' => 120, 'responsive' => true, 'property' => 'font-size' ],
					'weight'         => [ 'type' => 'select', 'label' => __( 'Weight', 'remaily' ), 'as' => 'select', 'property' => 'font-weight', 'options' => $default + [ '300' => __( 'Light', 'remaily' ), '400' => __( 'Normal', 'remaily' ), '500' => __( 'Medium', 'remaily' ), '600' => __( 'Semi bold', 'remaily' ), '700' => __( 'Bold', 'remaily' ), '800' => __( 'Extra bold', 'remaily' ) ] ],
					'transform'      => [ 'type' => 'select', 'label' => __( 'Transform', 'remaily' ), 'as' => 'select', 'property' => 'text-transform', 'options' => $default + [ 'none' => __( 'None', 'remaily' ), 'uppercase' => __( 'Uppercase', 'remaily' ), 'lowercase' => __( 'Lowercase', 'remaily' ), 'capitalize' => __( 'Capitalize', 'remaily' ) ] ],
					'style'          => [ 'type' => 'select', 'label' => __( 'Style', 'remaily' ), 'as' => 'select', 'property' => 'font-style', 'options' => $default + [ 'normal' => __( 'Normal', 'remaily' ), 'italic' => __( 'Italic', 'remaily' ) ] ],
					'decoration'     => [ 'type' => 'select', 'label' => __( 'Decoration', 'remaily' ), 'as' => 'select', 'property' => 'text-decoration', 'options' => $default + [ 'none' => __( 'None', 'remaily' ), 'underline' => __( 'Underline', 'remaily' ), 'line-through' => __( 'Line through', 'remaily' ) ] ],
					'line_height'    => [ 'type' => 'slider', 'label' => __( 'Line height', 'remaily' ), 'units' => [ '', 'px', 'em' ], 'min' => 0, 'max' => 100, 'step' => 0.1, 'responsive' => true, 'property' => 'line-height' ],
					'letter_spacing' => [ 'type' => 'slider', 'label' => __( 'Letter spacing', 'remaily' ), 'units' => [ 'px', 'em' ], 'min' => -5, 'max' => 10, 'step' => 0.1, 'responsive' => true, 'property' => 'letter-spacing' ],
				];
				break;

			case 'border':
				$parts = [
					'style'  => [ 'type' => 'select', 'label' => __( 'Border', 'remaily' ), 'as' => 'select', 'property' => 'border-style', 'options' => $default + [ 'none' => __( 'None', 'remaily' ), 'solid' => __( 'Solid', 'remaily' ), 'dashed' => __( 'Dashed', 'remaily' ), 'dotted' => __( 'Dotted', 'remaily' ), 'double' => __( 'Double', 'remaily' ) ] ],
					'width'  => [ 'type' => 'dimensions', 'label' => __( 'Width', 'remaily' ), 'units' => [ 'px', 'em' ], 'responsive' => true, 'property' => 'border-width' ],
					'color'  => [ 'type' => 'color', 'label' => __( 'Color', 'remaily' ), 'property' => 'border-color' ],
					'radius' => [ 'type' => 'dimensions', 'label' => __( 'Radius', 'remaily' ), 'units' => [ 'px', '%', 'em' ], 'responsive' => true, 'property' => 'border-radius', 'corners' => true ],
				];

				if ( empty( $node['radius'] ) ) {
					unset( $parts['radius'] );
				}
				break;

			case 'box-shadow':
				$parts = [
					'color'    => [ 'type' => 'color', 'label' => __( 'Color', 'remaily' ), 'placeholder' => 'rgba(0,0,0,.5)' ],
					'x'        => [ 'label' => __( 'Horizontal', 'remaily' ) ] + $px,
					'y'        => [ 'label' => __( 'Vertical', 'remaily' ) ] + $px,
					'blur'     => [ 'label' => __( 'Blur', 'remaily' ), 'min' => 0, 'max' => 100 ] + $px,
					'spread'   => [ 'label' => __( 'Spread', 'remaily' ) ] + $px,
					'position' => [ 'type' => 'select', 'label' => __( 'Position', 'remaily' ), 'as' => 'select', 'options' => [ '' => __( 'Outside', 'remaily' ), 'inset' => __( 'Inside', 'remaily' ) ] ],
				];
				break;

			case 'background':
				$parts = [
					'kind'     => [ 'type' => 'choose', 'label' => __( 'Background', 'remaily' ), 'options' => [ 'color' => [ 'title' => __( 'Color', 'remaily' ), 'icon' => 'admin-customizer' ], 'gradient' => [ 'title' => __( 'Gradient', 'remaily' ), 'icon' => 'image-filter' ], 'image' => [ 'title' => __( 'Image', 'remaily' ), 'icon' => 'format-image' ] ] ],
					'color'    => [ 'type' => 'color', 'label' => __( 'Color', 'remaily' ), 'property' => 'background-color', 'when' => [ 'color', 'gradient', 'image' ] ],
					'stop_a'   => [ 'type' => 'slider', 'label' => __( 'Location', 'remaily' ), 'units' => [ '%' ], 'min' => 0, 'max' => 100, 'when' => [ 'gradient' ] ],
					'color_b'  => [ 'type' => 'color', 'label' => __( 'Second color', 'remaily' ), 'when' => [ 'gradient' ] ],
					'stop_b'   => [ 'type' => 'slider', 'label' => __( 'Location', 'remaily' ), 'units' => [ '%' ], 'min' => 0, 'max' => 100, 'when' => [ 'gradient' ] ],
					'angle'    => [ 'type' => 'slider', 'label' => __( 'Angle', 'remaily' ), 'units' => [ 'deg' ], 'min' => 0, 'max' => 360, 'when' => [ 'gradient' ] ],
					'image'    => [ 'type' => 'image', 'label' => __( 'Image', 'remaily' ), 'property' => 'background-image', 'when' => [ 'image' ] ],
					'position' => [ 'type' => 'select', 'label' => __( 'Position', 'remaily' ), 'as' => 'select', 'property' => 'background-position', 'when' => [ 'image' ], 'options' => $default + [ 'center center' => __( 'Center', 'remaily' ), 'center top' => __( 'Top', 'remaily' ), 'center bottom' => __( 'Bottom', 'remaily' ), 'left center' => __( 'Left', 'remaily' ), 'right center' => __( 'Right', 'remaily' ) ] ],
					'size'     => [ 'type' => 'select', 'label' => __( 'Size', 'remaily' ), 'as' => 'select', 'property' => 'background-size', 'when' => [ 'image' ], 'options' => $default + [ 'cover' => __( 'Cover', 'remaily' ), 'contain' => __( 'Contain', 'remaily' ), 'auto' => __( 'Auto', 'remaily' ) ] ],
					'repeat'   => [ 'type' => 'select', 'label' => __( 'Repeat', 'remaily' ), 'as' => 'select', 'property' => 'background-repeat', 'when' => [ 'image' ], 'options' => $default + [ 'no-repeat' => __( 'No repeat', 'remaily' ), 'repeat' => __( 'Repeat', 'remaily' ), 'repeat-x' => __( 'Horizontally', 'remaily' ), 'repeat-y' => __( 'Vertically', 'remaily' ) ] ],
				];
				break;

			default:
				$parts = [];
		}

		return array_diff_key( $parts, array_flip( (array) ( $node['exclude'] ?? [] ) ) );
	}

	/**
	 * CSS of a tree by device: '' (all), tablet, mobile
	 *
	 * @param array  $fields Tree
	 * @param array  $values Values of the tree
	 * @param string $scope  Selector the rules sit under
	 * @param array  $top    Values from the top, for conditions
	 * @param string $level  Path of this level
	 *
	 * @return array
	 */
	private static function rules( array $fields, array $values, $scope, array $top, $level ) {
		$rules = [ '' => '', 'tablet' => '', 'mobile' => '' ];

		foreach ( $fields as $key => $node ) {
			$type = $node['type'] ?? 'text';

			if ( !self::matches( self::conditions( $node['condition'] ?? [], $level ), $top ) ) {
				continue;
			}

			if ( in_array( $type, self::GROUPS, true ) ) {
				$nests = self::nests( $node );
				$inner = self::rules( (array) ( $node['fields'] ?? [] ), $nests ? (array) ( $values[ $key ] ?? [] ) : $values, $scope, $top, $nests ? ltrim( $level . '.' . $key, '.' ) : $level );

				foreach ( $inner as $device => $css ) {
					$rules[ $device ] .= $css;
				}

				continue;
			}

			if ( in_array( $type, self::COMPOSITES, true ) ) {
				foreach ( self::composite( $node, $values[ $key ] ?? [], $scope ) as $device => $css ) {
					$rules[ $device ] .= $css;
				}

				continue;
			}

			foreach ( self::devices( $node ) as $suffix ) {
				$rules[ ltrim( $suffix, '_' ) ] .= self::control_css( $node, $values[ $key . $suffix ] ?? null, $scope );
			}
		}

		return $rules;
	}

	/**
	 * CSS of one control's value, from its output and selectors
	 *
	 * @param array  $node  Control
	 * @param mixed  $raw   Its clean value
	 * @param string $scope Selector the rules sit under
	 *
	 * @return string
	 */
	private static function control_css( array $node, $raw, $scope ) {
		$value = self::css_value( $node, $raw );
		$css   = '';

		if ( '' === $value ) {
			return '';
		}

		foreach ( (array) ( $node['output'] ?? [] ) as $rule ) {
			$property = (string) ( $rule['property'] ?? '' );
			$mask     = (string) preg_replace( '/[;{}<>\\\\]+/', '', (string) ( $rule['mask'] ?? '$' ) );

			if ( preg_match( '/^(?:--[A-Za-z0-9_-]+|[a-z][a-z-]*)$/', $property ) ) {
				$css .= self::selector( $scope, (string) ( $rule['selector'] ?? '' ) ) . '{' . $property . ':' . str_replace( '$', $value, false !== strpos( $mask, '$' ) ? $mask : '$' ) . '}';
			}
		}

		$vars = [ '{{VALUE}}' => $value ] + self::placeholders( $node, $raw );

		foreach ( (array) ( $node['selectors'] ?? [] ) as $selector => $rule ) {
			$rule = trim( (string) preg_replace( '/[{}<>\\\\]+/', '', strtr( (string) $rule, $vars ) ) );

			if ( '' !== $rule ) {
				$css .= self::wrapper( $scope, (string) $selector ) . '{' . $rule . '}';
			}
		}

		return $css;
	}

	/**
	 * Parts of a value for selectors: {{SIZE}} and {{UNIT}} of a length, {{TOP}}… of dimensions
	 *
	 * @param array $node Control
	 * @param mixed $raw  Its clean value
	 *
	 * @return array
	 */
	private static function placeholders( array $node, $raw ) {
		switch ( $node['type'] ?? '' ) {
			case 'unit':
			case 'slider':
				return preg_match( '/^(-?\d*\.?\d+)([a-z%]*)$/i', (string) $raw, $match ) ? [ '{{SIZE}}' => $match[1], '{{UNIT}}' => $match[2] ] : [];

			case 'dimensions':
				$vars = [];

				foreach ( self::SIDES as $side ) {
					$vars[ '{{' . strtoupper( $side ) . '}}' ] = self::side( (array) $raw, $side );
				}

				return $vars;

			default:
				return [];
		}
	}

	/**
	 * CSS of a group by device: each part's property, a shadow and a gradient as one
	 *
	 * @param array  $node  Group
	 * @param mixed  $value Its clean value
	 * @param string $scope Selector the rules sit under
	 *
	 * @return array
	 */
	private static function composite( array $node, $value, $scope ) {
		$value = is_array( $value ) ? $value : [];
		$kind  = (string) ( $value['kind'] ?? '' );
		$parts = self::parts( $node );
		$decl  = [ '' => [], 'tablet' => [], 'mobile' => [] ];

		foreach ( $parts as $key => $part ) {
			if ( empty( $part['property'] ) || ( isset( $part['when'] ) && !in_array( $kind, $part['when'], true ) ) ) {
				continue;
			}

			foreach ( self::devices( $part ) as $suffix ) {
				$css = self::css_value( $part, $value[ $key . $suffix ] ?? null );

				if ( '' !== $css ) {
					$decl[ ltrim( $suffix, '_' ) ][] = $part['property'] . ':' . $css;
				}
			}
		}

		$get = static fn( $key, $default ) => isset( $parts[ $key ] ) && '' !== self::css_value( $parts[ $key ], $value[ $key ] ?? null ) ? self::css_value( $parts[ $key ], $value[ $key ] ) : $default;

		if ( 'box-shadow' === ( $node['type'] ?? '' ) && array_filter( array_map( static fn( $key ) => '' !== (string) ( $value[ $key ] ?? '' ), [ 'color', 'x', 'y', 'blur', 'spread' ] ) ) ) {
			$decl[''][] = 'box-shadow:' . trim( ( 'inset' === ( $value['position'] ?? '' ) ? 'inset ' : '' ) . $get( 'x', '0' ) . ' ' . $get( 'y', '0' ) . ' ' . $get( 'blur', '10px' ) . ' ' . $get( 'spread', '0' ) . ' ' . $get( 'color', 'rgba(0,0,0,.5)' ) );
		}

		if ( 'gradient' === $kind && ( '' !== (string) ( $value['color'] ?? '' ) || '' !== (string) ( $value['color_b'] ?? '' ) ) ) {
			$decl[''][] = 'background-image:linear-gradient(' . $get( 'angle', '180deg' ) . ',' . $get( 'color', 'transparent' ) . ' ' . $get( 'stop_a', '0%' ) . ',' . $get( 'color_b', 'transparent' ) . ' ' . $get( 'stop_b', '100%' ) . ')';
		}

		$selector = self::wrapper( $scope, (string) ( $node['selector'] ?? '{{WRAPPER}}' ) );

		// One rule a device
		$rules = array_map( static fn( $list ) => $list ? $selector . '{' . implode( ';', $list ) . '}' : '', $decl );

		return $rules;
	}

	/**
	 * Fonts of the theme and the site (theme.json), for a typography's family
	 *
	 * @return array [ [ 'value' => font-family, 'label' => name ] ]
	 */
	private static function fonts() {
		$fonts = [];

		foreach ( function_exists( 'wp_get_global_settings' ) ? (array) wp_get_global_settings( [ 'typography', 'fontFamilies' ] ) : [] as $origin ) {
			foreach ( (array) $origin as $font ) {
				if ( !empty( $font['fontFamily'] ) ) {
					$fonts[ (string) $font['fontFamily'] ] = [ 'value' => (string) $font['fontFamily'], 'label' => (string) ( $font['name'] ?? $font['fontFamily'] ) ];
				}
			}
		}

		return array_values( $fonts );
	}

	/**
	 * Keys of a control's values: its own, and a responsive one's for tablets and phones
	 *
	 * @param array $node Control
	 *
	 * @return array [ '', '_tablet', '_mobile' ]
	 */
	private static function devices( array $node ) {
		return !empty( $node['responsive'] ) && !in_array( $node['type'] ?? '', self::COMPOSITES, true ) ? [ '', '_tablet', '_mobile' ] : [ '' ];
	}

	/**
	 * A control for one device: on a tablet or phone it has no default, empty means the wider screen's value
	 *
	 * @param array  $node   Control
	 * @param string $suffix '', _tablet or _mobile
	 *
	 * @return array
	 */
	private static function on_device( array $node, $suffix ) {
		return '' === $suffix ? $node : array_diff_key( $node, [ 'default' => true ] );
	}

	/**
	 * One side of dimensions as CSS: its number with the unit, 0 when empty
	 *
	 * @param array  $value Clean dimensions
	 * @param string $side  top, right, bottom or left
	 *
	 * @return string
	 */
	private static function side( array $value, $side ) {
		$number = $value[ $side ] ?? '';

		return '' === $number || 0 == $number ? '0' : $number . ( $value['unit'] ?? 'px' ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- 0 and 0.0
	}

	/**
	 * A tree with only what a form style shows: a node with 'styles' => [ 'minimal' ] is for forms of those styles
	 *
	 * @param array  $fields Tree
	 * @param string $style  The form's style
	 *
	 * @return array
	 */
	public static function for_style( array $fields, $style ) {
		$shown = [];

		foreach ( $fields as $key => $node ) {
			if ( isset( $node['styles'] ) && !in_array( (string) $style, array_map( 'strval', (array) $node['styles'] ), true ) ) {
				continue;
			}

			if ( isset( $node['fields'] ) ) {
				$node['fields'] = self::for_style( (array) $node['fields'], $style );

				// A container left with nothing in it goes too
				if ( !$node['fields'] ) {
					continue;
				}
			}

			$shown[ $key ] = $node;
		}

		return $shown;
	}

	/**
	 * Values with each image (an attachment ID of an image control, or of a background) passed through a callable:
	 * collect them for an export, or swap them for this site's on an import
	 *
	 * @param array    $fields Tree
	 * @param array    $values Its values, as they nest
	 * @param callable $map    ( int $id ) → int
	 *
	 * @return array
	 */
	public static function map_images( array $fields, array $values, callable $map ) {
		foreach ( $fields as $key => $node ) {
			$type = $node['type'] ?? 'text';

			if ( in_array( $type, self::GROUPS, true ) ) {
				if ( self::nests( $node ) ) {
					$values[ $key ] = self::map_images( (array) ( $node['fields'] ?? [] ), (array) ( $values[ $key ] ?? [] ), $map );
				} else {
					$values = self::map_images( (array) ( $node['fields'] ?? [] ), $values, $map );
				}
			} elseif ( 'image' === $type ) {
				foreach ( self::devices( $node ) as $suffix ) {
					if ( !empty( $values[ $key . $suffix ] ) ) {
						$values[ $key . $suffix ] = (int) $map( (int) $values[ $key . $suffix ] );
					}
				}
			} elseif ( 'background' === $type && !empty( $values[ $key ]['image'] ) && is_array( $values[ $key ] ) ) {
				$values[ $key ]['image'] = (int) $map( (int) $values[ $key ]['image'] );
			}
		}

		return $values;
	}

	/**
	 * Whether a tree has a control of a type, at any depth
	 *
	 * @param array  $fields Tree
	 * @param string $type   Type, such as image
	 *
	 * @return bool
	 */
	public static function has( array $fields, $type ) {
		foreach ( $fields as $node ) {
			if ( $type === ( $node['type'] ?? '' ) || ( 'image' === $type && 'background' === ( $node['type'] ?? '' ) ) || ( isset( $node['fields'] ) && self::has( (array) $node['fields'], $type ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A secret as shown: as long as the key, its first and last characters around stars (356151***…***51535)
	 *
	 * @param string $secret Secret
	 *
	 * @return string
	 */
	public static function mask( $secret ) {
		$length = strlen( (string) $secret );

		if ( 0 === $length ) {
			return '';
		}

		$shown = $length >= 16 ? [ 6, 5 ] : [ (int) floor( $length / 4 ), (int) floor( $length / 4 ) ];

		return substr( $secret, 0, $shown[0] ) . str_repeat( '*', $length - $shown[0] - $shown[1] ) . ( $shown[1] ? substr( $secret, -$shown[1] ) : '' );
	}

	/**
	 * Whether a section or row keeps its controls' values a level down
	 *
	 * @param array $node Container
	 *
	 * @return bool
	 */
	public static function nests( array $node ) {
		return 'section' === ( $node['type'] ?? '' ) && false !== ( $node['nested'] ?? true );
	}

	/**
	 * Whether a type holds a value
	 *
	 * @param string $type Type
	 *
	 * @return bool
	 */
	public static function valued( $type ) {
		return in_array( $type, self::TYPES, true );
	}

	/**
	 * A control's value cleaned by its type; missing gives the default
	 *
	 * @param array $field Control
	 * @param mixed $value Raw, null = missing
	 *
	 * @return mixed
	 */
	public static function clean( array $field, $value ) {
		$type    = $field['type'] ?? 'text';
		$default = $field['default'] ?? self::empty_value( $type, $field );

		if ( null === $value ) {
			return 'toggle' === $type ? (bool) $default : $default;
		}

		switch ( $type ) {
			case 'toggle':
				return !empty( $value ) && 'false' !== $value;

			case 'select':
				if ( isset( $field['options'][ (string) $value ] ) ) {
					return (string) $value;
				}

				// An option found in the editor (a field of the form, an item of a route)
				return !empty( $field['source'] ) && is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $default;

			case 'map':
				$rows = [];

				// Lines of "name = value" (a value as a mail tag, [field], is that field)
				if ( is_string( $value ) ) {
					$value = array_map( static function ( $line ) {
						$parts = array_map( 'trim', explode( '=', $line, 2 ) ) + [ '', '' ];

						return [ 'key' => $parts[0], 'value' => preg_match( '/^\[([a-z][a-z0-9_-]*)\]$/', $parts[1], $tag ) ? $tag[1] : $parts[1] ];
					}, preg_split( '/\R/', $value ) );
				}

				foreach ( is_array( $value ) ? $value : [] as $row ) {
					$key = is_array( $row ) ? trim( sanitize_text_field( (string) ( $row['key'] ?? '' ) ) ) : '';

					if ( '' !== $key ) {
						$rows[] = [ 'key' => $key, 'value' => sanitize_text_field( (string) ( $row['value'] ?? '' ) ) ];
					}
				}

				return $rows;

			case 'checkboxes':
				// The empty one is the Settings page's "none ticked"
				$items = array_values( array_filter( array_unique( array_map( static fn( $item ) => sanitize_text_field( (string) $item ), array_filter( (array) $value, 'is_scalar' ) ) ), 'strlen' ) );

				return empty( $field['source'] ) ? array_values( array_filter( $items, static fn( $item ) => isset( $field['options'][ $item ] ) ) ) : $items;

			case 'number':
				if ( !is_numeric( $value ) ) {
					return $default;
				}

				$number = (float) $value;
				$number = isset( $field['min'] ) ? max( (float) $field['min'], $number ) : $number;
				$number = isset( $field['max'] ) ? min( (float) $field['max'], $number ) : $number;

				return floor( $number ) === $number ? (int) $number : $number;

			case 'slider':
				if ( empty( $field['units'] ) ) {
					return '' === trim( (string) $value ) ? '' : self::clean( [ 'type' => 'number' ] + $field, $value );
				}

				return self::clean( [ 'type' => 'unit' ] + $field, $value );

			case 'choose':
				return is_scalar( $value ) && isset( $field['options'][ (string) $value ] ) ? (string) $value : '';

			case 'dimensions':
				$value = is_array( $value ) ? $value : [];
				$units = (array) ( $field['units'] ?? [ 'px' ] );
				$clean = [
					'unit'   => in_array( $value['unit'] ?? '', $units, true ) ? (string) $value['unit'] : (string) reset( $units ),
					'linked' => !isset( $value['linked'] ) || ( !empty( $value['linked'] ) && 'false' !== $value['linked'] ),
				];

				foreach ( self::SIDES as $side ) {
					$clean[ $side ] = isset( $value[ $side ] ) && is_numeric( $value[ $side ] ) ? 0 + (float) $value[ $side ] : '';
				}

				return '' === implode( '', array_map( static fn( $side ) => (string) $clean[ $side ], self::SIDES ) ) ? [] : $clean;

			case 'typography':
			case 'border':
			case 'box-shadow':
			case 'background':
				$value = is_array( $value ) ? $value : [];
				$clean = [];

				foreach ( self::parts( $field ) as $key => $part ) {
					foreach ( self::devices( $part ) as $suffix ) {
						$one = self::clean( $part, $value[ $key . $suffix ] ?? null );

						// Only what is set: an empty group stays []
						if ( '' !== $one && [] !== $one && 0 !== $one && false !== $one ) {
							$clean[ $key . $suffix ] = $one;
						}
					}
				}

				return $clean;

			case 'unit':
				$value = strtolower( trim( (string) $value ) );
				$units = (array) ( $field['units'] ?? self::UNITS );

				return '' === $value || in_array( $value, (array) ( $field['keywords'] ?? [] ), true ) || ( preg_match( '/^-?\d*\.?\d+([a-z%]*)$/', $value, $match ) && in_array( $match[1], $units, true ) ) ? $value : $default;

			case 'slug':
				return sanitize_title( (string) $value ) ?: $default;

			case 'image':
				return wp_attachment_is_image( absint( $value ) ) ? absint( $value ) : 0;

			case 'color':
				$value = trim( (string) $value );

				return '' === $value || preg_match( '/^(?:#(?:[\da-f]{3,4}|[\da-f]{6}|[\da-f]{8})|(?:rgba?|hsla?)\([\d\s.,%\/]+\)|var\(--[\w-]+\))$/i', $value ) ? $value : $default;

			case 'textarea':
				if ( !empty( $field['paragraphs'] ) ) {
					return sanitize_textarea_field( (string) $value );
				}

				// One entry per line: empty lines and spaces around entries dropped
				return implode( "\n", array_filter( array_map( 'trim', explode( "\n", sanitize_textarea_field( (string) $value ) ) ) ) );

			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Whether a value holds against one rule
	 *
	 * @param mixed  $actual   Value
	 * @param string $operator Operator
	 * @param mixed  $expected The rule's value
	 *
	 * @return bool
	 */
	private static function holds( $actual, $operator, $expected ) {
		$same = static fn( $a, $b ) => is_bool( $b ) ? (bool) $a === $b : (string) ( is_scalar( $a ) ? $a : '' ) === (string) $b;

		switch ( $operator ) {
			case '!=':
				return !$same( $actual, $expected );

			case 'in':
				return (bool) array_filter( (array) $expected, static fn( $one ) => $same( $actual, $one ) );

			case 'not in':
				return !array_filter( (array) $expected, static fn( $one ) => $same( $actual, $one ) );

			case 'empty':
				return '' === (string) ( is_scalar( $actual ) ? $actual : '' ) || false === $actual || 0 === $actual;

			case 'not empty':
				return !self::holds( $actual, 'empty', null );

			case '>':
				return (float) $actual > (float) $expected;

			case '<':
				return (float) $actual < (float) $expected;

			case '>=':
				return (float) $actual >= (float) $expected;

			case '<=':
				return (float) $actual <= (float) $expected;

			default:
				return $same( $actual, $expected );
		}
	}

	/**
	 * What a type holds when it has no default
	 *
	 * @param string $type  Type
	 * @param array  $field Control
	 *
	 * @return mixed
	 */
	private static function empty_value( $type, array $field ) {
		switch ( $type ) {
			case 'toggle':
				return false;

			case 'number':
				// A style's number stays empty until set, so it prints nothing (0 would be a value)
				if ( !empty( $field['selectors'] ) ) {
					return '';
				}

				return isset( $field['min'] ) ? $field['min'] : 0;

			case 'image':
				return 0;

			case 'checkboxes':
			case 'map':
			case 'dimensions':
			case 'typography':
			case 'border':
			case 'box-shadow':
			case 'background':
				return [];

			case 'choose':
			case 'slider':
				return '';

			case 'select':
				return (string) array_key_first( (array) ( $field['options'] ?? [] ) );

			default:
				return '';
		}
	}

	/**
	 * A value as CSS: '' = nothing to print
	 *
	 * @param array $field Control
	 * @param mixed $value Clean value
	 *
	 * @return string
	 */
	private static function css_value( array $field, $value ) {
		switch ( $field['type'] ?? 'text' ) {
			case 'toggle':
				return $value ? '1' : '0';

			case 'image':
				$url = $value ? wp_get_attachment_image_url( (int) $value, 'full' ) : '';

				return $url ? 'url("' . esc_url_raw( $url ) . '")' : '';

			case 'number':
				return null === $value || '' === $value ? '' : (string) $value . (string) ( $field['unit_css'] ?? '' );

			case 'dimensions':
				return is_array( $value ) && $value ? implode( ' ', array_map( static fn( $side ) => self::side( $value, $side ), self::SIDES ) ) : '';

			default:
				return trim( (string) preg_replace( '/[;{}<>\\\\]+/', '', (string) $value ) );
		}
	}

	/**
	 * An Elementor-style selector under the scope: {{WRAPPER}} is the scope, a part without it goes inside the scope
	 *
	 * @param string $scope    Scope
	 * @param string $selector Such as {{WRAPPER}} .vlt-title, {{WRAPPER}}:hover
	 *
	 * @return string
	 */
	private static function wrapper( $scope, $selector ) {
		// > stays (a child), < never (no </style>)
		$selector = (string) preg_replace( '/[{}<;@\\\\]+/', '', str_replace( '{{WRAPPER}}', "\x01", $selector ) );

		return implode( ',', array_map( static fn( $part ) => false !== strpos( $part, "\x01" ) ? str_replace( "\x01", $scope, $part ) : $scope . ' ' . $part, self::split( $selector ) ) ) ?: $scope;
	}

	/**
	 * A selector list split on its own commas, not those inside :is(), :has() or an attribute
	 *
	 * @param string $selector Selectors
	 *
	 * @return array
	 */
	private static function split( $selector ) {
		$parts = [];
		$depth = 0;
		$part  = '';

		foreach ( str_split( $selector ) as $char ) {
			$depth += in_array( $char, [ '(', '[' ], true ) ? 1 : ( in_array( $char, [ ')', ']' ], true ) ? -1 : 0 );

			if ( ',' === $char && $depth <= 0 ) {
				$parts[] = $part;
				$part    = '';
			} else {
				$part .= $char;
			}
		}

		return array_values( array_filter( array_map( 'trim', array_merge( $parts, [ $part ] ) ), 'strlen' ) );
	}

	/**
	 * A rule's selector under the scope
	 *
	 * @param string $scope    Scope
	 * @param string $selector '' = the scope, '&.x' = the scope with a class, else inside it
	 *
	 * @return string
	 */
	private static function selector( $scope, $selector ) {
		$selector = trim( (string) preg_replace( '/[{}<>;@\\\\]+/', '', $selector ) );

		if ( '' === $selector ) {
			return $scope;
		}

		return implode( ',', array_map( static fn( $part ) => 0 === strpos( $part, '&' ) ? $scope . substr( $part, 1 ) : $scope . ' ' . $part, array_filter( array_map( 'trim', explode( ',', $selector ) ) ) ) );
	}
}
