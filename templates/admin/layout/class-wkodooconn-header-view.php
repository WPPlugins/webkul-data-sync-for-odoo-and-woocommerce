<?php
/** Header View feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Templates\Admin\Layout;

defined( 'ABSPATH' ) || exit;


class Wkodooconn_Header_View extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Render admin top branding header and underline tabs bar.
	 *
	 * @param array  $tabs        List of registered tabs.
	 * @param string $current_tab Currently active tab.
	 * @return void
	 */
	public function render_header( $tabs, $current_tab ) {
		?>
		<div class="wkodooconn-top-section">
			<div class="wkodooconn-header-brand-row">
				<div class="wkodooconn-header-brand-left">
					<div class="wkodooconn-brand-icon-wrap" aria-hidden="true" title="<?php esc_attr_e( 'Webkul Data Sync for Odoo and WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
						<img src="<?php echo esc_url( WKODOOCONN_PLUGIN_URL . 'assets/images/woo-logo.svg' ); ?>" width="73" height="20" alt="" />
						<span class="wkodooconn-brand-sync">⇄</span>
						<img src="<?php echo esc_url( WKODOOCONN_PLUGIN_URL . 'assets/images/odoo-logo.svg' ); ?>" width="64" height="20" alt="" />
					</div>
					<h1 class="wkodooconn-header-app-title"><?php esc_html_e( 'Webkul Data Sync for Odoo and WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h1>
					<?php do_action( 'wkodooconn_admin_header_actions' ); ?>
				</div>
			</div>

			<!-- Underline Tabs Bar -->
			<div class="wkodooconn-tabs-bar">
				<nav class="wkodooconn-tabs-nav" aria-label="<?php esc_attr_e( 'Connector Tabs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<?php foreach ( $tabs as $tab_id => $tab_data ) : ?>
						<?php
						$is_active = $current_tab === $tab_id;
						$tab_url   = admin_url( 'admin.php?page=wkodooconn&tab=' . $tab_id );
						?>
						<a
							href="<?php echo esc_url( $tab_url ); ?>"
							class="wkodooconn-tab-link <?php echo $is_active ? 'wkodooconn-tab-link--active' : ''; ?>"
							<?php echo $is_active ? 'aria-current="page"' : ''; ?>
						>
							<span class="wkodooconn-tab-label"><?php echo esc_html( $tab_data['label'] ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>
			</div>
		</div>
		<hr class="wp-header-end wkodooconn-u-display-none" />
		<?php
	}
}
