<?php
/**
 * Order Export Action Scheduler Queue handler.
 * Safely processes bulk order exports from WooCommerce to Odoo in chunked background actions.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Queue;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Order_Export_Queue' ) ) {

	/**
	 * Class Wkodooconn_Order_Export_Queue
	 */
	class Wkodooconn_Order_Export_Queue extends Wkodooconn_Action_Scheduler_Queue {

		/**
		 * Action hook name.
		 *
		 * @var string
		 */
		protected $hook = 'wkodooconn_action_export_orders';

		/**
		 * Process a single order export item.
		 *
		 * @param int|array $item WooCommerce order ID or array with ID.
		 * @return false|mixed False if completed successfully, or item data to retry.
		 */
		public function process_item( $item ) {
			do_action( 'wkodooconn_before_process_order_export' );
			try {
				return $this->export_item( $item );
			}
			finally {
				do_action( 'wkodooconn_after_process_order_export' );
			}
		}

		/** Export while suppressing inbound automation loops.
		 * @param mixed $item Order ID or payload.
		 * @return mixed Outcome.
		 */
		private function export_item( $item ) {
			$record_id = is_array( $item ) ? (int) ( $item['id'] ?? 0 ) : (int) $item;
			if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'order', $record_id, 'export' ) ) {
				return false;
			}
			$order_id = is_array( $item ) ? ( $item['id'] ?? 0 ) : (int) $item;

			if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
				return false;
			}

			$order = wc_get_order( $order_id );

			if ( ! $order instanceof \WC_Order ) {
				do_action( 'wkodooconn_queue_order_export_failed', $order_id, new \WP_Error( 'missing_order', __( 'WooCommerce order could not be loaded or created.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			do_action( 'wkodooconn_before_queue_order_export', $order_id, $order );

			$api = Wkodooconn_Api::get_instance();

			// 1. Resolve or create customer in Odoo.
			$customer_helper = Wkodooconn_Helper::get_customers_helper();
			$customer_data   = $customer_helper->prepare_customer_data_from_order( $order );
			$partner_id      = 0;

			if ( ! empty( $customer_data['email'] ) ) {
				$existing_partner = $api->customers()->find_by_email( $customer_data['email'] );
				if ( ! empty( $existing_partner['id'] ) ) {
					$partner_id = (int) $existing_partner['id'];
				}
			}

			if ( ! $partner_id && ! empty( $customer_data ) ) {
				$new_partner_id = $api->customers()->create_customer( $customer_data );
				if ( ! is_wp_error( $new_partner_id ) && $new_partner_id ) {
					$partner_id = (int) $new_partner_id;
				}
			}

			// 2. Prepare Order Payload.
			$order_helper = Wkodooconn_Helper::get_orders_helper();
			$order_data   = $order_helper->prepare_order_data( $order, $partner_id );

			$odoo_order_id = (int) $order->get_meta( '_wkodooconn_odoo_order_id', true );

			if ( $odoo_order_id > 0 ) {
				$result = $api->orders()->update_order( $odoo_order_id, $order_data );
			} else {
				$odoo_order_id = $api->orders()->create_order( $order_data );
				if ( ! is_wp_error( $odoo_order_id ) && $odoo_order_id ) {
					$order->update_meta_data( '_wkodooconn_odoo_order_id', (int) $odoo_order_id );
					$order->save();
				}
				$result = $odoo_order_id;
			}

			if ( ! $result ) {
				$result = new \WP_Error( 'sync_rejected', __( 'Odoo did not accept the export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			if ( is_wp_error( $result ) ) {
				Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Failed to export WooCommerce order #%1$s to Odoo: ', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order_id ) . $result->get_error_message(), 'error' );
				do_action( 'wkodooconn_queue_order_export_failed', $order_id, $result );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			do_action( 'wkodooconn_after_queue_order_exported', $order_id, $odoo_order_id );
			do_action( 'wkodooconn_after_order_exported', $order_id, $odoo_order_id, $order );
			Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Successfully exported WooCommerce order #%1$s to Odoo sale order #%2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order_id, $odoo_order_id ) );

			return false;
		}

		/**
		 * Complete execution callback when batch finishes.
		 *
		 * @return void
		 */
		protected function complete() {
			Wkodooconn_Helper::log( __( 'Order bulk export batch completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			do_action( 'wkodooconn_order_export_queue_complete' );

			parent::complete();
		}
	}
}
