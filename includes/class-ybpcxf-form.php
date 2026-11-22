<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Form {
	private $id;
	private $post;
	private $settings;
	private $fields;

	public function __construct( $form_id ) {
		$this->id   = absint( $form_id );
		$this->post = get_post( $this->id );
	}

	public function get_id() {
		return $this->id;
	}

	public function get_title() {
		return $this->post ? get_the_title( $this->post ) : '';
	}

	public function get_post() {
		return $this->post;
	}

	public static function get_standard_field_definitions() {
		$email_defaults = get_option( 'ybpcxf_email_field_defaults', array() );
		$email_defaults = is_array( $email_defaults ) ? $email_defaults : array();
		$email_definition = wp_parse_args(
			$email_defaults,
			array(
				'label'          => __( 'Email', 'ybp-cx-form' ),
				'placeholder'    => '',
				'description'    => '',
				'choices'        => '',
				'width'          => '100',
				'label_position' => 'top',
				'required'       => 1,
			)
		);

		$fields = array(
			'email' => array(
				'standard'       => 'email',
				'library_id'     => '',
				'type'           => 'email',
				'key'            => 'email',
				'label'          => sanitize_text_field( $email_definition['label'] ),
				'placeholder'    => sanitize_text_field( $email_definition['placeholder'] ),
				'description'    => sanitize_text_field( $email_definition['description'] ),
				'choices'        => '',
				'content'        => '',
				'width'          => in_array( (string) $email_definition['width'], array( '100', '75', '66', '50', '33', '25' ), true ) ? (string) $email_definition['width'] : '100',
				'label_position' => in_array( (string) $email_definition['label_position'], array( 'top', 'left', 'hidden' ), true ) ? (string) $email_definition['label_position'] : 'top',
				'required'       => ! empty( $email_definition['required'] ) ? 1 : 0,
			),
		);

		return apply_filters( 'ybpcxf_standard_fields', $fields );
	}

	public static function ensure_standard_fields( $fields ) {
		$fields      = is_array( $fields ) ? array_values( $fields ) : array();
		$definitions = self::get_standard_field_definitions();

		foreach ( $definitions as $standard_id => $definition ) {
			$standard_id = sanitize_key( $standard_id );
			if ( '' === $standard_id || ! is_array( $definition ) ) {
				continue;
			}

			$definition = wp_parse_args(
				$definition,
				array(
					'standard'    => $standard_id,
					'library_id'  => '',
					'type'        => 'text',
					'key'         => $standard_id,
					'label'       => '',
					'placeholder' => '',
					'description' => '',
					'choices'     => '',
					'content'     => '',
					'width'          => '100',
					'label_position' => 'top',
					'required'       => 0,
				)
			);
			$definition['standard'] = $standard_id;
			$definition['type']     = sanitize_key( $definition['type'] );
			$definition['key']      = sanitize_key( $definition['key'] );

			$matched = false;
			foreach ( $fields as $index => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}

				$field_standard = sanitize_key( $field['standard'] ?? '' );
				$field_key      = sanitize_key( $field['key'] ?? '' );
				$field_type     = sanitize_key( $field['type'] ?? '' );
				if ( $standard_id !== $field_standard && ( $definition['key'] !== $field_key || $definition['type'] !== $field_type ) ) {
					continue;
				}

				$fields[ $index ]             = wp_parse_args( $field, $definition );
				$fields[ $index ]['standard']   = $standard_id;
				$fields[ $index ]['library_id'] = '';
				$fields[ $index ]['type']     = $definition['type'];
				$fields[ $index ]['key']      = $definition['key'];
				$matched                      = true;
				break;
			}

			if ( ! $matched ) {
				array_unshift( $fields, $definition );
			}
		}

		return $fields;
	}

	public function get_fields() {
		if ( null !== $this->fields ) {
			return $this->fields;
		}
		$fields       = get_post_meta( $this->id, '_ybpcxf_fields', true );
		$this->fields = is_array( $fields ) ? $fields : array();
		$this->fields = apply_filters( 'ybpcxf_form_fields', $this->fields, $this->id );
		$this->fields = self::ensure_standard_fields( $this->fields );
		return $this->fields;
	}

	public static function get_default_settings() {
		$mail_defaults = class_exists( 'YBPCXF_Mail_Settings' ) ? YBPCXF_Mail_Settings::get() : array();
		$admin_to       = $mail_defaults['admin_to'] ?? get_option( 'admin_email' );
		$from_name      = $mail_defaults['from_name'] ?? get_bloginfo( 'name' );
		$from_email     = $mail_defaults['from_email'] ?? get_option( 'admin_email' );
		$reply_to_email = $mail_defaults['reply_to_email'] ?? get_option( 'admin_email' );

		return array(
			'dedicated_page'         => 1,
			'confirmation_enabled'   => 1,
			'spam_standard_enabled'  => 1,
			'spam_rules'             => array(),
			'confirm_title'          => __( 'Please confirm your entries', 'ybp-cx-form' ),
			'confirm_html'           => '<section class="ybpcxf-confirmation"><h2>' . esc_html__( 'Please confirm your entries', 'ybp-cx-form' ) . '</h2><p>' . esc_html__( 'Please review the information below. If everything is correct, click the Send button.', 'ybp-cx-form' ) . '</p><div class="ybpcxf-confirmation-fields">{confirmation_fields}</div><div class="ybpcxf-actions ybpcxf-confirmation-actions">{back_button}{send_button}</div></section>',
			'confirm_button'         => __( 'Send', 'ybp-cx-form' ),
			'back_button'            => __( 'Back', 'ybp-cx-form' ),
			'submit_button'          => __( 'Confirm', 'ybp-cx-form' ),
			'thanks_mode'            => 'screen',
			'thanks_title'           => __( 'Thank you', 'ybp-cx-form' ),
			'thanks_body'            => __( 'Your submission has been received.', 'ybp-cx-form' ),
			'thanks_html'            => '<section class="ybpcxf-thanks"><h2>' . esc_html__( 'Thank you', 'ybp-cx-form' ) . '</h2><p>' . esc_html__( 'Your submission has been received.', 'ybp-cx-form' ) . '</p><div class="ybpcxf-actions ybpcxf-thanks-actions">{back_to_form}</div></section>',
			'thanks_back_button'     => __( 'Back to form', 'ybp-cx-form' ),
			'thanks_url'             => '',
			'admin_mail_enabled'     => 1,
			'admin_to'               => $admin_to,
			'admin_cc'               => '',
			'admin_bcc'              => '',
			'admin_from_name'        => $from_name,
			'admin_from_email'       => $from_email,
			'admin_reply_to_field'   => 'email',
			'admin_content_type'     => 'text',
			'admin_subject'          => '[{Site name|site_name}] {Form name|form_title}',
			'admin_body'             => __( "A form was submitted from the website.\n\n{All entered fields|all_fields}", 'ybp-cx-form' ),
			'autoreply_enabled'      => 0,
			'autoreply_to_field'     => 'email',
			'autoreply_from_name'    => $from_name,
			'autoreply_from_email'   => $from_email,
			'autoreply_reply_to'     => $reply_to_email,
			'autoreply_content_type' => 'text',
			'autoreply_subject'      => __( '[{Site name|site_name}] We received your message', 'ybp-cx-form' ),
			'autoreply_body'         => __( "Thank you for contacting us.\nWe received the following information.\n\n{All entered fields|all_fields}\n\nWe will review your message and respond in due course.\n\n{Site name|site_name}\n{Site URL|site_url}", 'ybp-cx-form' ),
		);
	}

	public function get_settings() {
		if ( null !== $this->settings ) {
			return $this->settings;
		}

		$defaults = self::get_default_settings();

		$settings = get_post_meta( $this->id, '_ybpcxf_settings', true );
		$settings = is_array( $settings ) ? $settings : array();
		if ( ! array_key_exists( 'confirm_html', $settings ) ) {
			$legacy_title = isset( $settings['confirm_title'] ) ? sanitize_text_field( $settings['confirm_title'] ) : $defaults['confirm_title'];
			$settings['confirm_html'] = '<h2>' . esc_html( $legacy_title ) . '</h2>{confirmation_fields}<div class="ybpcxf-actions">{back_button}{send_button}</div>';
		}
		if ( ! array_key_exists( 'thanks_html', $settings ) ) {
			$legacy_title = isset( $settings['thanks_title'] ) ? sanitize_text_field( $settings['thanks_title'] ) : $defaults['thanks_title'];
			$legacy_body  = isset( $settings['thanks_body'] ) ? wp_kses_post( $settings['thanks_body'] ) : $defaults['thanks_body'];
			$settings['thanks_html'] = '<h2>' . esc_html( $legacy_title ) . '</h2>' . wpautop( $legacy_body ) . '<div class="ybpcxf-actions">{back_to_form}</div>';
		}
		$this->settings = wp_parse_args( $settings, $defaults );

		// Earlier development builds could save empty sender/recipient values.
		// Treat those as unset so existing forms immediately inherit the site-wide
		// mail defaults, while still allowing each form to override them later.
		foreach ( array( 'admin_to', 'admin_from_name', 'admin_from_email', 'autoreply_from_name', 'autoreply_from_email', 'autoreply_reply_to' ) as $mail_key ) {
			if ( '' === trim( (string) ( $this->settings[ $mail_key ] ?? '' ) ) && isset( $defaults[ $mail_key ] ) ) {
				$this->settings[ $mail_key ] = $defaults[ $mail_key ];
			}
		}
		if ( '' === trim( (string) ( $this->settings['autoreply_to_field'] ?? '' ) ) ) {
			$this->settings['autoreply_to_field'] = 'email';
		}

		$this->settings = apply_filters( 'ybpcxf_form_settings', $this->settings, $this->id );
		return $this->settings;
	}

	public function get_layout() {
		$stored = get_post_meta( $this->id, '_ybpcxf_layout', true );
		$stored = is_array( $stored ) ? $stored : array();
		$defaults = array(
			'version'           => 0,
			'revision'          => 0,
			'width'             => 48,
			'height'            => 40,
			'recommended_width' => 48,
		);
		$layout = wp_parse_args( $stored, $defaults );
		$layout['version'] = absint( $layout['version'] );
		$layout['revision'] = absint( $layout['revision'] );
		$layout['width'] = min( 1000, max( 24, absint( $layout['width'] ) ) );
		$layout['height'] = min( 10000, max( 8, absint( $layout['height'] ) ) );
		$layout['recommended_width'] = min( 1000, max( 24, absint( $layout['recommended_width'] ) ) );
		return apply_filters( 'ybpcxf_form_layout', $layout, $this->id );
	}

	public function get_input_fields() {
		$types = YBPCXF_Field_Types::get_all();
		return array_values(
			array_filter(
				$this->get_fields(),
				function ( $field ) use ( $types ) {
					$type = isset( $field['type'] ) ? $field['type'] : '';
					return isset( $types[ $type ] ) && ! empty( $types[ $type ]['input'] );
				}
			)
		);
	}

	public function get_email_fields() {
		return array_values(
			array_filter(
				$this->get_input_fields(),
				function ( $field ) {
					return isset( $field['type'] ) && 'email' === $field['type'];
				}
			)
		);
	}
}
