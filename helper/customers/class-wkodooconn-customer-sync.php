<?php
/** Customer Sync feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Customers;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;

class Wkodooconn_Customer_Sync extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Server-side chunk runner for background customer sync (invoked by Action Scheduler).
	 *
	 * @param array $job Active job data.
	 * @return array
	 */
	public function run_customer_sync_chunk( &$job ) {
		if ( ! empty( $job['update_customers'] ) ) {
			return ( new Wkodooconn_Customer_Update_Worker( $this->jobs() ) )->run_customer_sync_chunk( $job );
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
			$customer_ids = ! empty( $job['product_ids'] ) ? array_map( 'intval', $job['product_ids'] ) : array();
			if ( empty( $customer_ids ) ) {
				$total = (int) ( $job['total'] ?? 0 );
				if ( 0 === $total || 0 === $step ) {
					$total = (int) count( get_users( array( 'role' => 'customer', 'fields' => 'ID' ) ) );
					$job['total'] = $total;
				}
				$offset = $step * $batch_size;
				$chunk_ids = get_users(
					array(
						'role'    => 'customer',
						'fields'  => 'ID',
						'number'  => $batch_size,
						'offset'  => $offset,
						'orderby' => 'ID',
						'order'   => 'ASC',
					)
				);
			} else {
				$total = count( $customer_ids );
				$job['total'] = $total;
				$offset = $step * $batch_size;
				$chunk_ids = array_slice( $customer_ids, $offset, $batch_size );
			}

			if ( empty( $chunk_ids ) || $offset >= $total ) {
				$job['status'] = 'completed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			$cust_helper = \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Helper::get_instance();

			foreach ( $chunk_ids as $uid ) {
				$user = get_user_by( 'id', $uid );
				if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'customer', $uid, 'export' ) ) {
					++$job['skipped'];
					++$job['done'];
					$sync_engine->log_event( 'customer', 'export', $uid, 'skipped', __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					$this->activity( $job, $uid, $user ? $user->display_name : '', 'skipped', __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					continue;
				}
				if ( ! $user ) {
					++$job['failed'];
					++$job['done'];
					$sync_engine->log_event( 'customer', 'export', $uid, 'failed', __( 'Customer not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					$job['failed_items'][] = array( 'id' => $uid, 'name' => '', 'error' => __( 'Customer not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					$this->activity( $job, $uid, '', 'failed', __( 'Customer not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					continue;
				}
				$payload = $cust_helper->prepare_customer_data_from_user( $user );
				$odoo_id = (int) get_user_meta( $uid, '_wkodooconn_odoo_partner_id', true );

				$was_mapped = $odoo_id > 0;
				try {
					if ( $odoo_id > 0 ) {
						$res = $api->customers()->update_customer( $odoo_id, $payload );
					} else {
						$res = $api->customers()->create_customer( $payload );
						if ( ! is_wp_error( $res ) && $res ) {
							update_user_meta( $uid, '_wkodooconn_odoo_partner_id', (int) $res );
						}
					}

				} catch ( \Throwable $error ) {
					$res = new \WP_Error( 'customer_export_failed', $error->getMessage() );
				}
				if ( ! $res ) {
					$res = new \WP_Error( 'sync_rejected', __( 'Odoo did not accept the export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( is_wp_error( $res ) ) {
					++$job['failed'];
					$err = $res->get_error_message();
					$job['failed_items'][] = array( 'id' => $uid, 'name' => $user->display_name, 'error' => $err );
					$sync_engine->log_event( 'customer', 'export', $uid, 'failed', $err );
					$this->activity( $job, $uid, $user->display_name, 'failed', $err );
				} else {
					++$job['synced'];
					$remote_id = $was_mapped ? $odoo_id : (int) $res;
					/* translators: %d: Odoo partner ID. */
					$message = sprintf( $was_mapped ? __( 'Updated on Odoo (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'Created on Odoo (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ), $remote_id );
					$this->activity( $job, $uid, $user->display_name, 'success', $message );
					$sync_engine->log_event( 'customer', 'export', $uid, 'success', sprintf( /* translators: %s: Customer name */ esc_html__( 'Exported customer "%s" to Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ), $user->display_name ) );
				}
				++$job['done'];
			}

			$job['step']   = $step + 1;
			$completed     = ( $job['done'] >= $total || empty( $chunk_ids ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Customer export completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
			$domain = array( array( 'customer_rank', '>', 0 ) );
			if ( 0 === $total || 0 === $step ) {
				$count = $api->execute_kw( 'res.partner', 'search_count', array( $domain ) );
				if ( is_wp_error( $count ) || empty( $count ) ) {
					$domain = array( array( 'is_company', '=', false ) );
					$count  = $api->execute_kw( 'res.partner', 'search_count', array( $domain ) );
				}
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
					'msg'  => esc_html__( 'No customer partners returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'info',
				);
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$offset = $step * $batch_size;
			$fields = array( 'id', 'name', 'email', 'phone', 'street', 'city', 'zip', 'country_id' );
			$items  = $api->search_read( 'res.partner', $domain, $fields, $batch_size, $offset );

			if ( is_wp_error( $items ) ) {
				throw new \RuntimeException( esc_html( $items->get_error_message() ) );
			}
			if ( empty( $items ) || $offset >= $total ) {
				$job['status'] = 'completed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			global $wpdb;
			$table = $wpdb->prefix . 'wkodooconn_imported_customers';

			foreach ( $items as $item ) {
				$odoo_id = (int) $item['id'];
				$name    = sanitize_text_field( $item['name'] ?? '' );
				$email   = sanitize_email( $item['email'] ?? '' );
				$phone   = sanitize_text_field( $item['phone'] ?? '' );

				// Check if customer is ALREADY MAPPED by Odoo Partner ID.
				$mapped_users = get_users(
					array(
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
						'meta_key'   => '_wkodooconn_odoo_partner_id',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
						'meta_value' => $odoo_id,
						'number'     => 1,
						'fields'     => 'ID',
					)
				);
				$mapped_wc_id = ! empty( $mapped_users ) ? (int) $mapped_users[0] : 0;

				// If already mapped in WooCommerce, skip and delete from staging.
				if ( $mapped_wc_id > 0 ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->delete( $table, array( 'odoo_id' => $odoo_id ) );
					++$job['done'];
					$job['skipped'] = (int) ( $job['skipped'] ?? 0 ) + 1;
					$skip_msg       = sprintf(
						/* translators: 1: Record name, 2: Odoo ID, 3: WooCommerce ID */
						__( 'Skipped "%1$s" (#%2$d): already mapped to WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$name,
						$odoo_id,
						$mapped_wc_id
					);
					$skip_msg       = html_entity_decode( $skip_msg, ENT_QUOTES, 'UTF-8' );
					$job['logs'][]  = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => $skip_msg,
						'type' => 'skipped',
					);
					$sync_engine->log_event( 'customer', 'import', $odoo_id, 'info', $skip_msg );
					continue;
				}

				// Customer is NOT mapped. Check if email matches existing WordPress user.
				// Free connector strictly matches only customer role.
				$matched_email_wc_id = 0;
				if ( ! empty( $email ) ) {
					$user = get_user_by( 'email', $email );
					if ( $user && in_array( 'customer', (array) $user->roles, true ) ) {
						$matched_email_wc_id = (int) $user->ID;
					}
				}

				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table} WHERE odoo_id = %d", $odoo_id ) );
				if ( $existing ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->update(
						$table,
						array(
							'name'           => $name,
							'email'          => $email,
							'phone'          => $phone,
							'wc_customer_id' => $matched_email_wc_id,
							'status'         => $matched_email_wc_id > 0 ? 'email_match' : 'imported',
							'raw_data'       => wp_json_encode( $item ),
							'updated_at'     => current_time( 'mysql' ),
						),
						array( 'id' => (int) $existing->id )
					);
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->insert(
						$table,
						array(
							'odoo_id'        => $odoo_id,
							'name'           => $name,
							'email'          => $email,
							'phone'          => $phone,
							'wc_customer_id' => $matched_email_wc_id,
							'status'         => $matched_email_wc_id > 0 ? 'email_match' : 'imported',
							'is_excluded'    => 0,
							'raw_data'       => wp_json_encode( $item ),
							'created_at'     => current_time( 'mysql' ),
							'updated_at'     => current_time( 'mysql' ),
						)
					);
				}

				++$job['synced'];
				++$job['done'];
				$sync_engine->log_event( 'customer', 'import', $odoo_id, 'success', sprintf( /* translators: %s: Customer name */ esc_html__( 'Imported customer "%s" from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name ) );
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => sprintf( /* translators: 1: Customer name, 2: Odoo ID */ esc_html__( 'Imported customer "%1$s" (#%2$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $odoo_id ),
					'type' => 'success',
				);
			}

			$job['step']   = $step + 1;
			$completed     = ( $job['done'] >= $total || empty( $items ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Customer import completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
			$table      = $wpdb->prefix . 'wkodooconn_imported_customers';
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
				$importer  = new \WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Importer();
				$uid     = $importer->create( $row, $is_update );
				if ( is_wp_error( $importer->get_creation_error() ) ) {
					++$job['skipped'];
					++$job['done'];
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg' => $row['name'] . ' (#' . (int) $row['odoo_id'] . '): ' . $importer->get_creation_error()->get_error_message(),
						'type' => 'skipped',
					);
					continue;
				}
				if ( $uid ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
					++$job['synced'];
					$action_verb = $is_update ? esc_html__( 'Updated', 'webkul-data-sync-for-odoo-and-woocommerce' ) : esc_html__( 'Created', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: 1: Action verb, 2: Record name, 3: WooCommerce ID */ esc_html__( '%1$s "%2$s" in WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $action_verb, $row['name'], $uid ),
						'type' => 'success',
					);
				} else {
					++$job['failed'];
					$err                   = esc_html__( 'Failed to create WordPress user for customer.', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$job['failed_items'][] = array( 'id' => (int) $row['id'], 'name' => $row['name'], 'error' => $err );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: %s: Customer name */ esc_html__( 'Failed to create customer "%s"', 'webkul-data-sync-for-odoo-and-woocommerce' ), $row['name'] ),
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
					'msg'  => esc_html__( 'Customer creation finished.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
	/** Persist per-customer results in the panel as well as Sync Monitor. */
	private function activity( &$job, $id, $name, $status, $message ) {
		$job['logs'][] = array(
			'time' => current_time( 'H:i:s' ),
			/* translators: 1: Customer name, 2: WooCommerce user ID, 3: Result. */
			'msg' => sprintf( __( '%1$s (WooCommerce #%2$d): %3$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $message ),
			'type' => $status,
		);
		$job['logs'] = array_slice( $job['logs'], -500 );
	}

}
