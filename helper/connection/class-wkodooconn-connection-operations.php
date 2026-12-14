<?php
/** Connection operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Connection;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

class Wkodooconn_Connection_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Fetch Connection tab data on-demand.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_connection( array $input = array() ) {
		$helper   = Wkodooconn_Helper::get_instance();
		$settings = $helper->get_settings();

		return $this->success(
			array(
				'settings'      => array(
					'odoo_url'          => $settings['odoo_url'] ?? '',
					'odoo_db'           => $settings['odoo_db'] ?? '',
					'odoo_username'     => $settings['odoo_username'] ?? '',
					'odoo_password'     => $settings['odoo_password'] ?? '',
					'connection_status' => $settings['connection_status'] ?? 'untested',
					'connected_at'      => $settings['connected_at'] ?? '',
				),
				'is_configured' => $helper->is_configured(),
			)
		);
	}

	/**
	 * Operation: Test Odoo connection.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function test_connection( array $input = array() ) {
		$credentials = $this->credentials( $input );
		$credentials = apply_filters( 'wkodooconn_ajax_test_connection_credentials', $credentials, $input );

		$api    = Wkodooconn_Api::get_instance();
		$result = $api->test_connection( $credentials );

		if ( is_wp_error( $result ) ) {
			return $this->failure( array( 'message' => $result->get_error_message() ) );
		}

		return $this->success(
			array(
				'message'     => esc_html__( 'Connection established successfully with Odoo ERP!', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'credentials' => $credentials,
			)
		);
	}

	/**
	 * Operation: Save Odoo Connection credentials.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function save_connection( array $input = array() ) {
		$credentials = $this->credentials( $input );
		if ( in_array( '', $credentials, true ) ) {
			return $this->failure( array( 'message' => esc_html__( 'All connection fields are required.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$api  = Wkodooconn_Api::get_instance();
		$test = $api->test_connection( $credentials );

		if ( is_wp_error( $test ) ) {
			return $this->failure( array( 'message' => $test->get_error_message() ) );
		}

		$helper   = Wkodooconn_Helper::get_instance();
		$settings = array_merge( $helper->get_settings(), $credentials );
		$settings['connection_status'] = 'connected';
		$settings['connected_at']      = current_time( 'mysql' );

		$helper->update_settings( $settings );
		do_action( 'wkodooconn_connection_saved', $settings );

		return $this->success(
			array(
				'message'  => esc_html__( 'Connection established and saved successfully!', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'settings' => $settings,
			)
		);
	}

	/** Return only configured credential fields to authentication callbacks. */
	private function credentials( array $input ) {
		return array(
			'odoo_url'      => is_string( $input['odoo_url'] ?? null ) ? esc_url_raw( $input['odoo_url'], array( 'http', 'https' ) ) : '',
			'odoo_db'       => is_string( $input['odoo_db'] ?? null ) ? sanitize_text_field( $input['odoo_db'] ) : '',
			'odoo_username' => is_string( $input['odoo_username'] ?? null ) ? sanitize_text_field( $input['odoo_username'] ) : '',
			'odoo_password' => is_string( $input['odoo_password'] ?? null ) && false === strpos( $input['odoo_password'], "\0" ) ? $input['odoo_password'] : '',
		);
	}

	/**
	 * Operation: Delete Odoo Connection credentials.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_connection( array $input = array() ) {
		$helper   = Wkodooconn_Helper::get_instance();
		$settings = $helper->get_settings();

		$settings['odoo_url']          = '';
		$settings['odoo_db']           = '';
		$settings['odoo_username']     = '';
		$settings['odoo_password']     = '';
		$settings['connection_status'] = 'disconnected';
		unset( $settings['connected_at'] );

		$helper->update_settings( $settings );
		do_action( 'wkodooconn_connection_deleted', $settings );

		return $this->success(
			array(
				'message'  => esc_html__( 'Odoo ERP connection deleted successfully.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'settings' => $settings,
			)
		);
	}
}
