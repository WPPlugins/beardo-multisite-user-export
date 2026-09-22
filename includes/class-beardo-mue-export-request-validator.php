<?php
/**
 * Export request validator.
 *
 * Validates permissions, CSRF nonce, HTTPS, and request parameters for exports.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and normalizes incoming export requests.
 */
class Beardo_MUE_Export_Request_Validator {

	/**
	 * Validate the current export request and return normalized filters.
	 *
	 * Dies with an error message when the request fails permission, nonce,
	 * HTTPS, or parameter validation.
	 *
	 * @param array $valid_roles      Allowed role keys => labels.
	 * @param array $available_fields Allowed field keys => labels.
	 * @return array Normalized filters.
	 */
	public static function get_validated_filters( $valid_roles, $available_fields ) {
		if ( ! current_user_can( Beardo_MUE_Security::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to export users.', 'beardo-multisite-user-export' ) );
		}

		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, Beardo_MUE_Security::NONCE_EXPORT ) ) {
			wp_die( esc_html__( 'Security check failed.', 'beardo-multisite-user-export' ) );
		}

		if ( ! is_ssl() ) {
			wp_die( esc_html__( 'HTTPS is required to export user data. Please enable SSL/TLS on your site.', 'beardo-multisite-user-export' ) );
		}

		$roles  = self::read_sanitized_array_from_post( 'export_roles' );
		$fields = self::read_sanitized_array_from_post( 'fields' );

		if ( empty( $roles ) ) {
			wp_die( esc_html__( 'Please select at least one role to export.', 'beardo-multisite-user-export' ) );
		}

		if ( empty( $fields ) ) {
			wp_die( esc_html__( 'Please select at least one field to export.', 'beardo-multisite-user-export' ) );
		}

		$site_id = isset( $_POST['site_id'] ) ? (int) $_POST['site_id'] : 0;
		if ( 0 !== $site_id && ! Beardo_MUE_Security::is_valid_site_id( $site_id ) ) {
			wp_die( esc_html__( 'Invalid site selected.', 'beardo-multisite-user-export' ) );
		}

		$format = isset( $_POST['format'] ) ? sanitize_text_field( wp_unslash( $_POST['format'] ) ) : 'csv';
		$format = self::normalize_allowed_value( $format, Beardo_MUE_Spreadsheet_Writer::get_formats(), Beardo_MUE_Spreadsheet_Writer::FORMAT_CSV );

		$user_status = isset( $_POST['user_status'] ) ? sanitize_text_field( wp_unslash( $_POST['user_status'] ) ) : 'all';
		$user_status = self::normalize_allowed_value( $user_status, array( 'all', 'active', 'spam', 'deleted' ), 'all' );

		$date_from = isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '';
		$date_to   = isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '';

		$date_from = self::validate_date( $date_from );
		$date_to   = self::validate_date( $date_to );

		$roles  = self::filter_valid_keys( $roles, array_keys( (array) $valid_roles ), __( 'Invalid roles selected.', 'beardo-multisite-user-export' ) );
		$fields = self::filter_valid_keys( $fields, array_keys( (array) $available_fields ), __( 'Invalid fields selected.', 'beardo-multisite-user-export' ) );

		return array(
			'roles'       => $roles,
			'site_id'     => $site_id,
			'fields'      => $fields,
			'format'      => $format,
			'user_status' => $user_status,
			'date_from'   => $date_from,
			'date_to'     => $date_to,
		);
	}

	/**
	 * Read an array parameter from $_POST, unslashed and sanitized.
	 *
	 * Nonce verification happens in get_validated_filters() before any call.
	 *
	 * @param string $key POST key.
	 * @return array Sanitized values.
	 */
	private static function read_sanitized_array_from_post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in get_validated_filters().
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in get_validated_filters().
		return array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Return the value when allowed, otherwise the default.
	 *
	 * @param string $value          Submitted value.
	 * @param array  $allowed_values Allowlist.
	 * @param string $default_value  Fallback.
	 * @return string Allowed value.
	 */
	private static function normalize_allowed_value( $value, $allowed_values, $default_value ) {
		if ( ! in_array( $value, $allowed_values, true ) ) {
			return $default_value;
		}

		return $value;
	}

	/**
	 * Validate a date string strictly as Y-m-d.
	 *
	 * @param string $value Submitted date.
	 * @return string The date when valid, empty string otherwise.
	 */
	private static function validate_date( $value ) {
		if ( '' === $value ) {
			return '';
		}

		$parsed = DateTime::createFromFormat( 'Y-m-d', $value );

		if ( false === $parsed || $parsed->format( 'Y-m-d' ) !== $value ) {
			return '';
		}

		return $value;
	}

	/**
	 * Keep only values present in the allowlist; die when none remain.
	 *
	 * @param array  $values        Submitted values.
	 * @param array  $allowed_keys  Allowlist of keys.
	 * @param string $error_message Message when nothing valid remains.
	 * @return array Filtered values.
	 */
	private static function filter_valid_keys( $values, $allowed_keys, $error_message ) {
		$values = array_values( array_intersect( (array) $values, (array) $allowed_keys ) );

		if ( empty( $values ) ) {
			wp_die( esc_html( (string) $error_message ) );
		}

		return $values;
	}
}
