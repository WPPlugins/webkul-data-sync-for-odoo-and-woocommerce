<?php
/**
 * Fired during plugin deactivation.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Includes\Installation;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Deactivator' ) ) {

	/**
	 * Class Wkodooconn_Deactivator
	 */
	class Wkodooconn_Deactivator {

		/**
		 * Deactivate plugin.
		 *
		 * @return void
		 */
		public static function deactivate() {
			( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs() )->clear_active_sync_job();
			foreach ( array( 'wkodooconn_action_export_orders', 'wkodooconn_action_import_orders', 'wkodooconn_action_export_products', 'wkodooconn_action_import_products' ) as $hook ) {
				if ( function_exists( 'as_unschedule_all_actions' ) ) {
					as_unschedule_all_actions( $hook );
				}
				wp_clear_scheduled_hook( $hook );
			}
			wp_clear_scheduled_hook( 'wkodooconn_prune_sync_logs' );
			do_action( 'wkodooconn_deactivated' );
			delete_transient( 'wkodooconn_connection_check' );
		}
	}
}
