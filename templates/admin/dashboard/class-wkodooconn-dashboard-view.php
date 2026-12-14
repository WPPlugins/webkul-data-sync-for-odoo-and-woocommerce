<?php
/** Dashboard View feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Templates\Admin\Dashboard;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Dashboard_View extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Render Dashboard Tab in PHP.
	 *
	 * @return void
	 */
	public function render_dashboard_tab() {
		$helper        = Wkodooconn_Helper::get_instance();
		$is_connected  = $helper->is_configured() && 'connected' === $helper->get_setting( 'connection_status' );
		$settings      = $helper->get_settings();
		$metrics       = Wkodooconn_Monitor::dashboard();
		$queue_pending = $metrics['queue']['pending'];

		$raw_url       = ! empty( $settings['odoo_url'] ) ? $settings['odoo_url'] : '';
		$clean_host    = ! empty( $raw_url ) ? preg_replace( '#^https?://#', '', rtrim( $raw_url, '/' ) ) : esc_html__( 'My Odoo org', 'webkul-data-sync-for-odoo-and-woocommerce' );
		$account_title = $is_connected ? ( ! empty( $settings['odoo_username'] ) ? $clean_host . ' (' . $settings['odoo_username'] . ')' : $clean_host ) : esc_html__( 'My Odoo org', 'webkul-data-sync-for-odoo-and-woocommerce' );
		$days          = $metrics['days'];
		?>
		<div class="wkodooconn-dashboard">
			<?php if ( ! $metrics['available'] ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Sync activity could not be loaded. Check database access and reload the dashboard.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<p class="wkodooconn-dashboard-refresh"><a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=dashboard' ) ); ?>"><?php esc_html_e( 'Refresh dashboard', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></a></p>
			<!-- Top Stat Cards (4 Cards) -->
			<div class="wkodooconn-stat-cards-grid">
				<!-- 1. Connected accounts -->
				<div class="wkodooconn-stat-card">
					<div class="wkodooconn-stat-card__label"><?php esc_html_e( 'Connected accounts', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
					<div class="wkodooconn-stat-card__value" data-connection-state="<?php echo $is_connected ? 'connected' : 'disconnected'; ?>">
						<?php echo $is_connected ? '1 / 1' : '0 / 1'; ?>
					</div>
				</div>

				<!-- 2. Synced (7 days) -->
				<div class="wkodooconn-stat-card">
					<div class="wkodooconn-stat-card__label"><?php esc_html_e( 'Synced (7 days)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
					<div class="wkodooconn-stat-card__value"><?php echo esc_html( $metrics['available'] ? number_format_i18n( $metrics['totals']['success'] ) : '—' ); ?></div>
				</div>

				<!-- 3. Errors (7 days) -->
				<div class="wkodooconn-stat-card">
					<div class="wkodooconn-stat-card__label"><?php esc_html_e( 'Errors (7 days)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
					<div class="wkodooconn-stat-card__value"><?php echo esc_html( $metrics['available'] ? number_format_i18n( $metrics['totals']['failed'] ) : '—' ); ?></div>
				</div>

				<!-- 4. Queued -->
				<div class="wkodooconn-stat-card">
					<div class="wkodooconn-stat-card__label"><?php esc_html_e( 'Queued batches', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
					<div class="wkodooconn-stat-card__value"><?php echo (int) $queue_pending; ?></div>
					<div class="wkodooconn-stat-card__subtext"><?php esc_html_e( 'waiting in Action Scheduler', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></div>
				</div>
			</div>

			<!-- Main Dashboard Grid -->
			<div class="wkodooconn-dashboard-main-grid">
				<!-- Left Column -->
				<div class="wkodooconn-dashboard-left-col">
					<!-- Last 7 days Card -->
					<div class="wkodooconn-card wkodooconn-chart-card">
						<div class="wkodooconn-card__header">
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Last 7 days', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Recorded sync outcomes by day (site timezone)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>

						<div class="wkodooconn-chart-bars-wrap">
							<div class="wkodooconn-chart-bars-row">
								<?php foreach ( $days as $day ) : ?>
									<div class="wkodooconn-chart-day-col">
										<span class="wkodooconn-chart-day-count"><?php echo esc_html( $metrics['available'] ? number_format_i18n( $day['total'] ) : '—' ); ?></span>
										<div class="wkodooconn-chart-bar-slot" tabindex="0" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: date, 2: succeeded, 3: failed, 4: skipped */ __( '%1$s: %2$d succeeded, %3$d failed, %4$d skipped', 'webkul-data-sync-for-odoo-and-woocommerce' ), $day['date'], $day['success'], $day['failed'], $day['skipped'] ) ); ?>">
											<?php foreach ( array( 'success', 'failed', 'skipped' ) as $status ) : ?>
												<span class="wkodooconn-chart-segment wkodooconn-chart-segment--<?php echo esc_attr( $status ); ?>" data-height-percent="<?php echo esc_attr( 100 * $day[ $status ] / $metrics['max_daily'] ); ?>"></span>
											<?php endforeach; ?>
										</div>
										<span class="wkodooconn-chart-tooltip" aria-hidden="true">
											<strong><?php echo esc_html( $day['date'] ); ?></strong>
											<?php if ( $metrics['available'] ) : ?>
												<?php foreach ( array( 'success' => __( 'Succeeded', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'failed' => __( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'skipped' => __( 'Skipped', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'total' => __( 'Total', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) as $key => $label ) : ?>
													<span><?php echo esc_html( $label ); ?>: <?php echo esc_html( number_format_i18n( $day[ $key ] ) ); ?></span>
												<?php endforeach; ?>
											<?php else : ?>
												<span><?php esc_html_e( 'Data unavailable', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
											<?php endif; ?>
										</span>
										<span class="wkodooconn-chart-day-label"><?php echo esc_html( $day['label'] ); ?></span>
									</div>
								<?php endforeach; ?>
							</div>
						</div>

						<?php if ( $metrics['available'] && 0 === array_sum( $metrics['totals'] ) ) : ?>
							<p class="description"><?php esc_html_e( 'No sync outcomes recorded in the last 7 days.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						<?php endif; ?>
						<div class="wkodooconn-chart-legend">
							<span class="wkodooconn-legend-item">
								<span class="wkodooconn-legend-dot wkodooconn-legend-dot--synced"></span>
								<span class="wkodooconn-legend-text"><?php esc_html_e( 'Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</span>
							<span class="wkodooconn-legend-item">
								<span class="wkodooconn-legend-dot wkodooconn-legend-dot--failed"></span>
								<span class="wkodooconn-legend-text"><?php esc_html_e( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</span>
							<span class="wkodooconn-legend-item">
								<span class="wkodooconn-legend-dot wkodooconn-legend-dot--filtered"></span>
								<span class="wkodooconn-legend-text"><?php esc_html_e( 'Skipped', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</span>
						</div>
					</div>

					<!-- Additional cards supplied by extensions. -->
					<?php do_action( 'wkodooconn_dashboard_extra_cards' ); ?>
				</div>

				<!-- Right Column -->
				<div class="wkodooconn-dashboard-right-col">
					<!-- Odoo Accounts Card -->
					<div class="wkodooconn-card wkodooconn-accounts-card">
						<div class="wkodooconn-card__header-with-action">
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Odoo accounts', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=connection' ) ); ?>" class="wkodooconn-btn-manage">
								<?php esc_html_e( 'Manage', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
							</a>
						</div>
						<div class="wkodooconn-account-entry">
							<div class="wkodooconn-account-entry__row-top">
								<span class="wkodooconn-account-entry__title"><?php echo esc_html( $account_title ); ?></span>
								<?php if ( $is_connected ) : ?>
									<span class="wkodooconn-status-badge wkodooconn-status-badge--connected">
										<span class="wkodooconn-status-badge__dot">●</span>
										<span><?php esc_html_e( 'Connected', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
									</span>
								<?php else : ?>
									<span class="wkodooconn-status-badge wkodooconn-status-badge--error">
										<span class="wkodooconn-status-badge__dot">●</span>
										<span><?php esc_html_e( 'Not Connected', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
									</span>
								<?php endif; ?>
							</div>
						</div>
					</div>

					<!-- Quick Actions Card -->
					<div class="wkodooconn-card wkodooconn-u-margin-top-16px">
						<h3 class="wkodooconn-card__title wkodooconn-u-margin-bottom-12px"><?php esc_html_e( 'Quick Shortcuts', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
						<div class="wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-8px">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=connection' ) ); ?>" class="button button-secondary wkodooconn-u-display-flex wkodooconn-u-align-items-center wkodooconn-u-justify-content-flex-start wkodooconn-u-gap-8px">
								<span class="dashicons dashicons-admin-generic"></span>
								<span><?php esc_html_e( 'Connection Credentials', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=category' ) ); ?>" class="button button-secondary wkodooconn-u-display-flex wkodooconn-u-align-items-center wkodooconn-u-justify-content-flex-start wkodooconn-u-gap-8px">
								<span class="dashicons dashicons-networking"></span>
								<span><?php esc_html_e( 'Category Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=products' ) ); ?>" class="button button-secondary wkodooconn-u-display-flex wkodooconn-u-align-items-center wkodooconn-u-justify-content-flex-start wkodooconn-u-gap-8px">
								<span class="dashicons dashicons-cart"></span>
								<span><?php esc_html_e( 'Products Sync', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=action-scheduler&s=odoo-connector' ) ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary wkodooconn-u-display-flex wkodooconn-u-align-items-center wkodooconn-u-justify-content-flex-start wkodooconn-u-gap-8px">
								<span class="dashicons dashicons-clock"></span>
								<span><?php esc_html_e( 'Action Scheduler Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> &rarr;</span>
							</a>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
