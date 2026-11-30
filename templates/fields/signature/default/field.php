<?php
/**
 * A Signature field: the pad visitors sign on
 *
 * Variables: $field (settings, with name and type), $control (the input that carries the signature, out of sight:
 * keep it), $error (its message, hidden until there is one), $form, $pad (for: the input's ID, draw and type: the
 * ways to sign, height: the pad's in px).
 * Copy to your-theme/remaily/fields/signature/default/field.php to change it.
 *
 * The front script draws on the canvas (data-remaily-signature-canvas), types the name in the handwriting font of the
 * data-remaily-signature-typed input, and puts the PNG in the control; data-remaily-signature-clear clears it and
 * data-remaily-signature-mode switches the way. Without the script the control shows as a text box to type the name in.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

$remaily_both = $pad['draw'] && $pad['type'];

$remaily_html = '<div class="remaily-signature" data-remaily-signature data-mode="' . ( $pad['draw'] ? 'draw' : 'type' ) . '">'
	. $control
	. ( $remaily_both
		? '<div class="remaily-signature__modes" role="group" aria-label="' . esc_attr__( 'How to sign', 'remaily' ) . '">'
			. '<button type="button" class="remaily-signature__mode" data-remaily-signature-mode="draw" aria-pressed="true">' . esc_html__( 'Draw', 'remaily' ) . '</button>'
			. '<button type="button" class="remaily-signature__mode" data-remaily-signature-mode="type" aria-pressed="false">' . esc_html__( 'Type', 'remaily' ) . '</button>'
			. '</div>'
		: '' )
	. '<div class="remaily-signature__pad" style="height:' . (int) $pad['height'] . 'px">'
	. '<canvas class="remaily-signature__canvas" data-remaily-signature-canvas role="img" aria-label="' . esc_attr__( 'Signature pad: sign with a mouse, a pen or a finger', 'remaily' ) . '"></canvas>'
	. '<span class="remaily-signature__line" aria-hidden="true"></span>'
	. '<span class="remaily-signature__hint" aria-hidden="true">' . esc_html__( 'Sign here', 'remaily' ) . '</span>'
	. ( $pad['type']
		? '<input type="text" class="remaily-signature__typed" data-remaily-signature-typed autocomplete="name" placeholder="' . esc_attr__( 'Type your name', 'remaily' ) . '" aria-label="' . esc_attr__( 'Your name as your signature', 'remaily' ) . '">'
		: '' )
	. '</div>'
	. '<div class="remaily-signature__foot">'
	. '<button type="button" class="remaily-signature__clear" data-remaily-signature-clear>' . esc_html__( 'Clear', 'remaily' ) . '</button>'
	. '</div>'
	. '</div>'
	. $error;

echo wp_kses( $remaily_html, remaily_allowed_html( $remaily_html ) );
