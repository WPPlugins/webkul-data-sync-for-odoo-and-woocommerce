<?php
/** Order Importer feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Orders;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Order_Importer {
	/** @var \WP_Error|null Last creation eligibility error. */
	private $creation_error;

	/** Return an actionable reason when an extension prevents materialization. */
	public function get_creation_error() {
		return $this->creation_error;
	}


	/**
	 * Helper: Create/update WooCommerce Order from staging row.
	 *
	 * @param array $row Staging row from wp_wkodooconn_imported_orders.
	 * @param bool  $is_update Reference parameter set to true if an existing order was updated.
	 * @return int Created/Updated WooCommerce order ID.
	 */
	public function create( $row, &$is_update = false ) {
		$row = (array) $row;
		$this->creation_error = apply_filters( 'wkodooconn_order_creation_error', null, $row );
		if ( is_wp_error( $this->creation_error ) ) {
			$is_update = false;
			Wkodooconn_Monitor::record( 'order', 'create_wc', $row['id'] ?? 0, 'skipped', $this->creation_error->get_error_message(), array( 'odoo_id' => (int) ( $row['odoo_id'] ?? 0 ), 'staging_id' => (int) ( $row['id'] ?? 0 ) ) );
			return 0;
		}
		do_action( 'wkodooconn_before_materialize_order' );
		try {
			$id = $this->save( $row, $is_update );
			$error = '';
		} catch ( \Throwable $exception ) {
			$id = 0;
			$error = $exception->getMessage();
			$this->creation_error = new \WP_Error( 'order_import_failed', $error );
		} finally {
			do_action( 'wkodooconn_after_materialize_order' );
		}
		Wkodooconn_Monitor::record( 'order', 'create_wc', $id ?: ( $row['id'] ?? 0 ), $id ? 'success' : 'failed', $id ? sprintf( $is_update ? /* translators: %d: WooCommerce record ID. */ __( 'Order updated in WooCommerce (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ) : /* translators: %d: WooCommerce record ID. */ __( 'Order created in WooCommerce (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ), $id ) : ( $error ?: __( 'Failed to save order in WooCommerce.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array( 'wc_id' => (int) $id, 'odoo_id' => (int) ( $row['odoo_id'] ?? 0 ), 'staging_id' => (int) ( $row['id'] ?? 0 ) ) );
		return $id;
	}

	/** Save a staged order; callers use the monitored wrapper. */
	protected function save( $row, &$is_update = false ) {
		global $wpdb;
		$row       = (array) $row;
		$table     = $wpdb->prefix . 'wkodooconn_imported_orders';
		$odoo_id   = (int) $row['odoo_id'];
		$is_update = false;

		$raw = ( new Wkodooconn_Order_Import_Data( \WKODOOCONN\Api\Wkodooconn_Api::get_instance() ) )->fetch( $odoo_id );
		if ( (int) ( $raw['id'] ?? 0 ) !== $odoo_id ) {
			throw new \RuntimeException( esc_html__( 'Odoo returned a different order than requested.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$lock = new \WKODOOCONN\Helper\Sync\Wkodooconn_Execution_Lock( 'order-import-' . $odoo_id );
		if ( ! $lock->acquire() ) {
			throw new \RuntimeException( esc_html( esc_html__( 'This order is already being imported.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		wc_transaction_query( 'start' );
		try {
			$wc_order = null;
			if ( ! empty( $row['update_only'] ) ) {
				$target = wc_get_order( (int) ( $row['wc_order_id'] ?? 0 ) );
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
				$matches = wc_get_orders( array( 'meta_key' => '_wkodooconn_odoo_order_id', 'meta_value' => $odoo_id, 'return' => 'ids', 'limit' => 2 ) );
				if ( ! $target || 'shop_order' !== $target->get_type() || (int) $target->get_meta( '_wkodooconn_odoo_order_id', true ) !== $odoo_id || count( $matches ) !== 1 || (int) $matches[0] !== $target->get_id() ) {
					throw new \RuntimeException( __( 'The order mapping changed or is duplicated. Resolve its mapping before updating.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
			}
			if ( ! empty( $row['wc_order_id'] ) && (int) $row['wc_order_id'] > 0 && function_exists( 'wc_get_order' ) ) {
				$found = wc_get_order( (int) $row['wc_order_id'] );
				if ( $found ) {
					$wc_order  = $found;
					$is_update = true;
				}
			}

			if ( ! $wc_order ) {
				$existing = wc_get_orders(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
					'meta_key'   => '_wkodooconn_odoo_order_id',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
					'meta_value' => $odoo_id,
					'limit'      => 1,
				)
				);

				if ( ! empty( $existing ) ) {
					$wc_order  = $existing[0];
					$is_update = true;
				}
			}

			if ( ! $wc_order ) {
				$wc_order  = new \WC_Order();
				$is_update = false;
				if ( is_wp_error( $wc_order ) ) {
					return 0;
				}
			}



			// Map customer if partner_id exists
			if ( ! empty( $raw['partner_id'][0] ) ) {
				$partner_id = (int) $raw['partner_id'][0];
				$users = get_users(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
					'meta_key'   => '_wkodooconn_odoo_partner_id',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
					'meta_value' => $partner_id,
					'number'     => 1,
				)
				);
				if ( ! empty( $users ) ) {
					$wc_order->set_customer_id( $users[0]->ID );
				}
			}

			$wc_order->set_currency( $raw['currency'] );
			$wc_order->set_address( $raw['billing'], 'billing' );
			$wc_order->set_address( $raw['shipping'], 'shipping' );
			$wc_order->set_customer_note( wp_strip_all_tags( $raw['note'] ?: '' ) );
			$wc_order->set_date_created( strtotime( $raw['date_order'] . ' UTC' ) );
			$existing_items = array();
			foreach ( $wc_order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item_id => $item ) {
				$source_id = (int) $item->get_meta( '_wkodooconn_odoo_line_id', true );
				if ( ! $source_id ) {
					// Older exports did not persist line mappings. Match only an unambiguous identity.
					$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
					$variant = $product ? (int) $product->get_meta( '_wkodooconn_odoo_variant_id', true ) : 0;
					$matches = array_filter( $raw['lines'], static function ( $line ) use ( $item, $variant, $existing_items ) {
						if ( isset( $existing_items[ $line['id'] ] ) || sanitize_text_field( $item->get_name() ) !== sanitize_text_field( $line['name'] ) ) {
							return false;
						}
						if ( 'shipping' === $item->get_type() ) {
							return ! empty( $line['is_delivery'] );
						}
						if ( 'fee' === $item->get_type() ) {
							return ! empty( $line['is_fee'] );
						}
						$remote_variant = is_array( $line['product_id'] ) ? (int) $line['product_id'][0] : (int) $line['product_id'];
						return $variant && $variant === $remote_variant && empty( $line['is_delivery'] ) && empty( $line['is_fee'] );
					} );
					if ( count( $matches ) === 1 ) {
						$match = reset( $matches );
						$source_id = (int) $match['id'];
						$item->update_meta_data( '_wkodooconn_odoo_line_id', $source_id );
					}
				}
				if ( ! $source_id ) {
					throw new \RuntimeException( esc_html( __( 'This order contains locally managed lines. Reconcile them before importing.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				}
				if ( isset( $existing_items[ $source_id ] ) ) {
					throw new \RuntimeException( esc_html__( 'Multiple WooCommerce lines share an Odoo mapping. Reconcile them before importing.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				$existing_items[ $source_id ] = $item;
			}
			foreach ( $raw['lines'] as $line ) {
				$source_id = (int) $line['id'];
				$shipping = ! empty( $line['is_delivery'] );
				$fee = ! empty( $line['is_fee'] );
				$item_type = $shipping ? 'shipping' : ( $fee ? 'fee' : 'line_item' );
				$item = $existing_items[ $source_id ] ?? null;
				if ( $item && $item->get_type() !== $item_type ) {
					$wc_order->remove_item( $item->get_id() );
					$item = null;
				}
				$item = $item ?: ( $shipping ? new \WC_Order_Item_Shipping() : ( $fee ? new \WC_Order_Item_Fee() : new \WC_Order_Item_Product() ) );
				unset( $existing_items[ $source_id ] );
				$item->set_name( $line['name'] );
				$item->set_total( $line['price_subtotal'] );
				if ( $fee ) {
					$item->set_amount( $line['price_subtotal'] );
					$item->set_tax_status( $line['taxes'] ? 'taxable' : 'none' );
					$item->set_taxes( array( 'total' => $line['taxes'] ) );
				}
				elseif ( ! $shipping ) {
					$item->set_quantity( $line['product_uom_qty'] );
					$discount = (float) $line['discount'];
					$subtotal = $discount < 100 ? (float) $line['price_subtotal'] / ( 1 - $discount / 100 ) : (float) $line['price_unit'] * (float) $line['product_uom_qty'];
					$item->set_subtotal( $subtotal );
					$variant_id = is_array( $line['product_id'] ) ? (int) $line['product_id'][0] : (int) $line['product_id'];
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
					$product_ids = $variant_id ? get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'post_status' => 'any', 'posts_per_page' => 2, 'fields' => 'ids', 'meta_key' => '_wkodooconn_odoo_variant_id', 'meta_value' => $variant_id ) ) : array();
					$products = array_filter( array_map( 'wc_get_product', $product_ids ) );
					if ( count( $products ) === 1 ) {
						$item->set_product( $products[0] );
					}
					$subtotal_taxes = array();
					foreach ( $line['taxes'] as $rate_id => $amount ) {
						$subtotal_taxes[ $rate_id ] = $discount < 100 ? $amount / ( 1 - $discount / 100 ) : 0;
					}
					$item->set_taxes( array( 'total' => $line['taxes'], 'subtotal' => $subtotal_taxes ) );
				} else {
					$item->set_method_id( 'odoo' );
					$item->set_taxes( array( 'total' => $line['taxes'] ) );
				}
				$item->update_meta_data( '_wkodooconn_odoo_line_id', $source_id );
				$wc_order->add_item( $item );
			}
			foreach ( $existing_items as $item ) {
				$wc_order->remove_item( $item->get_id() );
			}
			$wc_order->update_taxes();
			$wc_order->calculate_totals( false );
			$wc_order->set_total( $raw['amount_total'] );

			// Map status bi-directionally using order status mapping.
			$orders_helper = new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Helper();
			$wc_status     = $orders_helper->map_odoo_state_to_wc_status( $raw['state'] ?? 'draft' );
			$wc_order->set_status( $wc_status );

			$wc_order->update_meta_data( '_wkodooconn_odoo_order_id', $odoo_id );
			if ( ! $is_update ) {
				$wc_order->update_meta_data( '_wkodooconn_created_from', 'odoo' );
			}
			$wc_id = $wc_order->save();

			if ( $wc_id && ! empty( $row['id'] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
				$wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
			}

			wc_transaction_query( 'commit' );
			return $wc_id;
		} catch ( \Throwable $error ) {
			wc_transaction_query( 'rollback' );
			throw $error;
		} finally {
			$lock->release();
		}
	}
}
