<?php
/**
 * A character count of another field
 *
 * Variables: $field (settings, with name and type), $control (the input, printed by the field), $error (its
 * message, hidden until there is one), $choices (checkbox and radio: each option's value, label, id, input and
 * control), $form.
 * Copy to your-theme/remaily/fields/count/default/field.php to change it, or to a folder of your own next to default/ for a new style.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

echo wp_kses( $control, remaily_allowed_html( $control ) );
