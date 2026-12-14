<?php
/** Order Sync feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Orders;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;

class Wkodooconn_Order_Sync extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Server-side chunk runner for background order sync (invoked by Action Scheduler).
	 *
	 * @param array $job Active job data.
	 * @return array
	 */
	public function run_order_sync_chunk( &$job ) {
		if ( ! empty( $job['update_orders'] ) ) {
			return ( new Wkodooconn_Order_Update_Worker( $this->jobs() ) )->run_order_sync_chunk( $job );
		}
		$current_db_job = $this->jobs()->get_active_sync_job();
		if ( $current_db_job && in_array( $current_db_job['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
			$job['status'] = $current_db_job['status'];
			return array( 'completed' => false, 'paused' => ( 'paused' === $job['status'] ), 'cancelled' => ( 'cancelled' === $job['status'] ) );
		}

		$mode        = $job['mode'] ?? 'export';
		$step        = (int) ( $job['step'] ?? 0 );
		$batch_size  = 5;
		$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();

		if ( 'export' === $mode ) {
			$order_ids = ! empty( $job['product_ids'] ) ? array_map( 'intval', $job['product_ids'] ) : array();
			if ( empty( $order_ids ) ) {
				$total = (int) ( $job['total'] ?? 0 );
				if ( 0 === $total || 0 === $step ) {
					$total        = (int) count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids' ) ) );
					$job['total'] = $total;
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
				$total        = count( $order_ids );
				$job['total'] = $total;
				$offset       = $step * $batch_size;
				$chunk_ids    = array_slice( $order_ids, $offset, $batch_size );
			}

			if ( empty( $chunk_ids ) || $offset >= $total ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Order export completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'success',
				);
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$api          = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			$order_helper = \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Helper::get_instance();
			$cust_helper  = \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Helper::get_instance();

			foreach ( $chunk_ids as $oid ) {
				if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'order', $oid, 'export' ) ) {
					++$job['skipped'];
					++$job['done'];
					$sync_engine->log_event( 'order', 'export', $oid, 'skipped', __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						/* translators: 1: WooCommerce order ID, 2: Result. */
						'msg' => sprintf( __( 'Order #%1$d: %2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $oid, __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ),
						'type' => 'skipped',
					);
					continue;
				}
				$order = wc_get_order( $oid );
				if ( ! $order ) {
					++$job['failed'];
					++$job['done'];
					$sync_engine->log_event( 'order', 'export', $oid, 'failed', __( 'Order not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						/* translators: 1: WooCommerce order ID, 2: Result. */
						'msg' => sprintf( __( 'Order #%1$d: %2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $oid, __( 'Order not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ),
						'type' => 'failed',
					);
					$job['failed_items'][] = array( 'id' => $oid, 'name' => '#' . $oid, 'error' => __( 'Order not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					continue;
				}

				$was_mapped = (int) $order->get_meta( '_wkodooconn_odoo_order_id', true ) > 0;
				try {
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
						}
					}

				} catch ( \Throwable $exception ) {
					$res = new \WP_Error( 'order_export_failed', $exception->getMessage() );
				}
				if ( ! $res ) {
					$res = new \WP_Error( 'sync_rejected', __( 'Odoo did not accept the export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( is_wp_error( $res ) ) {
					++$job['failed'];
					$err                   = $res->get_error_message();
					$job['failed_items'][] = array( 'id' => $oid, 'name' => '#' . $order->get_order_number(), 'error' => $err );
					$sync_engine->log_event( 'order', 'export', $oid, 'failed', $err );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: 1: Order number, 2: Error */ esc_html__( 'Failed to export order #%1$s: %2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order->get_order_number(), $err ),
						'type' => 'failed',
					);
				} else {
					++$job['synced'];
					$sync_engine->log_event( 'order', 'export', $oid, 'success', sprintf( /* translators: 1: WooCommerce order number, 2: Odoo order ID. */ $was_mapped ? __( 'Updated order #%1$s on Odoo (#%2$d).', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'Created order #%1$s on Odoo (#%2$d).', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order->get_order_number(), $odoo_order_id ) );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: 1: WooCommerce order number, 2: Odoo order ID. */ $was_mapped ? __( 'Updated order #%1$s on Odoo (#%2$d).', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'Created order #%1$s on Odoo (#%2$d).', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order->get_order_number(), $odoo_order_id ),
						'type' => 'success',
					);
				}
				++$job['done'];
			}

			$job['step']   = $step + 1;
			$completed     = ( $job['done'] >= $total || empty( $chunk_ids ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Order export completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'success',
				);
			}

			$check_job = $this->jobs()->get_active_sync_job();
			if ( $check_job && in_array( $check_job['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
				$job['status'] = $check_job['status'];
				$sync_engine->save_active_job( $job );
				return array( 'completed' => false, 'paused' => ( 'paused' === $job['status'] ), 'cancelled' => ( 'cancelled' === $job['status'] ) );
			}

			$sync_engine->save_active_job( $job );
			return array( 'completed' => $completed );
		}
		elseif ( 'import' === $mode ) {
			$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			if ( ! $api ) {
				$job['status'] = 'failed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$total  = (int) ( $job['total'] ?? 0 );
			$domain = array();
			if ( 0 === $total || 0 === $step ) {
				$count        = $api->execute_kw( 'sale.order', 'search_count', array( $domain ) );
				if ( is_wp_error( $count ) ) {
					throw new \RuntimeException( esc_html( $count->get_error_message() ) );
				}
				$total = (int) $count;
				$job['total'] = $total;
			}

			if ( 0 === $total ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'No orders returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'info',
				);
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$offset = $step * $batch_size;
			$fields = array( 'id', 'name', 'partner_id', 'amount_total', 'state', 'date_order', 'order_line' );
			$items  = $api->search_read( 'sale.order', $domain, $fields, $batch_size, $offset, 'id desc' );

			if ( is_wp_error( $items ) ) {
				throw new \RuntimeException( esc_html( $items->get_error_message() ) );
			}
			if ( empty( $items ) || $offset >= $total ) {
				$job['status'] = 'completed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			global $wpdb;
			$table = $wpdb->prefix . 'wkodooconn_imported_orders';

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
					++$job['done'];
					$job['skipped'] = (int) ( $job['skipped'] ?? 0 ) + 1;
					$skip_msg       = sprintf(
						/* translators: 1: Order number, 2: Odoo ID, 3: WC ID */
						__( 'Skipped order "%1$s" (#%2$d): already mapped to WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$order_number,
						$odoo_id,
						$existing_wc[0]->get_id()
					);
					$skip_msg       = html_entity_decode( $skip_msg, ENT_QUOTES, 'UTF-8' );
					$job['logs'][]  = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => $skip_msg,
						'type' => 'skipped',
					);
					$sync_engine->log_event( 'order', 'import', $odoo_id, 'info', $skip_msg );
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
							'raw_data'      => wp_json_encode( $item ),
							'updated_at'    => current_time( 'mysql' ),
						),
						array( 'id' => (int) $existing->id )
					);
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->insert(
						$table,
						array(
							'odoo_id'       => $odoo_id,
							'order_number'  => $order_number,
							'customer_name' => $cust_name,
							'total_amount'  => $total_amount,
							'wc_order_id'   => 0,
							'status'        => $status,
							'is_excluded'   => 0,
							'raw_data'      => wp_json_encode( $item ),
							'created_at'    => current_time( 'mysql' ),
							'updated_at'    => current_time( 'mysql' ),
						)
					);
				}

				++$job['synced'];
				++$job['done'];
				$sync_engine->log_event( 'order', 'import', $odoo_id, 'success', sprintf( /* translators: %s: Order number */ esc_html__( 'Imported order "%s" from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order_number ) );
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => sprintf( /* translators: 1: Order number, 2: Odoo ID */ esc_html__( 'Imported order "%1$s" (#%2$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $order_number, $odoo_id ),
					'type' => 'success',
				);
			}

			$job['step']   = $step + 1;
			$completed     = ( $job['done'] >= $total || empty( $items ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Order import completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'success',
				);
			}

			$check_job = $this->jobs()->get_active_sync_job();
			if ( $check_job && in_array( $check_job['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
				$job['status'] = $check_job['status'];
				$sync_engine->save_active_job( $job );
				return array( 'completed' => false, 'paused' => ( 'paused' === $job['status'] ), 'cancelled' => ( 'cancelled' === $job['status'] ) );
			}

			$sync_engine->save_active_job( $job );
			return array( 'completed' => $completed );
		}
		elseif ( 'create_wc' === $mode ) {
			global $wpdb;
			$table      = $wpdb->prefix . 'wkodooconn_imported_orders';
			$create_ids = ! empty( $job['product_ids'] ) ? array_map( 'intval', $job['product_ids'] ) : array();

			if ( ! empty( $create_ids ) ) {
				$offset          = $step * $batch_size;
				$chunk_ids       = array_slice( $create_ids, $offset, $batch_size );
				if ( empty( $chunk_ids ) ) {
					$job['status'] = 'completed';
					$sync_engine->save_active_job( $job );
					return array( 'completed' => true );
				}
				$id_placeholders = implode( ',', array_fill( 0, count( $chunk_ids ), '%d' ) );
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$rows            = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The IN-list contains one generated %d placeholder per integer ID; the matching IDs are passed to prepare(). Fixed allowlisted predicate and plugin table; variable values use placeholders.
						"SELECT * FROM {$table} WHERE id IN ({$id_placeholders})",
						$chunk_ids
					),
					ARRAY_A
				);
			} else {
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . " ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.
						$batch_size
					),
					ARRAY_A
				);
			}

			if ( empty( $rows ) ) {
				$job['status'] = 'completed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			foreach ( $rows as $row ) {
				$is_update = false;
				$importer  = new \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Importer();
				$oid     = $importer->create( $row, $is_update );
				if ( is_wp_error( $importer->get_creation_error() ) && 'order_import_failed' !== $importer->get_creation_error()->get_error_code() ) {
					++$job['skipped'];
					++$job['done'];
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg' => $row['order_number'] . ' (#' . (int) $row['odoo_id'] . '): ' . $importer->get_creation_error()->get_error_message(),
						'type' => 'skipped',
					);
					continue;
				}
				if ( $oid ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
					++$job['synced'];
					$action_verb = $is_update ? esc_html__( 'Updated', 'webkul-data-sync-for-odoo-and-woocommerce' ) : esc_html__( 'Created', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: 1: Action verb, 2: Order number, 3: WC ID */ esc_html__( '%1$s order "%2$s" in WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $action_verb, $row['order_number'], $oid ),
						'type' => 'success',
					);
				} else {
					++$job['failed'];
					$err = is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to create WooCommerce order.', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$job['failed_items'][] = array( 'id' => (int) $row['id'], 'name' => $row['order_number'], 'error' => $err );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: 1: Order number, 2: Error. */ esc_html__( 'Failed to create order "%1$s": %2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $row['order_number'], $err ),
						'type' => 'failed',
					);
				}
				++$job['done'];
			}

			$job['step']   = $step + 1;
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
			$remaining     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );
			$completed = ! empty( $create_ids )
				? ( $job['done'] >= count( $create_ids ) || empty( $rows ) )
				: ( 0 === $remaining || empty( $rows ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Order creation finished.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'success',
				);
			}

			$check_job = $this->jobs()->get_active_sync_job();
			if ( $check_job && in_array( $check_job['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
				$job['status'] = $check_job['status'];
				$sync_engine->save_active_job( $job );
				return array( 'completed' => false, 'paused' => ( 'paused' === $job['status'] ), 'cancelled' => ( 'cancelled' === $job['status'] ) );
			}

			$sync_engine->save_active_job( $job );
			return array( 'completed' => $completed );
		}

		return array( 'completed' => true );
	}
}
