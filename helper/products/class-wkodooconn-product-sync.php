<?php
/** Product Sync feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Products;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

class Wkodooconn_Product_Sync extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Server-side chunk runner for background product sync (invoked by Action Scheduler).
	 *
	 * @param array $job Active job data.
	 * @return array
	 */
	public function run_product_sync_chunk( &$job ) {
		if ( ! empty( $job['update_products'] ) ) {
			return ( new Wkodooconn_Product_Update_Worker( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs() ) )->run_product_sync_chunk( $job );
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
			$product_ids = ! empty( $job['product_ids'] ) ? array_map( 'intval', $job['product_ids'] ) : array();
			if ( empty( $product_ids ) ) {
				$total = (int) ( $job['total'] ?? 0 );
				if ( 0 === $total || 0 === $step ) {
					$count_q = new \WP_Query(
						array(
							'post_type'      => 'product',
							'post_status'    => array( 'publish', 'draft', 'pending' ),
							'posts_per_page' => 1,
							'fields'         => 'ids',
						)
					);
					$total = (int) $count_q->found_posts;
					$job['total'] = $total;
				}
				$offset = $step * $batch_size;
				$chunk_ids = get_posts(
					array(
						'post_type'      => 'product',
						'post_status'    => array( 'publish', 'draft', 'pending' ),
						'posts_per_page' => $batch_size,
						'offset'         => $offset,
						'fields'         => 'ids',
						'orderby'        => 'ID',
						'order'          => 'ASC',
					)
				);
			} else {
				$total = count( $product_ids );
				$job['total'] = $total;
				$offset = $step * $batch_size;
				$chunk_ids = array_slice( $product_ids, $offset, $batch_size );
			}

			if ( empty( $chunk_ids ) || $offset >= $total ) {
				$job['status'] = 'completed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			$prod_helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_products_helper();

			foreach ( $chunk_ids as $pid ) {
				if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'product', $pid, 'export' ) ) {
					++$job['skipped'];
					++$job['done'];
					$sync_engine->log_event( 'product', 'export', $pid, 'skipped', __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					do_action_ref_array( 'wkodooconn_product_export_activity', array( &$job, array( 'id' => $pid, 'name' => get_the_title( $pid ), 'status' => 'skipped' ) ) );
					continue;
				}
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
				if ( ! $product ) {
					++$job['failed'];
					$job['failed_items'][] = array( 'id' => $pid, 'name' => '#' . $pid, 'error' => esc_html__( 'Product not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					$sync_engine->log_event( 'product', 'export', $pid, 'failed', esc_html__( 'Product not found', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					do_action_ref_array( 'wkodooconn_product_export_activity', array( &$job, array( 'id' => $pid, 'name' => '', 'status' => 'failed', 'error' => __( 'Product not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) ) );
					++$job['done'];
					continue;
				}

				$p_name = $product->get_name();
				$payload = $prod_helper->prepare_product_data( $product );
				$odoo_id = (int) $product->get_meta( '_wkodooconn_odoo_product_id', true );

				if ( $odoo_id > 0 ) {
					$res = $api->products()->update_product( $odoo_id, $payload );
				} else {
					$res = $api->products()->create_product( $payload );
					if ( ! is_wp_error( $res ) && $res ) {
						$product->update_meta_data( '_wkodooconn_odoo_product_id', (int) $res );
						$product->save();
					}
				}

				if ( ! $res ) {
					$res = new \WP_Error( 'sync_rejected', __( 'Odoo did not accept the export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( is_wp_error( $res ) ) {
					++$job['failed'];
					$err = $res->get_error_message();
					$job['failed_items'][] = array( 'id' => $pid, 'name' => $p_name, 'error' => $err );
					$sync_engine->log_event( 'product', 'export', $pid, 'failed', $err );
				} else {
					$exported_odoo_id = $odoo_id > 0 ? $odoo_id : (int) $res;
					if ( $exported_odoo_id > 0 && $product->is_type( 'variable' ) ) {
						$prod_helper->sync_variable_product_export( $product, $exported_odoo_id, $api );
					}
					++$job['synced'];
					$sync_engine->log_event( 'product', 'export', $pid, 'success', sprintf( /* translators: %s: Product name */ esc_html__( 'Exported product "%s" to Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ), $p_name ) );
				}
				/** Allow add-ons to append per-product activity to the current job. */
				do_action_ref_array( 'wkodooconn_product_export_activity', array( &$job, array( 'id' => $pid, 'name' => $p_name, 'status' => is_wp_error( $res ) ? 'failed' : 'success', 'odoo_id' => is_wp_error( $res ) ? $odoo_id : $exported_odoo_id, 'updated' => $odoo_id > 0, 'error' => is_wp_error( $res ) ? $res->get_error_message() : '' ) ) );
				++$job['done'];
			}

			$job['step'] = $step + 1;
			$completed = ( $job['done'] >= $total || empty( $chunk_ids ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Product export completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
			$domain = array( array( 'website_published', '=', true ) );
			if ( 0 === $total || 0 === $step ) {
				$count = $api->execute_kw( 'product.template', 'search_count', array( $domain ) );
				if ( is_wp_error( $count ) || empty( $count ) ) {
					$domain = array( array( 'sale_ok', '=', true ) );
					$count  = $api->execute_kw( 'product.template', 'search_count', array( $domain ) );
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
					'msg'  => esc_html__( 'No products returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'type' => 'info',
				);
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			$offset = $step * $batch_size;
			$fields = array( 'id', 'name', 'default_code', 'list_price', 'qty_available', 'website_published', 'public_categ_ids' );
			$fields = $api->products()->sanitize_product_fields( $fields );
			$items  = $api->search_read( 'product.template', $domain, $fields, $batch_size, $offset );

			if ( is_wp_error( $items ) ) {
				throw new \RuntimeException( esc_html( $items->get_error_message() ) );
			}
			if ( empty( $items ) || $offset >= $total ) {
				$job['status'] = 'completed';
				$sync_engine->save_active_job( $job );
				return array( 'completed' => true );
			}

			global $wpdb;
			$table = $wpdb->prefix . 'wkodooconn_imported_products';

			foreach ( $items as $item ) {
				$odoo_id = (int) $item['id'];
				$name    = sanitize_text_field( $item['name'] ?? '' );
				$sku     = is_string( $item['default_code'] ?? null ) ? trim( $item['default_code'] ) : '';
				$price   = isset( $item['list_price'] ) ? (float) $item['list_price'] : 0.00;
				$stock   = isset( $item['qty_available'] ) ? (int) $item['qty_available'] : 0;

				// Check if matching WooCommerce product is ALREADY MAPPED by Odoo ID.
				$mapped_wc_id = 0;
				$existing_wc  = wc_get_products(
					array(
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
						'meta_key'   => '_wkodooconn_odoo_product_id',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
						'meta_value' => $odoo_id,
						'limit'      => 1,
					)
				);
				if ( ! empty( $existing_wc ) ) {
					$mapped_wc_id = $existing_wc[0]->get_id();
				}

				// If already mapped in WooCommerce, skip and delete from staging so it never appears in Import!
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
					$sync_engine->log_event( 'product', 'import', $odoo_id, 'info', $skip_msg );
					continue;
				}

				// Product is NOT mapped. Check if SKU matches an existing WooCommerce product.
				$matched_sku_wc_id = 0;
				if ( ! empty( $sku ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
					$matched_sku_wc_id = (int) wc_get_product_id_by_sku( $sku );
				}

				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table} WHERE odoo_id = %d", $odoo_id ) );
				if ( $existing ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
					$wpdb->update(
						$table,
						array(
							'name'          => $name,
							'sku'           => $sku,
							'price'         => $price,
							'stock'         => $stock,
							'wc_product_id' => $matched_sku_wc_id,
							'status'        => $matched_sku_wc_id > 0 ? 'sku_match' : 'imported',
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
							'name'          => $name,
							'sku'           => $sku,
							'price'         => $price,
							'stock'         => $stock,
							'wc_product_id' => $matched_sku_wc_id,
							'status'        => $matched_sku_wc_id > 0 ? 'sku_match' : 'imported',
							'is_excluded'   => 0,
							'raw_data'      => wp_json_encode( $item ),
							'created_at'    => current_time( 'mysql' ),
							'updated_at'    => current_time( 'mysql' ),
						)
					);
				}
				++$job['synced'];
				++$job['done'];
				$sync_engine->log_event( 'product', 'import', $odoo_id, 'success', sprintf( /* translators: %s: Product name */ esc_html__( 'Imported product "%s" from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name ) );
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => sprintf( /* translators: 1: Product name, 2: Odoo ID */ esc_html__( 'Imported "%1$s" (#%2$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $odoo_id ),
					'type' => 'success',
				);
			}

			$job['step'] = $step + 1;
			$completed = ( $job['done'] >= $total || empty( $items ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Product import completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
			$table = $wpdb->prefix . 'wkodooconn_imported_products';
			$create_ids = ! empty( $job['product_ids'] ) ? array_map( 'intval', $job['product_ids'] ) : array();

			if ( ! empty( $create_ids ) ) {
				$offset = $step * $batch_size;
				$chunk_ids = array_slice( $create_ids, $offset, $batch_size );
				if ( empty( $chunk_ids ) ) {
					$job['status'] = 'completed';
					$sync_engine->save_active_job( $job );
					return array( 'completed' => true );
				}
				$id_placeholders = implode( ',', array_fill( 0, count( $chunk_ids ), '%d' ) );
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				$rows = $wpdb->get_results(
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
				$importer  = new \WKODOOCONN\Helper\Products\Wkodooconn_Product_Importer();
				$wc_id     = $importer->create( $row, $is_update );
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
				if ( $wc_id ) {
					++$job['synced'];
					$action_verb = $is_update ? esc_html__( 'Updated', 'webkul-data-sync-for-odoo-and-woocommerce' ) : esc_html__( 'Created', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: 1: Action verb, 2: Record name, 3: WooCommerce ID */ esc_html__( '%1$s "%2$s" in WooCommerce (#%3$d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $action_verb, $row['name'], $wc_id ),
						'type' => 'success',
					);
				} else {
					++$job['failed'];
					$err = esc_html__( 'Failed to save product in WooCommerce catalog.', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$job['failed_items'][] = array( 'id' => (int) $row['id'], 'name' => $row['name'], 'error' => $err );
					$job['logs'][] = array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: %s: Product name */ esc_html__( 'Failed to create "%s"', 'webkul-data-sync-for-odoo-and-woocommerce' ), $row['name'] ),
						'type' => 'failed',
					);
				}
				++$job['done'];
			}

			$job['step'] = $step + 1;
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
			$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );
			$completed = ! empty( $create_ids )
				? ( $job['done'] >= count( $create_ids ) || empty( $rows ) )
				: ( 0 === $remaining || empty( $rows ) );
			if ( $completed ) {
				$job['status'] = 'completed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => esc_html__( 'Catalog creation finished.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
