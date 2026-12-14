<?php
/** Product Importer feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Products;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Product_Importer {
	/** @var \WP_Error|null Last creation eligibility error. */
	private $creation_error;

	/** Return an actionable reason when an extension prevents materialization. */
	public function get_creation_error() {
		return $this->creation_error;
	}

	/**
	 * Helper to create/update a WooCommerce product from an imported staging record.
	 * Once created, it deletes the staging record so it is removed from Import and appears in Exported products.
	 *
	 * @param array $row Database row from wp_wkodooconn_imported_products.
	 * @param bool  $is_update Reference parameter set to true if an existing WC product was updated.
	 * @return int Created/Updated WooCommerce product ID.
	 */
	public function create( $row, &$is_update = false ) {
		$row = (array) $row;
		$this->creation_error = apply_filters( 'wkodooconn_product_creation_error', null, $row );
		if ( is_wp_error( $this->creation_error ) ) {
			$is_update = false;
			Wkodooconn_Monitor::record( 'product', 'create_wc', $row['id'] ?? 0, 'skipped', $this->creation_error->get_error_message(), array( 'odoo_id' => (int) ( $row['odoo_id'] ?? 0 ), 'staging_id' => (int) ( $row['id'] ?? 0 ) ) );
			return 0;
		}
		do_action( 'wkodooconn_before_materialize_product' );
		try {
			$id = $this->save( $row, $is_update );
			$error = '';
		} catch ( \Throwable $exception ) {
			$id = 0;
			$error = $exception->getMessage();
		} finally {
			do_action( 'wkodooconn_after_materialize_product' );
		}
		Wkodooconn_Monitor::record( 'product', 'create_wc', $id ?: ( $row['id'] ?? 0 ), $id ? 'success' : 'failed', $id ? sprintf( $is_update ? /* translators: %d: WooCommerce record ID. */ __( 'Product updated in WooCommerce (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ) : /* translators: %d: WooCommerce record ID. */ __( 'Product created in WooCommerce (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ), $id ) : ( $error ?: __( 'Failed to save product in WooCommerce.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array( 'wc_id' => (int) $id, 'odoo_id' => (int) ( $row['odoo_id'] ?? 0 ), 'staging_id' => (int) ( $row['id'] ?? 0 ) ) );
		return $id;
	}

	/** Save a staged product; callers use the monitored wrapper. */
	protected function save( $row, &$is_update = false ) {
		global $wpdb;
		$row   = (array) $row;
		$table = $wpdb->prefix . 'wkodooconn_imported_products';

		$odoo_id   = (int) $row['odoo_id'];
		$name      = sanitize_text_field( $row['name'] );
		$sku       = sanitize_text_field( $row['sku'] );
		$price     = (float) $row['price'];
		$stock     = (int) $row['stock'];
		$is_update = false;

		// Check if WC product already exists by staging wc_product_id, Odoo ID meta or SKU.
		$wc_product = null;
		if ( ! empty( $row['wc_product_id'] ) && (int) $row['wc_product_id'] > 0 && function_exists( 'wc_get_product' ) ) {
			$found = wc_get_product( (int) $row['wc_product_id'] );
			if ( $found ) {
				$wc_product = $found;
				$is_update  = true;
			}
		}

		if ( ! $wc_product ) {
			$existing = wc_get_products(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required existing-record/category mapping lookup through the core metadata API; prevents duplicate imports.
					'meta_key'   => '_wkodooconn_odoo_product_id',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
					'meta_value' => $odoo_id,
					'limit'      => 1,
				)
			);
			if ( ! empty( $existing ) ) {
				$wc_product = $existing[0];
				$is_update  = true;
			}
			elseif ( ! empty( $sku ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
				$sku_id = wc_get_product_id_by_sku( $sku );
				if ( $sku_id && function_exists( 'wc_get_product' ) ) {
					$wc_product = wc_get_product( $sku_id );
					if ( $wc_product ) {
						$is_update = true;
					}
				}
			}
		}

		$helper = Wkodooconn_Helper::get_instance();

		// If raw_data contains attribute lines or multiple variants, import as a WooCommerce variable product.
		$raw         = ! empty( $row['raw_data'] ) ? json_decode( $row['raw_data'], true ) : array();
		$is_variable = is_array( $raw ) && ( ! empty( $raw['attribute_line_ids'] ) || ( isset( $raw['product_variant_ids'] ) && is_array( $raw['product_variant_ids'] ) && count( $raw['product_variant_ids'] ) > 1 ) );

		if ( $is_variable ) {
			$api         = Wkodooconn_Api::get_instance();
			$prod_helper = Wkodooconn_Helper::get_products_helper();
			$wc_id       = $prod_helper->sync_variable_product_import( $raw, $api, $wc_product );
			if ( $wc_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
				$wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
				return $wc_id;
			}
		}

		if ( ! $wc_product ) {
			$wc_product = new \WC_Product_Simple();
			$is_update  = false;
			$def_status = $helper->get_setting( 'product_import_default_status', 'publish' );
			$wc_product->set_status( $def_status );
		}

		$update_existing = 'yes' === $helper->get_setting( 'product_import_update_existing', 'yes' );
		$update_title    = 'yes' === $helper->get_setting( 'product_import_update_title', 'yes' );
		$update_price    = 'yes' === $helper->get_setting( 'product_import_update_price', 'yes' );
		$update_stock    = 'yes' === $helper->get_setting( 'product_import_update_stock', 'yes' );
		$update_sku      = 'yes' === $helper->get_setting( 'product_import_update_sku', 'yes' );
		$update_weight   = 'yes' === $helper->get_setting( 'product_import_update_weight', 'yes' );
		$import_weight   = 'yes' === $helper->get_setting( 'product_import_weight', 'yes' );

		if ( ! $is_update || ( $update_existing && $update_title ) ) {
			$wc_product->set_name( $name );
		}
		if ( ! empty( $sku ) && ( ! $is_update || ( $update_existing && $update_sku ) ) ) {
			$wc_product->set_sku( $sku );
		}
		if ( $price > 0 && ( ! $is_update || ( $update_existing && $update_price ) ) ) {
			$wc_product->set_regular_price( $price );
			$wc_product->set_price( $price );
		}
		if ( ! $is_update || ( $update_existing && $update_stock ) ) {
			$wc_product->set_manage_stock( true );
			$wc_product->set_stock_quantity( $stock );
		}
		$wc_product->update_meta_data( '_wkodooconn_odoo_product_id', $odoo_id );
		$wc_product->update_meta_data( '_wkodooconn_created_from', 'odoo' );

		// Map categories and weight & dimensions if present in raw_data.
		if ( ! empty( $row['raw_data'] ) ) {
			$raw = json_decode( $row['raw_data'], true );

			// Weight & Dimensions.
			if ( ( ! $is_update && $import_weight ) || ( $is_update && $update_existing && $update_weight ) ) {
				if ( isset( $raw['weight'] ) ) {
					$wc_product->set_weight( (float) $raw['weight'] );
				}
				if ( isset( $raw['volume'] ) && (float) $raw['volume'] > 0 ) {
					$wc_product->update_meta_data( '_wkodooconn_odoo_volume', (float) $raw['volume'] );
				}
				if ( isset( $raw['length'] ) ) {
					$wc_product->set_length( (float) $raw['length'] );
				}
				if ( isset( $raw['width'] ) ) {
					$wc_product->set_width( (float) $raw['width'] );
				}
				if ( isset( $raw['height'] ) ) {
					$wc_product->set_height( (float) $raw['height'] );
				}
			}
			if ( ! empty( $raw['public_categ_ids'] ) && is_array( $raw['public_categ_ids'] ) ) {
				$wc_term_ids = array();
				foreach ( $raw['public_categ_ids'] as $odoo_c_id ) {
					$mapped_terms = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => false,
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required existing-record/category mapping lookup through the core metadata API; prevents duplicate imports.
							'meta_query' => array(
								array(
									'key'     => '_wkodooconn_odoo_category_id',
									'value'   => (int) $odoo_c_id,
									'compare' => '=',
								),
							),
							'fields'     => 'ids',
						)
					);
					if ( ! empty( $mapped_terms ) && ! is_wp_error( $mapped_terms ) ) {
						$wc_term_ids = array_merge( $wc_term_ids, $mapped_terms );
					}
				}
				if ( ! empty( $wc_term_ids ) ) {
					$wc_product->set_category_ids( array_unique( $wc_term_ids ) );
				}
			}
		}

		do_action( 'wkodooconn_before_save_imported_product', $wc_product, $raw );
		$wc_id = $wc_product->save();

		// Once created/updated in WooCommerce, delete from staging table so it leaves Import and displays in Export!
		if ( $wc_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
			$wpdb->delete(
				$table,
				array( 'id' => (int) $row['id'] )
			);
		}

		return $wc_id;
	}
}
