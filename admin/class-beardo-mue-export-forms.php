<?php
/**
 * Export form renderer.
 *
 * Renders the by-role and by-site export forms for the network admin screen.
 * Each setting is its own card (the family's standard admin look); the ids
 * and classes admin-script.js reads are part of the markup contract.
 *
 * @package Beardo_MUE
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the export forms.
 */
class Beardo_MUE_Export_Forms {

	/**
	 * Render export by role form (network-wide).
	 *
	 * @param array $roles_with_counts Role keys => array with name and count.
	 * @param bool  $is_ssl            Whether the current request is over HTTPS.
	 */
	public function render_by_role_form( $roles_with_counts, $is_ssl ) {
		?>
		<div class="beardo-mue-export-form">
			<?php $this->render_ssl_warning( $is_ssl ); ?>

			<p class="beardo-mue-intro">
				<strong><?php esc_html_e( 'Network-Wide Export:', 'beardo-multisite-user-export' ); ?></strong>
				<?php esc_html_e( 'Select roles to export users across all sites in the network. Users will be deduplicated and shown with all their associated sites.', 'beardo-multisite-user-export' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="beardo-mue-export-form-role" class="beardo-mue-export-form-main">
				<input type="hidden" name="action" value="beardo_mue_export_users">
				<input type="hidden" name="export_mode" value="by_role">
				<input type="hidden" name="site_id" value="0">
				<?php wp_nonce_field( Beardo_MUE_Security::NONCE_EXPORT ); ?>

				<div class="beardo-mue-card">
					<fieldset>
						<legend class="beardo-mue-card-title"><?php esc_html_e( 'User Roles', 'beardo-multisite-user-export' ); ?></legend>
						<p class="description"><?php esc_html_e( 'Select one or more roles. Counts show unique users across the network.', 'beardo-multisite-user-export' ); ?></p>
						<?php $this->render_select_buttons( 'roles' ); ?>
						<div class="beardo-mue-checkbox-grid">
							<?php foreach ( $roles_with_counts as $role_key => $role_data ) : ?>
								<label>
									<input type="checkbox" name="export_roles[]" value="<?php echo esc_attr( $role_key ); ?>" class="beardo-mue-role-checkbox">
									<span><?php echo esc_html( $role_data['name'] ); ?> <span class="beardo-mue-count"><?php echo esc_html( '(' . $role_data['count'] . ')' ); ?></span></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
				</div>

				<?php $this->render_common_fields(); ?>

				<?php $this->render_submit_row( $is_ssl ); ?>
			</form>

			<?php $this->render_info_box(); ?>
		</div>
		<?php
	}

	/**
	 * Render export by site form.
	 *
	 * @param bool $is_ssl Whether the current request is over HTTPS.
	 */
	public function render_by_site_form( $is_ssl ) {
		?>
		<div class="beardo-mue-export-form">
			<?php $this->render_ssl_warning( $is_ssl ); ?>

			<p class="beardo-mue-intro">
				<strong><?php esc_html_e( 'Site-Specific Export:', 'beardo-multisite-user-export' ); ?></strong>
				<?php esc_html_e( 'First select a site, then choose which roles from that site to export.', 'beardo-multisite-user-export' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="beardo-mue-export-form-site" class="beardo-mue-export-form-main">
				<input type="hidden" name="action" value="beardo_mue_export_users">
				<input type="hidden" name="export_mode" value="by_site">
				<?php wp_nonce_field( Beardo_MUE_Security::NONCE_EXPORT ); ?>

				<div class="beardo-mue-card">
					<label for="site_id_select" class="beardo-mue-card-title"><?php esc_html_e( 'Select Site', 'beardo-multisite-user-export' ); ?> <span class="beardo-mue-required" aria-hidden="true">*</span></label>
					<p class="description"><?php esc_html_e( 'Select a site to load its available roles.', 'beardo-multisite-user-export' ); ?></p>
					<select name="site_id" id="site_id_select" required>
						<option value=""><?php esc_html_e( '-- Select a Site --', 'beardo-multisite-user-export' ); ?></option>
						<?php $this->render_site_options(); ?>
					</select>
				</div>

				<?php $this->render_ajax_roles_card(); ?>

				<div id="beardo-mue-common-fields" class="beardo-mue-hidden">
					<?php $this->render_common_fields(); ?>
				</div>

				<?php $this->render_submit_row( $is_ssl, true ); ?>
			</form>

			<?php $this->render_info_box(); ?>
		</div>
		<?php
	}

	/**
	 * Render one option per network site.
	 */
	private function render_site_options() {
		$sites = get_sites( array( 'number' => 10000 ) );

		foreach ( $sites as $site ) {
			?>
			<option value="<?php echo esc_attr( $site->blog_id ); ?>">
				<?php echo esc_html( $site->blogname . ' (' . $site->domain . $site->path . ')' ); ?>
			</option>
			<?php
		}
	}

	/**
	 * Render the AJAX-populated roles card for the by-site form.
	 */
	private function render_ajax_roles_card() {
		?>
		<div id="beardo-mue-roles-row" class="beardo-mue-card beardo-mue-hidden">
			<div id="beardo-mue-roles-loading" class="beardo-mue-hidden">
				<span class="spinner is-active beardo-mue-inline-spinner"></span> <?php esc_html_e( 'Loading roles…', 'beardo-multisite-user-export' ); ?>
			</div>
			<fieldset id="beardo-mue-roles-container" class="beardo-mue-hidden">
				<legend class="beardo-mue-card-title"><?php esc_html_e( 'User Roles', 'beardo-multisite-user-export' ); ?></legend>
				<p class="description"><?php esc_html_e( 'Select one or more roles from this site.', 'beardo-multisite-user-export' ); ?></p>
				<?php $this->render_select_buttons( 'roles' ); ?>
				<div id="beardo-mue-roles-list" class="beardo-mue-checkbox-grid">
					<!-- Roles will be loaded via AJAX -->
				</div>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Render the HTTPS warning notice when the site is not using SSL.
	 *
	 * @param bool $is_ssl Whether the current request is over HTTPS.
	 */
	private function render_ssl_warning( $is_ssl ) {
		if ( $is_ssl ) {
			return;
		}
		?>
		<div class="notice notice-warning inline">
			<p>
				<strong><?php esc_html_e( 'Warning:', 'beardo-multisite-user-export' ); ?></strong>
				<?php esc_html_e( 'Your site is not using HTTPS. For security reasons, user data exports require a secure connection. Please enable SSL/TLS.', 'beardo-multisite-user-export' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the submit button for an export form.
	 *
	 * @param bool $is_ssl Whether the current request is over HTTPS.
	 * @param bool $hidden Whether the row starts hidden (by-site flow).
	 */
	private function render_submit_row( $is_ssl, $hidden = false ) {
		?>
		<p class="submit beardo-mue-actions <?php echo $hidden ? 'beardo-mue-hidden' : ''; ?>" id="beardo-mue-submit-row">
			<input type="submit" name="submit" class="button button-primary"
				value="<?php esc_attr_e( 'Export Users', 'beardo-multisite-user-export' ); ?>" <?php disabled( ! $is_ssl ); ?>>
		</p>
		<?php
	}

	/**
	 * Render select-all / deselect-all buttons.
	 *
	 * @param string $target 'roles' or 'fields'.
	 */
	private function render_select_buttons( $target ) {
		?>
		<p class="beardo-mue-select-buttons">
			<button type="button" class="button button-small beardo-mue-select-all-<?php echo esc_attr( $target ); ?>"><?php esc_html_e( 'Select All', 'beardo-multisite-user-export' ); ?></button>
			<button type="button" class="button button-small beardo-mue-deselect-all-<?php echo esc_attr( $target ); ?>"><?php esc_html_e( 'Deselect All', 'beardo-multisite-user-export' ); ?></button>
		</p>
		<?php
	}

	/**
	 * Render common export fields.
	 */
	private function render_common_fields() {
		$this->render_status_field();
		$this->render_date_range_field();
		$this->render_field_selection();
		$this->render_format_field();
	}

	/**
	 * Render the user status card.
	 */
	private function render_status_field() {
		?>
		<div class="beardo-mue-card">
			<label for="user_status" class="beardo-mue-card-title"><?php esc_html_e( 'User Status', 'beardo-multisite-user-export' ); ?></label>
			<p class="description"><?php esc_html_e( 'Filter users by their account status.', 'beardo-multisite-user-export' ); ?></p>
			<select name="user_status" id="user_status" class="beardo-mue-user-status">
				<option value="all"><?php esc_html_e( 'All Users', 'beardo-multisite-user-export' ); ?></option>
				<option value="active" selected><?php esc_html_e( 'Active Users Only', 'beardo-multisite-user-export' ); ?></option>
				<option value="spam"><?php esc_html_e( 'Spam Users', 'beardo-multisite-user-export' ); ?></option>
				<option value="deleted"><?php esc_html_e( 'Deleted Users', 'beardo-multisite-user-export' ); ?></option>
			</select>
		</div>
		<?php
	}

	/**
	 * Render the registration date range card.
	 */
	private function render_date_range_field() {
		?>
		<div class="beardo-mue-card">
			<fieldset>
				<legend class="beardo-mue-card-title"><?php esc_html_e( 'Registration Date Range', 'beardo-multisite-user-export' ); ?></legend>
				<p class="description"><?php esc_html_e( 'Optional: Filter users by registration date.', 'beardo-multisite-user-export' ); ?></p>
				<div class="beardo-mue-date-range">
					<label for="date_from">
						<span><?php esc_html_e( 'From:', 'beardo-multisite-user-export' ); ?></span>
						<input type="date" name="date_from" id="date_from" class="beardo-mue-date-from">
					</label>
					<label for="date_to">
						<span><?php esc_html_e( 'To:', 'beardo-multisite-user-export' ); ?></span>
						<input type="date" name="date_to" id="date_to" class="beardo-mue-date-to">
					</label>
				</div>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Render the export field checkboxes.
	 */
	private function render_field_selection() {
		$export_fields = array(
			'id'         => __( 'User ID', 'beardo-multisite-user-export' ),
			'username'   => __( 'Username', 'beardo-multisite-user-export' ),
			'email'      => __( 'Email Address', 'beardo-multisite-user-export' ),
			'first_name' => __( 'First Name', 'beardo-multisite-user-export' ),
			'last_name'  => __( 'Last Name', 'beardo-multisite-user-export' ),
			'role'       => __( 'Role(s)', 'beardo-multisite-user-export' ),
			'registered' => __( 'Registration Date', 'beardo-multisite-user-export' ),
			'sites'      => __( 'Sites', 'beardo-multisite-user-export' ),
			'status'     => __( 'Status', 'beardo-multisite-user-export' ),
		);
		?>
		<div class="beardo-mue-card">
			<fieldset>
				<legend class="beardo-mue-card-title"><?php esc_html_e( 'Fields to Export', 'beardo-multisite-user-export' ); ?></legend>
				<p class="description"><?php esc_html_e( 'Select which fields to include in the export.', 'beardo-multisite-user-export' ); ?></p>
				<?php $this->render_select_buttons( 'fields' ); ?>
				<div class="beardo-mue-checkbox-grid">
					<?php foreach ( $export_fields as $field_key => $field_label ) : ?>
						<label>
							<input type="checkbox" name="fields[]" value="<?php echo esc_attr( $field_key ); ?>" checked class="beardo-mue-field-checkbox">
							<span><?php echo esc_html( $field_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Render the export format card.
	 */
	private function render_format_field() {
		?>
		<div class="beardo-mue-card">
			<label for="beardo_mue_format" class="beardo-mue-card-title"><?php esc_html_e( 'Export Format', 'beardo-multisite-user-export' ); ?></label>
			<p class="description"><?php esc_html_e( 'Choose the file format for your export.', 'beardo-multisite-user-export' ); ?></p>
			<select name="format" id="beardo_mue_format" class="beardo-mue-format">
				<option value="csv"><?php esc_html_e( 'CSV (Comma-Separated Values)', 'beardo-multisite-user-export' ); ?></option>
				<option value="excel"><?php esc_html_e( 'Excel (.xlsx)', 'beardo-multisite-user-export' ); ?></option>
			</select>
		</div>
		<?php
	}

	/**
	 * Render info box.
	 */
	private function render_info_box() {
		?>
		<div class="beardo-mue-card beardo-mue-info-box">
			<h2 class="beardo-mue-card-title"><?php esc_html_e( 'Export Information', 'beardo-multisite-user-export' ); ?></h2>
			<ul>
				<li><strong><?php esc_html_e( 'Security:', 'beardo-multisite-user-export' ); ?></strong> <?php esc_html_e( 'Exports require HTTPS and super admin privileges.', 'beardo-multisite-user-export' ); ?></li>
				<li><strong><?php esc_html_e( 'Performance:', 'beardo-multisite-user-export' ); ?></strong> <?php esc_html_e( 'Large exports are processed in batches to prevent timeouts.', 'beardo-multisite-user-export' ); ?></li>
				<li><strong><?php esc_html_e( 'Deduplication:', 'beardo-multisite-user-export' ); ?></strong> <?php esc_html_e( 'Users appearing on multiple sites are listed once with all associated sites.', 'beardo-multisite-user-export' ); ?></li>
				<li><strong><?php esc_html_e( 'CSV Safety:', 'beardo-multisite-user-export' ); ?></strong> <?php esc_html_e( 'Formula characters are automatically escaped to prevent injection attacks.', 'beardo-multisite-user-export' ); ?></li>
				<li><strong><?php esc_html_e( 'History:', 'beardo-multisite-user-export' ); ?></strong> <?php esc_html_e( 'All exports are logged and can be viewed in the Export History tab.', 'beardo-multisite-user-export' ); ?></li>
			</ul>
		</div>
		<?php
	}
}
