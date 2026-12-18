<?php
/**
 * Admin page class.
 *
 * Handles the network admin interface for user export.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Network admin screen for exporting users.
 */
class Beardo_MUE_Admin_Page {

	/**
	 * Transient key for cached network role counts.
	 */
	const ROLE_COUNTS_TRANSIENT = 'beardo_mue_network_role_counts';

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'beardo-mue-export-users';

	/**
	 * Section keys, as they appear in the ?tab= query argument.
	 */
	const TAB_BY_SITE = 'by-site';
	const TAB_BY_ROLE = 'by-role';
	const TAB_HISTORY = 'history';

	/**
	 * Instance of this class.
	 *
	 * @var Beardo_MUE_Admin_Page|null
	 */
	private static $instance = null;

	/**
	 * Form renderer.
	 *
	 * @var Beardo_MUE_Export_Forms
	 */
	private $forms;

	/**
	 * Get instance.
	 *
	 * @return Beardo_MUE_Admin_Page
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
		$this->forms = new Beardo_MUE_Export_Forms();

		add_action( 'network_admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_beardo_mue_get_site_roles', array( $this, 'ajax_get_site_roles' ) );
	}

	/**
	 * Add menu to network admin.
	 */
	public function add_menu() {
		$menu_label = __( 'Export Users', 'beardo-multisite-user-export' );

		add_submenu_page(
			'users.php',
			$menu_label,
			$menu_label,
			Beardo_MUE_Security::CAP_MANAGE,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'users_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'beardo-mue-admin-style', BEARDO_MUE_PLUGIN_URL . 'assets/admin-style.css', array(), BEARDO_MUE_VERSION );
		wp_enqueue_script( 'beardo-mue-admin-script', BEARDO_MUE_PLUGIN_URL . 'assets/admin-script.js', array( 'jquery' ), BEARDO_MUE_VERSION, true );

		wp_localize_script(
			'beardo-mue-admin-script',
			'beardoMueAjax',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Beardo_MUE_Security::NONCE_AJAX ),
				'strings' => $this->get_script_strings(),
			)
		);
	}

	/**
	 * Translatable strings used by the admin script.
	 *
	 * @return array String keys => translated text.
	 */
	private function get_script_strings() {
		return array(
			'exporting'         => __( 'Exporting… Please wait', 'beardo-multisite-user-export' ),
			'exportStarted'     => __( 'Export started. Your download should begin shortly.', 'beardo-multisite-user-export' ),
			'exportNoDownload'  => __( 'Export started. If you did not receive a download, check browser download settings or try again.', 'beardo-multisite-user-export' ),
			'exportFinished'    => __( 'Export finished. If your download did not start, please check browser download settings.', 'beardo-multisite-user-export' ),
			/* translators: %s: error detail returned by the server. */
			'exportFailed'      => __( 'Export failed: %s', 'beardo-multisite-user-export' ),
			'exportSubmitError' => __( 'Export failed: unable to submit the form.', 'beardo-multisite-user-export' ),
			'noRoles'           => __( 'No roles found for this site.', 'beardo-multisite-user-export' ),
			/* translators: %s: error detail returned by the server. */
			'rolesError'        => __( 'Error loading roles: %s', 'beardo-multisite-user-export' ),
			'rolesRequestError' => __( 'Error loading roles. Please try again.', 'beardo-multisite-user-export' ),
			'selectSite'        => __( 'Please select a site first.', 'beardo-multisite-user-export' ),
			'selectRole'        => __( 'Please select at least one role to export.', 'beardo-multisite-user-export' ),
			'selectField'       => __( 'Please select at least one field to export.', 'beardo-multisite-user-export' ),
			'dateOrder'         => __( 'The "From" date must be earlier than the "To" date.', 'beardo-multisite-user-export' ),
		);
	}

	/**
	 * AJAX handler to get site-specific roles.
	 */
	public function ajax_get_site_roles() {
		if ( ! current_user_can( Beardo_MUE_Security::CAP_MANAGE ) ) {
			wp_send_json_error( __( 'Permission denied.', 'beardo-multisite-user-export' ) );
		}

		$nonce = isset( $_POST['nonce'] ) ? sanitize_key( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, Beardo_MUE_Security::NONCE_AJAX ) ) {
			wp_send_json_error( __( 'Security check failed.', 'beardo-multisite-user-export' ) );
		}

		$site_id = isset( $_POST['site_id'] ) ? absint( wp_unslash( $_POST['site_id'] ) ) : 0;

		if ( ! Beardo_MUE_Security::is_valid_site_id( $site_id ) ) {
			wp_send_json_error( __( 'Invalid site ID.', 'beardo-multisite-user-export' ) );
		}

		wp_send_json_success( $this->get_site_roles_with_counts( $site_id ) );
	}

	/**
	 * Get roles with user counts for a specific site.
	 *
	 * @param int $site_id Site ID.
	 * @return array Roles with counts.
	 */
	private function get_site_roles_with_counts( $site_id ) {
		$roles_with_counts = array();

		// Load the site's roles explicitly (roles can vary per subsite).
		$roles_obj = new WP_Roles( (int) $site_id );
		$roles     = ( isset( $roles_obj->roles ) && is_array( $roles_obj->roles ) ) ? $roles_obj->roles : array();

		// User counts require querying within that blog context.
		switch_to_blog( (int) $site_id );

		$counts     = count_users();
		$avail_role = isset( $counts['avail_roles'] ) && is_array( $counts['avail_roles'] ) ? $counts['avail_roles'] : array();

		foreach ( $roles as $role_key => $role ) {
			$roles_with_counts[] = array(
				'key'   => $role_key,
				'name'  => isset( $role['name'] ) ? $role['name'] : $role_key,
				'count' => isset( $avail_role[ $role_key ] ) ? (int) $avail_role[ $role_key ] : 0,
			);
		}

		restore_current_blog();

		return $roles_with_counts;
	}

	/**
	 * Get all network roles with unique user counts, cached briefly.
	 *
	 * Counting unique users per role requires visiting every site, which is
	 * expensive on large networks — so the result is cached for five minutes.
	 *
	 * @return array Role keys => array with name and count.
	 */
	private function get_network_roles_with_counts() {
		$cached = get_site_transient( self::ROLE_COUNTS_TRANSIENT );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$exporter = Beardo_MUE_User_Exporter::get_instance();

		// Force refresh here so the UI reflects all subsite roles even if a
		// previous cached value was incomplete.
		$all_roles = $exporter->get_all_network_roles( true );

		// Collect unique user IDs per role across all sites.
		$role_counts = array();
		$site_ids    = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );

			foreach ( array_keys( $all_roles ) as $role_key ) {
				$users = get_users(
					array(
						'role'   => $role_key,
						'fields' => 'ID',
					)
				);
				if ( ! isset( $role_counts[ $role_key ] ) ) {
					$role_counts[ $role_key ] = array();
				}
				foreach ( $users as $user_id ) {
					$role_counts[ $role_key ][ $user_id ] = true;
				}
			}

			restore_current_blog();
		}

		$roles_with_counts = array();
		foreach ( $all_roles as $role_key => $role_name ) {
			$roles_with_counts[ $role_key ] = array(
				'name'  => $role_name,
				'count' => isset( $role_counts[ $role_key ] ) ? count( $role_counts[ $role_key ] ) : 0,
			);
		}

		set_site_transient( self::ROLE_COUNTS_TRANSIENT, $roles_with_counts, 5 * MINUTE_IN_SECONDS );

		return $roles_with_counts;
	}

	/**
	 * Section => label, in display order.
	 *
	 * @return array<string,string>
	 */
	public function get_tabs() {
		return array(
			self::TAB_BY_SITE => __( 'Export by Site', 'beardo-multisite-user-export' ),
			self::TAB_BY_ROLE => __( 'Export by Role', 'beardo-multisite-user-export' ),
			self::TAB_HISTORY => __( 'Export History', 'beardo-multisite-user-export' ),
		);
	}

	/**
	 * Section named in the URL, allowlisted against get_tabs().
	 *
	 * @return string Section key; the by-site export when missing or unknown.
	 */
	private function get_current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab navigation.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return isset( $this->get_tabs()[ $tab ] ) ? $tab : self::TAB_BY_SITE;
	}

	/**
	 * Render admin page.
	 *
	 * The family's standard network-admin layout: sections down the left as
	 * plain links beside a content column. #beardo-mue-root carries
	 * .beardo-mue-console, the class the stylesheet's token layer is scoped
	 * to, so an admin theme re-themes the screen by re-declaring the tokens.
	 */
	public function render_page() {
		if ( ! current_user_can( Beardo_MUE_Security::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'beardo-multisite-user-export' ) );
		}

		$active_tab = $this->get_current_tab();

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Multisite User Export', 'beardo-multisite-user-export' ); ?></h1>

			<div id="beardo-mue-root" class="beardo-mue-console">
				<div class="beardo-mue-layout">
					<?php $this->render_nav( $active_tab ); ?>
					<div class="beardo-mue-content">
						<?php $this->render_tab_content( $active_tab ); ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the open section.
	 *
	 * @param string $active_tab Open section key.
	 */
	private function render_tab_content( $active_tab ) {
		$is_ssl = is_ssl();

		if ( self::TAB_HISTORY === $active_tab ) {
			Beardo_MUE_Export_History::get_instance()->render_history_page();
		} elseif ( self::TAB_BY_ROLE === $active_tab ) {
			$this->forms->render_by_role_form( $this->get_network_roles_with_counts(), $is_ssl );
		} else {
			$this->forms->render_by_site_form( $is_ssl );
		}
	}

	/**
	 * Sections down the left. Plain links, so each section has its own URL.
	 *
	 * @param string $active_tab Open section key.
	 */
	private function render_nav( $active_tab ) {
		?>
		<nav class="beardo-mue-tabs" aria-label="<?php esc_attr_e( 'User Export sections', 'beardo-multisite-user-export' ); ?>">
			<?php foreach ( $this->get_tabs() as $tab => $label ) : ?>
				<a class="beardo-mue-tab" href="<?php echo esc_url( $this->get_tab_url( $tab ) ); ?>"<?php echo $active_tab === $tab ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * URL of one section.
	 *
	 * @param string $tab Section key.
	 * @return string
	 */
	private function get_tab_url( $tab ) {
		return add_query_arg(
			array(
				'page' => self::PAGE_SLUG,
				'tab'  => $tab,
			),
			network_admin_url( 'users.php' )
		);
	}
}

