<?php
/**
 * Orders helper class.
 * Prepares and formats WooCommerce order data for Odoo ERP synchronization.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Helper\Orders;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Orders_Helper' ) ) {

	/**
	 * Class Wkodooconn_Orders_Helper
	 */
	class Wkodooconn_Orders_Helper {
		/** Apply table metadata filters consistently with HPOS and legacy order storage. */
		public static function query_orders( $args ) {
			if ( empty( $args['meta_query'] ) || ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) ) {
				return wc_get_orders( $args );
			}
			$args['wkodooconn_table_meta_query'] = $args['meta_query'];
			unset( $args['meta_query'] );
			$filter = static function ( $query, $vars ) {
				if ( isset( $vars['wkodooconn_table_meta_query'] ) ) {
					$query['meta_query'][] = $vars['wkodooconn_table_meta_query'];
				}
				return $query;
			};
			add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $filter, 10, 2 );
			try {
				return wc_get_orders( $args );
			} finally {
				remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $filter, 10 );
			}
		}


		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Orders_Helper|null
		 */
		protected static $instance = null;

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Orders_Helper
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/** Cache available pricelists for the configured Odoo account.
		 * @return array Pricelists or an empty list when unavailable.
		 */
		public static function pricelists() {
			$helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
			if ( ! $helper->is_configured() ) {
				return array();
			}
			$key = 'wkodooconn_pricelists_' . md5( wp_json_encode( array_intersect_key( $helper->get_settings(), array_flip( array( 'odoo_url', 'odoo_db', 'odoo_username' ) ) ) ) );
			$items = get_transient( $key );
			if ( false === $items ) {
				$items = \WKODOOCONN\Api\Wkodooconn_Api::get_instance()->search_read( 'product.pricelist', array(), array( 'id', 'name', 'currency_id' ), 500 );
				if ( is_wp_error( $items ) || ! is_array( $items ) ) {
					return array();
				}
				set_transient( $key, $items, 10 * MINUTE_IN_SECONDS );
			}
			return $items;
		}

		/**
		 * Prepare WooCommerce order into Odoo sale.order payload.
		 *
		 * @param \WC_Order|int $order           WooCommerce order instance or ID.
		 * @param int           $odoo_partner_id Odoo partner ID for customer.
		 * @return array
		 */
		public function prepare_order_data( $order, $odoo_partner_id = 0 ) {
			if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( $order );
			}

			if ( ! $order instanceof \WC_Order ) {
				return array();
			}

			$order_date = $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : current_time( 'mysql' );

			$data = array(
				'client_order_ref' => '#' . $order->get_order_number(),
				'origin'           => home_url( '/' ) . '#woocommerce-order-' . $order->get_id(),
				'partner_id'       => (int) $odoo_partner_id,
				'date_order'       => $order_date,
				'note'             => sanitize_textarea_field( $order->get_customer_note() ),
			);

			if ( 'yes' !== \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance()->get_setting( 'order_export_notes', 'yes' ) ) {
				unset( $data['note'] );
			}

			$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			$pricelist_id = (int) apply_filters( 'wkodooconn_order_pricelist_id', (int) \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance()->get_setting( 'order_export_pricelist_id', 0 ), $order );
			$domain = array( array( 'currency_id.name', '=', $order->get_currency() ) );
			if ( $pricelist_id ) {
				$domain[] = array( 'id', '=', $pricelist_id );
			}
			$pricelists = $api->search_read( 'product.pricelist', $domain, array( 'id' ), 2 );
			if ( is_wp_error( $pricelists ) || count( $pricelists ) !== 1 ) {
				throw new \RuntimeException( esc_html__( 'Select an Odoo pricelist matching the order currency in Order Settings.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			$data['pricelist_id'] = (int) $pricelists[0]['id'];
			$data['order_line'] = $this->prepare_order_lines( $order );

			$website_id = apply_filters( 'wkodooconn_order_website_id', 1, $order );
			if ( $website_id > 0 ) {
				$data['website_id'] = (int) $website_id;
			}

			return apply_filters( 'wkodooconn_prepare_order_data', $data, $order, $odoo_partner_id );
		}

		/**
		 * Build Odoo sale.order.line command tuples from order items.
		 *
		 * @param \WC_Order $order WooCommerce order instance.
		 * @return array Odoo command tuples array (0, 0, array(...)).
		 */
		public function prepare_order_lines( $order ) {
			$lines = array();
			$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			$fields = $api->execute_kw( 'sale.order.line', 'fields_get', array(), array( 'attributes' => array( 'type' ) ) );
			if ( is_wp_error( $fields ) ) {
				throw new \RuntimeException( esc_html( $fields->get_error_message() ) );
			}
			$tax_field = isset( $fields['tax_ids'] ) ? 'tax_ids' : 'tax_id';
			$unit_field = isset( $fields['product_uom_id'] ) ? 'product_uom_id' : 'product_uom';

			foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item_id => $item ) {
				$is_product = $item instanceof \WC_Order_Item_Product;

				$line_data = array(
					'name'            => sanitize_text_field( $item->get_name() ),
					'product_uom_qty' => $is_product ? (float) $item->get_quantity() : 1,
					'price_unit'      => $is_product ? (float) $order->get_item_total( $item, false, false ) : (float) $item->get_total(),
					$tax_field        => array( array( 6, 0, $this->resolve_taxes( $item ) ) ),
				);

				// Resolve Odoo product variant ID if WooCommerce product is mapped.
				$product = $is_product ? $item->get_product() : null;
				if ( $product instanceof \WC_Product ) {
					$variant_id = (int) $product->get_meta( '_wkodooconn_odoo_variant_id', true );

					if ( ! $variant_id ) {
						$tmpl_id = (int) $product->get_meta( '_wkodooconn_odoo_product_id', true );
						if ( $tmpl_id > 0 ) {
							$api      = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
							$variants = $api->search_read( 'product.product', array( array( 'product_tmpl_id', '=', $tmpl_id ) ), array( 'id' ), 1 );
							if ( ! is_wp_error( $variants ) && ! empty( $variants[0]['id'] ) ) {
								$variant_id = (int) $variants[0]['id'];
								$product->update_meta_data( '_wkodooconn_odoo_variant_id', $variant_id );
								$product->save();
							}
						}
					}

					if ( $variant_id > 0 ) {
						$line_data['product_id'] = $variant_id;
					}
				}

				if ( ! $is_product ) {
					$line_data['product_id'] = $this->service_product( $item instanceof \WC_Order_Item_Shipping ? 'shipping' : 'fee' );
				}
				if ( empty( $line_data['product_id'] ) ) {
					throw new \RuntimeException( esc_html__( 'Export or map every order product before exporting the order.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				$remote_product = $api->read( 'product.product', array( $line_data['product_id'] ), array( 'uom_id' ) );
				if ( is_wp_error( $remote_product ) || empty( $remote_product[0]['uom_id'][0] ) ) {
					throw new \RuntimeException( esc_html__( 'The mapped Odoo product has no available unit of measure.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				$line_data[ $unit_field ] = (int) $remote_product[0]['uom_id'][0];
				if ( ! $is_product && $item instanceof \WC_Order_Item_Shipping && isset( $fields['is_delivery'] ) ) {
					$line_data['is_delivery'] = true;
				}

				$line_data = apply_filters( 'wkodooconn_prepare_order_line_item', $line_data, $item, $order );

				// (0, 0, $values) creates a new record in Odoo one2many relations.
				$lines[] = array( 0, 0, $line_data );
			}

			return apply_filters( 'wkodooconn_prepare_order_lines', $lines, $order );
		}

		/** Reuse service products for shipping/fees; Odoo requires accountable products.
		 * @param string $kind Shipping or fee.
		 * @return int Product variant ID.
		 */
		private function service_product( $kind ) {
			$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			$lock = new \WKODOOCONN\Helper\Sync\Wkodooconn_Execution_Lock( 'service-product-' . $kind );
			if ( ! $lock->acquire() ) {
				throw new \RuntimeException( esc_html__( 'Order service products are being prepared. Retry shortly.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			try {
				$code = 'WKODOOCONN-' . strtoupper( $kind );
				$matches = $api->search_read( 'product.product', array( array( 'default_code', '=', $code ) ), array( 'id', 'type' ), 2 );
				if ( is_wp_error( $matches ) || count( $matches ) > 1 || ( $matches && 'service' !== $matches[0]['type'] ) ) {
					throw new \RuntimeException( esc_html__( 'The Odoo shipping or fee service product is ambiguous or invalid.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( $matches ) {
					return (int) $matches[0]['id'];
				}
				$id = $api->create_record( 'product.product', array( 'name' => 'shipping' === $kind ? __( 'WooCommerce Shipping', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'WooCommerce Fees', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'default_code' => $code, 'type' => 'service', 'sale_ok' => true ) );
				if ( is_wp_error( $id ) || ! $id ) {
					throw new \RuntimeException( esc_html( is_wp_error( $id ) ? $id->get_error_message() : __( 'The Odoo service product could not be created.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				}
				return (int) $id;
			} finally {
				$lock->release();
			}
		}

		/** Resolve exact exclusive tax rates; ambiguous taxes must not change order totals.
		 * @param object $item WooCommerce order item.
		 * @return array Odoo tax IDs.
		 */
		private function resolve_taxes( $item ) {
			$ids = array();
			$taxes = $item->get_taxes();
			foreach ( $taxes['total'] ?? array() as $rate_id => $amount ) {
				if ( ! (float) $amount ) {
					continue;
				}
				$rate = \WC_Tax::_get_tax_rate( $rate_id );
				if ( ! $rate || ! empty( $rate['tax_rate_compound'] ) ) {
					throw new \RuntimeException( esc_html( __( 'Compound or missing tax rates require manual reconciliation before export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				}
				$matches = \WKODOOCONN\Api\Wkodooconn_Api::get_instance()->search_read( 'account.tax', array( array( 'type_tax_use', '=', 'sale' ), array( 'amount_type', '=', 'percent' ), array( 'amount', '=', (float) $rate['tax_rate'] ), array( 'price_include', '=', false ) ), array( 'id' ), 2 );
				if ( is_wp_error( $matches ) || count( $matches ) !== 1 ) {
					throw new \RuntimeException( esc_html( __( 'Configure one matching exclusive Odoo sales tax before exporting this order.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				}
				$ids[] = (int) $matches[0]['id'];
			}
			return $ids;
		}

		/**
		 * Map WooCommerce order status to Odoo sale.order state.
		 *
		 * @param string $wc_status WooCommerce order status (without 'wc-' prefix).
		 * @return string Odoo status ('draft', 'sent', 'sale', 'done', 'cancel').
		 */
		public function map_order_status( $wc_status ) {
			$wc_status = str_replace( 'wc-', '', $wc_status );

			$default_map = array(
				'pending'    => 'draft',
				'processing' => 'sale',
				'on-hold'    => 'draft',
				'completed'  => 'done',
				'cancelled'  => 'cancel',
				'refunded'   => 'cancel',
				'failed'     => 'cancel',
			);

			$saved_map = get_option( 'wkodooconn_order_status_mapping', array() );
			if ( is_array( $saved_map ) && ! empty( $saved_map ) ) {
				$default_map = wp_parse_args( $saved_map, $default_map );
			}

			$status_map = apply_filters( 'wkodooconn_order_status_mapping', $default_map );

			return $status_map[ $wc_status ] ?? 'draft';
		}

		/**
		 * Map Odoo Sale Order state to WooCommerce order status (bi-directional reverse lookup).
		 *
		 * @param string $odoo_state Odoo sale order state ('draft', 'sent', 'sale', 'done', 'cancel').
		 * @return string WooCommerce order status.
		 */
		public function map_odoo_state_to_wc_status( $odoo_state ) {
			$odoo_state  = sanitize_key( $odoo_state );
			$default_map = array(
				'pending'    => 'draft',
				'processing' => 'sale',
				'on-hold'    => 'draft',
				'completed'  => 'done',
				'cancelled'  => 'cancel',
				'refunded'   => 'cancel',
				'failed'     => 'cancel',
			);

			$saved_map = get_option( 'wkodooconn_order_status_mapping', array() );
			if ( is_array( $saved_map ) && ! empty( $saved_map ) ) {
				$status_map = wp_parse_args( $saved_map, $default_map );
			} else {
				$status_map = $default_map;
			}

			$status_map = apply_filters( 'wkodooconn_order_status_mapping', $status_map );

			// Preference priority when resolving Odoo state back to WooCommerce status.
			$priority = array( 'completed', 'processing', 'pending', 'on-hold', 'cancelled', 'refunded', 'failed' );
			$wc_status = null;
			foreach ( $priority as $status_key ) {
				if ( isset( $status_map[ $status_key ] ) && $status_map[ $status_key ] === $odoo_state ) {
					$wc_status = $status_key;
					break;
				}
			}

			if ( ! $wc_status ) {
				$matched = array_search( $odoo_state, $status_map, true );
				if ( false !== $matched ) {
					$wc_status = $matched;
				}
			}

			if ( ! $wc_status ) {
				$helper    = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
				$wc_status = $helper->get_setting( 'order_import_default_status', 'processing' );
			}

			return apply_filters( 'wkodooconn_mapped_wc_order_status', $wc_status, $odoo_state, $status_map );
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Helper\Orders\Wkodooconn_Order_Helper' ) ) {
		class_alias( Wkodooconn_Orders_Helper::class, 'WKODOOCONN\Helper\Orders\Wkodooconn_Order_Helper' );
	}
}
