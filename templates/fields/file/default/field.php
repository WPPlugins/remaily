<?php
/**
 * A file upload
 *
 * Variables: $field (settings, with name and type), $control (the input, printed by the field), $error (its
 * message, hidden until there is one), $choices (checkbox and radio: each option's value, label, id, input and
 * control), $form, $picker (for: the input's ID, multiple, dropzone, text and note: the author's words, the
 * field's {max_size}, {types} and {max_files} filled in, '' when not set).
 * Copy to your-theme/remaily/fields/file/default/field.php to change it, or to a folder of your own next to default/ for a new style.
 *
 * The front script fills the list of files picked (data-remaily-files) from the data-remaily-file template, and
 * hides the browser's input behind the button or drop zone (data-remaily-picker). Without the script, or without
 * these parts, the input works as the browser's own.
 *
 * @package VLT\Remaily
 */

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

$remaily_label = $picker['text'] ?: ( $picker['multiple'] ? __( 'Choose files', 'remaily' ) : __( 'Choose a file', 'remaily' ) );
$remaily_note  = '' !== $picker['note'] ? '<span class="remaily-file__note">' . esc_html( $picker['note'] ) . '</span>' : '';

if ( $picker['dropzone'] ) {
	$remaily_pick = '<label class="remaily-file__drop" for="' . esc_attr( $picker['for'] ) . '" data-remaily-drop>'
		. remaily_icon( 'upload', 'remaily-file__icon' )
		. '<span class="remaily-file__text">'
		. ( '' !== $picker['text']
			? esc_html( $picker['text'] )
			/* translators: %s: "browse", a link-like word that opens the file picker */
			: sprintf( esc_html( $picker['multiple'] ? __( 'Drop files here or %s', 'remaily' ) : __( 'Drop a file here or %s', 'remaily' ) ), '<span class="remaily-file__browse">' . esc_html__( 'browse', 'remaily' ) . '</span>' ) )
		. '</span>'
		. $remaily_note
		. '</label>';
} else {
	$remaily_pick = '<label class="remaily-file__button" for="' . esc_attr( $picker['for'] ) . '">' . esc_html( $remaily_label ) . '</label>' . $remaily_note;
}

$remaily_html = '<div class="remaily-file' . ( $picker['dropzone'] ? ' remaily-file--drop' : '' ) . '" data-remaily-picker>'
	. $control
	. $remaily_pick
	. '</div>'
	. '<ul class="remaily-files" data-remaily-files hidden></ul>'
	. '<template data-remaily-file><li class="remaily-files__item">'
	// The script keeps the icon of the file's kind (data-kind: image, audio, video, file) and drops the others
	. '<span class="remaily-files__icon">'
	. '<span data-kind="image">' . remaily_icon( 'file-image' ) . '</span>'
	. '<span data-kind="audio">' . remaily_icon( 'file-audio' ) . '</span>'
	. '<span data-kind="video">' . remaily_icon( 'file-video' ) . '</span>'
	. '<span data-kind="file">' . remaily_icon( 'file' ) . '</span>'
	. '</span>'
	. '<span class="remaily-files__name" data-remaily-file-name></span>'
	. '<span class="remaily-files__size" data-remaily-file-size></span>'
	// A check for a file that fits, an alert for one too large or of a type not allowed (is-invalid)
	. '<span class="remaily-files__status">' . remaily_icon( 'check', 'remaily-files__ok' ) . remaily_icon( 'alert', 'remaily-files__bad' ) . '</span>'
	. '<button type="button" class="remaily-files__remove" data-remaily-file-remove aria-label="' . esc_attr__( 'Remove', 'remaily' ) . '">' . remaily_icon( 'x' ) . '</button>'
	. '</li></template>'
	. $error;

echo wp_kses( $remaily_html, remaily_allowed_html( $remaily_html ) );
