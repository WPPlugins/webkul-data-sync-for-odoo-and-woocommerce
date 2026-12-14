<?php
/**
 * Odoo eCommerce payment provider discovery and mapping.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Helper\Payments;

use WKODOOCONN\Helper\Wkodooconn_Helper;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Payments_Helper {

	/** Connection identity; journal mappings must never be interpreted as provider IDs. */
	private static function connection_key() {
		$settings = Wkodooconn_Helper::get_instance()->get_settings();
		return md5( wp_json_encode( array( untrailingslashit( $settings['odoo_url'] ?? '' ), $settings['odoo_db'] ?? '' ) ) );
	}

	/** Get saved provider IDs for the current Odoo database. */
	public static function get_mapping() {
		$saved = get_option( 'wkodooconn_ecommerce_payment_mapping', array() );
		return isset( $saved['connection'], $saved['mapping'] ) && self::connection_key() === $saved['connection'] && is_array( $saved['mapping'] )
		? $saved['mapping'] : array();
	}

	/**
	 * Fetch active/test eCommerce providers, cached for 15 minutes per connection/user.
	 * Errors are cached briefly to avoid repeated requests while Odoo is unavailable.
	 *
	 * @param bool $refresh Bypass the cached result.
	 * @return array|\WP_Error
	 */
	public static function get_providers( $refresh = false ) {
		$helper = Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			return new \WP_Error( 'odoo_not_configured', __( 'Connect to Odoo before mapping eCommerce payments.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$settings = $helper->get_settings();
		$key = 'wkodooconn_payment_providers_' . md5( self::connection_key() . wp_json_encode( array( $settings['odoo_username'], $settings['odoo_password'] ) ) );
		$cached = get_transient( $key );
		if ( ! $refresh && false !== $cached ) {
			return $cached;
		}

		$providers = Wkodooconn_Helper::get_api()->search_read(
			'payment.provider',
			array( array( 'state', 'in', array( 'enabled', 'test' ) ) ),
			array( 'id', 'name', 'state' ),
			0, 0, 'name asc, id asc'
		);
		if ( ! is_wp_error( $providers ) && ! is_array( $providers ) ) {
			$providers = new \WP_Error( 'invalid_payment_providers', __( 'Odoo returned an invalid payment provider response. Please try refreshing.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		if ( is_wp_error( $providers ) ) {
			set_transient( $key, $providers, MINUTE_IN_SECONDS );
			return $providers;
		}

		$choices = array();
		foreach ( $providers as $provider ) {
			if ( empty( $provider['id'] ) || ! isset( $provider['name'], $provider['state'] ) || ! in_array( $provider['state'], array( 'enabled', 'test' ), true ) ) {
				continue;
			}
			$id = (int) $provider['id'];
			$choices[ $id ] = sanitize_text_field( $provider['name'] ) . ' (#' . $id . ')' . ( 'test' === $provider['state'] ? ' — ' . __( 'Test mode', 'webkul-data-sync-for-odoo-and-woocommerce' ) : '' );
		}
		set_transient( $key, $choices, 15 * MINUTE_IN_SECONDS );
		return $choices;
	}

	/** Validate the whole mapping before persisting; never partially save invalid IDs. */
	public static function save_mapping( $raw ) {
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'invalid_payment_mapping', __( 'Invalid payment mapping.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$providers = self::get_providers();
		if ( is_wp_error( $providers ) ) {
			return $providers;
		}
		$gateways = function_exists( 'WC' ) ? WC()->payment_gateways()->payment_gateways() : array();
		$mapping = array();
		foreach ( $raw as $gateway_id => $value ) {
			if ( ! isset( $gateways[ $gateway_id ] ) || ! is_scalar( $value ) ) {
				return new \WP_Error( 'invalid_payment_mapping', __( 'Select a registered WooCommerce gateway and an Odoo eCommerce payment provider.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( ! ctype_digit( $value ) || ! isset( $providers[ (int) $value ] ) ) {
				return new \WP_Error( 'invalid_payment_provider', __( 'A selected Odoo eCommerce payment provider is unavailable. Refresh the list and select it again.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			$mapping[ $gateway_id ] = (int) $value;
		}
		update_option( 'wkodooconn_ecommerce_payment_mapping', array( 'connection' => self::connection_key(), 'model' => 'payment.provider', 'mapping' => $mapping ), false );
		return $mapping;
	}
}
