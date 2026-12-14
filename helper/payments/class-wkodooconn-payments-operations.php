<?php
/** Payments operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Payments;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Payments\Wkodooconn_Payments_Helper;

class Wkodooconn_Payments_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Fetch Payments tab data on-demand.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_payments( array $input = array() ) {
		$providers = Wkodooconn_Payments_Helper::get_providers( ! empty( $input['refresh'] ) );
		$gateways_data = array();
		if ( function_exists( 'WC' ) ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				$gateways_data[] = array(
					'id'          => $id,
					'title'       => $gateway->get_title() ? $gateway->get_title() : $id,
					'enabled'     => 'yes' === $gateway->enabled,
					'description' => $gateway->get_description(),
				);
			}
		}

		return $this->success(
			array(
				'payment_gateways' => $gateways_data,
				'payment_mapping'  => Wkodooconn_Payments_Helper::get_mapping(),
				'payment_providers' => is_wp_error( $providers ) ? array() : $providers,
				'provider_error' => is_wp_error( $providers ) ? $providers->get_error_message() : '',
			)
		);
	}

	/**
	 * Operation: Save payment mappings.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function save_payments( array $input = array() ) {
		$mapping = Wkodooconn_Payments_Helper::save_mapping( isset( $input['payment_mapping'] ) ? $input['payment_mapping'] : array() );
		if ( is_wp_error( $mapping ) ) {
			return $this->failure( array( 'message' => $mapping->get_error_message() ) );
		}

		return $this->success(
			array(
				'message'         => esc_html__( 'Payment mappings saved successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'payment_mapping' => $mapping,
			)
		);
	}
}
