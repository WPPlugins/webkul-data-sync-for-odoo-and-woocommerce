<?php
/** Settings operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Settings;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Helper\Payments\Wkodooconn_Payments_Helper;

class Wkodooconn_Settings_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Fetch Settings tab data on-demand.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_settings( array $input = array() ) {
		$helper        = Wkodooconn_Helper::get_instance();
		$queue_manager = Wkodooconn_Helper::get_queue_manager();

		return $this->success(
			array(
				'settings'                    => $helper->get_settings(),
				'queue_status'                => $queue_manager ? $queue_manager->get_status() : array(),
				'product_status_mapping'      => get_option(
					'wkodooconn_product_status_mapping',
					array(
						'publish' => 'active',
						'draft'   => 'archived',
						'pending' => 'archived',
						'private' => 'archived',
					)
				),
				'order_status_mapping'        => get_option(
					'wkodooconn_order_status_mapping',
					array(
						'pending'    => 'draft',
						'processing' => 'sale',
						'on-hold'    => 'draft',
						'completed'  => 'done',
						'cancelled'  => 'cancel',
						'refunded'   => 'cancel',
						'failed'     => 'cancel',
					)
				),
			)
		);
	}

	/**
	 * Operation: Save general connector settings.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function save_settings( array $input = array() ) {
		$helper   = Wkodooconn_Helper::get_instance();
		$settings = $helper->get_settings();
		$subtab   = isset( $input['subtab'] ) ? sanitize_key( $input['subtab'] ) : 'general';

		if ( 'general' === $subtab ) {
			$settings['debug_log']      = isset( $input['debug_log'] ) && 'yes' === $input['debug_log'] ? 'yes' : 'no';
		}
		elseif ( 'products' === $subtab ) {
			$settings['product_export_sku']             = isset( $input['product_export_sku'] ) && 'yes' === $input['product_export_sku'] ? 'yes' : 'no';
			$settings['product_export_desc']            = isset( $input['product_export_desc'] ) && 'yes' === $input['product_export_desc'] ? 'yes' : 'no';
			$settings['product_export_images']          = isset( $input['product_export_images'] ) && 'yes' === $input['product_export_images'] ? 'yes' : 'no';
			$settings['product_export_weight']          = isset( $input['product_export_weight'] ) && 'yes' === $input['product_export_weight'] ? 'yes' : 'no';
			$settings['product_import_default_status']  = isset( $input['product_import_default_status'] ) ? sanitize_key( $input['product_import_default_status'] ) : 'publish';
			$settings['product_import_weight']          = isset( $input['product_import_weight'] ) && 'yes' === $input['product_import_weight'] ? 'yes' : 'no';
			$settings['product_import_update_existing'] = isset( $input['product_import_update_existing'] ) && 'yes' === $input['product_import_update_existing'] ? 'yes' : 'no';
			$settings['product_import_update_title']    = isset( $input['product_import_update_title'] ) && 'yes' === $input['product_import_update_title'] ? 'yes' : 'no';
			$settings['product_import_update_price']    = isset( $input['product_import_update_price'] ) && 'yes' === $input['product_import_update_price'] ? 'yes' : 'no';
			$settings['product_import_update_stock']    = isset( $input['product_import_update_stock'] ) && 'yes' === $input['product_import_update_stock'] ? 'yes' : 'no';
			$settings['product_import_update_desc']     = isset( $input['product_import_update_desc'] ) && 'yes' === $input['product_import_update_desc'] ? 'yes' : 'no';
			$settings['product_import_update_sku']      = isset( $input['product_import_update_sku'] ) && 'yes' === $input['product_import_update_sku'] ? 'yes' : 'no';
			$settings['product_import_update_weight']   = isset( $input['product_import_update_weight'] ) && 'yes' === $input['product_import_update_weight'] ? 'yes' : 'no';
		}
		elseif ( 'orders' === $subtab ) {
			$settings['order_export_pricelist_id'] = isset( $input['order_export_pricelist_id'] ) ? absint( $input['order_export_pricelist_id'] ) : 0;
			$settings['order_export_notes']          = isset( $input['order_export_notes'] ) && 'yes' === $input['order_export_notes'] ? 'yes' : 'no';
			$settings['order_import_default_status'] = isset( $input['order_import_default_status'] ) ? sanitize_key( $input['order_import_default_status'] ) : 'processing';

			if ( isset( $input['order_status_mapping'] ) && is_array( $input['order_status_mapping'] ) ) {
				$osm = array();
				foreach ( $input['order_status_mapping'] as $status => $odoo_state ) {
					$osm[ sanitize_key( $status ) ] = sanitize_key( $odoo_state );
				}
				update_option( 'wkodooconn_order_status_mapping', $osm );
			}
		}
		elseif ( 'payments' === $subtab ) {
			$result = Wkodooconn_Payments_Helper::save_mapping( isset( $input['payment_mapping'] ) ? $input['payment_mapping'] : array() );
			if ( is_wp_error( $result ) ) {
				return $this->failure( array( 'message' => $result->get_error_message() ) );
			}
		} else {
			// Fallback for general settings or full payload.
			$settings['debug_log'] = isset( $input['debug_log'] ) && 'yes' === $input['debug_log'] ? 'yes' : 'no';
		}

		$helper->update_settings( $settings );
		do_action( 'wkodooconn_settings_saved', $settings, $subtab );

		return $this->success(
			array(
				'message'  => esc_html__( 'Settings saved successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'settings' => $settings,
				'subtab'   => $subtab,
			)
		);
	}
}
