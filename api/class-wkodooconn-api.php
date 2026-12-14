<?php
/**
 * Main Odoo ERP JSON-RPC API client.
 * Handles authentication, permissions, and request methods.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Api;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Api' ) ) {

	/**
	 * Class Wkodooconn_Api
	 */
	class Wkodooconn_Api {

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Api|null
		 */
		protected static $instance = null;

		/**
		 * Odoo Server URL.
		 *
		 * @var string
		 */
		protected $url;

		/**
		 * Odoo Database Name.
		 *
		 * @var string
		 */
		protected $db;

		/**
		 * Odoo Username.
		 *
		 * @var string
		 */
		protected $username;

		/**
		 * Odoo Password / API Key.
		 *
		 * @var string
		 */
		protected $password;

		/**
		 * Authenticated User ID (UID) in Odoo.
		 *
		 * @var int|null
		 */
		protected $uid = null;

		/**
		 * Session cookies / ID if any.
		 *
		 * @var string|null
		 */
		protected $session_id = null;

		/**
		 * Cached feature API instances.
		 *
		 * @var array
		 */
		protected $feature_apis = array();

		/**
		 * Constructor.
		 */
		public function __construct() {
			$helper      = Wkodooconn_Helper::get_instance();
			$credentials = apply_filters(
				'wkodooconn_api_credentials',
				array(
					'url'      => untrailingslashit( $helper->get_setting( 'odoo_url', '' ) ),
					'db'       => $helper->get_setting( 'odoo_db', '' ),
					'username' => $helper->get_setting( 'odoo_username', '' ),
					'password' => $helper->get_setting( 'odoo_password', '' ),
				)
			);

			$this->url      = $credentials['url'] ?? '';
			$this->db       = $credentials['db'] ?? '';
			$this->username = $credentials['username'] ?? '';
			$this->password = $credentials['password'] ?? '';
		}

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Api
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/*
		|--------------------------------------------------------------------------
		| AUTHENTICATION & SESSION MANAGEMENT
		|--------------------------------------------------------------------------
		*/

		/**
		 * Authenticate user with Odoo and store UID and session.
		 *
		 * @param array|null $credentials Optional credentials override.
		 * @return int|\WP_Error Returns UID on success, WP_Error on failure.
		 */
		public function authenticate( $credentials = null ) {
			$credentials = apply_filters( 'wkodooconn_api_auth_credentials', $credentials );

			$url      = untrailingslashit( $credentials['odoo_url'] ?? $this->url );
			$db       = $credentials['odoo_db'] ?? $this->db;
			$username = $credentials['odoo_username'] ?? $this->username;
			$password = $credentials['odoo_password'] ?? $this->password;

			if ( empty( $url ) || empty( $db ) || empty( $username ) || ! is_string( $password ) || '' === $password ) {
				return new \WP_Error(
					'missing_credentials',
					esc_html__( 'Please provide all Odoo credentials (URL, Database, Username, and Password/API Key).', 'webkul-data-sync-for-odoo-and-woocommerce' )
				);
			}

			do_action( 'wkodooconn_api_before_authenticate', $url, $db, $username );

			// Try universal stateless JSON-RPC common service.
			$auth_payload = array(
				'jsonrpc' => '2.0',
				'method'  => 'call',
				'params'  => array(
					'service' => 'common',
					'method'  => 'authenticate',
					'args'    => array( $db, $username, $password, array() ),
				),
				'id'      => time(),
			);

			$response = $this->request( $url . '/jsonrpc', $auth_payload, 20 );

			// Fallback to web session endpoint if jsonrpc is unavailable.
			if ( is_wp_error( $response ) || ! $response ) {
				$fallback_payload = array(
					'jsonrpc' => '2.0',
					'method'  => 'call',
					'params'  => array(
						'db'       => $db,
						'login'    => $username,
						'password' => $password,
					),
					'id'      => time(),
				);
				$fallback_resp = $this->request( $url . '/web/session/authenticate', $fallback_payload, 20 );
				if ( ! is_wp_error( $fallback_resp ) && isset( $fallback_resp['uid'] ) ) {
					$response = $fallback_resp['uid'];
				}
			}

			if ( is_wp_error( $response ) ) {
				do_action( 'wkodooconn_api_auth_failed', $response, $username );
				return $response;
			}

			$uid = is_array( $response ) ? ( $response['uid'] ?? null ) : $response;

			if ( ! $uid ) {
				$error = new \WP_Error(
					'invalid_credentials',
					esc_html__( 'Authentication failed. Please verify your database name, username, and password.', 'webkul-data-sync-for-odoo-and-woocommerce' )
				);
				do_action( 'wkodooconn_api_auth_failed', $error, $username );
				return $error;
			}

			$this->uid      = (int) $uid;
			$this->url      = $url;
			$this->db       = $db;
			$this->username = $username;
			$this->password = $password;

			do_action( 'wkodooconn_api_after_authenticate', $this->uid, $response, $username );

			return $this->uid;
		}

		/**
		 * Test connection and authentication against Odoo server.
		 *
		 * @param array|null $credentials Optional credentials override.
		 * @return true|\WP_Error
		 */
		public function test_connection( $credentials = null ) {
			$credentials = apply_filters( 'wkodooconn_api_test_connection_credentials', $credentials );

			$url = untrailingslashit( $credentials['odoo_url'] ?? $this->url );

			do_action( 'wkodooconn_api_before_test_connection', $credentials, $url );

			if ( empty( $url ) ) {
				$error = new \WP_Error( 'missing_url', esc_html__( 'Please provide an Odoo Server URL.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				do_action( 'wkodooconn_api_after_test_connection', $error, $credentials );
				return $error;
			}

			// 1. Verify server reachability.
			$timeout   = apply_filters( 'wkodooconn_api_curl_timeout', 60 );
			$sslverify = apply_filters( 'wkodooconn_api_sslverify', false );
			$response  = wp_remote_get(
				$url . '/web/login',
				array(
					'timeout'   => $timeout,
					'sslverify' => $sslverify,
				)
			);

			if ( is_wp_error( $response ) ) {
				$error = new \WP_Error(
					'server_unreachable',
					sprintf(
						/* translators: %s: Error message */
						esc_html__( 'Cannot reach Odoo server: %s', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$response->get_error_message()
					)
				);
				do_action( 'wkodooconn_api_after_test_connection', $error, $credentials );
				return $error;
			}

			// 2. Perform authentication test.
			$auth_result = $this->authenticate( $credentials );

			if ( is_wp_error( $auth_result ) ) {
				do_action( 'wkodooconn_api_after_test_connection', $auth_result, $credentials );
				return $auth_result;
			}

			do_action( 'wkodooconn_api_after_test_connection', true, $credentials, $this->uid );

			return true;
		}

		/**
		 * Get authenticated user UID.
		 *
		 * @return int|null
		 */
		public function get_uid() {
			if ( is_null( $this->uid ) ) {
				$this->authenticate();
			}
			return $this->uid;
		}

		/**
		 * Check if client has authenticated UID.
		 *
		 * @return bool
		 */
		public function is_authenticated() {
			return ! empty( $this->uid );
		}

		/*
		|--------------------------------------------------------------------------
		| PERMISSIONS & ACCESS RIGHTS
		|--------------------------------------------------------------------------
		*/

		/**
		 * Check access rights for a given Odoo model.
		 *
		 * @param string $model     Odoo model (e.g. 'sale.order', 'product.template').
		 * @param string $operation Operation to test: 'read', 'write', 'create', 'unlink'.
		 * @return bool|\WP_Error
		 */
		public function check_access_rights( $model, $operation = 'read' ) {
			$allowed = $this->execute_kw(
				$model,
				'check_access_rights',
				array( $operation ),
				array( 'raise_exception' => false )
			);

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}

			return (bool) apply_filters( 'wkodooconn_api_check_access_rights', (bool) $allowed, $model, $operation );
		}

		/**
		 * Helper to check if current user has permission on model (returns boolean).
		 *
		 * @param string $model     Odoo model name.
		 * @param string $operation 'read', 'write', 'create', or 'unlink'.
		 * @return bool
		 */
		public function has_permission( $model, $operation = 'read' ) {
			$result = $this->check_access_rights( $model, $operation );
			return ! is_wp_error( $result ) && true === $result;
		}

		/*
		|--------------------------------------------------------------------------
		| CORE REQUEST METHODS & JSON-RPC TRANSPORT
		|--------------------------------------------------------------------------
		*/

		/**
		 * Send HTTP POST request to Odoo endpoint with JSON-RPC.
		 *
		 * @param string $endpoint Absolute URL or endpoint path.
		 * @param array  $payload  JSON-RPC payload array.
		 * @param int    $timeout  Request timeout in seconds.
		 * @return array|\WP_Error Result data array on success, WP_Error on failure.
		 */
		public function request( $endpoint, $payload = array(), $timeout = 30 ) {
			if ( 0 !== strpos( $endpoint, 'http' ) ) {
				$endpoint = $this->url . '/' . ltrim( $endpoint, '/' );
			}

			$timeout = apply_filters( 'wkodooconn_api_request_timeout', $timeout, $endpoint );
			$headers = apply_filters(
				'wkodooconn_api_request_headers',
				array( 'Content-Type' => 'application/json' ),
				$endpoint
			);

			$payload = apply_filters( 'wkodooconn_api_request_payload', $payload, $endpoint );

			do_action( 'wkodooconn_api_before_request', $endpoint, $payload );

			$sslverify = apply_filters( 'wkodooconn_api_sslverify', false );

			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout'   => $timeout,
					'sslverify' => $sslverify,
					'headers'   => $headers,
					'body'      => wp_json_encode( $payload ),
				)
			);

			if ( is_wp_error( $response ) ) {
				do_action( 'wkodooconn_api_request_failed', $response, $endpoint, $payload );
				return $response;
			}

			$http_status = wp_remote_retrieve_response_code( $response );
			if ( $http_status < 200 || $http_status >= 300 ) {
				return new \WP_Error( 'odoo_http_error', sprintf( /* translators: %d: HTTP status code returned by Odoo. */ __( 'Odoo returned HTTP %d.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $http_status ) );
			}
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $body ) || ( ! array_key_exists( 'result', $body ) && ! isset( $body['error'] ) ) ) {
				return new \WP_Error( 'odoo_invalid_response', __( 'Odoo returned an invalid JSON-RPC response.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}

			if ( isset( $body['error'] ) ) {
				$error_data = $body['error']['data']['message'] ?? $body['error']['message'] ?? esc_html__( 'Odoo RPC error.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$error      = new \WP_Error( 'odoo_rpc_error', $error_data, $body['error'] );
				do_action( 'wkodooconn_api_request_error', $error, $endpoint, $payload );
				return $error;
			}

			$result = $body['result'] ?? null;

			do_action( 'wkodooconn_api_after_request', $result, $endpoint, $payload );

			return $result;
		}

		/**
		 * Universal Odoo ORM dispatcher (`call_kw` via JSON-RPC).
		 *
		 * @param string $model  Odoo model (e.g. 'product.template', 'res.partner', 'sale.order').
		 * @param string $method Odoo method (e.g. 'search_read', 'create', 'write', 'unlink').
		 * @param array  $args   Positional arguments.
		 * @param array  $kwargs Keyword arguments.
		 * @return mixed|\WP_Error
		 */
		public function execute_kw( $model, $method, $args = array(), $kwargs = array() ) {
			if ( empty( $this->url ) || empty( $this->db ) ) {
				$helper         = Wkodooconn_Helper::get_instance();
				$this->url      = untrailingslashit( $helper->get_setting( 'odoo_url', '' ) );
				$this->db       = $helper->get_setting( 'odoo_db', '' );
				$this->username = $helper->get_setting( 'odoo_username', '' );
				$this->password = $helper->get_setting( 'odoo_password', '' );
			}

			if ( empty( $this->url ) || empty( $this->db ) ) {
				$error = new \WP_Error( 'not_configured', esc_html__( 'Odoo connector credentials are not configured.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				do_action( 'wkodooconn_api_after_execute_kw', $error, $model, $method, $args, $kwargs );
				return $error;
			}

			if ( empty( $this->uid ) ) {
				$auth_res = $this->authenticate();
				if ( is_wp_error( $auth_res ) ) {
					do_action( 'wkodooconn_api_after_execute_kw', $auth_res, $model, $method, $args, $kwargs );
					return $auth_res;
				}
			}

			$args   = apply_filters( 'wkodooconn_api_execute_args', $args, $model, $method );
			$kwargs = apply_filters( 'wkodooconn_api_execute_kwargs', $kwargs, $model, $method );

			do_action( 'wkodooconn_api_before_execute_kw', $model, $method, $args, $kwargs );

			$payload = apply_filters(
				'wkodooconn_api_payload',
				array(
					'jsonrpc' => '2.0',
					'method'  => 'call',
					'params'  => array(
						'service' => 'object',
						'method'  => 'execute_kw',
						'args'    => array(
							$this->db,
							$this->uid,
							$this->password,
							$model,
							$method,
							$args,
							(object) $kwargs,
						),
					),
					'id'      => time(),
				),
				$model,
				$method
			);

			$result = $this->request( $this->url . '/jsonrpc', $payload );

			if ( is_wp_error( $result ) ) {
				do_action( 'wkodooconn_api_after_execute_kw', $result, $model, $method, $args, $kwargs );
				return $result;
			}

			$result = apply_filters( 'wkodooconn_api_execute_result', $result, $model, $method, $args, $kwargs );

			do_action( 'wkodooconn_api_after_execute_kw', $result, $model, $method, $args, $kwargs );

			return $result;
		}

		/*
		|--------------------------------------------------------------------------
		| CONVENIENCE ORM SHORTCUTS
		|--------------------------------------------------------------------------
		*/

		/**
		 * Search records matching domain filter.
		 *
		 * @param string $model  Odoo model name.
		 * @param array  $domain Search domain filter (e.g. [['name', '=', 'Test']]).
		 * @param array  $kwargs Additional keyword arguments (limit, offset, order).
		 * @return array|\WP_Error List of record IDs.
		 */
		public function search( $model, $domain = array(), $kwargs = array() ) {
			return $this->execute_kw( $model, 'search', array( $domain ), $kwargs );
		}

		/**
		 * Read records by IDs.
		 *
		 * @param string $model  Odoo model name.
		 * @param array  $ids    List of Odoo record IDs.
		 * @param array  $fields Specific fields to fetch.
		 * @param array  $kwargs Additional kwargs.
		 * @return array|\WP_Error List of records with requested fields.
		 */
		public function read( $model, $ids = array(), $fields = array(), $kwargs = array() ) {
			$kwargs = array_merge( array( 'fields' => $fields ), $kwargs );
			return $this->execute_kw( $model, 'read', array( (array) $ids ), $kwargs );
		}

		/**
		 * Search and read records in a single RPC round-trip.
		 *
		 * @param string $model  Odoo model name.
		 * @param array  $domain Filter domain.
		 * @param array  $fields Fields to return.
		 * @param int    $limit  Maximum records.
		 * @param int    $offset Paging offset.
		 * @param string $order  Sort order string.
		 * @return array|\WP_Error List of records.
		 */
		public function search_read( $model, $domain = array(), $fields = array(), $limit = 0, $offset = 0, $order = '' ) {
			$kwargs = array();
			if ( ! empty( $fields ) ) {
				$kwargs['fields'] = (array) $fields;
			}
			if ( $limit > 0 ) {
				$kwargs['limit'] = (int) $limit;
			}
			if ( $offset > 0 ) {
				$kwargs['offset'] = (int) $offset;
			}
			if ( ! empty( $order ) ) {
				$kwargs['order'] = (string) $order;
			}

			return $this->execute_kw( $model, 'search_read', array( (array) $domain ), $kwargs );
		}

		/**
		 * Create a new record in Odoo model.
		 *
		 * @param string $model  Odoo model name.
		 * @param array  $values Key-value pairs for record fields.
		 * @return int|\WP_Error Created Odoo record ID.
		 */
		public function create_record( $model, $values = array() ) {
			return $this->execute_kw( $model, 'create', array( (array) $values ) );
		}

		/**
		 * Update existing record(s) in Odoo model.
		 *
		 * @param string    $model  Odoo model name.
		 * @param int|array $ids    Single ID or array of IDs.
		 * @param array     $values Key-value pairs of updated fields.
		 * @return bool|\WP_Error True on success.
		 */
		public function write_record( $model, $ids, $values = array() ) {
			return $this->execute_kw( $model, 'write', array( (array) $ids, (array) $values ) );
		}

		/**
		 * Delete record(s) in Odoo model.
		 *
		 * @param string    $model Odoo model name.
		 * @param int|array $ids   Single ID or array of IDs.
		 * @return bool|\WP_Error True on success.
		 */
		public function unlink_record( $model, $ids ) {
			return $this->execute_kw( $model, 'unlink', array( (array) $ids ) );
		}

		/**
		 * Count records matching domain filter.
		 *
		 * @param string $model  Odoo model name.
		 * @param array  $domain Domain filter.
		 * @return int|\WP_Error Record count.
		 */
		public function search_count( $model, $domain = array() ) {
			$count = $this->execute_kw( $model, 'search_count', array( (array) $domain ) );
			return is_wp_error( $count ) ? $count : (int) $count;
		}

		/*
		|--------------------------------------------------------------------------
		| FEATURE API ACCESSORS
		|--------------------------------------------------------------------------
		*/

		/**
		 * Get Products API instance.
		 *
		 * @return \WKODOOCONN\Api\Products\Wkodooconn_Products_Api
		 */
		public function products() {
			if ( ! isset( $this->feature_apis['products'] ) ) {
				$this->feature_apis['products'] = new Products\Wkodooconn_Products_Api( $this );
			}
			return $this->feature_apis['products'];
		}

		/**
		 * Get Orders API instance.
		 *
		 * @return \WKODOOCONN\Api\Orders\Wkodooconn_Orders_Api
		 */
		public function orders() {
			if ( ! isset( $this->feature_apis['orders'] ) ) {
				$this->feature_apis['orders'] = new Orders\Wkodooconn_Orders_Api( $this );
			}
			return $this->feature_apis['orders'];
		}

		/**
		 * Get Customers API instance.
		 *
		 * @return \WKODOOCONN\Api\Customers\Wkodooconn_Customers_Api
		 */
		public function customers() {
			if ( ! isset( $this->feature_apis['customers'] ) ) {
				$this->feature_apis['customers'] = new Customers\Wkodooconn_Customers_Api( $this );
			}
			return $this->feature_apis['customers'];
		}

		/**
		 * Get Categories API instance.
		 *
		 * @return \WKODOOCONN\Api\Categories\Wkodooconn_Categories_Api
		 */
		public function categories() {
			if ( ! isset( $this->feature_apis['categories'] ) ) {
				$this->feature_apis['categories'] = new Categories\Wkodooconn_Categories_Api( $this );
			}
			return $this->feature_apis['categories'];
		}
	}
}
