<?php
/** Admin hook callbacks and feature coordination.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Admin_Functions {
	/** Dispatch order updates after native bulk authorization. */
	public function order_update_bulk( $entity, $target, $action, $ids ) {
		\WKODOOCONN\Helper\Orders\Wkodooconn_Order_Update::bulk( $entity, $target, $action, $ids );
	}

	/** Display an order update validation error. */
	public function order_update_notice() {
		\WKODOOCONN\Helper\Orders\Wkodooconn_Order_Update::notice();
	}

	/** Dispatch customer updates after native bulk authorization. */
	public function customer_update_bulk( $entity, $target, $action, $ids ) {
		\WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Update::bulk( $entity, $target, $action, $ids );
	}

	/** Display a customer update validation error. */
	public function customer_update_notice() {
		\WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Update::notice();
	}

	/** Dispatch a nonce-validated native bulk action. */
	public function product_update_bulk( $entity, $target, $action, $ids ) {
		\WKODOOCONN\Helper\Products\Wkodooconn_Product_Update::bulk( $entity, $target, $action, $ids );
	}

	/** Render any product update validation error. */
	public function product_update_notice() {
		\WKODOOCONN\Helper\Products\Wkodooconn_Product_Update::notice();
	}

	/** @var self|null */
	protected static $instance;
	/** @var array Feature handlers, created only when needed. */
	private $handlers = array();

	/** @return self */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Resolve the owner of an admin feature. */
	protected function handler( $feature ) {
		if ( ! isset( $this->handlers[ $feature ] ) ) {
			$classes = array(
				'page' => \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Page::class,
				'assets' => \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Assets::class,
				'jobs' => \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs::class,
				'product-sync' => \WKODOOCONN\Helper\Products\Wkodooconn_Product_Sync::class,
				'customer-sync' => \WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Sync::class,
				'order-sync' => \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Sync::class,
				'dashboard-view' => \WKODOOCONN\Templates\Admin\Dashboard\Wkodooconn_Dashboard_View::class,
				'connection-view' => \WKODOOCONN\Templates\Admin\Connection\Wkodooconn_Connection_View::class,
				'category-view' => \WKODOOCONN\Templates\Admin\Category\Wkodooconn_Category_View::class,
				'sync-panel' => \WKODOOCONN\Templates\Admin\Sync\Wkodooconn_Sync_Panel_View::class,
				'header' => \WKODOOCONN\Templates\Admin\Layout\Wkodooconn_Header_View::class,
				'notices' => \WKODOOCONN\Templates\Admin\Layout\Wkodooconn_Notices_View::class,
			);
			$class = $classes[ $feature ];
			$this->handlers[ $feature ] = is_subclass_of( $class, Wkodooconn_Admin_Feature::class ) ? new $class( $this ) : new $class();
		}
		return $this->handlers[ $feature ];
	}

	/** Delegate to the page feature. */
	public function register_admin_menu() {
		return $this->handler( 'page' )->register_admin_menu();
	}

	/** Delegate to the page feature. */
	public function on_load_admin_page() {
		return $this->handler( 'page' )->on_load_admin_page();
	}

	/** Delegate to the page feature. */
	public function add_screen_options() {
		return $this->handler( 'page' )->add_screen_options();
	}

	/** Delegate data preparation to the feature helper. */
	public static function get_odoo_categories_cached( $force_refresh = false ) {
		return \WKODOOCONN\Helper\Categories\Wkodooconn_Categories_Operations::get_odoo_categories_cached( $force_refresh );
	}

	/** Delegate to the page feature. */
	public function set_screen_option( $status, $option, $value ) {
		return $this->handler( 'page' )->set_screen_option( $status, $option, $value );
	}

	/** Delegate to the page feature. */
	public function order_menu_before_settings() {
		return $this->handler( 'page' )->order_menu_before_settings();
	}

	/** Delegate to the page feature. */
	public function get_admin_tabs() {
		return $this->handler( 'page' )->get_admin_tabs();
	}

	/** Delegate to the page feature. */
	public function render_admin_app() {
		return $this->handler( 'page' )->render_admin_app();
	}

	/** Delegate to the render header feature. */
	public function render_header( $tabs, $current_tab ) {
		return $this->handler( 'header' )->render_header( $tabs, $current_tab );
	}

	/** Delegate to the render notices feature. */
	public function render_notices() {
		return $this->handler( 'notices' )->render_notices();
	}

	/** Delegate to the render dashboard tab feature. */
	public function render_dashboard_tab() {
		return $this->handler( 'dashboard-view' )->render_dashboard_tab();
	}

	/** Delegate to the render connection tab feature. */
	public function render_connection_tab() {
		return $this->handler( 'connection-view' )->render_connection_tab();
	}

	/** Delegate to the render category tab feature. */
	public function render_category_tab() {
		return $this->handler( 'category-view' )->render_category_tab();
	}

	/** Delegate to the jobs feature. */
	public function get_active_sync_job() {
		return $this->handler( 'jobs' )->get_active_sync_job();
	}

	/** Delegate to the jobs feature. */
	public function save_active_sync_job( $data ) {
		return $this->handler( 'jobs' )->save_active_sync_job( $data );
	}

	/** Delegate to the jobs feature. */
	public function clear_active_sync_job() {
		return $this->handler( 'jobs' )->clear_active_sync_job();
	}

	/** Authenticate and dispatch the save sync job state operation. */
	public function ajax_save_sync_job_state() {
		$input = $this->authorize_request( array( 'job_data' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->save_sync_job_state( $input ) );
	}

	/** Authenticate and dispatch the clear sync job operation. */
	public function ajax_clear_sync_job() {
		$input = $this->authorize_request( array( 'job_id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->clear_sync_job( $input ) );
	}

	/** Authenticate and dispatch the get sync job status operation. */
	public function ajax_get_sync_job_status() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->get_sync_job_status( $input ) );
	}

	/** Authenticate and dispatch the start sync job operation. */
	public function ajax_start_sync_job() {
		$input = $this->authorize_request( array( 'entity', 'mode', 'subtab', 'title', 'total', 'ids' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->start_sync_job( $input ) );
	}

	/** Authenticate and dispatch the poll sync job operation. */
	public function ajax_poll_sync_job() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->poll_sync_job( $input ) );
	}

	/** Authenticate and dispatch the pause sync job operation. */
	public function ajax_pause_sync_job() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->pause_sync_job( $input ) );
	}

	/** Authenticate and dispatch the resume sync job operation. */
	public function ajax_resume_sync_job() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->resume_sync_job( $input ) );
	}

	/** Authenticate and dispatch the cancel sync job operation. */
	public function ajax_cancel_sync_job() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->cancel_sync_job( $input ) );
	}

	/** Delegate to the render sync panel feature. */
	public function render_sync_panel( $subtab = 'export', $entity = 'products' ) {
		return $this->handler( 'sync-panel' )->render_sync_panel( $subtab, $entity );
	}

	/** Delegate to the page feature. */
	public function render_products_tab() {
		return $this->handler( 'page' )->render_products_tab();
	}

	/** Delegate to the page feature. */
	public function render_customers_tab() {
		return $this->handler( 'page' )->render_customers_tab();
	}

	/** Delegate to the page feature. */
	public function render_orders_tab() {
		return $this->handler( 'page' )->render_orders_tab();
	}

	/** Delegate to the page feature. */
	public function render_sync_monitor_tab() {
		return $this->handler( 'page' )->render_sync_monitor_tab();
	}

	/** Delegate to the page feature. */
	public function render_settings_tab() {
		return $this->handler( 'page' )->render_settings_tab();
	}

	/** Delegate to the assets feature. */
	public function enqueue_admin_assets( $hook_suffix ) {
		return $this->handler( 'assets' )->enqueue_admin_assets( $hook_suffix );
	}

	/** Authenticate and dispatch the get connection operation. */
	public function ajax_get_connection() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Connection\Wkodooconn_Connection_Operations() )->get_connection( $input ) );
	}

	/** Authenticate and dispatch the get dashboard operation. */
	public function ajax_get_dashboard() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Dashboard\Wkodooconn_Dashboard_Operations() )->get_dashboard( $input ) );
	}

	/** Authenticate and dispatch the get settings operation. */
	public function ajax_get_settings() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Settings\Wkodooconn_Settings_Operations() )->get_settings( $input ) );
	}

	/** Authenticate and dispatch the get payments operation. */
	public function ajax_get_payments() {
		$input = $this->authorize_request( array( 'refresh' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Payments\Wkodooconn_Payments_Operations() )->get_payments( $input ) );
	}

	/** Authenticate and dispatch the test connection operation. */
	public function ajax_test_connection() {
		$input = $this->authorize_request( Wkodooconn_Admin_Input::CONNECTION_FIELDS );
		$this->send_result( ( new \WKODOOCONN\Helper\Connection\Wkodooconn_Connection_Operations() )->test_connection( $input ) );
	}

	/** Authenticate and dispatch the save connection operation. */
	public function ajax_save_connection() {
		$input = $this->authorize_request( Wkodooconn_Admin_Input::CONNECTION_FIELDS );
		$this->send_result( ( new \WKODOOCONN\Helper\Connection\Wkodooconn_Connection_Operations() )->save_connection( $input ) );
	}

	/** Authenticate and dispatch the delete connection operation. */
	public function ajax_delete_connection() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Connection\Wkodooconn_Connection_Operations() )->delete_connection( $input ) );
	}

	/** Authenticate and dispatch the save settings operation. */
	public function ajax_save_settings() {
		$input = $this->authorize_request( array( 'subtab' ) );
		$input = $this->settings_input( $input['subtab'] ?? 'general' );
		if ( is_wp_error( $input ) ) {
			wp_send_json_error( array( 'message' => $input->get_error_message() ) );
		}
		$this->send_result( ( new \WKODOOCONN\Helper\Settings\Wkodooconn_Settings_Operations() )->save_settings( $input ) );
	}

	/** Authenticate and dispatch the save payments operation. */
	public function ajax_save_payments() {
		$input = $this->authorize_request( array( 'payment_mapping' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Payments\Wkodooconn_Payments_Operations() )->save_payments( $input ) );
	}

	/** Authenticate and dispatch the sync products operation. */
	public function ajax_sync_products() {
		$input = $this->authorize_request( array( 'direction' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->sync_products( $input ) );
	}

	/** Authenticate and dispatch the sync orders operation. */
	public function ajax_sync_orders() {
		$input = $this->authorize_request( array( 'direction' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Operations() )->sync_orders( $input ) );
	}

	/** Delegate data preparation to the feature helper. */
	public function get_categories_payload() {
		return ( new \WKODOOCONN\Helper\Categories\Wkodooconn_Categories_Operations() )->get_categories_payload();
	}

	/** Authenticate and dispatch the get categories operation. */
	public function ajax_get_categories() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Categories\Wkodooconn_Categories_Operations() )->get_categories( $input ) );
	}

	/** Authenticate and dispatch the save category mappings operation. */
	public function ajax_save_category_mappings() {
		$input = $this->authorize_request( array( 'mappings' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Categories\Wkodooconn_Categories_Operations() )->save_category_mappings( $input ) );
	}

	/** Authenticate and dispatch the get queue status operation. */
	public function ajax_get_queue_status() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Operations() )->get_queue_status( $input ) );
	}

	/** Authenticate and dispatch the export products chunk operation. */
	public function ajax_export_products_chunk() {
		$input = $this->authorize_request( array( 'step', 'product_ids', 'total' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->export_products_chunk( $input ) );
	}

	/** Authenticate and dispatch the import products chunk operation. */
	public function ajax_import_products_chunk() {
		$input = $this->authorize_request( array( 'step', 'total' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->import_products_chunk( $input ) );
	}

	/** Authenticate and dispatch the create wc products batch operation. */
	public function ajax_create_wc_products_batch() {
		$input = $this->authorize_request( array( 'create_ids' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->create_wc_products_batch( $input ) );
	}

	/** Authenticate and dispatch the create single wc product operation. */
	public function ajax_create_single_wc_product() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->create_single_wc_product( $input ) );
	}

	/** Authenticate and dispatch the delete wc product operation. */
	public function ajax_delete_wc_product() {
		$input = $this->authorize_request( array( 'product_id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->delete_wc_product( $input ) );
	}

	/** Authenticate and dispatch the clear product mapping operation. */
	public function ajax_clear_product_mapping() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->clear_product_mapping( $input ) );
	}

	/** Authenticate and dispatch the delete imported product operation. */
	public function ajax_delete_imported_product() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Products\Wkodooconn_Products_Operations() )->delete_imported_product( $input ) );
	}

	/** Delegate to the product-sync feature. */
	public function run_product_sync_chunk( &$job ) {
		return $this->handler( 'product-sync' )->run_product_sync_chunk( $job );
	}

	/** Delegate to the customer-sync feature. */
	public function run_customer_sync_chunk( &$job ) {
		return $this->handler( 'customer-sync' )->run_customer_sync_chunk( $job );
	}

	/** Delegate to the order-sync feature. */
	public function run_order_sync_chunk( &$job ) {
		return $this->handler( 'order-sync' )->run_order_sync_chunk( $job );
	}

	/** Delegate to the jobs feature. */
	public function run_chunk_for_job( &$job ) {
		return $this->handler( 'jobs' )->run_chunk_for_job( $job );
	}

	/** Authenticate and dispatch the export customers chunk operation. */
	public function ajax_export_customers_chunk() {
		$input = $this->authorize_request( array( 'step', 'customer_ids', 'total' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->export_customers_chunk( $input ) );
	}

	/** Authenticate and dispatch the import customers chunk operation. */
	public function ajax_import_customers_chunk() {
		$input = $this->authorize_request( array( 'step', 'total' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->import_customers_chunk( $input ) );
	}

	/** Authenticate and dispatch the create wc customers batch operation. */
	public function ajax_create_wc_customers_batch() {
		$input = $this->authorize_request( array( 'create_ids' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->create_wc_customers_batch( $input ) );
	}

	/** Authenticate and dispatch the create single wc customer operation. */
	public function ajax_create_single_wc_customer() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->create_single_wc_customer( $input ) );
	}

	/** Authenticate and dispatch the delete wc customer operation. */
	public function ajax_delete_wc_customer() {
		$input = $this->authorize_request( array( 'user_id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->delete_wc_customer( $input ) );
	}

	/** Authenticate and dispatch the clear customer mapping operation. */
	public function ajax_clear_customer_mapping() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->clear_customer_mapping( $input ) );
	}

	/** Authenticate and dispatch the delete imported customer operation. */
	public function ajax_delete_imported_customer() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Customers\Wkodooconn_Customers_Operations() )->delete_imported_customer( $input ) );
	}

	/** Authenticate and dispatch the export orders chunk operation. */
	public function ajax_export_orders_chunk() {
		$input = $this->authorize_request( array( 'step', 'order_ids', 'total' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Operations() )->export_orders_chunk( $input ) );
	}

	/** Authenticate and dispatch the import orders chunk operation. */
	public function ajax_import_orders_chunk() {
		$input = $this->authorize_request( array( 'step', 'total' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Operations() )->import_orders_chunk( $input ) );
	}

	/** Authenticate and dispatch the create wc orders batch operation. */
	public function ajax_create_wc_orders_batch() {
		$input = $this->authorize_request( array( 'create_ids' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Operations() )->create_wc_orders_batch( $input ) );
	}

	/** Authenticate and dispatch the create single wc order operation. */
	public function ajax_create_single_wc_order() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Operations() )->create_single_wc_order( $input ) );
	}

	/** Authenticate and dispatch the delete imported order operation. */
	public function ajax_delete_imported_order() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Operations() )->delete_imported_order( $input ) );
	}

	/** Authenticate and dispatch the get monitor status operation. */
	public function ajax_get_monitor_status() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Monitor\Wkodooconn_Monitor_Operations() )->get_monitor_status( $input ) );
	}

	/** Authenticate and dispatch the clear sync logs operation. */
	public function ajax_clear_sync_logs() {
		$input = $this->authorize_request();
		$this->send_result( ( new \WKODOOCONN\Helper\Monitor\Wkodooconn_Monitor_Operations() )->clear_sync_logs( $input ) );
	}

	/** Authenticate and dispatch the delete sync log entry operation. */
	public function ajax_delete_sync_log_entry() {
		$input = $this->authorize_request( array( 'id' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Monitor\Wkodooconn_Monitor_Operations() )->delete_sync_log_entry( $input ) );
	}

	/** Authenticate and dispatch the clear log file operation. */
	public function ajax_clear_log_file() {
		$input = $this->authorize_request( array( 'file' ) );
		$this->send_result( ( new \WKODOOCONN\Helper\Monitor\Wkodooconn_Monitor_Operations() )->clear_log_file( $input ) );
	}

	/** Share the table prepared by the admin load hook. */
	public function get_category_list_table() {
		return $this->handler( 'page' )->get_category_list_table();
	}

	/** Validate a non-AJAX settings submission and return its outcome.
	 * @param string $subtab Validated settings tab.
	 * @return array|null Outcome, or null when no valid submission is present.
	 */
	public function save_settings_post( $subtab ) {
		if ( ! is_string( $subtab ) || ! isset( Wkodooconn_Admin_Input::SETTINGS_FIELDS[ $subtab ] ) || ! isset( $_POST['wkodooconn_save_settings_nonce'] ) || ! is_string( $_POST['wkodooconn_save_settings_nonce'] ) ) {
			return null;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wkodooconn_save_settings_nonce'] ) ), 'wkodooconn_save_settings_action' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return null;
		}
		$input = $this->settings_input( $subtab );
		if ( is_wp_error( $input ) ) {
			return array( 'success' => false, 'data' => array( 'message' => $input->get_error_message() ) );
		}
		return ( new \WKODOOCONN\Helper\Settings\Wkodooconn_Settings_Operations() )->save_settings( $input );
	}

	/** Read only the settings rendered on this tab. */
	private function settings_input( $subtab ) {
		if ( ! isset( Wkodooconn_Admin_Input::SETTINGS_FIELDS[ $subtab ] ) ) {
			return new \WP_Error( 'invalid_subtab', __( 'Invalid settings tab.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$input = Wkodooconn_Admin_Input::post( Wkodooconn_Admin_Input::SETTINGS_FIELDS[ $subtab ] );
		return is_wp_error( $input ) ? $input : array_merge( $input, array( 'subtab' => $subtab ) );
	}

	/** Verify authorization and validate only the fields consumed by the operation. */
	protected function authorize_request( array $fields = array() ) {
		if ( ! isset( $_POST['security'] ) || ! is_string( $_POST['security'] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid security token.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		check_ajax_referer( 'wkodooconn_admin_nonce', 'security' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		$input = Wkodooconn_Admin_Input::post( $fields );
		if ( is_wp_error( $input ) ) {
			wp_send_json_error( array( 'message' => $input->get_error_message() ) );
		}
		return $input;
	}

	/** Convert a helper outcome to the existing AJAX response contract.
	 * @param array $result Outcome containing success and data.
	 */
	protected function send_result( array $result ) {
		if ( $result['success'] ) {
			wp_send_json_success( $result['data'] );
		} else {
			wp_send_json_error( $result['data'] );
		}
	}
}
