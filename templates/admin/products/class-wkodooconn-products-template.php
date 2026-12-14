<?php
/**
 * Products Admin Template Class.
 *
 * Provides Export and Import subtabs, real-time sync monitoring panel,
 * modals, and WordPress list tables for WooCommerce products and Odoo templates.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Templates\Admin\Products;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Functions;

if ( ! class_exists( 'Wkodooconn_Products_Template' ) ) {

	/**
	 * Class Wkodooconn_Products_Template
	 */
	class Wkodooconn_Products_Template {

		/**
		 * Render Products Tab.
		 *
		 * @return void
		 */
		public static function render() {
			$admin = Wkodooconn_Admin_Functions::get_instance();
			$admin          = Wkodooconn_Admin_Functions::get_instance();
			$helper         = Wkodooconn_Helper::get_instance();
			$is_connected   = $helper->is_configured();
			$nonce          = wp_create_nonce( 'wkodooconn_admin_nonce' );
			$ajax_url       = admin_url( 'admin-ajax.php' );
			$active_job     = $admin->get_active_sync_job();
			$default_subtab = ( is_array( $active_job ) && ! empty( $active_job['subtab'] ) ) ? $active_job['subtab'] : 'export';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$subtab         = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : $default_subtab;
			if ( ! in_array( $subtab, array( 'export', 'import' ), true ) ) {
				$subtab = 'export';
			}

			global $wpdb;
			$imported_table  = $wpdb->prefix . 'wkodooconn_imported_products';
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Checks actual plugin table availability; a persistent cache could conceal missing storage. Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$has_import_tbl  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $imported_table ) ) === $imported_table;
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted WordPress table prefix and prepared/allowlisted SQL fragments; custom storage requires fresh reads.
			$imported_total  = $has_import_tbl ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$imported_table}" ) : 0;
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
			$uncreated_count = $has_import_tbl ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$imported_table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" ) : 0;

			$wc_counts = wp_count_posts( 'product' );
			$wc_total  = (int) ( $wc_counts->publish ?? 0 ) + (int) ( $wc_counts->draft ?? 0 ) + (int) ( $wc_counts->pending ?? 0 ) + (int) ( $wc_counts->private ?? 0 );

			// Initialize list tables.
			if ( 'import' === $subtab ) {
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/products/class-wkodooconn-product-import-list-table.php';
				$import_table = new \Wkodooconn_Product_Import_List_Table();
				$import_table->prepare_items();
			} else {
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/products/class-wkodooconn-product-export-list-table.php';
				$export_table = new \Wkodooconn_Product_Export_List_Table();
				$export_table->prepare_items();
			}
			$initial_alert_msg = '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
			if ( isset( $_GET['mapping_cleared'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
				$cleared_count     = (int) $_GET['mapping_cleared'];
				$initial_alert_msg = sprintf(
					/* translators: %d: count of cleared mappings */
					_n( '%d product mapping cleared successfully.', '%d product mappings cleared successfully.', $cleared_count, 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$cleared_count
				);
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
			} elseif ( isset( $_GET['deleted'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
				$deleted_count     = (int) $_GET['deleted'];
				$initial_alert_msg = sprintf(
					/* translators: %d: count of deleted products */
					_n( '%d product deleted successfully.', '%d products deleted successfully.', $deleted_count, 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$deleted_count
				);
			}
			?>
			<div class="wkodooconn-tab-pane wkodooconn-tab-products">
				<!-- Modern Inline Alert Box -->
				<div id="wkodooconn-products-alert" class="wkodooconn-alert-inline wkodooconn-alert-success" data-initial-display="<?php echo ! empty( $initial_alert_msg ) ? 'flex' : 'none'; ?>">
					<span id="wkodooconn-products-alert-msg" class="wkodooconn-alert-inline__message"><?php echo esc_html( $initial_alert_msg ); ?></span>
					<button type="button" class="wkodooconn-alert-inline__dismiss" data-dismiss-target="wkodooconn-products-alert" title="<?php esc_attr_e( 'Dismiss', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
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
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=export' ) ); ?>" class="<?php echo 'export' === $subtab ? 'current' : ''; ?>" aria-current="<?php echo 'export' === $subtab ? 'page' : 'false'; ?>">
								<?php esc_html_e( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
							</a>
							<span aria-hidden="true">|</span>
						</li>
						<li>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=import' ) ); ?>" class="<?php echo 'import' === $subtab ? 'current' : ''; ?>" aria-current="<?php echo 'import' === $subtab ? 'page' : 'false'; ?>">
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
								<span><?php esc_html_e( 'Export WooCommerce Products to Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</h2>
							<p><?php esc_html_e( 'Export your WooCommerce catalog products into Odoo eCommerce in real-time batches with automatic metadata and variant linking.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
						<div class="wkodooconn-header-actions-group">
							<button
								type="button"
								id="wkodooconn-btn-open-export-modal"
								class="button button-primary wkodooconn-btn-primary"
								<?php echo ! $is_connected ? 'disabled' : ''; ?>
							>
								<span class="dashicons dashicons-upload" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
						</div>
					</div>

					<?php $admin->render_sync_panel( 'export' ); ?>

					<!-- Export Modal Popup -->
					<div id="wkodooconn-export-modal" class="wkodooconn-modal-overlay">
						<div class="wkodooconn-modal-dialog">
							<div class="wkodooconn-modal-header">
								<h3>
									<span class="dashicons dashicons-upload" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Export Products', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</h3>
								<button type="button" class="wkodooconn-modal-close" aria-label="<?php esc_attr_e( 'Close', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
									<span class="dashicons dashicons-no-alt"></span>
								</button>
							</div>
							<div class="wkodooconn-modal-body">
								<div class="wkodooconn-modal-options-list">
									<!-- Option 1: Export all (default checked) -->
									<label class="wkodooconn-modal-option selected" for="wkodooconn-opt-export-all">
										<div class="wkodooconn-option-head">
											<input type="radio" id="wkodooconn-opt-export-all" name="wkodooconn_export_option" value="all" checked />
											<span class="wkodooconn-option-title"><?php esc_html_e( 'Export all', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
										</div>
										<p class="wkodooconn-option-desc"><?php esc_html_e( 'Export all WooCommerce products to Odoo eCommerce in batch queue.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
									</label>

									<?php do_action( 'wkodooconn_sync_options', 'products', 'export' ); ?>
								</div>
							</div>
							<div class="wkodooconn-modal-footer">
								<button type="button" class="button wkodooconn-modal-cancel"><?php esc_html_e( 'Cancel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
								<button type="button" id="wkodooconn-btn-modal-do-export" class="button button-primary wkodooconn-btn-primary">
									<span class="dashicons dashicons-upload" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</button>
							</div>
						</div>
					</div>

					<!-- Export List Table Form -->
					<div class="wkodooconn-card wkodooconn-card--table">
						<form id="wkodooconn-export-table-form" method="get" action="">
							<input type="hidden" name="page" value="wkodooconn" />
							<input type="hidden" name="tab" value="products" />
							<input type="hidden" name="subtab" value="export" />
							<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
							<?php if ( ! empty( $_GET['status'] ) ) : ?>
								<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
								<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ); ?>" />
							<?php endif; ?>
							<div class="wkodooconn-list-table-wrap">
								<?php
								$export_table->views();
								$export_table->search_box( esc_html__( 'Search Products', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'product-search' );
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
								<span><?php esc_html_e( 'Import Products from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</h2>
							<p><?php esc_html_e( 'Import product templates and stock from Odoo eCommerce into staging, then create them in your WooCommerce catalog.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
						<div class="wkodooconn-header-actions-group">
							<button
								type="button"
								id="wkodooconn-btn-open-import-modal"
								class="button button-primary wkodooconn-btn-primary"
								<?php echo ! $is_connected ? 'disabled' : ''; ?>
							>
								<span class="dashicons dashicons-download" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Import', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>

							<?php if ( $uncreated_count > 0 ) : ?>
								<button
									type="button"
									id="wkodooconn-btn-create-all-wc"
									class="button button-primary wkodooconn-btn-primary wkodooconn-btn-success wkodooconn-u-display-inline-flex wkodooconn-u-align-items-center wkodooconn-u-gap-6px"
									data-count="<?php echo (int) $uncreated_count; ?>"

								>
									<span class="dashicons dashicons-plus-alt" aria-hidden="true"></span>
									<span class="wkodooconn-create-btn-text">
										<?php
										printf(
											/* translators: %d: count of imported products */
											esc_html__( 'Create all imported products in WooCommerce (%d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
											(int) $uncreated_count
										);
										?>
									</span>
								</button>
							<?php endif; ?>
						</div>
					</div>

					<?php $admin->render_sync_panel( 'import' ); ?>

					<!-- Import Modal Popup -->
					<div id="wkodooconn-import-modal" class="wkodooconn-modal-overlay">
						<div class="wkodooconn-modal-dialog">
							<div class="wkodooconn-modal-header">
								<h3>
									<span class="dashicons dashicons-download" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Import Products from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</h3>
								<button type="button" class="wkodooconn-modal-close" aria-label="<?php esc_attr_e( 'Close', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
									<span class="dashicons dashicons-no-alt"></span>
								</button>
							</div>
							<div class="wkodooconn-modal-body">
								<div class="wkodooconn-modal-options-list">
									<!-- Option 1: Import all (default checked) -->
									<label class="wkodooconn-modal-option selected" for="wkodooconn-opt-import-all">
										<div class="wkodooconn-option-head">
											<input type="radio" id="wkodooconn-opt-import-all" name="wkodooconn_import_option" value="all" checked />
											<span class="wkodooconn-option-title"><?php esc_html_e( 'Import all', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
										</div>
										<p class="wkodooconn-option-desc"><?php esc_html_e( 'Import all published eCommerce products and stock levels from Odoo ERP.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
									</label>

									<?php do_action( 'wkodooconn_sync_options', 'products', 'import' ); ?>
								</div>
							</div>
							<div class="wkodooconn-modal-footer">
								<button type="button" class="button wkodooconn-modal-cancel"><?php esc_html_e( 'Cancel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
								<button type="button" id="wkodooconn-btn-modal-do-import" class="button button-primary wkodooconn-btn-primary">
									<span class="dashicons dashicons-download" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Import', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</button>
							</div>
						</div>
					</div>

					<!-- Import List Table Form -->
					<div class="wkodooconn-card wkodooconn-card--table">
						<form id="wkodooconn-import-table-form" method="get" action="">
							<input type="hidden" name="page" value="wkodooconn" />
							<input type="hidden" name="tab" value="products" />
							<input type="hidden" name="subtab" value="import" />
							<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
							<?php if ( ! empty( $_GET['status'] ) ) : ?>
								<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
								<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ); ?>" />
							<?php endif; ?>
							<div class="wkodooconn-list-table-wrap">
								<?php
								$import_table->views();
								$import_table->search_box( esc_html__( 'Search Imported Products', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'imported-product-search' );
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
				'wkodooconn_products',
				array(
					'nonce'          => $nonce,
					'ajaxUrl'        => $ajax_url,
					'subtab'         => $subtab,
					'bulkRedirect' => \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::read( 'products' ),
					'initialSyncJob' => $admin->get_active_sync_job(),
					'uncreatedCount' => (int) $uncreated_count,
				)
			);
		}
	}
}
