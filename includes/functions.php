<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register an add-on with Contact X Form.
 *
 * @param string $id   Unique add-on id.
 * @param array  $args Add-on metadata.
 * @return bool
 */
function ybpcxf_register_addon( $id, $args = array() ) {
	return YBPCXF_Addons::register( $id, $args );
}

/**
 * Register a field type.
 *
 * @param string $type Unique field type.
 * @param array  $args Field definition.
 * @return bool
 */
function ybpcxf_register_field_type( $type, $args = array() ) {
	return YBPCXF_Field_Types::register( $type, $args );
}


/**
 * Register a reusable field library item.
 *
 * @param string $id   Unique library id.
 * @param array  $args Field definition.
 * @return bool
 */
function ybpcxf_register_field_library_item( $id, $args = array() ) {
	return YBPCXF_Field_Library::register( $id, $args );
}


/**
 * Register a reusable form template.
 *
 * @param string $id   Unique template id.
 * @param array  $args Template definition.
 * @return bool
 */
function ybpcxf_register_form_template( $id, $args = array() ) {
	return YBPCXF_Form_Templates::register( $id, $args );
}

/**
 * Get a form object.
 *
 * @param int $form_id Form post id.
 * @return YBPCXF_Form|null
 */
function ybpcxf_get_form( $form_id ) {
	$form_id = absint( $form_id );
	if ( ! $form_id || 'ybpcxf_form' !== get_post_type( $form_id ) ) {
		return null;
	}

	return new YBPCXF_Form( $form_id );
}

/**
 * Render a form.
 *
 * @param int   $form_id Form post id.
 * @param array $args    Render arguments.
 * @return string
 */
function ybpcxf_render_form( $form_id, $args = array() ) {
	return YBPCXF_Public::render_form( absint( $form_id ), $args );
}
