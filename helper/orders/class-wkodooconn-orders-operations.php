<?php
/** Orders operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Orders;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Orders_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Trigger Order Import or Export via Action Scheduler.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function sync_orders( array $input = array() ) {
		$direction     = isset( $input['direction'] ) ? sanitize_key( $input['direction'] ) : 'export';
		$queue_manager = Wkodooconn_Helper::get_queue_manager();

		if ( ! $queue_manager ) {
			return $this->failure( array( 'message' => esc_html__( 'Queue manager unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		if ( 'export' === $direction ) {
			$order_ids = function_exists( 'wc_get_orders' ) ? wc_get_orders(
				array(
					'limit'  => -1,
					'return' => 'ids',
				)
			) : array();

			if ( empty( $order_ids ) ) {
				return $this->failure( array( 'message' => esc_html__( 'No WooCommerce orders found to export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			$scheduled = $queue_manager->push_order_export( $order_ids );

			return $this->success(
				array(
					'message'   => sprintf(
						/* translators: 1: Count of orders, 2: Count of batches */
						esc_html__( 'Scheduled background export for %1$d orders across %2$d Action Scheduler batch(es).', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						count( $order_ids ),
						$scheduled
					),
					'count'     => count( $order_ids ),
					'batches'   => $scheduled,
					'direction' => 'export',
				)
			);
		} else {
			// Import from Odoo.
			$api        = Wkodooconn_Api::get_instance();
			$odoo_items = $api->orders()->get_orders( array( 'id', 'name', 'state', 'amount_total', 'partner_id' ), 100 );

			if ( is_wp_error( $odoo_items ) || empty( $odoo_items ) ) {
				return $this->failure(
					array(
						'message' => is_wp_error( $odoo_items ) ? $odoo_items->get_error_message() : esc_html__( 'No orders returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					)
				);
			}

			$scheduled = $queue_manager->push_order_import( $odoo_items );

			return $this->success(
				array(
					'message'   => sprintf(
						/* translators: 1: Count of orders, 2: Count of batches */
						esc_html__( 'Scheduled background import for %1$d Odoo orders across %2$d Action Scheduler batch(es).', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						count( $odoo_items ),
						$scheduled
					),
					'count'     => count( $odoo_items ),
					'batches'   => $scheduled,
					'direction' => 'import',
				)
			);
		}
	}

	/**
	 * Operation: Real-time chunked export of WooCommerce orders to Odoo.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function export_orders_chunk( array $input = array() ) {
		$helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			return $this->failure( array( 'message' => esc_html__( 'Odoo is not configured. Please check Connection tab.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$step      = isset( $input['step'] ) ? (int) $input['step'] : 0;
		$batch_size = 5;
		$order_ids = ! empty( $input['order_ids'] ) && is_array( $input['order_ids'] )
		? array_map( 'intval', $input['order_ids'] )
		: array();

		if ( empty( $order_ids ) ) {
			$total = isset( $input['total'] ) ? (int) $input['total'] : 0;
			if ( 0 === $total || 0 === $step ) {
				$total = (int) count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids' ) ) );
			}
			$offset    = $step * $batch_size;
			$chunk_ids = wc_get_orders(
				array(
					'limit'   => $batch_size,
					'offset'  => $offset,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'ids',
				)
			);
		} else {
			$total     = count( $order_ids );
			$offset    = $step * $batch_size;
			$chunk_ids = array_slice( $order_ids, $offset, $batch_size );
		}

		if ( 0 === $total || ( empty( $chunk_ids ) && 0 === $step ) ) {
			return $this->success(
				array(
					'step'      => 1,
					'done'      => 0,
					'total'     => 0,
					'percent'   => 100,
					'completed' => true,
					'order_ids' => array(),
					'results'   => array(),
					'message'   => esc_html__( 'No orders found to export.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		$results      = array();
		$api          = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
		$order_helper = \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Helper::get_instance();
		$cust_helper  = \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Helper::get_instance();
		$sync_engine  = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();

		foreach ( $chunk_ids as $oid ) {
			if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'order', $oid, 'export' ) ) {
				$results[] = array( 'id' => $oid, 'name' => '#' . $oid, 'status' => 'skipped', 'message' => __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				continue;
			}
			$order = wc_get_order( $oid );
			if ( ! $order ) {
				$results[] = array(
					'id'     => $oid,
					'name'   => '#' . $oid,
					'status' => 'failed',
					'error'  => esc_html__( 'Order not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				);
				continue;
			}

			$order_num       = $order->get_order_number();
			$odoo_partner_id = (int) $order->get_customer_id() ? (int) get_user_meta( $order->get_customer_id(), '_wkodooconn_odoo_partner_id', true ) : 0;

			if ( ! $odoo_partner_id ) {
				$cust_payload = $cust_helper->prepare_customer_data_from_order( $order );
				if ( ! empty( $cust_payload['email'] ) ) {
					$existing = $api->customers()->find_by_email( $cust_payload['email'] );
					if ( ! empty( $existing['id'] ) ) {
						$odoo_partner_id = (int) $existing['id'];
					} else {
						$c_res = $api->customers()->create_customer( $cust_payload );
						if ( ! is_wp_error( $c_res ) && $c_res ) {
							$odoo_partner_id = (int) $c_res;
						}
					}
				}
			}

			$payload       = $order_helper->prepare_order_data( $order, $odoo_partner_id );
			$odoo_order_id = (int) $order->get_meta( '_wkodooconn_odoo_order_id', true );

			if ( $odoo_order_id > 0 ) {
				$res = $api->orders()->update_order( $odoo_order_id, $payload );
			} else {
				$res = $api->orders()->create_order( $payload );
				if ( ! is_wp_error( $res ) && $res ) {
					$odoo_order_id = (int) $res;
					$order->update_meta_data( '_wkodooconn_odoo_order_id', $odoo_order_id );
					$order->save();
					do_action( 'wkodooconn_after_order_exported', $oid, $odoo_order_id, $order );
				}
			}

			if ( is_wp_error( $res ) ) {
				$err = $res->get_error_message();
				$results[] = array(
					'id'     => $oid,
					'name'   => '#' . $order_num,
					'status' => 'failed',
					'error'  => $err,
				);
			} else {
				$results[] = array(
					'id'      => $oid,
					'name'    => '#' . $order_num,
					'status'  => 'success',
					'odoo_id' => $odoo_order_id,
				);
			}
		}

		$done      = min( $total, $offset + count( $chunk_ids ) );
		$percent   = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100;
		$completed = $done >= $total || empty( $chunk_ids );

		$this->jobs()->save_active_sync_job(
			array(
				'entity'    => 'orders',
				'mode'      => 'export',
				'subtab'    => 'export',
				'status'    => $completed ? 'completed' : 'running',
				'step'      => $step + 1,
				'done'      => $done,
				'total'     => $total,
				'completed' => $completed,
			)
		);

		foreach ( $results as $result ) {
			Wkodooconn_Monitor::record( 'order', 'export', $result['id'] ?? 0, $result['status'] ?? 'info', $result['error'] ?? $result['message'] ?? ( $result['name'] ?? __( 'Order sync result', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array_intersect_key( $result, array_flip( array( 'id', 'odoo_id', 'wc_id', 'status' ) ) ) );
		}
		return $this->success(
			array(
				'step'      => $step + 1,
				'done'      => $done,
				'total'     => $total,
				'percent'   => $percent,
				'completed' => $completed,
				'order_ids' => $order_ids,
				'results'   => $results,
				'message'   => sprintf( esc_html__( 'Exported %1 of %2 orders...', 'webkul-data-sync-for-odoo-and-woocommerce' ), $done, $total ),
			)
		);
	}

	/**
	 * Operation: Real-time chunked import of Odoo sale orders into staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function import_orders_chunk( array $input = array() ) {
		$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
		if ( ! $api ) {
			return $this->failure( array( 'message' => esc_html__( 'API connection unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$step       = isset( $input['step'] ) ? (int) $input['step'] : 0;
		$batch_size = 5;
		$total      = isset( $input['total'] ) ? (int) $input['total'] : 0;
		$domain     = array();

		if ( 0 === $total || 0 === $step ) {
			$count = $api->execute_kw( 'sale.order', 'search_count', array( $domain ) );
			$total = ! is_wp_error( $count ) ? (int) $count : 0;
		}

		if ( 0 === $total ) {
			return $this->success(
				array(
					'step'            => 1,
					'done'            => 0,
					'total'           => 0,
					'percent'         => 100,
					'completed'       => true,
					'uncreated_count' => 0,
					'results'         => array(),
					'message'         => esc_html__( 'No orders returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		$offset = $step * $batch_size;
		$fields = array( 'id', 'name', 'partner_id', 'amount_total', 'state', 'date_order', 'order_line' );
		$items  = $api->search_read( 'sale.order', $domain, $fields, $batch_size, $offset, 'id desc' );

		if ( is_wp_error( $items ) ) {
			return $this->failure( array( 'message' => $items->get_error_message() ) );
		}

		global $wpdb;
		$table       = $wpdb->prefix . 'wkodooconn_imported_orders';
		$results     = array();
		$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();

		if ( ! empty( $items ) && is_array( $items ) ) {
			foreach ( $items as $item ) {
				$odoo_id      = (int) $item['id'];
				$order_number = sanitize_text_field( $item['name'] ?? '' );
				$cust_name    = is_array( $item['partner_id'] ?? null ) ? sanitize_text_field( $item['partner_id'][1] ?? '' ) : 'Guest';
				$total_amount = isset( $item['amount_total'] ) ? (float) $item['amount_total'] : 0.00;
				$status       = sanitize_text_field( $item['state'] ?? 'draft' );

				$existing_wc = wc_get_orders(
					array(
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
						'meta_key'   => '_wkodooconn_odoo_order_id',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
						'meta_value' => $odoo_id,
						'limit'      => 1,
					)
				);

				if ( ! empty( $existing_wc ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->delete( $table, array( 'odoo_id' => $odoo_id ) );
					$skip_msg = sprintf(
						/* translators: 1: Order number, 2: Odoo ID, 3: WC ID */
						__( 'Skipped order "%1$s" (#%2$d): already mapped to WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$order_number,
						$odoo_id,
						$existing_wc[0]->get_id()
					);
					$results[] = array(
						'id'      => $odoo_id,
						'name'    => $order_number,
						'status'  => 'skipped',
						'message' => html_entity_decode( $skip_msg, ENT_QUOTES, 'UTF-8' ),
						'odoo_id' => $odoo_id,
						'wc_id'   => $existing_wc[0]->get_id(),
					);
					continue;
				}

				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table} WHERE odoo_id = %d", $odoo_id ) );
				if ( $existing ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->update(
						$table,
						array(
							'order_number'  => $order_number,
							'customer_name' => $cust_name,
							'total_amount'  => $total_amount,
							'status'        => $status,
							'wc_order_id'   => 0,
							'raw_data'      => wp_json_encode( $item ),
							'updated_at'    => current_time( 'mysql' ),
						),
						array( 'id' => (int) $existing->id )
					);
					$staging_id = (int) $existing->id;
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->insert(
						$table,
						array(
							'odoo_id'       => $odoo_id,
							'order_number'  => $order_number,
							'customer_name' => $cust_name,
							'total_amount'  => $total_amount,
							'status'        => $status,
							'wc_order_id'   => 0,
							'is_excluded'   => 0,
							'raw_data'      => wp_json_encode( $item ),
							'created_at'    => current_time( 'mysql' ),
							'updated_at'    => current_time( 'mysql' ),
						)
					);
					$staging_id = (int) $wpdb->insert_id;
				}

				$results[] = array(
					'id'      => $staging_id,
					'name'    => $order_number,
					'status'  => 'success',
					'odoo_id' => $odoo_id,
				);
			}
		}

		$done            = min( $total, $offset + ( is_array( $items ) ? count( $items ) : 0 ) );
		$percent         = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100;
		$completed       = $done >= $total || empty( $items );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$uncreated_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );

		$this->jobs()->save_active_sync_job(
			array(
				'entity'    => 'orders',
				'mode'      => 'import',
				'subtab'    => 'import',
				'status'    => $completed ? 'completed' : 'running',
				'step'      => $step + 1,
				'done'      => $done,
				'total'     => $total,
				'completed' => $completed,
			)
		);

		foreach ( $results as $result ) {
			Wkodooconn_Monitor::record( 'order', 'import', $result['id'] ?? 0, $result['status'] ?? 'info', $result['error'] ?? $result['message'] ?? ( $result['name'] ?? __( 'Order sync result', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array_intersect_key( $result, array_flip( array( 'id', 'odoo_id', 'wc_id', 'status' ) ) ) );
		}
		return $this->success(
			array(
				'step'            => $step + 1,
				'done'            => $done,
				'total'           => $total,
				'percent'         => $percent,
				'completed'       => $completed,
				'uncreated_count' => $uncreated_count,
				'results'         => $results,
				'message'         => sprintf(
					/* translators: 1: Count of imported orders, 2: Total count */
					esc_html__( 'Imported %1$d of %2$d orders from Odoo...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$done,
					$total
				),
			)
		);
	}

	/**
	 * Operation: Batch creation of WooCommerce orders from staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function create_wc_orders_batch( array $input = array() ) {
		global $wpdb;
		$table      = $wpdb->prefix . 'wkodooconn_imported_orders';
		$batch_size = 5;

		$create_ids = ! empty( $input['create_ids'] ) && is_array( $input['create_ids'] )
		? array_map( 'intval', $input['create_ids'] )
		: array();

		if ( ! empty( $create_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $create_ids ), '%d' ) );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$rows         = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$placeholders}) AND " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . " LIMIT %d", array_merge( $create_ids, array( $batch_size ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.
				ARRAY_A
			);
		} else {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . " ORDER BY id ASC LIMIT %d", $batch_size ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.
				ARRAY_A
			);
		}

		$results       = array();
		$created_count = 0;
		if ( ! empty( $rows ) && is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$is_update = false;
				$importer = new \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Importer();
				$oid       = $importer->create( $row, $is_update );
				if ( $oid ) {
					++$created_count;
					$results[] = array(
						'id'        => (int) $row['id'],
						'name'      => $row['order_number'],
						'status'    => 'success',
						'is_update' => $is_update,
						'wc_id'     => $oid,
						'odoo_id'   => (int) $row['odoo_id'],
					);
				} else {
					$results[] = array(
						'id'     => (int) $row['id'],
						'name'   => $row['order_number'],
						'status' => is_wp_error( $importer->get_creation_error() ) && 'order_import_failed' !== $importer->get_creation_error()->get_error_code() ? 'skipped' : 'failed',
						'error'  => ( is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to create WooCommerce order.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ),
					);
				}
			}
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . " AND (wc_order_id = 0 OR status != 'created')" );
		$completed = ( 0 === $remaining || empty( $rows ) );

		return $this->success(
			array(
				'created'   => $created_count,
				'remaining' => $remaining,
				'completed' => $completed,
				'results'   => $results,
				'message'   => sprintf( /* translators: %d: Remaining count */ esc_html__( '%d orders remaining to create in WooCommerce...', 'webkul-data-sync-for-odoo-and-woocommerce' ), $remaining ),
			)
		);
	}

	/**
	 * Operation: Create a single WooCommerce order from staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function create_single_wc_order( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid order ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_orders';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		if ( ! $row ) {
			return $this->failure( array( 'message' => esc_html__( 'Imported order not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$is_update = false;
		$importer = new \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Importer();
		$wc_id     = $importer->create( $row, $is_update );
		if ( ! $wc_id ) {
			return $this->failure( array( 'message' => ( is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to create WooCommerce order.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) ) );
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$uncreated = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );

		return $this->success(
			array(
				'wc_id'           => $wc_id,
				'is_update'       => $is_update,
				'row_id'          => $id,
				'uncreated_count' => $uncreated,
				'message'         => $is_update
					? sprintf(
						/* translators: 1: Order ID, 2: Order name */
						esc_html__( 'WooCommerce order #%1$d updated from "%2$s".', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$wc_id,
						$row['order_number']
					)
					: sprintf(
						/* translators: 1: Order ID, 2: Order name */
						esc_html__( 'WooCommerce order #%1$d created from "%2$s".', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$wc_id,
						$row['order_number']
					),
			)
		);
	}

	/**
	 * Operation: Delete an imported staging order record.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_imported_order( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table     = $wpdb->prefix . 'wkodooconn_imported_orders';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies. Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.

		return $this->success(
			array(
				'message'         => esc_html__( 'Imported order staging record deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'uncreated_count' => $remaining,
			)
		);
	}
}
