<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YBPCXF_Plugin {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 10 );
		YBPCXF_Post_Type::init();
		add_action( 'init', array( 'YBPCXF_Post_Type', 'register' ), 5 );
		add_action( 'init', array( 'YBPCXF_Field_Types', 'register_core' ), 6 );
		add_action( 'init', array( 'YBPCXF_Field_Library', 'register_core' ), 6 );
		add_action( 'init', array( 'YBPCXF_Form_Templates', 'register_core' ), 6 );
		add_action( 'init', array( $this, 'register_addon_points' ), 7 );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 20 );

		YBPCXF_Admin::init();
		YBPCXF_Spam_Admin::init();
		YBPCXF_Pending_Report::init();
		add_action( 'ybpcxf_spam_cleanup', array( 'YBPCXF_Spam_Storage', 'cleanup' ) );
		YBPCXF_Public::init();

	}

	public function plugins_loaded() {
		do_action( 'ybpcxf_loaded', $this );
	}


	public function register_addon_points() {
		load_plugin_textdomain( 'ybp-cx-form', false, dirname( plugin_basename( YBPCXF_FILE ) ) . '/languages' );
		do_action( 'ybpcxf_register_addons' );
		do_action( 'ybpcxf_register_field_types' );
		do_action( 'ybpcxf_register_field_library' );
		do_action( 'ybpcxf_register_form_templates' );
	}

	public function maybe_upgrade() {
		if ( YBPCXF_Spam_Storage::install() && ! wp_next_scheduled( 'ybpcxf_spam_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'ybpcxf_spam_cleanup' );
		}
		$installed = (string) get_option( 'ybpcxf_version', '' );
		if ( YBPCXF_VERSION === $installed ) {
			return;
		}

		YBPCXF_Mail_Settings::ensure_initialized();
		YBPCXF_Layout_Migrator::migrate_all_forms();
		YBPCXF_Form_Templates::ensure_starter_form();
		YBPCXF_Form_Templates::maybe_refresh_starter_form();
		update_option( 'ybpcxf_version', YBPCXF_VERSION, false );
		do_action( 'ybpcxf_upgraded', $installed, YBPCXF_VERSION );
	}

	public static function activate() {
		YBPCXF_Spam_Storage::install();
		YBPCXF_Post_Type::register();
		YBPCXF_Field_Types::register_core();
		YBPCXF_Field_Library::register_core();
		YBPCXF_Form_Templates::register_core();
		YBPCXF_Mail_Settings::ensure_initialized();
		YBPCXF_Layout_Migrator::migrate_all_forms();
		YBPCXF_Form_Templates::ensure_starter_form();
		YBPCXF_Form_Templates::maybe_refresh_starter_form();
		update_option( 'ybpcxf_version', YBPCXF_VERSION, false );
		flush_rewrite_rules();
		do_action( 'ybpcxf_activated', YBPCXF_VERSION );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'ybpcxf_spam_cleanup' );
		wp_unschedule_hook( YBPCXF_Pending_Report::CRON );
		flush_rewrite_rules();
		do_action( 'ybpcxf_deactivated', YBPCXF_VERSION );
	}
}
