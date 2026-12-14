<?php
/** Products operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Products;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Products_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Trigger Product Import or Export via Action Scheduler.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function sync_products( array $input = array() ) {
		$direction     = isset( $input['direction'] ) ? sanitize_key( $input['direction'] ) : 'export';
		$queue_manager = Wkodooconn_Helper::get_queue_manager();

		if ( ! $queue_manager ) {
			return $this->failure( array( 'message' => esc_html__( 'Queue manager unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		if ( 'export' === $direction ) {
			$product_ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);

			if ( empty( $product_ids ) ) {
				return $this->failure( array( 'message' => esc_html__( 'No published WooCommerce products found to export.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}

			$scheduled = $queue_manager->push_product_export( $product_ids );

			return $this->success(
				array(
					'message'   => sprintf(
						/* translators: 1: Count of products, 2: Count of batches */
						esc_html__( 'Scheduled background export for %1$d products across %2$d Action Scheduler batch(es).', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						count( $product_ids ),
						$scheduled
					),
					'count'     => count( $product_ids ),
					'batches'   => $scheduled,
					'direction' => 'export',
				)
			);
		} else {
			// Import from Odoo.
			$api        = Wkodooconn_Api::get_instance();
			$odoo_items = $api->products()->get_products( array( 'id', 'name', 'default_code', 'list_price', 'qty_available' ), 100 );

			if ( is_wp_error( $odoo_items ) || empty( $odoo_items ) ) {
				return $this->failure(
					array(
						'message' => is_wp_error( $odoo_items ) ? $odoo_items->get_error_message() : esc_html__( 'No products returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					)
				);
			}

			$scheduled = $queue_manager->push_product_import( $odoo_items );

			return $this->success(
				array(
					'message'   => sprintf(
						/* translators: 1: Count of products, 2: Count of batches */
						esc_html__( 'Scheduled background import for %1$d Odoo products across %2$d Action Scheduler batch(es).', 'webkul-data-sync-for-odoo-and-woocommerce' ),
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
	 * Operation: Real-time chunked export of WooCommerce products to Odoo.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function export_products_chunk( array $input = array() ) {
		$helper = Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			return $this->failure( array( 'message' => esc_html__( 'Odoo is not configured. Please check Connection tab.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$step        = isset( $input['step'] ) ? (int) $input['step'] : 0;
		$batch_size  = 5;
		$product_ids = ! empty( $input['product_ids'] ) && is_array( $input['product_ids'] )
		? array_map( 'intval', $input['product_ids'] )
		: array();

		if ( empty( $product_ids ) ) {
			$total = isset( $input['total'] ) ? (int) $input['total'] : 0;
			if ( 0 === $total || 0 === $step ) {
				$count_query = new \WP_Query(
					array(
						'post_type'      => 'product',
						'post_status'    => array( 'publish', 'draft', 'pending' ),
						'posts_per_page' => 1,
						'fields'         => 'ids',

					)
				);
				$total = (int) $count_query->found_posts;
			}

			$offset    = $step * $batch_size;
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
			$total     = count( $product_ids );
			$offset    = $step * $batch_size;
			$chunk_ids = array_slice( $product_ids, $offset, $batch_size );
		}

		if ( 0 === $total || ( empty( $chunk_ids ) && 0 === $step ) ) {
			$this->jobs()->save_active_sync_job(
				array(
					'mode'      => 'export',
					'subtab'    => 'export',
					'status'    => 'completed',
					'step'      => 1,
					'done'      => 0,
					'total'     => 0,
					'completed' => true,
				)
			);
			return $this->success(
				array(
					'step'        => 1,
					'done'        => 0,
					'total'       => 0,
					'percent'     => 100,
					'completed'   => true,
					'product_ids' => array(),
					'results'     => array(),
					'message'     => esc_html__( 'No products found to export.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		$results     = array();
		$api         = Wkodooconn_Api::get_instance();
		$prod_helper = Wkodooconn_Helper::get_products_helper();

		foreach ( $chunk_ids as $pid ) {
			if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'product', $pid, 'export' ) ) {
				$results[] = array( 'id' => $pid, 'name' => '#' . $pid, 'status' => 'skipped', 'message' => __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				continue;
			}
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
			if ( ! $product ) {
				$results[] = array(
					'id'     => $pid,
					'name'   => '#' . $pid,
					'status' => 'failed',
					'error'  => esc_html__( 'Product not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				);
				continue;
			}

			$p_name  = $product->get_name();
			$payload = $prod_helper->prepare_product_data( $product );

			if ( empty( $payload ) ) {
				$results[] = array(
					'id'     => $pid,
					'name'   => $p_name,
					'status' => 'failed',
					'error'  => esc_html__( 'Could not prepare product data payload.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				);
				continue;
			}

			$odoo_id = (int) $product->get_meta( '_wkodooconn_odoo_product_id', true );

			if ( $odoo_id > 0 ) {
				$res = $api->products()->update_product( $odoo_id, $payload );
				if ( is_wp_error( $res ) ) {
					$results[] = array(
						'id'     => $pid,
						'name'   => $p_name,
						'status' => 'failed',
						'error'  => $res->get_error_message(),
					);
					continue;
				}

				if ( ! $product->get_meta( '_wkodooconn_odoo_variant_id', true ) ) {
					$variants = $api->search_read( 'product.product', array( array( 'product_tmpl_id', '=', (int) $odoo_id ) ), array( 'id' ), 1 );
					if ( ! empty( $variants[0]['id'] ) ) {
						$product->update_meta_data( '_wkodooconn_odoo_variant_id', (int) $variants[0]['id'] );
						$product->save();
					}
				}
			} else {
				$res = $api->products()->create_product( $payload );
				if ( is_wp_error( $res ) || ! $res ) {
					$err = is_wp_error( $res ) ? $res->get_error_message() : esc_html__( 'Odoo API rejected product creation.', 'webkul-data-sync-for-odoo-and-woocommerce' );
					$results[] = array(
						'id'     => $pid,
						'name'   => $p_name,
						'status' => 'failed',
						'error'  => $err,
					);
					continue;
				}

				$odoo_id = (int) $res;
				$product->update_meta_data( '_wkodooconn_odoo_product_id', $odoo_id );
				$variants = $api->search_read( 'product.product', array( array( 'product_tmpl_id', '=', (int) $odoo_id ) ), array( 'id' ), 1 );
				if ( ! empty( $variants[0]['id'] ) ) {
					$product->update_meta_data( '_wkodooconn_odoo_variant_id', (int) $variants[0]['id'] );
				}
				$product->save();
			}

			if ( $product->is_type( 'variable' ) ) {
				$prod_helper->sync_variable_product_export( $product, $odoo_id, $api );
			}

			$results[] = array(
				'id'      => $pid,
				'name'    => $p_name,
				'status'  => 'success',
				'odoo_id' => $odoo_id,
			);
		}

		$done      = min( $total, $offset + count( $chunk_ids ) );
		$percent   = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100;
		$completed = $done >= $total || empty( $chunk_ids );

		// Persist job progress to DB for reload resilience (1M+ items).
		$this->jobs()->save_active_sync_job(
			array(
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
			Wkodooconn_Monitor::record( 'product', 'export', $result['id'] ?? 0, $result['status'] ?? 'info', $result['error'] ?? $result['message'] ?? ( $result['name'] ?? __( 'Product sync result', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array_intersect_key( $result, array_flip( array( 'id', 'odoo_id', 'wc_id', 'status' ) ) ) );
		}
		return $this->success(
			array(
				'step'        => $step + 1,
				'done'        => $done,
				'total'       => $total,
				'percent'     => $percent,
				'completed'   => $completed,
				'product_ids' => $product_ids,
				'results'     => $results,
				'message'     => sprintf(
					/* translators: 1: Done count, 2: Total count */
					esc_html__( 'Exported %1$d of %2$d products...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$done,
					$total
				),
			)
		);
	}

	/**
	 * Operation: Real-time chunked import of Odoo products into staging.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function import_products_chunk( array $input = array() ) {
		$helper = Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			return $this->failure( array( 'message' => esc_html__( 'Odoo is not configured. Please check Connection tab.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$api = Wkodooconn_Api::get_instance();
		if ( ! $api ) {
			return $this->failure( array( 'message' => esc_html__( 'API connection unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$step       = isset( $input['step'] ) ? (int) $input['step'] : 0;
		$batch_size = 5;
		$total      = isset( $input['total'] ) ? (int) $input['total'] : 0;

		// Fetch published eCommerce products, or fallback to saleable templates.
		$domain = array( array( 'website_published', '=', true ) );
		if ( 0 === $total || 0 === $step ) {
			$count = $api->execute_kw( 'product.template', 'search_count', array( $domain ) );
			if ( is_wp_error( $count ) || empty( $count ) ) {
				$domain = array( array( 'sale_ok', '=', true ) );
				$count  = $api->execute_kw( 'product.template', 'search_count', array( $domain ) );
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
					'message'         => esc_html__( 'No products returned from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}

		$offset = $step * $batch_size;
		$fields = array( 'id', 'name', 'default_code', 'list_price', 'qty_available', 'weight', 'volume', 'website_published', 'public_categ_ids', 'attribute_line_ids', 'product_variant_ids' );
		$fields = $api->products()->sanitize_product_fields( $fields );
		$items  = $api->search_read( 'product.template', $domain, $fields, $batch_size, $offset );

		if ( is_wp_error( $items ) ) {
			return $this->failure( array( 'message' => $items->get_error_message() ) );
		}

		global $wpdb;
		$table   = $wpdb->prefix . 'wkodooconn_imported_products';
		$results = array();

		if ( ! empty( $items ) && is_array( $items ) ) {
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

				// If already mapped in WooCommerce, skip and remove from staging.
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
					$staging_id = (int) $existing->id;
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

		// Persist job progress to DB for reload resilience (1M+ items).
		$this->jobs()->save_active_sync_job(
			array(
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
			Wkodooconn_Monitor::record( 'product', 'import', $result['id'] ?? 0, $result['status'] ?? 'info', $result['error'] ?? $result['message'] ?? ( $result['name'] ?? __( 'Product sync result', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array_intersect_key( $result, array_flip( array( 'id', 'odoo_id', 'wc_id', 'status' ) ) ) );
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
					/* translators: 1: Done count, 2: Total count */
					esc_html__( 'Imported %1$d of %2$d products from Odoo...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$done,
					$total
				),
			)
		);
	}

	/**
	 * Operation: Batch creation of WooCommerce catalog products from imported staging records.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function create_wc_products_batch( array $input = array() ) {
		global $wpdb;
		$table      = $wpdb->prefix . 'wkodooconn_imported_products';
		$batch_size = 3;

		$create_ids = ! empty( $input['create_ids'] ) && is_array( $input['create_ids'] )
		? array_map( 'intval', $input['create_ids'] )
		: array();

		if ( ! empty( $create_ids ) ) {
			$id_placeholders = implode( ',', array_fill( 0, count( $create_ids ), '%d' ) );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$rows            = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE id IN ({$id_placeholders}) AND " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . " LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.
					array_merge( $create_ids, array( $batch_size ) )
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

		$results       = array();
		$created_count = 0;
		if ( ! empty( $rows ) && is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$is_update = false;
				$importer  = new \WKODOOCONN\Helper\Products\Wkodooconn_Product_Importer();
				$wc_id     = $importer->create( $row, $is_update );
				if ( $wc_id ) {
					++$created_count;
					$results[] = array(
						'id'        => (int) $row['id'],
						'name'      => $row['name'],
						'status'    => 'success',
						'is_update' => $is_update,
						'wc_id'     => $wc_id,
						'odoo_id'   => (int) $row['odoo_id'],
					);
				} else {
					$results[] = array(
						'id'     => (int) $row['id'],
						'name'   => $row['name'],
						'status' => is_wp_error( $importer->get_creation_error() ) ? 'skipped' : 'failed',
						'error'  => is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to save product in WooCommerce catalog.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					);
				}
			}
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );
		$completed = 0 === $remaining || empty( $rows );

		// Persist job progress to DB for reload resilience (1M+ items).
		$active_job = $this->jobs()->get_active_sync_job();
		$prev_done  = (int) ( $active_job['done'] ?? 0 );
		$total      = (int) ( $active_job['total'] ?? ( $prev_done + $remaining ) );
		$this->jobs()->save_active_sync_job(
			array(
				'mode'      => 'create_wc',
				'subtab'    => 'import',
				'status'    => $completed ? 'completed' : 'running',
				'step'      => (int) ( $active_job['step'] ?? 0 ) + 1,
				'done'      => $prev_done + $created_count,
				'total'     => $total,
				'completed' => $completed,
			)
		);

		return $this->success(
			array(
				'created'   => $created_count,
				'remaining' => $remaining,
				'completed' => $completed,
				'results'   => $results,
				'message'   => sprintf(
					/* translators: %d: count of remaining products */
					esc_html__( '%d products remaining to create in WooCommerce...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$remaining
				),
			)
		);
	}

	/**
	 * Operation: Create a single WooCommerce product from an imported staging record.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function create_single_wc_product( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid product ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_products';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		if ( ! $row ) {
			return $this->failure( array( 'message' => esc_html__( 'Imported product not found.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$is_update = false;
		$importer  = new \WKODOOCONN\Helper\Products\Wkodooconn_Product_Importer();
		$wc_id     = $importer->create( $row, $is_update );
		if ( ! $wc_id ) {
			return $this->failure( array( 'message' => is_wp_error( $importer->get_creation_error() ) ? $importer->get_creation_error()->get_error_message() : esc_html__( 'Failed to create WooCommerce product.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
		$uncreated_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" );

		return $this->success(
			array(
				'wc_id'           => $wc_id,
				'is_update'       => $is_update,
				'row_id'          => $id,
				'uncreated_count' => $uncreated_count,
				'edit_url'        => admin_url( 'post.php?post=' . (int) $wc_id . '&action=edit' ),
				'message'         => $is_update
					? sprintf(
						/* translators: 1: Product name, 2: WooCommerce ID */
						esc_html__( '"%1$s" was updated in WooCommerce (#%2$d) and moved to Exported Products.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$row['name'],
						$wc_id
					)
					: sprintf(
						/* translators: 1: Product name, 2: WooCommerce ID */
						esc_html__( '"%1$s" was created in WooCommerce (#%2$d) and moved to Exported Products.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$row['name'],
						$wc_id
					),
			)
		);
	}

	/**
	 * Operation: Delete a WooCommerce product with confirmation.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_wc_product( array $input = array() ) {
		$product_id = isset( $input['product_id'] ) ? (int) $input['product_id'] : 0;
		if ( ! $product_id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid product ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'product', $product_id, true ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$result = wp_delete_post( $product_id, true );
		if ( ! $result ) {
			return $this->failure( array( 'message' => esc_html__( 'Failed to delete WooCommerce product.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		return $this->success( array( 'message' => esc_html__( 'WooCommerce product deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}

	/**
	 * Operation: Clear Odoo mapping for a WooCommerce product.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function clear_product_mapping( array $input = array() ) {
		$product_id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $product_id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid product ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'product', $product_id ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		delete_post_meta( $product_id, '_wkodooconn_odoo_product_id' );
		delete_post_meta( $product_id, '_wkodooconn_odoo_variant_id' );

		$wc_prod = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $wc_prod && $wc_prod->is_type( 'variable' ) ) {
			foreach ( $wc_prod->get_children() as $child_id ) {
				delete_post_meta( $child_id, '_wkodooconn_odoo_product_id' );
				delete_post_meta( $child_id, '_wkodooconn_odoo_variant_id' );
			}
		}

		$sync_engine = class_exists( '\WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync' )
		? \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance()
		: ( class_exists( '\WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Engine' ) ? \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Engine::get_instance() : null );
		if ( $sync_engine ) {
			$sync_engine->log_event( 'product', 'clear_mapping', $product_id, 'success', sprintf( /* translators: %d: Product ID */ esc_html__( 'Cleared Odoo mapping for product #%d', 'webkul-data-sync-for-odoo-and-woocommerce' ), $product_id ) );
		}

		return $this->success( array( 'message' => esc_html__( 'Product mapping cleared successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}

	/**
	 * Operation: Delete an imported staging product record with confirmation.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_imported_product( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table     = $wpdb->prefix . 'wkodooconn_imported_products';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies. Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . "" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Fixed allowlisted predicate and plugin table; variable values use placeholders.

		return $this->success(
			array(
				'message'         => esc_html__( 'Imported product deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'uncreated_count' => $remaining,
			)
		);
	}
}
