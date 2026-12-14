<?php
/** Admin Assets feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;


class Wkodooconn_Admin_Assets extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Enqueue the admin templates’ compiled styles and scripts.
	 *
	 * @param string $hook_suffix Current admin screen hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( get_plugin_page_hookname( 'wkodooconn', 'woocommerce' ) !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'wkodooconn-admin-style',
			WKODOOCONN_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			file_exists( WKODOOCONN_PLUGIN_DIR . 'assets/css/admin.css' ) ? (string) filemtime( WKODOOCONN_PLUGIN_DIR . 'assets/css/admin.css' ) : WKODOOCONN_VERSION
		);

		wp_enqueue_script(
			'wkodooconn-admin-script',
			WKODOOCONN_PLUGIN_URL . 'assets/js/admin.js',
			array( 'wp-i18n' ),
			file_exists( WKODOOCONN_PLUGIN_DIR . 'assets/js/admin.js' ) ? (string) filemtime( WKODOOCONN_PLUGIN_DIR . 'assets/js/admin.js' ) : WKODOOCONN_VERSION,
			true
		);

		wp_set_script_translations( 'wkodooconn-admin-script', 'webkul-data-sync-for-odoo-and-woocommerce', WKODOOCONN_PLUGIN_DIR . 'languages' );

		$user_id             = get_current_user_id();
		$categories_per_page = (int) get_user_meta( $user_id, 'wkodooconn_categories_per_page', true );
		if ( empty( $categories_per_page ) || $categories_per_page < 1 ) {
			$categories_per_page = 20;
		}

		$localized_vars = apply_filters(
			'wkodooconn_admin_localized_vars',
			array(
				'ajax_url'             => admin_url( 'admin-ajax.php' ),
				'nonce'                => wp_create_nonce( 'wkodooconn_admin_nonce' ),
				'action_scheduler_url' => admin_url( 'admin.php?page=action-scheduler&s=odoo-connector' ),
				'logs_url'             => admin_url( 'admin.php?page=wc-status&tab=logs' ),
				'is_pro_active'        => (bool) apply_filters( 'wkodooconn_is_pro_active', false ),
				'version'              => WKODOOCONN_VERSION,
				'category_tab_url'     => admin_url( 'admin.php?page=wkodooconn&tab=category' ),
				'categories_per_page'  => $categories_per_page,
			),
			$hook_suffix
		);

		wp_localize_script(
			'wkodooconn-admin-script',
			'wkodooconn_vars',
			$localized_vars
		);

		do_action( 'wkodooconn_admin_enqueue_assets', $hook_suffix );
	}
}
