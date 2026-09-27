<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Field_Library {
	const OPTION_NAME              = 'ybpcxf_field_library';
	const STANDARD_OVERRIDES_NAME = 'ybpcxf_field_library_standard_overrides';

	private static $registered      = array();
	private static $core_registered = false;

	public static function register_core() {
		if ( self::$core_registered ) {
			return;
		}
		self::$core_registered = true;

		$core = array(
			'full_name' => array(
				'label' => __( 'Full name', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'full_name',
			),
			'last_name' => array(
				'label' => __( 'Last name', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'last_name',
			),
			'first_name' => array(
				'label' => __( 'First name', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'first_name',
			),
			'full_name_kana' => array(
				'label' => __( 'Full name (Kana)', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'full_name_kana',
			),
			'last_name_kana' => array(
				'label' => __( 'Last name (Kana)', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'last_name_kana',
			),
			'first_name_kana' => array(
				'label' => __( 'First name (Kana)', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'first_name_kana',
			),
			'phone' => array(
				'label' => __( 'Telephone', 'ybp-cx-form' ),
				'type'  => 'tel',
				'key'   => 'phone',
			),
			'mobile' => array(
				'label' => __( 'Mobile phone', 'ybp-cx-form' ),
				'type'  => 'tel',
				'key'   => 'mobile',
			),
			'company' => array(
				'label' => __( 'Company', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'company',
			),
			'department' => array(
				'label' => __( 'Department', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'department',
			),
			'postal_code' => array(
				'label' => __( 'Postal code', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'postal_code',
			),
			'prefecture' => array(
				'label' => __( 'Prefecture / State', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'prefecture',
			),
			'city' => array(
				'label' => __( 'City', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'city',
			),
			'address_1' => array(
				'label' => __( 'Street address', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'address_1',
			),
			'address_2' => array(
				'label' => __( 'Building / Room', 'ybp-cx-form' ),
				'type'  => 'text',
				'key'   => 'address_2',
			),
			'birth_date' => array(
				'label' => __( 'Date of birth', 'ybp-cx-form' ),
				'type'  => 'date',
				'key'   => 'birth_date',
			),
		);

		foreach ( $core as $id => $args ) {
			self::register( $id, $args );
		}
	}

	public static function register( $id, $args = array() ) {
		$id = sanitize_key( $id );
		if ( '' === $id ) {
			return false;
		}

		$defaults = array(
			'label'          => $id,
			'type'           => 'text',
			'key'            => $id,
			'placeholder'    => '',
			'description'    => '',
			'choices'        => '',
			'width'          => '100',
			'label_position' => 'top',
			'required'       => 0,
			'group'          => 'standard',
		);
		$args = wp_parse_args( $args, $defaults );
		$args['type']           = sanitize_key( $args['type'] );
		$args['key']            = sanitize_key( $args['key'] );
		$args['label_position'] = self::sanitize_label_position( $args['label_position'] );
		$args['width']          = self::sanitize_width( $args['width'] );

		if ( '' === $args['type'] || '' === $args['key'] ) {
			return false;
		}

		self::$registered[ $id ] = $args;
		return true;
	}

	public static function get_registered() {
		self::register_core();
		$registered = apply_filters( 'ybpcxf_field_library_definitions', self::$registered );
		$registered = is_array( $registered ) ? $registered : array();
		$overrides  = get_option( self::STANDARD_OVERRIDES_NAME, array() );
		$overrides  = is_array( $overrides ) ? $overrides : array();

		foreach ( $registered as $id => $definition ) {
			if ( ! is_array( $definition ) ) {
				continue;
			}
			$id = sanitize_key( $id );
			if ( isset( $overrides[ $id ] ) && is_array( $overrides[ $id ] ) ) {
				$fixed = array(
					'type'  => $definition['type'] ?? 'text',
					'key'   => $definition['key'] ?? $id,
					'group' => $definition['group'] ?? 'standard',
				);
				$definition = wp_parse_args( $overrides[ $id ], $definition );
				$definition = array_merge( $definition, $fixed );
			}
			$definition['group'] = 'standard';
			$registered[ $id ]   = $definition;
		}

		return $registered;
	}

	public static function get_custom() {
		$custom = get_option( self::OPTION_NAME, array() );
		return is_array( $custom ) ? $custom : array();
	}

	public static function get_all() {
		$all = self::get_registered();
		foreach ( self::get_custom() as $id => $args ) {
			$id = sanitize_key( $id );
			if ( '' === $id || ! is_array( $args ) || isset( $all[ $id ] ) ) {
				continue;
			}
			$args['group'] = 'custom';
			$all[ $id ]    = $args;
		}
		return $all;
	}

	public static function get( $id ) {
		$id  = sanitize_key( $id );
		$all = self::get_all();
		return isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : null;
	}

	public static function is_standard( $id ) {
		$id = sanitize_key( $id );
		return isset( self::get_registered()[ $id ] );
	}

	public static function make_custom_id( $key ) {
		$key = sanitize_key( $key );
		if ( '' === $key ) {
			return '';
		}
		return 'custom_' . substr( md5( $key ), 0, 12 );
	}

	public static function create_custom( $args ) {
		$types = YBPCXF_Field_Types::get_all();
		$type  = sanitize_key( $args['type'] ?? 'text' );
		if ( ! isset( $types[ $type ] ) || empty( $types[ $type ]['input'] ) ) {
			return false;
		}

		$key = 'field_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
		$id  = self::make_custom_id( $key );
		if ( '' === $id ) {
			return false;
		}

		$custom        = self::get_custom();
		$custom[ $id ] = self::sanitize_definition( $args, $type, $key, 'custom' );
		update_option( self::OPTION_NAME, $custom, false );
		return $id;
	}

	public static function update_item( $id, $args ) {
		$id = sanitize_key( $id );
		if ( '' === $id ) {
			return false;
		}

		if ( self::is_standard( $id ) ) {
			$registered = self::get_registered();
			$base       = $registered[ $id ] ?? array();
			$override   = self::sanitize_definition( $args, $base['type'] ?? 'text', $base['key'] ?? $id, 'standard' );
			unset( $override['type'], $override['key'], $override['group'] );
			$overrides        = get_option( self::STANDARD_OVERRIDES_NAME, array() );
			$overrides        = is_array( $overrides ) ? $overrides : array();
			$overrides[ $id ] = $override;
			update_option( self::STANDARD_OVERRIDES_NAME, $overrides, false );
			return true;
		}

		$custom = self::get_custom();
		if ( ! isset( $custom[ $id ] ) || ! is_array( $custom[ $id ] ) ) {
			return false;
		}
		$current = $custom[ $id ];
		$type    = sanitize_key( $current['type'] ?? 'text' );
		$key     = sanitize_key( $current['key'] ?? '' );
		if ( 0 === self::usage_count( $id ) ) {
			$candidate_type = sanitize_key( $args['type'] ?? $type );
			$types          = YBPCXF_Field_Types::get_all();
			if ( isset( $types[ $candidate_type ] ) && ! empty( $types[ $candidate_type ]['input'] ) ) {
				$type = $candidate_type;
			}
		}
		$custom[ $id ] = self::sanitize_definition( $args, $type, $key, 'custom' );
		update_option( self::OPTION_NAME, $custom, false );
		return true;
	}

	public static function delete_custom( $id ) {
		$id = sanitize_key( $id );
		if ( '' === $id || self::is_standard( $id ) || self::usage_count( $id ) > 0 ) {
			return false;
		}
		$custom = self::get_custom();
		if ( ! isset( $custom[ $id ] ) ) {
			return false;
		}
		unset( $custom[ $id ] );
		update_option( self::OPTION_NAME, $custom, false );
		return true;
	}

	public static function usage_forms( $id ) {
		$id = sanitize_key( $id );
		if ( '' === $id ) {
			return array();
		}

		$form_ids = get_posts(
			array(
				'post_type'      => 'ybpcxf_form',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$used = array();
		foreach ( $form_ids as $form_id ) {
			$fields = get_post_meta( $form_id, '_ybpcxf_fields', true );
			if ( ! is_array( $fields ) ) {
				continue;
			}
			foreach ( $fields as $field ) {
				if ( is_array( $field ) && $id === sanitize_key( $field['library_id'] ?? '' ) ) {
					$used[] = absint( $form_id );
					break;
				}
			}
		}
		return array_values( array_unique( $used ) );
	}

	public static function usage_count( $id ) {
		return count( self::usage_forms( $id ) );
	}

	public static function remember_custom_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return;
		}

		$types   = YBPCXF_Field_Types::get_all();
		$custom  = self::get_custom();
		$changed = false;

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! empty( $field['standard'] ) ) {
				continue;
			}
			if ( ! empty( $field['group_id'] ) && ! empty( $field['group_type'] ) && empty( $field['library_id'] ) ) {
				continue;
			}

			$type = sanitize_key( $field['type'] ?? '' );
			$key  = sanitize_key( $field['key'] ?? '' );
			if ( '' === $key || ! isset( $types[ $type ] ) || empty( $types[ $type ]['input'] ) ) {
				continue;
			}

			$library_id = sanitize_key( $field['library_id'] ?? '' );
			if ( '' === $library_id ) {
				$library_id = self::make_custom_id( $key );
			}
			if ( '' === $library_id || 0 !== strpos( $library_id, 'custom_' ) || isset( $custom[ $library_id ] ) ) {
				continue;
			}

			$custom[ $library_id ] = self::sanitize_definition( $field, $type, $key, 'custom' );
			$changed               = true;
		}

		if ( $changed ) {
			update_option( self::OPTION_NAME, $custom, false );
		}
	}

	private static function sanitize_definition( $args, $type, $key, $group ) {
		$args = is_array( $args ) ? $args : array();
		return array(
			'label'          => sanitize_text_field( $args['label'] ?? '' ),
			'type'           => sanitize_key( $type ),
			'key'            => sanitize_key( $key ),
			'placeholder'    => sanitize_text_field( $args['placeholder'] ?? '' ),
			'description'    => sanitize_text_field( $args['description'] ?? '' ),
			'choices'        => sanitize_textarea_field( $args['choices'] ?? '' ),
			'width'          => self::sanitize_width( $args['width'] ?? '100' ),
			'label_position' => self::sanitize_label_position( $args['label_position'] ?? 'top' ),
			'required'       => ! empty( $args['required'] ) ? 1 : 0,
			'group'          => $group,
		);
	}

	private static function sanitize_width( $width ) {
		$width = (string) $width;
		return in_array( $width, array( '100', '75', '66', '50', '33', '25' ), true ) ? $width : '100';
	}

	private static function sanitize_label_position( $position ) {
		$position = (string) $position;
		return in_array( $position, array( 'top', 'left', 'hidden' ), true ) ? $position : 'top';
	}
}
