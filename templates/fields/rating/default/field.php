<?php
/**
 * A Rating field: its stars
 *
 * Variables: $field (settings: stars, icon), $control (a <span class="remaily-rating" role="radiogroup"> with a
 * <label class="remaily-rating__star"> per star, each holding its radio button and icon: keep them), $error (its
 * message, hidden until there is one), $form.
 * Copy to your-theme/remaily/fields/rating/default/field.php to change it.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

echo wp_kses( $control . $error, remaily_allowed_html( $control . $error ) );
