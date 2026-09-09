<?php
/**
 * User exporter class.
 *
 * Handles the export logic with chunked queries, security measures, and format options.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and streams user exports.
 */
class Beardo_MUE_User_Exporter {

	/**
	 * Instance of this class.
	 *
	 * @var Beardo_MUE_User_Exporter|null
	 */
	private static $instance = null;

	/**
	 * Batch size for chunked queries.
	 *
	 * @var int
	 */
	private $batch_size = 1000;

	/**
	 * Get instance.
	 *
	 * @return Beardo_MUE_User_Exporter
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->batch_size = (int) get_site_option( 'beardo_mue_batch_size', 1000 );
		add_action( 'admin_post_beardo_mue_export_users', array( $this, 'handle_export' ) );
	}

	/**
	 * Handle export request.
	 */
	public function handle_export() {
		$filters = Beardo_MUE_Export_Request_Validator::get_validated_filters(
			$this->get_all_network_roles(),
			$this->get_available_fields()
		);

		// Large networks need more headroom than the defaults.
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- admin-only bulk export; fails silently where disabled.
		wp_raise_memory_limit( 'admin' );

		$users_data = $this->get_users_chunked( $filters );

		if ( empty( $users_data['users'] ) ) {
			wp_die( esc_html__( 'No users found matching the criteria.', 'beardo-multisite-user-export' ) );
		}

		$this->log_export( $filters['roles'], $filters['site_id'], count( $users_data['users'] ), $filters['format'] );

		if ( 'excel' === $filters['format'] ) {
			$this->export_excel( $users_data, $filters['fields'], $filters['roles'], $filters['site_id'] );
		}

		$this->export_csv( $users_data, $filters['fields'], $filters['roles'], $filters['site_id'] );
	}

	/**
	 * Get all users with chunked queries.
	 *
	 * @param array $filters Normalized export filters.
	 * @return array Users and their associated sites.
	 */
	private function get_users_chunked( $filters ) {
		$users         = array();
		$user_sites    = array();
		$seen_user_ids = array();

		$site_id = isset( $filters['site_id'] ) ? (int) $filters['site_id'] : 0;
		$roles   = isset( $filters['roles'] ) && is_array( $filters['roles'] ) ? $filters['roles'] : array();

		if ( $site_id ) {
			$this->get_users_from_site( $site_id, $roles, $filters, $users, $user_sites, $seen_user_ids );
		} else {
			$sites = get_sites( array( 'number' => 10000 ) );
			foreach ( $sites as $site ) {
				$this->get_users_from_site( (int) $site->blog_id, $roles, $filters, $users, $user_sites, $seen_user_ids );
			}
		}

		return array(
			'users'      => $users,
			'user_sites' => $user_sites,
		);
	}

	/**
	 * Get users from a specific site.
	 *
	 * @param int   $blog_id       Site to query.
	 * @param array $roles         Role keys to include.
	 * @param array $filters       Normalized export filters.
	 * @param array $users         Accumulated users (by reference).
	 * @param array $user_sites    Accumulated site names per user (by reference).
	 * @param array $seen_user_ids Deduplication map (by reference).
	 */
	private function get_users_from_site( $blog_id, $roles, $filters, &$users, &$user_sites, &$seen_user_ids ) {
		switch_to_blog( (int) $blog_id );
		$site_name = (string) get_bloginfo( 'name' );

		foreach ( $roles as $role ) {
			$offset = 0;
			while ( true ) {
				$args       = $this->build_user_query_args( $role, $offset, $filters );
				$site_users = get_users( $args );

				$this->merge_site_users( $site_users, $filters, $site_name, $users, $user_sites, $seen_user_ids );

				if ( count( $site_users ) !== $this->batch_size ) {
					break;
				}

				$offset += $this->batch_size;
			}
		}

		restore_current_blog();
	}

	/**
	 * Build the get_users() arguments for one batch.
	 *
	 * @param string $role    Role key.
	 * @param int    $offset  Query offset.
	 * @param array  $filters Normalized export filters.
	 * @return array Query arguments.
	 */
	private function build_user_query_args( $role, $offset, $filters ) {
		$args = array(
			'role'   => (string) $role,
			'number' => $this->batch_size,
			'offset' => (int) $offset,
			'fields' => 'all',
		);

		$date_from = isset( $filters['date_from'] ) ? (string) $filters['date_from'] : '';
		$date_to   = isset( $filters['date_to'] ) ? (string) $filters['date_to'] : '';

		if ( '' !== $date_from || '' !== $date_to ) {
			$args['date_query'] = array();
			if ( '' !== $date_from ) {
				$args['date_query']['after'] = $date_from;
			}
			if ( '' !== $date_to ) {
				$args['date_query']['before']    = $date_to;
				$args['date_query']['inclusive'] = true;
			}
		}

		return $args;
	}

	/**
	 * Merge one site's users into the accumulated result set.
	 *
	 * @param array  $site_users    Users returned for this site/role batch.
	 * @param array  $filters       Normalized export filters.
	 * @param string $site_name     Current site name.
	 * @param array  $users         Accumulated users (by reference).
	 * @param array  $user_sites    Accumulated site names per user (by reference).
	 * @param array  $seen_user_ids Deduplication map (by reference).
	 */
	private function merge_site_users( $site_users, $filters, $site_name, &$users, &$user_sites, &$seen_user_ids ) {
		$user_status = isset( $filters['user_status'] ) ? (string) $filters['user_status'] : 'all';

		foreach ( $site_users as $user ) {
			if ( ! $this->user_matches_status( $user, $user_status ) ) {
				continue;
			}

			$user_id = (int) $user->ID;

			if ( ! isset( $user_sites[ $user_id ] ) ) {
				$user_sites[ $user_id ] = array();
			}

			if ( ! in_array( $site_name, $user_sites[ $user_id ], true ) ) {
				$user_sites[ $user_id ][] = $site_name;
			}

			if ( ! isset( $seen_user_ids[ $user_id ] ) ) {
				$seen_user_ids[ $user_id ] = true;
				$users[]                   = $user;
			}
		}
	}

	/**
	 * Check if user matches the status filter.
	 *
	 * @param WP_User|object $user   User object.
	 * @param string         $status Requested status filter.
	 * @return bool Whether the user matches.
	 */
	private function user_matches_status( $user, $status ) {
		$matches = true;

		if ( 'all' !== $status ) {
			$spam    = (bool) get_user_meta( $user->ID, 'spam', true );
			$deleted = (bool) get_user_meta( $user->ID, 'deleted', true );
			$active  = ( ! $spam && ! $deleted );

			if ( 'active' === $status ) {
				$matches = $active;
			} elseif ( 'spam' === $status ) {
				$matches = $spam;
			} elseif ( 'deleted' === $status ) {
				$matches = $deleted;
			}
		}

		return $matches;
	}

	/**
	 * Export as CSV.
	 *
	 * @param array $users_data Users and their sites.
	 * @param array $fields     Field keys to export.
	 * @param array $roles      Role keys included in the export.
	 * @param int   $site_id    Site ID (0 for all sites).
	 */
	private function export_csv( $users_data, $fields, $roles, $site_id ) {
		$users      = $users_data['users'];
		$user_sites = $users_data['user_sites'];

		$filename = $this->build_export_filename( $roles, $site_id, 'csv' );

		if ( ! ( defined( 'BEARDO_MUE_TEST_MODE' ) && BEARDO_MUE_TEST_MODE ) ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to php://output, not the filesystem.
		$output = fopen( 'php://output', 'w' );

		// Add BOM for UTF-8.
		fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		fputcsv( $output, $this->get_field_labels( $fields ) );

		foreach ( $users as $user ) {
			$row = array();

			foreach ( $fields as $field ) {
				$value = $this->get_user_field_value( $user, $field, $user_sites );
				$row[] = Beardo_MUE_Security::escape_csv_injection( $value );
			}

			fputcsv( $output, $row );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing php://output stream.
		fclose( $output );

		if ( defined( 'BEARDO_MUE_TEST_MODE' ) && BEARDO_MUE_TEST_MODE ) {
			return;
		}

		exit;
	}

	/**
	 * Export as Excel (SpreadsheetML XML format).
	 *
	 * @param array $users_data Users and their sites.
	 * @param array $fields     Field keys to export.
	 * @param array $roles      Role keys included in the export.
	 * @param int   $site_id    Site ID (0 for all sites).
	 */
	private function export_excel( $users_data, $fields, $roles, $site_id ) {
		$users      = $users_data['users'];
		$user_sites = $users_data['user_sites'];

		$filename = $this->build_export_filename( $roles, $site_id, 'xls' );

		if ( ! ( defined( 'BEARDO_MUE_TEST_MODE' ) && BEARDO_MUE_TEST_MODE ) ) {
			header( 'Content-Type: application/vnd.ms-excel; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
		}

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
		echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
		echo ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
		echo '<Worksheet ss:Name="Users">' . "\n";
		echo '<Table>' . "\n";

		echo '<Row>' . "\n";
		foreach ( $this->get_field_labels( $fields ) as $label ) {
			echo '<Cell><Data ss:Type="String">' . esc_html( (string) $label ) . '</Data></Cell>' . "\n";
		}
		echo '</Row>' . "\n";

		foreach ( $users as $user ) {
			echo '<Row>' . "\n";

			foreach ( $fields as $field ) {
				$value = $this->get_user_field_value( $user, $field, $user_sites );
				echo '<Cell><Data ss:Type="String">' . esc_html( (string) $value ) . '</Data></Cell>' . "\n";
			}

			echo '</Row>' . "\n";
		}

		echo '</Table>' . "\n";
		echo '</Worksheet>' . "\n";
		echo '</Workbook>' . "\n";

		if ( defined( 'BEARDO_MUE_TEST_MODE' ) && BEARDO_MUE_TEST_MODE ) {
			return;
		}

		exit;
	}

	/**
	 * Build the export download filename.
	 *
	 * @param array  $roles     Role keys included in the export.
	 * @param int    $site_id   Site ID (0 for all sites).
	 * @param string $extension File extension without dot.
	 * @return string Filename.
	 */
	private function build_export_filename( $roles, $site_id, $extension ) {
		$site_suffix  = $site_id ? '-site-' . $site_id : '-all-sites';
		$roles_suffix = sanitize_file_name( implode( '-', $roles ) );

		return 'users-' . $roles_suffix . $site_suffix . '-' . gmdate( 'Y-m-d' ) . '.' . $extension;
	}

	/**
	 * Resolve the header labels for the selected fields.
	 *
	 * @param array $fields Field keys to export.
	 * @return array Labels in field order.
	 */
	private function get_field_labels( $fields ) {
		$available_fields = $this->get_available_fields();
		$labels           = array();

		foreach ( $fields as $field ) {
			if ( isset( $available_fields[ $field ] ) ) {
				$labels[] = $available_fields[ $field ];
			}
		}

		return $labels;
	}

	/**
	 * Get a single export cell value for a user.
	 *
	 * @param WP_User|object $user       User object.
	 * @param string         $field      Field key.
	 * @param array          $user_sites Site names per user ID.
	 * @return mixed Cell value.
	 */
	private function get_user_field_value( $user, $field, $user_sites ) {
		$value = '';

		switch ( $field ) {
			case 'id':
				$value = $user->ID;
				break;
			case 'username':
				$value = $user->user_login;
				break;
			case 'email':
				$value = $user->user_email;
				break;
			case 'first_name':
				$value = get_user_meta( $user->ID, 'first_name', true );
				break;
			case 'last_name':
				$value = get_user_meta( $user->ID, 'last_name', true );
				break;
			case 'role':
				$value = implode( ', ', $user->roles );
				break;
			case 'registered':
				$value = gmdate( 'Y-m-d H:i:s', strtotime( $user->user_registered ) );
				break;
			case 'sites':
				$value = isset( $user_sites[ $user->ID ] ) ? implode( '; ', $user_sites[ $user->ID ] ) : '';
				break;
			case 'status':
				$value = $this->get_user_status( $user );
				break;
			default:
				$value = '';
				break;
		}

		return $value;
	}

	/**
	 * Get user status label.
	 *
	 * @param WP_User|object $user User object.
	 * @return string Status label.
	 */
	private function get_user_status( $user ) {
		$spam    = get_user_meta( $user->ID, 'spam', true );
		$deleted = get_user_meta( $user->ID, 'deleted', true );

		if ( ! empty( $deleted ) ) {
			return 'Deleted';
		}

		if ( ! empty( $spam ) ) {
			return 'Spam';
		}

		return 'Active';
	}

	/**
	 * Get all network roles from subsites.
	 *
	 * IMPORTANT: Roles can differ per subsite. We must load roles for each site,
	 * not just reuse the global wp_roles instance.
	 *
	 * @param bool $force_refresh Bypass and rebuild the cached role list.
	 * @return array Role keys => labels.
	 */
	public function get_all_network_roles( $force_refresh = false ) {
		if ( $force_refresh ) {
			delete_site_transient( 'beardo_mue_network_roles' );
		}

		$cached = get_site_transient( 'beardo_mue_network_roles' );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$all_roles = array();
		$site_ids  = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			$roles_obj = new WP_Roles( (int) $site_id );
			if ( ! isset( $roles_obj->roles ) || ! is_array( $roles_obj->roles ) ) {
				continue;
			}

			foreach ( $roles_obj->roles as $role_key => $role ) {
				if ( ! isset( $all_roles[ $role_key ] ) && isset( $role['name'] ) ) {
					$all_roles[ $role_key ] = $role['name'];
				}
			}
		}

		$cache_expiry = (int) get_site_option( 'beardo_mue_role_cache_expiry', 3600 );
		if ( $cache_expiry < 60 ) {
			$cache_expiry = 60;
		}
		set_site_transient( 'beardo_mue_network_roles', $all_roles, $cache_expiry );

		return $all_roles;
	}

	/**
	 * Get available export fields.
	 *
	 * @return array Field keys => labels.
	 */
	private function get_available_fields() {
		return array(
			'id'         => 'User ID',
			'username'   => 'Username',
			'email'      => 'Email',
			'first_name' => 'First Name',
			'last_name'  => 'Last Name',
			'role'       => 'Role(s)',
			'registered' => 'Registration Date',
			'sites'      => 'Sites',
			'status'     => 'Status',
		);
	}

	/**
	 * Log export to history.
	 *
	 * @param array  $roles      Role keys included in the export.
	 * @param int    $site_id    Site ID (0 for all sites).
	 * @param int    $user_count Number of exported users.
	 * @param string $format     Export format.
	 */
	private function log_export( $roles, $site_id, $user_count, $format ) {
		$history = get_site_option( 'beardo_mue_export_history', array() );

		$history[] = array(
			'timestamp'  => time(),
			'user_id'    => get_current_user_id(),
			'user_name'  => wp_get_current_user()->user_login,
			'roles'      => $roles,
			'site_id'    => $site_id,
			'user_count' => $user_count,
			'format'     => $format,
		);

		$retention_days = get_site_option( 'beardo_mue_history_retention_days', 90 );
		$cutoff_time    = time() - ( $retention_days * DAY_IN_SECONDS );

		$history = array_filter(
			$history,
			static function ( $entry ) use ( $cutoff_time ) {
				return $entry['timestamp'] >= $cutoff_time;
			}
		);

		update_site_option( 'beardo_mue_export_history', $history );
	}
}
