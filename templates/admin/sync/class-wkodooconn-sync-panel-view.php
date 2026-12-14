<?php
/** Sync Panel View feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Templates\Admin\Sync;

defined( 'ABSPATH' ) || exit;


class Wkodooconn_Sync_Panel_View extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Render Detailed Real-Time Sync Monitoring Panel.
	 * Supports state persistence across page reloads for large datasets (1M+ items).
	 *
	 * @param string $subtab Current subtab ('export' or 'import').
	 * @return void
	 */
	public function render_sync_panel( $subtab = 'export', $entity = 'products' ) {
		$active_job   = $this->admin->get_active_sync_job();
		$has_active   = false;
		$job_mode     = 'export';
		$job_title    = sprintf( /* translators: %s: Entity name */ esc_html__( 'Syncing %s...', 'webkul-data-sync-for-odoo-and-woocommerce' ), ( array( 'products' => __( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'customers' => __( 'Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'orders' => __( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ) )[ $entity ] ?? $entity ) );
		$job_status   = 'running';
		$job_total    = 0;
		$job_done     = 0;
		$job_synced   = 0;
		$job_skipped  = 0;
		$job_failed   = 0;
		$job_pct      = 0;
		$failed_items = array();

		if ( is_array( $active_job ) && ! empty( $active_job['mode'] ) ) {
			$job_entity = $active_job['entity'] ?? 'products';
			if ( $job_entity === $entity ) {
				$job_subtab = $active_job['subtab'] ?? $active_job['mode'] ?? 'export';
				if ( $job_subtab === $subtab || ( 'import' === $subtab && 'create_wc' === ( $active_job['mode'] ?? '' ) ) ) {
				$has_active   = true;
				$job_mode     = $active_job['mode'] ?? 'export';
				$job_title    = $active_job['title'] ?? esc_html__( 'Syncing Products...', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$job_status   = $active_job['status'] ?? 'running';
				$job_total    = (int) ( $active_job['total'] ?? 0 );
				$job_done     = (int) ( $active_job['done'] ?? 0 );
				$job_synced   = (int) ( $active_job['synced'] ?? 0 );
				$job_skipped  = (int) ( $active_job['skipped'] ?? 0 );
				$job_failed   = (int) ( $active_job['failed'] ?? 0 );
				$job_pct      = $job_total > 0 ? min( 100, (int) round( ( $job_done / $job_total ) * 100 ) ) : ( 'completed' === $job_status ? 100 : 0 );
				$failed_items = is_array( $active_job['failed_items'] ?? null ) ? $active_job['failed_items'] : array();
				}
			}
		}

		$panel_display = $has_active ? 'block' : 'none';

		// Spinner class
		$spinner_class = 'wkodooconn-sync-panel-spinner dashicons dashicons-update';
		if ( $has_active ) {
			if ( 'paused' === $job_status ) {
				$spinner_class .= ' is-paused';
			} elseif ( 'completed' === $job_status ) {
				$spinner_class = 'wkodooconn-sync-panel-spinner is-completed dashicons ' . ( $job_failed > 0 ? 'dashicons-warning' : 'dashicons-yes-alt' );
			} elseif ( 'failed' === $job_status ) {
				$spinner_class = 'wkodooconn-sync-panel-spinner is-failed dashicons dashicons-warning';
			}
		}

		// Badge class and text
		$badge_class = 'wkodooconn-sync-badge wkodooconn-sync-badge--running';
		$badge_text  = esc_html__( 'In Progress', 'webkul-data-sync-for-odoo-and-woocommerce' );
		if ( $has_active ) {
			if ( 'paused' === $job_status ) {
				$badge_class = 'wkodooconn-sync-badge wkodooconn-sync-badge--paused';
				$badge_text  = esc_html__( 'Paused', 'webkul-data-sync-for-odoo-and-woocommerce' );
			} elseif ( 'completed' === $job_status ) {
				if ( $job_failed > 0 ) {
					$badge_class = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
					$badge_text  = esc_html__( 'Finished with errors', 'webkul-data-sync-for-odoo-and-woocommerce' );
				} else {
					$badge_class = 'wkodooconn-sync-badge wkodooconn-sync-badge--completed';
					$badge_text  = esc_html__( 'Completed', 'webkul-data-sync-for-odoo-and-woocommerce' );
				}
			} elseif ( 'cancelled' === $job_status ) {
				$badge_class   = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
				$badge_text    = esc_html__( 'Cancelled', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$spinner_class = 'wkodooconn-sync-panel-spinner is-failed dashicons dashicons-dismiss';
			} elseif ( 'failed' === $job_status ) {
				$badge_class = 'wkodooconn-sync-badge wkodooconn-sync-badge--danger';
				$badge_text  = esc_html__( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' );
			}
		}

		// Button visibility rules:
		// - In progress (running or paused):
		//   * Toggle Pause/Resume button: SHOWN (Pause when running, Resume when paused)
		//   * Cancel button: SHOWN
		//   * Close button: HIDDEN
		// - Finished (completed, cancelled, failed, idle):
		//   * Toggle Pause/Resume button: HIDDEN
		//   * Cancel button: HIDDEN
		//   * Close button: SHOWN
		// - Retry Failed: ONLY when failed > 0 AND (paused OR completed OR cancelled OR failed)
		$is_in_progress    = $has_active && in_array( $job_status, array( 'running', 'paused' ), true );
		$show_toggle_pause = $is_in_progress;
		$show_cancel       = $is_in_progress;
		$show_close        = ! $is_in_progress;
		$show_retry        = $has_active && $job_failed > 0 && in_array( $job_status, array( 'paused', 'completed', 'cancelled', 'failed' ), true );

		$progress_details = $has_active
			? ( $job_skipped > 0
				? sprintf(
					/* translators: 1: Done count, 2: Total count, 3: Synced count, 4: Skipped count, 5: Failed count */
					esc_html__( '%1$d of %2$d processed (%3$d succeeded, %4$d skipped, %5$d failed)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$job_done,
					$job_total,
					$job_synced,
					$job_skipped,
					$job_failed
				)
				: sprintf(
					/* translators: 1: Done count, 2: Total count, 3: Synced count, 4: Failed count */
					esc_html__( '%1$d of %2$d processed (%3$d succeeded, %4$d failed)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$job_done,
					$job_total,
					$job_synced,
					$job_failed
				)
			)
			: esc_html__( 'Initializing...', 'webkul-data-sync-for-odoo-and-woocommerce' );

		if ( $has_active ) {
			if ( 'paused' === $job_status ) {
				$active_item_text  = esc_html__( 'Paused by user. Click Resume to continue.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_label_text = esc_html__( 'Status:', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_box_class  = 'is-paused';
				$active_icon_class = 'dashicons dashicons-controls-pause';
			} elseif ( 'cancelled' === $job_status ) {
				$active_item_text  = esc_html__( 'Process cancelled by user.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_label_text = esc_html__( 'Status:', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_box_class  = 'is-cancelled';
				$active_icon_class = 'dashicons dashicons-dismiss';
			} elseif ( 'completed' === $job_status ) {
				$active_item_text  = $job_skipped > 0
					? sprintf(
						/* translators: 1: Synced count, 2: Skipped count, 3: Failed count */
						esc_html__( 'Process finished: %1$d succeeded, %2$d skipped, %3$d failed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$job_synced,
						$job_skipped,
						$job_failed
					)
					: sprintf(
						/* translators: 1: Synced count, 2: Failed count */
						esc_html__( 'Process finished: %1$d succeeded, %2$d failed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$job_synced,
						$job_failed
					);
				$active_label_text = esc_html__( 'Result:', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_box_class  = $job_failed > 0 ? 'has-errors' : 'is-completed';
				$active_icon_class = $job_failed > 0 ? 'dashicons dashicons-warning' : 'dashicons dashicons-yes-alt';
			} elseif ( 'failed' === $job_status ) {
				$active_item_text  = esc_html__( 'Process encountered critical errors and stopped.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_label_text = esc_html__( 'Status:', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_box_class  = 'is-failed';
				$active_icon_class = 'dashicons dashicons-warning';
			} else {
				$active_item_text  = esc_html__( 'Processing in background...', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_label_text = esc_html__( 'Currently Processing:', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$active_box_class  = 'is-running';
				$active_icon_class = 'dashicons dashicons-update wkodooconn-spin-icon';
			}
		} else {
			$active_item_text  = esc_html__( 'Preparing sync engine...', 'webkul-data-sync-for-odoo-and-woocommerce' );
			$active_label_text = esc_html__( 'Currently Processing:', 'webkul-data-sync-for-odoo-and-woocommerce' );
			$active_box_class  = 'is-running';
			$active_icon_class = 'dashicons dashicons-update wkodooconn-spin-icon';
		}
		?>
		<!-- Detailed Real-Time Sync Monitoring Panel -->
		<div id="wkodooconn-sync-panel" class="wkodooconn-sync-panel" data-initial-display="<?php echo esc_attr( $panel_display ); ?>">
			<div class="wkodooconn-sync-panel-header">
				<div class="wkodooconn-sync-panel-title-area">
					<span id="wkodooconn-sync-spinner" class="<?php echo esc_attr( $spinner_class ); ?>"></span>
					<h3 id="wkodooconn-sync-panel-title" class="wkodooconn-sync-panel-title"><?php echo esc_html( $job_title ); ?></h3>
					<span id="wkodooconn-sync-status-badge" class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $badge_text ); ?></span>
				</div>
				<div class="wkodooconn-sync-panel-actions">
					<button type="button" id="wkodooconn-sync-btn-toggle-pause" class="button wkodooconn-sync-btn wkodooconn-sync-btn--toggle-pause <?php echo ( 'paused' === $job_status ) ? 'is-paused' : ''; ?> <?php echo ! $show_toggle_pause ? 'is-hidden' : ''; ?>" data-initial-display="<?php echo $show_toggle_pause ? 'inline-flex' : 'none'; ?>" data-action="<?php echo ( 'paused' === $job_status ) ? 'resume' : 'pause'; ?>">
						<span class="dashicons <?php echo ( 'paused' === $job_status ) ? 'dashicons-controls-play' : 'dashicons-controls-pause'; ?>" aria-hidden="true"></span>
						<span class="wkodooconn-btn-label"><?php echo ( 'paused' === $job_status ) ? esc_html__( 'Resume', 'webkul-data-sync-for-odoo-and-woocommerce' ) : esc_html__( 'Pause', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
					<button type="button" id="wkodooconn-sync-btn-cancel" class="button wkodooconn-sync-btn wkodooconn-sync-btn--cancel <?php echo ! $show_cancel ? 'is-hidden' : ''; ?>" data-initial-display="<?php echo $show_cancel ? 'inline-flex' : 'none'; ?>" title="<?php esc_attr_e( 'Cancel Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
						<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Cancel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
					<button type="button" id="wkodooconn-sync-btn-retry" class="button wkodooconn-sync-btn wkodooconn-sync-btn--retry <?php echo ! $show_retry ? 'is-hidden' : ''; ?>" data-initial-display="<?php echo $show_retry ? 'inline-flex' : 'none'; ?>">
						<span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Retry Failed', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> (<span id="wkodooconn-sync-retry-count"><?php echo (int) $job_failed; ?></span>)</span>
					</button>
					<button type="button" id="wkodooconn-sync-btn-close" class="button wkodooconn-sync-btn wkodooconn-sync-btn--close <?php echo ! $show_close ? 'is-hidden' : ''; ?>" data-initial-display="<?php echo $show_close ? 'inline-flex' : 'none'; ?>" title="<?php esc_attr_e( 'Close Panel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Close', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
				</div>
			</div>

			<!-- Progress Bar -->
			<div class="wkodooconn-sync-progress-bar-container">
				<div class="wkodooconn-sync-progress-bar-bg">
					<div id="wkodooconn-sync-progress-bar-fill" class="wkodooconn-sync-progress-bar-fill <?php echo 'completed' === $job_status && 0 === $job_failed ? 'is-completed' : ( 'paused' === $job_status ? 'is-paused' : '' ); ?>" data-width-percent="<?php echo (int) $job_pct; ?>"></div>
				</div>
				<div class="wkodooconn-sync-progress-stats">
					<span id="wkodooconn-sync-progress-details"><?php echo esc_html( $progress_details ); ?></span>
					<span id="wkodooconn-sync-progress-percent"><?php echo (int) $job_pct; ?>%</span>
				</div>
			</div>

			<!-- Metrics Cards Grid -->
			<div class="wkodooconn-sync-metrics-grid">
				<div class="wkodooconn-sync-metric-card is-active" data-filter="all" role="button" tabindex="0" title="<?php esc_attr_e( 'Show all logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<span class="wkodooconn-metric-select-dot" aria-hidden="true"></span>
					<div class="wkodooconn-sync-metric-num" id="wkodooconn-metric-total"><?php echo (int) $job_total; ?></div>
					<div class="wkodooconn-sync-metric-label"><?php esc_html_e( 'Total', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
				</div>
				<div class="wkodooconn-sync-metric-card wkodooconn-sync-metric-card--queue" data-filter="queue" role="button" tabindex="0" title="<?php esc_attr_e( 'Filter queue logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<span class="wkodooconn-metric-select-dot" aria-hidden="true"></span>
					<div class="wkodooconn-sync-metric-num" id="wkodooconn-metric-queue"><?php echo (int) max( 0, $job_total - $job_done ); ?></div>
					<div class="wkodooconn-sync-metric-label"><?php esc_html_e( 'In Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
				</div>
				<div class="wkodooconn-sync-metric-card wkodooconn-sync-metric-card--success" data-filter="synced" role="button" tabindex="0" title="<?php esc_attr_e( 'Filter succeeded logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<span class="wkodooconn-metric-select-dot" aria-hidden="true"></span>
					<div class="wkodooconn-sync-metric-num" id="wkodooconn-metric-synced"><?php echo (int) $job_synced; ?></div>
					<div class="wkodooconn-sync-metric-label" id="wkodooconn-metric-synced-label">
						<?php
						if ( 'create_wc' === $job_mode ) {
							esc_html_e( 'Created', 'webkul-data-sync-for-odoo-and-woocommerce' );
						} elseif ( 'export' === $job_mode ) {
							esc_html_e( 'Exported', 'webkul-data-sync-for-odoo-and-woocommerce' );
						} else {
							esc_html_e( 'Imported', 'webkul-data-sync-for-odoo-and-woocommerce' );
						}
						?>
					</div>
				</div>
				<div class="wkodooconn-sync-metric-card wkodooconn-sync-metric-card--skipped" data-filter="skipped" role="button" tabindex="0" title="<?php esc_attr_e( 'Filter skipped logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<span class="wkodooconn-metric-select-dot" aria-hidden="true"></span>
					<div class="wkodooconn-sync-metric-num" id="wkodooconn-metric-skipped"><?php echo (int) $job_skipped; ?></div>
					<div class="wkodooconn-sync-metric-label"><?php esc_html_e( 'Skipped', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
				</div>
				<div class="wkodooconn-sync-metric-card wkodooconn-sync-metric-card--danger" data-filter="failed" role="button" tabindex="0" title="<?php esc_attr_e( 'Filter failed logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<span class="wkodooconn-metric-select-dot" aria-hidden="true"></span>
					<div class="wkodooconn-sync-metric-num" id="wkodooconn-metric-failed"><?php echo (int) $job_failed; ?></div>
					<div class="wkodooconn-sync-metric-label"><?php esc_html_e( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
				</div>
			</div>

			<!-- Currently Syncing Live Callout -->
			<div id="wkodooconn-sync-active-box" class="wkodooconn-sync-active-box <?php echo esc_attr( $active_box_class ); ?>">
				<span id="wkodooconn-sync-active-icon" class="<?php echo esc_attr( $active_icon_class ); ?>" aria-hidden="true"></span>
				<div class="wkodooconn-sync-active-content">
					<span id="wkodooconn-sync-active-label" class="wkodooconn-sync-active-label"><?php echo esc_html( $active_label_text ); ?></span>
					<strong id="wkodooconn-sync-current-item"><?php echo esc_html( $active_item_text ); ?></strong>
				</div>
			</div>

			<!-- Failed Items List (with Error Reason) -->
			<div id="wkodooconn-sync-failed-box" class="wkodooconn-sync-failed-box" data-initial-display="<?php echo ( $has_active && count( $failed_items ) > 0 ) ? 'block' : 'none'; ?>">
				<div class="wkodooconn-sync-failed-head">
					<div class="wkodooconn-sync-failed-title">
						<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Failed Items', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> (<span id="wkodooconn-sync-failed-count-title"><?php echo count( $failed_items ); ?></span>)</span>
					</div>
					<span class="wkodooconn-sync-failed-sub"><?php esc_html_e( 'The following items failed during processing. Check the exact reason below or use "Retry Failed".', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
				</div>
				<div class="wkodooconn-sync-failed-table-wrap">
					<table class="wkodooconn-sync-failed-table">
						<thead>
							<tr>
								<th class="wkodooconn-u-width-30pct"><?php esc_html_e( 'Item', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<th class="wkodooconn-u-width-55pct"><?php esc_html_e( 'Failure Reason', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<th class="wkodooconn-u-width-15pct"><?php esc_html_e( 'Status', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
							</tr>
						</thead>
						<tbody id="wkodooconn-sync-failed-list">
							<?php if ( ! empty( $failed_items ) ) : ?>
								<?php foreach ( $failed_items as $f_item ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $f_item['name'] ?? '' ); ?></strong>
											<span class="wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-11px">(#<?php echo esc_html( $f_item['id'] ?? '' ); ?>)</span>
										</td>
										<td class="reason-cell"><?php echo esc_html( $f_item['error'] ?? esc_html__( 'Failed to sync', 'webkul-data-sync-for-odoo-and-woocommerce' ) ); ?></td>
										<td><span class="wkodooconn-sync-badge wkodooconn-sync-badge--danger"><?php esc_html_e( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>

			<!-- Live Activity Log Stream -->
			<div class="wkodooconn-sync-log-container">
				<div class="wkodooconn-sync-log-head">
					<span><?php esc_html_e( 'Activity Log', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					<span id="wkodooconn-sync-log-counter" class="wkodooconn-sync-log-counter">
						<?php
						$initial_logs = is_array( $active_job['logs'] ?? null ) ? $active_job['logs'] : array();
						printf(
							/* translators: %d: Count of log events */
							esc_html__( '%d events', 'webkul-data-sync-for-odoo-and-woocommerce' ),
							count( $initial_logs )
						);
						?>
					</span>
				</div>
				<div id="wkodooconn-sync-log-stream" class="wkodooconn-sync-log-stream">
					<?php if ( ! empty( $initial_logs ) ) : ?>
						<?php foreach ( $initial_logs as $log_entry ) : ?>
							<?php
							$log_type = sanitize_html_class( $log_entry['type'] ?? 'info' );
							$log_msg  = html_entity_decode( (string) ( $log_entry['msg'] ?? '' ), ENT_QUOTES, 'UTF-8' );
							?>
							<div class="log-entry log-<?php echo esc_attr( $log_type ); ?>" data-type="<?php echo esc_attr( $log_type ); ?>">
								<span class="log-time">[<?php echo esc_html( $log_entry['time'] ?? '' ); ?>]</span>
								<span><?php echo esc_html( $log_msg ); ?></span>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
					<div class="wkodooconn-sync-log-empty" data-initial-display="<?php echo empty( $initial_logs ) ? 'block' : 'none'; ?>"><?php esc_html_e( 'No logs found for this filter.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
				</div>
			</div>
		</div>
		<?php
	}
}
