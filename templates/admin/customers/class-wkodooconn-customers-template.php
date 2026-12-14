<?php
/**
 * Customers Admin Template Class.
 *
 * Provides Export and Import subtabs, real-time sync monitoring panel,
 * modals, and WordPress list tables for WooCommerce customers and Odoo partners.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Templates\Admin\Customers;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Functions;

if ( ! class_exists( 'Wkodooconn_Customers_Template' ) ) {

	/**
	 * Class Wkodooconn_Customers_Template
	 */
	class Wkodooconn_Customers_Template {

		/**
		 * Render Customers Tab.
		 *
		 * @return void
		 */
		public static function render() {
			$admin        = Wkodooconn_Admin_Functions::get_instance();
			$helper       = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
			$is_connected = $helper->is_configured();
			$active_job   = $admin->get_active_sync_job();
			$default_sub  = ( is_array( $active_job ) && 'customers' === ( $active_job['entity'] ?? '' ) && ! empty( $active_job['subtab'] ) ) ? $active_job['subtab'] : 'export';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$subtab       = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : $default_sub;
			if ( ! in_array( $subtab, array( 'export', 'import' ), true ) ) {
				$subtab = 'export';
			}

			global $wpdb;
			$table_imported  = $wpdb->prefix . 'wkodooconn_imported_customers';
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks actual plugin table availability; a persistent cache could conceal missing storage. Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$has_import_tbl  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_imported ) ) === $table_imported;
			$uncreated_count = $has_import_tbl ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_imported} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" ) : 0; // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.

			$nonce    = wp_create_nonce( 'wkodooconn_admin_nonce' );
			$ajax_url = admin_url( 'admin-ajax.php' );

			if ( 'import' === $subtab ) {
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/customers/class-wkodooconn-customer-import-list-table.php';
				$import_table = new \Wkodooconn_Customer_Import_List_Table();
				$import_table->prepare_items();
			} else {
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/customers/class-wkodooconn-customer-export-list-table.php';
				$export_table = new \Wkodooconn_Customer_Export_List_Table();
				$export_table->prepare_items();
			}

			$initial_alert_msg = '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
			if ( isset( $_GET['mapping_cleared'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
				$cleared_count     = (int) $_GET['mapping_cleared'];
				$initial_alert_msg = sprintf(
					/* translators: %d: count of cleared mappings */
					_n( '%d customer mapping cleared successfully.', '%d customer mappings cleared successfully.', $cleared_count, 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$cleared_count
				);
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
			} elseif ( isset( $_GET['deleted'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
				$deleted_count     = (int) $_GET['deleted'];
				$initial_alert_msg = sprintf(
					/* translators: %d: count of deleted customers */
					_n( '%d customer deleted successfully.', '%d customers deleted successfully.', $deleted_count, 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$deleted_count
				);
			}
			?>
			<div class="wkodooconn-tab-pane wkodooconn-tab-customers">
				<!-- Modern Inline Alert Box -->
				<div id="wkodooconn-customers-alert" class="wkodooconn-alert-inline wkodooconn-alert-success" data-initial-display="<?php echo ! empty( $initial_alert_msg ) ? 'flex' : 'none'; ?>">
					<span id="wkodooconn-customers-alert-msg" class="wkodooconn-alert-inline__message"><?php echo esc_html( $initial_alert_msg ); ?></span>
					<button type="button" class="wkodooconn-alert-inline__dismiss" data-dismiss-target="wkodooconn-customers-alert" title="<?php esc_attr_e( 'Dismiss', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					</button>
				</div>

				<?php if ( ! $is_connected ) : ?>
					<div class="notice notice-warning inline wkodooconn-u-margin-0-0-15px-0">
						<p>
							<?php
							printf(
								/* translators: %s: connection tab URL */
								wp_kses_post( __( 'Odoo is not connected yet. Please configure your credentials under the <a href="%s">Connection tab</a> first.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ),
								esc_url( admin_url( 'admin.php?page=wkodooconn&tab=connection' ) )
							);
							?>
						</p>
					</div>
				<?php endif; ?>

				<!-- Subtabs Navigation: Export | Import -->
				<div class="wkodooconn-subtabs-wrap">
					<ul class="subsubsub">
						<li>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=customers&subtab=export' ) ); ?>" class="<?php echo 'export' === $subtab ? 'current' : ''; ?>" aria-current="<?php echo 'export' === $subtab ? 'page' : 'false'; ?>">
								<?php esc_html_e( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
							</a>
							<span aria-hidden="true">|</span>
						</li>
						<li>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=customers&subtab=import' ) ); ?>" class="<?php echo 'import' === $subtab ? 'current' : ''; ?>" aria-current="<?php echo 'import' === $subtab ? 'page' : 'false'; ?>">
								<?php esc_html_e( 'Import', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
							</a>
						</li>
					</ul>
				</div>

				<?php if ( 'export' === $subtab ) : ?>
					<!-- Export Header Card -->
					<div class="wkodooconn-products-header-card">
						<div class="wkodooconn-header-info">
							<h2>
								<span class="dashicons dashicons-upload" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Export WooCommerce Customers to Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</h2>
							<p><?php esc_html_e( 'Export store registered customers directly to Odoo res.partner in real-time batches with address and contact mapping.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
						<div class="wkodooconn-header-actions-group">
							<button
								type="button"
								id="wkodooconn-btn-open-customer-export-modal"
								class="button button-primary wkodooconn-btn-primary"
								<?php echo ! $is_connected ? 'disabled' : ''; ?>
							>
								<span class="dashicons dashicons-upload" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
						</div>
					</div>

					<?php $admin->render_sync_panel( 'export', 'customers' ); ?>

					<!-- Export Modal Popup -->
					<div id="wkodooconn-customer-export-modal" class="wkodooconn-modal-overlay">
						<div class="wkodooconn-modal-dialog">
							<div class="wkodooconn-modal-header">
								<h3>
									<span class="dashicons dashicons-upload" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Export Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</h3>
								<button type="button" class="wkodooconn-modal-close" aria-label="<?php esc_attr_e( 'Close', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
									<span class="dashicons dashicons-no-alt"></span>
								</button>
							</div>
							<div class="wkodooconn-modal-body">
								<div class="wkodooconn-modal-options-list">
									<!-- Option 1: Export all (default checked) -->
									<label class="wkodooconn-modal-option selected" for="wkodooconn-opt-customer-export-all">
										<div class="wkodooconn-option-head">
											<input type="radio" id="wkodooconn-opt-customer-export-all" name="customer_export_filter" value="all" checked />
											<span class="wkodooconn-option-title"><?php esc_html_e( 'Export all', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
										</div>
										<p class="wkodooconn-option-desc"><?php esc_html_e( 'Export all eligible WooCommerce customers into Odoo partner records in batch queue.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
									</label>

									<?php do_action( 'wkodooconn_sync_options', 'customers', 'export' ); ?>
								</div>
							</div>
							<div class="wkodooconn-modal-footer">
								<button type="button" class="button wkodooconn-modal-cancel"><?php esc_html_e( 'Cancel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
								<button type="button" id="wkodooconn-btn-modal-do-customer-export" class="button button-primary wkodooconn-btn-primary">
									<span class="dashicons dashicons-upload" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</button>
							</div>
						</div>
					</div>

					<!-- Export List Table Form -->
					<div class="wkodooconn-card wkodooconn-card--table">
						<form id="wkodooconn-customer-export-table-form" method="get" action="">
							<input type="hidden" name="page" value="wkodooconn" />
							<input type="hidden" name="tab" value="customers" />
							<input type="hidden" name="subtab" value="export" />
							<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
							<?php if ( ! empty( $_GET['status'] ) ) : ?>
								<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
								<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ); ?>" />
							<?php endif; ?>
							<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
							<?php if ( ! empty( $_GET['filter_created_from'] ) ) : ?>
								<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
								<input type="hidden" name="filter_created_from" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['filter_created_from'] ) ) ); ?>" />
							<?php endif; ?>

							<div class="wkodooconn-list-table-wrap">
								<?php
								$export_table->views();
								$export_table->search_box( esc_html__( 'Search Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'customer-search' );
								$export_table->display();
								?>
							</div>
						</form>
					</div>

				<?php else : ?>
					<!-- Import Header Card -->
					<div class="wkodooconn-products-header-card">
						<div class="wkodooconn-header-info">
							<h2>
								<span class="dashicons dashicons-download" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Import Customers from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</h2>
							<p><?php esc_html_e( 'Pull partner records from Odoo into staging, then create or update them in your WooCommerce customer directory.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
						<div class="wkodooconn-header-actions-group">
							<button
								type="button"
								id="wkodooconn-btn-open-customer-import-modal"
								class="button button-primary wkodooconn-btn-primary"
								<?php echo ! $is_connected ? 'disabled' : ''; ?>
							>
								<span class="dashicons dashicons-download" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Import', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>

							<?php if ( $uncreated_count > 0 ) : ?>
								<button
									type="button"
									id="wkodooconn-btn-create-all-wc-customers"
									class="button button-primary wkodooconn-btn-primary wkodooconn-btn-success wkodooconn-u-display-inline-flex wkodooconn-u-align-items-center wkodooconn-u-gap-6px"
									data-count="<?php echo (int) $uncreated_count; ?>"

								>
									<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
									<span class="wkodooconn-create-btn-text">
										<?php
										/* translators: %d: Uncreated count */
										printf( esc_html__( 'Create all imported customers in WooCommerce (%d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), (int) $uncreated_count );
										?>
									</span>
								</button>
							<?php endif; ?>
						</div>
					</div>

					<?php $admin->render_sync_panel( 'import', 'customers' ); ?>

					<!-- Import Modal Popup -->
					<div id="wkodooconn-customer-import-modal" class="wkodooconn-modal-overlay">
						<div class="wkodooconn-modal-dialog">
							<div class="wkodooconn-modal-header">
								<h3>
									<span class="dashicons dashicons-download" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Import Customers from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</h3>
								<button type="button" class="wkodooconn-modal-close" aria-label="<?php esc_attr_e( 'Close', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
									<span class="dashicons dashicons-no-alt"></span>
								</button>
							</div>
							<div class="wkodooconn-modal-body">
								<div class="wkodooconn-modal-options-list">
									<!-- Option 1: Import all (default checked) -->
									<label class="wkodooconn-modal-option selected" for="wkodooconn-opt-customer-import-all">
										<div class="wkodooconn-option-head">
											<input type="radio" id="wkodooconn-opt-customer-import-all" name="customer_import_filter" value="all" checked />
											<span class="wkodooconn-option-title"><?php esc_html_e( 'Import all', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
										</div>
										<p class="wkodooconn-option-desc"><?php esc_html_e( 'Import all customer partner records from Odoo into staging table in batch queue.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
									</label>

									<?php do_action( 'wkodooconn_sync_options', 'customers', 'import' ); ?>
								</div>
							</div>
							<div class="wkodooconn-modal-footer">
								<button type="button" class="button wkodooconn-modal-cancel"><?php esc_html_e( 'Cancel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
								<button type="button" id="wkodooconn-btn-modal-do-customer-import" class="button button-primary wkodooconn-btn-primary">
									<span class="dashicons dashicons-download" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Import', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</button>
							</div>
						</div>
					</div>

					<!-- Import List Table Form -->
					<div class="wkodooconn-card wkodooconn-card--table">
						<form id="wkodooconn-customer-import-table-form" method="get" action="">
							<input type="hidden" name="page" value="wkodooconn" />
							<input type="hidden" name="tab" value="customers" />
							<input type="hidden" name="subtab" value="import" />
							<div class="wkodooconn-list-table-wrap">
								<?php
								$import_table->views();
								$import_table->search_box( esc_html__( 'Search Imported Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'imported-customer-search' );
								$import_table->display();
								?>
							</div>
						</form>
					</div>
				<?php endif; ?>
			</div>

			<?php
			wp_localize_script(
				'wkodooconn-admin-script',
				'wkodooconn_customers',
				array(
					'nonce'          => $nonce,
					'ajaxUrl'        => $ajax_url,
					'subtab'         => $subtab,
					'bulkRedirect' => \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::read( 'customers' ),
					'initialSyncJob' => $admin->get_active_sync_job(),
					'uncreatedCount' => (int) $uncreated_count,
				)
			);
		}
	}
}
