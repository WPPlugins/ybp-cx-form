<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built-in and add-on supplied form templates.
 */
class YBPCXF_Form_Templates {
	private static $registered      = array();
	private static $core_registered = false;

	/**
	 * Register the built-in templates.
	 */
	public static function register_core() {
		if ( self::$core_registered ) {
			return;
		}
		self::$core_registered = true;

		self::register(
			'blank',
			array(
				'label'       => __( 'Blank form', 'ybp-cx-form' ),
				'description'  => __( 'Start with only the standard email field.', 'ybp-cx-form' ),
				'slug'        => 'form',
				'page_content' => '',
				'fields'       => array(),
			)
		);

		self::register(
			'inquiry',
			array(
				'label'        => __( 'Contact form', 'ybp-cx-form' ),
				'description'  => __( 'A ready-to-use contact form with page content, confirmation, Thanks, and mail settings.', 'ybp-cx-form' ),
				'slug'         => 'contact',
				'page_content' => self::contact_page_content(),
				'fields'       => array(
					self::library_field( 'full_name', array( 'required' => 1 ) ),
					self::email_field( true ),
					self::library_field( 'phone' ),
					self::custom_field(
						'select',
						'inquiry_type',
						__( 'Inquiry type', 'ybp-cx-form' ),
						array(
							'choices'  => implode( "\n", array( __( 'Question', 'ybp-cx-form' ), __( 'Consultation', 'ybp-cx-form' ), __( 'Application', 'ybp-cx-form' ), __( 'Other', 'ybp-cx-form' ) ) ),
							'required' => 1,
						)
					),
					self::custom_field( 'textarea', 'message', __( 'Inquiry details', 'ybp-cx-form' ), array( 'required' => 1 ) ),
				),
				'settings'     => self::contact_settings(),
			)
		);

		self::register(
			'document_request',
			array(
				'label'        => __( 'Document request', 'ybp-cx-form' ),
				'description'  => __( 'A form for requesting brochures, guides, or other materials.', 'ybp-cx-form' ),
				'slug'         => 'request',
				'page_content' => self::simple_page_content( __( 'Document request', 'ybp-cx-form' ), __( 'Please enter the required information below to request materials.', 'ybp-cx-form' ) ),
				'fields'       => array(
					self::library_field( 'full_name', array( 'required' => 1 ) ),
					self::email_field( true ),
					self::library_field( 'company' ),
					self::library_field( 'phone' ),
					self::custom_field( 'text', 'requested_material', __( 'Requested material', 'ybp-cx-form' ), array( 'required' => 1 ) ),
					self::custom_field( 'textarea', 'remarks', __( 'Notes', 'ybp-cx-form' ) ),
				),
				'settings'    => array(
					'autoreply_enabled' => 1,
				),
			)
		);

		self::register(
			'service_application',
			array(
				'label'        => __( 'Service application', 'ybp-cx-form' ),
				'description'  => __( 'A basic application form for services or consultations.', 'ybp-cx-form' ),
				'slug'         => 'application',
				'page_content' => self::simple_page_content( __( 'Service application', 'ybp-cx-form' ), __( 'Please enter the required information below to apply for a service or consultation.', 'ybp-cx-form' ) ),
				'fields'       => array(
					self::library_field( 'full_name', array( 'required' => 1 ) ),
					self::email_field( true ),
					self::library_field( 'phone' ),
					self::custom_field( 'text', 'service_name', __( 'Requested service', 'ybp-cx-form' ), array( 'required' => 1 ) ),
					self::custom_field(
						'radio',
						'preferred_contact',
						__( 'Preferred contact method', 'ybp-cx-form' ),
						array(
							'choices' => implode( "\n", array( __( 'Email', 'ybp-cx-form' ), __( 'Telephone', 'ybp-cx-form' ) ) ),
						)
					),
					self::custom_field( 'textarea', 'remarks', __( 'Notes', 'ybp-cx-form' ) ),
				),
				'settings'    => array(
					'autoreply_enabled' => 1,
				),
			)
		);

		self::register(
			'event_application',
			array(
				'label'        => __( 'Event / seminar application', 'ybp-cx-form' ),
				'description'  => __( 'A simple event registration form that can later be extended by an add-on.', 'ybp-cx-form' ),
				'slug'         => 'event-entry',
				'page_content' => self::simple_page_content( __( 'Event / seminar application', 'ybp-cx-form' ), __( 'Please enter the required information below to register.', 'ybp-cx-form' ) ),
				'fields'       => array(
					self::library_field( 'full_name', array( 'required' => 1 ) ),
					self::email_field( true ),
					self::library_field( 'phone' ),
					self::custom_field( 'number', 'participants', __( 'Number of participants', 'ybp-cx-form' ), array( 'required' => 1 ) ),
					self::custom_field( 'textarea', 'remarks', __( 'Notes', 'ybp-cx-form' ) ),
				),
				'settings'    => array(
					'autoreply_enabled' => 1,
				),
			)
		);

		self::register(
			'survey',
			array(
				'label'        => __( 'Survey', 'ybp-cx-form' ),
				'description'  => __( 'A lightweight survey form with an optional email field.', 'ybp-cx-form' ),
				'slug'         => 'survey',
				'page_content' => self::simple_page_content( __( 'Survey', 'ybp-cx-form' ), __( 'Thank you for taking the time to complete this survey.', 'ybp-cx-form' ) ),
				'fields'       => array(
					self::email_field( false ),
					self::custom_field(
						'radio',
						'satisfaction',
						__( 'Overall satisfaction', 'ybp-cx-form' ),
						array(
							'choices' => implode( "\n", array( __( 'Very satisfied', 'ybp-cx-form' ), __( 'Satisfied', 'ybp-cx-form' ), __( 'Neutral', 'ybp-cx-form' ), __( 'Dissatisfied', 'ybp-cx-form' ) ) ),
						)
					),
					self::custom_field( 'textarea', 'comments', __( 'Comments', 'ybp-cx-form' ) ),
				),
			)
		);
	}

	/**
	 * Register a form template.
	 *
	 * @param string $id   Template ID.
	 * @param array  $args Template definition.
	 * @return bool
	 */
	public static function register( $id, $args = array() ) {
		$id = sanitize_key( $id );
		if ( '' === $id ) {
			return false;
		}

		$defaults = array(
			'label'        => $id,
			'description'  => '',
			'slug'         => '',
			'page_content' => '',
			'fields'       => array(),
			'layout'       => array(),
			'settings'     => array(),
		);
		$args = wp_parse_args( $args, $defaults );
		$args['label']       = sanitize_text_field( $args['label'] );
		$args['description']  = sanitize_text_field( $args['description'] );
		$args['slug']         = sanitize_title( $args['slug'] );
		$args['page_content'] = wp_kses_post( $args['page_content'] );
		$args['fields']       = is_array( $args['fields'] ) ? $args['fields'] : array();
		$args['settings']     = is_array( $args['settings'] ) ? $args['settings'] : array();

		if ( class_exists( 'YBPCXF_Layout_Migrator' ) ) {
			$native         = YBPCXF_Layout_Migrator::convert_fields( $args['fields'] );
			$args['fields'] = $native['fields'];
			$args['layout'] = $native['layout'];
		}

		self::$registered[ $id ] = $args;
		return true;
	}

	/**
	 * Get all templates.
	 *
	 * @return array
	 */
	public static function get_all() {
		self::register_core();
		$templates = apply_filters( 'ybpcxf_form_templates', self::$registered );
		return is_array( $templates ) ? $templates : array();
	}

	/**
	 * Get a template.
	 *
	 * @param string $id Template ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$id        = sanitize_key( $id );
		$templates = self::get_all();
		return isset( $templates[ $id ] ) && is_array( $templates[ $id ] ) ? $templates[ $id ] : null;
	}

	/**
	 * Create the first sample form without publishing a page automatically.
	 */
	public static function ensure_starter_form() {
		$query = new WP_Query(
			array(
				'post_type'              => 'ybpcxf_form',
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		if ( ! empty( $query->posts ) ) {
			return;
		}

		$template = self::get( 'inquiry' );
		if ( ! $template ) {
			return;
		}

		$starter_slug = sanitize_title( $template['slug'] ?? 'contact' );
		$starter_slug = wp_unique_post_slug( $starter_slug, 0, 'publish', 'ybpcxf_form', 0 );

		$post_id = wp_insert_post(
			array(
				'post_type'   => 'ybpcxf_form',
				'post_status' => 'draft',
				'post_title'   => __( 'Standard contact form', 'ybp-cx-form' ),
				'post_name'    => $starter_slug,
				'post_content' => wp_kses_post( $template['page_content'] ?? '' ),
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return;
		}

		$fields = YBPCXF_Form::ensure_standard_fields( $template['fields'] );
		update_post_meta( $post_id, '_ybpcxf_fields', $fields );
		update_post_meta( $post_id, '_ybpcxf_layout', YBPCXF_Layout_Migrator::normalize_layout( $template['layout'] ?? array() ) );
		update_post_meta( $post_id, '_ybpcxf_settings', self::template_settings( $template ) );
		update_post_meta( $post_id, '_ybpcxf_starter_form', 1 );
	}

	/**
	 * Refresh only the untouched starter form created by older development builds.
	 * User-edited starter forms are never overwritten.
	 */
	public static function maybe_refresh_starter_form() {
		$query = new WP_Query(
			array(
				'post_type'              => 'ybpcxf_form',
				'post_status'            => 'draft',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$post_id = 0;
		foreach ( $query->posts as $candidate_id ) {
			if ( 1 === absint( get_post_meta( $candidate_id, '_ybpcxf_starter_form', true ) ) ) {
				$post_id = absint( $candidate_id );
				break;
			}
		}
		if ( ! $post_id ) {
			return;
		}

		$post     = get_post( $post_id );
		$template = self::get( 'inquiry' );
		if ( ! $post instanceof WP_Post || ! $template ) {
			return;
		}

		// Development builds originally let WordPress derive a Japanese slug from
		// the starter title. Change only that untouched auto-derived slug; a slug
		// the user has edited manually is never overwritten.
		$auto_title_slug = sanitize_title( $post->post_title );
		if ( '' === $post->post_name || $post->post_name === $auto_title_slug ) {
			$desired_slug = sanitize_title( $template['slug'] ?? 'contact' );
			$desired_slug = wp_unique_post_slug( $desired_slug, $post_id, 'publish', 'ybpcxf_form', 0 );
			if ( $desired_slug && $desired_slug !== $post->post_name ) {
				wp_update_post( array( 'ID' => $post_id, 'post_name' => $desired_slug ) );
				$post = get_post( $post_id );
			}
		}

		$legacy_content = array(
			'',
			'Please use the form below to contact us.',
			'お問い合わせは下記フォームよりお願いいたします。',
		);
		if ( in_array( trim( (string) $post->post_content ), $legacy_content, true ) ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_kses_post( $template['page_content'] ?? '' ),
				)
			);
		}

		$settings = get_post_meta( $post_id, '_ybpcxf_settings', true );
		if ( ! is_array( $settings ) ) {
			return;
		}
		$legacy_confirm = array(
			'<h2>Please confirm your entries</h2>{confirmation_fields}<div class="ybpcxf-actions">{back_button}{send_button}</div>',
			'<h2>入力内容をご確認ください</h2>{confirmation_fields}<div class="ybpcxf-actions">{back_button}{send_button}</div>',
		);
		$legacy_thanks = array(
			'<h2>Thank you</h2><p>Your message has been sent.</p><div class="ybpcxf-actions">{back_to_form}</div>',
			'<h2>送信ありがとうございました</h2><p>送信が完了しました。</p><div class="ybpcxf-actions">{back_to_form}</div>',
		);
		$replacement = self::contact_settings();
		$legacy_admin_bodies = array(
			"An inquiry was submitted from the website.\n\nForm: {form_title}\n\n{all_fields}",
			"ウェブサイトからお問い合わせがありました。\n\nフォーム：{form_title}\n\n{all_fields}",
			"An inquiry was submitted from the website.\n\nForm: {Form name|form_title}\n\nFull name: {Full name|full_name}\nEmail: {Email|email}\nTelephone: {Telephone|phone}\nInquiry type: {Inquiry type|inquiry_type}\n\nInquiry details:\n{Inquiry details|message}",
			"Webサイトからお問い合わせがありました。\n\nフォーム：{フォーム名|form_title}\n\n氏名：{氏名|full_name}\nメールアドレス：{メールアドレス|email}\n電話番号：{電話番号|phone}\nお問い合わせ種別：{お問い合わせ種別|inquiry_type}\n\nお問い合わせ内容：\n{お問い合わせ内容|message}",
		);
		$legacy_autoreply_bodies = array(
			"Thank you for contacting us.\nWe received the following information.\n\n{all_fields}\n\nWe will review your message and respond in due course.\n\n{site_name}\n{site_url}",
			"お問い合わせありがとうございます。\n以下の内容で受け付けました。\n\n{all_fields}\n\n内容を確認のうえ、順次ご返信いたします。\n\n{site_name}\n{site_url}",
			"{Full name|full_name},\n\nThank you for contacting us.\nWe received your inquiry with the following information.\n\nFull name: {Full name|full_name}\nEmail: {Email|email}\nTelephone: {Telephone|phone}\nInquiry type: {Inquiry type|inquiry_type}\n\nInquiry details:\n{Inquiry details|message}\n\nWe will review your message and respond in due course.\n\n{Site name|site_name}\n{Site URL|site_url}",
			"{氏名|full_name} 様\n\nお問い合わせいただきありがとうございます。\n以下の内容でお問い合わせを受け付けました。\n\n氏名：{氏名|full_name}\nメールアドレス：{メールアドレス|email}\n電話番号：{電話番号|phone}\nお問い合わせ種別：{お問い合わせ種別|inquiry_type}\n\nお問い合わせ内容：\n{お問い合わせ内容|message}\n\n内容を確認のうえ、順次ご返信いたします。\n\n{サイト名|site_name}\n{サイトURL|site_url}",
		);
		$changed     = false;
		if ( isset( $settings['confirm_html'] ) && in_array( (string) $settings['confirm_html'], $legacy_confirm, true ) ) {
			$settings['confirm_html'] = $replacement['confirm_html'];
			$changed                  = true;
		}
		if ( isset( $settings['thanks_html'] ) && in_array( (string) $settings['thanks_html'], $legacy_thanks, true ) ) {
			$settings['thanks_html'] = $replacement['thanks_html'];
			$changed                 = true;
		}
		if ( isset( $settings['admin_body'] ) && in_array( (string) $settings['admin_body'], $legacy_admin_bodies, true ) ) {
			$settings['admin_body'] = $replacement['admin_body'];
			$settings['admin_subject'] = $replacement['admin_subject'];
			$changed = true;
		}
		if ( isset( $settings['autoreply_body'] ) && in_array( (string) $settings['autoreply_body'], $legacy_autoreply_bodies, true ) ) {
			$settings['autoreply_body'] = $replacement['autoreply_body'];
			$settings['autoreply_subject'] = $replacement['autoreply_subject'];
			$changed = true;
		}
		if ( $changed ) {
			update_post_meta( $post_id, '_ybpcxf_settings', wp_parse_args( $settings, self::template_settings( $template ) ) );
		}
	}

	/**
	 * Merge a template with the form defaults.
	 *
	 * @param array $template Template definition.
	 * @return array
	 */
	public static function template_settings( $template ) {
		$defaults = YBPCXF_Form::get_default_settings();
		$settings = isset( $template['settings'] ) && is_array( $template['settings'] ) ? $template['settings'] : array();
		return wp_parse_args( $settings, $defaults );
	}

	private static function contact_page_content() {
		return '<h2>' . esc_html__( 'Contact us', 'ybp-cx-form' ) . '</h2>'
			. '<p>' . esc_html__( 'If you have a question, consultation, or request, please contact us using the form below.', 'ybp-cx-form' ) . '</p>'
			. '<p>' . esc_html__( 'Enter the required information and click the Confirm button. We will review your message and respond in due course.', 'ybp-cx-form' ) . '</p>'
			. '<p>' . esc_html__( 'The information you enter will be used to respond to your inquiry.', 'ybp-cx-form' ) . '</p>'
			. '<p>' . esc_html__( 'If you do not receive a confirmation email after sending, please check the email address you entered and your spam folder.', 'ybp-cx-form' ) . '</p>';
	}

	private static function simple_page_content( $title, $body ) {
		return '<h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $body ) . '</p><p>' . esc_html__( 'Enter the required information and click the Confirm button.', 'ybp-cx-form' ) . '</p>';
	}

	private static function contact_settings() {
		return array(
			'autoreply_enabled'  => 1,
			'confirm_html'       => '<section class="ybpcxf-confirmation"><h2>' . esc_html__( 'Confirm your inquiry', 'ybp-cx-form' ) . '</h2><p>' . esc_html__( 'Please review the information below. If everything is correct, click the Send button.', 'ybp-cx-form' ) . '</p><div class="ybpcxf-confirmation-fields">{confirmation_fields}</div><div class="ybpcxf-actions ybpcxf-confirmation-actions">{back_button}{send_button}</div></section>',
			'thanks_html'        => '<section class="ybpcxf-thanks"><h2>' . esc_html__( 'Thank you for contacting us', 'ybp-cx-form' ) . '</h2><p>' . esc_html__( 'We have received your inquiry.', 'ybp-cx-form' ) . '</p><p>' . esc_html__( 'A confirmation email has been sent to the email address you entered.', 'ybp-cx-form' ) . '</p><p>' . esc_html__( 'We will review your message and respond in due course.', 'ybp-cx-form' ) . '</p><p>' . esc_html__( 'If you do not receive the confirmation email, please check the email address you entered and your spam folder.', 'ybp-cx-form' ) . '</p><div class="ybpcxf-actions ybpcxf-thanks-actions">{back_to_form}</div></section>',
			'admin_subject'      => __( '[Inquiry] {Form name|form_title}', 'ybp-cx-form' ),
			'admin_body'         => __( "An inquiry was submitted from the website.\n\nForm: {Form name|form_title}\n\n{All entered fields|all_fields}", 'ybp-cx-form' ),
			'autoreply_subject'  => __( 'We received your inquiry', 'ybp-cx-form' ),
			'autoreply_body'     => __( "{Full name|full_name},\n\nThank you for contacting us.\nWe received your inquiry with the following information.\n\n{All entered fields|all_fields}\n\nWe will review your message and respond in due course.\n\n{Site name|site_name}\n{Site URL|site_url}", 'ybp-cx-form' ),
		);
	}

	private static function base_field() {
		return array(
			'standard'       => '',
			'library_id'     => '',
			'type'           => 'text',
			'key'            => '',
			'label'          => '',
			'label_position' => 'top',
			'placeholder'    => '',
			'description'    => '',
			'choices'        => '',
			'content'        => '',
			'width'          => '100',
			'required'       => 0,
		);
	}

	private static function email_field( $required ) {
		$definitions = YBPCXF_Form::get_standard_field_definitions();
		$definition  = isset( $definitions['email'] ) && is_array( $definitions['email'] ) ? $definitions['email'] : array();
		$field       = wp_parse_args( $definition, self::base_field() );
		$field['standard']   = 'email';
		$field['library_id'] = '';
		$field['type']       = 'email';
		$field['key']        = 'email';
		$field['required']   = $required ? 1 : 0;
		return $field;
	}

	private static function library_field( $library_id, $overrides = array() ) {
		$definition = YBPCXF_Field_Library::get( $library_id );
		$field      = self::base_field();
		if ( $definition ) {
			$field['library_id']     = sanitize_key( $library_id );
			$field['type']           = sanitize_key( $definition['type'] ?? 'text' );
			$field['key']            = sanitize_key( $definition['key'] ?? $library_id );
			$field['label']          = sanitize_text_field( $definition['label'] ?? $library_id );
			$field['placeholder']    = sanitize_text_field( $definition['placeholder'] ?? '' );
			$field['description']    = sanitize_text_field( $definition['description'] ?? '' );
			$field['choices']        = sanitize_textarea_field( $definition['choices'] ?? '' );
			$field['width']          = in_array( (string) ( $definition['width'] ?? '100' ), array( '100', '75', '66', '50', '33', '25' ), true ) ? (string) $definition['width'] : '100';
			$field['required']       = ! empty( $definition['required'] ) ? 1 : 0;
			$field['label_position'] = in_array( (string) ( $definition['label_position'] ?? 'top' ), array( 'top', 'left', 'hidden' ), true ) ? (string) $definition['label_position'] : 'top';
		}
		return wp_parse_args( $overrides, $field );
	}

	private static function custom_field( $type, $key, $label, $overrides = array() ) {
		$field          = self::base_field();
		$field['type']  = sanitize_key( $type );
		$field['key']   = sanitize_key( $key );
		$field['label'] = sanitize_text_field( $label );
		return wp_parse_args( $overrides, $field );
	}
}
