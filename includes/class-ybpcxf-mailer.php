<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Mailer {
	public static function send( YBPCXF_Form $form, $values, $context = array(), $send_once = null, $first = true ) {
		$settings = $form->get_settings();
		$results  = array(
			'admin'     => null,
			'autoreply' => null,
		);

		if ( $first ) {
			do_action( 'ybpcxf_before_send_emails', $form, $values, $context );
		}


		$operations = array(
			'admin' => static function () use ( $form, $values, $settings, $context ) {
				if ( empty( $settings['admin_mail_enabled'] ) ) {
					return null;
				}
				$args = apply_filters( 'ybpcxf_admin_mail_args', self::build_admin_mail( $form, $values, $settings ), $form, $values, $context );
				return self::wp_mail( $args );
			},
			'autoreply' => static function () use ( $form, $values, $settings, $context ) {
				if ( empty( $settings['autoreply_enabled'] ) ) {
					return null;
				}
				$args = apply_filters( 'ybpcxf_autoreply_mail_args', self::build_autoreply_mail( $form, $values, $settings ), $form, $values, $context );
				return empty( $args['to'] ) ? null : self::wp_mail( $args );
			},
		);
		foreach ( $operations as $channel => $operation ) {
			$results[$channel] = $send_once ? $send_once( $channel, $operation ) : $operation();
		}

		do_action( 'ybpcxf_after_send_emails', $form, $values, $results, $context );
		return apply_filters( 'ybpcxf_mail_results', $results, $form, $values, $context );
	}


	public static function send_test( YBPCXF_Form $form, $values, $test_admin_email, $test_sender_email ) {
		$test_admin_email  = sanitize_email( $test_admin_email );
		$test_sender_email = sanitize_email( $test_sender_email );
		$settings          = $form->get_settings();
		$results           = array( 'admin' => null, 'autoreply' => null );

		if ( ! empty( $settings['admin_mail_enabled'] ) ) {
			if ( ! $test_admin_email || ! is_email( $test_admin_email ) ) {
				$results['admin'] = false;
			} else {
				$args = self::build_admin_mail( $form, $values, $settings );
				$args['to']      = array( $test_admin_email );
				$args['subject'] = __( '[TEST] ', 'ybp-cx-form' ) . $args['subject'];
				$args['headers'] = self::remove_recipient_headers( $args['headers'] );
				$results['admin'] = self::wp_mail( $args );
			}
		}

		if ( ! empty( $settings['autoreply_enabled'] ) ) {
			if ( ! $test_sender_email || ! is_email( $test_sender_email ) ) {
				$results['autoreply'] = false;
			} else {
				$args = self::build_autoreply_mail( $form, $values, $settings );
				$args['to']      = array( $test_sender_email );
				$args['subject'] = __( '[TEST] ', 'ybp-cx-form' ) . $args['subject'];
				$args['headers'] = self::remove_recipient_headers( $args['headers'] );
				$results['autoreply'] = self::wp_mail( $args );
			}
		}

		return $results;
	}

	private static function remove_recipient_headers( $headers ) {
		$clean = array();
		foreach ( (array) $headers as $header ) {
			if ( 0 === stripos( $header, 'Cc:' ) || 0 === stripos( $header, 'Bcc:' ) ) {
				continue;
			}
			$clean[] = $header;
		}
		return $clean;
	}

	private static function build_admin_mail( YBPCXF_Form $form, $values, $settings ) {
		$headers = self::base_headers(
			$settings['admin_from_name'],
			$settings['admin_from_email'],
			isset( $settings['admin_content_type'] ) ? $settings['admin_content_type'] : 'text'
		);

		$reply_key = sanitize_key( $settings['admin_reply_to_field'] );
		if ( $reply_key && ! empty( $values[ $reply_key ] ) && is_email( $values[ $reply_key ] ) ) {
			$headers[] = 'Reply-To: ' . sanitize_email( $values[ $reply_key ] );
		}

		foreach ( self::parse_emails( $settings['admin_cc'] ) as $email ) {
			$headers[] = 'Cc: ' . $email;
		}
		foreach ( self::parse_emails( $settings['admin_bcc'] ) as $email ) {
			$headers[] = 'Bcc: ' . $email;
		}

		return array(
			'to'      => self::parse_emails( $settings['admin_to'] ),
			'subject' => sanitize_text_field( self::replace_tags( $settings['admin_subject'], $form, $values, false ) ),
			'body'    => self::replace_tags( $settings['admin_body'], $form, $values, 'html' === ( $settings['admin_content_type'] ?? 'text' ) ),
			'headers' => $headers,
		);
	}

	private static function build_autoreply_mail( YBPCXF_Form $form, $values, $settings ) {
		$to_key = sanitize_key( $settings['autoreply_to_field'] );
		$to     = '';
		if ( $to_key && ! empty( $values[ $to_key ] ) && is_email( $values[ $to_key ] ) ) {
			$to = sanitize_email( $values[ $to_key ] );
		}

		$headers = self::base_headers(
			$settings['autoreply_from_name'],
			$settings['autoreply_from_email'],
			isset( $settings['autoreply_content_type'] ) ? $settings['autoreply_content_type'] : 'text'
		);
		if ( ! empty( $settings['autoreply_reply_to'] ) && is_email( $settings['autoreply_reply_to'] ) ) {
			$headers[] = 'Reply-To: ' . sanitize_email( $settings['autoreply_reply_to'] );
		}

		return array(
			'to'      => $to,
			'subject' => sanitize_text_field( self::replace_tags( $settings['autoreply_subject'], $form, $values, false ) ),
			'body'    => self::replace_tags( $settings['autoreply_body'], $form, $values, 'html' === ( $settings['autoreply_content_type'] ?? 'text' ) ),
			'headers' => $headers,
		);
	}

	private static function base_headers( $from_name, $from_email, $content_type = 'text' ) {
		$headers    = array();
		$from_name  = sanitize_text_field( $from_name );
		$from_email = sanitize_email( $from_email );
		if ( $from_email ) {
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );
		}
		if ( 'html' === $content_type ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}
		return $headers;
	}

	private static function wp_mail( $args ) {
		$defaults = array(
			'to'          => array(),
			'subject'     => '',
			'body'        => '',
			'headers'     => array(),
			'attachments' => array(),
		);
		$args = wp_parse_args( $args, $defaults );
		if ( empty( $args['to'] ) ) {
			return false;
		}
		return wp_mail( $args['to'], $args['subject'], $args['body'], $args['headers'], $args['attachments'] );
	}

	public static function replace_tags( $text, YBPCXF_Form $form, $values, $html = false ) {
		$site_name  = get_bloginfo( 'name' );
		$site_url   = home_url( '/' );
		$form_title = $form->get_title();

		if ( $html ) {
			$site_name  = esc_html( $site_name );
			$site_url   = esc_url( $site_url );
			$form_title = esc_html( $form_title );
		}

		$value_map = array(
			'site_name'  => $site_name,
			'site_url'   => $site_url,
			'form_title' => $form_title,
			'form_id'    => (string) $form->get_id(),
			'all_fields' => self::all_fields_text( $form, $values, $html ),
		);

		foreach ( $form->get_input_fields() as $field ) {
			$key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
			if ( ! $key ) {
				continue;
			}
			$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}
			$value = (string) $value;
			if ( $html ) {
				$value = esc_html( $value );
			}
			$value_map[ $key ] = $value;
		}

		// Human-readable tags such as {Email|email}. The label on the left is
		// intentionally informational; the stable key on the right is used.
		$text = preg_replace_callback(
			'/\{[^{}|]*\|([a-zA-Z0-9_:-]+)\}/',
			function ( $matches ) use ( $value_map ) {
				$key = sanitize_key( $matches[1] );
				return array_key_exists( $key, $value_map ) ? (string) $value_map[ $key ] : $matches[0];
			},
			(string) $text
		);

		$replacements = array();
		foreach ( $value_map as $key => $value ) {
			$replacements[ '{' . $key . '}' ] = $value;
			$replacements[ '{field:' . $key . '}' ] = $value;
		}

		$text = strtr( (string) $text, $replacements );
		return apply_filters( 'ybpcxf_mail_replaced_text', $text, $form, $values, $html );
	}

	private static function all_fields_text( YBPCXF_Form $form, $values, $html ) {
		$lines = array();
		foreach ( $form->get_input_fields() as $field ) {
			$key   = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
			$label = isset( $field['label'] ) && '' !== $field['label'] ? $field['label'] : $key;
			$type  = sanitize_key( $field['type'] ?? '' );
			if ( ! $key || ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$value = is_array( $values[ $key ] ) ? implode( ', ', $values[ $key ] ) : (string) $values[ $key ];
			$multiline = 'textarea' === $type || false !== strpos( $value, "\n" );

			if ( $html ) {
				if ( $multiline ) {
					$lines[] = '<div class="ybpcxf-mail-field"><strong>' . esc_html( $label ) . ':</strong><br>' . nl2br( esc_html( $value ) ) . '</div>';
				} else {
					$lines[] = '<div class="ybpcxf-mail-field"><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</div>';
				}
			} else {
				$lines[] = $multiline ? $label . ":\n" . $value : $label . ': ' . $value;
			}
		}

		return $html ? implode( "\n", $lines ) : implode( "\n", $lines );
	}

	private static function parse_emails( $emails ) {
		$emails = preg_split( '/[\s,;]+/', (string) $emails );
		$valid  = array();
		foreach ( $emails as $email ) {
			$email = sanitize_email( $email );
			if ( $email && is_email( $email ) ) {
				$valid[] = $email;
			}
		}
		return array_values( array_unique( $valid ) );
	}
}
