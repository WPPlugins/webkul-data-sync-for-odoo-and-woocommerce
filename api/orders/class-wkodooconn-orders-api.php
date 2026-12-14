<?php
/**
 * Orders Odoo API operations handler.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Api\Orders;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;

if ( ! class_exists( 'Wkodooconn_Orders_Api' ) ) {

	/**
	 * Class Wkodooconn_Orders_Api
	 */
	class Wkodooconn_Orders_Api {

		/**
		 * Main API instance.
		 *
		 * @var Wkodooconn_Api
		 */
		protected $api;

		/**
		 * Default Odoo model for sale orders.
		 *
		 * @var string
		 */
		protected $model = 'sale.order';

		/**
		 * Constructor.
		 *
		 * @param Wkodooconn_Api|null $api Main API instance.
		 */
		public function __construct( $api = null ) {
			$this->api   = $api instanceof Wkodooconn_Api ? $api : Wkodooconn_Api::get_instance();
			$this->model = apply_filters( 'wkodooconn_api_order_model', $this->model );
		}

		/**
		 * Check permissions on sale order model.
		 *
		 * @param string $operation 'read', 'write', 'create', or 'unlink'.
		 * @return bool
		 */
		public function has_permission( $operation = 'read' ) {
			return $this->api->has_permission( $this->model, $operation );
		}

		/**
		 * Get a single order by Odoo ID.
		 *
		 * @param int   $odoo_id Sale Order ID in Odoo.
		 * @param array $fields  Fields to fetch.
		 * @return array|\WP_Error
		 */
		public function get_order( $odoo_id, $fields = array() ) {
			$fields = apply_filters(
				'wkodooconn_api_order_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'partner_id', 'state', 'amount_total', 'order_line', 'date_order', 'website_id' )
			);

			$result = $this->api->read( $this->model, array( (int) $odoo_id ), $fields );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return ! empty( $result[0] ) ? $result[0] : null;
		}

		/**
		 * Search and fetch orders from Odoo.
		 *
		 * @param array  $domain Filter domain.
		 * @param array  $fields Fields to return.
		 * @param int    $limit  Maximum records.
		 * @param int    $offset Offset.
		 * @param string $order  Order string.
		 * @return array|\WP_Error
		 */
		public function search_orders( $domain = array(), $fields = array(), $limit = 50, $offset = 0, $order = 'id desc' ) {
			$domain = apply_filters( 'wkodooconn_api_search_orders_domain', $domain );
			$fields = apply_filters(
				'wkodooconn_api_order_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'partner_id', 'state', 'amount_total', 'date_order' )
			);

			return $this->api->search_read( $this->model, $domain, $fields, $limit, $offset, $order );
		}

		/**
		 * Retrieve list of orders from Odoo (convenience wrapper).
		 *
		 * @param array $fields Fields to return.
		 * @param int   $limit  Maximum records.
		 * @param int   $offset Offset.
		 * @return array|\WP_Error
		 */
		public function get_orders( $fields = array(), $limit = 50, $offset = 0 ) {
			return $this->search_orders( array(), $fields, $limit, $offset );
		}

		/**
		 * Create a new Sale Order in Odoo.
		 *
		 * @param array $data Order payload including partner_id and order_line commands.
		 * @return int|\WP_Error Created Odoo Order ID.
		 */
		public function create_order( $data ) {
			$data = apply_filters( 'wkodooconn_api_create_order_data', $data );
			do_action( 'wkodooconn_api_before_create_order', $data );

			$lock = new \WKODOOCONN\Helper\Sync\Wkodooconn_Execution_Lock( 'order-create-' . ( $data['origin'] ?? '' ) );
			if ( ! $lock->acquire() ) {
				return new \WP_Error( 'order_busy', __( 'This order is already being exported.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			try {
				$existing = empty( $data['origin'] ) ? array() : $this->api->search_read( $this->model, array( array( 'origin', '=', $data['origin'] ) ), array( 'id' ), 2 );
				if ( is_wp_error( $existing ) ) {
					return $existing;
				}
				if ( count( $existing ) > 1 ) {
					return new \WP_Error( 'duplicate_order', __( 'Multiple Odoo orders use this source reference. Reconcile them before retrying.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( $existing ) {
					$result = $this->update_order( (int) $existing[0]['id'], $data );
					if ( is_wp_error( $result ) || ! $result ) {
						return $result;
					}
					$result = (int) $existing[0]['id'];
				} else {
					$result = $this->api->create_record( $this->model, $data );
				}
			} finally {
				$lock->release();
			}

			do_action( 'wkodooconn_api_after_create_order', $result, $data );
			return $result;
		}

		/**
		 * Update an existing order status or fields in Odoo.
		 *
		 * @param int   $odoo_id Odoo Sale Order ID.
		 * @param array $data    Updated fields.
		 * @return bool|\WP_Error
		 */
		public function update_order( $odoo_id, $data ) {
			$lock = new \WKODOOCONN\Helper\Sync\Wkodooconn_Execution_Lock( 'order-update-' . (int) $odoo_id );
			if ( ! $lock->acquire() ) {
				return new \WP_Error( 'order_busy', __( 'This order is already being updated.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			try {
				return $this->update_locked_order( $odoo_id, $data );
			}
			finally {
				$lock->release();
			}
		}

		/** Update under a shared lock.
		 * @param int $odoo_id Order ID.
		 * @param array $data Payload.
		 * @return bool|\WP_Error Outcome.
		 */
		private function update_locked_order( $odoo_id, $data ) {
			$data = apply_filters( 'wkodooconn_api_update_order_data', $data, $odoo_id );
			if ( isset( $data['order_line'] ) ) {
				$commands = $this->reconcile_lines( $odoo_id, $data['order_line'], $data['origin'] ?? '' );
				if ( is_wp_error( $commands ) ) {
					return $commands;
				}
				$data['order_line'] = $commands;
			}
			do_action( 'wkodooconn_api_before_update_order', $odoo_id, $data );

			$result = $this->api->write_record( $this->model, (int) $odoo_id, $data );

			do_action( 'wkodooconn_api_after_update_order', $result, $odoo_id, $data );
			return $result;
		}

		/**
		 * Update existing line identities instead of appending them on every export.
		 * Refuse ambiguous matches and removals on confirmed orders before writing.
		 *
		 * @param int   $odoo_id Order ID.
		 * @param array $commands Desired line commands.
		 * @param string $origin Stable source reference for owned-line removal.
		 * @return array|\WP_Error Reconciled commands.
		 */
		protected function reconcile_lines( $odoo_id, $commands, $origin = '' ) {
			$order = $this->get_order( $odoo_id, array( 'id', 'state', 'order_line', 'origin' ) );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			if ( empty( $order ) ) {
				return new \WP_Error( 'missing_order', __( 'The mapped Odoo order no longer exists.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			$existing = empty( $order['order_line'] ) ? array() : $this->api->read( 'sale.order.line', $order['order_line'], array( 'id', 'product_id', 'name', 'display_type' ) );
			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
			$result = array();
			foreach ( $commands as $command_index => $command ) {
				if ( 0 !== (int) $command[0] ) {
					return new \WP_Error( 'unsupported_line_command', __( 'Order export requires complete line values.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				$values = $command[2];
				$matches = array();
				foreach ( $existing as $key => $line ) {
					$product_id = is_array( $line['product_id'] ) ? (int) $line['product_id'][0] : (int) $line['product_id'];
					if ( empty( $line['display_type'] ) && $product_id === (int) ( $values['product_id'] ?? 0 ) && $line['name'] === $values['name'] ) {
						$matches[] = $key;
					}
				}
				$expected_matches = 0;
				foreach ( array_slice( $commands, $command_index ) as $remaining_command ) {
					$remaining_values = $remaining_command[2];
					if ( (int) ( $remaining_values['product_id'] ?? 0 ) === (int) ( $values['product_id'] ?? 0 ) && $remaining_values['name'] === $values['name'] ) {
						++$expected_matches;
					}
				}
				if ( count( $matches ) > $expected_matches ) {
					return new \WP_Error( 'ambiguous_order_lines', __( 'Duplicate Odoo lines require manual reconciliation before exporting this order.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( $matches ) {
					$key = $matches[0];
					$result[] = array( 1, (int) $existing[ $key ]['id'], $values );
					unset( $existing[ $key ] );
				} else {
					$result[] = $command;
				}
			}
			foreach ( $existing as $line ) {
				if ( ! empty( $line['display_type'] ) ) {
					continue;
				}
				if ( ! $origin || $origin !== ( $order['origin'] ?? '' ) ) {
					return new \WP_Error( 'unowned_order_lines', __( 'This Odoo order has additional lines that are not owned by this store. Reconcile them before exporting.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				// Never remove a line that may have deliveries or invoices attached.
				if ( ! in_array( $order['state'], array( 'draft', 'sent' ), true ) ) {
					return new \WP_Error( 'confirmed_order_lines', __( 'Reconcile removed or renamed lines in Odoo before updating a confirmed order.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				$result[] = array( 2, (int) $line['id'], 0 );
			}
			return $result;
		}

		/**
		 * Confirm a quotation into a confirmed sale order in Odoo.
		 *
		 * @param int $odoo_id Odoo Sale Order ID.
		 * @return mixed|\WP_Error
		 */
		public function confirm_order( $odoo_id ) {
			do_action( 'wkodooconn_api_before_confirm_order', $odoo_id );

			$result = $this->api->execute_kw( $this->model, 'action_confirm', array( array( (int) $odoo_id ) ) );

			do_action( 'wkodooconn_api_after_confirm_order', $result, $odoo_id );
			return $result;
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Api\Orders\Wkodooconn_Order_Api' ) ) {
		class_alias( Wkodooconn_Orders_Api::class, 'WKODOOCONN\Api\Orders\Wkodooconn_Order_Api' );
	}
}
