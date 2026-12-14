<?php
/**
 * Product Import Action Scheduler Queue handler.
 * Safely processes bulk product imports from Odoo in chunked background actions.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Queue;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Product_Import_Queue' ) ) {

	/**
	 * Class Wkodooconn_Product_Import_Queue
	 */
	class Wkodooconn_Product_Import_Queue extends Wkodooconn_Action_Scheduler_Queue {

		/**
		 * Action hook name.
		 *
		 * @var string
		 */
		protected $hook = 'wkodooconn_action_import_products';

		/**
		 * Process a single product import item.
		 *
		 * @param array|int $item Odoo product data array or Odoo product ID.
		 * @return false|mixed False if completed successfully, or item data to retry.
		 */
		public function process_item( $item ) {
			do_action( 'wkodooconn_before_materialize_product' );
			try {
				return $this->import_item( $item );
			} finally {
				do_action( 'wkodooconn_after_materialize_product' );
			}
		}

		/** Materialize one product within the import lifecycle boundary. */
		protected function import_item( $item ) {
			$odoo_id = is_array( $item ) ? ( $item['id'] ?? 0 ) : (int) $item;

			if ( ! $odoo_id ) {
				return false;
			}

			do_action( 'wkodooconn_before_queue_product_import', $odoo_id, $item );

			$api     = Wkodooconn_Api::get_instance();
			$product = is_array( $item ) && isset( $item['name'] ) ? $item : $api->products()->get_product( $odoo_id );

			if ( is_wp_error( $product ) || empty( $product ) ) {
				Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Failed to fetch Odoo product #%1$s: ', 'webkul-data-sync-for-odoo-and-woocommerce' ), $odoo_id ) . ( is_wp_error( $product ) ? $product->get_error_message() : __( 'Empty response', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), 'error' );
				do_action( 'wkodooconn_queue_product_import_failed', $odoo_id, $product );
				throw new \RuntimeException( esc_html( __( 'Synchronization failed. See the sync monitor for details.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			// Find existing WooCommerce product by Odoo ID meta first, then fallback to SKU.
			$wc_product = null;
			if ( function_exists( 'wc_get_products' ) ) {
				$existing_by_meta = wc_get_products(
					array(
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
						'meta_key'   => '_wkodooconn_odoo_product_id',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
						'meta_value' => (int) $odoo_id,
						'limit'      => 1,
					)
				);
				if ( ! empty( $existing_by_meta ) ) {
					$wc_product = $existing_by_meta[0];
				}
			}

			$sku = is_string( $product['default_code'] ?? null ) ? trim( $product['default_code'] ) : '';

			if ( ! $wc_product && ! empty( $sku ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
				$wc_product_id = wc_get_product_id_by_sku( $sku );
				if ( $wc_product_id && function_exists( 'wc_get_product' ) ) {
					$wc_product = wc_get_product( $wc_product_id );
				}
			}

			$is_new = false;
			$helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();

			// If template has attribute lines or multiple variants, import as variable product.
			$is_variable = ! empty( $product['attribute_line_ids'] ) || ( isset( $product['product_variant_ids'] ) && is_array( $product['product_variant_ids'] ) && count( $product['product_variant_ids'] ) > 1 );
			if ( $is_variable ) {
				$prod_helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_products_helper();
				$saved_id    = $prod_helper->sync_variable_product_import( $product, $api, $wc_product );
				if ( $saved_id ) {
					do_action( 'wkodooconn_after_queue_product_imported', $saved_id, $odoo_id, $product );
					Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Successfully imported Odoo variable product #%1$s into WooCommerce product #%2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $odoo_id, $saved_id ) );
					return false;
				}
			}

			if ( ! $wc_product ) {
				$is_new     = true;
				$wc_product = new \WC_Product_Simple();
				$def_status = $helper->get_setting( 'product_import_default_status', 'publish' );
				$wc_product->set_status( $def_status );
			}

			$update_existing = 'yes' === $helper->get_setting( 'product_import_update_existing', 'yes' );
			$update_title    = 'yes' === $helper->get_setting( 'product_import_update_title', 'yes' );
			$update_price    = 'yes' === $helper->get_setting( 'product_import_update_price', 'yes' );
			$update_stock    = 'yes' === $helper->get_setting( 'product_import_update_stock', 'yes' );
			$update_desc     = 'yes' === $helper->get_setting( 'product_import_update_desc', 'yes' );
			$update_sku      = 'yes' === $helper->get_setting( 'product_import_update_sku', 'yes' );
			$update_weight   = 'yes' === $helper->get_setting( 'product_import_update_weight', 'yes' );
			$import_weight   = 'yes' === $helper->get_setting( 'product_import_weight', 'yes' );

			if ( $is_new || ( $update_existing && $update_title ) ) {
				$wc_product->set_name( sanitize_text_field( $product['name'] ?? '' ) );
			}

			if ( ! empty( $sku ) && ( $is_new || ( $update_existing && $update_sku ) ) ) {
				$wc_product->set_sku( sanitize_text_field( $sku ) );
			}

			if ( isset( $product['list_price'] ) && ( $is_new || ( $update_existing && $update_price ) ) ) {
				$wc_product->set_regular_price( (float) $product['list_price'] );
				$wc_product->set_price( (float) $product['list_price'] );
			}

			if ( isset( $product['qty_available'] ) && ( $is_new || ( $update_existing && $update_stock ) ) ) {
				$wc_product->set_manage_stock( true );
				$wc_product->set_stock_quantity( (float) $product['qty_available'] );
			}

			if ( isset( $product['description_sale'] ) && ( $is_new || ( $update_existing && $update_desc ) ) ) {
				$wc_product->set_short_description( wp_kses_post( $product['description_sale'] ) );
			}

			// Weight & Dimensions.
			if ( ( $is_new && $import_weight ) || ( $update_existing && $update_weight ) ) {
				if ( isset( $product['weight'] ) ) {
					$wc_product->set_weight( (float) $product['weight'] );
				}
				if ( isset( $product['volume'] ) && (float) $product['volume'] > 0 ) {
					$wc_product->update_meta_data( '_wkodooconn_odoo_volume', (float) $product['volume'] );
				}
				if ( isset( $product['length'] ) ) {
					$wc_product->set_length( (float) $product['length'] );
				}
				if ( isset( $product['width'] ) ) {
					$wc_product->set_width( (float) $product['width'] );
				}
				if ( isset( $product['height'] ) ) {
					$wc_product->set_height( (float) $product['height'] );
				}
			}

			$wc_product->update_meta_data( '_wkodooconn_odoo_product_id', (int) $odoo_id );

			// Store variant ID for reliable order export line matching if available.
			$variant_id = 0;
			if ( isset( $product['product_variant_id'] ) && is_array( $product['product_variant_id'] ) ) {
				$variant_id = (int) $product['product_variant_id'][0];
			}
			elseif ( isset( $product['product_variant_ids'][0] ) ) {
				$variant_id = (int) $product['product_variant_ids'][0];
			} else {
				$variants = $api->search_read( 'product.product', array( array( 'product_tmpl_id', '=', (int) $odoo_id ) ), array( 'id' ), 1 );
				if ( ! empty( $variants[0]['id'] ) ) {
					$variant_id = (int) $variants[0]['id'];
				}
			}
			if ( $variant_id > 0 ) {
				$wc_product->update_meta_data( '_wkodooconn_odoo_variant_id', $variant_id );
			}

			do_action( 'wkodooconn_before_save_imported_product', $wc_product, $product );
			$wc_product->save();

			$saved_id = $wc_product->get_id();

			do_action( 'wkodooconn_after_queue_product_imported', $saved_id, $odoo_id, $product );
			Wkodooconn_Helper::log( sprintf( /* translators: Numbered placeholders are record IDs in the order named in the message. */ __( 'Successfully imported Odoo product #%1$s into WooCommerce product #%2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $odoo_id, $saved_id ) );

			return false;
		}

		/**
		 * Complete execution callback when batch finishes.
		 *
		 * @return void
		 */
		protected function complete() {
			Wkodooconn_Helper::log( __( 'Product bulk import batch completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			do_action( 'wkodooconn_product_import_queue_complete' );

			parent::complete();
		}
	}
}
