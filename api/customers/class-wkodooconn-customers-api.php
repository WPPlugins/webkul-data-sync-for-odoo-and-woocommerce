<?php
/**
 * Customers Odoo API operations handler.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Api\Customers;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;

if ( ! class_exists( 'Wkodooconn_Customers_Api' ) ) {

	/**
	 * Class Wkodooconn_Customers_Api
	 */
	class Wkodooconn_Customers_Api {

		/**
		 * Main API instance.
		 *
		 * @var Wkodooconn_Api
		 */
		protected $api;

		/**
		 * Default Odoo model for customers/partners.
		 *
		 * @var string
		 */
		protected $model = 'res.partner';

		/**
		 * Constructor.
		 *
		 * @param Wkodooconn_Api|null $api Main API instance.
		 */
		public function __construct( $api = null ) {
			$this->api   = $api instanceof Wkodooconn_Api ? $api : Wkodooconn_Api::get_instance();
			$this->model = apply_filters( 'wkodooconn_api_customer_model', $this->model );
		}

		/**
		 * Check permissions on customer/partner model.
		 *
		 * @param string $operation 'read', 'write', 'create', or 'unlink'.
		 * @return bool
		 */
		public function has_permission( $operation = 'read' ) {
			return $this->api->has_permission( $this->model, $operation );
		}

		/**
		 * Find customer by email in Odoo.
		 *
		 * @param string $email  Customer email address.
		 * @param array  $fields Specific fields to fetch.
		 * @return array|null|\WP_Error
		 */
		public function find_by_email( $email, $fields = array() ) {
			$domain = array(
				array( 'email', '=', sanitize_email( $email ) ),
			);

			$fields = apply_filters(
				'wkodooconn_api_customer_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'email', 'phone', 'street', 'city', 'country_id' )
			);

			$results = $this->api->search_read( $this->model, $domain, $fields, 1 );

			if ( is_wp_error( $results ) ) {
				return $results;
			}

			return ! empty( $results[0] ) ? $results[0] : null;
		}

		/**
		 * Get a single customer by Odoo ID.
		 *
		 * @param int   $odoo_id Customer ID in Odoo.
		 * @param array $fields  Fields to fetch.
		 * @return array|\WP_Error
		 */
		public function get_customer( $odoo_id, $fields = array() ) {
			$fields = apply_filters(
				'wkodooconn_api_customer_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'email', 'phone', 'street', 'city', 'state_id', 'country_id' )
			);

			$result = $this->api->read( $this->model, array( (int) $odoo_id ), $fields );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return ! empty( $result[0] ) ? $result[0] : null;
		}

		/**
		 * Search and fetch customers from Odoo.
		 *
		 * @param array  $domain Filter domain.
		 * @param array  $fields Fields to return.
		 * @param int    $limit  Maximum records.
		 * @param int    $offset Offset.
		 * @param string $order  Order string.
		 * @return array|\WP_Error
		 */
		public function search_customers( $domain = array(), $fields = array(), $limit = 50, $offset = 0, $order = 'id desc' ) {
			$domain = apply_filters( 'wkodooconn_api_search_customers_domain', $domain );
			$fields = apply_filters(
				'wkodooconn_api_customer_fields',
				! empty( $fields ) ? $fields : array( 'id', 'name', 'email', 'phone', 'city', 'country_id' )
			);

			return $this->api->search_read( $this->model, $domain, $fields, $limit, $offset, $order );
		}

		/**
		 * Retrieve list of customers from Odoo (convenience wrapper).
		 *
		 * @param array $fields Fields to return.
		 * @param int   $limit  Maximum records.
		 * @param int   $offset Offset.
		 * @return array|\WP_Error
		 */
		public function get_customers( $fields = array(), $limit = 50, $offset = 0 ) {
			return $this->search_customers( array(), $fields, $limit, $offset );
		}

		/**
		 * Create a new customer/partner in Odoo.
		 *
		 * @param array $data Customer payload.
		 * @return int|\WP_Error Created Odoo ID.
		 */
		public function create_customer( $data ) {
			$data = apply_filters( 'wkodooconn_api_create_customer_data', $data );
			do_action( 'wkodooconn_api_before_create_customer', $data );

			$result = $this->api->create_record( $this->model, $data );

			do_action( 'wkodooconn_api_after_create_customer', $result, $data );
			return $result;
		}

		/**
		 * Update an existing customer in Odoo.
		 *
		 * @param int   $odoo_id Odoo partner ID.
		 * @param array $data    Updated fields.
		 * @return bool|\WP_Error
		 */
		public function update_customer( $odoo_id, $data ) {
			$data = apply_filters( 'wkodooconn_api_update_customer_data', $data, $odoo_id );
			do_action( 'wkodooconn_api_before_update_customer', $odoo_id, $data );

			$result = $this->api->write_record( $this->model, (int) $odoo_id, $data );

			do_action( 'wkodooconn_api_after_update_customer', $result, $odoo_id, $data );
			return $result;
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Api\Customers\Wkodooconn_Customer_Api' ) ) {
		class_alias( Wkodooconn_Customers_Api::class, 'WKODOOCONN\Api\Customers\Wkodooconn_Customer_Api' );
	}
}
