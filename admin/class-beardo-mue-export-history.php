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
			<p class="beardo-mue-intro">
				<?php
				printf(
					/* translators: %d: number of days history records are kept. */
					esc_html__( 'View and manage export history. Records are automatically deleted after %d days.', 'beardo-multisite-user-export' ),
					(int) $retention_days
				);
				?>
			</p>

			<div class="beardo-mue-card">
				<div class="beardo-mue-history-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="beardo-mue-inline-form">
						<input type="hidden" name="action" value="beardo_mue_export_history">
						<?php wp_nonce_field( Beardo_MUE_Security::NONCE_HISTORY ); ?>
						<button type="submit" name="format" value="<?php echo esc_attr( Beardo_MUE_Spreadsheet_Writer::FORMAT_CSV ); ?>" class="button button-secondary"><?php esc_html_e( 'Export History as CSV', 'beardo-multisite-user-export' ); ?></button>
						<button type="submit" name="format" value="<?php echo esc_attr( Beardo_MUE_Spreadsheet_Writer::FORMAT_EXCEL ); ?>" class="button button-secondary"><?php esc_html_e( 'Export History as Excel', 'beardo-multisite-user-export' ); ?></button>
					</form>
				</div>

				<?php if ( empty( $history ) ) : ?>
					<p class="beardo-mue-empty"><?php esc_html_e( 'No export history found.', 'beardo-multisite-user-export' ); ?></p>
				<?php else : ?>
					<div class="beardo-mue-table-wrap">
						<?php $this->render_history_table( $history ); ?>
					</div>

					<ul class="beardo-mue-meta">
						<li>
							<strong><?php esc_html_e( 'Total Exports:', 'beardo-multisite-user-export' ); ?></strong>
							<?php echo esc_html( number_format_i18n( count( $history ) ) ); ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Retention Period:', 'beardo-multisite-user-export' ); ?></strong>
							<?php
							printf(
								/* translators: %d: number of days. */
								esc_html__( '%d days', 'beardo-multisite-user-export' ),
								(int) $retention_days
							);
							?>
						</li>
					</ul>
				<?php endif; ?>
			</div>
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
		<table class="wp-list-table widefat striped beardo-mue-history-table">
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
	 * Export history as CSV or Excel, per the posted format.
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

		$format = $this->get_requested_format();

		if ( ! Beardo_MUE_Spreadsheet_Writer::is_supported( $format ) ) {
			wp_die( esc_html( Beardo_MUE_Spreadsheet_Writer::get_unsupported_message() ) );
		}

		$filename = 'export-history-' . gmdate( 'Y-m-d' ) . '.' . Beardo_MUE_Spreadsheet_Writer::get_extension( $format );

		Beardo_MUE_Spreadsheet_Writer::send(
			$format,
			$filename,
			array( 'Date/Time', 'User', 'Roles', 'Site', 'Users Exported', 'Format' ),
			$this->build_history_rows( $history ),
			'Export History'
		);
	}

	/**
	 * Read the posted format, allowlisted against the writer's formats.
	 *
	 * Nonce verification happens in export_history() before this is called.
	 *
	 * @return string Format key; CSV when missing or unrecognised.
	 */
	private function get_requested_format() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in export_history().
		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : '';

		if ( ! in_array( $format, Beardo_MUE_Spreadsheet_Writer::get_formats(), true ) ) {
			return Beardo_MUE_Spreadsheet_Writer::FORMAT_CSV;
		}

		return $format;
	}

	/**
	 * Build one row of raw cell values per history entry.
	 *
	 * @param array $history History entries.
	 * @return array Rows in column order.
	 */
	private function build_history_rows( $history ) {
		$rows = array();

		foreach ( $history as $entry ) {
			$rows[] = array(
				wp_date( 'Y-m-d H:i:s', $entry['timestamp'] ),
				$entry['user_name'],
				implode( ', ', $entry['roles'] ),
				$this->get_site_label( (int) $entry['site_id'] ),
				(int) $entry['user_count'],
				strtoupper( $entry['format'] ),
			);
		}

		return $rows;
	}
}
