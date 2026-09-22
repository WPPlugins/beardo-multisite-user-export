<?php
/**
 * Main plugin bootstrap class.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Beardo_MUE {

	/**
	 * Instance of this class.
	 *
	 * @var Beardo_MUE|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Beardo_MUE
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
		if ( ! is_multisite() ) {
			add_action( 'admin_notices', array( $this, 'multisite_required_notice' ) );
			return;
		}

		$this->load_dependencies();

		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Load plugin dependencies.
	 */
	private function load_dependencies() {
		require_once BEARDO_MUE_PLUGIN_DIR . 'includes/class-beardo-mue-security.php'; // NOSONAR
		require_once BEARDO_MUE_PLUGIN_DIR . 'includes/class-beardo-mue-spreadsheet-writer.php'; // NOSONAR
		require_once BEARDO_MUE_PLUGIN_DIR . 'includes/class-beardo-mue-export-request-validator.php'; // NOSONAR
		require_once BEARDO_MUE_PLUGIN_DIR . 'includes/class-beardo-mue-user-exporter.php'; // NOSONAR
		require_once BEARDO_MUE_PLUGIN_DIR . 'admin/class-beardo-mue-export-forms.php'; // NOSONAR
		require_once BEARDO_MUE_PLUGIN_DIR . 'admin/class-beardo-mue-admin-page.php'; // NOSONAR
		require_once BEARDO_MUE_PLUGIN_DIR . 'admin/class-beardo-mue-export-history.php'; // NOSONAR
	}

	/**
	 * Initialize plugin.
	 */
	public function init() {
		if ( is_admin() ) {
			Beardo_MUE_Admin_Page::get_instance();
			Beardo_MUE_Export_History::get_instance();
		}

		Beardo_MUE_User_Exporter::get_instance();
	}

	/**
	 * Show multisite required notice.
	 */
	public function multisite_required_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'Multisite User Export:', 'beardo-multisite-user-export' ); ?></strong>
				<?php esc_html_e( 'This plugin requires WordPress Multisite to be enabled.', 'beardo-multisite-user-export' ); ?>
			</p>
		</div>
		<?php
	}
}

