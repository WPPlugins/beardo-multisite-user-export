<?php
/**
 * Uninstall script.
 *
 * Removes all plugin data when uninstalled.
 *
 * @package Beardo_MUE
 */

// Exit if not called from WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Check if user has permission. WP-CLI runs uninstall with no logged-in
// user, so allow that context through rather than silently leaving data behind.
$beardo_mue_is_cli = defined( 'WP_CLI' ) && WP_CLI;
if ( ! $beardo_mue_is_cli && ! current_user_can( 'manage_network' ) ) {
	exit;
}

// Delete site options (exact list of options this plugin owns).
delete_site_option( 'beardo_mue_history_retention_days' );
delete_site_option( 'beardo_mue_batch_size' );
delete_site_option( 'beardo_mue_role_cache_expiry' );
delete_site_option( 'beardo_mue_export_history' );

// Delete transients.
delete_site_transient( 'beardo_mue_network_roles' );
delete_site_transient( 'beardo_mue_network_role_counts' );

// Note: We intentionally leave no trace as per requirements.
// This plugin only creates the options/transients deleted above; avoid direct DB queries.
