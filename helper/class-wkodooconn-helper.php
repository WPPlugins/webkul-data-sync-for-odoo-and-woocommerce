<?php
/**
 * Helper class for Odoo Connector.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Helper;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Queue\Wkodooconn_Queue_Manager;

if ( ! class_exists( 'Wkodooconn_Helper' ) ) {

	/**
	 * Class Wkodooconn_Helper
	 */
	class Wkodooconn_Helper {

		/** Source used for the connector's WooCommerce debug logs. */
		public const LOG_SOURCE = 'wkodooconn';

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Helper|null
		 */
		protected static $instance = null;

		/**
		 * Plugin settings array.
		 *
		 * @var array|null
		 */
		protected $settings = null;

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->init_settings();
		}

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Helper
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Initialize settings from options.
		 *
		 * @return void
		 */
		protected function init_settings() {
			$settings = get_option( 'wkodooconn_settings', array() );

			$defaults = apply_filters(
				'wkodooconn_default_settings',
				array(
					'odoo_url'          => '',
					'odoo_db'           => '',
					'odoo_username'     => '',
					'odoo_password'     => '',
					'product_export_sku'             => 'yes',
					'product_export_desc'            => 'yes',
					'product_export_images'          => 'yes',
					'product_export_weight'          => 'yes',
					'product_import_default_status'  => 'publish',
					'product_import_weight'          => 'yes',
					'product_import_update_existing' => 'yes',
					'product_import_update_title'    => 'yes',
					'product_import_update_price'    => 'yes',
					'product_import_update_stock'    => 'yes',
					'product_import_update_desc'     => 'yes',
					'product_import_update_sku'      => 'yes',
					'product_import_update_weight'   => 'yes',
					'order_export_notes'             => 'yes',
					'order_import_default_status'    => 'processing',
					'debug_log'                      => 'no',
					'connection_status'             => 'untested',
				)
			);

			$this->settings = wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
		}

		/**
		 * Get all settings.
		 *
		 * @param bool $refresh Whether to refresh cache from database.
		 * @return array
		 */
		public function get_settings( $refresh = false ) {
			if ( $refresh || is_null( $this->settings ) ) {
				$this->init_settings();
			}
			return apply_filters( 'wkodooconn_get_settings', $this->settings );
		}

		/**
		 * Get a single setting value.
		 *
		 * @param string $key Setting key.
		 * @param mixed  $default Default value if key is not found.
		 * @return mixed
		 */
		public function get_setting( $key, $default = '' ) {
			$settings = $this->get_settings();
			$value    = $settings[ $key ] ?? $default;
			return apply_filters( "wkodooconn_setting_{$key}", $value, $key, $default );
		}

		/**
		 * Check if connector credentials are fully configured.
		 *
		 * @return bool
		 */
		public function is_configured() {
			$settings   = $this->get_settings();
			$configured = ! empty( $settings['odoo_url'] )
			&& ! empty( $settings['odoo_db'] )
			&& ! empty( $settings['odoo_username'] )
			&& is_string( $settings['odoo_password'] ?? null ) && '' !== $settings['odoo_password'];

			return (bool) apply_filters( 'wkodooconn_is_configured', $configured, $settings );
		}

		/**
		 * Update settings in database.
		 *
		 * @param array $settings Settings to save.
		 * @return bool
		 */
		public function update_settings( $settings ) {
			$settings       = apply_filters( 'wkodooconn_pre_update_settings', $settings, $this->settings );
			$this->settings = $settings;
			$result         = update_option( 'wkodooconn_settings', $settings );

			do_action( 'wkodooconn_settings_updated', $settings, $result );

			return $result;
		}

		/**
		 * Log messages using WooCommerce Logger.
		 *
		 * @param string $message Log message.
		 * @param string $level   Log level (info, warning, error, debug).
		 * @return void
		 */
		public static function log( $message, $level = 'info' ) {
			if ( ! apply_filters( 'wkodooconn_is_log_enabled', true, $level, $message ) ) {
				return;
			}

			if ( function_exists( 'wc_get_logger' ) ) {
				$logger  = wc_get_logger();
				$context = array( 'source' => self::LOG_SOURCE );
				$logger->log( $level, $message, $context );
			}

			do_action( 'wkodooconn_logged_message', $message, $level );
		}

		/**
		 * Get Odoo API client instance.
		 *
		 * @return Wkodooconn_Api
		 */
		public static function get_api() {
			return Wkodooconn_Api::get_instance();
		}

		/**
		 * Get Products helper instance.
		 *
		 * @return Products\Wkodooconn_Products_Helper
		 */
		public static function get_products_helper() {
			return Products\Wkodooconn_Products_Helper::get_instance();
		}

		/**
		 * Get Orders helper instance.
		 *
		 * @return Orders\Wkodooconn_Orders_Helper
		 */
		public static function get_orders_helper() {
			return Orders\Wkodooconn_Orders_Helper::get_instance();
		}

		/**
		 * Get Customers helper instance.
		 *
		 * @return Customers\Wkodooconn_Customers_Helper
		 */
		public static function get_customers_helper() {
			return Customers\Wkodooconn_Customers_Helper::get_instance();
		}

		/**
		 * Get Categories helper instance.
		 *
		 * @return Categories\Wkodooconn_Categories_Helper
		 */
		public static function get_categories_helper() {
			return Categories\Wkodooconn_Categories_Helper::get_instance();
		}

		/**
		 * Get Background Queue Manager instance.
		 *
		 * @return Wkodooconn_Queue_Manager
		 */
		public static function get_queue_manager() {
			return Wkodooconn_Queue_Manager::get_instance();
		}
		/** Trusted extension SQL predicate for staged-record selection and counts. */
		public static function staging_condition() {
			return 'is_excluded = 0' === apply_filters( 'wkodooconn_staging_condition', '1=1' ) ? 'is_excluded = 0' : '1=1';
		}

	}
}
