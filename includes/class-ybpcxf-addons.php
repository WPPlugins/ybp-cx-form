<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Addons {
	private static $addons = array();

	public static function register( $id, $args = array() ) {
		$id = sanitize_key( $id );
		if ( '' === $id || isset( self::$addons[ $id ] ) ) {
			return false;
		}

		$defaults = array(
			'name'             => $id,
			'version'          => '',
			'requires_ybpcxf'  => '',
			'description'      => '',
			'instance'         => null,
		);

		$args = wp_parse_args( $args, $defaults );
		$args = apply_filters( 'ybpcxf_addon_registration_args', $args, $id );
		self::$addons[ $id ] = $args;

		do_action( 'ybpcxf_addon_registered', $id, $args );
		return true;
	}

	public static function all() {
		return self::$addons;
	}

	public static function get( $id ) {
		$id = sanitize_key( $id );
		return isset( self::$addons[ $id ] ) ? self::$addons[ $id ] : null;
	}

	public static function is_compatible( $id ) {
		$addon = self::get( $id );
		if ( ! $addon ) {
			return false;
		}

		$requires = isset( $addon['requires_ybpcxf'] ) ? trim( (string) $addon['requires_ybpcxf'] ) : '';
		if ( '' === $requires ) {
			return true;
		}

		return version_compare( YBPCXF_VERSION, $requires, '>=' );
	}
}
