# YBP CX Form Add-on API — 0.1.9.4.1

YBP CX Form is designed so additional products can extend the form core without placing CRM, booking, events, mail delivery, payment, or other large features inside the core plugin.

## Register an add-on

Register on `ybpcxf_register_addons`, which runs after the core field registry is available:

```php
add_action( 'ybpcxf_register_addons', function () {
    ybpcxf_register_addon(
        'ybp-example-addon',
        array(
            'name'            => 'YBP Example Add-on',
            'version'         => '0.1.0',
            'requires_ybpcxf' => '0.1.0',
            'description'     => 'Example extension.',
        )
    );
} );
```

The core registry can check whether the installed YBP CX Form version meets the add-on's minimum requirement.

## Register a custom field type

```php
add_action( 'ybpcxf_register_field_types', function () {
    ybpcxf_register_field_type(
        'example_code',
        array(
            'label'       => 'Example code',
            'input'       => true,
            'sanitize_cb' => 'sanitize_text_field',
            'render_cb'   => function ( $field, $values, $errors, $form ) {
                // Return field markup. Core applies the form HTML allowlist.
                // Enqueue scripts/styles with WordPress APIs instead of inline code.
                return '<div>...</div>';
            },
            'validate_cb' => function ( $value, $field, $form ) {
                return '';
            },
        )
    );
} );
```

For choice-based custom fields, add `'choices' => true`. For builder content blocks, add `'content' => true`.


## Register a reusable field library item

Reusable semantic fields can be added without forcing them into every form:

```php
add_action( 'ybpcxf_register_field_library', function () {
    ybpcxf_register_field_library_item(
        'member_number',
        array(
            'label' => 'Member number',
            'type'  => 'text',
            'key'   => 'member_number',
        )
    );
} );
```

The field appears in the Form Builder field library. Its `key` and `type` remain stable when reused, while the form can still change presentation settings such as label, width, placeholder, description, and required/optional status.

Use `ybpcxf_field_library_definitions` to filter the complete registered library when necessary.

## Submission hooks

The main flow exposes the following extension points:

```text
ybpcxf_before_process
    ↓
ybpcxf_validate_field
ybpcxf_validate_submission
    ↓
ybpcxf_submission_values
    ↓
ybpcxf_before_send
    ↓
ybpcxf_before_send_emails
ybpcxf_admin_mail_args
ybpcxf_autoreply_mail_args
ybpcxf_after_send_emails
    ↓
ybpcxf_after_send
```

`ybpcxf_admin_mail_args` and `ybpcxf_autoreply_mail_args` receive a mail argument array with `to`, `subject`, `body`, `headers`, and optional `attachments`, so an add-on can modify delivery without replacing the form processor.

## Rendering hooks

Use these without modifying the core renderer:

```text
ybpcxf_before_form
ybpcxf_render_field_html
ybpcxf_after_form
ybpcxf_render_form_html
ybpcxf_field_choices
```

## Admin extension point

`ybpcxf_admin_metaboxes` runs when form metaboxes are registered. An add-on can use it to add its own settings metabox. Add-on settings should use its own prefix and storage keys rather than changing core keys directly.

## Core separation rule

The core plugin owns:

- form definition and layout
- dedicated form page
- shortcode rendering
- validation
- confirmation screen
- sending
- Thanks handling
- core mail settings
- built-in spam protection, moderation and optional CAPTCHA verification

Features such as CRM/customer records, bookings, events, bulk mail, payment, other external service integrations, and other domain-specific workflows should be implemented as add-ons and connect through public APIs/actions/filters.

## Standard fields and the field library

YBP CX Form always provides the standard `email` field. Its field key and type are fixed so mail settings and add-ons can reliably identify the sender email address. The label, width, placeholder, description, and required setting remain editable.

The core also provides optional reusable library fields such as `full_name`, `last_name`, `first_name`, `full_name_kana`, `last_name_kana`, `first_name_kana`, telephone, company, address, and date of birth. These are not automatically inserted into a form.

Add-ons should normally add optional semantic fields with `ybpcxf_register_field_library_item()`. Use the `ybpcxf_standard_fields` filter only for fields that an add-on truly requires to exist in every form. A standard field definition must provide a stable `key` and `type`. Standard fields cannot be removed or have their key/type changed in the Form Builder.


## Confirmation / Thanks extension points

Version 0.1.9 also exposes the stage templates used by the no-reload flow:

- `ybpcxf_confirmation_template`
- `ybpcxf_render_confirmation_html`
- `ybpcxf_thanks_template`
- `ybpcxf_render_thanks_html`
- `ybpcxf_duplicate_submission_blocked`

Add-ons can use these hooks to add display elements or integrations without replacing the core form-processing flow.

## Submission API v1 (Form 1.1.0)

Use the `YBPCXF_SUBMISSION_API_VERSION` constant to detect support. Form calls `ybpcxf_prepare_submission` with the submission context, the form and the final validated values after spam checks and before production email. Return the context, or a `WP_Error` when no durable side effect has occurred. Use the validated token as an idempotency key. Never replace the form ID, token or test-mode flag.

The context includes `form_id`, `submission_token`, `test_mode`, `accepted` (null or bool), `duplicate` (bool) and `addons` (array). Set `accepted` to true only after saving the intake durably. Set `duplicate` if the intake has already been processed. Use your add-on ID under `addons`. Existing production mail and submission hooks keep their argument order and receive the context as an optional final argument. Test sends do not call the intake filter.

Return valid string field keys through `ybpcxf_spam_extension_fields` (keys, form) if your add-on injects its own controls into `ybpcxf_field`. This prevents the keys from being considered unknown-field signals and does not permit those values in Form's own mail or storage automatically.

## Form templates

Register a starter form template from an add-on:

```php
ybpcxf_register_form_template(
    'my_template',
    array(
        'label'       => 'My template',
        'description'  => 'Example starter layout.',
        'page_content' => '<h2>Example</h2><p>Intro text.</p>',
        'fields'       => array(),
        'settings'    => array(),
    )
);
```

Templates can include form-page content as well as fields and settings. They are copied into a form and are not kept linked to the original template. Add-ons can also use the `ybpcxf_form_templates` filter.

