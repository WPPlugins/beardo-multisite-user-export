<?php
/**
 * Shared security helpers and constants.
 *
 * Central home for capability/nonce action names, CSV formula-injection
 * escaping, and server-side site ID validation.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Security constants and helpers shared across the plugin.
 */
class Beardo_MUE_Security {

	/**
	 * Capability required for every plugin action.
	 */
	const CAP_MANAGE = 'manage_network';

	/**
	 * Nonce action for admin AJAX requests.
	 */
	const NONCE_AJAX = 'beardo_mue_ajax_nonce';

	/**
	 * Nonce action for user export requests.
	 */
	const NONCE_EXPORT = 'beardo_mue_export_users';

	/**
	 * Nonce action for history export requests.
	 */
	const NONCE_HISTORY = 'beardo_mue_export_history';

	/**
	 * Escape a value against CSV/Excel formula injection.
	 *
	 * Values beginning with a formula trigger character are prefixed with a
	 * single quote so spreadsheet applications treat them as text.
	 *
	 * @param mixed $value Raw cell value.
	 * @return string Escaped value.
	 */
	public static function escape_csv_injection( $value ) {
		$value = (string) $value;

		if ( strlen( $value ) > 0 && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}

	/**
	 * Validate a posted site ID against the sites that actually exist.
	 *
	 * @param int $site_id Site ID to validate.
	 * @return bool True when the site exists on this network.
	 */
	public static function is_valid_site_id( $site_id ) {
		$site_id = (int) $site_id;

		if ( $site_id < 1 ) {
			return false;
		}

		return null !== get_site( $site_id );
	}
}
