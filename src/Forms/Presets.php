<?php

namespace VLT\Remaily\Forms;

use VLT\Remaily\Core\Config;
use VLT\Remaily\Core\PostType;

if ( !defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ready forms to start from: the editor offers them on a new form until it is first saved, and code makes one
 * (Presets::create(), a theme's demo import, the Playground demo). A theme or plugin adds its own, named by its
 * group, which the editor shows first:
 *
 *     add_filter( 'remaily_form_presets', fn( $presets ) => $presets + [
 *         'booking' => [
 *             'title'       => 'Table booking',
 *             'description' => 'Date, time, guests and a phone',
 *             'group'       => 'My Theme',
 *             'template'    => '<label>Your name [[your_name]]</label> [[submit]]',
 *             'config'      => [ 'fields' => [ 'your_name' => [ 'type' => 'text' ], 'submit' => [ 'type' => 'submit' ] ] ],
 *         ],
 *     ] );
 *
 * and makes one of them the form Add New starts with:
 *
 *     add_filter( 'remaily_default_preset', fn() => 'booking' );
 */
class Presets {
	// On a form made by Add New and never saved: the editor offers the presets then
	const NEW_META = '_remaily_new';

	/**
	 * Every preset: [ name => [ title, description, group, template, config ] ]. Add New's form first, then the
	 * ones of a theme or plugin (with a group), then Re:Maily's own (no group)
	 *
	 * @return array
	 */
	public static function all() {
		$presets = (array) apply_filters( 'remaily_form_presets', self::built_in() );
		$clean   = [];

		foreach ( $presets as $name => $preset ) {
			if ( is_array( $preset ) && preg_match( '/^[a-z][a-z0-9_-]*$/', (string) $name ) && isset( $preset['template'], $preset['config'] ) ) {
				$clean[ $name ] = [
					'title'       => (string) ( $preset['title'] ?? $name ),
					'description' => (string) ( $preset['description'] ?? '' ),
					'group'       => (string) ( $preset['group'] ?? '' ),
					'template'    => (string) $preset['template'],
					'config'      => (array) $preset['config'],
				];
			}
		}

		$first = self::default_name( $clean );
		$place = array_flip( array_keys( $clean ) );
		$part  = static fn( $name ) => $name === $first ? 0 : ( '' !== $clean[ $name ]['group'] ? 1 : 2 );
		$names = array_keys( $clean );

		// Within each part, the order they were added in
		usort( $names, static fn( $a, $b ) => $part( $a ) <=> $part( $b ) ?: $place[ $a ] <=> $place[ $b ] );

		return array_combine( $names, array_map( static fn( $name ) => $clean[ $name ], $names ) ) ?: [];
	}

	/**
	 * The preset Add New starts with: 'contact', or a theme's (remaily_default_preset)
	 *
	 * @param array|null $presets Presets (null = all)
	 *
	 * @return string
	 */
	public static function default_name( $presets = null ) {
		$presets = $presets ?? self::all();
		$name    = (string) apply_filters( 'remaily_default_preset', 'contact' );

		return isset( $presets[ $name ] ) ? $name : (string) ( isset( $presets['contact'] ) ? 'contact' : array_key_first( $presets ) );
	}

	/**
	 * A new form from a preset
	 *
	 * @param string $name  Preset ('' or unknown: Add New's, default_name())
	 * @param string $title The form's title ('' = the preset's)
	 *
	 * @return int|\WP_Error Form ID
	 */
	public static function create( $name = '', $title = '' ) {
		$presets = self::all();
		$preset  = $presets[ $name ] ?? $presets[ self::default_name( $presets ) ] ?? null;

		if ( !$preset ) {
			return new \WP_Error( 'remaily_no_preset', __( 'There is no form to start from.', 'remaily' ) );
		}

		$id = wp_insert_post( [
			'post_type'    => PostType::NAME,
			'post_status'  => 'publish',
			'post_title'   => $title ?: $preset['title'],
			'post_content' => $preset['template'],
		], true );

		if ( !is_wp_error( $id ) ) {
			Config::save( $id, $preset['config'] );
		}

		return $id;
	}

	/**
	 * What the editor offers on a new form: [ { name, title, description, template, config } ], none once it is saved
	 *
	 * @param int $id Form ID
	 *
	 * @return array
	 */
	public static function editor( $id ) {
		$presets = self::all();

		if ( count( $presets ) < 2 || !get_post_meta( $id, self::NEW_META, true ) ) {
			return [];
		}

		$list = [];

		foreach ( $presets as $name => $preset ) {
			// The shape the editor keeps a form's config in, as Config::get() gives it
			$config = Config::merge( Config::defaults(), Config::upgrade( Config::sanitize( $preset['config'] ) ) );

			foreach ( [ 'fields', 'groups', 'messages', 'addons', 'style' ] as $key ) {
				$config[ $key ] = (object) $config[ $key ];
			}

			$list[] = [ 'name' => $name, 'title' => $preset['title'], 'description' => $preset['description'], 'group' => $preset['group'], 'template' => $preset['template'], 'config' => $config ];
		}

		return $list;
	}

	/**
	 * Re:Maily's own, every field type among them: a contact form, a quote in steps, a callback, feedback, an event
	 * sign-up, a job application, an order with a payment
	 *
	 * @return array
	 */
	private static function built_in() {
		$label = static fn( $text, $token, $required = false ) => sprintf( "<label>\n\t%s%s\n\t%s\n</label>", esc_html( $text ), $required ? ' *' : '', $token );
		$row   = static fn( ...$labels ) => "<div class=\"remaily-row\">\n" . implode( "\n", $labels ) . "\n</div>";
		// Every message as a list of its fields
		$mail  = static fn( $subject ) => [ 'subject' => '[_site_title] ' . $subject, 'body' => "[_all_fields]\n\n-- \n" . __( 'Sent from [_site_title] ([_url]).', 'remaily' ) ];
		$send  = static fn( $label ) => [ 'type' => 'submit', 'label' => $label ];

		$starter = Starter::get();

		return [
			'contact'     => [
				'title'       => __( 'Contact form', 'remaily' ),
				'description' => __( 'Name, email, subject and message.', 'remaily' ),
			] + $starter,

			'quote'       => [
				'title'       => __( 'Quote in steps', 'remaily' ),
				'description' => __( 'A price request in three steps: a slider, photos, a step skipped by a condition, and where the visitor came from.', 'remaily' ),
				'template'    => implode( "\n", [
					'[[service:progress]]',
					'[[group:service]]',
					'<h3>' . esc_html__( 'What do you need?', 'remaily' ) . '</h3>',
					'<fieldset><legend>' . esc_html__( 'Service', 'remaily' ) . '</legend>[[service_kind]]</fieldset>',
					$label( __( 'Rooms', 'remaily' ), '[[rooms]]' ),
					$label( __( 'Photos of the place (optional)', 'remaily' ), '[[photos]]' ),
					'[[/group]]',
					'[[group:extras]]',
					'<h3>' . esc_html__( 'Anything else?', 'remaily' ) . '</h3>',
					'<fieldset><legend>' . esc_html__( 'Extras', 'remaily' ) . '</legend>[[extras_pick]]</fieldset>',
					'[[/group]]',
					'[[group:details]]',
					'<h3>' . esc_html__( 'Your details', 'remaily' ) . '</h3>',
					$row( $label( __( 'Your name', 'remaily' ), '[[your_name]]', true ), $label( __( 'Email', 'remaily' ), '[[your_email]]', true ) ),
					$row( $label( __( 'Preferred date', 'remaily' ), '[[when]]' ), $label( __( 'How did you hear about us?', 'remaily' ), '[[heard]]' ) ),
					'[[agree]]',
					'[[ref]]',
					'[[/group]]',
					'[[service:back]] [[service:next]] [[submit]]',
					'[[response]]',
				] ),
				'config'      => [
					'fields' => [
						'service_kind' => [ 'type' => 'radio', 'required' => true, 'options' => [ [ 'value' => 'home', 'label' => __( 'Home cleaning', 'remaily' ) ], [ 'value' => 'office', 'label' => __( 'Office cleaning', 'remaily' ) ] ] ],
						'rooms'        => [ 'type' => 'range', 'min' => '1', 'max' => '10', 'step' => '1', 'format' => __( '{value} rooms', 'remaily' ) ],
						'extras_pick'  => [ 'type' => 'checkbox', 'options' => [ [ 'value' => 'windows', 'label' => __( 'Windows', 'remaily' ) ], [ 'value' => 'oven', 'label' => __( 'Oven', 'remaily' ) ], [ 'value' => 'fridge', 'label' => __( 'Fridge', 'remaily' ) ] ] ],
						'your_name'    => [ 'type' => 'text', 'required' => true, 'autocomplete' => 'name' ],
						'your_email'   => [ 'type' => 'email', 'required' => true, 'autocomplete' => 'email' ],
						'photos'       => [ 'type' => 'file', 'accept' => 'jpg, jpeg, png, webp', 'max_size' => '5', 'multiple' => true ],
						'when'         => [ 'type' => 'date', 'min' => 'today+1' ],
						'heard'        => [ 'type' => 'select', 'options' => [ [ 'value' => 'search', 'label' => __( 'A search', 'remaily' ) ], [ 'value' => 'friend', 'label' => __( 'A friend', 'remaily' ) ], [ 'value' => 'social', 'label' => __( 'Social media', 'remaily' ) ], [ 'value' => 'other', 'label' => __( 'Somewhere else', 'remaily' ) ] ] ],
						'agree'        => [ 'type' => 'acceptance', 'content' => __( 'I agree that you contact me about this quote.', 'remaily' ) ],
						// Where the visitor came from: ?ref=… in the link, else direct
						'ref'          => [ 'type' => 'hidden', 'default' => '{get:ref|direct}' ],
						'submit'       => $send( __( 'Get my quote', 'remaily' ) ),
					],
					'groups' => [
						'service' => [ 'step' => true, 'title' => __( 'Service', 'remaily' ), 'next' => __( 'Next: {next_title}', 'remaily' ), 'back' => __( 'Back', 'remaily' ) ],
						// Home only: an office skips it
						'extras'  => [ 'step' => true, 'title' => __( 'Extras', 'remaily' ), 'rules' => [ [ 'field' => 'service_kind', 'op' => 'is', 'value' => 'home' ] ] ],
						'details' => [ 'step' => true, 'title' => __( 'Your details', 'remaily' ) ],
					],
					'mail'   => $mail( __( 'Quote request', 'remaily' ) ),
				],
			],

			'callback'    => [
				'title'       => __( 'Call me back', 'remaily' ),
				'description' => __( 'A name, a phone number with its country and a time to call.', 'remaily' ),
				'template'    => implode( "\n", [
					$label( __( 'Your name', 'remaily' ), '[[your_name]]', true ),
					$label( __( 'Phone', 'remaily' ), '[[phone]]', true ),
					$row( $label( __( 'Day', 'remaily' ), '[[day]]' ), $label( __( 'Time', 'remaily' ), '[[call_time]]' ) ),
					'[[page]]',
					'[[submit]]',
					'[[response]]',
				] ),
				'config'      => [
					'fields' => [
						'your_name' => [ 'type' => 'text', 'required' => true, 'autocomplete' => 'name' ],
						'phone'     => [ 'type' => 'tel', 'required' => true, 'mask' => 'pick' ],
						'day'       => [ 'type' => 'date', 'min' => 'today' ],
						'call_time' => [ 'type' => 'time', 'min' => '09:00', 'max' => '18:00', 'step' => '30' ],
						// The page they asked from
						'page'      => [ 'type' => 'hidden', 'default' => '{page_title}: {page_url}' ],
						'submit'    => $send( __( 'Call me back', 'remaily' ) ),
					],
					'mail'   => $mail( __( 'Callback request', 'remaily' ) ),
				],
			],

			'feedback'    => [
				'title'       => __( 'Feedback', 'remaily' ),
				'description' => __( 'Stars, a yes or no and a few words, with an email only if they want an answer.', 'remaily' ),
				'template'    => implode( "\n", [
					'<p>' . esc_html__( 'How was it?', 'remaily' ) . ' [[stars]]</p>',
					'<fieldset><legend>' . esc_html__( 'Would you recommend us?', 'remaily' ) . '</legend>[[recommend]]</fieldset>',
					$label( __( 'What should we know?', 'remaily' ), "[[message]]\n\t[[left]]" ),
					$label( __( 'Email, for an answer', 'remaily' ), '[[your_email]]' ),
					'[[submit]]',
					'[[response]]',
				] ),
				'config'      => [
					'fields' => [
						'stars'      => [ 'type' => 'rating', 'stars' => 5, 'required' => true ],
						'recommend'  => [ 'type' => 'radio', 'options' => [ [ 'value' => 'yes', 'label' => __( 'Yes', 'remaily' ) ], [ 'value' => 'maybe', 'label' => __( 'Maybe', 'remaily' ) ], [ 'value' => 'no', 'label' => __( 'No', 'remaily' ) ] ] ],
						'message'    => [ 'type' => 'textarea', 'rows' => 4, 'maxlength' => 500 ],
						'left'       => [ 'type' => 'count', 'source' => 'message', 'format' => __( '{left} characters left', 'remaily' ) ],
						'your_email' => [ 'type' => 'email', 'autocomplete' => 'email' ],
						'submit'     => $send( __( 'Send feedback', 'remaily' ) ),
					],
					'mail'   => $mail( __( 'Feedback', 'remaily' ) ),
				],
			],

			'event'       => [
				'title'       => __( 'Event sign-up', 'remaily' ),
				'description' => __( 'A ticket, guests, the email typed twice, a greeting as they type and a question bots can\'t answer.', 'remaily' ),
				'template'    => implode( "\n", [
					$label( __( 'Your name', 'remaily' ), "[[your_name]]\n\t[[hello]]", true ),
					$row( $label( __( 'Email', 'remaily' ), '[[your_email]]', true ), $label( __( 'Email again', 'remaily' ), '[[email_again]]', true ) ),
					$row( $label( __( 'Country', 'remaily' ), '[[country]]' ), $label( __( 'Ticket', 'remaily' ), '[[ticket]]', true ) ),
					$label( __( 'Guests with you', 'remaily' ), '[[guests]]' ),
					$label( __( 'Quick check', 'remaily' ), '[[check]]', true ),
					'[[agree]]',
					'[[submit]]',
					'[[response]]',
				] ),
				'config'      => [
					'fields' => [
						'your_name'   => [ 'type' => 'text', 'required' => true, 'autocomplete' => 'name' ],
						'hello'       => [ 'type' => 'output', 'source' => 'your_name', 'format' => __( 'See you there, {value}!', 'remaily' ) ],
						'your_email'  => [ 'type' => 'email', 'required' => true, 'autocomplete' => 'email' ],
						'email_again' => [ 'type' => 'confirm', 'required' => true, 'source' => 'your_email' ],
						'country'     => [ 'type' => 'country' ],
						'ticket'      => [ 'type' => 'select', 'required' => true, 'options' => [ [ 'value' => 'standard', 'label' => __( 'Standard', 'remaily' ) ], [ 'value' => 'vip', 'label' => __( 'VIP', 'remaily' ) ], [ 'value' => 'online', 'label' => __( 'Online', 'remaily' ) ] ] ],
						'guests'      => [ 'type' => 'number', 'min' => 0, 'max' => 5, 'default' => '0' ],
						'check'       => [ 'type' => 'quiz', 'questions' => [ [ 'question' => __( '2 + 3 = ?', 'remaily' ), 'answer' => '5' ], [ 'question' => __( 'The color of the sky on a clear day?', 'remaily' ), 'answer' => __( 'blue', 'remaily' ) ] ] ],
						'agree'       => [ 'type' => 'acceptance', 'content' => __( 'I agree that you keep my details until the event is over.', 'remaily' ) ],
						'submit'      => $send( __( 'Sign me up', 'remaily' ) ),
					],
					'mail'   => $mail( __( 'Event sign-up', 'remaily' ) ),
				],
			],

			'job'         => [
				'title'       => __( 'Job application', 'remaily' ),
				'description' => __( 'A position, a portfolio link, a CV to upload, a start date and a cover letter with a count.', 'remaily' ),
				'template'    => implode( "\n", [
					$row( $label( __( 'Your name', 'remaily' ), '[[your_name]]', true ), $label( __( 'Email', 'remaily' ), '[[your_email]]', true ) ),
					$row( $label( __( 'Phone', 'remaily' ), '[[phone]]' ), $label( __( 'Portfolio or LinkedIn', 'remaily' ), '[[portfolio]]' ) ),
					$row( $label( __( 'Position', 'remaily' ), '[[position]]', true ), $label( __( 'You can start on', 'remaily' ), '[[start]]' ) ),
					$label( __( 'Your CV (PDF)', 'remaily' ), '[[cv]]', true ),
					$label( __( 'Why you?', 'remaily' ), "[[cover]]\n\t[[cover_left]]" ),
					'[[agree]]',
					'[[submit]]',
					'[[response]]',
				] ),
				'config'      => [
					'fields' => [
						'your_name'  => [ 'type' => 'text', 'required' => true, 'autocomplete' => 'name' ],
						'your_email' => [ 'type' => 'email', 'required' => true, 'autocomplete' => 'email' ],
						'phone'      => [ 'type' => 'tel', 'mask' => 'pick', 'autocomplete' => 'tel' ],
						'portfolio'  => [ 'type' => 'url', 'placeholder' => 'https://' ],
						'position'   => [ 'type' => 'select', 'required' => true, 'options' => [ [ 'value' => 'design', 'label' => __( 'Designer', 'remaily' ) ], [ 'value' => 'dev', 'label' => __( 'Developer', 'remaily' ) ], [ 'value' => 'support', 'label' => __( 'Support', 'remaily' ) ] ] ],
						'start'      => [ 'type' => 'date', 'min' => 'today' ],
						'cv'         => [ 'type' => 'file', 'required' => true, 'accept' => 'pdf', 'max_size' => '5' ],
						'cover'      => [ 'type' => 'textarea', 'rows' => 5, 'maxlength' => 1500 ],
						'cover_left' => [ 'type' => 'count', 'source' => 'cover', 'format' => __( '{left} characters left', 'remaily' ) ],
						'agree'      => [ 'type' => 'acceptance', 'content' => __( 'I agree that you keep my application for six months.', 'remaily' ) ],
						'submit'     => $send( __( 'Apply', 'remaily' ) ),
					],
					'mail'   => $mail( __( 'Job application', 'remaily' ) ),
				],
			],

			'order'       => [
				'title'       => __( 'Order and pay', 'remaily' ),
				'description' => __( 'A plan picked and paid with Stripe or PayPal before the order goes. Needs your keys in Settings → Payments.', 'remaily' ),
				'template'    => implode( "\n", [
					'<fieldset><legend>' . esc_html__( 'Your plan', 'remaily' ) . '</legend>[[plan]]</fieldset>',
					$row( $label( __( 'Your name', 'remaily' ), '[[your_name]]', true ), $label( __( 'Email', 'remaily' ), '[[your_email]]', true ) ),
					$label( __( 'Country', 'remaily' ), '[[country]]', true ),
					'[[terms]]',
					'[[payment]]',
					'[[submit]]',
					'[[response]]',
				] ),
				'config'      => [
					'fields' => [
						'plan'       => [ 'type' => 'radio', 'required' => true, 'options' => [ [ 'value' => '29', 'label' => __( 'Basic: $29', 'remaily' ) ], [ 'value' => '59', 'label' => __( 'Pro: $59', 'remaily' ) ], [ 'value' => '99', 'label' => __( 'Team: $99', 'remaily' ) ] ] ],
						'your_name'  => [ 'type' => 'text', 'required' => true, 'autocomplete' => 'name' ],
						'your_email' => [ 'type' => 'email', 'required' => true, 'autocomplete' => 'email' ],
						'country'    => [ 'type' => 'country', 'required' => true ],
						'terms'      => [ 'type' => 'acceptance', 'content' => __( 'I agree to the terms of sale.', 'remaily' ) ],
						// The amount is the plan's value
						'payment'    => [ 'type' => 'payment', 'amount_field' => 'plan', 'currency' => 'usd' ],
						'submit'     => $send( __( 'Pay and order', 'remaily' ) ),
					],
					'mail'   => $mail( __( 'New order', 'remaily' ) ),
				],
			],
		];
	}
}
