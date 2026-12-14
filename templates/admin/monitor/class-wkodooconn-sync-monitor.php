<?php
/**
* Sync Monitor Admin Tab Class.
*
* Modeled after enterprise WooCommerce connector standards.
* Provides Overview, Activity, and Logs subtabs for real-time monitoring and historical audit logs.
*
* @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
*/

namespace WKODOOCONN\Templates\Admin\Monitor;

use WKODOOCONN\Helper\Monitor\Wkodooconn_Monitor_Operations;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( __NAMESPACE__ . '\\Wkodooconn_Sync_Monitor' ) ) {

	/**
	 * Class Wkodooconn_Sync_Monitor
	 */
	class Wkodooconn_Sync_Monitor {

		/**
		 * Tab identifier.
		 */
		public const TAB = 'sync-monitor';

		/**
		 * Subtabs: overview, activity, logs.
		 */
		public const SUBTAB_OVERVIEW = 'overview';
		public const SUBTAB_ACTIVITY = 'activity';
		public const SUBTAB_LOGS     = 'logs';

		/**
		 * Get list of available subtabs.
		 *
		 * @return array
		 */
		public static function get_subtabs() {
			return array(
				self::SUBTAB_OVERVIEW => esc_html__( 'Overview', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				self::SUBTAB_ACTIVITY => esc_html__( 'Activity', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				self::SUBTAB_LOGS     => esc_html__( 'Logs', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			);
		}

		/**
		 * Render the Sync Monitor Tab container (static entry point).
		 *
		 * @return void
		 */
		public static function render() {
			$instance = new self();
			$instance->render_page();
		}

		/**
		 * Render the Sync Monitor Page content.
		 *
		 * @return void
		 */
		public function render_page() {
			$subtabs = self::get_subtabs();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$current = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : self::SUBTAB_OVERVIEW;
			if ( ! array_key_exists( $current, $subtabs ) ) {
				$current = self::SUBTAB_OVERVIEW;
			}
			?>
			<div class="wkodooconn-tab-pane wkodooconn-sync-monitor-pane">
				<!-- Subtabs Navigation -->
				<div class="wkodooconn-subtabs-wrap">
					<ul class="subsubsub">
						<?php
						$i = 0;
						foreach ( $subtabs as $slug => $label ) :
							$active     = ( $current === $slug );
							$active_cls = $active ? 'current' : '';
							$url        = admin_url( 'admin.php?page=wkodooconn&tab=' . self::TAB . '&subtab=' . $slug );
							?>
							<li>
								<a href="<?php echo esc_url( $url ); ?>" class="<?php echo esc_attr( $active_cls ); ?>" aria-current="<?php echo $active ? 'page' : 'false'; ?>">
									<?php echo esc_html( $label ); ?>
								</a>
								<?php if ( ++$i < count( $subtabs ) ) : ?>
									<span aria-hidden="true">|</span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( self::SUBTAB_ACTIVITY === $current ) : ?>
						<button type="button" id="wkodooconn-btn-clear-all-logs" class="button wkodooconn-u-color-hex-dc2626 wkodooconn-u-border-color-hex-fca5a5">
							<span class="dashicons dashicons-trash wkodooconn-u-font-size-16px wkodooconn-u-width-16px wkodooconn-u-height-16px wkodooconn-u-vertical-align-middle"></span>
							<?php esc_html_e( 'Clear All Activity Logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
						</button>
					<?php endif; ?>
				</div>

				<?php $this->render_live_status(); ?>
				<?php
				switch ( $current ) {
					case self::SUBTAB_OVERVIEW:
						$this->render_overview();
						break;
					case self::SUBTAB_ACTIVITY:
						$this->render_activity();
						break;
					case self::SUBTAB_LOGS:
						$this->render_logs();
						break;
				}
				?>
			</div>
			<?php
		}

		/** Read-only polling never runs a sync chunk. */
		protected function render_live_status() {
			?>
			<div class="wkodooconn-card wkodooconn-u-padding-16px wkodooconn-u-margin-bottom-20px">
				<strong><?php esc_html_e( 'Live Sync Activity', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></strong>
				<p><?php esc_html_e( 'Updates every 10 seconds. Sync totals count record outcomes; API calls and job transitions appear separately in activity. Refresh the page to update store totals and the full history table.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
				<button type="button" class="button" data-monitor-refresh><?php esc_html_e( 'Refresh Monitor', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
				<p id="wkodooconn-monitor-status" role="status"></p>
				<pre id="wkodooconn-monitor-recent" class="wkodooconn-u-white-space-pre-wrap wkodooconn-u-max-height-240px wkodooconn-u-overflow-auto"></pre>
			</div>
			<?php
			wp_localize_script(
				'wkodooconn-admin-script',
				'wkodooconn_monitor_status',
				array(
					'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
					'nonce'           => wp_create_nonce( 'wkodooconn_admin_nonce' ),
					'noActiveSyncJob' => __( 'No active sync job.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		/**
		 * Render Overview Subtab.
		 *
		 * @return void
		 */
		protected function render_overview() {
			global $wpdb;
			$table_logs = $wpdb->prefix . 'wkodooconn_sync_logs';
			$has_table = Wkodooconn_Monitor::ensure_table();

			$snapshot = Wkodooconn_Monitor::snapshot();
			$succeeded = $snapshot['counts']['success'];
			$failed = $snapshot['counts']['failed'];
			$queued = $snapshot['queue']['pending'];
			$rate = null === $snapshot['rate'] ? '—' : $snapshot['rate'];
			$total_prods = Wkodooconn_Monitor::entity_page( 'products', null, 1, 1 )['total'];
			$synced_prods = Wkodooconn_Monitor::entity_page( 'products', true, 1, 1 )['total'];
			$unsynced_prods = max( 0, $total_prods - $synced_prods );
			$total_users = Wkodooconn_Monitor::entity_page( 'customers', null, 1, 1 )['total'];
			$synced_users = Wkodooconn_Monitor::entity_page( 'customers', true, 1, 1 )['total'];
			$unsynced_users = max( 0, $total_users - $synced_users );
			$orders_count = Wkodooconn_Monitor::entity_page( 'orders', null, 1, 1 )['total'];
			$synced_orders = Wkodooconn_Monitor::entity_page( 'orders', true, 1, 1 )['total'];
			$unsynced_orders = max( 0, $orders_count - $synced_orders );

			// Top failure reasons.
			$top_failures = array();
			if ( $has_table ) {
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live connector activity from a custom table; reads must reflect the latest background-worker results. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$top_failures = $wpdb->get_results(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Trusted WordPress table prefix and prepared/allowlisted SQL fragments; custom storage requires fresh reads.
					"SELECT message, COUNT(*) as failure_count FROM {$table_logs} WHERE status IN ('failed', 'error') GROUP BY message ORDER BY failure_count DESC LIMIT 5",
					ARRAY_A
				);
			}

			// Unsynced entity filter.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
			$unsynced_type = isset( $_GET['unsynced'] ) ? sanitize_key( wp_unslash( $_GET['unsynced'] ) ) : 'products';
			if ( ! in_array( $unsynced_type, array( 'products', 'customers', 'orders' ), true ) ) {
				$unsynced_type = 'products';
			}
			?>
			<section class="wkodooconn-monitor-summary" aria-label="<?php esc_attr_e( 'Sync performance summary', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
				<div class="wkodooconn-monitor-summary__heading">
					<div><h2><?php esc_html_e( 'Sync performance', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h2><p><?php esc_html_e( 'Recorded sync outcomes and current queue activity.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p></div>
					<span class="wkodooconn-monitor-summary__interval"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Refreshes every 10 seconds', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
				</div>
				<div class="wkodooconn-monitor-summary__grid">
					<?php
					$metrics = array(
						array( 'key' => 'rate', 'tone' => 'purple', 'label' => __( 'Success Rate', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'value' => '—' === $rate ? $rate : $rate . '%' ),
						array( 'key' => 'success', 'tone' => 'green', 'label' => __( 'Succeeded Syncs', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'value' => number_format_i18n( $succeeded ) ),
						array( 'key' => 'failed', 'tone' => 'red', 'label' => __( 'Failed Syncs', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'value' => number_format_i18n( $failed ) ),
						array( 'key' => 'pending', 'tone' => 'blue', 'label' => __( 'Pending Queue Batches', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'value' => number_format_i18n( $queued ) ),
					);
					foreach ( $metrics as $metric ) : ?>
						<div class="wkodooconn-monitor-stat wkodooconn-monitor-stat--<?php echo esc_attr( $metric['tone'] ); ?>">
							<div class="wkodooconn-monitor-stat__top"><span class="wkodooconn-monitor-stat__label"><?php echo esc_html( $metric['label'] ); ?></span></div>
							<div class="wkodooconn-monitor-stat__value" data-monitor="<?php echo esc_attr( $metric['key'] ); ?>"><?php echo esc_html( $metric['value'] ); ?></div>
						</div>
					<?php endforeach; ?>
				</div>
			</section>


			<table class="widefat striped wkodooconn-monitor-totals">
				<caption><?php esc_html_e( 'Sync status by record type', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Record type', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Total', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Not synced', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
				</tr></thead>
				<tbody>
					<?php
					$entity_totals = array(
						array( __( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ), $total_prods, $synced_prods, $unsynced_prods ),
						array( __( 'Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ), $total_users, $synced_users, $unsynced_users ),
						array( __( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ), $orders_count, $synced_orders, $unsynced_orders ),
					);
					foreach ( $entity_totals as $totals ) : ?>
						<tr><th scope="row"><?php echo esc_html( $totals[0] ); ?></th>
							<td><?php echo esc_html( number_format_i18n( $totals[1] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $totals[2] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $totals[3] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<!-- Top Failure Reasons (if any) -->
			<?php if ( ! empty( $top_failures ) ) : ?>
				<div class="wkodooconn-card wkodooconn-u-padding-20px wkodooconn-u-border-1px-solid-hex-fee2e2 wkodooconn-u-border-radius-8px wkodooconn-u-background-hex-fff5f5 wkodooconn-u-margin-bottom-24px">
					<h3 class="wkodooconn-u-margin-top-0 wkodooconn-u-color-hex-991b1b wkodooconn-u-display-flex wkodooconn-u-align-items-center wkodooconn-u-gap-8px">
						<span class="dashicons dashicons-warning wkodooconn-u-font-size-20px"></span>
						<?php esc_html_e( 'Top Failure Reasons', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
					</h3>
					<table class="widefat wkodooconn-u-background-transparent wkodooconn-u-border-none">
						<thead>
							<tr>
								<th class="wkodooconn-u-width-75pct wkodooconn-u-background-transparent"><?php esc_html_e( 'Error Reason', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<th class="wkodooconn-u-width-25pct wkodooconn-u-background-transparent wkodooconn-u-text-align-right"><?php esc_html_e( 'Affected Records', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $top_failures as $tf ) : ?>
								<tr>
									<td class="wkodooconn-u-color-hex-b91c1c wkodooconn-u-font-family-monospace wkodooconn-u-font-size-12px"><?php echo esc_html( Wkodooconn_Monitor::display_text( $tf['message'] ) ); ?></td>
									<td class="wkodooconn-u-text-align-right"><span class="wkodooconn-sync-badge wkodooconn-sync-badge--danger"><?php echo (int) $tf['failure_count']; ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<!-- Unsynced Store Records Section -->
			<div class="wkodooconn-card wkodooconn-u-padding-20px wkodooconn-u-border-1px-solid-hex-e2e8f0 wkodooconn-u-border-radius-8px wkodooconn-u-background-hex-ffffff">
				<div class="wkodooconn-u-display-flex wkodooconn-u-justify-content-space-between wkodooconn-u-align-items-center wkodooconn-u-margin-bottom-16px">
					<div>
						<h3 class="wkodooconn-u-margin-0 wkodooconn-u-font-size-16px wkodooconn-u-font-weight-700 wkodooconn-u-color-hex-0f172a"><?php esc_html_e( 'Store Records Not in Odoo Yet', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
						<p class="wkodooconn-u-margin-4px-0-0-0 wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-13px"><?php esc_html_e( 'The following records exist in WooCommerce but have not been exported to Odoo eCommerce.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
					</div>
					<div class="wkodooconn-filter-pills wkodooconn-u-display-inline-flex wkodooconn-u-gap-6px">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=' . self::TAB . '&subtab=overview&unsynced=products' ) ); ?>" class="button <?php echo 'products' === $unsynced_type ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=' . self::TAB . '&subtab=overview&unsynced=customers' ) ); ?>" class="button <?php echo 'customers' === $unsynced_type ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=' . self::TAB . '&subtab=overview&unsynced=orders' ) ); ?>" class="button <?php echo 'orders' === $unsynced_type ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></a>
					</div>
				</div>

				<?php
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/monitor/class-wkodooconn-list-unsynced.php';
				$unsynced_table = new \Wkodooconn_List_Unsynced( $unsynced_type );
				$unsynced_table->prepare_items();
				$unsynced_table->display();
				?>
			</div>
			<?php
		}

		/**
		 * Render Activity Subtab.
		 *
		 * @return void
		 */
		protected function render_activity() {
			require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/monitor/class-wkodooconn-list-sync-log.php';
			$log_table = new \Wkodooconn_List_Sync_Log();
			$log_table->prepare_items();
			?>
			<div class="wkodooconn-card wkodooconn-card--table">
				<form id="wkodooconn-sync-activity-form" method="get" action="">
					<input type="hidden" name="page" value="wkodooconn" />
					<input type="hidden" name="tab" value="<?php echo esc_attr( self::TAB ); ?>" />
					<input type="hidden" name="subtab" value="<?php echo esc_attr( self::SUBTAB_ACTIVITY ); ?>" />
					<div class="wkodooconn-list-table-wrap">
						<?php
						$log_table->search_box( esc_html__( 'Search Logs', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'sync-log-search' );
						$log_table->display();
						?>
					</div>
				</form>
			</div>

			<!-- Payload Details Modal Popup -->
			<div id="wkodooconn-log-details-modal" class="wkodooconn-modal-overlay">
				<div class="wkodooconn-modal-dialog wkodooconn-u-max-width-650px">
					<div class="wkodooconn-modal-header">
						<h3 class="wkodooconn-modal-title"><?php esc_html_e( 'Sync Payload & API Response Details', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
						<button type="button" class="wkodooconn-modal-close">&times;</button>
					</div>
					<div class="wkodooconn-modal-body">
						<pre id="wkodooconn-log-details-content" class="wkodooconn-u-background-hex-0f172a wkodooconn-u-color-hex-38bdf8 wkodooconn-u-padding-16px wkodooconn-u-border-radius-6px wkodooconn-u-max-height-400px wkodooconn-u-overflow-auto wkodooconn-u-font-size-12px wkodooconn-u-font-family-monospace"></pre>
					</div>
					<div class="wkodooconn-modal-footer">
						<button type="button" class="button wkodooconn-modal-cancel"><?php esc_html_e( 'Close', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
					</div>
				</div>
			</div>

			<?php
			wp_localize_script(
				'wkodooconn-admin-script',
				'wkodooconn_monitor_activity',
				array(
					'nonce'   => wp_create_nonce( 'wkodooconn_admin_nonce' ),
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				)
			);
		}

		/**
		 * Render Logs Subtab (WooCommerce raw debug log viewer).
		 *
		 * @return void
		 */
		protected function render_logs() {
			$log_files = Wkodooconn_Monitor_Operations::get_log_files();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only selection is strictly matched to filenames in the connector's allowlist.
			$selected_file = isset( $_GET['log_file'] ) ? wp_unslash( $_GET['log_file'] ) : array_key_first( $log_files );
			$log_content   = '';
			$size          = 0;

			if ( ! is_string( $selected_file ) || ! isset( $log_files[ $selected_file ] ) ) {
				$selected_file = '';
			} elseif ( is_readable( $log_files[ $selected_file ] ) ) {
				$size        = wp_filesize( $log_files[ $selected_file ] );
				$log_content = file_get_contents( $log_files[ $selected_file ], false, null, max( 0, $size - 262144 ), 262144 );
			}
			?>
			<div class="wkodooconn-card wkodooconn-u-padding-20px wkodooconn-u-border-1px-solid-hex-e2e8f0 wkodooconn-u-border-radius-8px wkodooconn-u-background-hex-ffffff">
				<div class="wkodooconn-u-display-flex wkodooconn-u-justify-content-space-between wkodooconn-u-align-items-center wkodooconn-u-margin-bottom-16px">
					<div class="wkodooconn-u-display-flex wkodooconn-u-align-items-center wkodooconn-u-gap-12px">
						<span class="wkodooconn-u-font-weight-600 wkodooconn-u-color-hex-1e293b"><?php esc_html_e( 'Connector Log (last 256 KB):', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
						<form method="get" action="" class="wkodooconn-u-display-inline-flex wkodooconn-u-gap-8px">
							<input type="hidden" name="page" value="wkodooconn" />
							<input type="hidden" name="tab" value="<?php echo esc_attr( self::TAB ); ?>" />
							<input type="hidden" name="subtab" value="<?php echo esc_attr( self::SUBTAB_LOGS ); ?>" />
							<select name="log_file" data-submit-on-change class="wkodooconn-u-min-width-260px">
								<?php if ( empty( $log_files ) ) : ?>
									<option value=""><?php esc_html_e( 'No connector log files available', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
								<?php else : ?>
									<?php foreach ( array_keys( $log_files ) as $lf ) : ?>
										<option value="<?php echo esc_attr( $lf ); ?>" <?php selected( $selected_file, $lf ); ?>><?php echo esc_html( $lf ); ?></option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</form>
					</div>
					<?php if ( ! empty( $selected_file ) ) : ?>
						<span class="wkodooconn-u-font-size-12px wkodooconn-u-color-hex-64748b"><?php echo esc_html( size_format( $size ) ); ?></span>
					<?php endif; ?>
				</div>

				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ); ?>"><?php esc_html_e( 'Open WooCommerce Logs for database logging and older files.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></a></p>
				<div class="wkodooconn-u-background-hex-0f172a wkodooconn-u-color-hex-e2e8f0 wkodooconn-u-border-radius-6px wkodooconn-u-padding-16px wkodooconn-u-font-family-monospace wkodooconn-u-font-size-12px wkodooconn-u-height-480px wkodooconn-u-overflow-auto wkodooconn-u-line-height-1-6">
					<?php if ( ! empty( $log_content ) ) : ?>
						<pre class="wkodooconn-u-margin-0 wkodooconn-u-white-space-pre-wrap wkodooconn-u-word-break-break-all"><?php echo esc_html( $log_content ); ?></pre>
					<?php else : ?>
						<div class="wkodooconn-u-color-hex-64748b wkodooconn-u-text-align-center wkodooconn-u-padding-40px"><?php esc_html_e( 'The selected log file is empty or does not exist.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}
	}
}
