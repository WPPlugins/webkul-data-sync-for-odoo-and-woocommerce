<?php
/** Notices View feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Templates\Admin\Layout;

defined( 'ABSPATH' ) || exit;


class Wkodooconn_Notices_View extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Render admin notices based on GET query parameters.
	 *
	 * @return void
	 */
	public function render_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
		if ( empty( $_GET['message'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
		$msg  = sanitize_key( wp_unslash( $_GET['message'] ) );
		$text = '';
		$type = 'success';

		switch ( $msg ) {
			case 'connected':
				$text = esc_html__( 'Connection established and saved successfully!', 'webkul-data-sync-for-odoo-and-woocommerce' );
				break;
			case 'deleted':
				$text = esc_html__( 'Odoo connection deleted successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				break;
			case 'settings_saved':
				$text = esc_html__( 'Settings saved successfully!', 'webkul-data-sync-for-odoo-and-woocommerce' );
				break;
			case 'cleared':
				$text = esc_html__( 'Category mapping cleared successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				break;
			case 'bulk_cleared':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays an escaped status notice only; no requested action is executed.
				$count = isset( $_GET['count'] ) ? (int) $_GET['count'] : 0;
				/* translators: %d: count of cleared category mappings */
				$text = sprintf( esc_html__( '%d category mapping(s) cleared successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $count );
				break;
			case 'saved':
				$text = esc_html__( 'Category mappings updated successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				break;
		}

		if ( ! empty( $text ) ) {
			?>
			<div class="notice notice-<?php echo esc_attr( $type ); ?> inline is-dismissible wkodooconn-u-margin-16px-0-20px">
				<p><?php echo esc_html( $text ); ?></p>
			</div>
			<?php
		}
	}
}
