<?php
/**
 * Plugin Name: Beardo Multisite User Export
 * Plugin URI: https://beardo.tools/plugins/multisite-user-export/
 * Description: Export users from WordPress multisite network by role, site, status, and date range. Supports CSV and Excel formats with comprehensive security measures.
 * Version: 1.4.0
 * Author: Beardo.Tools
 * Author URI: https://beardo.tools
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Network: true
 * Requires at least: 5.8
 * Requires PHP: 8.0
 * Text Domain: beardo-multisite-user-export
 * Domain Path: /languages
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'BEARDO_MUE_VERSION', '1.4.0' );
define( 'BEARDO_MUE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BEARDO_MUE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BEARDO_MUE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once BEARDO_MUE_PLUGIN_DIR . 'includes/class-beardo-mue.php'; // NOSONAR

/**
 * Activation hook.
 */
function beardo_mue_activate() {
	if ( ! is_multisite() ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die( esc_html__( 'This plugin requires WordPress Multisite to be enabled.', 'beardo-multisite-user-export' ) );
	}

	if ( ! current_user_can( 'manage_network' ) ) {
		wp_die( esc_html__( 'You do not have permission to activate this plugin.', 'beardo-multisite-user-export' ) );
	}

	// Set default options.
	add_site_option( 'beardo_mue_history_retention_days', 90 );
	add_site_option( 'beardo_mue_batch_size', 1000 );
	add_site_option( 'beardo_mue_role_cache_expiry', 3600 ); // 1 hour.

	// Clear any existing caches.
	delete_site_transient( 'beardo_mue_network_roles' );
	delete_site_transient( 'beardo_mue_network_role_counts' );
}
register_activation_hook( __FILE__, 'beardo_mue_activate' );

/**
 * Initialize plugin.
 *
 * @return Beardo_MUE
 */
function beardo_mue_init() {
	return Beardo_MUE::get_instance();
}

// Start the plugin.
beardo_mue_init();
