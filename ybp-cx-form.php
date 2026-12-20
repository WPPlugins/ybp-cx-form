<?php
/**
 * Plugin Name: YBP CX Form
 * Plugin URI:  https://your-best-partner.site/for-it-solution/
 * Description: Build flexible WordPress forms that can be used as form pages, shortcodes, or both.
 * Version:     1.1.6
 * Author:      minin4728
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ybp-cx-form
 * Domain Path: /languages
 * Requires at least: 6.7
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'YBPCXF_VERSION', '1.1.6' );
define( 'YBPCXF_SUBMISSION_API_VERSION', 1 );
define( 'YBPCXF_FILE', __FILE__ );
define( 'YBPCXF_DIR', plugin_dir_path( __FILE__ ) );
define( 'YBPCXF_URL', plugin_dir_url( __FILE__ ) );

require_once YBPCXF_DIR . 'includes/functions.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-addons.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-field-types.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-field-library.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-form-templates.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-mail-settings.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-form.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-layout-migrator.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-mailer.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-spam-storage.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-pending-report.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-spam.php';
require_once YBPCXF_DIR . 'admin/class-ybpcxf-spam-admin.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-post-type.php';
require_once YBPCXF_DIR . 'admin/class-ybpcxf-admin.php';
require_once YBPCXF_DIR . 'public/class-ybpcxf-public.php';
require_once YBPCXF_DIR . 'includes/class-ybpcxf-plugin.php';

register_activation_hook( __FILE__, array( 'YBPCXF_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'YBPCXF_Plugin', 'deactivate' ) );

YBPCXF_Plugin::instance();
