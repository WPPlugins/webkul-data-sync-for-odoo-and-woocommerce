<?php
/**
 * Admin hooks registration.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Admin_Hooks' ) ) {

	/**
	 * Class Wkodooconn_Admin_Hooks
	 */
	class Wkodooconn_Admin_Hooks {

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Admin_Hooks|null
		 */
		protected static $instance = null;

		/**
		 * Admin functions instance.
		 *
		 * @var Wkodooconn_Admin_Functions
		 */
		protected $functions;

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->functions = Wkodooconn_Admin_Functions::get_instance();

			// Product and customer bulk updates from Odoo.
			add_action( 'wkodooconn_entity_bulk_action', array( $this->functions, 'customer_update_bulk' ), 10, 4 );
			add_action( 'wkodooconn_entity_bulk_action', array( $this->functions, 'order_update_bulk' ), 10, 4 );
			add_action( 'admin_notices', array( $this->functions, 'customer_update_notice' ) );
			add_action( 'admin_notices', array( $this->functions, 'order_update_notice' ) );
			add_action( 'wkodooconn_entity_bulk_action', array( $this->functions, 'product_update_bulk' ), 10, 4 );
			add_action( 'admin_notices', array( $this->functions, 'product_update_notice' ) );

			// Menu registration under WooCommerce before Settings.
			add_action( 'admin_menu', array( $this->functions, 'register_admin_menu' ) );
			add_action( 'admin_menu', array( $this->functions, 'order_menu_before_settings' ), 9999 );

			// Asset enqueues.
			add_action( 'admin_enqueue_scripts', array( $this->functions, 'enqueue_admin_assets' ) );

			// AJAX endpoints for the admin screens.
			add_action( 'wp_ajax_wkodooconn_get_connection', array( $this->functions, 'ajax_get_connection' ) );
			add_action( 'wp_ajax_wkodooconn_get_dashboard', array( $this->functions, 'ajax_get_dashboard' ) );
			add_action( 'wp_ajax_wkodooconn_get_payments', array( $this->functions, 'ajax_get_payments' ) );
			add_action( 'wp_ajax_wkodooconn_get_settings', array( $this->functions, 'ajax_get_settings' ) );
			add_action( 'wp_ajax_wkodooconn_test_connection', array( $this->functions, 'ajax_test_connection' ) );
			add_action( 'wp_ajax_wkodooconn_save_connection', array( $this->functions, 'ajax_save_connection' ) );
			add_action( 'wp_ajax_wkodooconn_delete_connection', array( $this->functions, 'ajax_delete_connection' ) );
			add_action( 'wp_ajax_wkodooconn_save_settings', array( $this->functions, 'ajax_save_settings' ) );
			add_action( 'wp_ajax_wkodooconn_save_payments', array( $this->functions, 'ajax_save_payments' ) );
			add_action( 'wp_ajax_wkodooconn_sync_products', array( $this->functions, 'ajax_sync_products' ) );
			add_action( 'wp_ajax_wkodooconn_sync_orders', array( $this->functions, 'ajax_sync_orders' ) );
			add_action( 'wp_ajax_wkodooconn_get_categories', array( $this->functions, 'ajax_get_categories' ) );
			add_action( 'wp_ajax_wkodooconn_save_category_mappings', array( $this->functions, 'ajax_save_category_mappings' ) );
			add_action( 'wp_ajax_wkodooconn_get_queue_status', array( $this->functions, 'ajax_get_queue_status' ) );
			add_action( 'wp_ajax_wkodooconn_export_products_chunk', array( $this->functions, 'ajax_export_products_chunk' ) );
			add_action( 'wp_ajax_wkodooconn_import_products_chunk', array( $this->functions, 'ajax_import_products_chunk' ) );
			add_action( 'wp_ajax_wkodooconn_create_wc_products_batch', array( $this->functions, 'ajax_create_wc_products_batch' ) );
			add_action( 'wp_ajax_wkodooconn_create_single_wc_product', array( $this->functions, 'ajax_create_single_wc_product' ) );
			add_action( 'wp_ajax_wkodooconn_delete_wc_product', array( $this->functions, 'ajax_delete_wc_product' ) );
			add_action( 'wp_ajax_wkodooconn_delete_imported_product', array( $this->functions, 'ajax_delete_imported_product' ) );
			add_action( 'wp_ajax_wkodooconn_clear_product_mapping', array( $this->functions, 'ajax_clear_product_mapping' ) );
			add_action( 'wp_ajax_wkodooconn_save_sync_job_state', array( $this->functions, 'ajax_save_sync_job_state' ) );
			add_action( 'wp_ajax_wkodooconn_clear_sync_job', array( $this->functions, 'ajax_clear_sync_job' ) );
			add_action( 'wp_ajax_wkodooconn_get_sync_job_status', array( $this->functions, 'ajax_get_sync_job_status' ) );
			add_action( 'wp_ajax_wkodooconn_start_sync_job', array( $this->functions, 'ajax_start_sync_job' ) );
			add_action( 'wp_ajax_wkodooconn_poll_sync_job', array( $this->functions, 'ajax_poll_sync_job' ) );
			add_action( 'wp_ajax_wkodooconn_pause_sync_job', array( $this->functions, 'ajax_pause_sync_job' ) );
			add_action( 'wp_ajax_wkodooconn_resume_sync_job', array( $this->functions, 'ajax_resume_sync_job' ) );
			add_action( 'wp_ajax_wkodooconn_cancel_sync_job', array( $this->functions, 'ajax_cancel_sync_job' ) );

			// AJAX Endpoints: Customers
			add_action( 'wp_ajax_wkodooconn_export_customers_chunk', array( $this->functions, 'ajax_export_customers_chunk' ) );
			add_action( 'wp_ajax_wkodooconn_import_customers_chunk', array( $this->functions, 'ajax_import_customers_chunk' ) );
			add_action( 'wp_ajax_wkodooconn_create_wc_customers_batch', array( $this->functions, 'ajax_create_wc_customers_batch' ) );
			add_action( 'wp_ajax_wkodooconn_create_single_wc_customer', array( $this->functions, 'ajax_create_single_wc_customer' ) );
			add_action( 'wp_ajax_wkodooconn_delete_wc_customer', array( $this->functions, 'ajax_delete_wc_customer' ) );
			add_action( 'wp_ajax_wkodooconn_clear_customer_mapping', array( $this->functions, 'ajax_clear_customer_mapping' ) );
			add_action( 'wp_ajax_wkodooconn_delete_imported_customer', array( $this->functions, 'ajax_delete_imported_customer' ) );

			// AJAX Endpoints: Orders
			add_action( 'wp_ajax_wkodooconn_export_orders_chunk', array( $this->functions, 'ajax_export_orders_chunk' ) );
			add_action( 'wp_ajax_wkodooconn_import_orders_chunk', array( $this->functions, 'ajax_import_orders_chunk' ) );
			add_action( 'wp_ajax_wkodooconn_create_wc_orders_batch', array( $this->functions, 'ajax_create_wc_orders_batch' ) );
			add_action( 'wp_ajax_wkodooconn_create_single_wc_order', array( $this->functions, 'ajax_create_single_wc_order' ) );
			add_action( 'wp_ajax_wkodooconn_delete_imported_order', array( $this->functions, 'ajax_delete_imported_order' ) );

			// AJAX Endpoints: Sync Monitor
			add_action( 'wp_ajax_wkodooconn_get_monitor_status', array( $this->functions, 'ajax_get_monitor_status' ) );
			add_action( 'wp_ajax_wkodooconn_clear_sync_logs', array( $this->functions, 'ajax_clear_sync_logs' ) );
			add_action( 'wp_ajax_wkodooconn_delete_sync_log_entry', array( $this->functions, 'ajax_delete_sync_log_entry' ) );
			add_action( 'wp_ajax_wkodooconn_clear_log_file', array( $this->functions, 'ajax_clear_log_file' ) );

			// Screen Options save filter.
			add_filter( 'set-screen-option', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_categories_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_products_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_imported_products_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_customers_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_imported_customers_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_orders_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_imported_orders_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );
			add_filter( 'set_screen_option_wkodooconn_sync_logs_per_page', array( $this->functions, 'set_screen_option' ), 10, 3 );

			do_action( 'wkodooconn_admin_hooks_init', $this );
		}

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Admin_Hooks
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}
	}
}
