<?php
/**
 * Product Export Action Scheduler Queue handler.
 * Safely processes bulk product exports from WooCommerce to Odoo in chunked background actions.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Queue;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Product_Export_Queue' ) ) {

	/**
	 * Class Wkodooconn_Product_Export_Queue
	 */
	class Wkodooconn_Product_Export_Queue extends Wkodooconn_Action_Scheduler_Queue {

		/**
		 * Action hook name.
		 *
		 * @var string
		 */
		protected $hook = 'wkodooconn_action_export_products';

		/**
		 * Process a single product export item.
		 *
		 * @param int|array $item WooCommerce product ID or array with ID.
		 * @return false|mixed False if completed successfully, or item data to retry.
		 */
		public function process_item( $item ) {
			do_action( 'wkodooconn_before_process_product_export' );
			try {
				return $this->export_item( $item );
			} finally {
				do_action( 'wkodooconn_after_process_product_export' );
			}
		}

		/** Export one item within the connector lifecycle boundary. */
		protected function export_item( $item ) {
			$record_id = is_array( $item ) ? (int) ( $item['id'] ?? 0 ) : (int) $item;
			if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'product', $record_id, 'export' ) ) {
				return false;
			}
			$product_id = is_array( $item ) ? ( $item['id'] ?? 0 ) : (int) $item;

			if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
				return false;
			}

			$product = wc_get_product( $product_id );

			if ( ! $product ) {
				do_action( 'wkodooconn_queue_product_export_failed', $product_id, new \WP_Error( 'missing_record', __( 'Product not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			do_action( 'wkodooconn_before_queue_product_export', $product_id, $product );

			$helper  = Wkodooconn_Helper::get_products_helper();
			$payload = $helper->prepare_product_data( $product );

			if ( empty( $payload ) ) {
				do_action( 'wkodooconn_queue_product_export_failed', $product_id, new \WP_Error( 'empty_payload', __( 'Could not prepare export data.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			$api     = Wkodooconn_Api::get_instance();
			$odoo_id = (int) $product->get_meta( '_wkodooconn_odoo_product_id', true );

			if ( $odoo_id > 0 ) {
				$result = $api->products()->update_product( $odoo_id, $payload );
				if ( ! $product->get_meta( '_wkodooconn_odoo_variant_id', true ) ) {
					$variants = $api->search_read( 'product.product', array( array( 'product_tmpl_id', '=', (int) $odoo_id ) ), array( 'id' ), 1 );
					if ( ! empty( $variants[0]['id'] ) ) {
						$product->update_meta_data( '_wkodooconn_odoo_variant_id', (int) $variants[0]['id'] );
						$product->save();
					}
				}
			} else {
				$odoo_id = $api->products()->create_product( $payload );
				if ( ! is_wp_error( $odoo_id ) && $odoo_id ) {
					$product->update_meta_data( '_wkodooconn_odoo_product_id', (int) $odoo_id );

					// Resolve and save Odoo product.product variant ID for order lines.
					$variants = $api->search_read( 'product.product', array( array( 'product_tmpl_id', '=', (int) $odoo_id ) ), array( 'id' ), 1 );
					if ( ! empty( $variants[0]['id'] ) ) {
						$product->update_meta_data( '_wkodooconn_odoo_variant_id', (int) $variants[0]['id'] );
					}
					$product->save();
				}
				$result = $odoo_id;
			}

			if ( ! $result ) {
				$result = new \WP_Error( 'sync_rejected', __( 'Odoo did not accept the export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			if ( is_wp_error( $result ) ) {
				Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Failed to export WooCommerce product #%1$s to Odoo: ', 'webkul-data-sync-for-odoo-and-woocommerce' ), $product_id ) . $result->get_error_message(), 'error' );
				do_action( 'wkodooconn_queue_product_export_failed', $product_id, $result );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			if ( $product->is_type( 'variable' ) ) {
				$helper->sync_variable_product_export( $product, (int) $odoo_id, $api );
			}

			do_action( 'wkodooconn_after_queue_product_exported', $product_id, $odoo_id );
			Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Successfully exported WooCommerce product #%1$s to Odoo #%2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $product_id, $odoo_id ) );

			return false;
		}

		/**
		 * Complete execution callback when batch finishes.
		 *
		 * @return void
		 */
		protected function complete() {
			Wkodooconn_Helper::log( __( 'Product bulk export batch completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			do_action( 'wkodooconn_product_export_queue_complete' );

			parent::complete();
		}
	}
}
