<?php
/**
 * A step's Back or Next button (Front\Steps)
 *
 * Variables: $action (back, next), $label (the step's own words, else the form's Next or Back message, filled in),
 * $format (the words before they're filled in: {prev}, {next_title}…), $attributes (the button's attributes, escaped:
 * keep them on whatever element you print, the script finds the button by them and shows it), $group (the step's
 * name), $form. The script writes the words again into [data-remaily-step-label] as the steps shown change: leave
 * it out to keep yours as printed.
 * Copy to your-theme/remaily/form/default/step-button.php to change it.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}
?>
<button<?php echo $attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Field::html_attributes() ?>><span class="remaily-step__label" data-remaily-step-label data-format="<?php echo esc_attr( $format ); ?>"><?php echo esc_html( $label ); ?></span></button>
