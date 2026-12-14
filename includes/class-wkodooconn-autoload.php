<?php
/**
 * Dynamic class autoloader for Odoo Connector.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Includes;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Autoload' ) ) {

	/**
	 * Class Wkodooconn_Autoload
	 */
	class Wkodooconn_Autoload {

		/**
		 * Register autoloader callback.
		 *
		 * @return void
		 */
		public static function init() {
			spl_autoload_register( array( __CLASS__, 'autoload' ) );
		}

		/**
		 * Autoloader callback.
		 *
		 * @param string $class_name Full class name with namespace.
		 * @return void
		 */
		public static function autoload( $class_name ) {
			if ( 0 !== strpos( $class_name, 'WKODOOCONN\\' ) ) {
				return;
			}

			$parts = explode( '\\', $class_name );

			// Remove root namespace "WKODOOCONN".
			array_shift( $parts );

			$class     = array_pop( $parts );
			$file_name = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

			$sub_path = '';
			if ( ! empty( $parts ) ) {
				$sub_path = strtolower( implode( DIRECTORY_SEPARATOR, $parts ) ) . DIRECTORY_SEPARATOR;
			}

			$base_dir  = defined( 'WKODOOCONN_PLUGIN_DIR' ) ? WKODOOCONN_PLUGIN_DIR : plugin_dir_path( dirname( __FILE__ ) );
			$file_path = $base_dir . $sub_path . $file_name;

			if ( file_exists( $file_path ) ) {
				require_once $file_path;
				return;
			}

			if ( false === strpos( $file_name, '-template.php' ) ) {
				$template_path = $base_dir . $sub_path . str_replace( '.php', '-template.php', $file_name );
				if ( file_exists( $template_path ) ) {
					require_once $template_path;
					return;
				}
			}

			// Check singular/plural variations and aliases for feature directories.
			$variations = array(
				'products/'   => 'product/',
				'product/'    => 'products/',
				'orders/'     => 'order/',
				'order/'      => 'orders/',
				'customers/'  => 'customer/',
				'customer/'   => 'customers/',
				'categories/' => 'category/',
				'category/'   => 'categories/',
				'background/' => 'queue/',
				'queue/'      => 'background/',
			);

			foreach ( $variations as $from => $to ) {
				if ( false !== strpos( $sub_path, $from ) ) {
					$alt_sub_path = str_replace( $from, $to, $sub_path );
					if ( file_exists( $base_dir . $alt_sub_path . $file_name ) ) {
						require_once $base_dir . $alt_sub_path . $file_name;
						return;
					}
				}
			}
		}
	}

	Wkodooconn_Autoload::init();
}
