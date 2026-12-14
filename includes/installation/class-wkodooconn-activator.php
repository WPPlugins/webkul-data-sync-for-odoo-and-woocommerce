<?php
/**
 * Fired during plugin activation.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Includes\Installation;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Activator' ) ) {

	/**
	 * Class Wkodooconn_Activator
	 */
	class Wkodooconn_Activator {

		/**
		 * Activate plugin.
		 *
		 * @return void
		 */
		public static function activate() {
			$defaults = array(
				'odoo_url'          => '',
				'odoo_db'           => '',
				'odoo_username'     => '',
				'odoo_password'     => '',
				'connection_status' => 'untested',
			);

			if ( false === get_option( 'wkodooconn_settings' ) ) {
				add_option( 'wkodooconn_settings', $defaults );
			}

			self::create_tables();

			update_option( 'wkodooconn_version', WKODOOCONN_VERSION );
		}

		/**
		 * Create or update plugin custom database tables.
		 *
		 * @return void
		 */
		public static function create_tables() {
			global $wpdb;

			$charset_collate = $wpdb->get_charset_collate();
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			// 1. Imported Products Table.
			$table_products = $wpdb->prefix . 'wkodooconn_imported_products';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- dbDelta needs the current index definition; a cached result can produce a duplicate-key error.
			$non_unique = $wpdb->get_var( $wpdb->prepare( "SELECT NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = 'odoo_id' AND SEQ_IN_INDEX = 1", $table_products ) );
			$odoo_index = '1' === (string) $non_unique ? 'KEY' : 'UNIQUE KEY';

			$sql_products = "CREATE TABLE {$table_products} (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				odoo_id bigint(20) NOT NULL,
				name varchar(255) NOT NULL,
				sku varchar(100) DEFAULT '',
				price decimal(10,2) DEFAULT '0.00',
				stock int(11) DEFAULT 0,
				wc_product_id bigint(20) DEFAULT 0,
				status varchar(50) DEFAULT 'imported',
				is_excluded tinyint(1) DEFAULT 0,
				raw_data longtext,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				{$odoo_index} odoo_id (odoo_id),
				KEY sku (sku),
				KEY wc_product_id (wc_product_id)
			) {$charset_collate};";
			dbDelta( $sql_products );

			// 2. Imported Customers Table.
			$table_customers = $wpdb->prefix . 'wkodooconn_imported_customers';
			$sql_customers   = "CREATE TABLE {$table_customers} (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				odoo_id bigint(20) NOT NULL,
				name varchar(255) NOT NULL,
				email varchar(150) NOT NULL,
				phone varchar(50) DEFAULT '',
				wc_customer_id bigint(20) DEFAULT 0,
				status varchar(50) DEFAULT 'imported',
				is_excluded tinyint(1) DEFAULT 0,
				raw_data longtext,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY odoo_id (odoo_id),
				KEY email (email),
				KEY wc_customer_id (wc_customer_id)
			) {$charset_collate};";
			dbDelta( $sql_customers );

			// 3. Imported Orders Table.
			$table_orders = $wpdb->prefix . 'wkodooconn_imported_orders';
			$sql_orders   = "CREATE TABLE {$table_orders} (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				odoo_id bigint(20) NOT NULL,
				order_number varchar(100) NOT NULL,
				customer_name varchar(255) DEFAULT '',
				total_amount decimal(10,2) DEFAULT '0.00',
				order_status varchar(50) DEFAULT '',
				wc_order_id bigint(20) DEFAULT 0,
				status varchar(50) DEFAULT 'imported',
				is_excluded tinyint(1) DEFAULT 0,
				raw_data longtext,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY odoo_id (odoo_id),
				KEY order_number (order_number),
				KEY wc_order_id (wc_order_id)
			) {$charset_collate};";
			dbDelta( $sql_orders );

			self::create_sync_logs_table();
		}

		/** Create the activity table independently for existing installations. */
		public static function create_sync_logs_table() {
			global $wpdb;
			$charset_collate = $wpdb->get_charset_collate();
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			// 4. Sync Logs Table.
			$table_logs = $wpdb->prefix . 'wkodooconn_sync_logs';
			$sql_logs   = "CREATE TABLE {$table_logs} (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				entity_type varchar(50) NOT NULL,
				action varchar(50) NOT NULL,
				object_id bigint(20) DEFAULT 0,
				status varchar(50) NOT NULL,
				message text NOT NULL,
				details longtext,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY entity_type (entity_type),
				KEY status (status),
				KEY created_at (created_at)
			) {$charset_collate};";
			dbDelta( $sql_logs );
		}
	}
}
