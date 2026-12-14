<?php
/**
 * Order Import Action Scheduler Queue handler.
 * Safely processes bulk order imports from Odoo in chunked background actions.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Queue;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Order_Import_Queue' ) ) {

	/**
	 * Class Wkodooconn_Order_Import_Queue
	 */
	class Wkodooconn_Order_Import_Queue extends Wkodooconn_Action_Scheduler_Queue {

		/**
		 * Action hook name.
		 *
		 * @var string
		 */
		protected $hook = 'wkodooconn_action_import_orders';

		/**
		 * Process a single order import item.
		 *
		 * @param int|array $item Odoo order ID or order data.
		 * @return false|mixed False if completed successfully, or item data to retry.
		 */
		public function process_item( $item ) {
			$odoo_id = is_array( $item ) ? ( $item['id'] ?? 0 ) : (int) $item;

			if ( ! $odoo_id ) {
				return false;
			}

			do_action( 'wkodooconn_before_queue_order_import', $odoo_id, $item );

			$api        = Wkodooconn_Api::get_instance();
			$odoo_order = is_array( $item ) && isset( $item['name'] ) ? $item : $api->orders()->get_order( $odoo_id );

			if ( is_wp_error( $odoo_order ) || empty( $odoo_order ) ) {
				Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Failed to fetch Odoo order #%1$s: ', 'webkul-data-sync-for-odoo-and-woocommerce' ), $odoo_id ) . ( is_wp_error( $odoo_order ) ? $odoo_order->get_error_message() : __( 'Empty response', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), 'error' );
				do_action( 'wkodooconn_queue_order_import_failed', $odoo_id, $odoo_order );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			$is_update = false;
			$saved_order_id = ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Importer() )->create( array( 'odoo_id' => (int) $odoo_id ), $is_update );
			if ( ! $saved_order_id ) {
				throw new \RuntimeException( esc_html( __( 'Order import failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			do_action( 'wkodooconn_after_queue_order_imported', $saved_order_id, $odoo_id, $odoo_order );
			Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Successfully imported Odoo order #%1$s into WooCommerce order #%2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $odoo_id, $saved_order_id ) );

			return false;
		}

		/**
		 * Complete execution callback when batch finishes.
		 *
		 * @return void
		 */
		protected function complete() {
			Wkodooconn_Helper::log( __( 'Order bulk import batch completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			do_action( 'wkodooconn_order_import_queue_complete' );

			parent::complete();
		}
	}
}
