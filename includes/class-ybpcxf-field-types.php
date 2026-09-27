<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Field_Types {
	private static $types = array();
	private static $core_registered = false;

	public static function register_core() {
		if ( self::$core_registered ) {
			return;
		}
		self::$core_registered = true;

		$core = array(
			'text' => array(
				'label'       => __( 'Text', 'ybp-cx-form' ),
				'description' => __( 'A single-line text input field.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'designer'    => array( 'w' => 18, 'h' => 4, 'min_w' => 8, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'email' => array(
				'label'       => __( 'Email', 'ybp-cx-form' ),
				'description' => __( 'A field for entering an email address.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_email',
				'designer'    => array( 'w' => 22, 'h' => 4, 'min_w' => 10, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'tel' => array(
				'label'       => __( 'Telephone', 'ybp-cx-form' ),
				'description' => __( 'A field for entering a telephone number.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'designer'    => array( 'w' => 16, 'h' => 4, 'min_w' => 8, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'url' => array(
				'label'       => __( 'URL', 'ybp-cx-form' ),
				'description' => __( 'A field for entering a website URL.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'esc_url_raw',
				'designer'    => array( 'w' => 24, 'h' => 4, 'min_w' => 10, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'number' => array(
				'label'       => __( 'Number', 'ybp-cx-form' ),
				'description' => __( 'A field for entering a number.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'designer'    => array( 'w' => 10, 'h' => 4, 'min_w' => 6, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'date' => array(
				'label'       => __( 'Date', 'ybp-cx-form' ),
				'description' => __( 'A field for selecting or entering a date.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'designer'    => array( 'w' => 14, 'h' => 4, 'min_w' => 10, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'textarea' => array(
				'label'       => __( 'Textarea', 'ybp-cx-form' ),
				'description' => __( 'A multi-line field for longer text.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_textarea_field',
				'designer'    => array( 'w' => 28, 'h' => 10, 'min_w' => 12, 'min_h' => 6, 'label_w' => 8, 'label_h' => 2 ),
			),
			'select' => array(
				'label'       => __( 'Select', 'ybp-cx-form' ),
				'description' => __( 'A dropdown for selecting one option.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'choices'     => true,
				'designer'    => array( 'w' => 18, 'h' => 4, 'min_w' => 8, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
			),
			'radio' => array(
				'label'       => __( 'Radio buttons', 'ybp-cx-form' ),
				'description' => __( 'Options that allow one selection.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'choices'     => true,
				'designer'    => array( 'w' => 24, 'h' => 6, 'min_w' => 12, 'min_h' => 4, 'label_w' => 8, 'label_h' => 2 ),
			),
			'checkboxes' => array(
				'label'       => __( 'Checkboxes', 'ybp-cx-form' ),
				'description' => __( 'Options that allow multiple selections.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => array( __CLASS__, 'sanitize_array' ),
				'choices'     => true,
				'designer'    => array( 'w' => 24, 'h' => 6, 'min_w' => 12, 'min_h' => 4, 'label_w' => 8, 'label_h' => 2 ),
			),
			'acceptance' => array(
				'label'       => __( 'Acceptance', 'ybp-cx-form' ),
				'description' => __( 'A checkbox for agreement or consent.', 'ybp-cx-form' ),
				'input'       => true,
				'sanitize_cb' => 'sanitize_text_field',
				'designer'    => array( 'w' => 24, 'h' => 4, 'min_w' => 10, 'min_h' => 3, 'label_w' => 0, 'label_h' => 0 ),
			),
			'heading' => array(
				'label'       => __( 'Heading', 'ybp-cx-form' ),
				'description' => __( 'Adds a heading inside the form.', 'ybp-cx-form' ),
				'input'       => false,
				'designer'    => array( 'w' => 28, 'h' => 4, 'min_w' => 8, 'min_h' => 2, 'label_w' => 0, 'label_h' => 0 ),
			),
			'paragraph' => array(
				'label'       => __( 'Text block', 'ybp-cx-form' ),
				'description' => __( 'Adds explanatory text inside the form.', 'ybp-cx-form' ),
				'input'       => false,
				'content'     => true,
				'designer'    => array( 'w' => 30, 'h' => 8, 'min_w' => 10, 'min_h' => 4, 'label_w' => 0, 'label_h' => 0 ),
			),
			'divider' => array(
				'label'       => __( 'Divider', 'ybp-cx-form' ),
				'description' => __( 'Adds a visual separator inside the form.', 'ybp-cx-form' ),
				'input'       => false,
				'designer'    => array( 'w' => 30, 'h' => 2, 'min_w' => 4, 'min_h' => 1, 'label_w' => 0, 'label_h' => 0 ),
			),
			'rowbreak' => array(
				'label'       => __( 'New row', 'ybp-cx-form' ),
				'description' => __( 'Forces the next item to start on a new row.', 'ybp-cx-form' ),
				'input'       => false,
				'designer'    => array( 'w' => 1, 'h' => 2, 'min_w' => 1, 'min_h' => 1, 'label_w' => 0, 'label_h' => 0 ),
			),
			'label' => array(
				'label'       => __( 'Label', 'ybp-cx-form' ),
				'description' => __( 'Adds an independent label or short text.', 'ybp-cx-form' ),
				'input'       => false,
				'designer'    => array( 'w' => 10, 'h' => 2, 'min_w' => 2, 'min_h' => 1, 'label_w' => 0, 'label_h' => 0 ),
			),
			'spacer' => array(
				'label'       => __( 'Spacer', 'ybp-cx-form' ),
				'description' => __( 'Adds adjustable empty space.', 'ybp-cx-form' ),
				'input'       => false,
				'designer'    => array( 'w' => 8, 'h' => 4, 'min_w' => 1, 'min_h' => 1, 'label_w' => 0, 'label_h' => 0 ),
			),
		);

		foreach ( $core as $type => $args ) {
			self::register( $type, $args );
		}
	}

	public static function register( $type, $args = array() ) {
		$type = sanitize_key( $type );
		if ( '' === $type ) {
			return false;
		}

		$defaults = array(
			'label'       => $type,
			'description' => '',
			'input'       => true,
			'sanitize_cb' => 'sanitize_text_field',
			'choices'     => false,
			'content'     => false,
			'render_cb'   => null,
			'validate_cb' => null,
			'designer'    => array( 'w' => 18, 'h' => 4, 'min_w' => 8, 'min_h' => 3, 'label_w' => 8, 'label_h' => 2 ),
		);
		self::$types[ $type ] = wp_parse_args( $args, $defaults );
		return true;
	}

	public static function get_all() {
		self::register_core();
		return apply_filters( 'ybpcxf_field_types', self::$types );
	}

	public static function get( $type ) {
		$types = self::get_all();
		return isset( $types[ $type ] ) ? $types[ $type ] : null;
	}

	public static function sanitize_array( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'sanitize_text_field', wp_unslash( $value ) ), 'strlen' ) );
	}
}
