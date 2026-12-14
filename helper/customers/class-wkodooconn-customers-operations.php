<?php
/** Customers operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Customers;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Customers_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Real-time chunked export of WooCommerce customers to Odoo.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function export_customers_chunk( array $input = array() ) {
		$helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			return $this->failure( array( 'message' => esc_html__( 'Odoo is not configured. Please check Connection tab.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$step         = isset( $input['step'] ) ? (int) $input['step'] : 0;
		$batch_size   = 5;
		$customer_ids = ! empty( $input['customer_ids'] ) && is_array( $input['customer_ids'] )
		? array_map( 'intval', $input['customer_ids'] )
		: array();

		if ( empty( $customer_ids ) ) {
			$total = isset( $input['total'] ) ? (int) $input['total'] : 0;
			if ( 0 === $total || 0 === $step ) {
				$total = (int) count( get_users( array( 'role' => 'customer', 'fields' => 'ID' ) ) );
			}
			$offset    = $step * $batch_size;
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
			$total     = count( $customer_ids );
			$offset    = $step * $batch_size;
			$chunk_ids = array_slice( $customer_ids, $offset, $batch_size );
		}

		if ( 0 === $total || ( empty( $chunk_ids ) && 0 === $step ) ) {
			return $this->success(
				array(
					'step'         => 1,
					'done'         => 0,
					'total'        => 0,
					'percent'      => 100,
					'completed'    => true,
					'customer_ids' => array(),
					'results'      => array(),
					'message'      => esc_html__( 'No customers found to export.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		$results     = array();
		$api         = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
		$cust_helper = \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Helper::get_instance();
		$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();

		foreach ( $chunk_ids as $uid ) {
			if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'customer', $uid, 'export' ) ) {
				$results[] = array( 'id' => $uid, 'name' => '#' . $uid, 'status' => 'skipped', 'message' => __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				continue;
			}
			$user = get_user_by( 'id', $uid );
			if ( ! $user ) {
				$results[] = array(
					'id'     => $uid,
					'name'   => '#' . $uid,
					'status' => 'failed',
					'error'  => esc_html__( 'Customer user not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				);
				continue;
			}

			$name    = $user->display_name ? $user->display_name : $user->user_login;
			$payload = $cust_helper->prepare_customer_data_from_user( $user );
			$odoo_id = (int) get_user_meta( $uid, '_wkodooconn_odoo_partner_id', true );

			if ( $odoo_id > 0 ) {
				$res = $api->customers()->update_customer( $odoo_id, $payload );
			} else {
				if ( ! empty( $payload['email'] ) ) {
					$existing = $api->customers()->find_by_email( $payload['email'] );
					if ( ! empty( $existing['id'] ) ) {
						$odoo_id = (int) $existing['id'];
						update_user_meta( $uid, '_wkodooconn_odoo_partner_id', $odoo_id );
						$res = $api->customers()->update_customer( $odoo_id, $payload );
					} else {
						$res = $api->customers()->create_customer( $payload );
						if ( ! is_wp_error( $res ) && $res ) {
							$odoo_id = (int) $res;
							update_user_meta( $uid, '_wkodooconn_odoo_partner_id', $odoo_id );
						}
					}
				} else {
					$res = $api->customers()->create_customer( $payload );
					if ( ! is_wp_error( $res ) && $res ) {
						$odoo_id = (int) $res;
						update_user_meta( $uid, '_wkodooconn_odoo_partner_id', $odoo_id );
					}
				}
			}

			if ( is_wp_error( $res ) ) {
				$err = $res->get_error_message();
				$results[] = array(
					'id'     => $uid,
					'name'   => $name,
					'status' => 'failed',
					'error'  => $err,
				);
			} else {
				$results[] = array(
					'id'      => $uid,
					'name'    => $name,
					'status'  => 'success',
					'odoo_id' => $odoo_id,
				);
			}
		}

		$done      = min( $total, $offset + count( $chunk_ids ) );
		$percent   = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100;
		$completed = $done >= $total || empty( $chunk_ids );

		$this->jobs()->save_active_sync_job(
			array(
				'entity'    => 'customers',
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
			Wkodooconn_Monitor::record( 'customer', 'export', $result['id'] ?? 0, $result['status'] ?? 'info', $result['error'] ?? $result['message'] ?? ( $result['name'] ?? __( 'Customer sync result', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array_intersect_key( $result, array_flip( array( 'id', 'odoo_id', 'wc_id', 'status' ) ) ) );
		}
		return $this->success(
			array(
				'step'         => $step + 1,
				'done'         => $done,
				'total'        => $total,
				'percent'      => $percent,
				'completed'    => $completed,
				'customer_ids' => $customer_ids,
				'results'      => $results,
				'message'      => sprintf( esc_html__( 'Exported %1 of %2 customers...', 'webkul-data-sync-for-odoo-and-woocommerce' ), $done, $total ),
			)
		);
	}

	/**
	 * Operation: Real-time chunked import of Odoo customer partners into staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function import_customers_chunk( array $input = array() ) {
		$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
		if ( ! $api ) {
			return $this->failure( array( 'message' => esc_html__( 'API connection unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$step       = isset( $input['step'] ) ? (int) $input['step'] : 0;
		$batch_size = 5;
		$total      = isset( $input['total'] ) ? (int) $input['total'] : 0;
		$domain     = array( array( 'customer_rank', '>', 0 ) );

		if ( 0 === $total || 0 === $step ) {
			$count = $api->execute_kw( 'res.partner', 'search_count', array( $domain ) );
			if ( is_wp_error( $count ) || empty( $count ) ) {
				$domain = array( array( 'is_company', '=', false ) );
				$count  = $api->execute_kw( 'res.partner', 'search_count', array( $domain ) );
			}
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
					'message'         => esc_html__( 'No customer partners returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		$offset = $step * $batch_size;
		$fields = array( 'id', 'name', 'email', 'phone', 'street', 'city', 'zip', 'country_id' );
		$items  = $api->search_read( 'res.partner', $domain, $fields, $batch_size, $offset );

		if ( is_wp_error( $items ) ) {
			return $this->failure( array( 'message' => $items->get_error_message() ) );
		}

		global $wpdb;
		$table       = $wpdb->prefix . 'wkodooconn_imported_customers';
		$results     = array();
		$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();

		if ( ! empty( $items ) && is_array( $items ) ) {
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

				// If already mapped in WooCommerce, skip and delete from staging so it never stays in Import!
				if ( $mapped_wc_id > 0 ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->delete( $table, array( 'odoo_id' => $odoo_id ) );
					$skip_msg = sprintf(
						/* translators: 1: Record name, 2: Odoo ID, 3: WooCommerce ID */
						__( 'Skipped "%1$s" (#%2$d): already mapped to WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$name,
						$odoo_id,
						$mapped_wc_id
					);
					$results[] = array(
						'id'      => $odoo_id,
						'name'    => $name,
						'status'  => 'skipped',
						'message' => html_entity_decode( $skip_msg, ENT_QUOTES, 'UTF-8' ),
						'odoo_id' => $odoo_id,
						'wc_id'   => $mapped_wc_id,
					);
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
							'status'         => $matched_email_wc_id > 0 ? 'email_match' : 'imported',
							'wc_customer_id' => $matched_email_wc_id,
							'raw_data'       => wp_json_encode( $item ),
							'updated_at'     => current_time( 'mysql' ),
						),
						array( 'id' => (int) $existing->id )
					);
					$staging_id = (int) $existing->id;
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->insert(
						$table,
						array(
							'odoo_id'        => $odoo_id,
							'name'           => $name,
							'email'          => $email,
							'phone'          => $phone,
							'status'         => $matched_email_wc_id > 0 ? 'email_match' : 'imported',
							'wc_customer_id' => $matched_email_wc_id,
							'is_excluded'    => 0,
							'raw_data'       => wp_json_encode( $item ),
							'created_at'     => current_time( 'mysql' ),
							'updated_at'     => current_time( 'mysql' ),
						)
					);
					$staging_id = (int) $wpdb->insert_id;
				}

				$results[] = array(
					'id'      => $staging_id,
					'name'    => $name,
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
				'entity'    => 'customers',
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
			Wkodooconn_Monitor::record( 'customer', 'import', $result['id'] ?? 0, $result['status'] ?? 'info', $result['error'] ?? $result['message'] ?? ( $result['name'] ?? __( 'Customer sync result', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array_intersect_key( $result, array_flip( array( 'id', 'odoo_id', 'wc_id', 'status' ) ) ) );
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
					/* translators: 1: Count of imported customers, 2: Total count */
					esc_html__( 'Imported %1$d of %2$d customers from Odoo...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$done,
					$total
				),
			)
		);
	}

	/**
	 * Operation: Batch creation of WooCommerce customer users from staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function create_wc_customers_batch( array $input = array() ) {
		global $wpdb;
		$table      = $wpdb->prefix . 'wkodooconn_imported_customers';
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
				$importer  = new \WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Importer();
				$uid       = $importer->create( $row, $is_update );
				if ( $uid ) {
					++$created_count;
					$results[] = array(
						'id'        => (int) $row['id'],
						'name'      => $row['name'],
						'status'    => 'success',
						'is_update' => $is_update,
						'wc_id'     => $uid,
						'odoo_id'   => (int) $row['odoo_id'],
					);
				} else {
					$results[] = array(
						'id'     => (int) $row['id'],
						'name'   => $row['name'],
						'status' => is_wp_error( $importer->get_creation_error() ) ? 'skipped' : 'failed',
						'error'  => is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to create WordPress user for customer.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					);
				}
			}
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . " AND (wc_customer_id = 0 OR status != 'created')" );
		$completed = ( 0 === $remaining || empty( $rows ) );

		return $this->success(
			array(
				'created'   => $created_count,
				'remaining' => $remaining,
				'completed' => $completed,
				'results'   => $results,
				'message'   => sprintf( /* translators: %d: Remaining count */ esc_html__( '%d customers remaining to create in WooCommerce...', 'webkul-data-sync-for-odoo-and-woocommerce' ), $remaining ),
			)
		);
	}

	/**
	 * Operation: Create a single WooCommerce customer user from staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function create_single_wc_customer( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid customer ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_customers';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		if ( ! $row ) {
			return $this->failure( array( 'message' => esc_html__( 'Imported customer not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$is_update = false;
		$importer  = new \WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Importer();
		$uid       = $importer->create( $row, $is_update );
		if ( ! $uid ) {
			return $this->failure( array( 'message' => is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to create customer user.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$uncreated = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );

		return $this->success(
			array(
				'wc_id'           => $uid,
				'is_update'       => $is_update,
				'row_id'          => $id,
				'uncreated_count' => $uncreated,
				'message'         => $is_update
					? sprintf(
						/* translators: 1: Customer name, 2: User ID */
						esc_html__( 'Customer "%1$s" updated in WooCommerce (#%2$d).', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$row['name'],
						$uid
					)
					: sprintf(
						/* translators: 1: Customer name, 2: User ID */
						esc_html__( 'Customer "%1$s" created in WooCommerce (#%2$d).', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$row['name'],
						$uid
					),
			)
		);
	}

	/**
	 * Operation: Delete a WooCommerce customer.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_wc_customer( array $input = array() ) {
		$user_id = isset( $input['user_id'] ) ? (int) $input['user_id'] : 0;
		if ( ! $user_id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid user ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'customer', $user_id, true ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$res = wp_delete_user( $user_id );
		if ( ! $res ) {
			return $this->failure( array( 'message' => esc_html__( 'Failed to delete customer user.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		return $this->success( array( 'message' => esc_html__( 'Customer user deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}

	/**
	 * Operation: Clear Odoo mapping for a WooCommerce customer.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function clear_customer_mapping( array $input = array() ) {
		$user_id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $user_id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid customer ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'customer', $user_id ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		delete_user_meta( $user_id, '_wkodooconn_odoo_customer_id' );
		delete_user_meta( $user_id, '_wkodooconn_odoo_partner_id' );

		$sync_engine = class_exists( '\WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync' )
		? \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance()
		: ( class_exists( '\WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Engine' ) ? \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Engine::get_instance() : null );
		if ( $sync_engine ) {
			$sync_engine->log_event( 'customer', 'clear_mapping', $user_id, 'success', sprintf( /* translators: %d: Customer ID */ esc_html__( 'Cleared Odoo mapping for customer #%d', 'webkul-data-sync-for-odoo-and-woocommerce' ), $user_id ) );
		}

		return $this->success( array( 'message' => esc_html__( 'Customer mapping cleared successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}

	/**
	 * Operation: Delete an imported staging customer record.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_imported_customer( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_customers';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies. Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.

		return $this->success(
			array(
				'message'         => esc_html__( 'Imported customer staging record deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'uncreated_count' => $remaining,
			)
		);
	}
}
