<?php
/**
 * Products Odoo API operations handler.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Api\Products;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;

if ( ! class_exists( 'Wkodooconn_Products_Api' ) ) {

	/**
	 * Class Wkodooconn_Products_Api
	 */
	class Wkodooconn_Products_Api {

		/**
		 * Main API instance.
		 *
		 * @var Wkodooconn_Api
		 */
		protected $api;

		/**
		 * Default Odoo model for products.
		 *
		 * @var string
		 */
		protected $model = 'product.template';

		/**
		 * Cached flag indicating if qty_available is supported by Odoo instance.
		 *
		 * @var bool|null
		 */
		protected $has_qty_field = null;

		/**
		 * Constructor.
		 *
		 * @param Wkodooconn_Api|null $api Main API instance.
		 */
		public function __construct( $api = null ) {
			$this->api   = $api instanceof Wkodooconn_Api ? $api : Wkodooconn_Api::get_instance();
			$this->model = apply_filters( 'wkodooconn_api_product_model', $this->model );
		}

		/**
		 * Check if current Odoo product model supports the qty_available field.
		 *
		 * @return bool
		 */
		public function supports_qty_available() {
			if ( is_null( $this->has_qty_field ) ) {
				$fields = $this->api->execute_kw( $this->model, 'fields_get', array( array( 'qty_available' ) ), array( 'attributes' => array( 'type' ) ) );
				$this->has_qty_field = ! is_wp_error( $fields ) && isset( $fields['qty_available'] );
			}
			return $this->has_qty_field;
		}

		/**
		 * Filter fields to remove unsupported attributes (e.g. qty_available when stock module is absent).
		 *
		 * @param array $fields List of field names.
		 * @return array Sanitized list of field names.
		 */
		public function sanitize_product_fields( array $fields ) {
			if ( ! $this->supports_qty_available() ) {
				$fields = array_values( array_diff( $fields, array( 'qty_available' ) ) );
			}
			return $fields;
		}

		/**
		 * Check permissions on product model.
		 *
		 * @param string $operation 'read', 'write', 'create', or 'unlink'.
		 * @return bool
		 */
		public function has_permission( $operation = 'read' ) {
			return $this->api->has_permission( $this->model, $operation );
		}

		/**
		 * Get a single product by Odoo ID.
		 *
		 * @param int   $odoo_id Product ID in Odoo.
		 * @param array $fields  Fields to fetch.
		 * @return array|\WP_Error
		 */
		public function get_product( $odoo_id, $fields = array() ) {
			$fields = apply_filters(
				'wkodooconn_api_product_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'default_code', 'list_price', 'qty_available', 'type', 'public_categ_ids', 'website_published', 'description', 'weight', 'volume' )
			);

			$fields = $this->sanitize_product_fields( $fields );
			$result = $this->api->read( $this->model, array( (int) $odoo_id ), $fields );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return ! empty( $result[0] ) ? $result[0] : null;
		}

		/**
		 * Search and fetch products from Odoo.
		 *
		 * @param array  $domain Filter domain.
		 * @param array  $fields Fields to return.
		 * @param int    $limit  Maximum records.
		 * @param int    $offset Offset.
		 * @param string $order  Order string.
		 * @return array|\WP_Error
		 */
		public function search_products( $domain = array(), $fields = array(), $limit = 50, $offset = 0, $order = 'id desc' ) {
			$domain = apply_filters( 'wkodooconn_api_search_products_domain', $domain );
			$fields = apply_filters(
				'wkodooconn_api_product_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'default_code', 'list_price', 'qty_available', 'public_categ_ids', 'website_published' )
			);

			$fields = $this->sanitize_product_fields( $fields );
			return $this->api->search_read( $this->model, $domain, $fields, $limit, $offset, $order );
		}

		/**
		 * Retrieve list of products from Odoo (convenience wrapper).
		 *
		 * @param array $fields Fields to return.
		 * @param int   $limit  Maximum records.
		 * @param int   $offset Offset.
		 * @return array|\WP_Error
		 */
		public function get_products( $fields = array(), $limit = 50, $offset = 0 ) {
			return $this->search_products( array(), $fields, $limit, $offset );
		}

		/**
		 * Create a new product in Odoo.
		 *
		 * @param array $data Product payload.
		 * @return int|\WP_Error Created Odoo ID.
		 */
		public function create_product( $data ) {
			$data = apply_filters( 'wkodooconn_api_create_product_data', $data );
			do_action( 'wkodooconn_api_before_create_product', $data );

			$result = $this->api->create_record( $this->model, $data );

			do_action( 'wkodooconn_api_after_create_product', $result, $data );
			return $result;
		}

		/**
		 * Update an existing product in Odoo.
		 *
		 * @param int   $odoo_id Odoo product ID.
		 * @param array $data    Updated fields.
		 * @return bool|\WP_Error
		 */
		public function update_product( $odoo_id, $data ) {
			$data = apply_filters( 'wkodooconn_api_update_product_data', $data, $odoo_id );
			do_action( 'wkodooconn_api_before_update_product', $odoo_id, $data );

			$result = $this->api->write_record( $this->model, (int) $odoo_id, $data );

			do_action( 'wkodooconn_api_after_update_product', $result, $odoo_id, $data );
			return $result;
		}

		/**
		 * Update product stock / inventory quantity in Odoo.
		 *
		 * @param int   $odoo_product_id Odoo product template/variant ID.
		 * @param float $quantity        New stock quantity.
		 * @return bool|\WP_Error
		 */
		public function update_stock( $odoo_product_id, $quantity ) {
			do_action( 'wkodooconn_api_before_update_stock', $odoo_product_id, $quantity );

			// Uses standard Odoo stock change wizard or write call depending on Pro config.
			$data   = apply_filters( 'wkodooconn_api_stock_update_payload', array( 'qty_available' => (float) $quantity ), $odoo_product_id );
			$result = $this->api->write_record( $this->model, (int) $odoo_product_id, $data );

			do_action( 'wkodooconn_api_after_update_stock', $result, $odoo_product_id, $quantity );
			return $result;
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Api\Products\Wkodooconn_Product_Api' ) ) {
		class_alias( Wkodooconn_Products_Api::class, 'WKODOOCONN\Api\Products\Wkodooconn_Product_Api' );
	}
}
