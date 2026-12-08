<?php

namespace VLT\Remaily\Front;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Popular themes' own colors in Re:Maily's tokens: the active theme's (its parent's, for a child theme) brand color
 * and button, read from the CSS custom properties it already prints, so forms follow its Customizer live
 *
 * Printed with no specificity after the tokens: a theme's own --remaily-* on .remaily still wins.
 *
 *     // A theme of yours, or a change: [ template => [ token => value ] ]
 *     add_filter( 'remaily_theme_presets', fn( $presets ) => $presets + [ 'my-theme' => [ 'accent' => 'var(--my-brand)' ] ] );
 *     // None
 *     add_filter( 'remaily_theme_presets', '__return_empty_array' );
 */
class ThemePresets {
	// A preset's key, not a token: a theme whose theme.json button isn't how its buttons look (Ipsum's are its Button block)
	const OWN_BUTTON = 'own-button';

	/**
	 * The presets: [ template => [ token => CSS value ] ], the tokens of templates/_variables.scss (accent, on-accent,
	 * border, field-bg, field-border-width, field-radius, control-padding, button-padding, button-weight, button-radius,
	 * label-weight, gap…); where the theme has no custom property for one, its own default, measured
	 * 'own-button' => true draws the buttons from these tokens even where the theme.json styles its buttons
	 *
	 * @return array
	 */
	public static function all() {
		return (array) apply_filters( 'remaily_theme_presets', [
			'astra'           => [
				'accent'           => 'var(--ast-global-color-0)',
				'accent-hover'     => 'var(--ast-global-color-1)',
				'field-radius'     => '4px',
				'button-radius'    => '4px',
				'border'           => '#d1d5db',
				'control-padding'  => '12px 16px',
				'button-padding'   => '15px 30px',
				'button-weight'    => '500',
				'gap'              => '1.6em',
				// A field's focus: the accent border alone
				'field-focus-ring' => 'none',
				'alert-radius'     => '4px',
			],
			'kadence'         => [
				'accent'             => 'var(--global-palette-btn-bg, var(--global-palette1))',
				'accent-hover'       => 'var(--global-palette-btn-bg-hover, var(--global-palette2))',
				'on-accent'          => 'var(--global-palette-btn, #fff)',
				'field-radius'       => '3px',
				'button-radius'      => '3px',
				'border'             => 'var(--global-gray-400, #cbd5e0)',
				'control-padding'    => '.4em .5em',
				'button-padding'     => '.4em 1em',
				'button-weight'      => '400',
				'label-weight'       => '400',
				'gap'                => '1.5em',
				'field-focus-border' => 'var(--global-palette6, #718096)',
				'field-focus-ring'   => '0 5px 15px -7px rgba(0, 0, 0, .1)',
				'alert-radius'       => '3px',
			],
			'generatepress'   => [
				'accent'             => 'var(--accent)',
				'field-radius'       => '0',
				'button-radius'      => '0',
				'border'             => 'var(--base, #f0f0f0)',
				'field-bg'           => 'var(--base-2, #f7f8f9)',
				'control-padding'    => '10px 15px',
				'button-padding'     => '10px 20px',
				'button-weight'      => '400',
				'label-weight'       => '400',
				'gap'                => '1.5em',
				'field-focus-border' => 'var(--contrast-3, #b2b2be)',
				'alert-radius'       => '0',
				'radius'             => '0',
			],
			'blocksy'         => [
				'accent'           => 'var(--theme-button-background-initial-color, var(--theme-palette-color-1))',
				'accent-hover'     => 'var(--theme-button-background-hover-color, var(--theme-palette-color-2))',
				'on-accent'        => 'var(--theme-button-text-initial-color, #fff)',
				'field-radius'     => '3px',
				'button-radius'    => '3px',
				'border'           => 'var(--theme-form-field-border-initial-color, #e1e8ed)',
				'control-padding'  => '9px 15px',
				'button-padding'   => '10px 20px',
				'button-weight'    => 'var(--theme-button-font-weight, 500)',
				'label-weight'     => '400',
				'gap'              => '1.5em',
				// Its 1px border and 1px outline, a 2px line in the accent
				'field-focus-ring' => '0 0 0 1px var(--remaily-accent)',
				'alert-radius'     => '3px',
			],
			'neve'            => [
				'accent'             => 'var(--primarybtnbg, var(--nv-primary-accent))',
				'accent-hover'       => 'var(--primarybtnhoverbg, var(--nv-secondary-accent))',
				'on-accent'          => 'var(--primarybtncolor, #fff)',
				'field-radius'       => '0',
				'button-radius'      => 'var(--primarybtnborderradius, 3px)',
				'border'             => '#8c8c8c',
				'field-border-width' => '2px',
				'control-padding'    => '10px 12px',
				'button-padding'     => 'var(--primarybtnpadding, 13px 15px)',
				'button-weight'      => '700',
				'label-weight'       => '400',
				'gap'                => '30px',
				'field-focus-border' => 'var(--nv-secondary-accent, #24478c)',
				'field-focus-ring'   => '0 0 3px 0 var(--nv-secondary-accent, #24478c)',
				'alert-radius'       => '3px',
			],
			// Elementor's global colors where its kit sets them, else the theme's own pink
			'hello-elementor' => [
				'accent'             => 'var(--e-global-color-accent, var(--e-global-color-primary, #cc3366))',
				'field-radius'       => '3px',
				'button-radius'      => '3px',
				'border'             => '#666',
				'control-padding'    => '8px 16px',
				'button-padding'     => '8px 16px',
				'button-weight'      => '400',
				'label-weight'       => '400',
				'gap'                => '1em',
				'field-focus-border' => '#333',
				'field-focus-ring'   => '0 0 0 2px #fff, 0 0 0 4px #000',
				'alert-radius'       => '3px',
			],
			// Its buttons are the text color on the page's; its inputs are the browser's, so the fields keep Re:Maily's look
			'twentytwentyfive' => [
				'accent'        => 'var(--wp--preset--color--contrast)',
				'on-accent'     => 'var(--wp--preset--color--base)',
				'field-radius'  => '0',
				'button-radius' => '0',
				'alert-radius'  => '0',
				'radius'        => '0',
			],
			// WordPress's Ipsum: buttons as its Button block, fields as its comment and search forms, also in its dark styles
			'ipsum'            => [
				'accent'             => 'var(--wp--preset--color--contrast)',
				'on-accent'          => 'var(--wp--preset--color--base)',
				'accent-hover'       => 'var(--wp--preset--color--accent-3)',
				'own-button'         => true,
				'button-font'        => 'var(--wp--preset--font-family--manrope)',
				'button-font-size'   => 'var(--wp--preset--font-size--small)',
				'button-weight'      => '600',
				'button-line-height' => '1.6',
				'button-padding'     => 'var(--wp--preset--spacing--30) var(--wp--preset--spacing--40)',
				'button-border'      => '1px solid var(--wp--preset--color--contrast)',
				'button-radius'      => '10px',
				'border'             => 'var(--wp--preset--color--contrast)',
				'border-hover'       => 'var(--wp--preset--color--accent-3)',
				'field-bg'           => 'var(--wp--preset--color--base)',
				'field-bg-solid'     => 'var(--wp--preset--color--base)',
				'field-radius'       => '5px',
				'label-weight'       => '600',
				'alert-radius'       => '0',
				'radius'             => '0',
			],
		] );
	}

	/**
	 * The active theme's preset, null without one
	 *
	 * @return array|null
	 */
	public static function active() {
		// A theme's own folder name may carry a suffix (ipsum-trunk, a development copy): its name without it then
		$presets = self::all();
		$preset  = $presets[ get_template() ] ?? $presets[ (string) preg_replace( '/-(trunk|master|main|dev)$/', '', get_template() ) ] ?? null;

		return is_array( $preset ) ? $preset : null;
	}

	/**
	 * Whether the preset draws the buttons itself, over the theme.json button
	 *
	 * @return bool
	 */
	public static function own_button() {
		return !empty( self::active()[ self::OWN_BUTTON ] );
	}

	/**
	 * The active theme's preset as CSS, '' without one
	 *
	 * @return string
	 */
	public static function css() {
		$preset = self::active();

		if ( null === $preset ) {
			return '';
		}

		unset( $preset[ self::OWN_BUTTON ] );

		$rules = '';

		foreach ( $preset as $token => $value ) {
			$token = sanitize_key( (string) $token );
			// A CSS value: no way out of its declaration
			$value = trim( (string) preg_replace( '/[^a-zA-Z0-9#(),.%\s_-]/', '', (string) $value ) );

			if ( '' !== $token && '' !== $value ) {
				$rules .= '--remaily-' . $token . ':' . $value . ';';
			}
		}

		return '' !== $rules ? ':where(.remaily){' . $rules . '}' : '';
	}
}
