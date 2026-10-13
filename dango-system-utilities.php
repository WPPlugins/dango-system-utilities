<?php
/**
 * Plugin Name: Dango System Utilities
 * Plugin URI:  https://solutions.dango.pk/software/dango-utilities
 * Description: Unified admin, diagnostics, WooCommerce, cron, search analytics, CAPTCHA, and plugin-only data utilities by DANGO.
 * Version:     2.7.0
 * Author:      DANGO
 * Author URI:  https://solutions.dango.pk
 * Text Domain: dango-system-utilities
 * Requires at least: 6.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'DANGO_UTILITIES_VERSION', '2.7.0' );
define( 'DANGO_UTILITIES_FILE', __FILE__ );
define( 'DANGO_UTILITIES_DIR', plugin_dir_path( __FILE__ ) );
define( 'DANGO_UTILITIES_URL', plugin_dir_url( __FILE__ ) );
define( 'DANGO_UTILITIES_OPTION', 'dango_utilities_settings' );

require_once DANGO_UTILITIES_DIR . 'includes/class-dango-utilities-plugin.php';

register_activation_hook( __FILE__, array( 'Dango_Utilities_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Dango_Utilities_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Dango_Utilities_Plugin', 'instance' ) );
