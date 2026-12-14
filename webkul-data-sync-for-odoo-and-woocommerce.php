<?php
/**
 * Plugin Name: Webkul Data Sync for Odoo and WooCommerce
 * Description: Connect and synchronize products, categories, customers, and orders seamlessly between WooCommerce and Odoo ERP.
 * Version: 1.0.0
 * Author: Webkul
 * Author URI: https://webkul.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: webkul-data-sync-for-odoo-and-woocommerce
 * Domain Path: /languages
 *
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 *
 * Requires Plugins: woocommerce
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

// Plugin Constants.
defined( 'WKODOOCONN_PRO_URL' ) || define( 'WKODOOCONN_PRO_URL', 'https://webkul.com/contacts/' );
defined( 'WKODOOCONN_VERSION' ) || define( 'WKODOOCONN_VERSION', '1.0.0' );
defined( 'WKODOOCONN_PLUGIN_FILE' ) || define( 'WKODOOCONN_PLUGIN_FILE', __FILE__ );
defined( 'WKODOOCONN_PLUGIN_DIR' ) || define( 'WKODOOCONN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
defined( 'WKODOOCONN_PLUGIN_URL' ) || define( 'WKODOOCONN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
defined( 'WKODOOCONN_PLUGIN_BASENAME' ) || define( 'WKODOOCONN_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
defined( 'WKODOOCONN_IS_LITE' ) || define( 'WKODOOCONN_IS_LITE', true );

/**
 * Declare High-Performance Order Storage (HPOS) compatibility.
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Check WooCommerce dependency and initialize plugin.
 */
function wkodooconn_init() {
	// Ensure WooCommerce is active.
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wkodooconn_woocommerce_missing_notice' );
		return;
	}

	// Load autoloader.
	require_once WKODOOCONN_PLUGIN_DIR . 'includes/class-wkodooconn-autoload.php';

	// Fire before init action.
	do_action( 'wkodooconn_before_init' );

	// Initialize File Handler.
	\WKODOOCONN\Includes\Wkodooconn_File_Handler::get_instance();

	// Fire loaded action for addons (e.g. Pro extension).
	do_action( 'wkodooconn_loaded' );
	do_action( 'wkodooconn_init' );
}
add_action( 'plugins_loaded', 'wkodooconn_init' );

/**
 * Admin notice if WooCommerce is inactive.
 */
function wkodooconn_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php
	printf(
				/* translators: %s: Plugin Name */
				esc_html__( '%s requires WooCommerce to be installed and active.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'<strong>' . esc_html__( 'Webkul Data Sync for Odoo and WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ) . '</strong>'
			);
	?>
		</p>
	</div>
	<?php
}

/**
 * Plugin activation hook.
 */
register_activation_hook( __FILE__, function() {
	require_once WKODOOCONN_PLUGIN_DIR . 'includes/class-wkodooconn-autoload.php';
	\WKODOOCONN\Includes\Installation\Wkodooconn_Activator::activate();
} );

/**
 * Plugin deactivation hook.
 */
register_deactivation_hook( __FILE__, function() {
	require_once WKODOOCONN_PLUGIN_DIR . 'includes/class-wkodooconn-autoload.php';
	\WKODOOCONN\Includes\Installation\Wkodooconn_Deactivator::deactivate();
} );
