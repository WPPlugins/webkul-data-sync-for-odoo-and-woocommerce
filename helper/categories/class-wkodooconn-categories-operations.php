<?php
/** Categories operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Categories;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

class Wkodooconn_Categories_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Get cached Odoo categories list.
	 *
	 * @param bool $force_refresh Whether to bypass transient cache.
	 * @return array
	 */
	public static function get_odoo_categories_cached( $force_refresh = false ) {
		$helper = Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			return array();
		}

		$cache_key = 'wkodooconn_odoo_cats_list';
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$api       = Wkodooconn_Api::get_instance();
		$odoo_cats = $api->categories()->get_categories( array( 'id', 'name', 'display_name' ), 500 );
		if ( is_wp_error( $odoo_cats ) || ! is_array( $odoo_cats ) ) {
			return array();
		}

		$result = array();
		foreach ( $odoo_cats as $c ) {
			$display_name = ! empty( $c['display_name'] ) ? $c['display_name'] : $c['name'];
			$result[]     = array(
				'id'   => (int) $c['id'],
				'name' => $display_name,
			);
		}

		set_transient( $cache_key, $result, HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Get categories payload data directly in PHP.
	 *
	 * @return array
	 */
	public function get_categories_payload() {
		// Get all WooCommerce product categories.
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);

		$categories_data      = array();
		$odoo_categories_data = array();
		$mapped_count         = 0;

		// Fetch Odoo categories if configured.
		$helper        = Wkodooconn_Helper::get_instance();
		$is_configured = $helper->is_configured();

		$odoo_cats_map = array();
		if ( $is_configured ) {
			$api       = Wkodooconn_Api::get_instance();
			$odoo_cats = $api->categories()->get_categories( array( 'id', 'name', 'parent_id', 'display_name' ), 500 );
			if ( ! is_wp_error( $odoo_cats ) && is_array( $odoo_cats ) ) {
				foreach ( $odoo_cats as $cat ) {
					$display_name = ! empty( $cat['display_name'] ) ? $cat['display_name'] : $cat['name'];
					$odoo_categories_data[] = array(
						'id'           => (int) $cat['id'],
						'name'         => $cat['name'],
						'display_name' => $display_name,
						'parent_id'    => $cat['parent_id'] ? ( is_array( $cat['parent_id'] ) ? $cat['parent_id'][0] : $cat['parent_id'] ) : null,
					);
					$odoo_cats_map[ (int) $cat['id'] ] = $display_name;
				}
			}
		}

		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$odoo_id   = (int) get_term_meta( $term->term_id, '_wkodooconn_odoo_category_id', true );
				$is_mapped = $odoo_id > 0;
				if ( $is_mapped ) {
					$mapped_count++;
				}

				$odoo_cat_name = '';
				if ( $odoo_id > 0 && isset( $odoo_cats_map[ $odoo_id ] ) ) {
					$odoo_cat_name = $odoo_cats_map[ $odoo_id ];
				}
				elseif ( $odoo_id > 0 ) {
					$odoo_cat_name = sprintf(
						/* translators: %d: odoo category id */
						esc_html__( 'Odoo Category #%d', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$odoo_id
					);
				}

				$parent_name = '';
				if ( $term->parent ) {
					$parent_term = get_term( $term->parent, 'product_cat' );
					if ( $parent_term && ! is_wp_error( $parent_term ) ) {
						$parent_name = $parent_term->name;
					}
				}

				$categories_data[] = array(
					'term_id'       => $term->term_id,
					'name'          => $term->name,
					'slug'          => $term->slug,
					'count'         => (int) $term->count,
					'parent_id'     => $term->parent,
					'parent_name'   => $parent_name,
					'odoo_id'       => $odoo_id > 0 ? $odoo_id : null,
					'odoo_cat_name' => $odoo_cat_name,
					'is_mapped'     => $is_mapped,
				);
			}
		}

		return array(
			'categories'      => $categories_data,
			'odoo_categories' => $odoo_categories_data,
			'total_count'     => count( $categories_data ),
			'mapped_count'    => $mapped_count,
			'is_connected'    => $is_configured,
		);
	}

	/**
	 * Operation: Fetch Category tab data on-demand.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_categories( array $input = array() ) {
		return $this->success( $this->get_categories_payload() );
	}

	/**
	 * Operation: Save Category Mappings (multiple at once).
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function save_category_mappings( array $input = array() ) {
		$raw_mappings = isset( $input['mappings'] ) ? $input['mappings'] : '';
		$mappings     = is_string( $raw_mappings ) ? json_decode( $raw_mappings, true ) : $raw_mappings;

		if ( ! is_array( $mappings ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid mapping payload.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		foreach ( $mappings as $mapping ) {
			if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'category', (int) ( $mapping['term_id'] ?? 0 ) ) ) {
				return $this->failure( array( 'message' => esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}
		}

		$saved_count = 0;
		foreach ( $mappings as $mapping ) {
			$term_id = isset( $mapping['term_id'] ) ? (int) $mapping['term_id'] : 0;
			$odoo_id = isset( $mapping['odoo_id'] ) ? (int) $mapping['odoo_id'] : 0;

			if ( $term_id <= 0 ) {
				continue;
			}

			if ( $odoo_id > 0 ) {
				update_term_meta( $term_id, '_wkodooconn_odoo_category_id', $odoo_id );
				$saved_count++;
			} else {
				delete_term_meta( $term_id, '_wkodooconn_odoo_category_id' );
				$saved_count++;
			}
		}

		delete_transient( 'wkodooconn_odoo_cats_list' );

		do_action( 'wkodooconn_category_mappings_saved', $mappings );

		return $this->success(
			array(
				'message'     => sprintf(
					/* translators: %d: count of saved mappings */
					esc_html__( '%d category mapping(s) updated successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$saved_count
				),
				'saved_count' => $saved_count,
			)
		);
	}
}
