<?php
/**
 * Export history class.
 *
 * Manages export history logging and display.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and exports the export-history log.
 */
class Beardo_MUE_Export_History {

	/**
	 * Instance of this class.
	 *
	 * @var Beardo_MUE_Export_History|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Beardo_MUE_Export_History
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
		add_action( 'admin_post_beardo_mue_export_history', array( $this, 'export_history' ) );
	}

	/**
	 * Render history page.
	 */
	public function render_history_page() {
		if ( ! current_user_can( Beardo_MUE_Security::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'beardo-multisite-user-export' ) );
		}

		$history        = $this->get_history();
		$retention_days = get_site_option( 'beardo_mue_history_retention_days', 90 );

		?>
		<div class="beardo-mue-history-page">
			<p>
				<?php
				printf(
					/* translators: %d: number of days history records are kept. */
					esc_html__( 'View and manage export history. Records are automatically deleted after %d days.', 'beardo-multisite-user-export' ),
					(int) $retention_days
				);
				?>
			</p>

			<div class="beardo-mue-history-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="beardo-mue-inline-form">
					<input type="hidden" name="action" value="beardo_mue_export_history">
					<?php wp_nonce_field( Beardo_MUE_Security::NONCE_HISTORY ); ?>
					<input type="submit" class="button button-secondary" value="<?php esc_attr_e( 'Export History as CSV', 'beardo-multisite-user-export' ); ?>">
				</form>
			</div>

			<?php if ( empty( $history ) ) : ?>
				<div class="notice notice-info beardo-mue-history-notice">
					<p><?php esc_html_e( 'No export history found.', 'beardo-multisite-user-export' ); ?></p>
				</div>
			<?php else : ?>
				<?php $this->render_history_table( $history ); ?>

				<p class="beardo-mue-history-summary">
					<strong><?php esc_html_e( 'Total Exports:', 'beardo-multisite-user-export' ); ?></strong>
					<?php echo esc_html( number_format_i18n( count( $history ) ) ); ?> |
					<strong><?php esc_html_e( 'Retention Period:', 'beardo-multisite-user-export' ); ?></strong>
					<?php
					printf(
						/* translators: %d: number of days. */
						esc_html__( '%d days', 'beardo-multisite-user-export' ),
						(int) $retention_days
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the history entries table.
	 *
	 * @param array $history History entries.
	 */
	private function render_history_table( $history ) {
		?>
		<table class="wp-list-table widefat fixed striped beardo-mue-history-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date/Time', 'beardo-multisite-user-export' ); ?></th>
					<th scope="col"><?php esc_html_e( 'User', 'beardo-multisite-user-export' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Roles', 'beardo-multisite-user-export' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Site', 'beardo-multisite-user-export' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Users Exported', 'beardo-multisite-user-export' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Format', 'beardo-multisite-user-export' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array_reverse( $history ) as $entry ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $entry['timestamp'] ) ); ?></td>
						<td><?php echo esc_html( $entry['user_name'] ); ?></td>
						<td><?php echo esc_html( implode( ', ', $entry['roles'] ) ); ?></td>
						<td><?php echo esc_html( $this->get_site_label( (int) $entry['site_id'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $entry['user_count'] ) ); ?></td>
						<td><?php echo esc_html( strtoupper( $entry['format'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Get history entries.
	 *
	 * @return array History entries.
	 */
	private function get_history() {
		return get_site_option( 'beardo_mue_export_history', array() );
	}

	/**
	 * Resolve the display label for a history entry's site.
	 *
	 * @param int $site_id Site ID (0 for all sites).
	 * @return string Site label.
	 */
	private function get_site_label( $site_id ) {
		if ( 0 === $site_id ) {
			return __( 'All Sites', 'beardo-multisite-user-export' );
		}

		$site = get_site( $site_id );

		if ( null === $site ) {
			/* translators: %d: site ID that no longer exists. */
			return sprintf( __( 'Deleted site (#%d)', 'beardo-multisite-user-export' ), $site_id );
		}

		return (string) $site->blogname;
	}

	/**
	 * Export history as CSV.
	 */
	public function export_history() {
		if ( ! current_user_can( Beardo_MUE_Security::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'beardo-multisite-user-export' ) );
		}

		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, Beardo_MUE_Security::NONCE_HISTORY ) ) {
			wp_die( esc_html__( 'Security check failed.', 'beardo-multisite-user-export' ) );
		}

		$history = $this->get_history();

		if ( empty( $history ) ) {
			wp_die( esc_html__( 'No history to export.', 'beardo-multisite-user-export' ) );
		}

		$filename = 'export-history-' . gmdate( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to php://output, not the filesystem.
		$output = fopen( 'php://output', 'w' );

		// Add BOM for UTF-8.
		fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		fputcsv( $output, array( 'Date/Time', 'User', 'Roles', 'Site', 'Users Exported', 'Format' ) );

		foreach ( $history as $entry ) {
			fputcsv(
				$output,
				array(
					wp_date( 'Y-m-d H:i:s', $entry['timestamp'] ),
					Beardo_MUE_Security::escape_csv_injection( $entry['user_name'] ),
					Beardo_MUE_Security::escape_csv_injection( implode( ', ', $entry['roles'] ) ),
					Beardo_MUE_Security::escape_csv_injection( $this->get_site_label( (int) $entry['site_id'] ) ),
					(int) $entry['user_count'],
					Beardo_MUE_Security::escape_csv_injection( strtoupper( $entry['format'] ) ),
				)
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing php://output stream.
		fclose( $output );
		exit;
	}
}

