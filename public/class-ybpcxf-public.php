<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Public {
	private static $states = array();
	private static $test_modes = array();
	private static $localized = false;

	public static function init() {
		add_shortcode( 'ybpcxf_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'process_request' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'protect_disabled_dedicated_page' ), 9 );
		add_filter( 'the_content', array( __CLASS__, 'append_dedicated_form' ), 20 );
		add_action( 'wp_ajax_ybpcxf_process_form', array( __CLASS__, 'ajax_process_request' ) );
		add_action( 'wp_ajax_nopriv_ybpcxf_process_form', array( __CLASS__, 'ajax_process_request' ) );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'ybpcxf_form'
		);
		return self::render_form( absint( $atts['id'] ), array( 'context' => 'shortcode' ) );
	}

	public static function append_dedicated_form( $content ) {
		if ( ! is_singular( 'ybpcxf_form' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$form_id  = get_queried_object_id();
		$form     = ybpcxf_get_form( $form_id );
		$settings = $form ? $form->get_settings() : array();
		if ( ! $form || empty( $settings['dedicated_page'] ) ) {
			return $content;
		}

		$stage        = self::current_stage( $form_id );
		$start_marker = '<span class="ybpcxf-dedicated-content-marker ybpcxf-dedicated-content-start" data-form-id="' . esc_attr( $form_id ) . '" hidden aria-hidden="true"></span>';
		$end_marker   = '<span class="ybpcxf-dedicated-content-marker ybpcxf-dedicated-content-end" data-form-id="' . esc_attr( $form_id ) . '" hidden aria-hidden="true"></span>';
		$form_html    = self::render_form( $form_id, array( 'context' => 'dedicated' ) );

		/* Keep the page content as direct children of the theme content container so
		 * selectors such as .entry-content > h2 continue to work. The two hidden
		 * markers let the front-end script temporarily hide only this content while
		 * Confirmation or Thanks is displayed. */
		if ( 'input' !== $stage ) {
			return $start_marker . $end_marker . $form_html;
		}

		return $start_marker . $content . $end_marker . $form_html;
	}

	public static function protect_disabled_dedicated_page() {
		if ( ! is_singular( 'ybpcxf_form' ) ) {
			return;
		}
		$form = ybpcxf_get_form( get_queried_object_id() );
		if ( ! $form ) {
			return;
		}
		$settings = $form->get_settings();
		if ( ! empty( $settings['dedicated_page'] ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Non-JavaScript fallback processing.
	 */
	public static function process_request() {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== strtoupper( $request_method ) || empty( $_POST['ybpcxf_form_id'] ) ) {
			return;
		}
		if ( wp_doing_ajax() ) {
			return;
		}

		$form_id = absint( wp_unslash( $_POST['ybpcxf_form_id'] ) );
		$nonce   = isset( $_POST['ybpcxf_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ybpcxf_submit_' . $form_id ) ) {
			self::$states[ $form_id ] = self::error_state( __( 'The security check failed. Please reload the page and try again.', 'ybp-cx-form' ) );
			return;
		}

		$form = ybpcxf_get_form( $form_id );
		if ( ! $form || ( 'publish' !== get_post_status( $form_id ) && ! current_user_can( 'edit_post', $form_id ) ) ) {
			return;
		}

		$test_mode_requested          = isset( $_POST['ybpcxf_test_mode'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['ybpcxf_test_mode'] ) );
		self::$test_modes[ $form_id ] = self::posted_test_mode( $form_id, $test_mode_requested );

		$action           = isset( $_POST['ybpcxf_action'] ) ? sanitize_key( wp_unslash( $_POST['ybpcxf_action'] ) ) : 'submit';
		$return_url       = isset( $_POST['ybpcxf_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['ybpcxf_return_url'] ) ) : '';
		$instance_id      = isset( $_POST['ybpcxf_instance_id'] ) ? sanitize_key( wp_unslash( $_POST['ybpcxf_instance_id'] ) ) : '';
		$submission_token = self::sanitize_submission_token( isset( $_POST['ybpcxf_submission_token'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_submission_token'] ) ) : '' );
		if ( '' === $submission_token ) {
			$submission_token = self::new_submission_token();
		}

		if ( ! self::is_test_mode( $form_id ) ) {
			do_action( 'ybpcxf_before_process', $form, $action );
		}

		if ( 'edit' === $action || 'send' === $action ) {
			$payload   = isset( $_POST['ybpcxf_payload'] ) && is_string( $_POST['ybpcxf_payload'] ) ? wp_unslash( $_POST['ybpcxf_payload'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Signed payload is verified before use.
			$signature = isset( $_POST['ybpcxf_signature'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_signature'] ) ) : '';
			$values    = self::decode_payload( $payload, $signature, $form_id, $submission_token );
			if ( false === $values ) {
				self::$states[ $form_id ] = self::error_state( __( 'The confirmation data is no longer valid. Please enter the form again.', 'ybp-cx-form' ) );
				self::$states[ $form_id ]['instance_id']      = $instance_id;
				self::$states[ $form_id ]['submission_token'] = $submission_token;
				self::$states[ $form_id ]['return_url']       = $return_url;
				return;
			}

			if ( 'edit' === $action ) {
				self::$states[ $form_id ] = array(
					'mode'             => 'input',
					'values'           => $values,
					'errors'           => array(),
					'instance_id'      => $instance_id,
					'submission_token' => $submission_token,
					'return_url'       => $return_url,
				);
				return;
			}

			$validation = self::validate_values( $form, $values, true );
			if ( ! empty( $validation['errors'] ) ) {
				self::$states[ $form_id ] = array(
					'mode'             => 'input',
					'values'           => $validation['values'],
					'errors'           => $validation['errors'],
					'global_error'     => __( 'Please review the highlighted fields.', 'ybp-cx-form' ),
					'instance_id'      => $instance_id,
					'submission_token' => $submission_token,
					'return_url'       => $return_url,
				);
				return;
			}
			self::send_and_redirect( $form, $validation['values'], $return_url, $submission_token );
			return;
		}

		$honeypot = isset( $_POST['ybpcxf_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_hp'] ) ) : '';
		if ( '' !== $honeypot ) {
			self::$states[ $form_id ] = self::error_state( __( 'The submission could not be accepted.', 'ybp-cx-form' ) );
			return;
		}

		$raw_values = isset( $_POST['ybpcxf_field'] ) && is_array( $_POST['ybpcxf_field'] ) ? wp_unslash( $_POST['ybpcxf_field'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized by its registered field type.
		$validation = self::validate_values( $form, $raw_values, false );
		if ( ! empty( $validation['errors'] ) ) {
			self::$states[ $form_id ] = array(
				'mode'             => 'input',
				'values'           => $validation['values'],
				'errors'           => $validation['errors'],
				'global_error'     => __( 'Please review the highlighted fields.', 'ybp-cx-form' ),
				'instance_id'      => $instance_id,
				'submission_token' => $submission_token,
				'return_url'       => $return_url,
			);
			return;
		}

		$settings = $form->get_settings();
		if ( ! empty( $settings['confirmation_enabled'] ) ) {
			$signed = self::encode_payload( $validation['values'], $form_id, $submission_token );
			self::$states[ $form_id ] = array(
				'mode'             => 'confirm',
				'values'           => $validation['values'],
				'payload'          => $signed['payload'],
				'signature'        => $signed['signature'],
				'instance_id'      => $instance_id,
				'submission_token' => $submission_token,
				'return_url'       => $return_url,
			);
			return;
		}

		self::send_and_redirect( $form, $validation['values'], $return_url, $submission_token );
	}

	/**
	 * AJAX stage processing used by the no-reload front-end flow.
	 */
	public static function ajax_process_request() {
		$form_id = isset( $_POST['ybpcxf_form_id'] ) ? absint( wp_unslash( $_POST['ybpcxf_form_id'] ) ) : 0;
		$nonce   = isset( $_POST['ybpcxf_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ybpcxf_submit_' . $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The security check failed. Please reload the page and try again.', 'ybp-cx-form' ) ), 403 );
		}

		$form = ybpcxf_get_form( $form_id );
		if ( ! $form || ( 'publish' !== get_post_status( $form_id ) && ! current_user_can( 'edit_post', $form_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'The form could not be found.', 'ybp-cx-form' ) ), 404 );
		}

		$test_mode_requested          = isset( $_POST['ybpcxf_test_mode'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['ybpcxf_test_mode'] ) );
		self::$test_modes[ $form_id ] = self::posted_test_mode( $form_id, $test_mode_requested );

		$action           = isset( $_POST['ybpcxf_action'] ) ? sanitize_key( wp_unslash( $_POST['ybpcxf_action'] ) ) : 'submit';
		$return_url       = isset( $_POST['ybpcxf_return_url'] ) ? esc_url_raw( wp_unslash( $_POST['ybpcxf_return_url'] ) ) : '';
		$instance_id      = isset( $_POST['ybpcxf_instance_id'] ) ? sanitize_key( wp_unslash( $_POST['ybpcxf_instance_id'] ) ) : '';
		$submission_token = self::sanitize_submission_token( isset( $_POST['ybpcxf_submission_token'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_submission_token'] ) ) : '' );
		if ( '' === $submission_token ) {
			$submission_token = self::new_submission_token();
		}
		if ( '' === $instance_id ) {
			$instance_id = self::new_instance_id( $form_id );
		}

		if ( ! self::is_test_mode( $form_id ) ) {
			do_action( 'ybpcxf_before_process', $form, $action );
		}

		if ( 'edit' === $action || 'send' === $action ) {
			$payload   = isset( $_POST['ybpcxf_payload'] ) && is_string( $_POST['ybpcxf_payload'] ) ? wp_unslash( $_POST['ybpcxf_payload'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Signed payload is verified before use.
			$signature = isset( $_POST['ybpcxf_signature'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_signature'] ) ) : '';
			$values    = self::decode_payload( $payload, $signature, $form_id, $submission_token );
			if ( false === $values ) {
				$state = self::error_state( __( 'The confirmation data is no longer valid. Please enter the form again.', 'ybp-cx-form' ) );
				$state['instance_id']      = $instance_id;
				$state['submission_token'] = $submission_token;
				$state['return_url']       = $return_url;
				wp_send_json_success( self::ajax_stage_data( 'input', self::render_input_html( $form, $state, $instance_id ) ) );
			}

			if ( 'edit' === $action ) {
				$state = array(
					'mode'             => 'input',
					'values'           => $values,
					'errors'           => array(),
					'submission_token' => $submission_token,
					'return_url'       => $return_url,
				);
				wp_send_json_success( self::ajax_stage_data( 'input', self::render_input_html( $form, $state, $instance_id ), $values ) );
			}

			$validation = self::validate_values( $form, $values, true );
			if ( ! empty( $validation['errors'] ) ) {
				$state = array(
					'mode'             => 'input',
					'values'           => $validation['values'],
					'errors'           => $validation['errors'],
					'global_error'     => __( 'Please review the highlighted fields.', 'ybp-cx-form' ),
					'submission_token' => $submission_token,
					'return_url'       => $return_url,
				);
				wp_send_json_success( self::ajax_stage_data( 'input', self::render_input_html( $form, $state, $instance_id ), $validation['values'] ) );
			}

			self::ajax_send_submission( $form, $validation['values'], $return_url, $submission_token, $instance_id );
		}

		$honeypot = isset( $_POST['ybpcxf_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['ybpcxf_hp'] ) ) : '';
		if ( '' !== $honeypot ) {
			wp_send_json_error( array( 'message' => __( 'The submission could not be accepted.', 'ybp-cx-form' ) ), 400 );
		}

		$raw_values = isset( $_POST['ybpcxf_field'] ) && is_array( $_POST['ybpcxf_field'] ) ? wp_unslash( $_POST['ybpcxf_field'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized by its registered field type.
		$validation = self::validate_values( $form, $raw_values, false );
		if ( ! empty( $validation['errors'] ) ) {
			$state = array(
				'mode'             => 'input',
				'values'           => $validation['values'],
				'errors'           => $validation['errors'],
				'global_error'     => __( 'Please review the highlighted fields.', 'ybp-cx-form' ),
				'submission_token' => $submission_token,
				'return_url'       => $return_url,
			);
			wp_send_json_success( self::ajax_stage_data( 'input', self::render_input_html( $form, $state, $instance_id ), $validation['values'] ) );
		}

		$settings = $form->get_settings();
		if ( ! empty( $settings['confirmation_enabled'] ) ) {
			$signed = self::encode_payload( $validation['values'], $form_id, $submission_token );
			$state  = array(
				'mode'             => 'confirm',
				'values'           => $validation['values'],
				'payload'          => $signed['payload'],
				'signature'        => $signed['signature'],
				'submission_token' => $submission_token,
				'return_url'       => $return_url,
			);
			wp_send_json_success( self::ajax_stage_data( 'confirm', self::render_confirmation_html( $form, $state, $instance_id ) ) );
		}

		self::ajax_send_submission( $form, $validation['values'], $return_url, $submission_token, $instance_id );
	}

	private static function ajax_send_submission( YBPCXF_Form $form, $values, $return_url, $submission_token, $instance_id ) {
		$result = self::send_submission( $form, $values, $submission_token );
		if ( ! $result['success'] ) {
			$state = array(
				'mode'             => 'input',
				'values'           => $values,
				'errors'           => array(),
				'global_error'     => __( 'The message could not be sent. Please try again later.', 'ybp-cx-form' ),
				'submission_token' => $submission_token,
				'return_url'       => $return_url,
			);
			wp_send_json_success( self::ajax_stage_data( 'input', self::render_input_html( $form, $state, $instance_id ), $values ) );
		}

		$settings = $form->get_settings();
		if ( ! self::is_test_mode( $form->get_id() ) && 'redirect' === $settings['thanks_mode'] && ! empty( $settings['thanks_url'] ) ) {
			$url = wp_validate_redirect( $settings['thanks_url'], '' );
			if ( $url ) {
				$url = apply_filters( 'ybpcxf_thanks_redirect_url', $url, $form );
				wp_send_json_success( array( 'redirect' => esc_url_raw( $url ) ) );
			}
		}

		$return_url = self::validated_return_url( $form, $return_url );
		$html       = self::render_thanks_html( $form, $values, $instance_id, $return_url );
		wp_send_json_success( self::ajax_stage_data( 'thanks', $html ) );
	}

	private static function ajax_stage_data( $stage, $html, $values = array() ) {
		return array(
			'stage'  => sanitize_key( $stage ),
			'html'   => $html,
			'values' => is_array( $values ) ? $values : array(),
		);
	}

	private static function error_state( $message ) {
		return array(
			'mode'         => 'input',
			'values'       => array(),
			'errors'       => array(),
			'global_error' => $message,
		);
	}

	private static function validate_values( YBPCXF_Form $form, $raw_values, $already_sanitized = false ) {
		$values = array();
		$errors = array();
		$types  = YBPCXF_Field_Types::get_all();

		foreach ( $form->get_input_fields() as $field ) {
			$type = sanitize_key( $field['type'] ?? 'text' );
			$key  = sanitize_key( $field['key'] ?? '' );
			if ( ! $key || ! isset( $types[ $type ] ) ) {
				continue;
			}

			$raw = array_key_exists( $key, $raw_values ) ? $raw_values[ $key ] : '';
			if ( $already_sanitized ) {
				$value = $raw;
			} else {
				$sanitize_cb = $types[ $type ]['sanitize_cb'] ?? 'sanitize_text_field';
				$value       = is_callable( $sanitize_cb ) ? call_user_func( $sanitize_cb, $raw ) : sanitize_text_field( $raw );
			}

			$choices = self::choices( $field );
			if ( in_array( $type, array( 'select', 'radio' ), true ) && '' !== $value && ! in_array( $value, $choices, true ) ) {
				$value = '';
			}
			if ( 'checkboxes' === $type ) {
				$value = is_array( $value ) ? array_values( array_intersect( $value, $choices ) ) : array();
			}
			if ( 'acceptance' === $type ) {
				$value = empty( $value ) ? '' : '1';
			}

			$empty = is_array( $value ) ? empty( $value ) : '' === trim( (string) $value );
			if ( ! empty( $field['required'] ) && $empty ) {
				$errors[ $key ] = __( 'This field is required.', 'ybp-cx-form' );
			} elseif ( ! $empty && 'email' === $type && ! is_email( $value ) ) {
				$errors[ $key ] = __( 'Please enter a valid email address.', 'ybp-cx-form' );
			} elseif ( ! $empty && 'url' === $type && ! wp_http_validate_url( $value ) ) {
				$errors[ $key ] = __( 'Please enter a valid URL.', 'ybp-cx-form' );
			} elseif ( ! $empty && 'number' === $type && ! is_numeric( $value ) ) {
				$errors[ $key ] = __( 'Please enter a valid number.', 'ybp-cx-form' );
			}

			if ( is_callable( $types[ $type ]['validate_cb'] ?? null ) ) {
				$custom_error = call_user_func( $types[ $type ]['validate_cb'], $value, $field, $form );
				if ( is_string( $custom_error ) && '' !== $custom_error ) {
					$errors[ $key ] = $custom_error;
				}
			}

			$filtered_error = apply_filters( 'ybpcxf_validate_field', $errors[ $key ] ?? '', $value, $field, $form );
			if ( $filtered_error ) {
				$errors[ $key ] = $filtered_error;
			} else {
				unset( $errors[ $key ] );
			}
			$values[ $key ] = apply_filters( 'ybpcxf_sanitize_field_value', $value, $field, $form );
		}

		$result = apply_filters(
			'ybpcxf_validate_submission',
			array(
				'values' => $values,
				'errors' => $errors,
			),
			$form,
			$raw_values
		);

		return is_array( $result ) ? $result : array( 'values' => $values, 'errors' => $errors );
	}

	private static function send_submission( YBPCXF_Form $form, $values, $submission_token ) {
		if ( self::was_already_sent( $form->get_id(), $submission_token ) ) {
			if ( ! self::is_test_mode( $form->get_id() ) ) {
				do_action( 'ybpcxf_duplicate_submission_blocked', $form, $values, $submission_token );
			}
			return array(
				'success'   => true,
				'duplicate' => true,
				'mail'      => array(),
			);
		}

		$settings = $form->get_settings();
		if ( self::is_test_mode( $form->get_id() ) ) {
			$mail_results = YBPCXF_Mailer::send_test( $form, $values, self::test_admin_email(), self::test_sender_email() );
		} else {
			$values = apply_filters( 'ybpcxf_submission_values', $values, $form );
			do_action( 'ybpcxf_before_send', $form, $values );
			$mail_results = YBPCXF_Mailer::send( $form, $values );
		}

		$success = true;
		if ( ! empty( $settings['admin_mail_enabled'] ) && false === $mail_results['admin'] ) {
			$success = false;
		}
		if ( ! self::is_test_mode( $form->get_id() ) ) {
			$success = (bool) apply_filters( 'ybpcxf_submission_success', $success, $mail_results, $form, $values );
		}

		if ( ! $success ) {
			if ( ! self::is_test_mode( $form->get_id() ) ) {
				do_action( 'ybpcxf_send_failed', $form, $values, $mail_results );
			}
			return array(
				'success' => false,
				'mail'    => $mail_results,
			);
		}

		self::mark_as_sent( $form->get_id(), $submission_token );
		if ( ! self::is_test_mode( $form->get_id() ) ) {
			do_action( 'ybpcxf_after_send', $form, $values, $mail_results );
		}
		return array(
			'success' => true,
			'mail'    => $mail_results,
		);
	}

	private static function send_and_redirect( YBPCXF_Form $form, $values, $return_url, $submission_token ) {
		$result = self::send_submission( $form, $values, $submission_token );
		if ( ! $result['success'] ) {
			self::$states[ $form->get_id() ] = array(
				'mode'             => 'input',
				'values'           => $values,
				'errors'           => array(),
				'global_error'     => __( 'The message could not be sent. Please try again later.', 'ybp-cx-form' ),
				'submission_token' => $submission_token,
			);
			return;
		}

		$settings = $form->get_settings();
		if ( ! self::is_test_mode( $form->get_id() ) && 'redirect' === $settings['thanks_mode'] && ! empty( $settings['thanks_url'] ) ) {
			$url = wp_validate_redirect( $settings['thanks_url'], '' );
			if ( $url ) {
				$url = apply_filters( 'ybpcxf_thanks_redirect_url', $url, $form );
				wp_safe_redirect( $url );
				exit;
			}
		}

		$token = wp_generate_password( 24, false, false );
		set_transient(
			'ybpcxf_thanks_' . $token,
			array(
				'form_id' => $form->get_id(),
				'values'  => $values,
			),
			10 * MINUTE_IN_SECONDS
		);
		$return_url = self::validated_return_url( $form, $return_url );
		$return_url = remove_query_arg( array( 'ybpcxf_thanks', 'ybpcxf_key' ), $return_url );
		$return_url = add_query_arg(
			array(
				'ybpcxf_thanks' => $form->get_id(),
				'ybpcxf_key'    => $token,
			),
			$return_url
		);
		$return_url = apply_filters( 'ybpcxf_thanks_screen_url', $return_url, $form );
		wp_safe_redirect( $return_url, 303 );
		exit;
	}

	private static function validated_return_url( YBPCXF_Form $form, $return_url ) {
		$return_url = esc_url_raw( (string) $return_url );
		$fallback   = get_permalink( $form->get_id() );
		$return_url = wp_validate_redirect( $return_url, $fallback );
		return remove_query_arg( array( 'ybpcxf_thanks', 'ybpcxf_key' ), $return_url );
	}

	private static function encode_payload( $values, $form_id, $submission_token ) {
		$payload   = wp_json_encode( $values );
		$signature = hash_hmac( 'sha256', $form_id . '|' . $submission_token . '|' . $payload, wp_salt( 'auth' ) );
		return array( 'payload' => $payload, 'signature' => $signature );
	}

	private static function decode_payload( $payload, $signature, $form_id, $submission_token ) {
		$expected = hash_hmac( 'sha256', $form_id . '|' . $submission_token . '|' . $payload, wp_salt( 'auth' ) );
		if ( ! hash_equals( $expected, (string) $signature ) ) {
			return false;
		}
		$values = json_decode( $payload, true );
		return is_array( $values ) ? $values : false;
	}

	private static function new_submission_token() {
		return wp_generate_password( 32, false, false );
	}

	private static function sanitize_submission_token( $token ) {
		$token = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $token );
		return is_string( $token ) && strlen( $token ) >= 16 ? substr( $token, 0, 64 ) : '';
	}

	private static function submission_transient_key( $form_id, $submission_token ) {
		return 'ybpcxf_sent_' . hash( 'sha256', absint( $form_id ) . '|' . (string) $submission_token );
	}

	private static function was_already_sent( $form_id, $submission_token ) {
		if ( '' === $submission_token ) {
			return false;
		}
		return (bool) get_transient( self::submission_transient_key( $form_id, $submission_token ) );
	}

	private static function mark_as_sent( $form_id, $submission_token ) {
		if ( '' === $submission_token ) {
			return;
		}
		set_transient( self::submission_transient_key( $form_id, $submission_token ), 1, HOUR_IN_SECONDS );
	}

	public static function render_form( $form_id, $args = array() ) {
		$form = ybpcxf_get_form( $form_id );
		if ( ! $form ) {
			return '';
		}
		if ( 'publish' !== get_post_status( $form_id ) && ! current_user_can( 'edit_post', $form_id ) ) {
			return '';
		}

		if ( self::is_form_preview_request( $form_id ) && current_user_can( 'edit_post', $form_id ) ) {
			self::$test_modes[ $form_id ] = true;
		}

		self::enqueue_assets();
		$args        = wp_parse_args( $args, array( 'context' => 'shortcode' ) );
		$instance_id = self::new_instance_id( $form_id );
		$state       = self::$states[ $form_id ] ?? array( 'mode' => 'input', 'values' => array(), 'errors' => array() );
		if ( ! empty( $state['instance_id'] ) ) {
			$instance_id = sanitize_key( $state['instance_id'] );
		}

		$thanks_data = self::get_thanks_request_data( $form_id );
		$stage       = 'input';
		if ( $thanks_data ) {
			$stage = 'thanks';
		} elseif ( 'confirm' === ( $state['mode'] ?? '' ) ) {
			$stage = 'confirm';
		}

		ob_start();
		do_action( 'ybpcxf_before_form', $form, $args );
		?>
		<div class="ybpcxf-instance" data-instance-id="<?php echo esc_attr( $instance_id ); ?>" data-form-id="<?php echo esc_attr( $form_id ); ?>" data-context="<?php echo esc_attr( sanitize_key( $args['context'] ) ); ?>" data-stage="<?php echo esc_attr( $stage ); ?>">
			<div class="ybpcxf-stage" data-ybpcxf-stage="<?php echo esc_attr( $stage ); ?>">
				<?php
				if ( $thanks_data ) {
					echo wp_kses( self::render_thanks_html( $form, $thanks_data['values'], $instance_id, self::current_url( $form_id ) ), self::allowed_form_html() );
				} elseif ( 'confirm' === $stage ) {
					echo wp_kses( self::render_confirmation_html( $form, $state, $instance_id ), self::allowed_form_html() );
				} else {
					echo wp_kses( self::render_input_html( $form, $state, $instance_id ), self::allowed_form_html() );
				}
				?>
			</div>
		</div>
		<?php
		do_action( 'ybpcxf_after_form', $form, $args );
		$html = ob_get_clean();
		$html = apply_filters( 'ybpcxf_render_form_html', $html, $form, $args );
		return wp_kses( $html, self::allowed_form_html() );
	}

	private static function enqueue_assets() {
		wp_enqueue_style(
			'ybpcxf-public',
			YBPCXF_URL . 'public/assets/public.css',
			array(),
			YBPCXF_VERSION
		);
		wp_enqueue_script(
			'ybpcxf-public',
			YBPCXF_URL . 'public/assets/public.js',
			array(),
			YBPCXF_VERSION,
			true
		);
		wp_enqueue_script(
			'ybpcxf-public-layout',
			YBPCXF_URL . 'public/assets/public-layout.js',
			array( 'ybpcxf-public' ),
			YBPCXF_VERSION,
			true
		);
		if ( ! self::$localized ) {
			wp_localize_script(
				'ybpcxf-public',
				'YBPCXF_PUBLIC',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'ajaxAction'   => 'ybpcxf_process_form',
					'errorMessage' => __( 'The request could not be completed. Please try again.', 'ybp-cx-form' ),
				)
			);
			self::$localized = true;
		}
	}

	private static function current_stage( $form_id ) {
		if ( self::get_thanks_request_data( $form_id ) ) {
			return 'thanks';
		}
		$state = self::$states[ $form_id ] ?? array();
		return 'confirm' === ( $state['mode'] ?? '' ) ? 'confirm' : 'input';
	}

	private static function get_thanks_request_data( $form_id ) {
		$query_id = isset( $_GET['ybpcxf_thanks'] ) ? absint( wp_unslash( $_GET['ybpcxf_thanks'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only one-time display token.
		$key      = isset( $_GET['ybpcxf_key'] ) ? sanitize_key( wp_unslash( $_GET['ybpcxf_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only one-time display token.
		if ( $query_id !== $form_id || ! $key ) {
			return false;
		}
		$stored = get_transient( 'ybpcxf_thanks_' . $key );
		if ( is_array( $stored ) && absint( $stored['form_id'] ?? 0 ) === $form_id ) {
			return array(
				'form_id' => $form_id,
				'values'  => is_array( $stored['values'] ?? null ) ? $stored['values'] : array(),
			);
		}
		if ( absint( $stored ) === $form_id ) {
			return array( 'form_id' => $form_id, 'values' => array() );
		}
		return false;
	}

	private static function render_input_html( YBPCXF_Form $form, $state, $instance_id ) {
		$layout = $form->get_layout();
		if ( absint( $layout['version'] ?? 0 ) >= 2 ) {
			return self::render_input_html_v2( $form, $state, $instance_id, $layout );
		}
		return self::render_input_html_legacy( $form, $state, $instance_id );
	}

	private static function render_input_html_legacy( YBPCXF_Form $form, $state, $instance_id ) {
		$settings         = $form->get_settings();
		$values           = is_array( $state['values'] ?? null ) ? $state['values'] : array();
		$errors           = is_array( $state['errors'] ?? null ) ? $state['errors'] : array();
		$submission_token = self::sanitize_submission_token( $state['submission_token'] ?? '' );
		$return_url       = ! empty( $state['return_url'] ) ? esc_url_raw( $state['return_url'] ) : self::current_url( $form->get_id() );
		if ( '' === $submission_token ) {
			$submission_token = self::new_submission_token();
		}

		$fields          = $form->get_fields();
		$alignment_flags = self::hidden_label_alignment_flags( $fields );

		ob_start();
		?>
		<div class="ybpcxf-wrap ybpcxf-input" data-form-id="<?php echo esc_attr( $form->get_id() ); ?>">
			<?php self::render_test_notice( $form ); ?>
			<?php if ( ! empty( $state['global_error'] ) ) : ?>
				<div class="ybpcxf-notice ybpcxf-notice-error" role="alert"><?php echo esc_html( $state['global_error'] ); ?></div>
			<?php endif; ?>
			<form id="ybpcxf-form-<?php echo esc_attr( $form->get_id() ); ?>" class="ybpcxf-form" method="post" action="">
				<?php self::hidden_common_fields( $form, $instance_id, $submission_token, $return_url ); ?>
				<input type="text" name="ybpcxf_hp" value="" class="ybpcxf-hp" tabindex="-1" autocomplete="new-password" aria-hidden="true" readonly>
				<div class="ybpcxf-grid">
					<?php foreach ( $fields as $field_index => $field ) : ?>
						<?php self::render_field( $form, $field, $values, $errors, $alignment_flags[ $field_index ] ?? '' ); ?>
					<?php endforeach; ?>
				</div>
				<div class="ybpcxf-actions">
					<button type="submit" name="ybpcxf_action" value="submit" class="ybpcxf-button ybpcxf-primary"><?php echo esc_html( $settings['submit_button'] ); ?></button>
				</div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}


	private static function render_input_html_v2( YBPCXF_Form $form, $state, $instance_id, $layout ) {
		$settings         = $form->get_settings();
		$values           = is_array( $state['values'] ?? null ) ? $state['values'] : array();
		$errors           = is_array( $state['errors'] ?? null ) ? $state['errors'] : array();
		$submission_token = self::sanitize_submission_token( $state['submission_token'] ?? '' );
		$return_url       = ! empty( $state['return_url'] ) ? esc_url_raw( $state['return_url'] ) : self::current_url( $form->get_id() );
		if ( '' === $submission_token ) {
			$submission_token = self::new_submission_token();
		}

		$fields = self::v2_visual_fields( $form->get_fields() );
		$groups = array();
		foreach ( $fields as $index => $field ) {
			$group_id = sanitize_key( $field['group_id'] ?? '' );
			if ( '' !== $group_id ) {
				$groups[ $group_id ][] = $index;
			}
		}
		$rendered_groups = array();
		$layout_width    = min( 1000, max( 24, absint( $layout['width'] ?? 48 ) ) );
		$layout_height   = min( 10000, max( 8, absint( $layout['height'] ?? 40 ) ) );
		$grid_style      = sprintf(
			'grid-template-columns:repeat(%1$d,minmax(0,1fr));grid-auto-rows:.75em;max-width:%1$dem;min-height:%2$.2fem;',
			$layout_width,
			$layout_height * 0.75
		);

		ob_start();
		?>
		<div class="ybpcxf-wrap ybpcxf-input ybpcxf-input-v2" data-form-id="<?php echo esc_attr( $form->get_id() ); ?>">
			<?php self::render_test_notice( $form ); ?>
			<?php if ( ! empty( $state['global_error'] ) ) : ?>
				<div class="ybpcxf-notice ybpcxf-notice-error" role="alert"><?php echo esc_html( $state['global_error'] ); ?></div>
			<?php endif; ?>
			<form id="ybpcxf-form-<?php echo esc_attr( $form->get_id() ); ?>" class="ybpcxf-form ybpcxf-form-v2" method="post" action="">
				<?php self::hidden_common_fields( $form, $instance_id, $submission_token, $return_url ); ?>
				<input type="text" name="ybpcxf_hp" value="" class="ybpcxf-hp" tabindex="-1" autocomplete="new-password" aria-hidden="true" readonly>
				<div class="ybpcxf-design-grid" style="<?php echo esc_attr( $grid_style ); ?>" data-ybpcxf-layout-width="<?php echo esc_attr( $layout_width ); ?>" data-ybpcxf-layout-height="<?php echo esc_attr( $layout_height ); ?>">
					<?php foreach ( $fields as $index => $field ) : ?>
						<?php
						$group_id = sanitize_key( $field['group_id'] ?? '' );
						if ( '' !== $group_id && isset( $rendered_groups[ $group_id ] ) ) {
							continue;
						}
						if ( '' !== $group_id && ! empty( $groups[ $group_id ] ) ) {
							$rendered_groups[ $group_id ] = true;
							$group_type = sanitize_key( $field['group_type'] ?? '' );
							?>
							<div class="ybpcxf-design-group" data-ybpcxf-group-id="<?php echo esc_attr( $group_id ); ?>" data-ybpcxf-group-type="<?php echo esc_attr( $group_type ); ?>">
								<?php foreach ( $groups[ $group_id ] as $group_index ) : ?>
									<?php self::render_v2_field( $form, $fields[ $group_index ], $values, $errors ); ?>
								<?php endforeach; ?>
							</div>
							<?php
						} else {
							self::render_v2_field( $form, $field, $values, $errors );
						}
						?>
					<?php endforeach; ?>
				</div>
				<div class="ybpcxf-actions">
					<button type="submit" name="ybpcxf_action" value="submit" class="ybpcxf-button ybpcxf-primary"><?php echo esc_html( $settings['submit_button'] ); ?></button>
				</div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function v2_visual_fields( $fields ) {
		$fields = is_array( $fields ) ? array_values( $fields ) : array();
		usort(
			$fields,
			static function ( $a, $b ) {
				$ay = absint( $a['layout_y'] ?? 0 );
				$by = absint( $b['layout_y'] ?? 0 );
				if ( $ay !== $by ) {
					return $ay <=> $by;
				}
				$ax = absint( $a['layout_x'] ?? 0 );
				$bx = absint( $b['layout_x'] ?? 0 );
				return $ax <=> $bx;
			}
		);
		return $fields;
	}

	private static function v2_geometry_attrs( $field, $kind = 'control' ) {
		if ( 'label' === $kind ) {
			$x = absint( $field['label_x'] ?? 0 );
			$y = absint( $field['label_y'] ?? 0 );
			$w = max( 1, absint( $field['label_w'] ?? 1 ) );
			$h = max( 1, absint( $field['label_h'] ?? 1 ) );
			$min_w = 1;
			$min_h = 1;
		} else {
			$x = absint( $field['layout_x'] ?? 0 );
			$y = absint( $field['layout_y'] ?? 0 );
			$w = max( 1, absint( $field['layout_w'] ?? 1 ) );
			$h = max( 1, absint( $field['layout_h'] ?? 1 ) );
			$min_w = max( 1, absint( $field['min_w'] ?? 1 ) );
			$min_h = max( 1, absint( $field['min_h'] ?? 1 ) );
		}
		$style = sprintf( 'grid-column:%1$d / span %2$d;grid-row:%3$d / span %4$d;', $x + 1, $w, $y + 1, $h );
		return sprintf(
			'style="%7$s" data-ybpcxf-x="%1$d" data-ybpcxf-y="%2$d" data-ybpcxf-w="%3$d" data-ybpcxf-h="%4$d" data-ybpcxf-min-w="%5$d" data-ybpcxf-min-h="%6$d"',
			$x,
			$y,
			$w,
			$h,
			$min_w,
			$min_h,
			esc_attr( $style )
		);
	}

	private static function render_v2_field( YBPCXF_Form $form, $field, $values, $errors ) {
		$type  = sanitize_key( $field['type'] ?? 'text' );
		$key   = sanitize_key( $field['key'] ?? '' );
		$types = YBPCXF_Field_Types::get_all();
		if ( ! isset( $types[ $type ] ) ) {
			return;
		}
		$is_input   = ! empty( $types[ $type ]['input'] );
		$group_role = sanitize_key( $field['group_role'] ?? '' );
		$tab_order  = $is_input ? max( 0, absint( $field['tab_order'] ?? 0 ) ) : 0;
		$classes    = 'ybpcxf-design-field ybpcxf-design-field-' . $type;
		if ( $group_role ) {
			$classes .= ' ybpcxf-group-role-' . $group_role;
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>"<?php if ( $is_input ) : ?> data-ybpcxf-tab-order="<?php echo esc_attr( $tab_order ); ?>"<?php endif; ?>>
			<?php
			if ( is_callable( $types[ $type ]['render_cb'] ?? null ) ) {
				$html = call_user_func( $types[ $type ]['render_cb'], $field, $values, $errors, $form );
				$html = apply_filters( 'ybpcxf_render_field_html', $html, $field, $form );
				echo '<div class="ybpcxf-design-cell ybpcxf-design-control-cell" ' . self::v2_geometry_attrs( $field ) . '>' . wp_kses( $html, self::allowed_form_html() ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Geometry attributes are integer-only and renderer HTML is KSES filtered.
			} elseif ( $is_input ) {
				self::render_v2_input_control( $form, $field, $values, $errors );
			} else {
				self::render_v2_static_control( $field );
			}
			?>
		</div>
		<?php
	}

	private static function render_v2_static_control( $field ) {
		$type    = sanitize_key( $field['type'] ?? 'label' );
		$label   = (string) ( $field['label'] ?? '' );
		$content = (string) ( $field['content'] ?? '' );
		?>
		<div class="ybpcxf-design-cell ybpcxf-design-control-cell ybpcxf-static" <?php echo self::v2_geometry_attrs( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Integer-only attributes. ?>>
			<?php if ( 'heading' === $type ) : ?>
				<h3><?php echo esc_html( $label ); ?></h3>
			<?php elseif ( 'paragraph' === $type ) : ?>
				<?php echo wp_kses_post( wpautop( $content ) ); ?>
			<?php elseif ( 'divider' === $type ) : ?>
				<hr>
			<?php elseif ( 'spacer' === $type || 'rowbreak' === $type ) : ?>
				<span class="ybpcxf-spacer" aria-hidden="true"></span>
			<?php else : ?>
				<span class="ybpcxf-independent-label"><?php echo esc_html( $label ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_v2_input_control( YBPCXF_Form $form, $field, $values, $errors ) {
		$type        = sanitize_key( $field['type'] ?? 'text' );
		$key         = sanitize_key( $field['key'] ?? '' );
		$label       = (string) ( $field['label'] ?? '' );
		$placeholder = (string) ( $field['placeholder'] ?? '' );
		$description = (string) ( $field['description'] ?? '' );
		$required    = ! empty( $field['required'] );
		$value       = $values[ $key ] ?? ( 'checkboxes' === $type ? array() : '' );
		$error       = $errors[ $key ] ?? '';
		$id          = 'ybpcxf_' . $form->get_id() . '_' . $key;
		$name        = 'ybpcxf_field[' . $key . ']';
		$label_id    = $id . '_label';
		$desc_id     = $id . '_description';
		$error_id    = $id . '_error';
		$label_show  = 'hidden' !== (string) ( $field['label_position'] ?? 'top' ) && absint( $field['label_w'] ?? 0 ) > 0 && absint( $field['label_h'] ?? 0 ) > 0;
		$describedby = trim( ( $description ? $desc_id : '' ) . ' ' . ( $error ? $error_id : '' ) );
		$aria        = $error ? ' aria-invalid="true"' : '';
		if ( $describedby ) {
			$aria .= ' aria-describedby="' . esc_attr( $describedby ) . '"';
		}

		if ( 'acceptance' !== $type && $label_show && $label ) {
			?>
			<div class="ybpcxf-design-cell ybpcxf-design-label-cell" <?php echo self::v2_geometry_attrs( $field, 'label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Integer-only attributes. ?>>
				<?php if ( 'radio' === $type || 'checkboxes' === $type ) : ?>
					<span id="<?php echo esc_attr( $label_id ); ?>" class="ybpcxf-v2-field-label"><?php echo esc_html( $label ); ?><?php if ( $required ) : ?> <span class="ybpcxf-required" aria-hidden="true">*</span><?php endif; ?></span>
				<?php else : ?>
					<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?><?php if ( $required ) : ?> <span class="ybpcxf-required" aria-hidden="true">*</span><?php endif; ?></label>
				<?php endif; ?>
			</div>
			<?php
		}
		?>
		<div class="ybpcxf-design-cell ybpcxf-design-control-cell<?php echo $error ? ' ybpcxf-has-error' : ''; ?>" <?php echo self::v2_geometry_attrs( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Integer-only attributes. ?>>
			<?php if ( ! $label_show && $label && 'acceptance' !== $type ) : ?>
				<?php if ( 'radio' === $type || 'checkboxes' === $type ) : ?><span id="<?php echo esc_attr( $label_id ); ?>" class="ybpcxf-visually-hidden"><?php echo esc_html( $label ); ?></span><?php else : ?><label class="ybpcxf-visually-hidden" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><?php endif; ?>
			<?php endif; ?>
			<?php if ( 'radio' === $type || 'checkboxes' === $type ) : ?>
				<fieldset class="ybpcxf-choice-fieldset"<?php if ( $label ) : ?> aria-labelledby="<?php echo esc_attr( $label_id ); ?>"<?php endif; ?>>
					<div class="ybpcxf-choices">
						<?php foreach ( self::choices( $field ) as $i => $choice ) : ?>
							<?php $choice_id = $id . '_' . $i; ?>
							<label for="<?php echo esc_attr( $choice_id ); ?>"><input id="<?php echo esc_attr( $choice_id ); ?>" type="<?php echo esc_attr( 'radio' === $type ? 'radio' : 'checkbox' ); ?>" name="<?php echo esc_attr( 'checkboxes' === $type ? $name . '[]' : $name ); ?>" value="<?php echo esc_attr( $choice ); ?>" <?php checked( self::checked_value( $value, $choice ) ); ?> <?php if ( $required && 'radio' === $type ) : ?>required<?php endif; ?><?php echo $aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constructed from escaped IDs and fixed attributes. ?>> <?php echo esc_html( $choice ); ?></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			<?php elseif ( 'acceptance' === $type ) : ?>
				<label class="ybpcxf-acceptance" for="<?php echo esc_attr( $id ); ?>"><input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $value ) ); ?> <?php if ( $required ) : ?>required<?php endif; ?><?php echo $aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constructed from escaped IDs and fixed attributes. ?>> <?php echo esc_html( $label ); ?><?php if ( $required ) : ?> <span class="ybpcxf-required" aria-hidden="true">*</span><?php endif; ?></label>
			<?php elseif ( 'textarea' === $type ) : ?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php if ( $required ) : ?>required<?php endif; ?><?php echo $aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constructed from escaped IDs and fixed attributes. ?>><?php echo esc_textarea( (string) $value ); ?></textarea>
			<?php elseif ( 'select' === $type ) : ?>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php if ( $required ) : ?>required<?php endif; ?><?php echo $aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constructed from escaped IDs and fixed attributes. ?>>
					<option value=""><?php esc_html_e( 'Please select', 'ybp-cx-form' ); ?></option>
					<?php foreach ( self::choices( $field ) as $choice ) : ?><option value="<?php echo esc_attr( $choice ); ?>" <?php selected( (string) $value, $choice ); ?>><?php echo esc_html( $choice ); ?></option><?php endforeach; ?>
				</select>
			<?php else : ?>
				<input id="<?php echo esc_attr( $id ); ?>" type="<?php echo esc_attr( in_array( $type, array( 'email', 'tel', 'url', 'number', 'date' ), true ) ? $type : 'text' ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php if ( $required ) : ?>required<?php endif; ?><?php echo $aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constructed from escaped IDs and fixed attributes. ?>>
			<?php endif; ?>
			<?php if ( $description ) : ?><p id="<?php echo esc_attr( $desc_id ); ?>" class="ybpcxf-description"><?php echo esc_html( $description ); ?></p><?php endif; ?>
			<?php if ( $error ) : ?><p id="<?php echo esc_attr( $error_id ); ?>" class="ybpcxf-error" role="alert"><?php echo esc_html( $error ); ?></p><?php endif; ?>
		</div>
		<?php
	}

	private static function render_confirmation_html( YBPCXF_Form $form, $state, $instance_id ) {
		$settings         = $form->get_settings();
		$values           = is_array( $state['values'] ?? null ) ? $state['values'] : array();
		$submission_token = self::sanitize_submission_token( $state['submission_token'] ?? '' );
		$return_url       = ! empty( $state['return_url'] ) ? esc_url_raw( $state['return_url'] ) : self::current_url( $form->get_id() );
		$fields_html      = self::confirmation_fields_html( $form, $values );
		$back_button      = '<button type="submit" name="ybpcxf_action" value="edit" class="ybpcxf-button ybpcxf-secondary">' . esc_html( $settings['back_button'] ) . '</button>';
		$send_button      = '<button type="submit" name="ybpcxf_action" value="send" class="ybpcxf-button ybpcxf-primary">' . esc_html( $settings['confirm_button'] ) . '</button>';
		$template         = (string) ( $settings['confirm_html'] ?? '' );
		if ( '' === trim( $template ) ) {
			$template = '<h2>' . esc_html( $settings['confirm_title'] ?? __( 'Please confirm your entries', 'ybp-cx-form' ) ) . '</h2>{confirmation_fields}<div class="ybpcxf-actions">{back_button}{send_button}</div>';
		}
		$template = apply_filters( 'ybpcxf_confirmation_template', $template, $form, $values );
		$template = YBPCXF_Mailer::replace_tags( $template, $form, $values, true );
		if ( false === strpos( $template, '{confirmation_fields}' ) ) {
			$template .= '{confirmation_fields}';
		}
		if ( false === strpos( $template, '{back_button}' ) && false === strpos( $template, '{send_button}' ) ) {
			$template .= '<div class="ybpcxf-actions">{back_button}{send_button}</div>';
		}
		$template = strtr(
			$template,
			array(
				'{confirmation_fields}' => $fields_html,
				'{back_button}'         => $back_button,
				'{send_button}'         => $send_button,
			)
		);

		ob_start();
		?>
		<div class="ybpcxf-wrap ybpcxf-confirm" data-form-id="<?php echo esc_attr( $form->get_id() ); ?>">
			<?php self::render_test_notice( $form ); ?>
			<form id="ybpcxf-form-<?php echo esc_attr( $form->get_id() ); ?>" class="ybpcxf-form ybpcxf-confirm-form" method="post" action="">
				<?php self::hidden_common_fields( $form, $instance_id, $submission_token, $return_url ); ?>
				<input type="hidden" name="ybpcxf_payload" value="<?php echo esc_attr( $state['payload'] ?? '' ); ?>">
				<input type="hidden" name="ybpcxf_signature" value="<?php echo esc_attr( $state['signature'] ?? '' ); ?>">
				<?php echo wp_kses( $template, self::allowed_form_html() ); ?>
			</form>
		</div>
		<?php
		$html = ob_get_clean();
		return apply_filters( 'ybpcxf_render_confirmation_html', $html, $form, $values );
	}

	private static function confirmation_fields_html( YBPCXF_Form $form, $values ) {
		ob_start();
		?>
		<dl class="ybpcxf-confirm-list">
			<?php foreach ( $form->get_input_fields() as $field ) : ?>
				<?php
				$key   = sanitize_key( $field['key'] ?? '' );
				$label = $field['label'] ?? $key;
				$value = $values[ $key ] ?? '';
				if ( is_array( $value ) ) {
					$value = implode( ', ', $value );
				}
				if ( 'acceptance' === ( $field['type'] ?? '' ) ) {
					$value = $value ? __( 'Accepted', 'ybp-cx-form' ) : __( 'Not accepted', 'ybp-cx-form' );
				}
				?>
				<div class="ybpcxf-confirm-row"><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo wp_kses_post( nl2br( esc_html( (string) $value ) ) ); ?></dd></div>
			<?php endforeach; ?>
		</dl>
		<?php
		return ob_get_clean();
	}

	private static function render_thanks_html( YBPCXF_Form $form, $values, $instance_id, $return_url ) {
		$settings    = $form->get_settings();
		$template    = (string) ( $settings['thanks_html'] ?? '' );
		$return_url  = self::validated_return_url( $form, $return_url );
		$back_label  = (string) ( $settings['thanks_back_button'] ?? __( 'Back to form', 'ybp-cx-form' ) );
		$back_button = '<button type="button" class="ybpcxf-button ybpcxf-secondary" data-ybpcxf-back-to-input="1" data-return-url="' . esc_url( $return_url ) . '">' . esc_html( $back_label ) . '</button>';
		if ( '' === trim( $template ) ) {
			$template = '<h2>' . esc_html( $settings['thanks_title'] ?? __( 'Thank you', 'ybp-cx-form' ) ) . '</h2><p>' . esc_html( $settings['thanks_body'] ?? __( 'Your message has been sent.', 'ybp-cx-form' ) ) . '</p><div class="ybpcxf-actions">{back_to_form}</div>';
		}
		$template = apply_filters( 'ybpcxf_thanks_template', $template, $form, $values, $return_url );
		$template = YBPCXF_Mailer::replace_tags( $template, $form, $values, true );
		$template = str_replace( '{back_to_form}', $back_button, $template );

		ob_start();
		?>
		<div class="ybpcxf-wrap ybpcxf-thanks" data-form-id="<?php echo esc_attr( $form->get_id() ); ?>" data-instance-id="<?php echo esc_attr( $instance_id ); ?>">
			<?php self::render_test_notice( $form ); ?>
			<div class="ybpcxf-thanks-body"><?php echo wp_kses( $template, self::allowed_form_html() ); ?></div>
		</div>
		<?php
		$html = ob_get_clean();
		return apply_filters( 'ybpcxf_render_thanks_html', $html, $form, $values, $return_url );
	}

	private static function hidden_common_fields( YBPCXF_Form $form, $instance_id, $submission_token, $return_url = '' ) {
		?>
		<input type="hidden" name="ybpcxf_form_id" value="<?php echo esc_attr( $form->get_id() ); ?>">
		<input type="hidden" name="ybpcxf_nonce" value="<?php echo esc_attr( wp_create_nonce( 'ybpcxf_submit_' . $form->get_id() ) ); ?>">
		<?php $return_url = $return_url ? esc_url_raw( $return_url ) : self::current_url( $form->get_id() ); ?>
		<input type="hidden" name="ybpcxf_return_url" value="<?php echo esc_attr( $return_url ); ?>">
		<input type="hidden" name="ybpcxf_instance_id" value="<?php echo esc_attr( $instance_id ); ?>">
		<input type="hidden" name="ybpcxf_submission_token" value="<?php echo esc_attr( $submission_token ); ?>">
		<?php if ( self::is_test_mode( $form->get_id() ) ) : ?><input type="hidden" name="ybpcxf_test_mode" value="1"><?php endif; ?>
		<?php
	}

	private static function new_instance_id( $form_id ) {
		return 'f' . absint( $form_id ) . '-' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
	}


	private static function hidden_label_alignment_flags( $fields ) {
		$flags = array();
		$row   = array();
		$units = 0;
		$types = YBPCXF_Field_Types::get_all();

		$flush_row = static function () use ( &$row, &$flags, $types ) {
			if ( empty( $row ) ) {
				return;
			}
			$has_top  = false;
			$has_left = false;
			foreach ( $row as $entry ) {
				$field = $entry['field'];
				$type  = sanitize_key( $field['type'] ?? 'text' );
				if ( empty( $types[ $type ]['input'] ) || '' === trim( (string) ( $field['label'] ?? '' ) ) ) {
					continue;
				}
				$position = $field['label_position'] ?? 'top';
				$has_top  = $has_top || 'top' === $position;
				$has_left = $has_left || 'left' === $position;
			}
			foreach ( $row as $entry ) {
				$field = $entry['field'];
				$type  = sanitize_key( $field['type'] ?? 'text' );
				if ( ! empty( $types[ $type ]['input'] ) && 'hidden' === ( $field['label_position'] ?? 'top' ) ) {
					$flags[ $entry['index'] ] = $has_left ? 'left' : ( $has_top ? 'top' : '' );
				}
			}
			$row = array();
		};

		$width_units = array( '100' => 12, '75' => 9, '66' => 8, '50' => 6, '33' => 4, '25' => 3 );
		foreach ( $fields as $index => $field ) {
			$type = sanitize_key( $field['type'] ?? 'text' );
			if ( 'rowbreak' === $type ) {
				$flush_row();
				$units = 0;
				continue;
			}
			$field_units = $width_units[ (string) ( $field['width'] ?? '100' ) ] ?? 12;
			if ( ! empty( $row ) && $units + $field_units > 12 ) {
				$flush_row();
				$units = 0;
			}
			$row[] = array( 'index' => $index, 'field' => $field );
			$units += $field_units;
			if ( $units >= 12 ) {
				$flush_row();
				$units = 0;
			}
		}
		$flush_row();
		return $flags;
	}

	private static function render_field( YBPCXF_Form $form, $field, $values, $errors, $reserve_hidden_label = '' ) {
		$type  = sanitize_key( $field['type'] ?? 'text' );
		$key   = sanitize_key( $field['key'] ?? '' );
		$width = in_array( (string) ( $field['width'] ?? '100' ), array( '100', '75', '66', '50', '33', '25' ), true ) ? (string) $field['width'] : '100';
		$types = YBPCXF_Field_Types::get_all();
		if ( ! isset( $types[ $type ] ) ) {
			return;
		}

		if ( is_callable( $types[ $type ]['render_cb'] ?? null ) ) {
			$html = call_user_func( $types[ $type ]['render_cb'], $field, $values, $errors, $form );
			$html = apply_filters( 'ybpcxf_render_field_html', $html, $field, $form );
			echo wp_kses( $html, self::allowed_form_html() );
			return;
		}

		ob_start();
		if ( 'heading' === $type ) {
			echo '<div class="ybpcxf-item ybpcxf-width-' . esc_attr( $width ) . ' ybpcxf-static"><h3>' . esc_html( $field['label'] ?? '' ) . '</h3></div>';
		} elseif ( 'paragraph' === $type ) {
			echo '<div class="ybpcxf-item ybpcxf-width-' . esc_attr( $width ) . ' ybpcxf-static">' . wp_kses_post( wpautop( $field['content'] ?? '' ) ) . '</div>';
		} elseif ( 'divider' === $type ) {
			echo '<div class="ybpcxf-item ybpcxf-width-' . esc_attr( $width ) . ' ybpcxf-static"><hr></div>';
		} elseif ( 'rowbreak' === $type ) {
			echo '<div class="ybpcxf-row-break" aria-hidden="true"></div>';
		} else {
			self::render_input_control( $form, $field, $values, $errors, $width, $reserve_hidden_label );
		}
		$html = ob_get_clean();
		$html = apply_filters( 'ybpcxf_render_field_html', $html, $field, $form );
		echo wp_kses( $html, self::allowed_form_html() );
	}

	private static function render_input_control( YBPCXF_Form $form, $field, $values, $errors, $width, $reserve_hidden_label = '' ) {
		$type           = sanitize_key( $field['type'] ?? 'text' );
		$key            = sanitize_key( $field['key'] ?? '' );
		$label          = (string) ( $field['label'] ?? '' );
		$label_position = in_array( (string) ( $field['label_position'] ?? 'top' ), array( 'top', 'left', 'hidden' ), true ) ? (string) $field['label_position'] : 'top';
		$placeholder    = (string) ( $field['placeholder'] ?? '' );
		$description    = (string) ( $field['description'] ?? '' );
		$required       = ! empty( $field['required'] );
		$value          = $values[ $key ] ?? ( 'checkboxes' === $type ? array() : '' );
		$error          = $errors[ $key ] ?? '';
		$id             = 'ybpcxf_' . $form->get_id() . '_' . $key;
		$name           = 'ybpcxf_field[' . $key . ']';
		$item_class     = 'ybpcxf-item ybpcxf-width-' . $width . ' ybpcxf-label-' . $label_position . ( $error ? ' ybpcxf-has-error' : '' );
		if ( 'hidden' === $label_position && 'top' === $reserve_hidden_label ) {
			$item_class .= ' ybpcxf-label-reserve-space';
		} elseif ( 'hidden' === $label_position && 'left' === $reserve_hidden_label ) {
			$item_class .= ' ybpcxf-label-reserve-left';
		}
		$label_class    = 'hidden' === $label_position ? 'ybpcxf-visually-hidden' : '';
		?>
		<div class="<?php echo esc_attr( $item_class ); ?>">
			<?php if ( 'radio' === $type || 'checkboxes' === $type ) : ?>
				<fieldset class="ybpcxf-control-row ybpcxf-choice-fieldset">
					<?php if ( $label ) : ?><legend class="<?php echo esc_attr( $label_class ); ?>"><?php echo esc_html( $label ); ?><?php if ( $required ) : ?> <span class="ybpcxf-required" aria-hidden="true">*</span><?php endif; ?></legend><?php endif; ?>
					<div class="ybpcxf-choices">
						<?php foreach ( self::choices( $field ) as $i => $choice ) : ?>
							<?php $choice_id = $id . '_' . $i; ?>
							<label for="<?php echo esc_attr( $choice_id ); ?>"><input id="<?php echo esc_attr( $choice_id ); ?>" type="<?php echo esc_attr( 'radio' === $type ? 'radio' : 'checkbox' ); ?>" name="<?php echo esc_attr( 'checkboxes' === $type ? $name . '[]' : $name ); ?>" value="<?php echo esc_attr( $choice ); ?>" <?php checked( self::checked_value( $value, $choice ) ); ?> <?php if ( $required && 'radio' === $type ) : ?> required<?php endif; ?>> <?php echo esc_html( $choice ); ?></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			<?php elseif ( 'acceptance' === $type ) : ?>
				<div class="ybpcxf-control-row"><label class="ybpcxf-acceptance" for="<?php echo esc_attr( $id ); ?>"><input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $value ) ); ?> <?php if ( $required ) : ?> required<?php endif; ?>> <?php echo esc_html( $label ); ?><?php if ( $required ) : ?> <span class="ybpcxf-required" aria-hidden="true">*</span><?php endif; ?></label></div>
			<?php else : ?>
				<div class="ybpcxf-control-row">
					<?php if ( $label ) : ?><label class="<?php echo esc_attr( $label_class ); ?>" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?><?php if ( $required ) : ?> <span class="ybpcxf-required" aria-hidden="true">*</span><?php endif; ?></label><?php endif; ?>
					<?php if ( 'textarea' === $type ) : ?>
						<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php if ( $required ) : ?> required<?php endif; ?>><?php echo esc_textarea( (string) $value ); ?></textarea>
					<?php elseif ( 'select' === $type ) : ?>
						<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php if ( $required ) : ?> required<?php endif; ?>>
							<option value=""><?php esc_html_e( 'Please select', 'ybp-cx-form' ); ?></option>
							<?php foreach ( self::choices( $field ) as $choice ) : ?>
								<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( (string) $value, $choice ); ?>><?php echo esc_html( $choice ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input id="<?php echo esc_attr( $id ); ?>" type="<?php echo esc_attr( in_array( $type, array( 'email', 'tel', 'url', 'number', 'date' ), true ) ? $type : 'text' ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php if ( $required ) : ?> required<?php endif; ?>>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $description ) : ?><p class="ybpcxf-description"><?php echo esc_html( $description ); ?></p><?php endif; ?>
			<?php if ( $error ) : ?><p class="ybpcxf-error" role="alert"><?php echo esc_html( $error ); ?></p><?php endif; ?>
		</div>
		<?php
	}

	private static function posted_test_mode( $form_id, $requested ) {
		return (bool) $requested && current_user_can( 'edit_post', $form_id );
	}

	private static function is_test_mode( $form_id ) {
		return ! empty( self::$test_modes[ absint( $form_id ) ] );
	}

	private static function test_admin_email() {
		$defaults = YBPCXF_Mail_Settings::get();
		$emails   = preg_split( '/[\s,;]+/', (string) ( $defaults['admin_to'] ?? '' ) );
		foreach ( $emails as $candidate ) {
			$email = sanitize_email( $candidate );
			if ( $email && is_email( $email ) ) {
				return $email;
			}
		}
		return '';
	}

	private static function test_sender_email() {
		$defaults = YBPCXF_Mail_Settings::get();
		$email    = sanitize_email( (string) ( $defaults['test_sender_email'] ?? '' ) );
		return ( $email && is_email( $email ) ) ? $email : '';
	}

	private static function render_test_notice( YBPCXF_Form $form ) {
		if ( ! self::is_test_mode( $form->get_id() ) ) {
			return;
		}
		$admin_email  = self::test_admin_email();
		$sender_email = self::test_sender_email();
		?>
		<div class="ybpcxf-notice ybpcxf-notice-test" role="status">
			<strong><?php esc_html_e( 'Test send mode', 'ybp-cx-form' ); ?></strong>
			<p>管理者通知は Contact X Form の「管理者通知先メールアドレス」、自動返信は「テスト用 フォーム送信者メールアドレス」へ送信します。本番の To・CC・BCC には送信しません。</p>
			<p class="ybpcxf-test-mail-help"><strong>管理者役：</strong> <?php echo $admin_email ? esc_html( $admin_email ) : '未設定'; ?><br><strong>フォーム送信者役：</strong> <?php echo $sender_email ? esc_html( $sender_email ) : '未設定'; ?></p>
			<?php if ( ! $sender_email ) : ?><p class="ybpcxf-error" role="alert">メール設定で「テスト用 フォーム送信者メールアドレス」を設定してください。</p><?php endif; ?>
		</div>
		<?php
	}

	private static function choices( $field ) {
		$raw = (string) ( $field['choices'] ?? '' );
		$choices = preg_split( '/\r\n|\r|\n/', $raw );
		$choices = array_values( array_filter( array_map( 'trim', $choices ), 'strlen' ) );
		return apply_filters( 'ybpcxf_field_choices', $choices, $field );
	}

	private static function checked_value( $value, $choice ) {
		if ( is_array( $value ) ) {
			return in_array( $choice, $value, true );
		}
		return (string) $value === (string) $choice;
	}


	/**
	 * Allowed markup for form rendering and add-on field renderers.
	 *
	 * Scripts and inline event handlers are intentionally excluded. Add-ons
	 * should enqueue JavaScript and CSS through WordPress APIs instead.
	 *
	 * @return array
	 */
	private static function allowed_form_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		$allowed['form'] = array(
			'class'  => true,
			'method' => true,
			'action' => true,
		);
		$allowed['input'] = array(
			'id'           => true,
			'class'        => true,
			'type'         => true,
			'name'         => true,
			'value'        => true,
			'placeholder'  => true,
			'required'     => true,
			'checked'      => true,
			'disabled'     => true,
			'readonly'     => true,
			'tabindex'     => true,
			'autocomplete' => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'aria-hidden'  => true,
			'aria-invalid' => true,
			'aria-describedby' => true,
		);
		$allowed['textarea'] = array(
			'id'          => true,
			'class'       => true,
			'name'        => true,
			'rows'        => true,
			'cols'        => true,
			'placeholder' => true,
			'required'    => true,
			'disabled'    => true,
			'readonly'    => true,
			'aria-invalid' => true,
			'aria-describedby' => true,
		);
		$allowed['select'] = array(
			'id'       => true,
			'class'    => true,
			'name'     => true,
			'required' => true,
			'multiple' => true,
			'disabled' => true,
			'aria-invalid' => true,
			'aria-describedby' => true,
		);
		$allowed['option'] = array(
			'value'    => true,
			'selected' => true,
			'disabled' => true,
		);
		$allowed['button'] = array(
			'id'                        => true,
			'class'                     => true,
			'type'                      => true,
			'name'                      => true,
			'value'                     => true,
			'disabled'                  => true,
			'data-ybpcxf-back-to-input' => true,
			'data-return-url'           => true,
		);
		$allowed['label'] = array(
			'class' => true,
			'for'   => true,
		);
		$allowed['fieldset'] = array(
			'class'           => true,
			'disabled'        => true,
			'aria-labelledby' => true,
		);
		$allowed['legend'] = array(
			'class' => true,
		);
		$allowed['div']['data-form-id']       = true;
		$allowed['div']['data-instance-id']   = true;
		$allowed['div']['data-context']       = true;
		$allowed['div']['data-stage']         = true;
		$allowed['div']['data-ybpcxf-stage']  = true;
		$allowed['div']['aria-hidden']        = true;
		$allowed['div']['style']              = true;
		$allowed['div']['data-ybpcxf-layout-width']  = true;
		$allowed['div']['data-ybpcxf-layout-height'] = true;
		$allowed['div']['data-ybpcxf-x']          = true;
		$allowed['div']['data-ybpcxf-y']          = true;
		$allowed['div']['data-ybpcxf-w']          = true;
		$allowed['div']['data-ybpcxf-h']          = true;
		$allowed['div']['data-ybpcxf-min-w']      = true;
		$allowed['div']['data-ybpcxf-min-h']      = true;
		$allowed['div']['data-ybpcxf-tab-order']  = true;
		$allowed['div']['data-ybpcxf-group-id']   = true;
		$allowed['div']['data-ybpcxf-group-type'] = true;

		return apply_filters( 'ybpcxf_allowed_form_html', $allowed );
	}

	private static function is_form_preview_request( $form_id ) {
		return is_preview()
			&& is_singular( 'ybpcxf_form' )
			&& absint( get_queried_object_id() ) === absint( $form_id );
	}

	private static function current_url( $form_id = 0 ) {
		$form_id = absint( $form_id );
		if ( $form_id && self::is_test_mode( $form_id ) && self::is_form_preview_request( $form_id ) ) {
			$preview_url = get_preview_post_link( $form_id );
			if ( is_string( $preview_url ) && '' !== $preview_url ) {
				return esc_url_raw( remove_query_arg( array( 'ybpcxf_thanks', 'ybpcxf_key' ), $preview_url ) );
			}
		}

		global $wp;
		$request = isset( $wp->request ) ? ltrim( (string) $wp->request, '/' ) : '';
		$url     = home_url( '/' . $request );
		$url     = remove_query_arg( array( 'ybpcxf_thanks', 'ybpcxf_key' ), $url );
		return esc_url_raw( $url );
	}
}
