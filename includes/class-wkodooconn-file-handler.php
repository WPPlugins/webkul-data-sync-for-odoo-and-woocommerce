<?php
/**
 * Master coordinator / File handler class.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Includes;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Hooks;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Queue\Wkodooconn_Queue_Manager;

if ( ! class_exists( 'Wkodooconn_File_Handler' ) ) {

	/**
	 * Class Wkodooconn_File_Handler
	 */
	class Wkodooconn_File_Handler {

		/**
		 * Singleton instance of the class.
		 *
		 * @var Wkodooconn_File_Handler|null
		 */
		protected static $instance = null;

		/**
		 * Constructor.
		 */
		public function __construct() {
			\WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::init();
			if ( is_admin() ) {
				Wkodooconn_Admin_Hooks::get_instance();
			}
			Wkodooconn_Queue_Manager::get_instance();
			\WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();

			do_action( 'wkodooconn_file_handler_init', $this );
		}

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_File_Handler
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Get Odoo API client instance (proxy to Helper).
		 *
		 * @return \WKODOOCONN\Api\Wkodooconn_Api
		 */
		public static function get_api() {
			return Wkodooconn_Helper::get_api();
		}

		/**
		 * Get Queue Manager instance.
		 *
		 * @return Wkodooconn_Queue_Manager
		 */
		public static function get_queue_manager() {
			return Wkodooconn_Queue_Manager::get_instance();
		}

		/**
		 * Check if Pro addon is active.
		 *
		 * @return bool
		 */
		public static function is_pro_active() {
			return (bool) apply_filters( 'wkodooconn_is_pro_active', false );
		}

		/**
		 * Log message (proxy to Helper).
		 *
		 * @param string $message Log message.
		 * @param string $level   Log level (info, error, debug, warning).
		 * @return void
		 */
		public static function log( $message, $level = 'info' ) {
			Wkodooconn_Helper::log( $message, $level );
		}
	}
}
