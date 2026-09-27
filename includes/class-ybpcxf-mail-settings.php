<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site-wide defaults used when a new form is created.
 */
class YBPCXF_Mail_Settings {
	const OPTION_NAME = 'ybpcxf_mail_defaults';

	public static function get_defaults() {
		$admin_email = sanitize_email( get_option( 'admin_email' ) );
		$user_email  = self::current_user_email();

		return array(
			'admin_to'          => $admin_email,
			'from_name'         => sanitize_text_field( get_bloginfo( 'name' ) ),
			'from_email'        => $admin_email,
			'reply_to_email'    => $admin_email,
			'test_sender_email' => $user_email ? $user_email : $admin_email,
		);
	}

	/**
	 * Save Contact X mail defaults once so later WordPress profile/settings
	 * changes do not silently change Contact X Form mail settings.
	 */
	public static function ensure_initialized() {
		$stored = get_option( self::OPTION_NAME, null );

		if ( ! is_array( $stored ) ) {
			add_option( self::OPTION_NAME, self::sanitize( self::get_defaults() ), '', false );
			return;
		}

		// Upgrade older installs only when the test-sender key did not exist yet.
		// An explicitly saved empty value is preserved.
		if ( ! array_key_exists( 'test_sender_email', $stored ) ) {
			$defaults                    = self::get_defaults();
			$stored['test_sender_email'] = $defaults['test_sender_email'];
			update_option( self::OPTION_NAME, self::sanitize( $stored ), false );
		}
	}

	public static function get() {
		$stored = get_option( self::OPTION_NAME, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return wp_parse_args( $stored, self::get_defaults() );
	}

	private static function current_user_email() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return '';
		}

		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return '';
		}

		$email = sanitize_email( $user->user_email );
		return is_email( $email ) ? $email : '';
	}

	public static function sanitize( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();
		$defaults = self::get_defaults();
		return array(
			'admin_to'       => self::sanitize_email_list( $settings['admin_to'] ?? $defaults['admin_to'] ),
			'from_name'      => sanitize_text_field( $settings['from_name'] ?? $defaults['from_name'] ),
			'from_email'     => sanitize_email( $settings['from_email'] ?? $defaults['from_email'] ),
			'reply_to_email' => sanitize_email( $settings['reply_to_email'] ?? $defaults['reply_to_email'] ),
			'test_sender_email' => sanitize_email( $settings['test_sender_email'] ?? '' ),
		);
	}

	private static function sanitize_email_list( $value ) {
		$parts = preg_split( '/[\s,;]+/', (string) $value );
		$valid = array();
		foreach ( $parts as $part ) {
			$email = sanitize_email( $part );
			if ( $email && is_email( $email ) ) {
				$valid[] = $email;
			}
		}
		return implode( ', ', array_values( array_unique( $valid ) ) );
	}
}
