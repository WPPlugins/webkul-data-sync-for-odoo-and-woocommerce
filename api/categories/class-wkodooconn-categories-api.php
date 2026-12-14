<?php
/**
 * Categories Odoo API operations handler.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Api\Categories;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;

if ( ! class_exists( 'Wkodooconn_Categories_Api' ) ) {

	/**
	 * Class Wkodooconn_Categories_Api
	 */
	class Wkodooconn_Categories_Api {

		/**
		 * Main API instance.
		 *
		 * @var Wkodooconn_Api
		 */
		protected $api;

		/**
		 * Default Odoo model for eCommerce product categories.
		 *
		 * @var string
		 */
		protected $model = 'product.public.category';

		/**
		 * Constructor.
		 *
		 * @param Wkodooconn_Api|null $api Main API instance.
		 */
		public function __construct( $api = null ) {
			$this->api   = $api instanceof Wkodooconn_Api ? $api : Wkodooconn_Api::get_instance();
			$this->model = apply_filters( 'wkodooconn_api_category_model', $this->model );
		}

		/**
		 * Check permissions on product category model.
		 *
		 * @param string $operation 'read', 'write', 'create', or 'unlink'.
		 * @return bool
		 */
		public function has_permission( $operation = 'read' ) {
			return $this->api->has_permission( $this->model, $operation );
		}

		/**
		 * Find category by name (and optionally parent_id) in Odoo.
		 *
		 * @param string   $name      Category name.
		 * @param int|null $parent_id Optional parent category ID.
		 * @return array|null|\WP_Error
		 */
		public function find_by_name( $name, $parent_id = null ) {
			$domain = array(
				array( 'name', '=', sanitize_text_field( $name ) ),
			);

			if ( ! is_null( $parent_id ) ) {
				$domain[] = array( 'parent_id', '=', (int) $parent_id );
			}

			$fields  = apply_filters( 'wkodooconn_api_category_fields', array( 'id', 'name', 'parent_id', 'display_name' ) );
			$results = $this->api->search_read( $this->model, $domain, $fields, 1 );

			if ( is_wp_error( $results ) ) {
				return $results;
			}

			return ! empty( $results[0] ) ? $results[0] : null;
		}

		/**
		 * Get a single category by Odoo ID.
		 *
		 * @param int   $odoo_id Category ID in Odoo.
		 * @param array $fields  Fields to fetch.
		 * @return array|\WP_Error
		 */
		public function get_category( $odoo_id, $fields = array() ) {
			$fields = apply_filters(
				'wkodooconn_api_category_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'parent_id', 'display_name' )
			);

			$result = $this->api->read( $this->model, array( (int) $odoo_id ), $fields );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return ! empty( $result[0] ) ? $result[0] : null;
		}

		/**
		 * Search and fetch categories from Odoo.
		 *
		 * @param array  $domain Filter domain.
		 * @param array  $fields Fields to return.
		 * @param int    $limit  Maximum records.
		 * @param int    $offset Offset.
		 * @param string $order  Order string.
		 * @return array|\WP_Error
		 */
		public function search_categories( $domain = array(), $fields = array(), $limit = 500, $offset = 0, $order = 'name asc' ) {
			$domain = apply_filters( 'wkodooconn_api_search_categories_domain', $domain );
			$fields = apply_filters(
				'wkodooconn_api_category_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'parent_id', 'display_name' )
			);

			return $this->api->search_read( $this->model, $domain, $fields, $limit, $offset, $order );
		}

		/**
		 * Retrieve list of categories from Odoo (convenience wrapper).
		 *
		 * @param array $fields Fields to return.
		 * @param int   $limit  Maximum records.
		 * @param int   $offset Offset.
		 * @return array|\WP_Error
		 */
		public function get_categories( $fields = array(), $limit = 500, $offset = 0 ) {
			return $this->search_categories( array(), $fields, $limit, $offset );
		}

		/**
		 * Create a new category in Odoo.
		 *
		 * @param array $data Category payload (name, parent_id).
		 * @return int|\WP_Error Created Odoo ID.
		 */
		public function create_category( $data ) {
			$data = apply_filters( 'wkodooconn_api_create_category_data', $data );
			do_action( 'wkodooconn_api_before_create_category', $data );

			$result = $this->api->create_record( $this->model, $data );

			do_action( 'wkodooconn_api_after_create_category', $result, $data );
			return $result;
		}

		/**
		 * Update an existing category in Odoo.
		 *
		 * @param int   $odoo_id Odoo category ID.
		 * @param array $data    Updated fields.
		 * @return bool|\WP_Error
		 */
		public function update_category( $odoo_id, $data ) {
			$data = apply_filters( 'wkodooconn_api_update_category_data', $data, $odoo_id );
			do_action( 'wkodooconn_api_before_update_category', $odoo_id, $data );

			$result = $this->api->write_record( $this->model, (int) $odoo_id, $data );

			do_action( 'wkodooconn_api_after_update_category', $result, $odoo_id, $data );
			return $result;
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Api\Categories\Wkodooconn_Category_Api' ) ) {
		class_alias( Wkodooconn_Categories_Api::class, 'WKODOOCONN\Api\Categories\Wkodooconn_Category_Api' );
	}
}
